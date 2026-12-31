<?php

namespace App\Services\Article;

class ArticleContentFormatter
{
    public function normalize(string $content, ?string $title = null): string
    {
        $content = trim($content);
        $content = $this->unwrapJsonContent($content);
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = str_replace(['\\n', "\r\n", "\r"], "\n", $content);
        $content = preg_replace('/```(?:html|json)?|```/i', '', $content) ?? $content;

        if (! str_contains($content, '<') || $this->looksLikeMarkdown($content)) {
            $content = $this->looksLikeMarkdown($content)
                ? $this->markdownToHtml($content, $title)
                : $this->plainTextToHtml($content, $title);
        }

        $content = $this->convertMarkdownLinksToHtml($content);
        $content = self::stripInternalMarkers($content);
        $content = $this->stripDuplicateTitle($content, $title);
        $content = $this->normalizeHeadings($content);
        $content = $this->normalizeParagraphs($content);
        $content = $this->normalizeLists($content);
        $content = $this->removeEmptyTags($content);
        $content = $this->sanitizeHtml($content);

        return trim($content);
    }

    /**
     * Phát hiện các mã tham chiếu / đánh dấu nội bộ hệ thống lọt vào nội dung bài viết
     * (ví dụ: [@Fact1], [@Fact 12], [Fact #1], [Fact 1], [FACT_2], [Source #1], [Citation 1], [TODO:...], [INSERT ...]).
     *
     * @return array<int, string>
     */
    public static function detectInternalMarkers(string $content): array
    {
        if (trim($content) === '') {
            return [];
        }

        $pattern = '/(?:\[\s*(?:@?Fact(?:\s*#?\s*\d+(?:\s*[,;&\-]\s*@?Fact\s*#?\s*\d+|\s*[,;&\-]\s*#?\d+)*|\s*_\s*\d+)|FACT[_\-\s#]*\d+|Source\s*#?\s*\d+|Citation\s*#?\s*\d+|Ref\s*#?\s*\d+|TODO\b[^\]]*|INSERT\b[^\]]*|PLACEHOLDER\b[^\]]*)\s*\]|【\s*(?:@?Fact[^】]*|Source[^】]*)\s*】)/iu';

        if (! preg_match_all($pattern, $content, $matches)) {
            return [];
        }

        return array_values(array_unique(array_map('trim', $matches[0])));
    }

    /**
     * Xóa sạch các mã tham chiếu nội bộ ([@Fact1], [Fact #1], [Source #1]...) khỏi văn bản/HTML
     * và dọn khoảng trắng dư trước dấu câu mà không làm hỏng thẻ HTML.
     */
    public static function stripInternalMarkers(string $content): string
    {
        if (trim($content) === '') {
            return $content;
        }

        $pattern = '/\s*(?:\[\s*(?:@?Fact(?:\s*#?\s*\d+(?:\s*[,;&\-]\s*@?Fact\s*#?\s*\d+|\s*[,;&\-]\s*#?\d+)*|\s*_\s*\d+)|FACT[_\-\s#]*\d+|Source\s*#?\s*\d+|Citation\s*#?\s*\d+|Ref\s*#?\s*\d+|TODO\b[^\]]*|INSERT\b[^\]]*|PLACEHOLDER\b[^\]]*)\s*\]|【\s*(?:@?Fact[^】]*|Source[^】]*)\s*】)/iu';

        $parts = preg_split('/(<[^>]+>)/u', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts)) {
            $cleaned = (string) preg_replace($pattern, '', $content);

            return (string) preg_replace('/[ \t]+([.,;:!?\)])/u', '$1', $cleaned);
        }

        foreach ($parts as &$part) {
            if ($part === '' || str_starts_with($part, '<')) {
                continue;
            }
            if (! preg_match($pattern, $part)) {
                continue;
            }
            $part = (string) preg_replace($pattern, '', $part);
            $part = (string) preg_replace('/[ \t]{2,}/u', ' ', $part);
            $part = (string) preg_replace('/[ \t]+([.,;:!?\)])/u', '$1', $part);
            $part = (string) preg_replace('/\(\s+\)/u', '', $part);
        }
        unset($part);

        return implode('', $parts);
    }

    /**
     * Chuyển đổi các link dạng Markdown [anchor](url) thành thẻ <a href="url">anchor</a> kể cả bên trong HTML.
     * Bỏ qua cú pháp ảnh ![alt](url) và chặn URL nguy hiểm (javascript:, data:, vbscript:).
     */
    public function convertMarkdownLinksToHtml(string $content): string
    {
        if (! str_contains($content, '](')) {
            return $content;
        }

        // Chỉ xử lý phần văn bản ngoài thẻ HTML (và không xử lý bên trong thẻ <a> đã mở)
        $parts = preg_split('/(<[^>]+>)/u', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts)) {
            return $content;
        }

        $insideAnchor = false;
        foreach ($parts as &$part) {
            if ($part === '') {
                continue;
            }

            if (str_starts_with($part, '<')) {
                if (preg_match('/^<a\b/i', $part)) {
                    $insideAnchor = true;
                } elseif (preg_match('/^<\/a>/i', $part)) {
                    $insideAnchor = false;
                }

                continue;
            }

            if ($insideAnchor || ! str_contains($part, '](')) {
                continue;
            }

            $part = (string) preg_replace_callback(
                '/(?<!!)\[([^\[\]\n]{1,200})\]\(\s*([^\s\)]+)\s*\)/u',
                static function (array $m): string {
                    $anchor = trim($m[1]);
                    $url = trim($m[2]);

                    if ($anchor === '' || $url === '') {
                        return $m[0];
                    }

                    // Chỉ cho phép URL http(s) hoặc đường dẫn tương đối bắt đầu bằng /
                    if (! preg_match('/^(?:https?:\/\/|\/(?!\/))/i', $url)) {
                        return e($anchor);
                    }

                    return '<a href="'.e($url).'">'.e($anchor).'</a>';
                },
                $part
            );
        }
        unset($part);

        return implode('', $parts);
    }

    /**
     * Trích xuất danh sách FAQ (câu hỏi + câu trả lời) trực tiếp từ HTML bài viết
     * để đồng bộ 100% giữa nội dung hiển thị và Schema JSON-LD FAQPage (tuân thủ Google Structured Data).
     *
     * @return array<int, array{question: string, answer: string}>
     */
    public static function extractFaqsFromHtml(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        if (! preg_match('/<h2\b[^>]*>[^<]*(?:câu\s+hỏi\s+thường\s+gặp|faq|giải\s+đáp\s+thắc\s+mắc)[^<]*<\/h2>([\s\S]*?)(?=<h2\b|<blockquote\b|$)/iu', $html, $faqSec)) {
            return [];
        }

        $section = $faqSec[1];
        if (! preg_match_all('/<h3\b[^>]*>([\s\S]*?)<\/h3>([\s\S]*?)(?=<h3\b|$)/iu', $section, $items, PREG_SET_ORDER)) {
            return [];
        }

        $faqs = [];
        foreach ($items as $item) {
            $question = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($item[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $answer = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($item[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            if ($question !== '' && mb_strlen($answer, 'UTF-8') >= 15) {
                $faqs[] = [
                    'question' => $question,
                    'answer' => $answer,
                ];
            }
        }

        return $faqs;
    }

    public function sanitizeHtml(string $html): string
    {
        $html = preg_replace('/<(script|iframe|object|embed|form)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $html = preg_replace('/<(script|iframe|object|embed|form)\b[^>]*\/?>/is', '', $html) ?? $html;
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'>\s]*\2/i', '$1="#"', $html) ?? $html;

        return $html;
    }

    private function looksLikeMarkdown(string $content): bool
    {
        if (preg_match('/<(h[1-6]|p|table|ul|ol|div)\b/i', $content)) {
            return false;
        }

        return (bool) preg_match('/(^|\n)\s*(#{1,6}\s+|\|.*\|.*\n\s*\|[\s:\-|]+\|)/m', $content)
            || str_contains($content, '**');
    }

    private function markdownToHtml(string $markdown, ?string $title): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $html = [];
        $inUl = false;
        $inOl = false;
        $i = 0;
        $count = count($lines);

        $closeLists = function () use (&$html, &$inUl, &$inOl): void {
            if ($inUl) {
                $html[] = '</ul>';
                $inUl = false;
            }
            if ($inOl) {
                $html[] = '</ol>';
                $inOl = false;
            }
        };

        $inline = static function (string $text): string {
            $escaped = e($text);
            $escaped = preg_replace_callback(
                '/(?<!!)\[([^\[\]\n]{1,200})\]\(\s*([^\s\)]+)\s*\)/u',
                static function (array $m): string {
                    $anchor = trim($m[1]);
                    $url = html_entity_decode(trim($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($anchor === '' || ! preg_match('/^(?:https?:\/\/|\/(?!\/))/i', $url)) {
                        return $anchor !== '' ? $anchor : $m[0];
                    }

                    return '<a href="'.e($url).'">'.$anchor.'</a>';
                },
                $escaped
            ) ?? $escaped;
            $escaped = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
            $escaped = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/u', '<em>$1</em>', $escaped) ?? $escaped;
            $escaped = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $escaped) ?? $escaped;

            return $escaped;
        };

        while ($i < $count) {
            $line = trim($lines[$i]);

            if ($line === '') {
                $closeLists();
                $i++;
                continue;
            }

            // Markdown table detection
            if (
                str_contains($line, '|')
                && $i + 1 < $count
                && preg_match('/^\|?[\s:\-|]+\|[\s:\-|]*$/', trim($lines[$i + 1]))
            ) {
                $closeLists();
                $headers = array_values(array_filter(array_map('trim', explode('|', trim($line, '|'))), static fn ($c) => $c !== ''));
                $i += 2;
                $rows = [];
                while ($i < $count && str_contains(trim($lines[$i]), '|')) {
                    $cells = array_map('trim', explode('|', trim(trim($lines[$i]), '|')));
                    $rows[] = $cells;
                    $i++;
                }

                $tableHtml = '<table><thead><tr>';
                foreach ($headers as $h) {
                    $tableHtml .= '<th>'.$inline($h).'</th>';
                }
                $tableHtml .= '</tr></thead><tbody>';
                foreach ($rows as $row) {
                    $tableHtml .= '<tr>';
                    foreach ($row as $cell) {
                        $tableHtml .= '<td>'.$inline($cell).'</td>';
                    }
                    $tableHtml .= '</tr>';
                }
                $tableHtml .= '</tbody></table>';
                $html[] = $tableHtml;
                continue;
            }

            // Headings (#..######)
            if (preg_match('/^(#{1,6})\s+(.+)$/u', $line, $m)) {
                $closeLists();
                $level = min(6, max(2, strlen($m[1])));
                $headingText = trim($m[2]);
                if ($title && mb_strtolower($headingText) === mb_strtolower($title)) {
                    $i++;
                    continue;
                }
                $html[] = "<h{$level}>".$inline($headingText)."</h{$level}>";
                $i++;
                continue;
            }

            // Unordered list
            if (preg_match('/^[-*•]\s+(.+)$/u', $line, $m)) {
                if ($inOl) {
                    $html[] = '</ol>';
                    $inOl = false;
                }
                if (! $inUl) {
                    $html[] = '<ul>';
                    $inUl = true;
                }
                $html[] = '<li>'.$inline($m[1]).'</li>';
                $i++;
                continue;
            }

            // Ordered list
            if (preg_match('/^\d+[.)]\s+(.+)$/u', $line, $m)) {
                if ($inUl) {
                    $html[] = '</ul>';
                    $inUl = false;
                }
                if (! $inOl) {
                    $html[] = '<ol>';
                    $inOl = true;
                }
                $html[] = '<li>'.$inline($m[1]).'</li>';
                $i++;
                continue;
            }

            $closeLists();
            $html[] = '<p>'.$inline($line).'</p>';
            $i++;
        }

        $closeLists();

        return implode("\n", $html);
    }

    public function wordCount(string $content): int
    {
        $text = trim(strip_tags($content));
        if ($text === '') {
            return 0;
        }

        preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);

        return count($matches[0] ?? []);
    }

    public function insertInternalLinks(string $content, string|array|null $links): array
    {
        $items = is_array($links) ? $links : $this->parseLinks((string) $links);
        $added = [];

        foreach ($items as $item) {
            $url = trim((string) ($item['url'] ?? ''));
            $anchor = trim((string) ($item['anchor'] ?? $item['anchor_text'] ?? ''));

            if ($url === '' || $anchor === '' || str_contains($content, 'href="'.e($url).'"')) {
                continue;
            }

            $pattern = '/'.preg_quote($anchor, '/').'(?![^<]*>|[^<>]*<\/a>)/iu';
            $replacement = '<a href="'.e($url).'">'.e($anchor).'</a>';
            $updated = preg_replace($pattern, $replacement, $content, 1);

            if (is_string($updated) && $updated !== $content) {
                $content = $updated;
                $added[] = ['url' => $url, 'anchor_text' => $anchor];
            }
        }

        return [$content, $added];
    }

    private function unwrapJsonContent(string $content): string
    {
        $clean = trim(preg_replace('/^```(?:json)?\s*(.*?)\s*```$/is', '$1', $content) ?? $content);
        $decoded = json_decode($clean, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && isset($decoded['content'])) {
            return (string) $decoded['content'];
        }

        return $content;
    }

    private function plainTextToHtml(string $content, ?string $title): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $content))));
        $html = '';

        foreach ($lines as $line) {
            if ($title && mb_strtolower($line) === mb_strtolower($title)) {
                continue;
            }

            if (preg_match('/^[-*•]\s+(.+)$/u', $line, $matches)) {
                $html .= '<ul><li>'.e($matches[1]).'</li></ul>';

                continue;
            }

            if (mb_strlen($line) < 90 && ! str_ends_with($line, '.')) {
                $html .= '<h2>'.e($line).'</h2>';

                continue;
            }

            $html .= '<p>'.e($line).'</p>';
        }

        return $html;
    }

    private function stripDuplicateTitle(string $content, ?string $title): string
    {
        $content = preg_replace('/<h1[^>]*>.*?<\/h1>/is', '', $content, 1) ?? $content;

        if ($title) {
            $quoted = preg_quote($title, '/');
            $content = preg_replace('/^\s*'.$quoted.'\s*/iu', '', $content, 1) ?? $content;
        }

        return $content;
    }

    private function normalizeHeadings(string $content): string
    {
        $content = preg_replace('/<h1([^>]*)>/i', '<h2$1>', $content) ?? $content;

        return preg_replace('/<\/h1>/i', '</h2>', $content) ?? $content;
    }

    private function normalizeParagraphs(string $content): string
    {
        $content = preg_replace('/(?:\n\s*){2,}/', "\n", $content) ?? $content;
        $content = preg_replace('/<p>\s*(<h[2-4][^>]*>.*?<\/h[2-4]>)\s*<\/p>/is', '$1', $content) ?? $content;

        return preg_replace('/<p>\s*<\/p>/i', '', $content) ?? $content;
    }

    private function normalizeLists(string $content): string
    {
        $content = preg_replace('/<\/ul>\s*<ul>/i', '', $content) ?? $content;

        return preg_replace('/<li>\s*<\/li>/i', '', $content) ?? $content;
    }

    private function removeEmptyTags(string $content): string
    {
        return preg_replace('/<(p|h2|h3|h4)[^>]*>\s*(?:&nbsp;)?\s*<\/\1>/i', '', $content) ?? $content;
    }

    private function parseLinks(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        $items = [];
        foreach (preg_split('/[;\n]+/', $value) ?: [] as $chunk) {
            $parts = array_map('trim', explode('|', $chunk));
            if (! empty($parts[0])) {
                $items[] = [
                    'url' => $parts[0],
                    'anchor' => $parts[1] ?? parse_url($parts[0], PHP_URL_HOST) ?? $parts[0],
                ];
            }
        }

        return $items;
    }
}
