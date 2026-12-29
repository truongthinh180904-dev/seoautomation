<?php

namespace App\Jobs\Media;

use App\Enums\ArticleStatus;
use App\Jobs\AI\GenerateSeoMetadataJob;
use App\Jobs\Publishing\PublishToWordPressJob;
use App\Models\Article;
use App\Services\Article\ArticleMutationService;
use App\Services\Article\ArticlePipelineService;
use App\Services\Media\GeminiImageGenerationService;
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

class GenerateArticleImagesJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public array $backoff = [120, 300];

    public int $timeout = 600;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'article_images_'.$this->articleId;
    }

    public function __construct(
        public int $articleId,
        public bool $continuePipeline = false
    ) {
        $this->onQueue('imports');
    }

    public function handle(
        GeminiImageGenerationService $generator,
        ArticlePipelineService $pipeline,
        ?ArticleMutationService $mutationService = null
    ): void {
        $mutationService = $mutationService ?? app(ArticleMutationService::class);
        $article = Article::with('keyword')->find($this->articleId);
        if (! $article) {
            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled' || $article->status === ArticleStatus::FAILED) {
            Log::info("GenerateArticleImagesJob aborted: Article #{$article->id} was cancelled or failed.");

            return;
        }

        try {
            BelongsToTenant::setExecutionContext($article->tenant_id);
            BelongsToWorkspace::setExecutionContext($article->workspace_id);

            $pipeline->start($article, 'media_download', 'AI đang tạo ảnh minh họa còn thiếu.');

            // Trong pipeline: không ghi đè articles.content trực tiếp khi sinh ảnh (tránh race condition),
            // sau khi sinh xong toàn bộ asset sẽ chèn nguyên tử tại 1 điểm duy nhất.
            $created = $generator->ensureInlineImages($article, attachToContent: ! $this->continuePipeline);

            if ($this->continuePipeline) {
                $mutationService->assemblePendingImagesIntoContent($article->id);
            }

            $article = $article->fresh();
            if ($created > 0) {
                $pipeline->complete($article, 'media_download', "Đã tạo {$created} ảnh cho bài viết.");

                if (! $this->continuePipeline && $article->wordpress_site_id && $article->status === ArticleStatus::APPROVED) {
                    PublishToWordPressJob::dispatch($article->id, $article->wordpress_site_id)->onQueue('publishing');
                }
            } else {
                $hasAnyImage = \App\Models\MediaAsset::where('article_id', $article->id)->exists()
                    || str_contains((string) $article->content, '<img');

                if ($hasAnyImage) {
                    $pipeline->complete($article, 'media_download', 'Bài viết đã đủ số ảnh theo cấu hình.');
                } else {
                    $mutationService->appendWarning(
                        $article->id,
                        'Chưa tìm/tạo được ảnh minh họa (kiểm tra PEXELS_API_KEY / UNSPLASH_ACCESS_KEY hoặc chuyển chiến lược ảnh sang hybrid).',
                        'media_degraded'
                    );
                    $pipeline->complete($article->fresh(), 'media_download', 'Cảnh báo: Chưa tìm/tạo được ảnh minh họa (0 ảnh).');
                }
            }
        } catch (Throwable $exception) {
            Log::warning('GenerateArticleImagesJob failed without blocking article generation', [
                'article_id' => $article->id,
                'error' => $exception->getMessage(),
            ]);

            $mutationService->appendWarning(
                $article->id,
                'Tạo ảnh minh họa gặp lỗi, bài viết vẫn tiếp tục xử lý: '.$exception->getMessage(),
                'media_degraded'
            );
            $pipeline->complete($article->fresh(), 'media_download', 'Cảnh báo: Tạo ảnh gặp lỗi, tiếp tục pipeline không chặn bài.');
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);

            if ($this->continuePipeline) {
                $freshArticle = Article::find($this->articleId);
                $isCancelled = ! $freshArticle
                    || data_get($freshArticle->pipeline_status, 'current') === 'cancelled'
                    || $freshArticle->status === ArticleStatus::FAILED;

                if (! $isCancelled && class_exists(GenerateSeoMetadataJob::class)) {
                    GenerateSeoMetadataJob::dispatch($this->articleId)->onQueue('ai-writing');
                }
            }
        }
    }
}
