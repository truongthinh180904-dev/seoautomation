<?php

namespace App\Services\Quality;

/**
 * Kiểm tra toàn vẹn ngữ nghĩa & cấu trúc bài viết (100% đa ngành — không phụ thuộc ngành hàng cụ thể):
 * 1. Danh sách / trình tự đánh số đủ số thứ tự (không mất "Thứ nhất" khi có "Thứ hai/Thứ ba", không đứt "Bước 1 -> Bước 3").
 * 2. Bảng biểu sạch, không có ô rỗng, không có chữ viết sẵn/placeholder lạc ngữ cảnh (vd: "Theo hướng dẫn của bác sĩ" trong bài ngoài y tế, "TODO", "N/A").
 * 3. Không có câu mở đầu bằng đại từ hồi chỉ lơ lửng trỏ tới ý đã bị xóa ("Quy định này...", "Đây là căn cứ...", "Con số trên...").
 * 4. Không có tiêu đề mồ côi / rỗng nội dung (`<h2>`/`<h3>` không có đoạn văn/danh sách/bảng bên dưới).
 */
class ContentCoherenceValidator
{
    /**
     * Các cụm chữ viết sẵn (canned placeholder) tuyệt đối không được xuất hiện trong ô bảng hoặc văn bản sau sửa.
     *
     * @var array<int, string>
     */
    protected const CANNED_TABLE_PLACEHOLDER_PATTERNS = [
        '/^\s*theo\s+hướng\s+dẫn\s+của\s+bác\s+sĩ\s*\.?\s*$/iu',
        '/^\s*(?:n\/a|tbd|todo|placeholder|đang\s+cập\s+nhật|chưa\s+có\s+thông\s+tin|\-+|\.+)\s*$/iu',
    ];

    /**
     * Đánh giá toàn diện tính mạch lạc & toàn vẹn cấu trúc HTML bài viết.
     *
     * @return array{passed: bool, issues: array<int, string>}
     */
    public function analyze(string $html, ?string $industryKey = null): array
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return ['passed' => true, 'issues' => []];
        }

        $issues = array_merge(
            $this->checkOrphanHeadings($trimmed),
            $this->checkBrokenSequences($trimmed),
            $this->checkTableIntegrity($trimmed, $industryKey),
            $this->checkDanglingReferences($trimmed),
            $this->checkDanglingStructuralReferences($trimmed)
        );

        $issues = array_values(array_unique(array_filter($issues)));

        return [
            'passed' => empty($issues),
            'issues' => $issues,
        ];
    }

    /**
     * 1. Phát hiện tiêu đề H2/H3 rỗng hoặc mồ côi (liền kề ngay tiêu đề tiếp theo hoặc cuối bài mà không có nội dung thực).
     *
     * @return array<int, string>
     */
    protected function checkOrphanHeadings(string $html): array
    {
        $issues = [];

        // Tách theo từng thẻ heading h2/h3
        if (! preg_match_all('/<(h[23])\b[^>]*>([\s\S]*?)<\/\1>/iu', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $count = count($matches[0]);
        for ($i = 0; $i < $count; $i++) {
            $tag = strtolower($matches[1][$i][0]);
            $headingText = $this->plainText($matches[2][$i][0]);
            $startAfter = $matches[0][$i][1] + strlen($matches[0][$i][0]);
            $endPos = ($i + 1 < $count) ? $matches[0][$i + 1][1] : strlen($html);
            $nextTag = ($i + 1 < $count) ? strtolower($matches[1][$i + 1][0]) : null;
            $slice = substr($html, $startAfter, max(0, $endPos - $startAfter));

            // H2 ngay trước H3 là cấu trúc phân cấp bình thường (H2 mở đầu nhóm các H3)
            if ($tag === 'h2' && $nextTag === 'h3') {
                continue;
            }

            // Loại bỏ thẻ figure/img trước khi kiểm tra xem mục có chữ thật không
            $sliceNoMedia = (string) preg_replace('/<figure\b[^>]*>[\s\S]*?<\/figure>/iu', '', $slice);
            $slicePlain = $this->plainText($sliceNoMedia);

            if (mb_strlen($slicePlain, 'UTF-8') < 10) {
                $issues[] = sprintf('Tiêu đề rỗng/không còn nội dung (%s): "%s"', strtoupper($tag), mb_substr($headingText, 0, 100, 'UTF-8'));
            }
        }

        return $issues;
    }

    /**
     * 2. Phát hiện danh sách/trình tự đánh số bị đứt quãng sau khi xóa câu (vd: nói "ba bước" nhưng mất "Thứ nhất" nhảy thẳng "Thứ hai", hoặc "Bước 1 -> Bước 3").
     *
     * @return array<int, string>
     */
    protected function checkBrokenSequences(string $html): array
    {
        $issues = [];

        // Tách theo từng mục H2 để kiểm tra tính liên tục trong từng mục
        $sections = preg_split('/(?=<h2\b[^>]*>)/iu', $html, -1, PREG_SPLIT_NO_EMPTY) ?: [$html];

        $ordinalMap = [
            'thứ nhất' => 1,
            'thứ hai' => 2,
            'thứ ba' => 3,
            'thứ tư' => 4,
            'thứ năm' => 5,
            'thứ sáu' => 6,
        ];

        $announcedCountMap = [
            'hai' => 2, '2' => 2,
            'ba' => 3, '3' => 3,
            'bốn' => 4, '4' => 4,
            'năm' => 5, '5' => 5,
            'sáu' => 6, '6' => 6,
        ];

        foreach ($sections as $secHtml) {
            $heading = '';
            if (preg_match('/<h2\b[^>]*>([\s\S]*?)<\/h2>/iu', $secHtml, $hm)) {
                $heading = $this->plainText($hm[1]);
            }
            $secNoMedia = (string) preg_replace('/<figure\b[^>]*>[\s\S]*?<\/figure>/iu', '', $secHtml);
            $secBody = (string) preg_replace('/<h[23]\b[^>]*>[\s\S]*?<\/h[23]>/iu', "\n", $secNoMedia);
            $secPlain = $this->plainText($secBody);

            // 2a. Kiểm tra chuỗi "Thứ nhất / Thứ hai / Thứ ba..."
            if (preg_match_all('/(?<![\p{L}\p{N}])(thứ\s+(?:nhất|hai|ba|tư|năm|sáu))(?=\s*[,:\.\-–]|\s+là\b|\s+cần\b|\s+nên\b|\s+yêu\s+cầu\b|\s+đề\s+nghị\b|\s+đọc\b|\s+kiểm\s+tra\b)/iu', $secPlain, $ordMatches)) {
                $foundNums = [];
                foreach ($ordMatches[1] as $rawOrd) {
                    $norm = mb_strtolower(preg_replace('/\s+/u', ' ', trim($rawOrd)) ?? $rawOrd, 'UTF-8');
                    if (isset($ordinalMap[$norm])) {
                        $foundNums[] = $ordinalMap[$norm];
                    }
                }
                $uniqueOrdered = array_values(array_unique($foundNums));
                if (! empty($uniqueOrdered)) {
                    $minOrd = min($uniqueOrdered);
                    $maxOrd = max($uniqueOrdered);
                    // Xuất hiện Thứ hai/Thứ ba nhưng thiếu Thứ nhất
                    if ($minOrd > 1) {
                        $issues[] = sprintf(
                            'Danh sách bị thiếu thứ tự mở đầu ("Thứ nhất") trong mục "%s" (chỉ thấy từ mục số %d).',
                            $heading !== '' ? $heading : 'Mở bài',
                            $minOrd
                        );
                    } else {
                        // Kiểm tra bị nhảy cóc giữa chừng (vd: Thứ nhất -> Thứ ba, mất Thứ hai)
                        for ($expected = 1; $expected <= $maxOrd; $expected++) {
                            if (! in_array($expected, $uniqueOrdered, true)) {
                                $issues[] = sprintf(
                                    'Danh sách bị đứt số thứ tự (thiếu mục thứ %d) trong mục "%s".',
                                    $expected,
                                    $heading !== '' ? $heading : 'Mở bài'
                                );
                                break;
                            }
                        }
                    }

                    // Kiểm tra câu mở đầu hứa hẹn N bước/tiêu chí nhưng số mục "Thứ ..." còn lại ít hơn N
                    if (preg_match('/\b(hai|ba|bốn|năm|sáu|[2-6])\s+(?:bước|tiêu\s+chí|yếu\s+tố|nguyên\s+tắc|điểm)\b/iu', $secPlain, $cntMatch)) {
                        $announced = $announcedCountMap[mb_strtolower($cntMatch[1], 'UTF-8')] ?? null;
                        if ($announced !== null && count($uniqueOrdered) < $announced) {
                            $issues[] = sprintf(
                                'Đoạn nêu "%s" nhưng chỉ còn %d mục đánh số trong mục "%s" (dấu hiệu bị xóa mất ý).',
                                trim($cntMatch[0]),
                                count($uniqueOrdered),
                                $heading !== '' ? $heading : 'Mở bài'
                            );
                        }
                    }
                }
            }

            // 2b. Kiểm tra chuỗi "Bước 1, Bước 2, Bước 3..." trong cùng 1 mục H2
            if (preg_match_all('/(?:^|[\.\!\?\n]\s*|\:\s*)bước\s+(\d+)\b/iu', $secPlain, $stepMatches)) {
                $stepNums = array_values(array_unique(array_map('intval', $stepMatches[1])));
                sort($stepNums);
                if (count($stepNums) >= 2) {
                    if ($stepNums[0] > 1) {
                        $issues[] = sprintf('Quy trình "Bước ..." thiếu Bước 1 trong mục "%s".', $heading !== '' ? $heading : 'Thân bài');
                    } else {
                        for ($k = 1; $k < count($stepNums); $k++) {
                            if ($stepNums[$k] !== $stepNums[$k - 1] + 1) {
                                $issues[] = sprintf(
                                    'Quy trình "Bước ..." bị đứt quãng giữa Bước %d và Bước %d trong mục "%s".',
                                    $stepNums[$k - 1],
                                    $stepNums[$k],
                                    $heading !== '' ? $heading : 'Thân bài'
                                );
                                break;
                            }
                        }
                    }
                }
            }
        }

        return $issues;
    }

    /**
     * 3. Kiểm tra bảng HTML: không có ô rỗng, không có chữ viết sẵn/placeholder vô nghĩa, không có dữ liệu lạc ngành.
     *
     * @return array<int, string>
     */
    protected function checkTableIntegrity(string $html, ?string $industryKey = null): array
    {
        $issues = [];

        // Kiểm tra thẻ <table> / <tr> đóng mở cân đối
        $openTables = preg_match_all('/<table\b/i', $html);
        $closeTables = preg_match_all('/<\/table>/i', $html);
        if ($openTables !== $closeTables) {
            $issues[] = "Cấu trúc bảng HTML bị lỗi thẻ đóng/mở ({$openTables} <table> vs {$closeTables} </table>).";
        }

        if (! preg_match_all('/<table\b[^>]*>([\s\S]*?)<\/table>/iu', $html, $tables)) {
            return $issues;
        }

        $isMedical = in_array(strtolower((string) $industryKey), ['healthcare', 'medical', 'dental'], true);

        foreach ($tables[1] as $tableIdx => $tableBody) {
            // Đếm số cột chuẩn từ <thead> (nếu có)
            $expectedCols = 0;
            $firstColHeader = '';
            if (preg_match('/<thead\b[^>]*>([\s\S]*?)<\/thead>/iu', $tableBody, $theadMatch)) {
                if (preg_match_all('/<th\b[^>]*>([\s\S]*?)<\/th>/iu', $theadMatch[1], $thMatches)) {
                    $expectedCols = count($thMatches[1]);
                    $firstColHeader = mb_strtolower($this->plainText($thMatches[1][0] ?? ''), 'UTF-8');
                }
            }

            if (! preg_match_all('/<tr\b[^>]*>([\s\S]*?)<\/tr>/iu', $tableBody, $rows)) {
                continue;
            }

            $bodyRows = [];
            foreach ($rows[1] as $rowIdx => $rowInner) {
                if (stripos($rowInner, '<th') !== false && stripos($rowInner, '<td') === false) {
                    continue;
                }
                if (! preg_match_all('/<td\b[^>]*>([\s\S]*?)<\/td>/iu', $rowInner, $cells)) {
                    continue;
                }
                $plainCells = array_map(fn (string $c) => $this->plainText($c), $cells[1]);
                $bodyRows[] = ['row_idx' => $rowIdx + 1, 'cells' => $plainCells];
            }

            if (empty($bodyRows)) {
                continue;
            }

            if ($expectedCols === 0) {
                $expectedCols = count($bodyRows[0]['cells']);
            }

            // Tính độ dài trung vị của cột 1 để phát hiện ô bị nhồi nhét đoạn văn/bảng giá bất thường (vd 370 ký tự giữa các ô 18 ký tự)
            $col1Lengths = array_map(static fn (array $r): int => mb_strlen($r['cells'][0] ?? '', 'UTF-8'), $bodyRows);
            sort($col1Lengths);
            $midIdx = (int) floor(count($col1Lengths) / 2);
            $col1MedianLen = $col1Lengths[$midIdx] ?? 0;

            $isLabelCol1 = $firstColHeader === '' || (bool) preg_match('/tiêu\s+chí|hạng\s+mục|yếu\s+tố|bước|giai\s+đoạn|danh\s+mục|loại|nhóm|mục/u', $firstColHeader);

            foreach ($bodyRows as $rowData) {
                $rowNum = $rowData['row_idx'];
                $plainCells = $rowData['cells'];
                $firstCell = $plainCells[0] ?? '';

                // 3a. Số cột dòng <tbody> phải khớp số cột tiêu đề bảng
                if ($expectedCols > 0 && count($plainCells) !== $expectedCols) {
                    $issues[] = sprintf(
                        'Bảng #%d dòng #%d sai cấu trúc cột (%d ô thay vì %d cột).',
                        $tableIdx + 1,
                        $rowNum,
                        count($plainCells),
                        $expectedCols
                    );
                }

                foreach ($plainCells as $colIdx => $cellText) {
                    // 3b. Ô rỗng hoàn toàn
                    if ($cellText === '') {
                        $issues[] = sprintf('Bảng #%d dòng #%d cột #%d bị rỗng.', $tableIdx + 1, $rowNum, $colIdx + 1);

                        continue;
                    }

                    // 3c. Ô cột 1 (Tiêu chí/Hạng mục) bị nhồi nguyên đoạn văn dài hoặc đoạn bảng giá thô
                    if ($colIdx === 0) {
                        $len = mb_strlen($cellText, 'UTF-8');
                        $isRawPricingDump = (bool) preg_match('/bảng\s+giá\s+tham\s+khảo[\s\S]{0,80}(?:đồng|vnđ|triệu)[\s\S]{0,200}(?:đã\s+gồm|bao\s+gồm|khảo\s+sát)/iu', $cellText);
                        $isExtremeOutlier = $isLabelCol1 && $len > 140 && $col1MedianLen > 0 && $len >= max(140, $col1MedianLen * 4);
                        $isMultiClauseDump = $len > 160 && substr_count($cellText, ';') >= 2;

                        if ($isRawPricingDump || $isExtremeOutlier || $isMultiClauseDump) {
                            $issues[] = sprintf(
                                'Bảng #%d dòng #%d cột 1 bị nhồi đoạn văn/dữ liệu lệch cấu trúc bảng (%d ký tự): "%s..."',
                                $tableIdx + 1,
                                $rowNum,
                                $len,
                                mb_substr($cellText, 0, 90, 'UTF-8')
                            );
                        }
                    }

                    // 3d. Ô chứa chữ viết sẵn / placeholder
                    foreach (self::CANNED_TABLE_PLACEHOLDER_PATTERNS as $pattern) {
                        if (preg_match($pattern, $cellText)) {
                            if (! $isMedical || ! preg_match('/bác\s+sĩ/iu', $cellText)) {
                                $issues[] = sprintf(
                                    'Bảng #%d dòng "%s" chứa ô viết sẵn/vô nghĩa: "%s".',
                                    $tableIdx + 1,
                                    mb_substr($firstCell, 0, 50, 'UTF-8'),
                                    $cellText
                                );
                                break;
                            }
                        }
                    }

                    // 3e. Ngoài ngành y tế: chặn tuyệt đối cụm "Theo hướng dẫn của bác sĩ" ở bất kỳ ô nào
                    if (! $isMedical && preg_match('/theo\s+hướng\s+dẫn\s+của\s+bác\s+sĩ/iu', $cellText)) {
                        $issues[] = sprintf(
                            'Bảng #%d dòng "%s" chứa nội dung lạc ngành ("Theo hướng dẫn của bác sĩ").',
                            $tableIdx + 1,
                            mb_substr($firstCell, 0, 50, 'UTF-8')
                        );
                    }
                }
            }
        }

        return $issues;
    }

    /**
     * 4. Phát hiện câu mở đầu bằng đại từ hồi chỉ lơ lửng trỏ tới câu/dữ kiện đã bị xóa trước đó
     * (vd: mở đầu mục ngay sau <h3> bằng "Quy định này...", hoặc mở đầu <p> bằng "Đây là căn cứ để ... chứng chỉ" mà đoạn trước không hề nhắc tới chứng chỉ/quy định).
     *
     * @return array<int, string>
     */
    protected function checkDanglingReferences(string $html): array
    {
        $issues = [];

        // Tách theo từng khối heading (<h2> hoặc <h3>)
        $blocks = preg_split('/(?=<h[23]\b[^>]*>)/iu', $html, -1, PREG_SPLIT_NO_EMPTY) ?: [$html];

        // Các cụm hồi chỉ rõ ràng trỏ tới một quy định / số liệu / căn cứ ngay phía trước
        $strictOpeningBackRefPattern = '/^(?:quy\s+định\s+này|mức\s+vốn\s+này|mức\s+giá\s+trên|con\s+số\s+(?:này|trên)|số\s+liệu\s+(?:này|trên)|điều\s+khoản\s+trên|thời\s+hạn\s+này|yêu\s+cầu\s+này|mức\s+phạt\s+này)\b/iu';

        foreach ($blocks as $blockHtml) {
            $heading = '';
            if (preg_match('/<h[23]\b[^>]*>([\s\S]*?)<\/h[23]>/iu', $blockHtml, $hm)) {
                $heading = $this->plainText($hm[1]);
            }

            if (! preg_match_all('/<p\b[^>]*>([\s\S]*?)<\/p>/iu', $blockHtml, $pMatches)) {
                continue;
            }

            $paragraphs = array_values(array_filter(array_map(
                fn (string $p) => $this->plainText($p),
                $pMatches[1]
            ), static fn (string $t) => $t !== ''));

            foreach ($paragraphs as $idx => $pText) {
                // Trường hợp A: Đoạn ĐẦU TIÊN ngay sau tiêu đề <h2>/<h3> mở đầu bằng "Quy định này...", "Con số trên...", "Thời hạn này..." -> chắc chắn mất câu tiền đề!
                if ($idx === 0 && preg_match($strictOpeningBackRefPattern, $pText, $m)) {
                    $issues[] = sprintf(
                        'Câu mở mục "%s" trỏ tới ý đã bị xóa ("%s..."): "%s"',
                        $heading !== '' ? $heading : 'Mục đầu',
                        trim($m[0]),
                        mb_substr($pText, 0, 130, 'UTF-8')
                    );

                    continue;
                }

                // Trường hợp B: Đoạn sau mở đầu bằng "Đây là căn cứ để..." nhưng đối tượng cốt lõi (vd: "chứng chỉ", "giấy phép", "quy định", "thời hạn") không xuất hiện trong đoạn ngay trước đó
                if (preg_match('/^đây\s+là\s+căn\s+cứ\s+để\b([\s\S]{0,160})/iu', $pText, $basisMatch)) {
                    $prevText = $idx > 0 ? mb_strtolower($paragraphs[$idx - 1], 'UTF-8') : '';
                    $tailLower = mb_strtolower($basisMatch[1], 'UTF-8');

                    $keyNouns = ['chứng chỉ', 'giấy phép', 'giấy chứng nhận', 'thời hạn', 'hợp đồng', 'quy định', 'vốn pháp định', 'bảng giá'];
                    $referencedNouns = [];
                    foreach ($keyNouns as $noun) {
                        if (str_contains($tailLower, $noun)) {
                            $referencedNouns[] = $noun;
                        }
                    }

                    if ($idx === 0) {
                        $issues[] = sprintf(
                            'Câu mở mục "%s" trỏ lơ lửng ("Đây là căn cứ để..."): "%s"',
                            $heading !== '' ? $heading : 'Mục đầu',
                            mb_substr($pText, 0, 130, 'UTF-8')
                        );
                    } elseif (! empty($referencedNouns)) {
                        $anyInPrev = false;
                        foreach ($referencedNouns as $noun) {
                            if (str_contains($prevText, $noun)) {
                                $anyInPrev = true;
                                break;
                            }
                        }
                        if (! $anyInPrev) {
                            $issues[] = sprintf(
                                'Câu "Đây là căn cứ để..." trong mục "%s" nhắc tới "%s" nhưng đoạn trước không hề đề cập (dấu hiệu câu tiền đề đã bị xóa): "%s"',
                                $heading !== '' ? $heading : 'Thân bài',
                                implode(', ', $referencedNouns),
                                mb_substr($pText, 0, 130, 'UTF-8')
                            );
                        }
                    }
                }
            }
        }

        return $issues;
    }

    /**
     * 5. Phát hiện câu trỏ tới cấu trúc đã bị xóa ở phía trên (vd: nhắc "checklist ở trên", "bảng giá ở trên",
     * "bảng so sánh ở trên" nhưng phía trước hoàn toàn không có checklist/danh sách hay bảng biểu tương ứng).
     *
     * @return array<int, string>
     */
    protected function checkDanglingStructuralReferences(string $html): array
    {
        $issues = [];

        if (! preg_match_all('/<p\b[^>]*>([\s\S]*?)<\/p>/iu', $html, $pMatches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($pMatches[0] as $idx => $fullMatch) {
            $offset = (int) $fullMatch[1];
            $pText = $this->plainText($pMatches[1][$idx][0]);
            if ($pText === '') {
                continue;
            }

            $htmlBefore = substr($html, 0, $offset);

            // Trỏ tới checklist / danh sách kiểm tra ở trên nhưng không có <ul>/<ol> hay tiêu đề checklist nào phía trước
            if (preg_match('/\b(?:checklist|danh\s+sách\s+kiểm\s+tra)[^\.!\?]{0,80}\b(?:ở\s+trên|phía\s+trên|nêu\s+trên)\b/iu', $pText)) {
                $hasChecklistHeading = (bool) preg_match('/<h[234]\b[^>]*>[^<]*(?:checklist|danh\s+sách\s+kiểm\s+tra|rút\s+gọn|trước\s+khi\s+ký)[^<]*<\/h[234]>/iu', $htmlBefore);
                $hasListBefore = (bool) preg_match('/<(?:ul|ol)\b/i', $htmlBefore);
                if (! $hasChecklistHeading && ! $hasListBefore) {
                    $issues[] = sprintf(
                        'Câu trỏ tới checklist ở trên nhưng bài không có checklist/danh sách nào phía trước: "%s"',
                        mb_substr($pText, 0, 140, 'UTF-8')
                    );
                }
            }

            // Trỏ tới bảng so sánh / bảng giá / bảng tổng hợp ở trên nhưng phía trước không có <table>
            if (preg_match('/\bbảng\s+(?:giá|so\s+sánh|tổng\s+hợp|đối\s+chiếu|tiêu\s+chí)[^\.!\?]{0,60}\b(?:ở\s+trên|phía\s+trên|nêu\s+trên)\b/iu', $pText)) {
                if (stripos($htmlBefore, '<table') === false) {
                    $issues[] = sprintf(
                        'Câu trỏ tới bảng biểu ở trên nhưng bài không có thẻ <table> nào phía trước: "%s"',
                        mb_substr($pText, 0, 140, 'UTF-8')
                    );
                }
            }
        }

        return $issues;
    }

    protected function plainText(string $html): string
    {
        $spaced = (string) preg_replace('/<[^>]+>/u', ' ', $html);
        $decoded = html_entity_decode($spaced, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $decoded));
    }
}
