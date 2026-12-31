<?php

namespace App\Services\SEO;

use App\Models\Website;
use App\Services\Security\LiveUrlVerifierService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Khám phá các trang nội bộ đang sống (HTTP 200) trực tiếp từ website doanh nghiệp
 * theo cơ chế 100% đa ngành & không phụ thuộc CMS (WordPress, Next.js, Laravel, Haravan, Sapo, Shopify, Custom):
 * 1. Đọc sitemap.xml (nếu có).
 * 2. Quét liên kết nội bộ trên trang chủ & tối đa 2 trang hub dịch vụ/tin tức cấp 1 (cache 6 giờ).
 * 3. Lọc bỏ tuyệt đối tài nguyên tĩnh (.js, .css, ảnh, font, /_next/, /admin, /login...).
 * 4. Xác minh HTTP 200 thật qua LiveUrlVerifierService trước khi đề xuất làm Internal Link.
 */
class WebsiteInternalLinkDiscoveryService
{
    /**
     * @return array<int, array{url: string, title: string, anchor: string}>
     */
    public function discoverLiveInternalPages(Website $website, int $maxPages = 20): array
    {
        $baseUrl = $this->resolveBaseUrl($website);
        if ($baseUrl === '') {
            return [];
        }

        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        if ($host === '') {
            return [];
        }

        // Không gọi mạng thật trong unit/feature test trừ khi bật rõ ràng
        if (app()->environment('testing') && ! (bool) config('seo.live_internal_link_discovery_in_testing', false)) {
            return [];
        }

        $cacheKey = 'site_live_internal_pages_v3_'.md5($host);

        /** @var array<int, array{url: string, title: string, anchor: string}> $discovered */
        $discovered = Cache::remember($cacheKey, now()->addHours(6), function () use ($baseUrl, $host, $maxPages): array {
            $pages = [];

            // 1. Thử đọc sitemap.xml trước
            foreach ($this->fetchSitemapUrls($baseUrl, $host, $maxPages) as $item) {
                $pages[$item['url']] = $item;
            }

            // 2. Quét liên kết trang chủ + tối đa 2 trang hub dịch vụ/blog cấp 1 (phủ hoàn toàn Next.js / SPA / Custom CMS không có sitemap)
            if (count($pages) < $maxPages) {
                $homepageLinks = $this->extractInternalLinksFromPage($baseUrl, $baseUrl, $host);
                foreach ($homepageLinks as $item) {
                    $pages[$item['url']] = $item;
                }

                $hubCandidates = [];
                foreach ($homepageLinks as $item) {
                    $path = strtolower((string) parse_url($item['url'], PHP_URL_PATH));
                    if (preg_match('/^\/?(?:services?|dich-vu|san-pham|products?|blog|tin-tuc|news|articles?|solutions?|giai-phap)(?:\/[^\/]+)?$/i', $path)) {
                        $hubCandidates[] = $item['url'];
                    }
                    if (count($hubCandidates) >= 2) {
                        break;
                    }
                }

                foreach ($hubCandidates as $hubUrl) {
                    if (count($pages) >= $maxPages) {
                        break;
                    }
                    foreach ($this->extractInternalLinksFromPage($hubUrl, $baseUrl, $host) as $item) {
                        if (! isset($pages[$item['url']])) {
                            $pages[$item['url']] = $item;
                        }
                    }
                }
            }

            // Xác minh HTTP 200 thật & làm giàu tiêu đề/anchor thực tế từ <title>/<h1> trang đích
            $verifier = app(LiveUrlVerifierService::class);
            $verified = [];
            foreach ($pages as $item) {
                $path = trim((string) parse_url($item['url'], PHP_URL_PATH), '/');
                if ($path === '') {
                    continue;
                }
                if ($verifier->isLive200($item['url'])) {
                    $enriched = $this->enrichPageMetadata($item);
                    $verified[] = $enriched;
                }
                if (count($verified) >= $maxPages) {
                    break;
                }
            }

            return $verified;
        });

        return array_slice($discovered, 0, $maxPages);
    }

    /**
     * Nếu anchor lấy từ menu quá ngắn/chung chung (vd: "Dịch vụ", "Giới thiệu", "Sản phẩm"),
     * đọc <title> hoặc <h1> thật của trang đích để có anchor ngữ nghĩa rõ ràng, chuẩn SEO đa ngành.
     *
     * @param  array{url: string, title: string, anchor: string}  $item
     * @return array{url: string, title: string, anchor: string}
     */
    protected function enrichPageMetadata(array $item): array
    {
        $anchor = trim((string) ($item['anchor'] ?? ''));
        $wordCount = count(preg_split('/\s+/u', $anchor, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($wordCount >= 4 && mb_strlen($anchor, 'UTF-8') >= 18) {
            return $item;
        }

        try {
            $resp = Http::withOptions([
                'verify' => (bool) config('ai.http.verify_ssl', true),
            ])->timeout(6)
                ->withHeaders(['User-Agent' => 'AuraSEO-LinkDiscovery/1.0'])
                ->get($item['url']);

            if (! $resp->successful()) {
                return $item;
            }

            $html = (string) $resp->body();
            $better = '';
            if (preg_match('/<h1\b[^>]*>([\s\S]*?)<\/h1>/iu', $html, $h1m)) {
                $better = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h1m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            }
            if ($better === '' || mb_strlen($better, 'UTF-8') < 8 || mb_strlen($better, 'UTF-8') > 80) {
                if (preg_match('/<title\b[^>]*>([\s\S]*?)<\/title>/iu', $html, $tm)) {
                    $rawTitle = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    $parts = preg_split('/\s*[\|\-–—]\s*/u', $rawTitle) ?: [$rawTitle];
                    $firstPart = trim((string) ($parts[0] ?? ''));
                    if (mb_strlen($firstPart, 'UTF-8') >= 8 && mb_strlen($firstPart, 'UTF-8') <= 75) {
                        $better = $firstPart;
                    }
                }
            }

            if ($better !== '' && mb_strlen($better, 'UTF-8') >= 8) {
                // Nếu tiêu đề trang đích viết HOA TOÀN BỘ (vd: "DỊCH VỤ BẢO VỆ") -> chuyển về viết hoa chữ cái đầu tự nhiên
                if (mb_strtoupper($better, 'UTF-8') === $better && mb_strtolower($better, 'UTF-8') !== $better) {
                    $lower = mb_strtolower($better, 'UTF-8');
                    $better = mb_strtoupper(mb_substr($lower, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($lower, 1, null, 'UTF-8');
                }
                $item['title'] = $better;
                $item['anchor'] = mb_substr($better, 0, 65, 'UTF-8');
            }
        } catch (Throwable) {
        }

        return $item;
    }

    protected function resolveBaseUrl(Website $website): string
    {
        $url = trim((string) ($website->url ?? ''));
        if ($url !== '' && preg_match('/^https?:\/\//i', $url)) {
            return rtrim($url, '/');
        }

        $domain = trim((string) ($website->domain ?? ''));
        if ($domain === '') {
            return '';
        }

        return 'https://'.rtrim(preg_replace('/^https?:\/\//i', '', $domain) ?? $domain, '/');
    }

    /**
     * @return array<int, array{url: string, title: string, anchor: string}>
     */
    protected function fetchSitemapUrls(string $baseUrl, string $host, int $limit): array
    {
        try {
            $response = Http::withOptions([
                'verify' => (bool) config('ai.http.verify_ssl', true),
            ])->timeout(8)
                ->withHeaders(['User-Agent' => 'AuraSEO-LinkDiscovery/1.0'])
                ->get($baseUrl.'/sitemap.xml');

            if (! $response->successful()) {
                return [];
            }

            $body = (string) $response->body();
            if (! preg_match_all('/<loc>\s*(https?:\/\/[^<\s]+)\s*<\/loc>/i', $body, $matches)) {
                return [];
            }

            $items = [];
            foreach ($matches[1] as $rawUrl) {
                $url = rtrim(trim(html_entity_decode($rawUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8')), '/');
                if (! $this->isValidInternalPageUrl($url, $host)) {
                    continue;
                }
                $label = $this->humanizeSlug($url);
                if ($label === '') {
                    continue;
                }
                $items[] = [
                    'url' => $url,
                    'title' => $label,
                    'anchor' => $label,
                ];
                if (count($items) >= $limit) {
                    break;
                }
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array{url: string, title: string, anchor: string}>
     */
    protected function extractInternalLinksFromPage(string $pageUrl, string $baseUrl, string $host): array
    {
        try {
            $response = Http::withOptions([
                'verify' => (bool) config('ai.http.verify_ssl', true),
            ])->timeout(8)
                ->withHeaders(['User-Agent' => 'AuraSEO-LinkDiscovery/1.0'])
                ->get($pageUrl);

            if (! $response->successful()) {
                return [];
            }

            $html = (string) $response->body();
            if (! preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']+)\1[^>]*>([\s\S]*?)<\/a>/iu', $html, $matches, PREG_SET_ORDER)) {
                return [];
            }

            $items = [];
            foreach ($matches as $m) {
                $rawHref = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($rawHref === '' || str_starts_with($rawHref, '#') || preg_match('/^(?:mailto:|tel:|javascript:)/i', $rawHref)) {
                    continue;
                }

                $absUrl = $this->toAbsoluteUrl($rawHref, $baseUrl);
                if ($absUrl === '' || ! $this->isValidInternalPageUrl($absUrl, $host)) {
                    continue;
                }

                $anchor = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                $slugLabel = $this->humanizeSlug($absUrl);

                // Tránh anchor rỗng hoặc quá dài (banner/card chứa nguyên đoạn text)
                if ($anchor === '' || mb_strlen($anchor, 'UTF-8') > 75 || mb_strlen($anchor, 'UTF-8') < 2) {
                    $anchor = $slugLabel;
                }
                if ($anchor === '') {
                    continue;
                }

                // Kết hợp anchor + slug để tăng khả năng khớp ngữ nghĩa đa ngành
                $title = $slugLabel !== '' && mb_strtolower($anchor, 'UTF-8') !== mb_strtolower($slugLabel, 'UTF-8')
                    ? "{$anchor} ({$slugLabel})"
                    : $anchor;

                if (! isset($items[$absUrl]) || mb_strlen($anchor, 'UTF-8') > mb_strlen($items[$absUrl]['anchor'], 'UTF-8')) {
                    $items[$absUrl] = [
                        'url' => $absUrl,
                        'title' => $title,
                        'anchor' => $anchor,
                    ];
                }
            }

            return array_values($items);
        } catch (Throwable $e) {
            Log::debug('[WebsiteInternalLinkDiscovery] Failed to crawl page', [
                'url' => $pageUrl,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    protected function toAbsoluteUrl(string $href, string $baseUrl): string
    {
        if (preg_match('/^https?:\/\//i', $href)) {
            $clean = preg_replace('/#.*$/', '', $href) ?? $href;

            return rtrim($clean, '/');
        }

        if (str_starts_with($href, '//')) {
            return '';
        }

        if (str_starts_with($href, '/')) {
            $clean = preg_replace('/#.*$/', '', $href) ?? $href;

            return rtrim($baseUrl.$clean, '/');
        }

        return '';
    }

    protected function isValidInternalPageUrl(string $url, string $expectedHost): bool
    {
        $urlHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        $normExpected = preg_replace('/^www\./', '', $expectedHost) ?? $expectedHost;
        $normActual = preg_replace('/^www\./', '', $urlHost) ?? $urlHost;
        if ($normActual === '' || $normActual !== $normExpected) {
            return false;
        }

        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        if ($path === '' || $path === '/') {
            return false;
        }

        // Loại bỏ tài nguyên tĩnh, API, trang hệ thống/đăng nhập/giỏ hàng
        if (preg_match('/\/(?:_next|static|assets|api|admin|wp-admin|wp-content|wp-json|login|register|cart|checkout|search|tag|author)\b/i', $path)) {
            return false;
        }

        if (preg_match('/\.(?:js|css|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|pdf|zip|xml|json|mp4|mp3)$/i', $path)) {
            return false;
        }

        return true;
    }

    protected function humanizeSlug(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '') {
            return '';
        }

        $segments = array_values(array_filter(explode('/', $path), static fn (string $s) => $s !== ''));
        $last = end($segments) ?: '';
        // Bỏ hậu tố ID ngẫu nhiên (vd -t9dHR)
        $clean = (string) preg_replace('/-[A-Za-z0-9]{5}$/', '', $last);
        $clean = str_replace(['-', '_'], ' ', $clean);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));

        return $clean !== '' ? mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8') : '';
    }
}
