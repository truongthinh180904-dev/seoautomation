<?php

namespace App\Services\Media;

use App\Enums\MediaSourceType;
use App\Jobs\Media\DownloadImageJob;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Services\AI\WorkspaceAIConfigService;
use App\Services\Article\ArticleMutationService;
use App\Services\Billing\CreditLedgerService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Cost\CostTrackingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class GeminiImageGenerationService
{
    public function __construct(
        protected StockImageSearchService $stockSearch,
        protected ImageOptimizationService $optimizer,
        protected ?CostTrackingService $costTracking = null,
        protected ?CreditLedgerService $creditLedger = null
    ) {
        $this->costTracking = $this->costTracking ?? app(CostTrackingService::class);
        $this->creditLedger = $this->creditLedger ?? app(CreditLedgerService::class);
    }

    public function ensureInlineImages(Article $article, bool $attachToContent = true): int
    {
        $target = $this->targetImageCount($article);
        if ($target <= 0) {
            return 0;
        }

        // Lập kế hoạch hình ảnh (Featured + Inline) theo ngành nghề và cấu trúc H2/H3 (Section 8)
        if (class_exists(ImagePlannerService::class)) {
            app(ImagePlannerService::class)->buildAndAttachPlan($article, $target);
            $article->refresh();
        }

        $existingAssets = MediaAsset::query()
            ->where('article_id', $article->id)
            ->where('metadata->role', 'inline')
            ->whereIn('status', ['pending', 'downloaded', 'uploaded'])
            ->get();

        $existing = $existingAssets->count();
        $missing = max(0, $target - $existing);
        if ($missing <= 0) {
            return 0;
        }

        $usedH2Indices = $existingAssets
            ->map(static fn (MediaAsset $m) => data_get($m->metadata, 'target_h2_index'))
            ->filter(static fn ($v) => is_numeric($v))
            ->map(static fn ($v) => (int) $v)
            ->all();

        $unfilledSlots = $this->resolveUnfilledH2Slots($article, $missing, $usedH2Indices);

        $created = 0;
        $strategy = $this->sourceStrategy($article);
        $libraryCount = $this->countAvailableBrandLibraryImages($article);
        $brandFreshCount = $this->countFreshBrandLibraryImages($article);

        // Phân bổ 3 kho ảnh thông minh (Brand Library + Stock/Unsplash + Gemini AI):
        // - `hybrid`: 50% ảnh kho thật + 30% Unsplash khớp H2 + 20% Gemini AI;
        //   nếu Stock không tìm được ảnh khớp -> chia đôi phần thiếu: 15% lấy thêm kho + 15% Gemini AI.
        // - `stock`: trộn ảnh kho + Unsplash 0đ (chỉ ưu tiên Stock nhiều hơn khi ảnh kho đã lặp nhiều).
        $alloc = $this->computeThreePoolAllocation($missing, $strategy, $libraryCount, $brandFreshCount);

        $brandCreated = 0;
        if ($alloc['brand'] > 0) {
            $brandCreated = $this->createBrandLibraryAssets($article, $alloc['brand'], $attachToContent, $unfilledSlots);
            $created += $brandCreated;
            $missing = max(0, $target - ($existing + $created));
        }

        $stockCreated = 0;
        if ($missing > 0 && $alloc['stock'] > 0 && in_array($strategy, ['stock', 'hybrid'], true)) {
            $stockWanted = min($missing, $alloc['stock']);
            $stockCreated = $this->createStockAssets($article, $stockWanted, $attachToContent, $unfilledSlots);
            $created += $stockCreated;
            $missing = max(0, $target - ($existing + $created));
        }

        // Tính phần Stock bị hụt (do lọc chặt relevance) để chia fallback 50/50 (15% Kho + 15% Gemini AI) ở chế độ hybrid
        $stockShortfall = max(0, $alloc['stock'] - $stockCreated);
        $extraAiFromShortfall = 0;
        $extraBrandFromShortfall = 0;

        if ($missing > 0 && $strategy === 'hybrid' && $stockShortfall > 0) {
            $extraAiFromShortfall = min($missing, (int) ceil($stockShortfall / 2));
            $extraBrandFromShortfall = min(max(0, $missing - $extraAiFromShortfall), $stockShortfall - $extraAiFromShortfall);
        }

        if ($missing > 0 && $extraBrandFromShortfall > 0 && $libraryCount > 0) {
            $created += $this->createBrandLibraryAssets($article, $extraBrandFromShortfall, $attachToContent, $unfilledSlots);
            $missing = max(0, $target - ($existing + $created));
        }

        // Kho 3 (Gemini AI): ưu tiên tái sử dụng ảnh AI cùng chủ đề trong `ai_media_library` (0đ) trước khi gọi API tạo mới
        $aiTarget = min($missing, $alloc['ai'] + $extraAiFromShortfall);
        if ($aiTarget > 0 && in_array($strategy, ['ai', 'hybrid'], true)) {
            $reusedAi = $this->reuseAiLibraryAssets($article, $aiTarget, $attachToContent, $unfilledSlots);
            $created += $reusedAi;
            $missing = max(0, $target - ($existing + $created));
            $aiRemaining = max(0, $aiTarget - $reusedAi);

            if ($aiRemaining > 0 && config('ai.image_generation.enabled', true) && ! app(ArticleCostGuardService::class)->isOverBudget($article)) {
                $prompts = $this->imagePromptsForSlots($article, $unfilledSlots, $aiRemaining);
                foreach ($prompts as $entry) {
                    try {
                        $created += $this->generateAndStore(
                            $article,
                            $entry['prompt'],
                            $attachToContent,
                            $entry['h2_index'],
                            $entry['heading']
                        );
                        $missing = max(0, $target - ($existing + $created));
                    } catch (\Throwable) {
                        // Nếu gọi Gemini AI lỗi/thiếu key -> để tầng fallback kho ảnh bù đủ số lượng
                        break;
                    }
                }
            }
        }

        // Fallback an toàn cuối cùng: nếu vẫn thiếu ảnh (Stock trống hoặc AI tắt/lỗi) -> bù từ kho ảnh thật của doanh nghiệp
        if ($missing > 0 && $libraryCount > 0) {
            $created += $this->createBrandLibraryAssets($article, $missing, $attachToContent, $unfilledSlots);
            $missing = max(0, $target - ($existing + $created));
        }

        return $created;
    }

    /**
     * Phân bổ số ảnh giữa 3 kho (Brand Library / Stock Unsplash / Gemini AI):
     * - `hybrid`: mục tiêu 50% ảnh kho + 30% Stock + 20% Gemini AI;
     *   nếu kho ảnh thật đã lặp nhiều (`brandFreshCount < brand`), tự động giảm bớt tỷ lệ kho nhường cho Stock/Unsplash.
     * - `stock`: trộn ảnh kho + Stock (0đ), đẩy thêm slot sang Stock nếu ảnh kho đã lặp nhiều.
     * - `ai`: toàn bộ sinh AI (giữ tối đa 1 ảnh kho nếu có).
     *
     * @return array{brand: int, stock: int, ai: int}
     */
    public function computeThreePoolAllocation(
        int $missing,
        string $strategy,
        int $brandLibraryCount,
        ?int $brandFreshCount = null
    ): array {
        if ($missing <= 0) {
            return ['brand' => 0, 'stock' => 0, 'ai' => 0];
        }

        $effectiveFresh = $brandFreshCount ?? $brandLibraryCount;

        if ($strategy === 'ai') {
            $brand = $brandLibraryCount > 0 && $missing >= 2 ? 1 : 0;

            return ['brand' => $brand, 'stock' => 0, 'ai' => max(0, $missing - $brand)];
        }

        if ($strategy === 'hybrid') {
            if ($missing === 1) {
                return $brandLibraryCount > 0
                    ? ['brand' => 1, 'stock' => 0, 'ai' => 0]
                    : ['brand' => 0, 'stock' => 1, 'ai' => 0];
            }

            if ($missing === 2) {
                $brand = $brandLibraryCount > 0 ? 1 : 0;

                return ['brand' => $brand, 'stock' => 1, 'ai' => $brand === 0 ? 1 : 0];
            }

            if ($missing === 3) {
                $brand = $brandLibraryCount > 0 ? 1 : 0;
                $ai = 1;
                $stock = max(0, $missing - $brand - $ai);

                return ['brand' => $brand, 'stock' => $stock, 'ai' => $ai];
            }

            // Bài >= 4 ảnh: 50% ảnh kho + 30% Stock + 20% Gemini AI
            $brand = min($brandLibraryCount, (int) round($missing * 0.50));
            // Nếu ảnh kho đã lặp nhiều trên website, tránh spam bằng cách hạ tỷ lệ kho và đẩy thêm sang Stock
            if ($brand > 1 && $effectiveFresh < $brand) {
                $brand = max(1, $effectiveFresh);
            }
            $ai = max(1, (int) round($missing * 0.20));
            $stock = max(0, $missing - $brand - $ai);

            return ['brand' => $brand, 'stock' => $stock, 'ai' => $ai];
        }

        // Chế độ `stock` (0đ): trộn ảnh kho + Stock; khi kho ảnh doanh nghiệp có >= 4 ảnh thật, giữ tối thiểu 2 ảnh kho xoay vòng thay vì đẩy gần hết sang ảnh Stock
        $brand = $this->computeBrandLibraryQuota($missing, 'stock', $brandLibraryCount);
        if ($brand > 1 && $effectiveFresh < $brand) {
            $minBrandFloor = ($brandLibraryCount >= 4 && $missing >= 3) ? 2 : 1;
            $brand = max($minBrandFloor, $effectiveFresh);
        }

        return [
            'brand' => $brand,
            'stock' => max(0, $missing - $brand),
            'ai' => 0,
        ];
    }

    /**
     * Đếm số ảnh kho thương hiệu còn "tươi" (chưa lặp quá 2 lần trên các bài khác cùng Website) để phát hiện nguy cơ spam kho.
     */
    protected function countFreshBrandLibraryImages(Article $article): int
    {
        $brand = $this->resolveBrandForArticle($article);
        $library = (array) data_get($brand?->business_profile, 'brand_media_library', []);
        if (empty($library)) {
            return 0;
        }

        $usedElsewhere = $this->brandLibraryUsageCountsOnWebsite($article);
        $fresh = 0;

        foreach ($library as $item) {
            if (! is_array($item)) {
                continue;
            }
            $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
            $sourceUrl = trim((string) ($item['source_url'] ?? ''));
            if ($localPath === '' && $sourceUrl === '') {
                continue;
            }
            if ($localPath !== '' && ! Storage::disk('public')->exists($localPath)) {
                continue;
            }

            $usage = ($localPath !== '' ? ($usedElsewhere['paths'][$localPath] ?? 0) : 0)
                + ($sourceUrl !== '' ? ($usedElsewhere['urls'][$sourceUrl] ?? 0) : 0);

            if ($usage < 2) {
                $fresh++;
            }
        }

        return $fresh;
    }

    /**
     * Trả về tổng quan 3 kho chứa hình ảnh của doanh nghiệp (Kho thực tế / Kho Unsplash-Stock / Kho Gemini AI).
     *
     * @return array{
     *     brand: array{count: int, items: array<int, array<string, mixed>>},
     *     stock: array{count: int, items: array<int, array<string, mixed>>},
     *     ai: array{count: int, items: array<int, array<string, mixed>>}
     * }
     */
    public function getThreePoolMediaSummary(?\App\Models\BrandKnowledgeBase $brand): array
    {
        $brandItems = array_values(array_filter((array) data_get($brand?->business_profile, 'brand_media_library', []), 'is_array'));
        $stockItems = array_values(array_filter((array) data_get($brand?->business_profile, 'stock_media_library', []), 'is_array'));
        $aiItems = array_values(array_filter((array) data_get($brand?->business_profile, 'ai_media_library', []), 'is_array'));

        return [
            'brand' => ['count' => count($brandItems), 'items' => $brandItems],
            'stock' => ['count' => count($stockItems), 'items' => $stockItems],
            'ai' => ['count' => count($aiItems), 'items' => $aiItems],
        ];
    }

    protected function resolveBrandForArticle(Article $article): ?\App\Models\BrandKnowledgeBase
    {
        if ($article->brandKnowledge) {
            return $article->brandKnowledge;
        }

        if ($article->website_id) {
            return \App\Models\BrandKnowledgeBase::query()
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        return null;
    }

    /**
     * Lưu ảnh mới (Gemini AI hoặc Unsplash/Stock đã qua lọc chặt) vào đúng kho trong business_profile để quản lý 3 kho tách biệt và tái sử dụng 0đ.
     *
     * @param  array<string, mixed>  $entry
     */
    protected function catalogIntoMediaPool(Article $article, string $poolKey, array $entry): void
    {
        $poolMap = [
            'ai_media_library' => \App\Services\Brand\BrandMediaLibraryService::POOL_AI,
            'stock_media_library' => \App\Services\Brand\BrandMediaLibraryService::POOL_STOCK,
        ];
        if (! isset($poolMap[$poolKey])) {
            return;
        }

        $brand = $this->resolveBrandForArticle($article);
        if (! $brand) {
            return;
        }

        app(\App\Services\Brand\BrandMediaLibraryService::class)->upsertAutoCatalogedItem($brand, $poolMap[$poolKey], $entry);
    }

    /**
     * Tái sử dụng ảnh từ kho Gemini AI (`ai_media_library`) với chi phí 0đ khi có ảnh khớp ngữ cảnh H2 và chưa bị lặp nhiều.
     *
     * @param  array<int, array{h2_index: int, heading: string}>  $unfilledSlots
     */
    protected function reuseAiLibraryAssets(Article $article, int $needed, bool $attachToContent, array &$unfilledSlots): int
    {
        if ($needed <= 0) {
            return 0;
        }

        $brand = $this->resolveBrandForArticle($article);
        $aiPool = array_values(array_filter((array) data_get($brand?->business_profile, 'ai_media_library', []), 'is_array'));
        if (empty($aiPool)) {
            return 0;
        }

        $usedElsewhere = $this->brandLibraryUsageCountsOnWebsite($article);
        $alreadyInArticle = MediaAsset::query()
            ->where('article_id', $article->id)
            ->pluck('local_path')
            ->filter()
            ->map(static fn ($p) => ltrim((string) $p, '/'))
            ->all();

        $created = 0;

        foreach ($unfilledSlots as $slotKey => $slot) {
            if ($created >= $needed) {
                break;
            }

            $heading = trim((string) ($slot['heading'] ?? ''));
            $hTokens = array_values(array_unique(array_filter(
                preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($heading.' '.$article->focus_keyword, 'UTF-8')) ?: [],
                static fn (string $t): bool => mb_strlen($t, 'UTF-8') >= 2
            )));

            $bestItem = null;
            $bestScore = 0;

            foreach ($aiPool as $item) {
                $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
                if ($localPath === '' || in_array($localPath, $alreadyInArticle, true) || ! Storage::disk('public')->exists($localPath)) {
                    continue;
                }

                // Tránh spam lặp lại cùng 1 ảnh AI quá 2 lần trên website
                if (($usedElsewhere['paths'][$localPath] ?? 0) >= 2) {
                    continue;
                }

                $searchable = mb_strtolower(trim(implode(' ', [
                    (string) ($item['target_heading'] ?? ''),
                    (string) ($item['alt'] ?? ''),
                    (string) ($item['keyword'] ?? ''),
                ])), 'UTF-8');

                $score = 0;
                foreach ($hTokens as $tok) {
                    if (str_contains($searchable, $tok)) {
                        $score++;
                    }
                }

                if ($score >= 3 && $score > $bestScore) {
                    $bestScore = $score;
                    $bestItem = $item;
                }
            }

            if (! $bestItem) {
                continue;
            }

            $localPath = ltrim((string) ($bestItem['local_path'] ?? ''), '/');
            $publicUrl = '/storage/'.$localPath;
            $alreadyInArticle[] = $localPath;

            $asset = MediaAsset::firstOrCreate(
                [
                    'tenant_id' => $article->tenant_id,
                    'article_id' => $article->id,
                    'source_url' => $publicUrl,
                ],
                [
                    'workspace_id' => $article->workspace_id,
                    'campaign_id' => $article->campaign_id,
                    'source_type' => 'ai_generated',
                    'local_path' => $localPath,
                    'alt_text' => $heading !== '' ? $heading : (string) ($bestItem['alt'] ?? $article->title),
                    'caption' => $heading !== '' ? $heading : ($bestItem['caption'] ?? null),
                    'status' => 'downloaded',
                    'metadata' => [
                        'role' => 'inline',
                        'keyword' => $article->focus_keyword,
                        'provider' => 'ai_library',
                        'reused_from_ai_library' => true,
                        'public_url' => $publicUrl,
                        'target_h2_index' => $slot['h2_index'] ?? null,
                        'target_heading' => $heading !== '' ? $heading : null,
                        'optimized' => true,
                    ],
                ]
            );

            if ($asset->wasRecentlyCreated) {
                if ($attachToContent) {
                    $this->attachImageToArticleHtml(
                        $article,
                        $publicUrl,
                        (string) $asset->alt_text,
                        (string) ($asset->caption ?? ''),
                        $slot['h2_index'] ?? null
                    );
                }
                unset($unfilledSlots[$slotKey]);
                $created++;
            }
        }

        $unfilledSlots = array_values($unfilledSlots);

        return $created;
    }

    /**
     * Tạo prompt Gemini AI gắn chặt với từng mục H2 còn trống để ảnh AI khớp sát ngữ cảnh mục đó.
     *
     * @param  array<int, array{h2_index: int, heading: string}>  $unfilledSlots
     * @return array<int, array{prompt: string, h2_index: ?int, heading: ?string}>
     */
    protected function imagePromptsForSlots(Article $article, array &$unfilledSlots, int $count): array
    {
        $keyword = $article->focus_keyword ?: $article->keyword?->keyword ?: $article->title;
        $planned = (array) data_get($article->media_plan, 'image_plan.inline_image_plans', []);
        $plannedByH2 = [];
        foreach ($planned as $p) {
            if (is_array($p) && isset($p['target_h2_index'])) {
                $plannedByH2[(int) $p['target_h2_index']] = $p;
            }
        }

        $results = [];
        for ($i = 0; $i < $count; $i++) {
            $slot = ! empty($unfilledSlots) ? array_shift($unfilledSlots) : null;
            $h2Idx = $slot['h2_index'] ?? null;
            $heading = trim((string) ($slot['heading'] ?? ''));

            if ($h2Idx !== null && ! empty($plannedByH2[$h2Idx]['prompt'])) {
                $prompt = (string) $plannedByH2[$h2Idx]['prompt'];
            } else {
                $section = $heading !== '' ? $heading : $article->title;
                $prompt = "A realistic commercial editorial photograph for a Vietnamese SEO article about {$keyword}. Section concept: {$section}. Natural lighting, modern authentic Vietnamese professional setting, 16:9 aspect ratio, NO text overlay, NO watermark, NO company logos.";
            }

            $results[] = [
                'prompt' => $prompt,
                'h2_index' => $h2Idx,
                'heading' => $heading !== '' ? $heading : null,
            ];
        }

        return $results;
    }

    /**
     * Tính quota ảnh tối đa lấy từ kho thương hiệu ở lượt đầu khi trộn ảnh với Stock (Unsplash/Pexels).
     * - Bài 1 ảnh: ưu tiên 1 ảnh thật doanh nghiệp.
     * - Bài 2 ảnh (stock/hybrid): 1 ảnh kho + 1 ảnh Unsplash/Stock.
     * - Bài 3 ảnh (stock/hybrid): 1 ảnh kho (kho <= 12) hoặc 2 ảnh kho (kho > 12) + phần còn lại Stock.
     * - Bài Pillar >= 4 ảnh (stock/hybrid): trộn cân đối ~50% ảnh kho thật + ~50% ảnh Stock khớp từng H2.
     */
    public function computeBrandLibraryQuota(int $missing, string $strategy, int $libraryCount): int
    {
        if ($missing <= 0 || $libraryCount <= 0) {
            return 0;
        }

        if (! in_array($strategy, ['stock', 'hybrid'], true) || $missing < 2) {
            return $missing;
        }

        if ($missing === 2) {
            return 1;
        }

        if ($missing === 3) {
            $maxBrand = $libraryCount <= 12 ? 1 : 2;

            return max(1, min($maxBrand, $missing - 1));
        }

        $half = max(2, (int) floor($missing / 2));

        return max(1, min($libraryCount, $half, $missing - 1));
    }

    /**
     * Lấy danh sách các mục H2 mục tiêu chưa có ảnh để ghép ảnh đúng ngữ cảnh từng mục.
     *
     * @param  array<int, int>  $usedH2Indices
     * @return array<int, array{h2_index: int, heading: string}>
     */
    protected function resolveUnfilledH2Slots(Article $article, int $needed, array $usedH2Indices = []): array
    {
        $planned = (array) data_get($article->media_plan, 'image_plan.inline_image_plans', []);
        $slots = [];

        foreach ($planned as $item) {
            if (! is_array($item)) {
                continue;
            }
            $h2Idx = isset($item['target_h2_index']) && is_numeric($item['target_h2_index'])
                ? (int) $item['target_h2_index']
                : null;
            $heading = trim((string) ($item['target_heading'] ?? ''));
            if ($h2Idx === null || in_array($h2Idx, $usedH2Indices, true)) {
                continue;
            }
            $slots[] = [
                'h2_index' => $h2Idx,
                'heading' => $heading,
            ];
        }

        if (empty($slots)) {
            preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', (string) $article->content, $matches);
            foreach ($matches[1] ?? [] as $idx => $rawHeading) {
                if (in_array($idx, $usedH2Indices, true)) {
                    continue;
                }
                $slots[] = [
                    'h2_index' => $idx,
                    'heading' => trim(strip_tags($rawHeading)),
                ];
            }
        }

        return array_slice($slots, 0, max(1, $needed));
    }

    protected function countAvailableBrandLibraryImages(Article $article): int
    {
        $brand = $article->brandKnowledge;
        if (! $brand && $article->website_id) {
            $brand = \App\Models\BrandKnowledgeBase::query()
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        $library = (array) data_get($brand?->business_profile, 'brand_media_library', []);
        $count = 0;
        foreach ($library as $item) {
            if (! is_array($item)) {
                continue;
            }
            $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
            $sourceUrl = trim((string) ($item['source_url'] ?? ''));
            if ($localPath === '' && $sourceUrl === '') {
                continue;
            }
            if ($localPath !== '' && ! Storage::disk('public')->exists($localPath)) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /**
     * Ưu tiên sử dụng kho ảnh thật của doanh nghiệp (đã nén WebP lưu trong business_profile.brand_media_library),
     * tự động ghép từng ảnh vào đúng mục H2 khớp ngữ cảnh nhất.
     *
     * @param  array<int, array{h2_index: int, heading: string}>  $unfilledSlots
     */
    protected function createBrandLibraryAssets(Article $article, int $missing, bool $attachToContent = true, array &$unfilledSlots = []): int
    {
        if ($missing <= 0) {
            return 0;
        }

        $brand = $article->brandKnowledge;
        if (! $brand && $article->website_id) {
            $brand = \App\Models\BrandKnowledgeBase::query()
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        $library = (array) data_get($brand?->business_profile, 'brand_media_library', []);
        if (empty($library)) {
            return 0;
        }

        $topicText = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title)), 'UTF-8');
        $topicTokens = array_values(array_unique(array_filter(
            preg_split('/\s+/u', $topicText) ?: [],
            static fn (string $t): bool => mb_strlen($t, 'UTF-8') >= 2
        )));

        // Nhận diện cụm loại dịch vụ để TRỪ ĐIỂM ảnh lệch ngữ cảnh (vd: bài chung cư không lấy ảnh khu công nghiệp khi còn ảnh tòa nhà/kiểm soát cổng)
        $serviceClusters = [
            'chung_cu' => '/chung\s+cư|khu\s+dân\s+cư|căn\s+hộ|chung-cu/u',
            'van_phong' => '/văn\s+phòng|van-phong|cao\s+ốc|tòa\s+nhà|toa-nha/u',
            'nha_may_kcn' => '/nhà\s+máy|khu\s+công\s+nghiệp|khu-cong-nghiep|\bkcn\b|nhà\s+xưởng/u',
            'kho_bai' => '/kho\s+bãi|kho-bai|kho\s+hàng|bến\s+cảng|logistics/u',
            'cong_truong' => '/công\s+trường|công\s+trình|xây\s+dựng|cong-truong|cong-trinh/u',
            'su_kien' => '/sự\s+kiện|su-kien|hội\s+nghị|triển\s+lãm/u',
            'ngan_hang' => '/ngân\s+hàng|ngan-hang/u',
        ];
        $articleClusters = [];
        foreach ($serviceClusters as $cKey => $cPattern) {
            if (preg_match($cPattern, $topicText)) {
                $articleClusters[] = $cKey;
            }
        }

        // Đếm tần suất mỗi ảnh kho đã xuất hiện trên các bài khác cùng Website để xoay vòng, tránh spam lặp ảnh
        $usedElsewhereCounts = $this->brandLibraryUsageCountsOnWebsite($article);
        $alreadyAttachedUrls = MediaAsset::query()
            ->where('article_id', $article->id)
            ->pluck('source_url')
            ->filter()
            ->map(static fn ($u) => trim((string) $u))
            ->all();
        $alreadyAttachedPaths = MediaAsset::query()
            ->where('article_id', $article->id)
            ->pluck('local_path')
            ->filter()
            ->map(static fn ($p) => ltrim((string) $p, '/'))
            ->all();

        // Xếp hạng ảnh theo độ khớp từ khóa chủ đề bài viết + độ khớp loại dịch vụ + ưu tiên ảnh ít lặp lại
        $scored = [];
        foreach ($library as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
            $sourceUrl = trim((string) ($item['source_url'] ?? ''));
            if ($localPath === '' && $sourceUrl === '') {
                continue;
            }
            if ($localPath !== '' && ! Storage::disk('public')->exists($localPath)) {
                continue;
            }

            // Bỏ qua ảnh đã gắn cho chính bài viết này (khi chạy lượt fallback bổ sung)
            $effectiveSourceUrl = $sourceUrl !== '' ? $sourceUrl : ('/storage/'.$localPath);
            if (in_array($effectiveSourceUrl, $alreadyAttachedUrls, true) || ($localPath !== '' && in_array($localPath, $alreadyAttachedPaths, true))) {
                continue;
            }

            $searchable = mb_strtolower(trim(implode(' ', [
                (string) ($item['alt'] ?? ''),
                (string) ($item['caption'] ?? ''),
                $localPath,
            ])), 'UTF-8');

            $score = 0;
            foreach ($topicTokens as $tok) {
                if (str_contains($searchable, $tok)) {
                    $score++;
                }
            }

            $hasServiceConflict = false;
            if (! empty($articleClusters)) {
                $imageClusters = [];
                foreach ($serviceClusters as $cKey => $cPattern) {
                    if (preg_match($cPattern, $searchable)) {
                        $imageClusters[] = $cKey;
                    }
                }
                if (! empty($imageClusters)) {
                    if (! empty(array_intersect($articleClusters, $imageClusters))) {
                        $score += 6;
                    } else {
                        // Ảnh gắn đích danh 1 loại dịch vụ khác (vd: khu công nghiệp cho bài chung cư) -> trừ điểm mạnh
                        $score -= 10;
                        $hasServiceConflict = true;
                    }
                }
            }

            $isAwardOrCert = (bool) preg_match('/giải\s+thưởng|giai-thuong|vinh\s+danh|award|trophy|chứng\s+nhận|chung-nhan|certificate/u', $searchable);
            // Kiểm tra bài viết có mục H2 phù hợp với ảnh giải thưởng/uy tín hay không
            $hasTrustH2Slot = false;
            foreach ($unfilledSlots as $slotCheck) {
                $slotHeadingLower = mb_strtolower((string) ($slotCheck['heading'] ?? ''), 'UTF-8');
                if (preg_match('/uy\s+tín|cam\s+kết|pháp\s+lý|chất\s+lượng|năng\s+lực|giới\s+thiệu|thương\s+hiệu|hồ\s+sơ|hỗ\s+trợ/u', $slotHeadingLower)) {
                    $hasTrustH2Slot = true;
                    break;
                }
            }

            $usageCount = ($localPath !== '' ? ($usedElsewhereCounts['paths'][$localPath] ?? 0) : 0)
                + ($sourceUrl !== '' ? ($usedElsewhereCounts['urls'][$sourceUrl] ?? 0) : 0);
            // Trừ điểm nhẹ theo số lần đã lặp ở các bài khác để tự động xoay vòng kho ảnh
            $rotationScore = $score - min(6, $usageCount * 2);
            // Ảnh giải thưởng/vinh danh không được đứng đầu danh sách cho mục vận hành/thực trạng; trừ điểm nếu không có H2 uy tín/cam kết
            if ($isAwardOrCert) {
                $rotationScore += $hasTrustH2Slot ? -1 : -12;
            }

            $scored[] = [
                'idx' => $idx,
                'score' => $score,
                'rotation_score' => $rotationScore,
                'usage_count' => $usageCount,
                'has_conflict' => $hasServiceConflict,
                'item' => $item,
            ];
        }

        if (empty($scored)) {
            return 0;
        }

        // Nếu kho ảnh có ít nhất 1 ảnh hợp ngữ cảnh (không xung đột loại dịch vụ), loại bỏ hẳn ảnh thuộc dịch vụ xung đột
        $nonConflicting = array_values(array_filter($scored, static fn (array $row): bool => ! $row['has_conflict']));
        if (! empty($nonConflicting)) {
            $scored = $nonConflicting;
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['rotation_score'] !== $b['rotation_score']) {
                return $b['rotation_score'] <=> $a['rotation_score'];
            }
            if ($a['usage_count'] !== $b['usage_count']) {
                return $a['usage_count'] <=> $b['usage_count'];
            }

            return $a['idx'] <=> $b['idx'];
        });

        $created = 0;
        foreach (array_slice($scored, 0, $missing) as $entry) {
            $item = $entry['item'];
            $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
            $publicUrl = $localPath !== '' ? '/storage/'.$localPath : trim((string) ($item['public_url'] ?? $item['source_url'] ?? ''));
            $sourceUrl = trim((string) ($item['source_url'] ?? $publicUrl));

            // Chọn mục H2 chưa có ảnh khớp nhất với alt/caption/path của ảnh kho
            $matchedSlot = $this->claimBestMatchingH2Slot($unfilledSlots, implode(' ', [
                (string) ($item['alt'] ?? ''),
                (string) ($item['caption'] ?? ''),
                $localPath,
            ]));
            $targetH2Index = $matchedSlot['h2_index'] ?? null;
            $targetHeading = $matchedSlot['heading'] ?? null;

            $asset = MediaAsset::firstOrCreate(
                [
                    'tenant_id' => $article->tenant_id,
                    'article_id' => $article->id,
                    'source_url' => $sourceUrl,
                ],
                [
                    'workspace_id' => $article->workspace_id,
                    'campaign_id' => $article->campaign_id,
                    'source_type' => $localPath !== '' ? MediaSourceType::UPLOADED->value : MediaSourceType::EXTERNAL_URL->value,
                    'local_path' => $localPath !== '' ? $localPath : null,
                    'alt_text' => trim((string) ($item['alt'] ?? '')) ?: ($targetHeading ?: ($article->focus_keyword ?: $article->title)),
                    'caption' => trim((string) ($item['caption'] ?? '')) ?: null,
                    'credit' => $sourceUrl,
                    'status' => $localPath !== '' ? 'downloaded' : 'pending',
                    'metadata' => [
                        'role' => 'inline',
                        'keyword' => $article->focus_keyword,
                        'provider' => 'brand_library',
                        'public_url' => $publicUrl,
                        'target_h2_index' => $targetH2Index,
                        'target_heading' => $targetHeading,
                        'mime_type' => $item['mime_type'] ?? 'image/webp',
                        'size_bytes' => $item['size_bytes'] ?? ($localPath !== '' ? Storage::disk('public')->size($localPath) : null),
                        'width' => $item['width'] ?? null,
                        'height' => $item['height'] ?? null,
                        'optimized' => true,
                    ],
                ]
            );

            if ($asset->wasRecentlyCreated) {
                if ($localPath === '') {
                    DownloadImageJob::dispatch($asset->id)->onQueue('imports');
                }
                if ($attachToContent) {
                    $this->attachImageToArticleHtml(
                        $article,
                        $publicUrl,
                        (string) $asset->alt_text,
                        (string) ($asset->caption ?? ''),
                        $targetH2Index
                    );
                }
                $created++;
            }
        }

        return $created;
    }

    /**
     * Tìm và giữ chỗ mục H2 khớp ngữ cảnh nhất cho 1 ảnh kho thương hiệu.
     *
     * @param  array<int, array{h2_index: int, heading: string}>  $unfilledSlots
     * @return array{h2_index: int, heading: string}|null
     */
    protected function claimBestMatchingH2Slot(array &$unfilledSlots, string $imageSearchable): ?array
    {
        if (empty($unfilledSlots)) {
            return null;
        }

        $imgLower = mb_strtolower($imageSearchable, 'UTF-8');
        $isAwardOrCert = (bool) preg_match('/giải\s+thưởng|giai-thuong|vinh\s+danh|award|trophy|chứng\s+nhận|chung-nhan|certificate/u', $imgLower);
        $imgTokens = array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', $imgLower) ?: [],
            static fn (string $t): bool => mb_strlen($t, 'UTF-8') >= 2
        )));

        $bestKey = array_key_first($unfilledSlots);
        $bestScore = PHP_INT_MIN;

        foreach ($unfilledSlots as $k => $slot) {
            $hLower = mb_strtolower((string) ($slot['heading'] ?? ''), 'UTF-8');
            $score = 0;
            foreach ($imgTokens as $tok) {
                if (str_contains($hLower, $tok)) {
                    $score++;
                }
            }
            // Ảnh giải thưởng/chứng nhận CHỈ ưu tiên gắn vào H2 uy tín/cam kết/chất lượng/pháp lý — tuyệt đối tránh H2 thực trạng/rủi ro/bảng giá
            if ($isAwardOrCert) {
                if (preg_match('/uy\s+tín|cam\s+kết|chất\s+lượng|thương\s+hiệu|hỗ\s+trợ|năng\s+lực|pháp\s+lý|giới\s+thiệu/u', $hLower)) {
                    $score += 14;
                }
                if (preg_match('/thực\s+trạng|rủi\s+ro|bảng\s+giá|chi\s+phí|ca\s+trực|trực\s+chốt|quy\s+trình|sự\s+cố/u', $hLower)) {
                    $score -= 20;
                }
            }
            // Cộng thưởng khớp nhóm ngữ nghĩa đặc trưng (đào tạo/huấn luyện, trực chốt/giao ca/kiểm soát cổng, tòa nhà/mục tiêu)
            if (preg_match('/đào\s+tạo|huấn\s+luyện|nhân\s+sự|tuyển|tiêu\s+chuẩn|năng\s+lực/u', $hLower) && preg_match('/dao-tao|huan-luyen|đào\s+tạo|huấn\s+luyện/u', $imgLower)) {
                $score += 10;
            }
            if (preg_match('/trực\s+chốt|ca\s+trực|giao\s+ca|vận\s+hành|tuần\s+tra|triển\s+khai|sự\s+cố/u', $hLower) && preg_match('/truc-chot|trực\s+chốt|giao-ban|giao\s+ban|kiem-soat|kiểm\s+soát|huan-luyen/u', $imgLower)) {
                $score += 10;
            }
            if (preg_match('/thực\s+trạng|mục\s+tiêu|tòa\s+nhà|chung\s+cư|kho\s+bãi|nhà\s+máy|công\s+trình|công\s+trường/u', $hLower) && preg_match('/toa-nha|tòa\s+nhà|kiem-soat|kiểm\s+soát|kho-bai|pccc|khu-cong-nghiep/u', $imgLower)) {
                $score += 8;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestKey = $k;
            }
        }

        $chosen = $unfilledSlots[$bestKey];
        unset($unfilledSlots[$bestKey]);
        $unfilledSlots = array_values($unfilledSlots);

        return $chosen;
    }

    /**
     * Tìm và chèn ảnh Stock (Unsplash/Pexels/Openverse) theo ngữ cảnh từng mục H2 chưa có ảnh,
     * tránh trùng URL giữa các bài cùng Website và gắn ALT/Caption tiếng Việt khớp đúng tiêu đề H2.
     *
     * @param  array<int, array{h2_index: int, heading: string}>  $unfilledSlots
     */
    protected function createStockAssets(Article $article, int $missing, bool $attachToContent = true, array &$unfilledSlots = []): int
    {
        if ($missing <= 0) {
            return 0;
        }

        $usedStockUrls = $this->usedStockUrlsOnWebsite($article);
        $alreadyAttachedOnThisArticle = MediaAsset::query()
            ->where('article_id', $article->id)
            ->pluck('source_url')
            ->filter()
            ->map(static fn ($u) => trim((string) $u))
            ->all();

        $seenInArticle = array_flip($alreadyAttachedOnThisArticle);
        $created = 0;
        $stillUnfilled = [];

        for ($slotNum = 0; $slotNum < $missing; $slotNum++) {
            $slot = ! empty($unfilledSlots) ? array_shift($unfilledSlots) : null;
            $heading = trim((string) ($slot['heading'] ?? ''));
            $targetH2Index = $slot['h2_index'] ?? null;

            $slotQueries = $this->buildStockQueriesForHeading($heading, $article);
            $chosen = null;
            $chosenQuery = '';

            foreach ($slotQueries as $q) {
                $batch = $this->stockSearch->search($q, 6, $article->workspace_id);
                if (empty($batch)) {
                    continue;
                }

                // Ưu tiên ảnh chưa dùng trên toàn Website và chưa dùng trong bài này
                $fallbackMatch = null;
                foreach ($batch as $img) {
                    $url = trim((string) ($img['url'] ?? ''));
                    if ($url === '' || isset($seenInArticle[$url])) {
                        continue;
                    }
                    if (! in_array($url, $usedStockUrls, true)) {
                        $chosen = $img;
                        $chosenQuery = $q;
                        break;
                    }
                    if ($fallbackMatch === null) {
                        $fallbackMatch = $img;
                    }
                }

                if ($chosen !== null) {
                    break;
                }

                if ($fallbackMatch !== null) {
                    $chosen = $fallbackMatch;
                    $chosenQuery = $q;
                    break;
                }
            }

            if ($chosen === null) {
                if ($slot !== null) {
                    $stillUnfilled[] = $slot;
                }

                continue;
            }

            $chosenUrl = trim((string) $chosen['url']);
            $seenInArticle[$chosenUrl] = true;
            $usedStockUrls[] = $chosenUrl;

            $hasMeaningfulHeading = $heading !== '' && ! preg_match('/^mục\s+\d+$/iu', $heading);
            $cleanHeadingLabel = trim((string) preg_replace('/^(?:bước\s+\d+\s*[:\.\-–—]\s*)/iu', '', $heading));
            $vietnameseAlt = $hasMeaningfulHeading
                ? ($cleanHeadingLabel !== '' ? $cleanHeadingLabel : $heading)
                : ($chosen['alt'] ?: ($article->focus_keyword ?: $article->title));
            $vietnameseCaption = $hasMeaningfulHeading
                ? ($cleanHeadingLabel !== '' ? $cleanHeadingLabel : $heading)
                : ($chosen['caption'] ?? ($article->focus_keyword ?: $article->title));

            $asset = MediaAsset::firstOrCreate(
                [
                    'tenant_id' => $article->tenant_id,
                    'article_id' => $article->id,
                    'source_url' => $chosenUrl,
                ],
                [
                    'workspace_id' => $article->workspace_id,
                    'campaign_id' => $article->campaign_id,
                    'source_type' => 'external_url',
                    'alt_text' => $vietnameseAlt,
                    'caption' => $vietnameseCaption,
                    'credit' => $chosen['credit'] ?? null,
                    'status' => 'pending',
                    'metadata' => [
                        'role' => 'inline',
                        'keyword' => $article->focus_keyword,
                        'provider' => $chosen['provider'] ?? 'stock',
                        'search_query' => $chosenQuery,
                        'target_h2_index' => $targetH2Index,
                        'target_heading' => $heading !== '' ? $heading : null,
                        'original_alt' => $chosen['alt'] ?? null,
                    ],
                ]
            );

            if ($asset->wasRecentlyCreated) {
                DownloadImageJob::dispatch($asset->id)->onQueue('imports');
                $this->catalogIntoMediaPool($article, 'stock_media_library', [
                    'source_url' => $chosenUrl,
                    'provider' => $chosen['provider'] ?? 'stock',
                    'alt' => $vietnameseAlt,
                    'caption' => $vietnameseCaption,
                    'target_heading' => $heading !== '' ? $heading : null,
                    'keyword' => $article->focus_keyword,
                    'search_query' => $chosenQuery,
                ]);
                if ($attachToContent) {
                    $this->attachImageToArticleHtml(
                        $article,
                        $chosenUrl,
                        (string) $asset->alt_text,
                        (string) ($asset->caption ?? ''),
                        $targetH2Index
                    );
                }
                $created++;
            }
        }

        if (! empty($stillUnfilled)) {
            $unfilledSlots = array_values(array_merge($stillUnfilled, $unfilledSlots));
        }

        return $created;
    }

    /**
     * Tạo danh sách truy vấn Stock tiếng Anh chuyên biệt theo ngữ cảnh từng tiêu đề H2
     * để ảnh Unsplash/Pexels khớp sát nội dung từng mục thay vì dùng chung 1 từ khóa rộng.
     *
     * @return array<int, string>
     */
    public function buildStockQueriesForHeading(string $heading, Article $article): array
    {
        $hLower = mb_strtolower(trim($heading), 'UTF-8');
        $articleTopic = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title)), 'UTF-8');
        $queries = [];

        // Xác định ngữ cảnh chủ thể cụ thể của bài viết (đa ngành, tránh kéo nhầm ảnh văn phòng sang công trường/nhà máy/kho bãi/sự kiện)
        $subjectPrefix = '';
        if (preg_match('/công\s+trình|công\s+trường|xây\s+dựng/u', $articleTopic)) {
            $subjectPrefix = 'construction site';
        } elseif (preg_match('/nhà\s+máy|khu\s+công\s+nghiệp|\bkcn\b|nhà\s+xưởng/u', $articleTopic)) {
            $subjectPrefix = 'industrial factory plant';
        } elseif (preg_match('/kho\s+bãi|kho\s+hàng|logistics|bến\s+cảng/u', $articleTopic)) {
            $subjectPrefix = 'logistics warehouse';
        } elseif (preg_match('/sự\s+kiện|hội\s+nghị|triển\s+lãm/u', $articleTopic)) {
            $subjectPrefix = 'corporate conference event';
        } elseif (preg_match('/chung\s+cư|căn\s+hộ|khu\s+dân\s+cư/u', $articleTopic)) {
            $subjectPrefix = 'modern apartment residential building';
        } elseif (preg_match('/tòa\s+nhà|văn\s+phòng|cao\s+ốc/u', $articleTopic)) {
            $subjectPrefix = 'modern office building';
        } elseif (preg_match('/nha\s+khoa|răng|implant|niềng/u', $articleTopic)) {
            $subjectPrefix = 'dental clinic';
        }

        if ($hLower !== '') {
            if (preg_match('/thực\s+trạng|rủi\s+ro|mục\s+tiêu|đặc\s+thù/u', $hLower) && $subjectPrefix !== '') {
                $queries[] = "{$subjectPrefix} exterior architecture daylight";
                $queries[] = "{$subjectPrefix} workers operations";
            } elseif (preg_match('/pháp\s+lý|giấy\s+chứng\s+nhận|mã\s+số\s+thuế|giấy\s+phép|quy\s+định|luật|tiêu\s+chuẩn/u', $hLower)) {
                $queries[] = $subjectPrefix !== '' ? "{$subjectPrefix} safety inspection manager clipboard" : 'corporate compliance audit meeting desk';
                $queries[] = 'business executive reviewing contract documents modern office';
            } elseif (preg_match('/tuyển\s+chọn|đào\s+tạo|huấn\s+luyện|nhân\s+sự|đội\s+ngũ/u', $hLower)) {
                $queries[] = $subjectPrefix !== '' ? "{$subjectPrefix} team safety briefing" : 'corporate team training workshop seminar';
                $queries[] = 'professional safety training briefing team';
            } elseif (preg_match('/trực\s+chốt|ca\s+trực|giao\s+ca|camera|giám\s+sát|tuần\s+tra|sự\s+cố|triển\s+khai/u', $hLower)) {
                if (preg_match('/camera|giám\s+sát/u', $hLower)) {
                    $queries[] = 'cctv security surveillance camera monitor control center';
                }
                $queries[] = $subjectPrefix !== '' ? "{$subjectPrefix} entrance gate inspection safety" : 'security officer surveillance patrol entrance';
            } elseif (preg_match('/khảo\s+sát|báo\s+giá|chi\s+phí|bảng\s+giá|ngân\s+sách|cam\s+kết|hỗ\s+trợ/u', $hLower)) {
                $queries[] = 'business consultation financial planning meeting table';
                $queries[] = 'corporate manager reviewing project proposal laptop';
            } elseif (preg_match('/ký\s+hợp\s+đồng|hợp\s+đồng|kiểm\s+tra\s+thực\s+tế|kinh\s+nghiệm|đánh\s+giá|lựa\s+chọn|phương\s+án/u', $hLower)) {
                $queries[] = $subjectPrefix !== '' ? "{$subjectPrefix} engineer manager site inspection" : 'business team strategy planning checklist office';
                $queries[] = 'corporate project managers reviewing blueprint plan';
            }
        }

        // Fallback theo chủ đề tổng của bài viết (ưu tiên tiếng Anh sạch trước để tránh trả rỗng trên Unsplash)
        $englishBase = $this->englishFallbackStockQuery($article);
        if ($englishBase !== '') {
            $queries[] = $englishBase;
        }
        foreach ($this->contextualEnglishStockQueries($article) as $ctxQ) {
            $queries[] = $ctxQ;
        }
        $queries[] = $this->stockQuery($article);

        return array_values(array_unique(array_filter($queries)));
    }

    /**
     * Đếm số lần mỗi ảnh kho thương hiệu đã được dùng ở các bài viết khác của cùng Website.
     *
     * @return array{paths: array<string, int>, urls: array<string, int>}
     */
    protected function brandLibraryUsageCountsOnWebsite(Article $article): array
    {
        if (! $article->website_id) {
            return ['paths' => [], 'urls' => []];
        }

        $otherArticleIds = Article::query()
            ->where('website_id', $article->website_id)
            ->where('id', '!=', $article->id)
            ->pluck('id');

        if ($otherArticleIds->isEmpty()) {
            return ['paths' => [], 'urls' => []];
        }

        $assets = MediaAsset::query()
            ->whereIn('article_id', $otherArticleIds)
            ->get(['local_path', 'source_url']);

        $paths = [];
        $urls = [];
        foreach ($assets as $a) {
            $lp = ltrim((string) ($a->local_path ?? ''), '/');
            if ($lp !== '') {
                $paths[$lp] = ($paths[$lp] ?? 0) + 1;
            }
            $su = trim((string) ($a->source_url ?? ''));
            if ($su !== '') {
                $urls[$su] = ($urls[$su] ?? 0) + 1;
            }
        }

        return ['paths' => $paths, 'urls' => $urls];
    }

    /**
     * Lấy danh sách URL ảnh stock đã dùng trên các bài khác của cùng Website để tránh lặp ảnh Unsplash/Pexels.
     *
     * @return array<int, string>
     */
    protected function usedStockUrlsOnWebsite(Article $article): array
    {
        if (! $article->website_id) {
            return [];
        }

        $otherArticleIds = Article::query()
            ->where('website_id', $article->website_id)
            ->where('id', '!=', $article->id)
            ->pluck('id');

        if ($otherArticleIds->isEmpty()) {
            return [];
        }

        return MediaAsset::query()
            ->whereIn('article_id', $otherArticleIds)
            ->whereNotNull('source_url')
            ->pluck('source_url')
            ->map(static fn ($u) => trim((string) $u))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Gợi ý thêm truy vấn tiếng Anh đa dạng theo ngữ cảnh ngành/mục bài để Unsplash trả ảnh sát nội dung từng phần.
     *
     * @return array<int, string>
     */
    protected function contextualEnglishStockQueries(Article $article): array
    {
        $text = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title.' '.$article->website?->niche)), 'UTF-8');

        if (preg_match('/bảo\s+vệ|an\s+ninh|vệ\s+sĩ|tuần\s+tra/u', $text)) {
            if (preg_match('/công\s+trình|công\s+trường|xây\s+dựng/u', $text)) {
                return [
                    'construction site building safety helmet inspection',
                    'construction project engineer site management',
                ];
            }
            if (preg_match('/nhà\s+máy|khu\s+công\s+nghiệp|\bkcn\b|nhà\s+xưởng/u', $text)) {
                return [
                    'industrial manufacturing factory exterior logistics',
                    'industrial plant safety inspection engineer',
                ];
            }
            if (preg_match('/kho\s+bãi|kho\s+hàng|logistics/u', $text)) {
                return [
                    'logistics warehouse storage aisles forklift',
                    'warehouse inventory inspection manager',
                ];
            }
            if (preg_match('/sự\s+kiện|hội\s+nghị/u', $text)) {
                return [
                    'corporate conference hall event crowd management',
                    'business event registration lobby guests',
                ];
            }

            return [
                'modern commercial building exterior architecture',
                'corporate team consultation meeting office',
            ];
        }

        if (preg_match('/nha\s+khoa|niềng\s+răng|implant|răng/u', $text)) {
            return [
                'modern dental clinic consultation',
                'dentist examining patient smile',
            ];
        }

        return [];
    }

    protected function generateAndStore(
        Article $article,
        string $prompt,
        bool $attachToContent = true,
        ?int $targetH2IndexOverride = null,
        ?string $targetHeadingOverride = null
    ): int {
        $apiKey = config('ai.providers.gemini.api_key');
        if (! $apiKey) {
            throw new RuntimeException('GEMINI_API_KEY is missing for image generation.');
        }

        $imageCredits = (int) config('ai_costs.credits.image_generation', 5);

        if ($this->creditLedger && $article->workspace_id) {
            $this->creditLedger->checkCredits($article->workspace_id, $imageCredits);
        }

        $model = config('ai.image_generation.model', 'imagen-4.0-generate-001');
        $usedProvider = 'gemini';
        $usedModel = $model;
        $base64 = null;

        // 1. Try configured Gemini Imagen (:predict)
        $response = Http::withOptions([
            'verify' => (bool) config('ai.http.verify_ssl', true),
        ])->timeout(120)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict", [
                'instances' => [['prompt' => $prompt]],
                'parameters' => array_filter([
                    'sampleCount' => 1,
                    'aspectRatio' => config('ai.image_generation.aspect_ratio', '16:9'),
                    'imageSize' => config('ai.image_generation.image_size', '1K'),
                    'personGeneration' => 'allow_adult',
                ]),
            ]);

        if ($response->successful()) {
            $base64 = $this->extractImageBytes($response->json());
        }

        // 2. Fallback to Gemini native image generation (:generateContent)
        if (! $base64) {
            foreach (['gemini-2.5-flash-image', 'gemini-2.0-flash-exp-image-generation'] as $geminiImgModel) {
                $genRes = Http::withOptions([
                    'verify' => (bool) config('ai.http.verify_ssl', true),
                ])->timeout(120)
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$geminiImgModel}:generateContent?key={$apiKey}", [
                        'contents' => [
                            ['parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => [
                            'responseModalities' => ['IMAGE'],
                        ],
                    ]);

                if ($genRes->successful()) {
                    $base64 = $this->extractImageBytes($genRes->json());
                    if ($base64) {
                        $usedProvider = 'gemini';
                        $usedModel = $geminiImgModel;
                        break;
                    }
                }
            }
        }

        // 3. Fallback to OpenAI Images API (gpt-image-1 / dall-e-3) if OpenAI key is configured
        if (! $base64) {
            $openAiKey = app(WorkspaceAIConfigService::class)->resolveApiKey('openai', $article->workspace_id);
            if ($openAiKey !== '') {
                foreach (['gpt-image-1', 'dall-e-3'] as $openAiImgModel) {
                    $payload = [
                        'model' => $openAiImgModel,
                        'prompt' => Str::limit($prompt, 950, ''),
                        'n' => 1,
                        'size' => $openAiImgModel === 'gpt-image-1' ? '1536x1024' : '1792x1024',
                    ];
                    if ($openAiImgModel === 'dall-e-3') {
                        $payload['response_format'] = 'b64_json';
                    }

                    $oaiRes = Http::withOptions([
                        'verify' => (bool) config('ai.http.verify_ssl', true),
                    ])->withToken($openAiKey)->timeout(120)
                        ->post('https://api.openai.com/v1/images/generations', $payload);

                    if ($oaiRes->successful()) {
                        $b64 = data_get($oaiRes->json(), 'data.0.b64_json');
                        if (is_string($b64) && $b64 !== '') {
                            $base64 = $b64;
                            $usedProvider = 'openai';
                            $usedModel = $openAiImgModel;
                            break;
                        }
                    }
                }
            }
        }

        if (! $base64) {
            throw new RuntimeException('Image generation failed across Gemini & OpenAI fallbacks: '.$response->body());
        }

        $model = $usedModel;

        $bytes = base64_decode($base64, true);
        if ($bytes === false) {
            throw new RuntimeException('Gemini image generation returned invalid base64 image bytes.');
        }

        $rawHash = hash('sha256', $bytes);
        $image = $this->optimizer->optimize($bytes, 'image/png');
        $contentHash = hash('sha256', (string) $image['contents']);
        $plannedItem = $this->findPlannedItemByPrompt($article, $prompt);
        $seoSlug = ! empty($plannedItem['seo_filename'])
            ? pathinfo((string) $plannedItem['seo_filename'], PATHINFO_FILENAME)
            : Str::limit(Str::slug((string) ($targetHeadingOverride ?: $article->focus_keyword ?: 'ai-photo')) ?: 'ai-photo', 50, '');
        $brandForFolder = $this->resolveBrandForArticle($article);
        $siteFolder = \App\Services\Brand\BrandMediaLibraryService::folderForWebsite($brandForFolder);
        $path = sprintf(
            'media/ai/%s/%s-%s.%s',
            $siteFolder,
            $seoSlug,
            substr($contentHash, 0, 8),
            $image['extension']
        );
        if (! Storage::disk('public')->exists($path)) {
            Storage::put($path, $image['contents']);
            Storage::disk('public')->put($path, $image['contents']);
        }
        $publicUrl = '/storage/'.$path;

        $effectiveH2Index = $targetH2IndexOverride ?? ($plannedItem['target_h2_index'] ?? null);
        $effectiveHeading = $targetHeadingOverride ?: ($plannedItem['target_heading'] ?? null);
        $altText = $effectiveHeading ? ('Hình minh họa: '.$effectiveHeading) : ($plannedItem['alt_text'] ?? ($article->focus_keyword ?: $article->title));
        $captionText = $effectiveHeading ? ($effectiveHeading.' — Ảnh minh họa') : ($plannedItem['caption'] ?? $this->captionFromPrompt($prompt));

        MediaAsset::create([
            'tenant_id' => $article->tenant_id,
            'workspace_id' => $article->workspace_id,
            'campaign_id' => $article->campaign_id,
            'article_id' => $article->id,
            'source_type' => 'ai_generated',
            'source_url' => $publicUrl,
            'local_path' => $path,
            'alt_text' => $altText,
            'caption' => $captionText,
            'description' => $prompt,
            'status' => 'downloaded',
            'metadata' => [
                'role' => 'inline',
                'keyword' => $article->focus_keyword,
                'provider' => $usedProvider,
                'model' => $usedModel,
                'prompt' => $prompt,
                'seo_filename' => $plannedItem['seo_filename'] ?? basename($path),
                'image_title' => $plannedItem['image_title'] ?? ($article->focus_keyword ?: $article->title),
                'target_heading' => $effectiveHeading,
                'target_h2_index' => $effectiveH2Index,
                'mime_type' => $image['mime_type'],
                'size_bytes' => $image['size_bytes'],
                'original_size_bytes' => $image['original_size_bytes'],
                'width' => $image['width'],
                'height' => $image['height'],
                'optimized' => $image['optimized'],
            ],
        ]);

        // Lưu tự động vào kho Gemini AI (`ai_media_library`) của Website để các bài sau cùng chủ đề tái sử dụng 0đ (có chống trùng SHA-256)
        $this->catalogIntoMediaPool($article, 'ai_media_library', [
            'local_path' => $path,
            'public_url' => $publicUrl,
            'provider' => $usedProvider,
            'model' => $usedModel,
            'alt' => $altText,
            'caption' => $captionText,
            'target_heading' => $effectiveHeading,
            'keyword' => $article->focus_keyword,
            'mime_type' => $image['mime_type'],
            'size_bytes' => $image['size_bytes'],
            'width' => $image['width'],
            'height' => $image['height'],
            'raw_hash' => $rawHash,
            'content_hash' => $contentHash,
        ]);

        // Khi chạy trong pipeline, việc chèn ảnh vào HTML được gom về bước assemble tuần tự để tránh race condition
        if ($attachToContent) {
            $this->attachImageToArticleHtml($article, $publicUrl, (string) $altText, (string) $captionText, $effectiveH2Index);
        }

        app(ArticleCostGuardService::class)->recordStepCost(
            articleId: $article->id,
            step: 'image_generation',
            tokens: 0,
            costUsd: 0.03,
            provider: $usedProvider,
            model: $usedModel
        );

        $imageCredits = (int) config('ai_costs.credits.image_generation', 5);

        if ($this->costTracking) {
            $this->costTracking->logUsage([
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'campaign_id' => $article->campaign_id,
                'article_id' => $article->id,
                'job_type' => 'image_generation',
                'provider' => 'gemini',
                'model' => $model,
                'cost_usd' => 0.03,
                'credits_charged' => $imageCredits,
                'status' => 'success',
            ]);
        }

        if ($this->creditLedger && $article->workspace_id) {
            $this->creditLedger->deductCredits(
                $article->workspace_id,
                $imageCredits,
                'article_image',
                $article->id,
                sprintf('deduct:%d:article_image:%d:%s', $article->workspace_id, $article->id, Str::slug(Str::limit($prompt, 30))),
                ['job' => 'image_generation', 'model' => $model]
            );
        }

        return 1;
    }

    protected function attachImageToArticleHtml(
        Article $article,
        string $imageUrl,
        string $alt,
        string $caption,
        ?int $targetH2Index = null
    ): void {
        app(ArticleMutationService::class)->mutate($article->id, function (Article $locked) use ($imageUrl, $alt, $caption, $targetH2Index) {
            $updates = [];

            if (empty($locked->featured_image_url)) {
                $updates['featured_image_url'] = $imageUrl;
            }

            $content = (string) $locked->content;
            if ($content !== '' && ! str_contains($content, $imageUrl)) {
                $safeUrl = e($imageUrl);
                $cleanAlt = ArticleMutationService::sanitizeMediaText($alt);
                if ($cleanAlt === '') {
                    $cleanAlt = trim((string) ($locked->focus_keyword ?: $locked->title));
                }
                $cleanCaption = ArticleMutationService::sanitizeMediaText($caption);
                $safeAlt = e($cleanAlt);
                $safeCaption = e($cleanCaption);
                $figure = "\n<figure class=\"wp-block-image size-large\"><img src=\"{$safeUrl}\" alt=\"{$safeAlt}\" loading=\"lazy\" />";
                if ($safeCaption !== '') {
                    $figure .= "<figcaption>{$safeCaption}</figcaption>";
                }
                $figure .= "</figure>\n";

                if (preg_match_all('/<\/h2>/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
                    $existingImgs = substr_count($content, '<img');
                    $idx = $targetH2Index !== null ? min($targetH2Index, count($matches[0]) - 1) : min($existingImgs, count($matches[0]) - 1);
                    $pos = $matches[0][$idx][1] + strlen($matches[0][$idx][0]);
                    $updates['content'] = substr($content, 0, $pos).$figure.substr($content, $pos);
                } else {
                    $updates['content'] = $figure.$content;
                }
            }

            if (! empty($updates)) {
                $locked->forceFill($updates)->save();
            }
        });
    }

    protected function targetImageCount(Article $article): int
    {
        $plan = $article->media_plan ?? [];
        $keywordMeta = $article->keyword?->meta ?? [];
        $max = (int) config('ai.image_generation.max_inline_count', 10);

        if (isset($plan['inline_image_count']) && is_numeric($plan['inline_image_count'])) {
            return max(0, min($max, (int) $plan['inline_image_count']));
        }

        if (isset($keywordMeta['inline_image_count']) && is_numeric($keywordMeta['inline_image_count'])) {
            return max(0, min($max, (int) $keywordMeta['inline_image_count']));
        }

        if (class_exists(ImagePlannerService::class)) {
            $wordCount = (int) ($article->word_count ?: str_word_count(strip_tags((string) $article->content)));
            preg_match_all('/<h2[^>]*>/i', (string) $article->content, $h2Matches);
            $h2Count = count($h2Matches[0] ?? []);
            $lengthTier = (string) (
                data_get($article->pipeline_status, 'content_brief.desired_length')
                ?: data_get($article->outline, 'content_brief.desired_length')
                ?: ''
            );

            return max(0, min($max, app(ImagePlannerService::class)->calculateOptimalInlineImageCount($wordCount, $h2Count, $lengthTier)));
        }

        $default = (int) config('ai.image_generation.default_inline_count', 3);

        return max(0, min($max, $default));
    }

    protected function sourceStrategy(Article $article): string
    {
        $plan = $article->media_plan ?? [];
        $keywordMeta = $article->keyword?->meta ?? [];
        $explicit = $plan['image_source'] ?? $plan['image_source_strategy'] ?? $keywordMeta['image_source'] ?? null;

        if (is_string($explicit) && in_array($explicit, ['stock', 'ai', 'hybrid'], true)) {
            return $explicit;
        }

        return app(WorkspaceAIConfigService::class)->resolveImageSourceStrategy($article->workspace_id);
    }

    protected function stockQuery(Article $article): string
    {
        $plan = $article->media_plan ?? [];
        $keyword = $article->focus_keyword ?: $article->keyword?->keyword ?: $article->title;
        $prompt = trim((string) ($plan['image_search_query'] ?? $plan['image_generation_prompt'] ?? ''));

        return $prompt !== '' ? $prompt : $keyword;
    }

    protected function englishFallbackStockQuery(Article $article): string
    {
        $text = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title.' '.$article->website?->niche)), 'UTF-8');

        return match (true) {
            (bool) preg_match('/niềng\s+răng|chỉnh\s+nha|hàm\s+duy\s+trì|mắc\s+cài/u', $text) => 'orthodontic dental care',
            (bool) preg_match('/nha\s+khoa|răng|implant|veneer|tẩy\s+trắng/u', $text) => 'dental clinic dentist',
            (bool) preg_match('/bảo\s+vệ|an\s+ninh|vệ\s+sĩ|tuần\s+tra|camera\s+giám\s+sát/u', $text) => 'security guard officer building',
            (bool) preg_match('/y\s+tế|bệnh\s+viện|phòng\s+khám|bác\s+sĩ|sức\s+khỏe/u', $text) => 'medical doctor clinic',
            (bool) preg_match('/spa|thẩm\s+mỹ|làm\s+đẹp|da\s+liễu/u', $text) => 'skincare dermatology clinic',
            (bool) preg_match('/bất\s+động\s+sản|căn\s+hộ|chung\s+cư|nhà\s+đất/u', $text) => 'modern apartment architecture',
            (bool) preg_match('/tài\s+chính|ngân\s+hàng|đầu\s+tư|chứng\s+khoán/u', $text) => 'financial planning office',
            (bool) preg_match('/luật|pháp\s+lý|doanh\s+nghiệp/u', $text) => 'law office consultation',
            (bool) preg_match('/công\s+nghệ|phần\s+mềm|cloud|seo|marketing/u', $text) => 'software engineering office',
            default => '',
        };
    }

    protected function imagePrompts(Article $article, int $count): array
    {
        $plan = $article->media_plan ?? [];
        $keyword = $article->focus_keyword ?: $article->keyword?->keyword ?: $article->title;
        $basePrompt = trim((string) ($plan['image_generation_prompt'] ?? $article->keyword?->meta['image_generation_prompt'] ?? ''));

        if ($basePrompt === '' && ! empty($plan['image_plan']['inline_image_plans']) && is_array($plan['image_plan']['inline_image_plans'])) {
            $plannedPrompts = [];
            foreach (array_slice($plan['image_plan']['inline_image_plans'], 0, $count) as $item) {
                if (! empty($item['prompt'])) {
                    $plannedPrompts[] = (string) $item['prompt'];
                }
            }
            if (count($plannedPrompts) === $count) {
                return $plannedPrompts;
            }
        }

        $headings = $this->extractHeadings((string) $article->content);
        $prompts = [];

        for ($i = 0; $i < $count; $i++) {
            $section = $headings[$i] ?? $article->title;
            $prompts[] = trim(implode(' ', array_filter([
                $basePrompt ?: "A clean premium editorial website image for a Vietnamese SEO article about {$keyword}.",
                "Section concept: {$section}.",
                'Photorealistic, modern, elegant composition, natural light, no watermark, no text overlay, suitable for a WordPress article.',
            ])));
        }

        return $prompts;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findPlannedItemByPrompt(Article $article, string $prompt): ?array
    {
        $inlinePlans = data_get($article->media_plan, 'image_plan.inline_image_plans', []);
        if (! is_array($inlinePlans)) {
            return null;
        }
        foreach ($inlinePlans as $item) {
            if (is_array($item) && ($item['prompt'] ?? '') === $prompt) {
                return $item;
            }
        }

        return $inlinePlans[0] ?? null;
    }

    protected function extractHeadings(string $html): array
    {
        preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/is', $html, $matches);

        return array_values(array_filter(array_map(
            fn (string $heading) => trim(strip_tags($heading)),
            $matches[1] ?? []
        )));
    }

    protected function extractImageBytes(array $payload): ?string
    {
        $direct = data_get($payload, 'predictions.0.bytesBase64Encoded')
            ?: data_get($payload, 'predictions.0.image.bytesBase64Encoded')
            ?: data_get($payload, 'predictions.0.image.imageBytes')
            ?: data_get($payload, 'generatedImages.0.image.imageBytes');

        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        // Gemini native image generation (:generateContent -> inlineData.data)
        $parts = data_get($payload, 'candidates.0.content.parts', []);
        if (is_array($parts)) {
            foreach ($parts as $part) {
                $inline = data_get($part, 'inlineData.data') ?: data_get($part, 'inline_data.data');
                if (is_string($inline) && $inline !== '') {
                    return $inline;
                }
            }
        }

        return null;
    }

    protected function captionFromPrompt(string $prompt): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $prompt) ?? $prompt), 0, 180);
    }
}
