<?php

namespace App\Jobs\AI;

use App\Agents\InternalLinkingAgent;
use App\Enums\ArticleStatus;
use App\Jobs\Media\GenerateArticleImagesJob;
use App\Models\Article;
use App\Models\InternalLink;
use App\Services\Article\ArticleMutationService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\SEO\InternalLinkingService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class OptimizeInternalLinksJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $backoff = [60, 180];

    public $timeout = 180;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'optimize_internal_links_'.$this->articleId;
    }

    public function __construct(
        public int $articleId,
        public bool $continueToImages = true
    ) {
        $this->onQueue('ai-writing');
    }

    public function handle(
        InternalLinkingAgent $agent,
        InternalLinkingService $linkingService,
        ?ArticleMutationService $mutationService = null,
        ?ArticleCostGuardService $costGuard = null
    ): void {
        $mutationService = $mutationService ?? app(ArticleMutationService::class);
        $costGuard = $costGuard ?? app(ArticleCostGuardService::class);
        $article = Article::with(['keyword', 'wordpressSite'])->find($this->articleId);

        if (! $article) {
            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled' || $article->status === ArticleStatus::FAILED) {
            Log::info("OptimizeInternalLinksJob aborted: Article #{$article->id} was cancelled or failed.");

            return;
        }

        try {
            BelongsToTenant::setExecutionContext($article->tenant_id);
            BelongsToWorkspace::setExecutionContext($article->workspace_id);

            if ($costGuard->isOverBudget($article)) {
                $mutationService->appendWarning(
                    $article->id,
                    'Bỏ qua tối ưu Internal Link bằng AI do chi phí bài viết đã đạt trần cho phép.',
                    'internal_links_skipped_budget'
                );
            } else {
                $relatedPosts = [];

                if ($article->wordpressSite) {
                    $relatedPostsRaw = $linkingService->fetchRelatedPosts($article->wordpressSite, $article->keyword->keyword ?? '');
                    if (! empty($relatedPostsRaw)) {
                        $relatedPosts = array_map(function ($post) {
                            return [
                                'id' => $post['id'] ?? '',
                                'title' => is_array($post['title']) ? ($post['title']['rendered'] ?? '') : ($post['title'] ?? ''),
                                'url' => $post['link'] ?? '',
                            ];
                        }, $relatedPostsRaw);
                    }
                }

                // Fallback Light RAG Memory (Giai đoạn 4): lấy bài liên quan từ chính kho bài viết Workspace khi chưa gắn WP hoặc WP trống
                if (empty($relatedPosts)) {
                    $memoryLinks = app(\App\Services\Memory\WorkspaceKnowledgeMemoryService::class)
                        ->findRelatedArticlesForInternalLinks($article, 4);

                    if (! empty($memoryLinks)) {
                        $relatedPosts = array_map(static fn (array $item): array => [
                            'id' => $item['article_id'],
                            'title' => $item['title'],
                            'url' => $item['url'],
                        ], $memoryLinks);
                    }
                }

                // Lọc lại tất cả ứng viên Internal Link: CHỈ giữ URL thực sự trả về HTTP 200 thật
                if (! empty($relatedPosts)) {
                    $urlVerifier = app(\App\Services\Security\LiveUrlVerifierService::class);
                    $relatedPosts = array_values(array_filter($relatedPosts, static function (array $post) use ($urlVerifier): bool {
                        $u = trim((string) ($post['url'] ?? ''));

                        return $u !== '' && str_starts_with($u, 'http') && $urlVerifier->isLive200($u);
                    }));
                }

                if (! empty($relatedPosts)) {
                    $allowedUrls = array_map(
                        static fn (array $p): string => rtrim(strtolower(trim((string) ($p['url'] ?? ''))), '/'),
                        $relatedPosts
                    );

                    $context = [
                        'article_content' => $article->content,
                        'related_posts' => $relatedPosts,
                        'tenant_id' => $article->tenant_id,
                        'workspace_id' => $article->workspace_id,
                        'article_id' => $article->id,
                        'keyword_id' => $article->keyword_id,
                    ];

                    // Gọi AI hoàn toàn NGOÀI lock để không giữ lock khi chờ API
                    $result = $agent->execute($context);

                    if ($result->success) {
                        $data = $result->data;
                        if (! empty($data['content']) && $data['content'] !== $article->content) {
                            $formatter = app(\App\Services\Article\ArticleContentFormatter::class);
                            $newContent = $formatter->convertMarkdownLinksToHtml((string) $data['content']);

                            // Gỡ bỏ bất kỳ link mới nào AI tự chế/gõ sai slug không nằm trong danh sách URL HTTP 200 hợp lệ
                            $originalHrefs = [];
                            if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']+)\1/iu', (string) $article->content, $origM)) {
                                foreach ($origM[2] as $oh) {
                                    $originalHrefs[] = rtrim(strtolower(trim(html_entity_decode($oh, ENT_QUOTES | ENT_HTML5, 'UTF-8'))), '/');
                                }
                            }
                            $newContent = (string) preg_replace_callback(
                                '/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']+)\1[^>]*>([\s\S]*?)<\/a>/iu',
                                static function (array $m) use ($allowedUrls, $originalHrefs): string {
                                    $norm = rtrim(strtolower(trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'))), '/');
                                    if (in_array($norm, $allowedUrls, true) || in_array($norm, $originalHrefs, true)) {
                                        return $m[0];
                                    }

                                    return $m[3];
                                },
                                $newContent
                            );

                            // Kiểm tra cấu trúc bảng & toàn vẹn ngữ nghĩa sau khi chèn link; hỏng thì GIỮ BẢN CŨ
                            $coherence = app(\App\Services\Quality\ContentCoherenceValidator::class)->analyze($newContent);
                            if ($coherence['passed']) {
                                $addedLinks = array_values(array_filter(array_map(static fn ($l): ?array => is_array($l) && ! empty($l['url']) ? [
                                    'url' => (string) $l['url'],
                                    'anchor' => (string) ($l['anchor_text'] ?? $l['anchor'] ?? ''),
                                ] : null, (array) ($data['links_added'] ?? []))));

                                $mutationService->mutate($article->id, function (Article $locked) use ($newContent, $addedLinks) {
                                    $locked->content = $newContent;
                                    if (! empty($addedLinks)) {
                                        $locked->internal_links = $addedLinks;
                                    }
                                    $locked->save();
                                });
                            } else {
                                Log::warning("OptimizeInternalLinksJob rejected corrupted HTML for Article #{$article->id}, keeping original.", [
                                    'issues' => $coherence['issues'],
                                ]);
                            }
                        }

                        if (! empty($data['links_added']) && ! empty($article->wordpress_site_id)) {
                            foreach ($data['links_added'] as $link) {
                                InternalLink::firstOrCreate([
                                    'source_article_id' => $article->id,
                                    'target_url' => $link['url'] ?? '',
                                ], [
                                    'tenant_id' => $article->tenant_id,
                                    'wordpress_site_id' => $article->wordpress_site_id,
                                    'anchor_text' => $link['anchor_text'] ?? '',
                                    'is_placed' => true,
                                ]);
                            }
                        }

                        if (($result->tokensUsed ?? 0) > 0 || ! empty($data['ai_cost_usd'])) {
                            $costGuard->recordStepCost(
                                articleId: $article->id,
                                step: 'internal_links',
                                tokens: (int) ($result->tokensUsed ?? 0),
                                costUsd: (float) ($data['ai_cost_usd'] ?? 0.0),
                                provider: $data['ai_provider'] ?? null,
                                model: $data['ai_model'] ?? null
                            );
                        }
                    } else {
                        $mutationService->appendWarning(
                            $article->id,
                            'Tối ưu Internal Link không thành công ('.($result->error ?? 'unknown').'), bài viết tiếp tục đi qua các bước tiếp theo.',
                            'internal_links_degraded'
                        );
                    }

                    // Fallback an toàn đa ngành: nếu sau bước AI bài vẫn chưa đủ số internal link tối thiểu -> chèn ngữ cảnh bằng URL HTTP 200 đã xác minh
                    if (! app()->environment('testing')) {
                        app(\App\Services\SEO\SafeInternalLinkInjectorService::class)->ensureMinimumInternalLinks(
                            $article->fresh(['keyword', 'website', 'wordpressSite']),
                            max(2, (int) config('quality.min_internal_links', 2)),
                            3
                        );
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('OptimizeInternalLinksJob failed: '.$e->getMessage());
            $mutationService->appendWarning(
                $article->id,
                'Tối ưu Internal Link gặp lỗi, bài viết vẫn tiếp tục xử lý: '.$e->getMessage(),
                'internal_links_degraded'
            );
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);

            $freshArticle = Article::find($this->articleId);
            $isCancelled = ! $freshArticle
                || data_get($freshArticle->pipeline_status, 'current') === 'cancelled'
                || $freshArticle->status === ArticleStatus::FAILED;

            if (! $isCancelled) {
                if ($this->continueToImages && class_exists(GenerateArticleImagesJob::class)) {
                    GenerateArticleImagesJob::dispatch($this->articleId, continuePipeline: true)->onQueue('imports');
                } elseif (class_exists(GenerateSeoMetadataJob::class)) {
                    GenerateSeoMetadataJob::dispatch($this->articleId)->onQueue('ai-writing');
                }
            }
        }
    }
}
