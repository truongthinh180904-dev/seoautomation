<?php

namespace App\Jobs\Publishing;

use App\DTOs\PublishingDTO;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Exceptions\WordPress\WordPressPublishException;
use App\Jobs\Media\DownloadImageJob;
use App\Jobs\Media\UploadToWordPressMediaJob;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Models\PublishingLog;
use App\Models\WordPressSite;
use App\Services\Article\ArticlePipelineService;
use App\Services\Quality\YmylPolicyService;
use App\Services\WordPress\WordPressPreflightCheckService;
use App\Services\WordPress\WordPressPublishService;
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

class PublishToWordPressJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 5;

    public $backoff = [30, 60, 120, 300, 600];

    public $timeout = 120;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'publish_article_'.$this->articleId;
    }

    public function __construct(
        public int $articleId,
        public int $wordpressSiteId
    ) {
        $this->onQueue('publishing');
    }

    public function handle(
        WordPressPublishService $publishService,
        WordPressPreflightCheckService $preflight,
        ArticlePipelineService $pipeline
    ): void {
        $startTime = microtime(true);
        $article = Article::with('wordpressSite')->find($this->articleId);

        if (! $article) {
            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled') {
            Log::info("PublishToWordPressJob aborted: Article #{$article->id} was cancelled.");

            return;
        }

        if ($article->status === ArticleStatus::PUBLISHED) {
            return;
        }

        if ($article->status !== ArticleStatus::APPROVED && $article->status !== ArticleStatus::PUBLISHING) {
            $pipeline->fail($article, 'publishing', 'Article is not approved for publishing.');
            Log::warning("PublishToWordPressJob aborted: Article {$article->id} is not APPROVED (status: {$article->status->value})");

            return;
        }

        $ymylPolicy = app(YmylPolicyService::class);
        if ($ymylPolicy->isYmylArticle($article) && (! filled($article->reviewed_by) || ! filled($article->approved_at))) {
            $message = 'Bài viết ngành YMYL bắt buộc phải có người duyệt trước khi xuất bản.';
            $pipeline->fail($article, 'publishing', $message);
            $article->update([
                'status' => ArticleStatus::REVIEW,
                'review_notes' => $message,
            ]);
            Log::warning("PublishToWordPressJob aborted: YMYL article #{$article->id} lacks explicit human approval.");

            return;
        }

        try {
            BelongsToTenant::setExecutionContext($article->tenant_id);
            BelongsToWorkspace::setExecutionContext($article->workspace_id);

            $pipeline->start($article, 'publishing', 'Đang chuẩn bị đăng WordPress.');

            $site = $article->wordpressSite;
            if (! $site && $this->wordpressSiteId) {
                $site = WordPressSite::where('tenant_id', $article->tenant_id)->find($this->wordpressSiteId);
            }

            if (! $site || $site->tenant_id !== $article->tenant_id) {
                $pipeline->fail($article, 'publishing', 'No valid WordPress site configured for this tenant.');
                Log::warning("PublishToWordPressJob aborted: Invalid or cross-tenant WordPress site for article {$article->id}");

                return;
            }

            if ($article->workspace_id && $site->workspace_id && $site->workspace_id !== $article->workspace_id) {
                $pipeline->fail($article, 'publishing', 'WordPress site belongs to a different workspace.');
                Log::warning("PublishToWordPressJob aborted: Workspace mismatch between article {$article->id} and site {$site->id}");

                return;
            }

            $article->update(['status' => ArticleStatus::PUBLISHING]);

            $mediaAssets = MediaAsset::query()
                ->where('article_id', $article->id)
                ->whereIn('metadata->role', ['featured', 'inline'])
                ->get();
            $featuredAsset = $mediaAssets->first(fn (MediaAsset $asset) => ($asset->metadata['role'] ?? null) === 'featured')
                ?? $mediaAssets->first(function (MediaAsset $asset) use ($article): bool {
                    if (! $article->featured_image_url) {
                        return false;
                    }

                    return in_array(
                        $article->featured_image_url,
                        \App\Services\Article\ArticleMutationService::collectAssetUrlVariants($asset),
                        true
                    ) || $asset->wordpress_media_url === $article->featured_image_url;
                })
                ?? $mediaAssets->first(fn (MediaAsset $asset) => filled($asset->wordpress_media_id));

            $pendingAssets = $mediaAssets->filter(fn (MediaAsset $asset) => $asset->status->value === 'pending');
            if ($pendingAssets->isNotEmpty()) {
                $pipeline->start($article, 'media_download', 'Đang tải ảnh từ Excel trước khi đăng.');
                $pendingAssets->each(fn (MediaAsset $asset) => DownloadImageJob::dispatch($asset->id)->onQueue('imports'));

                $article->update([
                    'status' => ArticleStatus::APPROVED,
                    'review_notes' => 'Image download queued before publishing.',
                ]);

                return;
            }

            $downloadedAssets = $mediaAssets->filter(fn (MediaAsset $asset) => $asset->status->value === 'downloaded' && ! $asset->wordpress_media_id);
            if ($downloadedAssets->isNotEmpty()) {
                $pipeline->start($article, 'media_upload', 'Đang đưa ảnh lên WordPress trước khi đăng.');
                $downloadedAssets->each(fn (MediaAsset $asset) => UploadToWordPressMediaJob::dispatch($asset->id, $site->id)->onQueue('publishing'));

                $article->update([
                    'status' => ArticleStatus::APPROVED,
                    'review_notes' => 'Image upload queued before publishing.',
                ]);

                return;
            }

            if ($featuredAsset?->wordpress_media_id) {
                $article->image_assets = array_merge($article->image_assets ?? [], [
                    'featured' => [
                        'media_asset_id' => $featuredAsset->id,
                        'wordpress_media_id' => $featuredAsset->wordpress_media_id,
                        'wordpress_media_url' => $featuredAsset->wordpress_media_url,
                    ],
                ]);
                $article->save();
            }

            $preflightResult = $preflight->runAll($article, $site);
            if (! $preflightResult['passed']) {
                $connectionFailed = collect($preflightResult['checks'] ?? [])
                    ->contains(fn ($check) => ($check['key'] ?? '') === 'wordpress_connection' && ! ($check['passed'] ?? true));

                if ($connectionFailed) {
                    $pipeline->fail($article, 'publishing', 'WordPress connection check failed.');

                    throw new WordPressPublishException('WordPress preflight connection check failed');
                }

                $pipeline->fail($article, 'publishing', 'WordPress preflight failed.');
                $article->update([
                    'status' => ArticleStatus::FAILED,
                    'quality_report' => array_merge($article->quality_report ?? [], ['wordpress_preflight' => $preflightResult]),
                    'review_notes' => 'WordPress preflight failed.',
                ]);

                return;
            }

            $dto = new PublishingDTO(
                title: $article->title,
                content: $this->contentWithInlineImages($article),
                publishStatus: $article->wp_status ?: ($article->scheduled_publish_at ? 'future' : 'publish'),
                excerpt: $article->excerpt,
                slug: $article->wp_slug ?: $article->slug,
                authorId: $article->wp_author_id ?: $site->default_author_id,
                categoryIds: $article->wp_category_ids ?: array_filter([$site->default_category_id]),
                tagIds: $article->wp_tag_ids ?: [],
                tagNames: $article->wp_tag_names ?: [],
                featuredMediaId: data_get($article->image_assets, 'featured.wordpress_media_id'),
                seoTitle: $article->seo_title,
                seoDescription: $article->seo_description,
                scheduledAt: $article->scheduled_publish_at ? $article->scheduled_publish_at->toIso8601String() : null,
                postType: $article->wp_post_type ?: 'post',
                canonicalUrl: $article->canonical_url
            );

            $result = $publishService->publish($dto, $site);

            $article->update([
                'status' => ArticleStatus::PUBLISHED,
                'wordpress_post_id' => $result['post_id'],
                'wordpress_post_url' => $result['url'],
                'published_at' => now(),
            ]);
            $article->keyword?->update([
                'status' => KeywordStatus::COMPLETED,
                'processed_at' => now(),
            ]);
            $pipeline->complete($article->fresh(), 'publishing', 'Đăng WordPress thành công.');
            $pipeline->complete($article->fresh(), 'done', 'Bài viết đã được đăng.');

            PublishingLog::create([
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'article_id' => $article->id,
                'wordpress_site_id' => $site->id,
                'wordpress_post_id' => $result['post_id'],
                'attempt_number' => $this->attempts(),
                'status' => 'success',
                'http_status_code' => 200, // or 201
                'published_url' => $result['url'],
                'wordpress_edit_url' => $result['edit_url'] ?? null,
                'duration_ms' => (int) round((microtime(true) - $startTime) * 1000),
            ]);
        } catch (Throwable $e) {
            Log::error("PublishToWordPressJob attempt {$this->attempts()} failed for article #{$article->id}: ".$e->getMessage());
            throw $e;
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);
        }
    }

    public function failed(Throwable $exception): void
    {
        $article = Article::find($this->articleId);
        if ($article) {
            app(ArticlePipelineService::class)->fail($article, 'publishing', $exception->getMessage());

            $article->update(['status' => ArticleStatus::FAILED, 'review_notes' => 'Publishing failed: '.$exception->getMessage()]);

            PublishingLog::create([
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'article_id' => $article->id,
                'wordpress_site_id' => $this->wordpressSiteId,
                'attempt_number' => $this->attempts(),
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'duration_ms' => 0,
            ]);
        }
    }

    private function contentWithInlineImages(Article $article): string
    {
        $content = (string) $article->content;

        // 1. Thay mọi URL ảnh local (/storage/..., localhost:8000/storage/...) & source_url sang wordpress_media_url đã upload
        $uploadedAssets = MediaAsset::query()
            ->where('article_id', $article->id)
            ->whereNotNull('wordpress_media_url')
            ->orderBy('id')
            ->get();

        foreach ($uploadedAssets as $uploadedAsset) {
            $wpUrl = trim((string) $uploadedAsset->wordpress_media_url);
            if ($wpUrl === '') {
                continue;
            }
            foreach (\App\Services\Article\ArticleMutationService::collectAssetUrlVariants($uploadedAsset) as $oldUrl) {
                if ($oldUrl === $wpUrl) {
                    continue;
                }
                $escapedOld = e($oldUrl);
                if (str_contains($content, $escapedOld) || str_contains($content, $oldUrl)) {
                    $content = str_replace([$escapedOld, $oldUrl], e($wpUrl), $content);
                }
            }
        }

        // Loại bỏ mọi thẻ <figure> trùng lặp URL nếu có trước khi đẩy lên WordPress
        $content = \App\Services\Article\ArticleMutationService::deduplicateImagesInHtml($content);

        // 2. Chỉ chèn thêm các ảnh inline đã upload lên WordPress nếu chưa xuất hiện trong nội dung
        $inlineAssets = $uploadedAssets->filter(fn (MediaAsset $a) => ($a->metadata['role'] ?? null) === 'inline')->values();

        $totalInline = $inlineAssets->count();
        preg_match_all('/<\/h2>/i', $content, $h2Matches);
        $totalH2 = count($h2Matches[0] ?? []);
        $usableH2 = ($totalH2 > $totalInline && $totalH2 > 3) ? ($totalH2 - 1) : max(1, $totalH2);

        foreach ($inlineAssets as $index => $asset) {
            $wpUrl = (string) $asset->wordpress_media_url;
            if (str_contains($content, $wpUrl) || str_contains($content, e($wpUrl))) {
                continue;
            }

            $cleanAlt = \App\Services\Article\ArticleMutationService::sanitizeMediaText((string) ($asset->alt_text ?? ''));
            $alt = e($cleanAlt !== '' ? $cleanAlt : ($article->focus_keyword ?: $article->title));
            $cleanCaption = \App\Services\Article\ArticleMutationService::sanitizeMediaText((string) ($asset->caption ?? ''));
            $caption = e($cleanCaption);
            $figure = '<figure class="wp-block-image"><img src="'.e($wpUrl).'" alt="'.$alt.'" />';

            if ($caption !== '') {
                $figure .= '<figcaption>'.$caption.'</figcaption>';
            }

            $figure .= '</figure>';

            $plannedH2Index = (int) data_get($asset->metadata, 'target_h2_index', 0);
            if ($plannedH2Index <= 0) {
                $plannedH2Index = (int) floor(($index * $usableH2) / max(1, $totalInline)) + 1;
            }

            $content = $this->insertFigureAfterHeading($content, $figure, $plannedH2Index);
        }

        // Embed FAQ Schema JSON-LD if FAQs exist and not already embedded
        if (! empty($article->faqs) && is_array($article->faqs) && ! str_contains($content, 'FAQPage')) {
            $mainEntity = [];
            foreach ($article->faqs as $faq) {
                if (! empty($faq['question']) && ! empty($faq['answer'])) {
                    $mainEntity[] = [
                        '@type' => 'Question',
                        'name' => strip_tags((string) $faq['question']),
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => strip_tags((string) $faq['answer']),
                        ],
                    ];
                }
            }

            if (! empty($mainEntity)) {
                $schemaJson = json_encode([
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => $mainEntity,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $content .= "\n\n".'<script type="application/ld+json">'."\n".$schemaJson."\n".'</script>';
            }
        }

        return $content;
    }

    private function insertFigureAfterHeading(string $content, string $figure, int $position): string
    {
        $matches = [];
        preg_match_all('/<\/h2>/i', $content, $matches, PREG_OFFSET_CAPTURE);

        if (empty($matches[0])) {
            return $content."\n\n".$figure;
        }

        $targetIndex = max(0, min($position - 1, count($matches[0]) - 1));
        $h2CloseOffset = $matches[0][$targetIndex][1] + strlen($matches[0][$targetIndex][0]);

        // Tìm vị trí đóng thẻ </p> đầu tiên bên trong mục H2 này (trước thẻ <h2 tiếp theo) để ảnh hiển thị tự nhiên sau đoạn dẫn nhập
        $nextH2Start = isset($matches[0][$targetIndex + 1])
            ? $matches[0][$targetIndex + 1][1]
            : strlen($content);

        $sectionSlice = substr($content, $h2CloseOffset, $nextH2Start - $h2CloseOffset);
        if (preg_match('/<\/p>/i', $sectionSlice, $pMatch, PREG_OFFSET_CAPTURE)) {
            $insertOffset = $h2CloseOffset + $pMatch[0][1] + strlen($pMatch[0][0]);

            return substr($content, 0, $insertOffset)."\n\n".$figure.substr($content, $insertOffset);
        }

        return substr($content, 0, $h2CloseOffset)."\n\n".$figure.substr($content, $h2CloseOffset);
    }
}
