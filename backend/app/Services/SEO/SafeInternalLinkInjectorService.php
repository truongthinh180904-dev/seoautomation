<?php

namespace App\Services\SEO;

use App\Models\Article;
use App\Services\Article\ArticleMutationService;
use App\Services\Memory\WorkspaceKnowledgeMemoryService;
use App\Services\Quality\ContentCoherenceValidator;

/**
 * Bộ chèn Internal Link an toàn, đa ngành, không phụ thuộc CMS:
 * - Chỉ sử dụng URL đã xác minh HTTP 200 thật từ WorkspaceKnowledgeMemoryService (bài đã đăng hoặc trang sống trên website).
 * - Phân bổ link vào các đoạn <p> khác nhau trong thân bài (tối đa 1 link/đoạn, không chèn vào H2/H3/table/figure/FAQ/link sẵn có).
 * - Ưu tiên gắn trực tiếp vào cụm từ liên quan có sẵn trong đoạn; chỉ bổ sung 1 câu tham chiếu ngữ cảnh tự nhiên khi chưa khớp cụm từ.
 * - Kiểm tra ContentCoherenceValidator trước khi lưu và đồng bộ cả cột articles.internal_links.
 */
class SafeInternalLinkInjectorService
{
    /**
     * Đảm bảo bài viết có tối thiểu $minLinks liên kết nội bộ HTTP 200 hợp lệ.
     *
     * @return int Số liên kết nội bộ thực tế sau khi xử lý
     */
    public function ensureMinimumInternalLinks(Article $article, int $minLinks = 2, int $maxLinks = 3): int
    {
        $html = (string) $article->content;
        if (trim($html) === '') {
            return 0;
        }

        $existingLinks = $this->extractExistingInternalLinks($article, $html);
        if (count($existingLinks) >= $minLinks) {
            $this->syncInternalLinksColumn($article, $existingLinks);

            return count($existingLinks);
        }

        $candidates = app(WorkspaceKnowledgeMemoryService::class)
            ->findRelatedArticlesForInternalLinks($article, max($maxLinks + 2, 5));

        if (empty($candidates)) {
            return count($existingLinks);
        }

        $existingNormUrls = array_map(
            static fn (array $item): string => rtrim(strtolower($item['url']), '/'),
            $existingLinks
        );

        $needed = max(0, min($maxLinks, max($minLinks, 2)) - count($existingLinks));
        $toInject = [];
        foreach ($candidates as $cand) {
            $url = trim((string) ($cand['url'] ?? ''));
            $norm = rtrim(strtolower($url), '/');
            if ($url === '' || ! str_starts_with($url, 'http') || in_array($norm, $existingNormUrls, true)) {
                continue;
            }
            $anchor = trim((string) ($cand['anchor'] ?? $cand['title'] ?? ''));
            if ($anchor === '') {
                continue;
            }
            $toInject[] = [
                'url' => $url,
                'anchor' => $anchor,
                'title' => (string) ($cand['title'] ?? $anchor),
            ];
            $existingNormUrls[] = $norm;
            if (count($toInject) >= $needed) {
                break;
            }
        }

        if (empty($toInject)) {
            return count($existingLinks);
        }

        $updatedHtml = $this->injectLinksIntoParagraphs($html, $toInject);
        if ($updatedHtml === $html) {
            return count($existingLinks);
        }

        $coherence = app(ContentCoherenceValidator::class)->analyze($updatedHtml);
        if (! $coherence['passed']) {
            return count($existingLinks);
        }

        $finalLinks = $this->extractExistingInternalLinks($article, $updatedHtml);

        app(ArticleMutationService::class)->mutate($article->id, function (Article $locked) use ($updatedHtml, $finalLinks) {
            $locked->content = $updatedHtml;
            $locked->internal_links = $finalLinks;
            $locked->save();
        });

        return count($finalLinks);
    }

    /**
     * @param  array<int, array{url: string, anchor: string, title: string}>  $linksToInject
     */
    protected function injectLinksIntoParagraphs(string $html, array $linksToInject): string
    {
        // Tìm vị trí bắt đầu mục FAQ / Nguồn tham khảo để chỉ chèn link vào phần thân bài phía trước
        $cutoffPos = strlen($html);
        if (preg_match('/<h2\b[^>]*>[^<]*(?:câu\s+hỏi\s+thường\s+gặp|faq|nguồn\s+tham\s+khảo)[^<]*<\/h2>/iu', $html, $cutMatch, PREG_OFFSET_CAPTURE)) {
            $cutoffPos = (int) $cutMatch[0][1];
        }

        $bodyPart = substr($html, 0, $cutoffPos);
        $tailPart = substr($html, $cutoffPos);

        if (! preg_match_all('/<p\b[^>]*>[\s\S]*?<\/p>/iu', $bodyPart, $pMatches, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        // Lọc các đoạn <p> đủ dài, chưa chứa thẻ <a>, không phải đoạn mở bài đầu tiên
        $eligibleIndices = [];
        foreach ($pMatches[0] as $idx => $match) {
            if ($idx === 0) {
                continue;
            }
            $pHtml = $match[0];
            if (stripos($pHtml, '<a ') !== false || stripos($pHtml, '<a\t') !== false) {
                continue;
            }
            $pPlain = trim(strip_tags($pHtml));
            if (mb_strlen($pPlain, 'UTF-8') >= 120) {
                $eligibleIndices[] = $idx;
            }
        }

        if (empty($eligibleIndices)) {
            return $html;
        }

        $replacements = [];
        $usedParagraphs = [];

        foreach ($linksToInject as $linkIdx => $link) {
            $anchor = $link['anchor'];
            $url = $link['url'];
            $safeHref = e($url);
            $safeAnchor = e($anchor);

            // Bước 1: Thử tìm đoạn văn chứa cụm từ gần khớp với anchor hoặc slug để gắn link trực tiếp tự nhiên
            $placed = false;
            $keywordsToTry = $this->buildAnchorMatchCandidates($anchor, $url);

            foreach ($eligibleIndices as $pIdx) {
                if (isset($usedParagraphs[$pIdx])) {
                    continue;
                }
                $pHtml = $pMatches[0][$pIdx][0];
                foreach ($keywordsToTry as $phrase) {
                    $quoted = preg_quote($phrase, '/');
                    // Chỉ thay text nằm ngoài thẻ HTML
                    $candidateHtml = (string) preg_replace_callback(
                        '/(<[^>]+>)|(?<![\p{L}\p{N}])('.$quoted.')(?![\p{L}\p{N}])/iu',
                        static function (array $m) use ($safeHref, &$placed): string {
                            if (! empty($m[1])) {
                                return $m[1];
                            }
                            if ($placed) {
                                return $m[0];
                            }
                            $placed = true;

                            return '<a href="'.$safeHref.'">'.$m[2].'</a>';
                        },
                        $pHtml
                    );

                    if ($placed && $candidateHtml !== $pHtml) {
                        $replacements[$pIdx] = $candidateHtml;
                        $usedParagraphs[$pIdx] = true;
                        break 2;
                    }
                }
            }

            if ($placed) {
                continue;
            }

            // Bước 2: Phân bổ đều vào các đoạn thân bài chưa có link bằng 1 câu tham chiếu ngữ cảnh tự nhiên
            $remainingEligible = array_values(array_filter($eligibleIndices, static fn (int $i) => ! isset($usedParagraphs[$i])));
            if (empty($remainingEligible)) {
                break;
            }

            // Chọn các đoạn cách nhau đều trên thân bài (khoảng 35%, 65%, 85%)
            $slotRatio = match ($linkIdx) {
                0 => 0.35,
                1 => 0.68,
                default => 0.88,
            };
            $pickPos = min(count($remainingEligible) - 1, (int) floor(count($remainingEligible) * $slotRatio));
            $chosenIdx = $remainingEligible[$pickPos];
            $pHtml = $pMatches[0][$chosenIdx][0];

            $naturalSentence = $this->buildContextualSentence($safeHref, $safeAnchor, $url);
            $newPHtml = preg_replace('/<\/p>\s*$/i', ' '.$naturalSentence.'</p>', $pHtml, 1) ?? $pHtml;

            if ($newPHtml !== $pHtml) {
                $replacements[$chosenIdx] = $newPHtml;
                $usedParagraphs[$chosenIdx] = true;
            }
        }

        if (empty($replacements)) {
            return $html;
        }

        // Thay thế từ cuối lên đầu để giữ nguyên byte offset
        krsort($replacements);
        foreach ($replacements as $pIdx => $newPHtml) {
            $offset = (int) $pMatches[0][$pIdx][1];
            $length = strlen($pMatches[0][$pIdx][0]);
            $bodyPart = substr($bodyPart, 0, $offset).$newPHtml.substr($bodyPart, $offset + $length);
        }

        return $bodyPart.$tailPart;
    }

    /**
     * @return array<int, string>
     */
    protected function buildAnchorMatchCandidates(string $anchor, string $url): array
    {
        $candidates = [];
        $cleanAnchor = trim($anchor);
        if (mb_strlen($cleanAnchor, 'UTF-8') >= 5 && mb_strlen($cleanAnchor, 'UTF-8') <= 65) {
            $candidates[] = $cleanAnchor;
        }

        // Tách cụm từ tự nhiên từ slug trang (100% đa ngành)
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path !== '') {
            $segments = array_values(array_filter(explode('/', $path), static fn (string $s) => $s !== ''));
            $last = end($segments) ?: '';
            $cleanSlug = trim((string) preg_replace('/-[A-Za-z0-9]{5}$/', '', $last));
            $humanSlug = trim((string) preg_replace('/\s+/u', ' ', str_replace(['-', '_'], ' ', $cleanSlug)));
            if (mb_strlen($humanSlug, 'UTF-8') >= 6) {
                $candidates[] = $humanSlug;
            }
        }

        // Các cụm điều hướng phổ quát dùng chung cho mọi ngành hàng (chỉ dùng cụm >= 3 từ, tránh anchor 1-2 từ chung chung)
        $lowerPath = strtolower($path);
        $universalMap = [
            'profile' => ['hồ sơ năng lực doanh nghiệp', 'hồ sơ năng lực'],
            'ho-so' => ['hồ sơ năng lực doanh nghiệp', 'hồ sơ năng lực'],
            'about' => ['giới thiệu năng lực doanh nghiệp', 'giới thiệu doanh nghiệp'],
            'gioi-thieu' => ['giới thiệu năng lực doanh nghiệp', 'giới thiệu doanh nghiệp'],
            'contact' => ['liên hệ tư vấn trực tiếp', 'khảo sát thực tế miễn phí'],
            'lien-he' => ['liên hệ tư vấn trực tiếp', 'khảo sát thực tế miễn phí'],
            'pricing' => ['bảng giá dịch vụ chi tiết', 'báo giá chi tiết'],
            'bang-gia' => ['bảng giá dịch vụ chi tiết', 'báo giá chi tiết'],
        ];

        foreach ($universalMap as $slugPart => $phrases) {
            if (str_contains($lowerPath, $slugPart)) {
                foreach ($phrases as $ph) {
                    $candidates[] = $ph;
                }
            }
        }

        return array_values(array_unique($candidates));
    }

    protected function buildContextualSentence(string $safeHref, string $safeAnchor, string $url): string
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        $variant = abs(crc32($url.'|'.$safeAnchor)) % 3;

        if (str_contains($path, 'contact') || str_contains($path, 'lien-he')) {
            return match ($variant) {
                0 => 'Doanh nghiệp có thể trao đổi trực tiếp qua trang <a href="'.$safeHref.'">'.$safeAnchor.'</a> để đặt lịch khảo sát phù hợp.',
                1 => 'Để nhận phương án chi tiết theo đúng mặt bằng thực tế, bạn có thể gửi yêu cầu tại mục <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
                default => 'Ban quản lý có thể kết nối trực tiếp qua kênh <a href="'.$safeHref.'">'.$safeAnchor.'</a> để đối chiếu phương án triển khai.',
            };
        }
        if (str_contains($path, 'profile') || str_contains($path, 'ho-so')) {
            return match ($variant) {
                0 => 'Bạn có thể đối chiếu pháp lý và kinh nghiệm triển khai trong phần <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
                1 => 'Toàn bộ thông tin năng lực tổ chức và chứng nhận hoạt động được tổng hợp tại <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
                default => 'Để đánh giá khách quan trước khi ký hợp đồng, hãy xem thêm tài liệu <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
            };
        }
        if (str_contains($path, 'about') || str_contains($path, 'gioi-thieu')) {
            return match ($variant) {
                0 => 'Mô hình tổ chức và tiêu chuẩn vận hành chi tiết được trình bày tại trang <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
                1 => 'Bạn có thể tìm hiểu thêm về nền tảng pháp lý và đội ngũ điều hành trong mục <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
                default => 'Các nguyên tắc kiểm soát chất lượng dịch vụ được hệ thống hóa rõ ràng tại <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
            };
        }

        return match ($variant) {
            0 => 'Bạn có thể tham khảo thêm phương án triển khai thực tế tại trang <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
            1 => 'Chi tiết hạng mục dịch vụ và phạm vi đáp ứng được cập nhật đầy đủ ở mục <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
            default => 'Xem thêm cấu trúc triển khai thực tế trong chuyên mục <a href="'.$safeHref.'">'.$safeAnchor.'</a>.',
        };
    }

    /**
     * @return array<int, array{url: string, anchor: string}>
     */
    protected function extractExistingInternalLinks(Article $article, string $html): array
    {
        $hosts = array_filter(array_unique([
            preg_replace('/^www\./', '', strtolower((string) ($article->website?->domain ?? ''))),
            preg_replace('/^www\./', '', strtolower((string) parse_url((string) ($article->website?->url ?? ''), PHP_URL_HOST))),
            preg_replace('/^www\./', '', strtolower((string) parse_url((string) ($article->wordpressSite?->url ?? ''), PHP_URL_HOST))),
        ]));

        $links = [];
        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']+)\1[^>]*>([\s\S]*?)<\/a>/iu', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $href = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($href === '' || str_starts_with($href, '#') || preg_match('/^(?:mailto:|tel:|javascript:)/i', $href)) {
                    continue;
                }
                $isRelative = str_starts_with($href, '/') && ! str_starts_with($href, '//');
                $hrefHost = preg_replace('/^www\./', '', strtolower((string) parse_url($href, PHP_URL_HOST)));
                $isInternal = $isRelative || ($hrefHost !== '' && ! empty($hosts) && in_array($hrefHost, $hosts, true));

                if ($isInternal) {
                    $norm = rtrim(strtolower($href), '/');
                    $links[$norm] = [
                        'url' => $href,
                        'anchor' => trim(strip_tags($m[3])),
                    ];
                }
            }
        }

        return array_values($links);
    }

    /**
     * @param  array<int, array{url: string, anchor: string}>  $links
     */
    protected function syncInternalLinksColumn(Article $article, array $links): void
    {
        if (empty($links)) {
            return;
        }
        $current = is_array($article->internal_links) ? $article->internal_links : [];
        if (count($current) < count($links)) {
            $article->forceFill(['internal_links' => $links])->save();
        }
    }
}
