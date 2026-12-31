<?php

namespace App\Services\SEO;

/**
 * Chuẩn hóa chuỗi đa ngành để so khớp từ khóa SEO chính xác trong tiếng Việt và tiếng Anh:
 * - Xử lý linh hoạt dấu chấm viết tắt (TP.HCM <-> TPHCM <-> TP HCM, Q.1 <-> Q1)
 * - Chuẩn hóa gạch nối, dấu câu nhẹ và khoảng trắng thừa
 * - Không phụ thuộc bất kỳ ngành hàng cụ thể nào
 */
class KeywordNormalizer
{
    /**
     * Chuẩn hóa văn bản về dạng so khớp linh hoạt (giữ dấu tiếng Việt, gộp viết tắt & bỏ dấu câu phân tách).
     */
    public static function normalizeForMatching(string $text): string
    {
        $clean = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = mb_strtolower($clean, 'UTF-8');

        // Chuẩn hóa các dạng viết tắt hành chính phổ biến (tp.hcm / tp. hcm / tp hcm -> tphcm)
        $clean = (string) preg_replace('/\btp\s*[\.\-]?\s*hcm\b/u', 'tphcm', $clean);
        $clean = (string) preg_replace('/\btp\s*[\.\-]\s*hồ\s+chí\s+minh\b/u', 'tp hồ chí minh', $clean);

        // Xóa dấu chấm giữa các chữ cái viết tắt (vd: a.b.c -> abc, b.2.b -> b2b)
        $clean = (string) preg_replace('/(?<=[\p{L}\p{N}])\.(?=[\p{L}\p{N}])/u', '', $clean);

        // Thay dấu câu ngăn cách nhẹ thành khoảng trắng
        $clean = (string) preg_replace('/[\-\–\—\/_,:;()\[\]{}"\'“”‘’]+/u', ' ', $clean);
        $clean = (string) preg_replace('/\s+/u', ' ', $clean);

        return trim($clean);
    }

    /**
     * Kiểm tra $haystack có chứa $keyword theo chuẩn khớp tự nhiên (không bị gãy bởi dấu chấm viết tắt hay dấu nối).
     */
    public static function containsKeyword(string $haystack, string $keyword): bool
    {
        $normKw = self::normalizeForMatching($keyword);
        if ($normKw === '') {
            return false;
        }

        $normText = self::normalizeForMatching($haystack);
        if ($normText === '') {
            return false;
        }

        return str_contains($normText, $normKw);
    }

    /**
     * Đếm số lần xuất hiện của $keyword trong $haystack sau khi chuẩn hóa dấu chấm/gạch nối.
     */
    public static function countOccurrences(string $haystack, string $keyword): int
    {
        $normKw = self::normalizeForMatching($keyword);
        if ($normKw === '') {
            return 0;
        }

        $normText = self::normalizeForMatching($haystack);
        if ($normText === '') {
            return 0;
        }

        return mb_substr_count($normText, $normKw, 'UTF-8');
    }

    /**
     * Đếm số từ (token) của từ khóa chính để tính Keyword Density đúng chuẩn SEO:
     * density = (occurrences * keyword_word_count / total_words) * 100.
     */
    public static function keywordWordCount(string $keyword): int
    {
        $normKw = self::normalizeForMatching($keyword);
        if ($normKw === '') {
            return 1;
        }

        $tokens = preg_split('/\s+/u', $normKw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return max(1, count($tokens));
    }
}
