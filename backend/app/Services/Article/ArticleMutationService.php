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

            $decodedContent = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            foreach ($assets as $asset) {
                $assetStatus = $asset->status instanceof \BackedEnum ? $asset->status->value : (string) $asset->status;
                // Tuyệt đối không chèn ảnh tải lỗi dạng hotlink ngoài vào HTML bài viết
                if ($assetStatus === 'failed' && empty($asset->local_path) && empty($asset->wordpress_media_url)) {
                    continue;
                }

                $imageUrl = trim((string) ($asset->wordpress_media_url ?: $asset->local_path ?: $asset->source_url ?: ''));
                if ($imageUrl === '') {
                    continue;
                }

                // Chuyển local_path thành URL hiển thị công khai nếu cần
                if (! str_starts_with($imageUrl, 'http://') && ! str_starts_with($imageUrl, 'https://') && ! str_starts_with($imageUrl, '/')) {
                    $imageUrl = '/storage/'.ltrim($imageUrl, '/');
                }

                // Nếu trong bài đã từng gắn source_url ngoài nhưng nay đã có ảnh local đã nén -> thay sang local URL
                $sourceUrl = trim((string) ($asset->source_url ?? ''));
                if ($sourceUrl !== '' && $sourceUrl !== $imageUrl) {
                    if ($content !== '' && (str_contains($content, $sourceUrl) || str_contains($content, e($sourceUrl)))) {
                        $content = str_replace([e($sourceUrl), $sourceUrl], e($imageUrl), $content);
                        $decodedContent = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $contentChanged = true;
                    }
                    if ($locked->featured_image_url === $sourceUrl) {
                        $updates['featured_image_url'] = $imageUrl;
                    }
                }

                $role = (string) data_get($asset->metadata, 'role', 'inline');
                if (empty($locked->featured_image_url) && empty($updates['featured_image_url'])) {
                    $updates['featured_image_url'] = $imageUrl;
                }

                if ($role === 'featured' && empty($updates['featured_image_url'])) {
                    $updates['featured_image_url'] = $imageUrl;
                }

                // Kiểm tra chống lặp ảnh theo cả URL gốc, URL đã escape (&amp;), source_url và data-media-asset-id
                $alreadyEmbedded = $content !== '' && (
                    str_contains($content, $imageUrl)
                    || str_contains($content, e($imageUrl))
                    || str_contains($decodedContent, $imageUrl)
                    || ($sourceUrl !== '' && (str_contains($content, $sourceUrl) || str_contains($content, e($sourceUrl)) || str_contains($decodedContent, $sourceUrl)))
                    || str_contains($content, 'data-media-asset-id="'.$asset->id.'"')
                );

                if ($content !== '' && ! $alreadyEmbedded) {
                    $safeUrl = e($imageUrl);
                    $cleanAlt = self::sanitizeMediaText((string) ($asset->alt_text ?? ''));
                    if ($cleanAlt === '') {
                        $cleanAlt = trim((string) ($locked->focus_keyword ?: $locked->title));
                    }

                    // Đảm bảo ít nhất 1 ảnh trong bài có ALT chứa từ khóa chính tự nhiên (Image SEO đa ngành)
                    $focusKw = trim((string) ($locked->focus_keyword ?: $locked->keyword?->keyword ?: ''));
                    if ($focusKw !== '' && ! \App\Services\SEO\KeywordNormalizer::containsKeyword($cleanAlt, $focusKw)) {
                        $anyImgHasKw = false;
                        if (preg_match_all('/<img\b[^>]*\balt\s*=\s*(["\'])(.*?)\1/iu', $content, $altChecks)) {
                            foreach ($altChecks[2] as $existingAlt) {
                                if (\App\Services\SEO\KeywordNormalizer::containsKeyword($existingAlt, $focusKw)) {
                                    $anyImgHasKw = true;
                                    break;
                                }
                            }
                        }
                        if (! $anyImgHasKw && mb_strlen($cleanAlt.' — '.$focusKw, 'UTF-8') <= 140) {
                            $cleanAlt = $cleanAlt.' - '.$focusKw;
                        }
                    }

                    $cleanCaption = self::sanitizeMediaText((string) ($asset->caption ?? ''));

                    $safeAlt = e($cleanAlt);
                    $safeCaption = e($cleanCaption);
                    $dimAttrs = '';
                    $imgWidth = (int) ($asset->width ?? data_get($asset->metadata, 'width', 0));
                    $imgHeight = (int) ($asset->height ?? data_get($asset->metadata, 'height', 0));
                    if ($imgWidth > 0 && $imgHeight > 0) {
                        $dimAttrs = " width=\"{$imgWidth}\" height=\"{$imgHeight}\"";
                    }
                    $figure = "\n<figure class=\"wp-block-image size-large\" data-media-asset-id=\"{$asset->id}\"><img src=\"{$safeUrl}\" alt=\"{$safeAlt}\"{$dimAttrs} loading=\"lazy\" />";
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
                    $decodedContent = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $contentChanged = true;
                }
            }

            if ($content !== '') {
                $deduped = self::deduplicateImagesInHtml($content);
                if ($deduped !== $content) {
                    $content = $deduped;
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

    /**
     * Thay thế URL ảnh bên ngoài trong bài viết và featured_image_url sang URL file local đã nén WebP.
     */
    public function replaceImageUrlInArticle(int $articleId, string $oldUrl, string $newUrl): ?Article
    {
        $oldUrl = trim($oldUrl);
        $newUrl = trim($newUrl);
        if ($oldUrl === '' || $newUrl === '' || $oldUrl === $newUrl) {
            return Article::find($articleId);
        }

        return $this->mutate($articleId, function (Article $locked) use ($oldUrl, $newUrl) {
            $updates = [];
            $content = (string) $locked->content;
            $escapedOld = e($oldUrl);

            if ($content !== '' && (str_contains($content, $oldUrl) || str_contains($content, $escapedOld))) {
                $replaced = str_replace([$escapedOld, $oldUrl], e($newUrl), $content);
                $updates['content'] = self::deduplicateImagesInHtml($replaced);
            }

            if ($locked->featured_image_url === $oldUrl) {
                $updates['featured_image_url'] = $newUrl;
            }

            if (! empty($updates)) {
                $locked->forceFill($updates)->save();
            }

            return $locked->fresh();
        });
    }

    /**
     * Thay thế mọi biến thể URL local (/storage/..., APP_URL/storage/...) và source_url của một MediaAsset
     * trong articles.content & featured_image_url sang URL đích (ví dụ wordpress_media_url sau khi upload lên WP).
     */
    public function replaceAssetUrlsWithTarget(
        int $articleId,
        MediaAsset $asset,
        string $targetUrl,
        bool $preserveApprovalForMediaSwap = false
    ): ?Article {
        $targetUrl = trim($targetUrl);
        if ($targetUrl === '') {
            return Article::find($articleId);
        }

        $variants = self::collectAssetUrlVariants($asset);
        $variants = array_values(array_filter($variants, static fn (string $v) => $v !== '' && $v !== $targetUrl));
        if (empty($variants)) {
            return Article::find($articleId);
        }

        return $this->mutate($articleId, function (Article $locked) use ($variants, $targetUrl, $preserveApprovalForMediaSwap) {
            $updates = [];
            $content = (string) $locked->content;
            $newContent = $content;

            foreach ($variants as $old) {
                $escapedOld = e($old);
                if (str_contains($newContent, $escapedOld) || str_contains($newContent, $old)) {
                    $newContent = str_replace([$escapedOld, $old], e($targetUrl), $newContent);
                }
            }

            if ($newContent !== $content) {
                $updates['content'] = self::deduplicateImagesInHtml($newContent);
            }

            if ($locked->featured_image_url && in_array($locked->featured_image_url, $variants, true)) {
                $updates['featured_image_url'] = $targetUrl;
            }

            if (! empty($updates)) {
                $canPreserveApproval = $preserveApprovalForMediaSwap
                    && (filled($locked->approved_at) || filled($locked->medical_approved_at))
                    && (! isset($updates['content']) || strip_tags((string) $updates['content']) === strip_tags($content));

                $locked->forceFill($updates);
                if ($canPreserveApproval) {
                    $locked->approved_content_hash = $locked->computeContentApprovalHash();
                    $locked->saveQuietly();
                } else {
                    $locked->save();
                }
            }

            return $locked->fresh();
        });
    }

    /**
     * Liệt kê mọi biến thể URL mà một MediaAsset có thể xuất hiện trong nội dung HTML.
     *
     * @return array<int, string>
     */
    public static function collectAssetUrlVariants(MediaAsset $asset): array
    {
        $variants = [];

        if (! empty($asset->source_url)) {
            $variants[] = trim((string) $asset->source_url);
        }

        if (! empty($asset->local_path)) {
            $local = ltrim((string) $asset->local_path, '/');
            $relStorage = str_starts_with($local, 'storage/') ? '/'.$local : '/storage/'.$local;
            $variants[] = $local;
            $variants[] = $relStorage;

            $appUrl = rtrim((string) config('app.url', ''), '/');
            if ($appUrl !== '') {
                $variants[] = $appUrl.$relStorage;
            }
            $variants[] = 'http://localhost:8000'.$relStorage;
            $variants[] = 'http://127.0.0.1:8000'.$relStorage;
            $variants[] = 'http://localhost:3000'.$relStorage;
        }

        $publicUrl = trim((string) data_get($asset->metadata, 'public_url', ''));
        if ($publicUrl !== '') {
            $variants[] = $publicUrl;
        }

        $unique = array_values(array_unique(array_filter($variants)));
        // Sắp xếp dài nhất trước để thay URL đầy đủ (http://localhost:8000/storage/...) trước đường dẫn ngắn (/storage/...)
        usort($unique, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $unique;
    }

    /**
     * Loại bỏ các thẻ <figure> chứa cùng một URL ảnh bị chèn lặp lại trong HTML.
     */
    public static function deduplicateImagesInHtml(string $html): string
    {
        if ($html === '' || ! str_contains($html, '<img')) {
            return $html;
        }

        $seenSrcs = [];

        return (string) preg_replace_callback(
            '/\s*<figure\b[^>]*>[\s\S]*?<img\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1[^>]*>[\s\S]*?<\/figure>\s*/iu',
            static function (array $m) use (&$seenSrcs): string {
                $src = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($src === '') {
                    return $m[0];
                }
                if (isset($seenSrcs[$src])) {
                    return "\n";
                }
                $seenSrcs[$src] = true;

                return $m[0];
            },
            $html
        );
    }

    /**
     * Loại bỏ tên file ảnh kỹ thuật (IMG_1234.jpg, DSC_001.png, 28368615508_3dd464f9e7_b.jpg...) khỏi alt/figcaption.
     */
    public static function sanitizeMediaText(string $text): string
    {
        $clean = trim(strip_tags($text));
        if ($clean === '') {
            return '';
        }

        // Bỏ tiền tố/hậu tố máy móc kiểu "Hình minh họa:", "— Ảnh minh họa (Unsplash)", "(Pexels)", "Nguồn: ..."
        $clean = (string) preg_replace('/^(?:hình\s+ảnh\s+minh\s+họa|hình\s+minh\s+họa|ảnh\s+minh\s+họa|minh\s+họa)(?:\s+(?:cho\s+phần|về|cho))?\s*:?\s*/iu', '', $clean);
        $clean = (string) preg_replace('/[\s\-–—]*ảnh\s+minh\s+họa(?:\s*\([^)]*\))?\s*$/iu', '', $clean);
        $clean = (string) preg_replace('/\s*\([^)]*(?:unsplash|pexels|pixabay|openverse|wikimedia|stock|minh\s+họa|nguồn|source)[^)]*\)\s*$/iu', '', $clean);
        $clean = (string) preg_replace('/[\s\-–—]+nguồn(?:\s+ảnh)?\s*:.*$/iu', '', $clean);

        // Bỏ đường dẫn/tên file có đuôi ảnh hoặc tiền tố camera (IMG_, DSC_, PXL_, photo-...)
        $clean = (string) preg_replace('/\b[\w\-.\/]+\.(?:jpe?g|png|webp|gif|bmp|tiff?|svg|heic|raw)\b/iu', '', $clean);
        $clean = (string) preg_replace('/\b(?:IMG|DSC|DSCN|PXL|MVIMG|DCIM|Screenshot|Screen\s*Shot|Photo)[_\-\s]?\d[\w\-]*\b/iu', '', $clean);
        $clean = (string) preg_replace('/\b\d{6,}[a-z0-9_\-]*\b/iu', '', $clean);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean), " \t\n\r\0\x0B-_—–|:;,.");
        // Chỉ bỏ cặp ngoặc rỗng "()" còn sót lại, giữ nguyên ngoặc đóng hợp lệ
        $clean = trim((string) preg_replace('/\(\s*\)/u', '', $clean));

        // Nếu chỉ còn vài ký tự vô nghĩa hoặc không có chữ cái
        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 3 || ! preg_match('/\p{L}/u', $clean)) {
            return '';
        }

        return $clean;
    }
}
