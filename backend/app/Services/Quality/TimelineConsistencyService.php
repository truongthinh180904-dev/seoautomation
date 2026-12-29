<?php

namespace App\Services\Quality;

/**
 * Kiểm tra mâu thuẫn mốc thời gian trong cùng một bài viết bằng code deterministic:
 * 1. Mâu thuẫn giữa tiêu đề giai đoạn (H2/H3, vd "Giai đoạn từ ngày thứ 3 đến ngày thứ 10")
 *    và mốc thời gian khuyến nghị bên trong chính mục đó (vd "Sau 24 giờ", "sau 1 ngày").
 * 2. Mâu thuẫn giữa 2 câu khác nhau trong bài khi quy định các khoảng thời gian rời nhau
 *    (không giao nhau và chênh lệch rõ rệt) cho cùng một hành động/mốc chăm sóc.
 */
class TimelineConsistencyService
{
    /**
     * Các nhóm hành động cụ thể cần đối chiếu nhất quán mốc thời gian trong cùng bài viết.
     *
     * @var array<string, array{label: string, pattern: string}>
     */
    protected const ACTION_GROUPS = [
        'gauze_biting' => [
            'label' => 'cắn gạc cầm máu',
            'pattern' => '/(?:cắn\s+(?:chặt\s+)?(?:miếng\s+)?gạc|giữ\s+(?:nguyên\s+)?miếng\s+gạc)/iu',
        ],
        'water_flosser' => [
            'label' => 'dùng tăm nước',
            'pattern' => '/tăm\s+nước/iu',
        ],
        'normal_eating' => [
            'label' => 'quay lại ăn uống bình thường',
            'pattern' => '/(?:trở\s+lại|quay\s+lại|chuyển\s+dần\s+trở\s+lại)[^.;\n]{0,30}ăn\s+uống\s+bình\s+thường/iu',
        ],
        'rinsing_start' => [
            'label' => 'bắt đầu súc miệng sau nhổ răng',
            'pattern' => '/(?:(?:sau|từ)\s+\d+(?:[.,]\d+)?\s*(?:phút|giờ|h|ngày|tuần)[^,.;\n]{0,25}súc\s+miệng|súc\s+miệng[^,.;\n]{0,25}(?:sau|từ)\s+\d+(?:[.,]\d+)?\s*(?:phút|giờ|h|ngày|tuần))/iu',
        ],
        'retainer_duration' => [
            'label' => 'thời gian đeo hàm duy trì',
            'pattern' => '/đeo\s+hàm\s+duy\s+trì/iu',
        ],
        'follow_up_interval' => [
            'label' => 'lịch tái khám định kỳ',
            'pattern' => '/tái\s+khám\s+định\s+kỳ/iu',
        ],
    ];

    /**
     * @return array{passed: bool, conflicts: array<int, string>}
     */
    public function analyze(string $htmlContent): array
    {
        $conflicts = [];

        if (trim($htmlContent) === '') {
            return ['passed' => true, 'conflicts' => []];
        }

        // 1. Kiểm tra mâu thuẫn giữa tiêu đề mục (H2/H3) và câu hướng dẫn nằm ngay trong mục đó
        foreach ($this->extractHeadingSections($htmlContent) as $section) {
            $headingRange = $this->extractDayStageFromHeading($section['heading']);
            if ($headingRange === null) {
                continue;
            }

            // Chỉ kiểm tra khi tiêu đề chỉ rõ một giai đoạn bắt đầu từ ngày thứ >= 3 (tức sau >= 48 giờ)
            // hoặc sau >= 48 giờ / >= 1 tuần
            if ($headingRange['min_hours'] < 48.0) {
                continue;
            }

            foreach ($this->splitSentences($section['body']) as $sentence) {
                // Bỏ qua câu nhắc lại lịch sử ("trước đó", "khác với giai đoạn đầu", "so với 24 giờ đầu")
                if (preg_match('/(?:khác\s+với|so\s+với|trước\s+đó|sau\s+khi\s+đã\s+qua|tiếp\s+nối)/iu', $sentence)) {
                    continue;
                }

                // Tìm mốc bắt đầu dạng "Sau 24 giờ", "sau 1 ngày", "ngay từ ngày đầu"
                $sentenceStart = $this->extractActionStartHours($sentence);
                if ($sentenceStart !== null && $sentenceStart < $headingRange['min_hours']) {
                    $conflicts[] = sprintf(
                        'Mâu thuẫn mốc thời gian giữa tiêu đề mục "%s" (từ %.0f giờ trở đi) và nội dung bên trong "%s" (chỉ mốc %.0f giờ).',
                        $section['heading'],
                        $headingRange['min_hours'],
                        mb_substr($sentence, 0, 140, 'UTF-8'),
                        $sentenceStart
                    );
                }
            }
        }

        // 2. Kiểm tra mâu thuẫn giữa các câu quy định mốc thời gian rời nhau cho cùng một hành động
        $plainText = $this->htmlToSentencesText($htmlContent);
        $sentences = $this->splitSentences($plainText);

        foreach (self::ACTION_GROUPS as $group) {
            $mentions = [];
            foreach ($sentences as $sentence) {
                if (! preg_match($group['pattern'], $sentence, $match)) {
                    continue;
                }
                // Ưu tiên lấy khoảng thời gian ngay trong mệnh đề khớp hành động để tránh lấy nhầm mốc của hành động khác cùng câu
                $clause = $match[0];
                $range = $this->extractPrimaryDurationHours($clause)
                    ?? $this->extractPrimaryDurationHours($sentence);
                if ($range === null) {
                    continue;
                }
                $mentions[] = [
                    'sentence' => $sentence,
                    'min_hours' => $range['min_hours'],
                    'max_hours' => $range['max_hours'],
                    'raw' => $range['raw'],
                ];
            }

            if (count($mentions) < 2) {
                continue;
            }

            for ($i = 0; $i < count($mentions); $i++) {
                for ($j = $i + 1; $j < count($mentions); $j++) {
                    $a = $mentions[$i];
                    $b = $mentions[$j];

                    // Hai khoảng giao nhau thì không coi là mâu thuẫn
                    if ($a['min_hours'] <= $b['max_hours'] && $b['min_hours'] <= $a['max_hours']) {
                        continue;
                    }

                    $lowerMax = min($a['max_hours'], $b['max_hours']);
                    $higherMin = max($a['min_hours'], $b['min_hours']);

                    // Phải chênh lệch rõ rệt (>= 1.5x) mới báo mâu thuẫn để tránh bắt nhầm cách làm tròn
                    if ($lowerMax > 0 && ($higherMin / $lowerMax) >= 1.5) {
                        $conflicts[] = sprintf(
                            'Mâu thuẫn mốc thời gian cho "%s": "%s" (%s) trái ngược với "%s" (%s).',
                            $group['label'],
                            mb_substr($a['sentence'], 0, 110, 'UTF-8'),
                            $a['raw'],
                            mb_substr($b['sentence'], 0, 110, 'UTF-8'),
                            $b['raw']
                        );
                        break 2;
                    }
                }
            }
        }

        $conflicts = array_values(array_unique($conflicts));

        return [
            'passed' => empty($conflicts),
            'conflicts' => $conflicts,
        ];
    }

    /**
     * @return array<int, array{heading: string, body: string}>
     */
    protected function extractHeadingSections(string $html): array
    {
        if (! preg_match_all('/<h([23])[^>]*>(.*?)<\/h\1>/isu', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $sections = [];
        $count = count($matches[0]);
        for ($i = 0; $i < $count; $i++) {
            $headingText = trim(html_entity_decode(strip_tags($matches[2][$i][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $bodyStart = $matches[0][$i][1] + strlen($matches[0][$i][0]);
            $bodyEnd = ($i + 1 < $count) ? $matches[0][$i + 1][1] : strlen($html);
            $rawBody = substr($html, $bodyStart, max(0, $bodyEnd - $bodyStart));

            // Loại bỏ bảng tổng hợp toàn bài khi đối chiếu nội dung riêng của 1 mục giai đoạn
            $rawBodyNoTable = preg_replace('/<table\b[^>]*>.*?<\/table>/isu', ' ', $rawBody) ?? $rawBody;

            $sections[] = [
                'heading' => $headingText,
                'body' => $this->htmlToSentencesText($rawBodyNoTable),
            ];
        }

        return $sections;
    }

    /**
     * Trích mốc bắt đầu từ tiêu đề giai đoạn (vd "Giai đoạn từ ngày thứ 3 đến ngày thứ 10" -> min_hours = 48).
     *
     * @return array{min_hours: float, max_hours: float}|null
     */
    protected function extractDayStageFromHeading(string $heading): ?array
    {
        // "từ ngày thứ 3 đến ngày thứ 10" / "từ ngày 3 đến ngày 7" / "sau ngày thứ 3"
        if (preg_match('/(?:từ|sau)\s+ngày(?:\s+thứ)?\s*(\d+)(?:\s*(?:đến|tới|\-|–)\s*(?:ngày(?:\s+thứ)?\s*)?(\d+))?/iu', $heading, $m)) {
            $startDay = (int) $m[1];
            $endDay = isset($m[2]) ? (int) $m[2] : $startDay;
            if ($startDay >= 2) {
                // Ngày thứ 1 = 0..24h, ngày thứ 2 = 24..48h, ngày thứ 3 bắt đầu từ 48h
                return [
                    'min_hours' => ($startDay - 1) * 24.0,
                    'max_hours' => $endDay * 24.0,
                ];
            }
        }

        // "sau 48 giờ", "từ 72 giờ trở đi", "từ tuần thứ 2"
        if (preg_match('/(?:từ|sau)\s+(\d+)\s*(giờ|h|tuần)/iu', $heading, $m)) {
            $val = (float) $m[1];
            $unit = mb_strtolower($m[2], 'UTF-8');
            $hours = $unit === 'tuần' ? $val * 168.0 : $val;

            return ['min_hours' => $hours, 'max_hours' => $hours * 2];
        }

        return null;
    }

    /**
     * Trích mốc bắt đầu hành động trong câu ("Sau 24 giờ...", "sau 1 ngày...", "ngay từ ngày đầu...").
     */
    protected function extractActionStartHours(string $sentence): ?float
    {
        if (preg_match('/(?:sau|từ)\s+(\d+(?:[.,]\d+)?)\s*(giờ|h|ngày|tuần)(?![\p{L}\p{N}])/iu', $sentence, $m)) {
            $val = (float) str_replace(',', '.', $m[1]);
            $unit = mb_strtolower($m[2], 'UTF-8');

            return match ($unit) {
                'giờ', 'h' => $val,
                'ngày' => $val * 24.0,
                'tuần' => $val * 168.0,
                default => null,
            };
        }

        if (preg_match('/ngay\s+(?:từ\s+)?ngày\s+đầu(?:\s+tiên)?/iu', $sentence)) {
            return 0.0;
        }

        return null;
    }

    /**
     * Trích khoảng thời gian chính (quy đổi ra giờ) trong 1 câu.
     *
     * @return array{min_hours: float, max_hours: float, raw: string}|null
     */
    protected function extractPrimaryDurationHours(string $sentence): ?array
    {
        // Dạng khoảng: "30–45 phút", "2 đến 3 ngày", "3-6 tháng", "24–48 giờ"
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:phút|giờ|h|ngày|tuần|tháng|năm)?\s*(?:\-|–|đến|tới)\s*(\d+(?:[.,]\d+)?)\s*(phút|giờ|h|ngày|tuần|tháng|năm)(?![\p{L}\p{N}])/iu', $sentence, $m)) {
            $v1 = (float) str_replace(',', '.', $m[1]);
            $v2 = (float) str_replace(',', '.', $m[2]);
            $mult = $this->unitToHours(mb_strtolower($m[3], 'UTF-8'));
            if ($mult > 0 && $v1 <= $v2) {
                return [
                    'min_hours' => $v1 * $mult,
                    'max_hours' => $v2 * $mult,
                    'raw' => trim($m[0]),
                ];
            }
        }

        // Dạng đơn: "30 phút", "24 giờ", "2 tuần", "1 tháng"
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(phút|giờ|h|ngày|tuần|tháng|năm)(?![\p{L}\p{N}])/iu', $sentence, $m)) {
            $v = (float) str_replace(',', '.', $m[1]);
            $mult = $this->unitToHours(mb_strtolower($m[2], 'UTF-8'));
            if ($mult > 0) {
                return [
                    'min_hours' => $v * $mult,
                    'max_hours' => $v * $mult,
                    'raw' => trim($m[0]),
                ];
            }
        }

        return null;
    }

    protected function unitToHours(string $unit): float
    {
        return match ($unit) {
            'phút' => 1.0 / 60.0,
            'giờ', 'h' => 1.0,
            'ngày' => 24.0,
            'tuần' => 168.0,
            'tháng' => 720.0,
            'năm' => 8760.0,
            default => 0.0,
        };
    }

    protected function htmlToSentencesText(string $html): string
    {
        $text = preg_replace('/<\/(p|li|h[1-6]|tr|td|th|div|br)>/iu', ". \n", $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t]+/u', ' ', $text));
    }

    /**
     * @return array<int, string>
     */
    protected function splitSentences(string $text): array
    {
        $parts = preg_split('/(?<=[\.\!\?])\s+|\n+/u', $text) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $clean = trim((string) preg_replace('/\s+/u', ' ', $p));
            if (mb_strlen($clean, 'UTF-8') >= 10) {
                $out[] = $clean;
            }
        }

        return $out;
    }
}
