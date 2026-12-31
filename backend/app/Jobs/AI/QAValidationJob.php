<?php

namespace App\Jobs\AI;

use App\Agents\QAValidationAgent;
use App\Enums\ArticleStatus;
use App\Enums\TaskStatus;
use App\Events\ArticleGenerated;
use App\Models\Article;
use App\Models\Task;
use App\Services\Article\ArticleMutationService;
use App\Services\Article\ArticlePipelineService;
use App\Services\Brand\BrandKnowledgeService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Quality\PublishContentGateService;
use App\Services\Queue\TaskService;
use App\Services\SEO\ArticleQualityReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class QAValidationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $backoff = [60, 180];

    public function __construct(public int $articleId)
    {
        $this->onQueue('ai-writing');
    }

    public function handle(
        QAValidationAgent $agent,
        ArticleQualityReportService $qualityReportService,
        ArticlePipelineService $pipeline,
        ?ArticleMutationService $mutationService = null,
        ?ArticleCostGuardService $costGuard = null,
        ?TaskService $taskService = null
    ): void {
        $mutationService = $mutationService ?? app(ArticleMutationService::class);
        $costGuard = $costGuard ?? app(ArticleCostGuardService::class);
        $taskService = $taskService ?? app(TaskService::class);

        $article = Article::with(['keyword', 'website'])->find($this->articleId);

        if (! $article) {
            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled' || $article->status === ArticleStatus::FAILED) {
            return;
        }

        $pipeline->start($article, 'quality_check', 'AI đang kiểm tra chất lượng bài viết và tự sửa lỗi nếu cần.');

        // Chuẩn bị dữ liệu và gọi QAValidationAgent hoàn toàn NGOÀI lock
        $context = $this->buildQaContext($article);
        $result = $agent->execute($context);

        if ($result->success) {
            $data = $result->data;
            $report = $data['qa_report'] ?? [];
            $score = isset($data['score']) && is_numeric($data['score']) ? (int) round((float) $data['score']) : (int) ($article->seo_score ?? 0);
            $passed = (bool) ($data['passed'] ?? ($score >= 90));

            // Kiểm tra bằng code xem mọi evidence_quote AI trả về có THỰC SỰ tồn tại trong bài viết không
            $evidenceVerification = $this->verifyEvidenceQuotes($article, $report);
            if (! $evidenceVerification['all_quotes_valid']) {
                $passed = false;
            }

            $extractedClaims = $data['extracted_claims'] ?? ($report['extracted_claims'] ?? []);

            $aiQaReport = [
                'score' => $score,
                'passed' => $passed,
                'qa_report' => $report,
                'evidence_verification' => $evidenceVerification,
                'extracted_claims' => is_array($extractedClaims) ? $extractedClaims : [],
                'checked_at' => now()->toIso8601String(),
            ];

            // Ghi nhận chi phí thật của bước QA
            if (($result->tokensUsed ?? 0) > 0 || ! empty($data['ai_cost_usd'])) {
                $costGuard->recordStepCost(
                    articleId: $article->id,
                    step: 'qa_validation',
                    tokens: (int) ($result->tokensUsed ?? 0),
                    costUsd: (float) ($data['ai_cost_usd'] ?? 0.0),
                    provider: $data['ai_provider'] ?? null,
                    model: $data['ai_model'] ?? null
                );
            }

            // Chỉ lưu điểm AI QA vào ai_qa_report (atomic, ngắn hạn); điểm chính thức do ArticleQualityReportService tính duy nhất
            $mutationService->mutate($article->id, function (Article $locked) use ($aiQaReport) {
                $locked->ai_qa_report = $aiQaReport;
                $locked->save();
            });
            $article->refresh();

            // Self-Healing QA Gate: chạy TRƯỚC khi chuyển sang review; tôn trọng trần chi phí bài viết.
            // Không chạy Auto-Fix nếu lỗi chỉ do AI QA bịa evidence_quote (điểm >= 90) vì cần người kiểm tra.
            $attempts = (int) data_get($article->pipeline_status, 'qa_autofix_attempts', 0);
            $needsAutoFix = ($score < 90 || (! $passed && $evidenceVerification['all_quotes_valid']));
            if ($needsAutoFix && $attempts < 1) {
                if ($costGuard->isOverBudget($article)) {
                    $mutationService->appendWarning(
                        $article->id,
                        'Bỏ qua Self-Healing Auto-Fix do chi phí AI bài viết đã đạt trần cho phép.',
                        'autofix_skipped_budget'
                    );
                } else {
                    $autoFixSucceeded = false;
                    try {
                        $mutationService->mutate($article->id, function (Article $locked) use ($attempts) {
                            $statusPayload = (array) ($locked->pipeline_status ?? []);
                            $statusPayload['qa_autofix_attempts'] = $attempts + 1;
                            $locked->forceFill(['pipeline_status' => $statusPayload])->save();
                        });

                        // Gọi SEOAutoFixService hoàn toàn NGOÀI lock
                        app(\App\Services\SEO\SEOAutoFixService::class)->autoFix($article->fresh());
                        $article->refresh();
                        $autoFixSucceeded = true;
                        Log::info("QA Self-Healing Auto-Fix applied for Article {$article->id} (initial score: {$score}).");
                    } catch (Throwable $fixErr) {
                        Log::warning("QA Self-Healing Auto-Fix skipped for Article {$article->id}: ".$fixErr->getMessage());
                    }

                    // Chấm lại điểm QA sau lượt Self-Healing Auto-Fix (nếu Auto-Fix thành công và còn trong ngân sách)
                    if ($autoFixSucceeded && ! $costGuard->isOverBudget($article)) {
                        try {
                            $recheckResult = $agent->execute($this->buildQaContext($article->fresh(['keyword', 'website'])));
                            if ($recheckResult->success) {
                                $recheckData = $recheckResult->data;
                                $recheckReport = $recheckData['qa_report'] ?? [];
                                $recheckScore = isset($recheckData['score']) && is_numeric($recheckData['score'])
                                    ? (int) round((float) $recheckData['score'])
                                    : $score;
                                $recheckPassed = (bool) ($recheckData['passed'] ?? ($recheckScore >= 90));
                                $recheckEvidence = $this->verifyEvidenceQuotes($article, $recheckReport);
                                if (! $recheckEvidence['all_quotes_valid']) {
                                    $recheckPassed = false;
                                }

                                $updatedAiQaReport = [
                                    'score' => $recheckScore,
                                    'before_autofix_score' => $score,
                                    'after_autofix_score' => $recheckScore,
                                    'passed' => $recheckPassed,
                                    'qa_report' => $recheckReport,
                                    'evidence_verification' => $recheckEvidence,
                                    'extracted_claims' => is_array($recheckData['extracted_claims'] ?? ($recheckReport['extracted_claims'] ?? []))
                                        ? ($recheckData['extracted_claims'] ?? ($recheckReport['extracted_claims'] ?? []))
                                        : [],
                                    'checked_at' => now()->toIso8601String(),
                                ];

                                $score = $recheckScore;
                                $passed = $recheckPassed;

                                $mutationService->mutate($article->id, function (Article $locked) use ($updatedAiQaReport) {
                                    $locked->ai_qa_report = $updatedAiQaReport;
                                    $locked->save();
                                });

                                if (($recheckResult->tokensUsed ?? 0) > 0 || ! empty($recheckData['ai_cost_usd'])) {
                                    $costGuard->recordStepCost(
                                        articleId: $article->id,
                                        step: 'qa_recheck_after_autofix',
                                        tokens: (int) ($recheckResult->tokensUsed ?? 0),
                                        costUsd: (float) ($recheckData['ai_cost_usd'] ?? 0.0),
                                        provider: $recheckData['ai_provider'] ?? null,
                                        model: $recheckData['ai_model'] ?? null
                                    );
                                }
                            }
                        } catch (Throwable $recheckErr) {
                            Log::warning("QA re-score after Auto-Fix skipped for Article {$article->id}: ".$recheckErr->getMessage());
                        }
                    }
                }
            }

            // Vòng tự sửa theo Publish Gate (tối đa 2 vòng, không nới gate):
            // viết lại hoặc xóa đúng câu bị gate chặn dựa trên article_facts + gắn mục Nguồn tham khảo + chạy lại toàn bộ gate.
            try {
                app(\App\Services\Quality\ArticleGateAutoRepairService::class)->repair(
                    article: $article->fresh(['keyword', 'website', 'brandKnowledge']),
                    allowAiRewrite: ! app()->environment('testing')
                );
                $article->refresh();

                // Đảm bảo sau Auto-Repair bài viết không bị rơi xuống 0 Internal Link nếu website có trang sống HTTP 200
                if (! app()->environment('testing')) {
                    app(\App\Services\SEO\SafeInternalLinkInjectorService::class)->ensureMinimumInternalLinks(
                        $article->fresh(['keyword', 'website', 'wordpressSite']),
                        max(2, (int) config('quality.min_internal_links', 2)),
                        3
                    );
                    $article->refresh();
                }
            } catch (Throwable $repairErr) {
                Log::warning("ArticleGateAutoRepair skipped for Article {$article->id}: ".$repairErr->getMessage());
            }

            // Tạo báo cáo chất lượng chính thức (1 điểm duy nhất + kiểm tra PublishContentGateService)
            $qualityReportService->generate($article->fresh(['keyword', 'wordpressSite']));
            $article->refresh();

            // Chỉ chuyển sang trạng thái REVIEW sau khi QA & Auto-Fix đã hoàn tất
            $transitionedToReview = $this->finalizeArticleToReview($article, $mutationService, $taskService);
            $article->refresh();

            // Autopilot Gate: chỉ tự duyệt cho ngành được phép tự đăng (IndustryRiskPolicyService), đạt QA >= 85 và qua 100% PublishContentGate
            if ($article->workspace_id && $article->website_id && $article->status?->value !== 'published') {
                try {
                    if (app(\App\Services\Quality\IndustryRiskPolicyService::class)->canAutoPublishArticle($article)) {
                        $rule = \App\Models\WebsiteAutomationRule::getOrCreateForWebsite($article->workspace_id, $article->website_id);
                        $minScore = max(85, (int) ($rule->min_qa_score_for_auto_publish ?: 90));
                        $gatePassed = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false)['passed'] ?? false;
                        if ($rule->autopilot_mode === 'full_auto' && $score >= $minScore && $gatePassed) {
                            $nextSlot = app(\App\Services\SEO\Automation\SeoAutomationSchedulerService::class)->calculateNextPublishSlot($rule);
                            $article->update([
                                'status' => ArticleStatus::APPROVED,
                                'scheduled_publish_at' => $article->scheduled_publish_at ?? $nextSlot,
                            ]);
                        }
                    }
                } catch (Throwable $autoErr) {
                    Log::debug("QA Autopilot schedule check skipped for Article {$article->id}: ".$autoErr->getMessage());
                }
            }

            $pipeline->complete($article->fresh(), 'quality_check', "Đã kiểm tra chất lượng bài viết (QA: {$score}/100).");
            $pipeline->complete($article->fresh(), 'done', 'Bài viết đã hoàn tất QA và sẵn sàng để duyệt.');

            // Đồng bộ kết quả & quyết toán credit 1 lần nếu bài thuộc BulkBatch
            app(\App\Services\Bulk\BulkGenerationService::class)->markItemCompleted($article->fresh());

            if ($transitionedToReview) {
                ArticleGenerated::dispatch($article->fresh(['keyword']));
            }

            Log::info("QA Validation Report for Article {$article->id}: ".json_encode($report));
        } else {
            // Không để bài bị kẹt mãi ở DRAFT khi AI QA lỗi: vẫn chạy Publish Gate Auto-Repair + Internal Link + QualityReport & chuyển sang REVIEW
            $mutationService->appendWarning(
                $article->id,
                'QA Validation Agent gặp lỗi, bài viết vẫn chạy tự sửa Publish Gate và chuyển sang chờ duyệt: '.($result->error ?? 'unknown'),
                'qa_degraded'
            );

            try {
                app(\App\Services\Quality\ArticleGateAutoRepairService::class)->repair(
                    article: $article->fresh(['keyword', 'website', 'brandKnowledge']),
                    allowAiRewrite: ! app()->environment('testing')
                );
                $article->refresh();

                if (! app()->environment('testing')) {
                    app(\App\Services\SEO\SafeInternalLinkInjectorService::class)->ensureMinimumInternalLinks(
                        $article->fresh(['keyword', 'website', 'wordpressSite']),
                        max(2, (int) config('quality.min_internal_links', 2)),
                        3
                    );
                    $article->refresh();
                }
            } catch (Throwable $repairErr) {
                Log::warning("Fallback ArticleGateAutoRepair skipped for Article {$article->id}: ".$repairErr->getMessage());
            }

            $qualityReportService->generate($article->fresh(['keyword', 'wordpressSite']));
            $transitionedToReview = $this->finalizeArticleToReview($article->fresh(), $mutationService, $taskService);
            $pipeline->fail($article->fresh(), 'quality_check', $result->error ?? 'QA Validation Agent failed.');

            // Bài vẫn đã hoàn tất viết & chuyển sang REVIEW -> đồng bộ trạng thái lô
            app(\App\Services\Bulk\BulkGenerationService::class)->markItemCompleted($article->fresh());

            if ($transitionedToReview) {
                ArticleGenerated::dispatch($article->fresh(['keyword']));
            }
            Log::warning("QA Validation Agent failed for Article {$article->id}: ".$result->error);
        }
    }

    /**
     * Xây dựng payload ngữ cảnh gửi cho QAValidationAgent.
     *
     * @return array<string, mixed>
     */
    protected function buildQaContext(Article $article): array
    {
        $keyword = $article->keyword->keyword ?? '';
        $wordCount = $article->word_count ?? 0;
        $density = 0;

        $rawHtml = (string) ($article->content ?? '');
        $plainText = trim(strip_tags($rawHtml));
        $contentLower = mb_strtolower($plainText);

        // Giữ marker heading để QA không "nhìn nhầm" thiếu H2/H3 sau khi strip_tags.
        $markedHtml = (string) preg_replace('/<h([23])\b[^>]*>(.*?)<\/h\1>/is', "\n[H$1] $2\n", $rawHtml);
        $qaText = trim(strip_tags($markedHtml));
        if (! empty($keyword) && $wordCount > 0) {
            $keywordCount = substr_count($contentLower, mb_strtolower($keyword));
            $density = ($keywordCount / $wordCount) * 100;
        }

        $h1Count = preg_match_all('/<h1\b/i', $rawHtml) ?: 0;
        $h2Count = preg_match_all('/<h2\b/i', $rawHtml) ?: 0;
        $h3Count = preg_match_all('/<h3\b/i', $rawHtml) ?: 0;
        $tableCount = preg_match_all('/<table\b/i', $rawHtml) ?: 0;
        $listCount = preg_match_all('/<(ul|ol)\b/i', $rawHtml) ?: 0;
        $linkCount = preg_match_all('/<a\s[^>]*href=/i', $rawHtml) ?: 0;
        $imgCount = preg_match_all('/<img\b/i', $rawHtml) ?: 0;
        $imgWithAltCount = preg_match_all('/<img\b[^>]*\balt\s*=\s*["\'][^"\']+["\']/i', $rawHtml) ?: 0;

        $brandFacts = [];
        if ($article->website) {
            try {
                $structured = app(BrandKnowledgeService::class)->extractStructuredContext(
                    $article->website,
                    $article->brand_knowledge_id
                );
                $brandFacts = [
                    'brand_name' => $structured['brand_name'] ?? '',
                    'industry_key' => $structured['industry_key'] ?? 'other',
                    'tier_a_verified_facts' => $structured['tier_a_verified_facts'] ?? [],
                    'unverified_fields' => $structured['unverified_fields'] ?? [],
                ];
            } catch (Throwable) {
                $brandFacts = [];
            }
        }

        return [
            'article_data' => [
                'keyword' => $keyword,
                'title' => $article->title,
                'seo_title' => $article->seo_title,
                'seo_title_length' => mb_strlen($article->seo_title ?? ''),
                'seo_description' => $article->seo_description,
                'seo_description_length' => mb_strlen($article->seo_description ?? ''),
                'brand_facts' => $brandFacts,
                'word_count' => $wordCount,
                'keyword_density_percentage' => round($density, 2),
                'has_faqs' => ! empty($article->faqs),
                'structure' => [
                    'h1_in_body' => $h1Count,
                    'h2_count' => $h2Count,
                    'h3_count' => $h3Count,
                    'table_count' => $tableCount,
                    'list_count' => $listCount,
                    'link_count' => $linkCount,
                    'image_count' => $imgCount,
                    'images_missing_alt' => max(0, $imgCount - $imgWithAltCount),
                ],
                'full_content' => mb_substr(trim((string) preg_replace('/[ \t\r\f\v]+/u', ' ', preg_replace('/\n\s*\n+/u', "\n", $qaText))), 0, 14000),
            ],
            'tenant_id' => $article->tenant_id,
            'workspace_id' => $article->workspace_id,
            'article_id' => $article->id,
            'keyword_id' => $article->keyword_id,
        ];
    }

    /**
     * Chuyển bài từ DRAFT sang REVIEW sau khi QA + Auto-Fix hoàn tất và chốt Task.
     */
    protected function finalizeArticleToReview(
        Article $article,
        ArticleMutationService $mutationService,
        TaskService $taskService
    ): bool {
        $transitioned = (bool) $mutationService->mutate($article->id, function (Article $locked) {
            if ($locked->status !== ArticleStatus::DRAFT) {
                return false;
            }

            $locked->status = ArticleStatus::REVIEW;
            if (empty($locked->review_token)) {
                $locked->generateReviewToken();
            }
            $locked->save();

            return true;
        });

        $task = Task::where('article_id', $article->id)
            ->where('status', '!=', TaskStatus::CANCELLED)
            ->latest('id')
            ->first();

        if ($task && $task->status !== TaskStatus::SUCCESS) {
            $taskService->completeTask($task, [
                'article_id' => $article->id,
                'title' => $article->title,
                'status' => ArticleStatus::REVIEW->value,
            ]);
        }

        return $transitioned;
    }

    public function failed(Throwable $exception): void
    {
        if ($article = Article::find($this->articleId)) {
            app(ArticlePipelineService::class)->fail($article, 'quality_check', $exception->getMessage());
        }
    }

    /**
     * Đối chiếu bằng code mọi evidence_quote trong báo cáo AI QA xem có thực sự xuất hiện trong bài viết không.
     *
     * @param  array<string, mixed>  $report
     * @return array{
     *     total_quotes_checked: int,
     *     verified_count: int,
     *     invalid_quotes: array<int, array{check: string, evidence_quote: string, reason: string}>,
     *     all_quotes_valid: bool
     * }
     */
    public function verifyEvidenceQuotes(Article $article, array $report): array
    {
        $corpusParts = array_filter([
            (string) ($article->title ?? ''),
            (string) ($article->seo_title ?? ''),
            (string) ($article->seo_description ?? ''),
            strip_tags((string) ($article->content ?? '')),
        ]);
        $normalizedCorpus = $this->normalizeForQuoteMatch(implode(' ', $corpusParts));

        $checks = is_array($report['checks'] ?? null) ? $report['checks'] : [];
        $total = 0;
        $verified = 0;
        $invalidQuotes = [];

        foreach ($checks as $idx => $checkItem) {
            if (! is_array($checkItem)) {
                continue;
            }
            if (! array_key_exists('evidence_quote', $checkItem)) {
                continue;
            }

            $checkName = (string) ($checkItem['key'] ?? $checkItem['name'] ?? $checkItem['criterion'] ?? ('check_'.$idx));
            $quote = trim((string) ($checkItem['evidence_quote'] ?? ''));

            if ($quote === '') {
                continue;
            }

            $total++;
            $normalizedQuote = $this->normalizeForQuoteMatch($quote);
            if ($normalizedQuote !== '' && str_contains($normalizedCorpus, $normalizedQuote)) {
                $verified++;
            } else {
                $invalidQuotes[] = [
                    'check' => $checkName,
                    'evidence_quote' => $quote,
                    'reason' => 'Trích đoạn evidence_quote không tồn tại trong nội dung hoặc metadata bài viết.',
                ];
            }
        }

        return [
            'total_quotes_checked' => $total,
            'verified_count' => $verified,
            'invalid_quotes' => $invalidQuotes,
            'all_quotes_valid' => empty($invalidQuotes),
        ];
    }

    protected function normalizeForQuoteMatch(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lower = mb_strtolower(trim($decoded), 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }
}
