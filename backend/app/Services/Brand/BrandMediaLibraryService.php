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
 * Quản lý 3 kho hình ảnh tách biệt của doanh nghiệp/dự án trong `business_profile`:
 * 1. `brand` -> `brand_media_library`  (media/brand/{site}/...) — Kho ảnh thực tế doanh nghiệp
 * 2. `stock` -> `stock_media_library`  (media/stock/{site}/...) — Kho ảnh Unsplash / Stock
 * 3. `ai`    -> `ai_media_library`     (media/ai/{site}/...)    — Kho ảnh Gemini AI
 *
 * Nguyên tắc bắt buộc:
 * - Mọi ảnh (tải lên thủ công, tải từ Stock hay AI sinh ra) đều nén tối ưu WebP sắc nét (max 1200px, quality >= 52, <= 100KB) và lưu thẳng vào public disk.
 * - Chống lưu trùng tuyệt đối bằng SHA-256 (`raw_hash` + `content_hash`) và `source_url` trên cả 3 kho để tránh phình nặng dung lượng.
 */
class BrandMediaLibraryService
{
    public const POOL_BRAND = 'brand';

    public const POOL_STOCK = 'stock';

    public const POOL_AI = 'ai';

    /**
     * @var array<string, array{profile_key: string, folder: string, label: string}>
     */
    public const POOLS = [
        self::POOL_BRAND => [
            'profile_key' => 'brand_media_library',
            'folder' => 'brand',
            'label' => 'Kho ảnh thực tế',
        ],
        self::POOL_STOCK => [
            'profile_key' => 'stock_media_library',
            'folder' => 'stock',
            'label' => 'Kho ảnh Unsplash / Stock',
        ],
        self::POOL_AI => [
            'profile_key' => 'ai_media_library',
            'folder' => 'ai',
            'label' => 'Kho ảnh Gemini AI',
        ],
    ];

    public function __construct(
        protected ImageOptimizationService $optimizer
    ) {}

    public static function normalizePool(?string $pool): string
    {
        $clean = strtolower(trim((string) $pool));

        return array_key_exists($clean, self::POOLS) ? $clean : self::POOL_BRAND;
    }

    public static function profileKeyForPool(string $pool): string
    {
        return self::POOLS[self::normalizePool($pool)]['profile_key'];
    }

    public static function folderForWebsite(?BrandKnowledgeBase $kb): string
    {
        if (! $kb) {
            return 'default';
        }

        $domain = (string) ($kb->website?->domain ?: $kb->website?->url ?: '');
        if ($domain !== '') {
            $host = str_contains($domain, '://') ? (string) parse_url($domain, PHP_URL_HOST) : $domain;
            $slug = Str::slug(preg_replace('/^www\./i', '', $host) ?: '');
            if ($slug !== '') {
                return $slug;
            }
        }

        return 'site-'.($kb->website_id ?: $kb->id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(Workspace $workspace, int $brandKnowledgeId, string $pool = self::POOL_BRAND): array
    {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $normPool = self::normalizePool($pool);
        $key = self::profileKeyForPool($normPool);

        return $this->normalizeLibrary((array) data_get($kb->business_profile, $key, []), $normPool);
    }

    /**
     * Trả về đầy đủ cả 3 kho ảnh kèm số lượng tổng quan.
     *
     * @return array{
     *     brand: array<int, array<string, mixed>>,
     *     stock: array<int, array<string, mixed>>,
     *     ai: array<int, array<string, mixed>>,
     *     counts: array{brand: int, stock: int, ai: int, total: int}
     * }
     */
    public function listAllPools(Workspace $workspace, int $brandKnowledgeId): array
    {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $bp = is_array($kb->business_profile) ? $kb->business_profile : [];

        $brand = $this->normalizeLibrary((array) ($bp['brand_media_library'] ?? []), self::POOL_BRAND);
        $stock = $this->normalizeLibrary((array) ($bp['stock_media_library'] ?? []), self::POOL_STOCK);
        $ai = $this->normalizeLibrary((array) ($bp['ai_media_library'] ?? []), self::POOL_AI);

        return [
            'brand' => $brand,
            'stock' => $stock,
            'ai' => $ai,
            'counts' => [
                'brand' => count($brand),
                'stock' => count($stock),
                'ai' => count($ai),
                'total' => count($brand) + count($stock) + count($ai),
            ],
        ];
    }

    /**
     * Tải lên 1 hoặc nhiều ảnh vào đúng kho được chọn (`brand` | `stock` | `ai`),
     * tự động nén tối ưu WebP sắc nét và CHẶN LƯU TRÙNG trên toàn bộ 3 kho bằng SHA-256.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array{
     *     pool: string,
     *     uploaded: array<int, array<string, mixed>>,
     *     skipped_duplicates: array<int, array{filename: string, existing_path: string, existing_pool: string}>,
     *     library: array<int, array<string, mixed>>
     * }
     */
    public function upload(
        Workspace $workspace,
        int $brandKnowledgeId,
        array $files,
        ?string $defaultAlt = null,
        ?string $defaultCaption = null,
        string $pool = self::POOL_BRAND
    ): array {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $normPool = self::normalizePool($pool);
        $poolMeta = self::POOLS[$normPool];
        $websiteFolder = self::folderForWebsite($kb);

        $existingIndex = $this->buildCrossPoolDedupeIndex($kb);
        $uploadedItems = [];
        $skippedDuplicates = [];
        $batchHashes = [];

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }

            $rawContents = (string) file_get_contents($file->getRealPath());
            if ($rawContents === '') {
                continue;
            }

            $rawHash = hash('sha256', $rawContents);
            $fileName = (string) $file->getClientOriginalName();

            // Chặn trùng ảnh ngay cả trong cùng 1 lần kéo thả nhiều file
            if (isset($batchHashes[$rawHash])) {
                $skippedDuplicates[] = [
                    'filename' => $fileName,
                    'existing_path' => $batchHashes[$rawHash],
                    'existing_pool' => $normPool,
                ];

                continue;
            }

            // Chặn trùng ảnh đã tồn tại trong bất kỳ kho nào (brand / stock / ai)
            if (isset($existingIndex['hashes'][$rawHash])) {
                $dup = $existingIndex['hashes'][$rawHash];
                $skippedDuplicates[] = [
                    'filename' => $fileName,
                    'existing_path' => $dup['local_path'],
                    'existing_pool' => $dup['pool'],
                ];

                continue;
            }

            $mimeType = (string) ($file->getMimeType() ?: 'image/jpeg');
            $optimized = $this->optimizer->optimize($rawContents, $mimeType);
            $contentHash = hash('sha256', (string) $optimized['contents']);

            if (isset($batchHashes[$contentHash]) || isset($existingIndex['hashes'][$contentHash])) {
                $dup = $existingIndex['hashes'][$contentHash] ?? ['local_path' => $batchHashes[$contentHash], 'pool' => $normPool];
                $skippedDuplicates[] = [
                    'filename' => $fileName,
                    'existing_path' => $dup['local_path'],
                    'existing_pool' => $dup['pool'],
                ];

                continue;
            }

            $baseName = pathinfo($fileName, PATHINFO_FILENAME);
            $safeSlug = Str::limit(Str::slug($baseName) ?: ($normPool.'-photo'), 60, '');

            $path = sprintf(
                'media/%s/%s/%s-%s.%s',
                $poolMeta['folder'],
                $websiteFolder,
                $safeSlug,
                substr($contentHash, 0, 8),
                $optimized['extension']
            );

            Storage::disk('public')->put($path, $optimized['contents']);

            $cleanAlt = ArticleMutationService::sanitizeMediaText((string) ($defaultAlt ?? ''));
            if ($cleanAlt === '') {
                $cleanAlt = ArticleMutationService::sanitizeMediaText(str_replace(['-', '_'], ' ', $baseName));
            }
            if ($cleanAlt === '') {
                $cleanAlt = trim((string) ($kb->brand_name ?: 'Hình ảnh minh họa'));
            }

            $cleanCaption = ArticleMutationService::sanitizeMediaText((string) ($defaultCaption ?? ''));
            if ($cleanCaption === '' && $kb->brand_name && $normPool === self::POOL_BRAND) {
                $cleanCaption = trim($cleanAlt.' — '.$kb->brand_name);
            }

            $batchHashes[$rawHash] = $path;
            $batchHashes[$contentHash] = $path;

            $uploadedItems[] = [
                'pool' => $normPool,
                'local_path' => $path,
                'public_url' => '/storage/'.$path,
                'source_url' => '/storage/'.$path,
                'alt' => $cleanAlt,
                'caption' => $cleanCaption,
                'provider' => match ($normPool) {
                    self::POOL_STOCK => 'stock_manual',
                    self::POOL_AI => 'ai_manual',
                    default => 'brand_library',
                },
                'mime_type' => $optimized['mime_type'],
                'size_bytes' => $optimized['size_bytes'],
                'original_size_bytes' => $optimized['original_size_bytes'],
                'width' => $optimized['width'],
                'height' => $optimized['height'],
                'raw_hash' => $rawHash,
                'content_hash' => $contentHash,
                'uploaded_at' => now()->toIso8601String(),
            ];
        }

        if (empty($uploadedItems) && empty($skippedDuplicates)) {
            throw new InvalidArgumentException('Không có hình ảnh hợp lệ nào được tải lên.');
        }

        $profileKey = $poolMeta['profile_key'];

        $updatedLibrary = DB::transaction(function () use ($kb, $profileKey, $normPool, $uploadedItems): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];
            $existing = $this->normalizeLibrary((array) ($bp[$profileKey] ?? []), $normPool);
            $merged = empty($uploadedItems) ? $existing : array_merge($uploadedItems, $existing);
            $bp[$profileKey] = $merged;
            $locked->forceFill(['business_profile' => $bp])->save();

            return $merged;
        });

        return [
            'pool' => $normPool,
            'uploaded' => $uploadedItems,
            'skipped_duplicates' => $skippedDuplicates,
            'library' => $updatedLibrary,
        ];
    }

    /**
     * Lưu (hoặc cập nhật bản ghi đã có) 1 ảnh đã nén WebP vào đúng kho (`brand` | `stock` | `ai`) từ pipeline tự động
     * (DownloadImageJob cho Unsplash/Stock hoặc GeminiImageGenerationService cho Gemini AI), có chống trùng SHA-256 + URL.
     *
     * @param  array<string, mixed>  $entry
     * @return array{saved: bool, duplicate: bool, entry: array<string, mixed>}
     */
    public function upsertAutoCatalogedItem(
        BrandKnowledgeBase $kb,
        string $pool,
        array $entry
    ): array {
        $normPool = self::normalizePool($pool);
        $profileKey = self::profileKeyForPool($normPool);

        return DB::transaction(function () use ($kb, $normPool, $profileKey, $entry): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];

            $entryLocalPath = ltrim(trim((string) ($entry['local_path'] ?? '')), '/');
            $entrySourceUrl = trim((string) ($entry['source_url'] ?? ''));
            $entryContentHash = trim((string) ($entry['content_hash'] ?? ''));
            $entryRawHash = trim((string) ($entry['raw_hash'] ?? ''));

            if ($entryContentHash === '' && $entryLocalPath !== '' && Storage::disk('public')->exists($entryLocalPath)) {
                $entryContentHash = hash('sha256', (string) Storage::disk('public')->get($entryLocalPath));
            }

            // Kiểm tra trùng hash hoặc source_url trên cả 3 kho
            foreach (self::POOLS as $pKey => $pCfg) {
                $poolItems = (array) ($bp[$pCfg['profile_key']] ?? []);
                foreach ($poolItems as $idx => $existing) {
                    if (! is_array($existing)) {
                        continue;
                    }
                    $exPath = ltrim(trim((string) ($existing['local_path'] ?? '')), '/');
                    $exSource = trim((string) ($existing['source_url'] ?? ''));
                    $exHash = trim((string) ($existing['content_hash'] ?? ''));
                    $exRawHash = trim((string) ($existing['raw_hash'] ?? ''));

                    $sameSource = $entrySourceUrl !== '' && $exSource !== '' && rtrim(strtolower($entrySourceUrl), '/') === rtrim(strtolower($exSource), '/');
                    $samePath = $entryLocalPath !== '' && $exPath !== '' && $entryLocalPath === $exPath;
                    $sameHash = ($entryContentHash !== '' && ($entryContentHash === $exHash || $entryContentHash === $exRawHash))
                        || ($entryRawHash !== '' && ($entryRawHash === $exRawHash || $entryRawHash === $exHash));

                    if ($sameSource || $samePath || $sameHash) {
                        // Nếu ảnh Stock trước đó mới chỉ lưu URL ngoài, nay đã tải về WebP local -> cập nhật local_path vào bản ghi cũ (không tạo bản ghi trùng!)
                        if ($pKey === $normPool && $exPath === '' && $entryLocalPath !== '') {
                            $poolItems[$idx] = array_merge($existing, [
                                'local_path' => $entryLocalPath,
                                'public_url' => '/storage/'.$entryLocalPath,
                                'mime_type' => $entry['mime_type'] ?? ($existing['mime_type'] ?? 'image/webp'),
                                'size_bytes' => $entry['size_bytes'] ?? ($existing['size_bytes'] ?? null),
                                'width' => $entry['width'] ?? ($existing['width'] ?? null),
                                'height' => $entry['height'] ?? ($existing['height'] ?? null),
                                'content_hash' => $entryContentHash ?: ($existing['content_hash'] ?? null),
                                'raw_hash' => $entryRawHash ?: ($existing['raw_hash'] ?? null),
                            ]);
                            $bp[$pCfg['profile_key']] = $poolItems;
                            $locked->forceFill(['business_profile' => $bp])->save();

                            return ['saved' => true, 'duplicate' => false, 'entry' => $poolItems[$idx]];
                        }

                        return ['saved' => false, 'duplicate' => true, 'entry' => $existing];
                    }
                }
            }

            $publicUrl = trim((string) ($entry['public_url'] ?? ''));
            if ($publicUrl === '' && $entryLocalPath !== '') {
                $publicUrl = '/storage/'.$entryLocalPath;
            }

            $normalizedItem = array_merge($entry, [
                'pool' => $normPool,
                'local_path' => $entryLocalPath,
                'public_url' => $publicUrl !== '' ? $publicUrl : $entrySourceUrl,
                'source_url' => $entrySourceUrl !== '' ? $entrySourceUrl : $publicUrl,
                'content_hash' => $entryContentHash !== '' ? $entryContentHash : null,
                'raw_hash' => $entryRawHash !== '' ? $entryRawHash : null,
                'uploaded_at' => $entry['uploaded_at'] ?? ($entry['saved_at'] ?? now()->toIso8601String()),
            ]);

            $targetPool = array_values(array_filter((array) ($bp[$profileKey] ?? []), 'is_array'));
            array_unshift($targetPool, $normalizedItem);
            if (count($targetPool) > 150) {
                $targetPool = array_slice($targetPool, 0, 150);
            }

            $bp[$profileKey] = $targetPool;
            $locked->forceFill(['business_profile' => $bp])->save();

            return ['saved' => true, 'duplicate' => false, 'entry' => $normalizedItem];
        });
    }

    /**
     * Cập nhật Alt / Caption cho 1 ảnh trong kho bất kỳ (`brand` | `stock` | `ai`).
     *
     * @param  array{alt?: string|null, caption?: string|null}  $attributes
     * @return array<int, array<string, mixed>>
     */
    public function updateItem(
        Workspace $workspace,
        int $brandKnowledgeId,
        string $localPath,
        array $attributes,
        string $pool = self::POOL_BRAND,
        ?string $sourceUrl = null
    ): array {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $normPool = self::normalizePool($pool);
        $profileKey = self::profileKeyForPool($normPool);
        $targetPath = ltrim(trim($localPath), '/');
        $targetSource = trim((string) $sourceUrl);

        return DB::transaction(function () use ($kb, $normPool, $profileKey, $targetPath, $targetSource, $attributes): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];
            $library = $this->normalizeLibrary((array) ($bp[$profileKey] ?? []), $normPool);

            $found = false;
            foreach ($library as &$item) {
                $itemPath = ltrim((string) ($item['local_path'] ?? ''), '/');
                $itemSource = trim((string) ($item['source_url'] ?? ''));

                $matched = ($targetPath !== '' && $itemPath === $targetPath)
                    || ($targetSource !== '' && $itemSource === $targetSource)
                    || ($targetPath !== '' && $itemSource === $targetPath);

                if ($matched) {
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
                throw new InvalidArgumentException('Không tìm thấy hình ảnh cần cập nhật trong kho đã chọn.');
            }

            $bp[$profileKey] = $library;
            $locked->forceFill(['business_profile' => $bp])->save();

            return $library;
        });
    }

    /**
     * Xóa 1 ảnh khỏi kho (`brand` | `stock` | `ai`) và xóa file local trên public disk (chống path traversal).
     *
     * @return array<int, array<string, mixed>>
     */
    public function deleteItem(
        Workspace $workspace,
        int $brandKnowledgeId,
        string $localPath,
        string $pool = self::POOL_BRAND,
        ?string $sourceUrl = null
    ): array {
        $kb = $this->findForWorkspace($workspace, $brandKnowledgeId);
        $normPool = self::normalizePool($pool);
        $profileKey = self::profileKeyForPool($normPool);
        $targetPath = ltrim(trim($localPath), '/');
        $targetSource = trim((string) $sourceUrl);
        $deletedLocalPath = '';

        $updatedLibrary = DB::transaction(function () use ($kb, $normPool, $profileKey, $targetPath, $targetSource, &$deletedLocalPath): array {
            /** @var BrandKnowledgeBase $locked */
            $locked = BrandKnowledgeBase::withoutGlobalScopes()->whereKey($kb->id)->lockForUpdate()->firstOrFail();
            $bp = is_array($locked->business_profile) ? $locked->business_profile : [];
            $library = $this->normalizeLibrary((array) ($bp[$profileKey] ?? []), $normPool);

            $remaining = [];
            $found = false;
            foreach ($library as $item) {
                $itemPath = ltrim((string) ($item['local_path'] ?? ''), '/');
                $itemSource = trim((string) ($item['source_url'] ?? ''));
                $matched = ($targetPath !== '' && $itemPath === $targetPath)
                    || ($targetSource !== '' && $itemSource === $targetSource)
                    || ($targetPath !== '' && $itemSource === $targetPath);

                if ($matched && ! $found) {
                    $found = true;
                    $deletedLocalPath = $itemPath;

                    continue;
                }
                $remaining[] = $item;
            }

            if (! $found) {
                throw new InvalidArgumentException('Không tìm thấy hình ảnh cần xóa trong kho đã chọn.');
            }

            $bp[$profileKey] = $remaining;
            $locked->forceFill(['business_profile' => $bp])->save();

            return $remaining;
        });

        // Chỉ xóa file nằm gọn trong thư mục media/brand/, media/stock/, hoặc media/ai/ để an toàn tuyệt đối
        $isSafePoolDir = str_starts_with($deletedLocalPath, 'media/brand/')
            || str_starts_with($deletedLocalPath, 'media/stock/')
            || str_starts_with($deletedLocalPath, 'media/ai/');

        if (
            $deletedLocalPath !== ''
            && $isSafePoolDir
            && ! str_contains($deletedLocalPath, '..')
            && Storage::disk('public')->exists($deletedLocalPath)
        ) {
            Storage::disk('public')->delete($deletedLocalPath);
        }

        return $updatedLibrary;
    }

    /**
     * Xây dựng chỉ mục hash/URL trên toàn bộ 3 kho để chặn tuyệt đối lưu trùng ảnh.
     *
     * @return array{hashes: array<string, array{local_path: string, pool: string}>}
     */
    protected function buildCrossPoolDedupeIndex(BrandKnowledgeBase $kb): array
    {
        $hashes = [];
        $bp = is_array($kb->business_profile) ? $kb->business_profile : [];

        foreach (self::POOLS as $poolKey => $cfg) {
            foreach ((array) ($bp[$cfg['profile_key']] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $localPath = ltrim(trim((string) ($item['local_path'] ?? '')), '/');
                $contentHash = trim((string) ($item['content_hash'] ?? ''));
                $rawHash = trim((string) ($item['raw_hash'] ?? ''));

                // Tính bù SHA-256 cho ảnh cũ trên disk chưa từng lưu content_hash
                if ($contentHash === '' && $localPath !== '' && Storage::disk('public')->exists($localPath)) {
                    $contentHash = hash('sha256', (string) Storage::disk('public')->get($localPath));
                }

                if ($contentHash !== '') {
                    $hashes[$contentHash] = ['local_path' => $localPath, 'pool' => $poolKey];
                }
                if ($rawHash !== '') {
                    $hashes[$rawHash] = ['local_path' => $localPath, 'pool' => $poolKey];
                }
            }
        }

        return ['hashes' => $hashes];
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
    protected function normalizeLibrary(array $raw, string $pool = self::POOL_BRAND): array
    {
        $items = [];
        $seenKeys = [];

        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $localPath = ltrim(trim((string) ($entry['local_path'] ?? '')), '/');
            $sourceUrl = trim((string) ($entry['source_url'] ?? ''));
            $publicUrl = trim((string) ($entry['public_url'] ?? ''));
            if ($publicUrl === '' && $localPath !== '') {
                $publicUrl = '/storage/'.$localPath;
            }
            if ($publicUrl === '' && $sourceUrl !== '') {
                $publicUrl = $sourceUrl;
            }
            if ($localPath === '' && $publicUrl === '') {
                continue;
            }

            $dedupeKey = $localPath !== '' ? ('p:'.$localPath) : ('u:'.rtrim(strtolower($publicUrl), '/'));
            if (isset($seenKeys[$dedupeKey])) {
                continue;
            }
            $seenKeys[$dedupeKey] = true;

            $items[] = [
                'pool' => $pool,
                'local_path' => $localPath,
                'public_url' => $publicUrl,
                'source_url' => $sourceUrl !== '' ? $sourceUrl : $publicUrl,
                'gallery_page_url' => $entry['gallery_page_url'] ?? null,
                'alt' => (string) ($entry['alt'] ?? ''),
                'caption' => (string) ($entry['caption'] ?? ''),
                'provider' => (string) ($entry['provider'] ?? ($pool === self::POOL_BRAND ? 'brand_library' : $pool)),
                'target_heading' => $entry['target_heading'] ?? null,
                'keyword' => $entry['keyword'] ?? null,
                'mime_type' => (string) ($entry['mime_type'] ?? 'image/webp'),
                'size_bytes' => isset($entry['size_bytes']) ? (int) $entry['size_bytes'] : ($localPath !== '' && Storage::disk('public')->exists($localPath) ? Storage::disk('public')->size($localPath) : null),
                'width' => isset($entry['width']) ? (int) $entry['width'] : null,
                'height' => isset($entry['height']) ? (int) $entry['height'] : null,
                'content_hash' => $entry['content_hash'] ?? null,
                'raw_hash' => $entry['raw_hash'] ?? null,
                'uploaded_at' => $entry['uploaded_at'] ?? ($entry['saved_at'] ?? null),
            ];
        }

        return $items;
    }
}
