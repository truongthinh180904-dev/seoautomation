<?php

namespace App\Jobs\AI;

use App\Agents\WritingAgent;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\TaskStatus;
use App\Jobs\Media\GenerateArticleImagesJob;
use App\Models\Article;
use App\Models\CompetitorAnalysis;
use App\Models\Keyword;
use App\Models\Task;
use App\Models\Website;
use App\Services\AI\FactSheetExtractorService;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Article\ArticlePipelineService;
use App\Services\Article\ContentStrategyService;
use App\Services\Billing\CreditLedgerService;
use App\Services\Brand\BrandKnowledgeService;
use App\Services\Cost\CostTrackingService;
use App\Services\Queue\TaskService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateArticleJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $backoff = [120, 300];

    public $timeout = 300;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'generate_article_'.$this->articleId;
    }

    public function __construct(
        public int $keywordId,
        public int $articleId
    ) {
        $this->onQueue('ai-writing');
    }

    public function handle(
        WritingAgent $agent,
        CostTrackingService $costTracking,
        ArticlePipelineService $pipeline,
        ArticleContentFormatter $formatter,
        CreditLedgerService $creditLedger,
        TaskService $taskService
    ): void {
        $article = Article::find($this->articleId);
        $keyword = Keyword::find($this->keywordId);

        if (! $article || ! $keyword) {
            return;
        }

        if ($article->tenant_id !== $keyword->tenant_id) {
            Log::error("GenerateArticleJob aborted: Tenant mismatch between article #{$article->id} and keyword #{$keyword->id}");

            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled' || $article->status === ArticleStatus::FAILED) {
            Log::info("GenerateArticleJob aborted: Article #{$article->id} was cancelled or failed.");

            return;
        }

        try {
            BelongsToTenant::setExecutionContext($article->tenant_id);
            BelongsToWorkspace::setExecutionContext($article->workspace_id);

            // Check Task and reserved credits
            $task = Task::where('article_id', $this->articleId)
                ->where('status', '!=', TaskStatus::CANCELLED)
                ->latest('id')
                ->first();

            if (! $task) {
                $task = Task::where('keyword_id', $this->keywordId)
                    ->where('status', '!=', TaskStatus::CANCELLED)
                    ->latest('id')
                    ->first();
                if ($task && ! $task->article_id) {
                    $task->update(['article_id' => $this->articleId]);
                }
            }

            $creditCost = (int) config('ai_costs.credits.standard_article', 20);

            if ($task) {
                $taskService->startTask($task, 'writing');
            }

            $isManagedByBulkBatch = ! empty(data_get($article->pipeline_status, 'content_brief.bulk_batch_id'));

            // Only check available credits if not already reserved by a Task or BulkBatch
            if (! $isManagedByBulkBatch && (! $task || $task->credits_reserved < $creditCost) && $article->workspace_id) {
                $creditLedger->checkCredits($article->workspace_id, $creditCost);
            }

            $pipeline->start($article, 'writing', 'AI đang viết nội dung chính.');

            $competitorAnalyses = CompetitorAnalysis::where('keyword_id', $this->keywordId)
                ->where('analysis_completed', true)
                ->get();

            $semanticKeywords = [];
            $entities = [];
            $faqs = [];

            foreach ($competitorAnalyses as $comp) {
                if (is_array($comp->semantic_keywords)) {
                    $semanticKeywords = array_merge($semanticKeywords, $comp->semantic_keywords);
                }
                if (is_array($comp->semantic_entities)) {
                    $entities = array_merge($entities, $comp->semantic_entities);
                }
                if (is_array($comp->faqs)) {
                    $faqs = array_merge($faqs, $comp->faqs);
                }
            }

            // Kết hợp dữ liệu từ 5-Step Strategy Analysis & Brand Knowledge
            $brief = (array) (data_get($article->pipeline_status, 'content_brief')
                ?? data_get($article->outline, 'content_brief')
                ?? []);
            $brandKnowledgeId = $article->brand_knowledge_id
                ?: (isset($brief['brand_knowledge_id']) ? (int) $brief['brand_knowledge_id'] : null);
            $brandKnowledgeService = app(BrandKnowledgeService::class);
            $strategyService = app(ContentStrategyService::class);
            $factSheetService = app(FactSheetExtractorService::class);

            $brandModel = null;
            if ($brandKnowledgeId) {
                $brandModel = \App\Models\BrandKnowledgeBase::withoutGlobalScopes()
                    ->where('id', $brandKnowledgeId)
                    ->where('workspace_id', $article->workspace_id)
                    ->first();
            }

            $website = $article->website
                ?: ($article->website_id ? Website::find($article->website_id) : null)
                ?: ($brandModel?->website_id ? Website::find($brandModel->website_id) : null)
                ?: ($article->workspace_id ? Website::where('workspace_id', $article->workspace_id)->latest('id')->first() : null);

            if ($website && ! $article->website_id) {
                $article->forceFill(['website_id' => $website->id])->save();
            }

            if (! $brandModel && $website && $article->workspace) {
                $brandModel = $brandKnowledgeService->getForWebsite($article->workspace, $website->id, $brandKnowledgeId);
            }

            $brandContext = $website
                ? $brandKnowledgeService->buildPromptContext($website, $brandModel?->id ?? $brandKnowledgeId, $keyword->keyword)
                : '';

            $verifiedFactsBlock = app(\App\Services\Quality\ArticleFactVerificationService::class)
                ->buildVerifiedFactsPromptBlock($article, $brandModel);
            // Nếu đã có verifiedFactsBlock đầy đủ từ article_facts + brand verified, bỏ qua factSheetBlock thô để tránh lặp token
            if ($verifiedFactsBlock !== '' && str_contains($verifiedFactsBlock, '[Fact #')) {
                $factSheetBlock = $verifiedFactsBlock;
            } else {
                $factSheet = $factSheetService->buildFactSheet($keyword->keyword, $competitorAnalyses, $brandModel);
                $factSheetBlock = $factSheetService->buildPromptBlock($factSheet);
                if ($verifiedFactsBlock !== '') {
                    $factSheetBlock .= "\n\n".$verifiedFactsBlock;
                }
            }

            $styleBlueprintBlock = '';
            $styleBlueprint = $brandModel?->getStyleBlueprint();
            if (! empty($styleBlueprint) && class_exists(\App\Services\Brand\StyleProfileExtractorService::class)) {
                $styleBlueprintBlock = app(\App\Services\Brand\StyleProfileExtractorService::class)
                    ->buildPromptBlock($styleBlueprint);
            }

            $strategyAnalysis = (array) (data_get($article->outline, 'strategy_analysis') ?? []);
            if (empty($strategyAnalysis) && $website) {
                $strategyAnalysis = $strategyService->analyzeBeforeWriting($website, $keyword, $brief);
            }
            $strategyBlock = ! empty($strategyAnalysis)
                ? $strategyService->buildStrategyPromptBlock($strategyAnalysis)
                : '';

            $strategySemantic = (array) data_get($strategyAnalysis, 'step_2_keyword_analysis.semantic_keywords', []);
            $strategySecondary = (array) data_get($strategyAnalysis, 'step_2_keyword_analysis.secondary_keywords', []);
            $strategyEntities = (array) data_get($strategyAnalysis, 'step_2_keyword_analysis.related_entities', []);
            $outlineFaqs = (array) data_get($article->outline, 'faqs', []);

            $semanticKeywords = array_values(array_unique(array_merge($semanticKeywords, $strategySecondary, $strategySemantic)));
            $entities = array_values(array_unique(array_merge($entities, $strategyEntities)));
            $faqs = ! empty($outlineFaqs) ? $outlineFaqs : $faqs;

            $userTargetWordCount = (int) ($brief['target_word_count'] ?? 0);
            $resolvedTargetWordCount = $userTargetWordCount > 0
                ? $userTargetWordCount
                : ((int) ($keyword->target_word_count ?? 0) > 0
                    ? (int) $keyword->target_word_count
                    : (int) (data_get($strategyAnalysis, 'step_4_content_strategy.target_word_count') ?: 1800));
            $specialRequirements = (string) ($brief['special_requirements'] ?? $keyword->brief_notes ?? '');

            $hasVerifiedAuthor = $brandModel !== null && (
                (! empty($brandModel->eeat_credentials['expert_team']) && count(array_filter((array) $brandModel->eeat_credentials['expert_team'])) > 0)
                || ! empty(trim((string) ($brandModel->eeat_credentials['content_reviewer'] ?? '')))
            );

            $resolvedContentType = (string) ($brief['content_type']
                ?? data_get($strategyAnalysis, 'step_4_content_strategy.content_type')
                ?? '');
            $playbookRegistry = app(\App\Services\Brand\EditorialStylePlaybookRegistry::class);
            $editorialPlaybookBlock = $playbookRegistry->buildPromptBlock(
                $playbookRegistry->resolveForBrand($brandModel, $resolvedContentType !== '' ? $resolvedContentType : null)
            );
            $memoryService = app(\App\Services\Memory\WorkspaceKnowledgeMemoryService::class);
            $memoryBlock = $memoryService->buildMemoryPromptBlock($article, $brandModel);

            $context = [
                'keyword' => $keyword->keyword,
                'outline' => $article->outline,
                'semantic_keywords' => $semanticKeywords,
                'entities' => $entities,
                'faqs' => $faqs,
                'competitor_data' => $competitorAnalyses->toArray(),
                'brand_context' => $brandContext,
                'strategy_block' => $strategyBlock,
                'fact_sheet_block' => $factSheetBlock,
                'style_blueprint_block' => $styleBlueprintBlock,
                'editorial_playbook_block' => $editorialPlaybookBlock,
                'memory_block' => $memoryBlock,
                'has_verified_author' => $hasVerifiedAuthor,
                'quality_tier' => $brief['quality_tier'] ?? null,
                'content_type' => $resolvedContentType !== '' ? $resolvedContentType : null,
                'article_id' => $this->articleId,
                'keyword_id' => $this->keywordId,
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'target_word_count' => $resolvedTargetWordCount,
                'brief_notes' => $specialRequirements,
                'must_include_points' => $keyword->must_include_points ?? [],
                'avoid_topics' => $keyword->avoid_topics ?? [],
            ];

            $result = $agent->execute($context);

            if (! $result->success) {
                throw new \RuntimeException($result->error ?? 'WritingAgent failed');
            }

            $data = $result->data;
            $content = $formatter->normalize($data['content'], $data['title']);

            // Giai đoạn 2 — Editorial Polish Pass (chỉ chạy cho bài Pillar/Premium/Commercial, khóa cứng số liệu & schema)
            if (! app()->environment('testing')) {
                $polishService = app(\App\Services\Quality\EditorialPolishService::class);
                if ($polishService->shouldPolish($article, $brief['quality_tier'] ?? null, $resolvedContentType !== '' ? $resolvedContentType : null)) {
                    $polished = $polishService->polish($article, $content, $brandModel, $resolvedContentType !== '' ? $resolvedContentType : null);
                    if ($polished['applied']) {
                        $content = $polished['html'];
                    }
                }
            }

            $rawInternalLinks = $keyword->meta['internal_links'] ?? null;
            if (empty($rawInternalLinks)) {
                $opps = (array) data_get($strategyAnalysis, 'step_4_content_strategy.internal_link_opportunities', []);
                if (empty($opps)) {
                    $opps = $memoryService->findRelatedArticlesForInternalLinks($article, 3);
                }
                if (! empty($opps)) {
                    $pairs = [];
                    foreach ($opps as $opp) {
                        if (! empty($opp['anchor']) && ! empty($opp['url'])) {
                            $pairs[] = $opp['anchor'].'|'.$opp['url'];
                        }
                    }
                    $rawInternalLinks = implode(', ', $pairs);
                }
            }
            [$content, $internalLinks] = $formatter->insertInternalLinks($content, $rawInternalLinks);

            $article->update([
                'title' => $data['title'],
                'content' => $content,
                'excerpt' => $data['excerpt'],
                'word_count' => $formatter->wordCount($content),
                'internal_links' => ! empty($internalLinks) ? $internalLinks : $article->internal_links,
                'ai_provider' => $data['ai_provider'] ?? 'openai',
                'ai_model' => $data['ai_model'] ?? null,
                'ai_tokens_used' => $result->tokensUsed,
                'ai_cost_usd' => $data['ai_cost_usd'] ?? 0,
                'duplicate_check_hash' => $data['duplicate_check_hash'] ?? null,
            ]);

            // Hậu kiểm tính chính xác & chống bịa đặt ngay sau khi viết xong (rớt là đánh dấu chặn đăng)
            try {
                if (class_exists(\App\Services\Quality\TrustAndFactVerificationService::class)) {
                    $factCheck = app(\App\Services\Quality\TrustAndFactVerificationService::class)->verifyArticle(
                        $article->fresh(['website', 'brandKnowledge', 'keyword']),
                        $strategyAnalysis
                    );
                    $factPassed = (bool) ($factCheck['is_clean'] ?? false)
                        && empty($factCheck['claim_violations'] ?? [])
                        && empty($factCheck['critical_errors'] ?? []);

                    $freshStatus = (array) ($article->fresh()->pipeline_status ?? []);
                    $freshStatus['post_writing_fact_check'] = [
                        'passed' => $factPassed,
                        'is_clean' => (bool) ($factCheck['is_clean'] ?? false),
                        'critical_errors' => $factCheck['critical_errors'] ?? [],
                        'claim_violations' => $factCheck['claim_violations'] ?? [],
                        'warnings' => $factCheck['warnings'] ?? [],
                        'checked_at' => now()->toIso8601String(),
                    ];

                    $updateAfterFact = ['pipeline_status' => $freshStatus];
                    if (! $factPassed) {
                        $updateAfterFact['status'] = ArticleStatus::REVIEW;
                        Log::warning("Post-writing fact verification blocked Article #{$article->id}", [
                            'critical_errors' => $factCheck['critical_errors'] ?? [],
                            'violations' => $factCheck['claim_violations'] ?? [],
                        ]);
                    }
                    $article->forceFill($updateAfterFact)->save();
                }
            } catch (Throwable $factErr) {
                Log::warning("Post-writing fact verification error for Article #{$article->id}: ".$factErr->getMessage());
            }

            // Đối chiếu hậu kiểm với article_facts + dữ liệu doanh nghiệp đã xác minh (không có căn cứ -> chặn đăng)
            try {
                $groundingCheck = app(\App\Services\Quality\ArticleFactVerificationService::class)
                    ->verifyArticleGroundedAgainstFacts(
                        $article->fresh(['website', 'brandKnowledge', 'keyword']),
                        $brandModel
                    );
                if (! ($groundingCheck['passed'] ?? true)) {
                    $article->forceFill(['status' => ArticleStatus::REVIEW])->save();
                    Log::warning("Post-writing article_facts grounding blocked Article #{$article->id}", [
                        'ungrounded_claims' => $groundingCheck['ungrounded_claims'] ?? [],
                    ]);
                }
            } catch (Throwable $groundErr) {
                Log::warning("Post-writing article_facts grounding error for Article #{$article->id}: ".$groundErr->getMessage());
            }

            $pipeline->complete($article->fresh(), 'writing', 'Đã viết nội dung bài và hậu kiểm tính chính xác.');

            if ($task && $task->credits_reserved > 0) {
                $taskService->updateProgress($task, 70, 'writing_done');
            } elseif (! $isManagedByBulkBatch && $article->workspace_id) {
                // If not managed by a task or bulk batch with reserved credits, deduct directly
                $creditLedger->deductCredits(
                    $article->workspace_id,
                    $creditCost,
                    'article',
                    $article->id,
                    sprintf('deduct:%d:article:%d:generation', $article->workspace_id, $article->id),
                    ['job' => 'GenerateArticleJob', 'keyword_id' => $this->keywordId],
                    false
                );
            }

            $costTracking->incrementGeneratedArticle($article->tenant_id);

            // Ghi log token & chi phí thật của bước viết bài vào pipeline_status.step_costs (không cộng đúp cột tổng)
            app(\App\Services\Cost\ArticleCostGuardService::class)->recordStepCost(
                articleId: $article->id,
                step: 'writing',
                tokens: (int) ($result->tokensUsed ?? 0),
                costUsd: (float) ($data['ai_cost_usd'] ?? 0.0),
                provider: $data['ai_provider'] ?? 'openai',
                model: $data['ai_model'] ?? null,
                incrementArticleTotals: false
            );

            // Chạy tuần tự: OptimizeInternalLinksJob -> GenerateArticleImagesJob -> GenerateSeoMetadataJob -> QAValidationJob
            // Tránh hoàn toàn race condition ghi đè articles.content giữa job ảnh và job internal link.
            if (class_exists('App\Jobs\AI\OptimizeInternalLinksJob')) {
                OptimizeInternalLinksJob::dispatch($this->articleId, continueToImages: true)->onQueue('ai-writing');
            } else {
                GenerateArticleImagesJob::dispatch($this->articleId, continuePipeline: true)->onQueue('imports');
            }
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);
        }
    }

    public function failed(Throwable $exception): void
    {
        $article = Article::find($this->articleId);
        if ($article) {
            app(ArticlePipelineService::class)->fail($article, 'writing', $exception->getMessage());
            app(\App\Services\Bulk\BulkGenerationService::class)->markItemFailed($article, $exception->getMessage());

            $article->update([
                'status' => ArticleStatus::FAILED,
                'review_notes' => 'Writing generation failed: '.$exception->getMessage(),
            ]);

            $article->keyword?->update(['status' => KeywordStatus::FAILED]);
        }

        if ($task = Task::where('article_id', $this->articleId)->where('status', '!=', TaskStatus::CANCELLED)->latest('id')->first()
            ?: Task::where('keyword_id', $this->keywordId)->where('status', '!=', TaskStatus::CANCELLED)->latest('id')->first()) {
            app(TaskService::class)->failTask($task, $exception->getMessage());
        }
    }
}
