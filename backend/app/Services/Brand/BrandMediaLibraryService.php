<?php

namespace App\Services\Brand;

use App\Models\BrandKnowledgeBase;
use App\Models\Workspace;
use App\Services\Article\ArticleMutationService;
use App\Services\Media\ImageOptimizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Quản lý kho hình ảnh thực tế của doanh nghiệp/dự án (business_profile.brand_media_library).
 * Mọi ảnh tải lên đều được tự động nén sang WebP <= 100KB và lưu trên public disk để
 * hiển thị trực tiếp trên giao diện, tự động ưu tiên chèn vào bài viết và upload lên WordPress.
 */
class BrandMediaLibraryService
{
    public function __construct(
        protected ImageOptimizationService $optimizer
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(Workspace $workspace, int $brandKnowledgeId): array
    {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);

        return $this->normalizeLibrary((array) data_get($kb->business_profile, 'brand_media_library', []));
    }

    /**
     * Tải lên 1 hoặc nhiều ảnh thật của doanh nghiệp, tự động nén WebP <= 100KB và lưu vào kho ảnh dự án.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array{uploaded: array<int, array<string, mixed>>, library: array<int, array<string, mixed>>}
     */
    public function upload(
        Workspace $workspace,
        int $brandKnowledgeId,
        array $files,
        ?string $defaultAlt = null,
        ?string $defaultCaption = null
    ): array {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $uploadedItems = [];

        $websiteFolder = $kb->website?->domain
            ? Str::slug(preg_replace('/^www\./i', '', (string) $kb->website->domain) ?: ('site-'.$kb->website_id))
            : ('site-'.$kb->website_id);

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $rawContents = (string) file_get_contents($file->getRealPath());
            if ($rawContents === '') {
                continue;
            }

            $mimeType = (string) ($file->getMimeType() ?: 'image/jpeg');
            $optimized = $this->optimizer->optimize($rawContents, $mimeType);

            $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $safeSlug = Str::slug($baseName) ?: 'brand-photo';
            $safeSlug = Str::limit($safeSlug, 60, '');

            $path = sprintf(
                'media/brand/%s/%s-%s.%s',
                $websiteFolder,
                $safeSlug,
                substr(Str::uuid()->toString(), 0, 8),
                $optimized['extension']
            );

            Storage::disk('public')->put($path, $optimized['contents']);

            $cleanAlt = ArticleMutationService::sanitizeMediaText((string) ($defaultAlt ?? ''));
            if ($cleanAlt === '') {
                $cleanAlt = ArticleMutationService::sanitizeMediaText(str_replace(['-', '_'], ' ', $baseName));
            }
            if ($cleanAlt === '') {
                $cleanAlt = trim((string) ($kb->brand_name ?: 'Hình ảnh doanh nghiệp'));
            }

            $cleanCaption = ArticleMutationService::sanitizeMediaText((string) ($defaultCaption ?? ''));
            if ($cleanCaption === '' && $kb->brand_name) {
                $cleanCaption = trim($cleanAlt.' — '.$kb->brand_name);
            }

            $uploadedItems[] = [
                'local_path' => $path,
                'public_url' => '/storage/'.$path,
                'source_url' => '/storage/'.$path,
                'alt' => $cleanAlt,
                'caption' => $cleanCaption,
                'mime_type' => $optimized['mime_type'],
                'size_bytes' => $optimized['size_bytes'],
                'original_size_bytes' => $optimized['original_size_bytes'],
                'width' => $optimized['width'],
                'height' => $optimized['height'],
                'uploaded_at' => now()->toIso8601String(),
            ];
        }

        if (empty($uploadedItems)) {
            throw new InvalidArgumentException('Không có hình ảnh hợp lệ nào được tải lên.');
        }

        $updatedLibrary = DB::transaction(function () use ($kb, $uploadedItems): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];
            $existing = $this->normalizeLibrary((array) ($bp['brand_media_library'] ?? []));
            $merged = array_merge($uploadedItems, $existing);
            $bp['brand_media_library'] = $merged;
            $locked->forceFill(['business_profile' => $bp])->save();

            return $merged;
        });

        return [
            'uploaded' => $uploadedItems,
            'library' => $updatedLibrary,
        ];
    }

    /**
     * Cập nhật Alt / Caption cho 1 ảnh trong kho ảnh doanh nghiệp.
     *
     * @param  array{alt?: string|null, caption?: string|null}  $attributes
     * @return array<int, array<string, mixed>>
     */
    public function updateItem(
        Workspace $workspace,
        int $brandKnowledgeId,
        string $localPath,
        array $attributes
    ): array {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $targetPath = ltrim(trim($localPath), '/');

        return DB::transaction(function () use ($kb, $targetPath, $attributes): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];
            $library = $this->normalizeLibrary((array) ($bp['brand_media_library'] ?? []));

            $found = false;
            foreach ($library as &$item) {
                if (ltrim((string) ($item['local_path'] ?? ''), '/') === $targetPath) {
                    if (array_key_exists('alt', $attributes)) {
                        $item['alt'] = trim((string) ($attributes['alt'] ?? ''));
                    }
                    if (array_key_exists('caption', $attributes)) {
                        $item['caption'] = trim((string) ($attributes['caption'] ?? ''));
                    }
                    $found = true;
                    break;
                }
            }
            unset($item);

            if (! $found) {
                throw new InvalidArgumentException('Không tìm thấy hình ảnh cần cập nhật trong kho doanh nghiệp.');
            }

            $bp['brand_media_library'] = $library;
            $locked->forceFill(['business_profile' => $bp])->save();

            return $library;
        });
    }

    /**
     * Xóa 1 ảnh khỏi kho ảnh doanh nghiệp và xóa file local trên public disk (chống path traversal).
     *
     * @return array<int, array<string, mixed>>
     */
    public function deleteItem(Workspace $workspace, int $brandKnowledgeId, string $localPath): array
    {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $targetPath = ltrim(trim($localPath), '/');

        $updatedLibrary = DB::transaction(function () use ($kb, $targetPath): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];
            $library = $this->normalizeLibrary((array) ($bp['brand_media_library'] ?? []));

            $remaining = [];
            $found = false;
            foreach ($library as $item) {
                if (ltrim((string) ($item['local_path'] ?? ''), '/') === $targetPath) {
                    $found = true;

                    continue;
                }
                $remaining[] = $item;
            }

            if (! $found) {
                throw new InvalidArgumentException('Không tìm thấy hình ảnh cần xóa trong kho doanh nghiệp.');
            }

            $bp['brand_media_library'] = $remaining;
            $locked->forceFill(['business_profile' => $bp])->save();

            return $remaining;
        });

        // Chỉ xóa file nằm gọn trong thư mục media/brand/ để an toàn tuyệt đối
        if (
            str_starts_with($targetPath, 'media/brand/')
            && ! str_contains($targetPath, '..')
            && Storage::disk('public')->exists($targetPath)
        ) {
            Storage::disk('public')->delete($targetPath);
        }

        return $updatedLibrary;
    }

    protected function findForWorkspace(Workspace $workspace, int $brandKnowledgeId): BrandKnowledgeBase
    {
        $kb = BrandKnowledgeBase::withoutGlobalScopes()
            ->with('website')
            ->where('id', $brandKnowledgeId)
            ->where('workspace_id', $workspace->id)
            ->first();

        if (! $kb) {
            throw new InvalidArgumentException('Không tìm thấy Hồ sơ thương hiệu thuộc Không gian làm việc hiện tại.');
        }

        return $kb;
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeLibrary(array $raw): array
    {
        $items = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $localPath = ltrim(trim((string) ($entry['local_path'] ?? '')), '/');
            $publicUrl = trim((string) ($entry['public_url'] ?? ''));
            if ($publicUrl === '' && $localPath !== '') {
                $publicUrl = '/storage/'.$localPath;
            }
            if ($localPath === '' && $publicUrl === '') {
                continue;
            }

            $items[] = [
                'local_path' => $localPath,
                'public_url' => $publicUrl,
                'source_url' => (string) ($entry['source_url'] ?? $publicUrl),
                'gallery_page_url' => $entry['gallery_page_url'] ?? null,
                'alt' => (string) ($entry['alt'] ?? ''),
                'caption' => (string) ($entry['caption'] ?? ''),
                'mime_type' => (string) ($entry['mime_type'] ?? 'image/webp'),
                'size_bytes' => isset($entry['size_bytes']) ? (int) $entry['size_bytes'] : ($localPath !== '' && Storage::disk('public')->exists($localPath) ? Storage::disk('public')->size($localPath) : null),
                'width' => isset($entry['width']) ? (int) $entry['width'] : null,
                'height' => isset($entry['height']) ? (int) $entry['height'] : null,
                'uploaded_at' => $entry['uploaded_at'] ?? null,
            ];
        }

        return $items;
    }
}
