<?php

namespace App\Services\Media;

use App\Models\Article;
use Illuminate\Support\Str;
use Throwable;

class ChatbotImageSelectorService
{
    /**
     * Số lần sử dụng lại tối đa cho mỗi ảnh trước khi ưu tiên loại khỏi vòng xoay.
     */
    public const MAX_IMAGE_REUSE_LIMIT = 10;

    /**
     * Số bài viết gần nhất dùng để hạn chế lặp ảnh giữa các bài sát nhau.
     */
    public const RECENT_ARTICLES_WINDOW = 5;

    /**
     * Tỷ lệ ảnh AI tối đa cho phép (10% tổng số ảnh) — chỉ dùng khi tìm ảnh mạng bị thiếu.
     */
    public const MAX_AI_IMAGE_RATIO = 0.10;

    public function __construct(
        protected ?StockImageSearchService $stockSearch = null
    ) {
        $this->stockSearch = $this->stockSearch ?? app(StockImageSearchService::class);
    }

    /**
     * Thống kê lịch sử sử dụng hình ảnh trong workspace để:
     * 1. Tránh lặp ảnh giữa các bài viết gần nhau (RECENT_ARTICLES_WINDOW).
     * 2. Giới hạn mỗi ảnh dùng tối đa MAX_IMAGE_REUSE_LIMIT (10) lần.
     * 3. Kiểm soát hạn mức ảnh AI tối đa MAX_AI_IMAGE_RATIO (10%).
     *
     * @return array{
     *   usage_counts: array<string, int>,
     *   recent_urls: array<string, bool>,
     *   total_images: int,
     *   ai_images: int
     * }
     */
    public function analyzeWorkspaceImageHistory(?int $workspaceId): array
    {
        if (! $workspaceId) {
            return [
                'usage_counts' => [],
                'recent_urls' => [],
                'total_images' => 0,
                'ai_images' => 0,
            ];
        }

        $articles = Article::where('workspace_id', $workspaceId)
            ->latest('id')
            ->limit(200)
            ->get(['id', 'featured_image_url', 'media_plan']);

        $usageCounts = [];
        $recentUrls = [];
        $totalImages = 0;
        $aiImages = 0;

        foreach ($articles as $idx => $article) {
            $plan = is_array($article->media_plan) ? $article->media_plan : [];
            $sourceUrls = is_array($plan['source_image_urls'] ?? null) ? $plan['source_image_urls'] : [];

            if (empty($sourceUrls) && ! empty($article->featured_image_url)) {
                $sourceUrls[] = $article->featured_image_url;
            }

            foreach ($sourceUrls as $rawUrl) {
                if (! is_string($rawUrl) || trim($rawUrl) === '') {
                    continue;
                }
                $canonical = $this->normalizeUrl($rawUrl);
                $usageCounts[$canonical] = ($usageCounts[$canonical] ?? 0) + 1;

                if ($idx < self::RECENT_ARTICLES_WINDOW) {
                    $recentUrls[$canonical] = true;
                }
            }

            $articleTotal = (int) ($plan['total_image_count'] ?? 0);
            if ($articleTotal <= 0) {
                $inlineCount = (int) ($plan['inline_image_count'] ?? 0);
                $articleTotal = ($article->featured_image_url ? 1 : 0) + $inlineCount;
            }
            $totalImages += $articleTotal;
            $aiImages += (int) ($plan['ai_image_count'] ?? 0);
        }

        return [
            'usage_counts' => $usageCounts,
            'recent_urls' => $recentUrls,
            'total_images' => $totalImages,
            'ai_images' => $aiImages,
        ];
    }

    /**
     * Kiểm tra xem có được phép gọi AI tạo ảnh dự phòng hay không.
     * Quy định nghiêm ngặt: Tổng số ảnh AI không vượt quá 10% tổng số ảnh.
     */
    public function canUseAiImageFallback(
        int $historicalTotalImages,
        int $historicalAiImages,
        int $plannedArticleImages,
        int $currentArticleAiUsed
    ): bool {
        $totalPool = max(0, $historicalTotalImages) + max(1, $plannedArticleImages);
        $maxAiAllowed = (int) floor($totalPool * self::MAX_AI_IMAGE_RATIO);

        return ($historicalAiImages + $currentArticleAiUsed) < $maxAiAllowed;
    }

    /**
     * Tìm kiếm ảnh trên mạng trước (Pexels / Unsplash API) và kết hợp với kho ảnh web theo ngành.
     *
     * @param  array<int, array{url: string, desc: string, alt: string, caption: string}>  $fallbackPool
     * @return array<int, array{url: string, desc: string, alt: string, caption: string, is_live_web?: bool}>
     */
    public function gatherWebImageCandidates(
        string $keyword,
        array $fallbackPool,
        int $desiredCount = 10
    ): array {
        $candidates = [];
        $seen = [];

        // Ưu tiên 1: Tìm ảnh trực tiếp từ mạng (Pexels / Unsplash API) nếu có cấu hình key
        try {
            $liveResults = $this->stockSearch->search($keyword, max(8, $desiredCount * 2));
            foreach ($liveResults as $item) {
                $url = (string) ($item['url'] ?? '');
                if ($url === '') {
                    continue;
                }
                $canonical = $this->normalizeUrl($url);
                if (isset($seen[$canonical])) {
                    continue;
                }
                $seen[$canonical] = true;
                $candidates[] = [
                    'url' => $url,
                    'desc' => (string) ($item['alt'] ?? $keyword),
                    'alt' => $this->sanitizeImageLabel((string) ($item['alt'] ?? ''), $keyword),
                    'caption' => $this->sanitizeImageLabel((string) ($item['alt'] ?? ''), $keyword),
                    'is_live_web' => true,
                ];
            }
        } catch (Throwable) {
            // Bỏ qua lỗi mạng từ API tìm kiếm, tự động dùng kho ảnh web bên dưới
        }

        // Ưu tiên 2: Bổ sung từ kho ảnh web theo ngành nghề
        foreach ($fallbackPool as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '') {
                continue;
            }
            $canonical = $this->normalizeUrl($url);
            if (isset($seen[$canonical])) {
                continue;
            }
            $seen[$canonical] = true;
            $candidates[] = [
                'url' => $url,
                'desc' => (string) ($item['desc'] ?? $keyword),
                'alt' => $this->sanitizeImageLabel((string) ($item['alt'] ?? ''), $keyword),
                'caption' => $this->sanitizeImageLabel((string) ($item['caption'] ?? ''), $keyword),
                'is_live_web' => false,
            ];
        }

        return $candidates;
    }

    /**
     * Chọn danh sách ảnh tốt nhất theo quy tắc:
     * 1. Không trùng ảnh trong cùng 1 bài viết.
     * 2. Tránh lặp ảnh đã xuất hiện trong các bài viết gần nhất (RECENT_ARTICLES_WINDOW).
     * 3. Không vượt quá giới hạn MAX_IMAGE_REUSE_LIMIT (10 lần).
     * 4. Ưu tiên ảnh có số lần dùng ít nhất.
     *
     * @param  array<int, array{url: string, desc: string, alt: string, caption: string, is_live_web?: bool}>  $candidates
     * @param  array<string, int>  $usageCounts
     * @param  array<string, bool>  $recentUrls
     * @param  array<string, bool>  $excludeInCurrentArticle
     * @return array{url: string, desc: string, alt: string, caption: string, is_live_web?: bool}|null
     */
    public function pickNextBestCandidate(
        array $candidates,
        array $usageCounts,
        array $recentUrls,
        array $excludeInCurrentArticle = []
    ): ?array {
        $tier1FreshNonRecent = [];
        $tier2UnderLimit = [];

        foreach ($candidates as $candidate) {
            $canonical = $this->normalizeUrl($candidate['url']);
            if (isset($excludeInCurrentArticle[$canonical])) {
                continue;
            }

            $count = $usageCounts[$canonical] ?? 0;
            if ($count >= self::MAX_IMAGE_REUSE_LIMIT) {
                continue;
            }

            $entry = [
                'candidate' => $candidate,
                'count' => $count,
                'is_live' => ! empty($candidate['is_live_web']) ? 0 : 1,
                'tie_breaker' => random_int(0, 10000),
            ];

            if (! isset($recentUrls[$canonical])) {
                $tier1FreshNonRecent[] = $entry;
            } else {
                $tier2UnderLimit[] = $entry;
            }
        }

        $sorter = function (array $a, array $b): int {
            // Ưu tiên ảnh live web -> số lần dùng ít nhất -> ngẫu nhiên nhẹ khi hòa
            return [$a['is_live'], $a['count'], $a['tie_breaker']]
                <=> [$b['is_live'], $b['count'], $b['tie_breaker']];
        };

        if (! empty($tier1FreshNonRecent)) {
            usort($tier1FreshNonRecent, $sorter);

            return $tier1FreshNonRecent[0]['candidate'];
        }

        if (! empty($tier2UnderLimit)) {
            usort($tier2UnderLimit, $sorter);

            return $tier2UnderLimit[0]['candidate'];
        }

        return null;
    }

    /**
     * Làm sạch tên ảnh / chú thích ảnh:
     * - Ghi đúng tên hình
     * - Bỏ hoàn toàn chữ "minh họa", "hình minh họa", "ảnh minh họa"
     * - Bỏ hoàn toàn nguồn lấy ảnh (Unsplash, Pexels, AI Photorealistic, Nguồn: ...)
     */
    public function sanitizeImageLabel(string $label, string $fallback = ''): string
    {
        $clean = trim($label);

        // Xóa phần nguồn trong ngoặc đơn ở cuối: (Nguồn: ...), (Ảnh minh họa Stock ...), (Unsplash/Pexels)
        $clean = preg_replace('/\s*\([^)]*(nguồn|source|unsplash|pexels|pixabay|stock|photorealistic|ai\b|minh họa)[^)]*\)\s*$/iu', '', $clean) ?? $clean;

        // Xóa phần "Nguồn: ..." nếu đứng sau dấu gạch ngang hoặc chấm
        $clean = preg_replace('/[\s\-–—\.]*nguồn\s*(ảnh)?\s*:.*$/iu', '', $clean) ?? $clean;

        // Xóa các tiền tố "Hình minh họa cho phần:", "Hình minh họa", "Ảnh minh họa", "Minh họa"
        $clean = preg_replace('/^(hình\s+ảnh\s+minh\s+họa|hình\s+minh\s+họa|ảnh\s+minh\s+họa|minh\s+họa)(\s+cho\s+phần|\s+về|\s+cho)?\s*:?\s*/iu', '', $clean) ?? $clean;

        // Xóa chữ "minh họa" còn sót giữa câu nếu đứng kèm "hình/ảnh"
        $clean = preg_replace('/\b(hình|ảnh)\s+minh\s+họa\b/iu', '$1', $clean) ?? $clean;
        $clean = preg_replace('/\bminh\s+họa\b/iu', '', $clean) ?? $clean;

        // Chuẩn hóa khoảng trắng và dấu câu dư thừa
        $clean = preg_replace('/\s{2,}/u', ' ', $clean) ?? $clean;
        $clean = trim($clean, " \t\n\r\0\x0B:-–—");

        if ($clean === '') {
            $clean = trim($fallback);
        }

        if ($clean !== '') {
            $clean = Str::ucfirst($clean);
        }

        return $clean;
    }

    /**
     * Chuẩn hóa URL ảnh để so sánh trùng lặp chính xác.
     */
    public function normalizeUrl(string $url): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['host'])) {
            return strtolower($trimmed);
        }

        return strtolower(($parts['scheme'] ?? 'https').'://'.$parts['host'].($parts['path'] ?? ''));
    }
}
