<?php

namespace App\Services\Article;

use App\Models\Article;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Thực hiện các thao tác ghi ngắn hạn, nguyên tử (atomic) trên Article bằng Cache::lock + lockForUpdate.
 *
 * NGUYÊN TẮC BẮT BUỘC: Không bao giờ giữ lock trong lúc gọi AI hay HTTP bên ngoài.
 * Mọi lệnh gọi AI/HTTP phải thực hiện xong ở ngoài rồi mới truyền closure ghi DB ngắn vào mutate().
 */
class ArticleMutationService
{
    /**
     * Khóa ngắn hạn theo article_id và chạy closure ghi DB trong transaction.
     *
     * @template T
     *
     * @param  callable(Article): T  $callback
     * @return T|null
     */
    public function mutate(int $articleId, callable $callback, int $lockSeconds = 10, int $waitSeconds = 5): mixed
    {
        $lock = Cache::lock("article:mutate:{$articleId}", $lockSeconds);

        return $lock->block($waitSeconds, function () use ($articleId, $callback) {
            return DB::transaction(function () use ($articleId, $callback) {
                $article = Article::whereKey($articleId)->lockForUpdate()->first();
                if (! $article) {
                    return null;
                }

                return $callback($article);
            });
        });
    }

    /**
     * Ghi nhận cảnh báo vào pipeline_status.warnings một cách nguyên tử, không ghi đè các khóa khác.
     */
    public function appendWarning(int $articleId, string $warning, ?string $flagKey = null): ?Article
    {
        return $this->mutate($articleId, function (Article $locked) use ($warning, $flagKey) {
            $status = (array) ($locked->pipeline_status ?? []);
            $warnings = (array) ($status['warnings'] ?? []);
            if (trim($warning) !== '') {
                $warnings[] = trim($warning);
            }
            $status['warnings'] = array_values(array_unique($warnings));
            if ($flagKey !== null && $flagKey !== '') {
                $status[$flagKey] = true;
            }
            $locked->forceFill(['pipeline_status' => $status])->save();

            return $locked->fresh();
        });
    }

    /**
     * Chèn các ảnh đã sẵn sàng (MediaAsset) vào HTML bài viết tại một điểm duy nhất, có khóa ngắn hạn.
     * Tránh hoàn toàn race condition ghi đè articles.content với OptimizeInternalLinksJob.
     */
    public function assemblePendingImagesIntoContent(int $articleId): ?Article
    {
        $assets = MediaAsset::query()
            ->where('article_id', $articleId)
            ->orderBy('id')
            ->get();

        if ($assets->isEmpty()) {
            return Article::find($articleId);
        }

        return $this->mutate($articleId, function (Article $locked) use ($assets) {
            $updates = [];
            $content = (string) $locked->content;
            $contentChanged = false;

            foreach ($assets as $asset) {
                $imageUrl = trim((string) ($asset->wordpress_media_url ?: $asset->local_path ?: $asset->source_url ?: ''));
                if ($imageUrl === '') {
                    continue;
                }

                // Chuyển local_path thành URL hiển thị công khai nếu cần
                if (! str_starts_with($imageUrl, 'http://') && ! str_starts_with($imageUrl, 'https://') && ! str_starts_with($imageUrl, '/')) {
                    $imageUrl = '/storage/'.ltrim($imageUrl, '/');
                }

                $role = (string) data_get($asset->metadata, 'role', 'inline');
                if (empty($locked->featured_image_url) && empty($updates['featured_image_url'])) {
                    $updates['featured_image_url'] = $imageUrl;
                }

                if ($role === 'featured' && empty($updates['featured_image_url'])) {
                    $updates['featured_image_url'] = $imageUrl;
                }

                if ($content !== '' && ! str_contains($content, $imageUrl)) {
                    $safeUrl = e($imageUrl);
                    $safeAlt = e((string) ($asset->alt_text ?: $locked->focus_keyword ?: $locked->title));
                    $safeCaption = e((string) ($asset->caption ?: $asset->alt_text ?: ''));
                    $figure = "\n<figure class=\"wp-block-image size-large\"><img src=\"{$safeUrl}\" alt=\"{$safeAlt}\" loading=\"lazy\" />";
                    if ($safeCaption !== '') {
                        $figure .= "<figcaption>{$safeCaption}</figcaption>";
                    }
                    $figure .= "</figure>\n";

                    $targetH2Index = data_get($asset->metadata, 'target_h2_index');
                    if (preg_match_all('/<\/h2>/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
                        $existingImgs = substr_count($content, '<img');
                        $idx = is_numeric($targetH2Index)
                            ? max(0, min((int) $targetH2Index, count($matches[0]) - 1))
                            : min($existingImgs, count($matches[0]) - 1);
                        $pos = $matches[0][$idx][1] + strlen($matches[0][$idx][0]);
                        $content = substr($content, 0, $pos).$figure.substr($content, $pos);
                    } else {
                        $content = $figure.$content;
                    }
                    $contentChanged = true;
                }
            }

            if ($contentChanged) {
                $updates['content'] = $content;
            }

            if (! empty($updates)) {
                $locked->forceFill($updates)->save();
            }

            return $locked->fresh();
        });
    }
}
