<?php

namespace App\Services\SEO;

/**
 * Kiểm tra và làm sạch seo_title / seo_description để chỉ hứa những gì nội dung bài viết thực sự có.
 */
class SeoMetadataAlignmentService
{
    /**
     * Đối chiếu lời hứa trong seo_title / seo_description với nội dung bài thật.
     *
     * @return array{
     *     aligned: bool,
     *     seo_title: string,
     *     seo_description: string,
     *     violations: array<int, string>
     * }
     */
    public function align(
        string $seoTitle,
        string $seoDescription,
        string $articleContent,
        string $keyword = ''
    ): array {
        $plainContent = trim((string) preg_replace('/\s+/u', ' ', strip_tags($articleContent)));
        $contentLower = mb_strtolower($plainContent, 'UTF-8');

        $hasPriceData = (bool) preg_match('/\b\d+(?:[.,]\d+)?\s*(?:vnđ|vnd|đồng|đ\/|triệu|nghìn|k\b|usd|\$)/iu', $plainContent)
            || (str_contains($articleContent, '<table') && preg_match('/giá|chi phí|vnđ|đồng/iu', $plainContent));

        $h2h3Count = (preg_match_all('/<h[23]\b/i', $articleContent) ?: 0);
        $liCount = (preg_match_all('/<li\b/i', $articleContent) ?: 0);
        $listItemCapacity = max($h2h3Count, $liCount);

        $hasDoctorName = (bool) preg_match('/\b(?:bs\.|bác sĩ|thạc sĩ|tiến sĩ|pgs\.|gs\.)\s+[A-ZÀ-Ỹ][^\s,<]{1,20}/u', $plainContent);
        $hasSpecificAddress = (bool) preg_match('/\b(?:số\s+\d+|đường\s+[^\s,]+|phường\s+[^\s,]+|quận\s+\d+|tp\.?\s*hcm|hà nội)\b/iu', $plainContent)
            && (bool) preg_match('/\d+\s+[A-Za-zÀ-ỹ]/u', $plainContent);
        $hasComparisonTable = str_contains(mb_strtolower($articleContent, 'UTF-8'), '<table');

        $violations = [];
        $cleanTitle = $seoTitle;
        $cleanDesc = $seoDescription;

        // 1. Hứa "Bảng giá / Giá chi tiết" nhưng bài không có số liệu giá
        if (! $hasPriceData && $this->mentionsPricePromise($seoTitle.' '.$seoDescription)) {
            $violations[] = 'Metadata hứa hẹn bảng giá/chi phí chi tiết nhưng nội dung bài không có số liệu giá.';
            $cleanTitle = $this->stripPattern($cleanTitle, '/(?:\s*[&|,\-–:]\s*)?(?:kèm\s+)?(?:bảng\s+giá(?:\s+chi\s+tiết)?(?:\s+mới\s+nhất)?(?:\s+\d{4})?|giá\s+chi\s+tiết(?:\s+\d{4})?)/iu');
            $cleanDesc = $this->stripPattern($cleanDesc, '/(?:xem\s+ngay\s+|xem\s+|cập\s+nhật\s+)?(?:bảng\s+giá(?:\s+chi\s+tiết)?(?:\s+mới\s+nhất)?(?:\s+\d{4})?)\s*(?:và|,|&)?\s*/iu');
        }

        // 2. Hứa "Top N" nhưng bài không có đủ N mục
        if (preg_match('/\btop\s+(\d+)\b/iu', $seoTitle.' '.$seoDescription, $topMatch)) {
            $promisedCount = (int) $topMatch[1];
            if ($promisedCount > 0 && $listItemCapacity < $promisedCount) {
                $violations[] = "Metadata hứa hẹn 'Top {$promisedCount}' nhưng bài viết không có đủ {$promisedCount} mục thực tế.";
                $cleanTitle = $this->stripPattern($cleanTitle, '/\btop\s+\d+\s*/iu');
                $cleanDesc = $this->stripPattern($cleanDesc, '/\btop\s+\d+\s*/iu');
            }
        }

        // 3. Hứa "Bác sĩ khuyên / chuyên gia khuyên" nhưng bài không có tên bác sĩ xác thực
        if (! $hasDoctorName && preg_match('/bác\s+sĩ\s+(?:khuyên|tư\s+vấn|chia\s+sẻ|đánh\s+giá)/iu', $seoTitle.' '.$seoDescription)) {
            $violations[] = 'Metadata nhắc đến bác sĩ khuyên dùng/tư vấn nhưng bài viết không có thông tin bác sĩ xác thực.';
            $cleanTitle = $this->stripPattern($cleanTitle, '/(?:\s*[\-–|,:]\s*)?(?:được\s+)?bác\s+sĩ\s+(?:khuyên(?:\s+dùng)?|tư\s+vấn|chia\s+sẻ|đánh\s+giá)/iu');
            $cleanDesc = $this->stripPattern($cleanDesc, '/(?:được\s+)?bác\s+sĩ\s+(?:khuyên(?:\s+dùng)?|tư\s+vấn|chia\s+sẻ|đánh\s+giá)/iu');
        }

        // 4. Hứa "Địa chỉ cụ thể" khi bài không có địa chỉ cụ thể
        if (! $hasSpecificAddress && preg_match('/địa\s+chỉ\s+cụ\s+thể/iu', $seoTitle.' '.$seoDescription)) {
            $violations[] = 'Metadata hứa hẹn địa chỉ cụ thể nhưng nội dung bài không có địa chỉ cụ thể.';
            $cleanTitle = $this->stripPattern($cleanTitle, '/(?:\s*[&|,\-–:]\s*)?địa\s+chỉ\s+cụ\s+thể/iu');
            $cleanDesc = $this->stripPattern($cleanDesc, '/địa\s+chỉ\s+cụ\s+thể/iu');
        }

        // 5. Hứa "Bảng so sánh" nhưng bài không có <table>
        if (! $hasComparisonTable && preg_match('/bảng\s+so\s+sánh/iu', $seoTitle.' '.$seoDescription)) {
            $violations[] = 'Metadata hứa hẹn bảng so sánh nhưng bài viết không có bảng.';
            $cleanTitle = $this->stripPattern($cleanTitle, '/(?:\s*[&|,\-–:]\s*)?bảng\s+so\s+sánh/iu');
            $cleanDesc = $this->stripPattern($cleanDesc, '/bảng\s+so\s+sánh/iu');
        }

        $cleanTitle = $this->normalizeMetadataText($cleanTitle, $keyword, 60);
        $cleanTitle = $this->ensureMinTitleLength($cleanTitle, 45, 60);
        $cleanDesc = $this->normalizeMetadataText($cleanDesc, $plainContent, 160);

        return [
            'aligned' => empty($violations),
            'seo_title' => $cleanTitle,
            'seo_description' => $cleanDesc,
            'violations' => $violations,
        ];
    }

    /**
     * Nếu seo_title bị ngắn hơn ngưỡng tối thiểu (vd 41 ký tự < 45 ký tự), bổ sung phần mở rộng trung tính an toàn
     * (không hứa hẹn sai sự thật) để đạt chuẩn 45–60 ký tự trên Google SERP.
     */
    protected function ensureMinTitleLength(string $title, int $minLength, int $maxLength): string
    {
        $len = mb_strlen($title, 'UTF-8');
        if ($len === 0 || $len >= $minLength) {
            return $title;
        }

        $safeSuffixes = [
            ' | Hướng Dẫn Chi Tiết',
            ' — Hướng Dẫn Thực Tế',
            ' | Tiêu Chí Cần Biết',
            ' — Kinh Nghiệm Thực Tế',
            ' Chi Tiết',
        ];

        foreach ($safeSuffixes as $suffix) {
            $candidate = $title.$suffix;
            $candLen = mb_strlen($candidate, 'UTF-8');
            if ($candLen >= $minLength && $candLen <= $maxLength) {
                return $candidate;
            }
        }

        return $title;
    }

    protected function mentionsPricePromise(string $text): bool
    {
        return (bool) preg_match('/bảng\s+giá|giá\s+chi\s+tiết|báo\s+giá\s+trọn\s+gói/iu', $text);
    }

    protected function stripPattern(string $text, string $pattern): string
    {
        $replaced = (string) preg_replace($pattern, ' ', $text);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $replaced));
    }

    protected function normalizeMetadataText(string $text, string $fallback, int $maxLength): string
    {
        $text = trim((string) preg_replace('/\s{2,}/u', ' ', $text));
        $text = trim($text, " \t\n\r\0\x0B-|,:&");

        if ($text === '' && $fallback !== '') {
            $text = trim($fallback);
        }

        return mb_substr($text, 0, $maxLength, 'UTF-8');
    }
}
