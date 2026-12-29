<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use App\Services\Article\ArticleMutationService;
use App\Services\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImageDownloadService
{
    protected array $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        protected ImageOptimizationService $optimizer,
        protected ?ArticleMutationService $mutationService = null
    ) {
        $this->mutationService = $this->mutationService ?? app(ArticleMutationService::class);
    }

    public function download(MediaAsset $asset): MediaAsset
    {
        if (! $asset->source_url) {
            throw new RuntimeException('Media asset source URL is empty.');
        }

        if (! UrlSafetyValidator::isSafeUrl($asset->source_url)) {
            throw new RuntimeException('Image download rejected: unsafe or restricted URL (SSRF protection).');
        }

        $response = Http::withOptions([
            'verify' => (bool) config('media.verify_ssl', true),
        ])->timeout(60)->get($asset->source_url);
        if (! $response->successful()) {
            throw new RuntimeException('Image download failed: HTTP '.$response->status());
        }

        $mimeType = $response->header('Content-Type', 'image/jpeg');
        $mimeType = explode(';', $mimeType)[0];
        if (! in_array($mimeType, $this->allowedMimeTypes, true)) {
            throw new RuntimeException("Unsupported image type: {$mimeType}");
        }

        $contents = $response->body();
        if (strlen($contents) > 10 * 1024 * 1024) {
            throw new RuntimeException('Image is larger than 10MB.');
        }

        $image = $this->optimizer->optimize($contents, $mimeType);

        $path = sprintf(
            'media/%d/%d-%s.%s',
            $asset->tenant_id,
            $asset->id,
            bin2hex(random_bytes(4)),
            $image['extension']
        );

        // Lưu vào public disk để cả màn hình xem trước trong app lẫn WordPressMediaService đều dùng chung file WebP đã nén
        Storage::disk('public')->put($path, $image['contents']);

        $publicUrl = '/storage/'.ltrim($path, '/');

        $asset->update([
            'local_path' => $path,
            'status' => 'downloaded',
            'error_message' => null,
            'metadata' => array_merge($asset->metadata ?? [], [
                'mime_type' => $image['mime_type'],
                'size_bytes' => $image['size_bytes'],
                'original_size_bytes' => $image['original_size_bytes'],
                'width' => $image['width'],
                'height' => $image['height'],
                'optimized' => $image['optimized'],
                'public_url' => $publicUrl,
            ]),
        ]);

        // Đồng bộ thay URL ngoài trong nội dung bài viết và featured_image_url sang file local đã nén WebP
        if ($asset->article_id && $asset->source_url) {
            $this->mutationService->replaceImageUrlInArticle(
                (int) $asset->article_id,
                (string) $asset->source_url,
                $publicUrl
            );
        }

        return $asset->fresh();
    }
}
