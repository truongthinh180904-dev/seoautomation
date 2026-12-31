<?php

namespace App\Services\Media;

use App\Models\BrandKnowledgeBase;
use App\Models\MediaAsset;
use App\Services\Article\ArticleMutationService;
use App\Services\Brand\BrandMediaLibraryService;
use App\Services\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

        $rawHash = hash('sha256', $contents);
        $image = $this->optimizer->optimize($contents, $mimeType);
        $contentHash = hash('sha256', (string) $image['contents']);

        // Xác định đúng kho (stock / brand) để lưu đường dẫn gọn gàng trỏ thẳng vào kho của Website
        $article = $asset->article()->with(['website', 'brandKnowledge'])->first();
        $brand = $article?->brandKnowledge;
        if (! $brand && $article?->website_id) {
            $brand = BrandKnowledgeBase::withoutGlobalScopes()
                ->with('website')
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        $provider = strtolower((string) data_get($asset->metadata, 'provider', ''));
        $isStockAsset = in_array($provider, ['unsplash', 'pexels', 'openverse', 'wikimedia', 'stock'], true);

        if ($brand && $isStockAsset) {
            $siteFolder = BrandMediaLibraryService::folderForWebsite($brand);
            $slugBase = Str::limit(Str::slug((string) ($asset->alt_text ?: 'stock-photo')) ?: 'stock-photo', 50, '');
            $path = sprintf('media/stock/%s/%s-%s.%s', $siteFolder, $slugBase, substr($contentHash, 0, 8), $image['extension']);
        } else {
            $path = sprintf(
                'media/%d/%d-%s.%s',
                $asset->tenant_id,
                $asset->id,
                substr($contentHash, 0, 8),
                $image['extension']
            );
        }

        // Lưu vào public disk (chống ghi trùng nếu file cùng hash đã tồn tại)
        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, $image['contents']);
        }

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
                'raw_hash' => $rawHash,
                'content_hash' => $contentHash,
            ]),
        ]);

        // Đồng bộ đường dẫn WebP local + kích thước + SHA-256 vào `stock_media_library` (chống trùng, không tạo bản ghi thứ 2)
        if ($brand && $isStockAsset) {
            app(BrandMediaLibraryService::class)->upsertAutoCatalogedItem($brand, BrandMediaLibraryService::POOL_STOCK, [
                'local_path' => $path,
                'public_url' => $publicUrl,
                'source_url' => (string) $asset->source_url,
                'provider' => $provider ?: 'stock',
                'alt' => (string) ($asset->alt_text ?? ''),
                'caption' => (string) ($asset->caption ?? ''),
                'target_heading' => data_get($asset->metadata, 'target_heading'),
                'keyword' => data_get($asset->metadata, 'keyword'),
                'mime_type' => $image['mime_type'],
                'size_bytes' => $image['size_bytes'],
                'width' => $image['width'],
                'height' => $image['height'],
                'raw_hash' => $rawHash,
                'content_hash' => $contentHash,
            ]);
        }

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
