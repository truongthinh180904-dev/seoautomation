<?php

namespace App\Services\Quality;

use App\Models\Article;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dùng Gemini (Google Search Grounding) để tìm thêm tối đa 10 URL nguồn độc lập cho bài viết.
 *
 * Nguyên tắc bắt buộc:
 * - Tối đa 10 nguồn độc lập (không trùng URL/domain đã có trong Top 10 SERP, không trùng domain website chính).
 * - Tóm tắt của Gemini KHÔNG BAO GIỜ được tính là bằng chứng; service này chỉ trả về danh sách URL ứng viên
 *   để ArticleFactVerificationService tự tải HTML gốc và kiểm tra câu trích có thật.
 * - Chi phí bước này luôn được ghi nhận vào ArticleCostGuardService (trần chi phí mỗi bài).
 */
class GeminiSourceDiscoveryService
{
    public const MAX_INDEPENDENT_SOURCES = 10;

    public function __construct(
        protected ?ArticleCostGuardService $costGuard = null,
        protected ?SourceAuthorityPolicyService $authorityPolicy = null
    ) {
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
        $this->authorityPolicy = $this->authorityPolicy ?? app(SourceAuthorityPolicyService::class);
    }

    /**
     * Tìm tối đa 10 URL nguồn độc lập từ Gemini Google Search Grounding.
     *
     * @param  array<int, string>  $existingUrls  URLs đã lấy từ Top 10 SERP
     * @param  string|null  $ownWebsiteDomain  Domain website chính (loại trừ để đảm bảo tính độc lập)
     * @return array<int, array{url: string, title: string, domain: string, origin: string}>
     */
    public function discoverIndependentSources(
        Article $article,
        string $keyword,
        array $existingUrls = [],
        ?string $ownWebsiteDomain = null,
        int $maxSources = self::MAX_INDEPENDENT_SOURCES
    ): array {
        $limit = max(1, min($maxSources, self::MAX_INDEPENDENT_SOURCES));

        if ($this->costGuard->isOverBudget($article)) {
            Log::info('[GeminiSourceDiscovery] Skipped due to article cost cap', [
                'article_id' => $article->id,
            ]);

            return [];
        }

        $apiKey = (string) (config('ai.providers.gemini.api_key') ?: env('GEMINI_API_KEY', ''));
        if ($apiKey === '') {
            return [];
        }

        $model = (string) config('ai.providers.gemini.utility_model', 'gemini-2.5-flash');
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $prompt = "Tìm tối đa {$limit} nguồn tài liệu độc lập, uy tín ưu tiên bệnh viện, cơ quan nhà nước (.gov.vn, .edu.vn, .org), hiệp hội chuyên ngành, nghiên cứu học thuật liên quan đến chủ đề: \"{$keyword}\". "
            .'Chỉ liệt kê nguồn thông tin chính thống để kiểm chứng dữ kiện; TUYỆT ĐỐI không lấy Facebook, YouTube, TikTok hay trang tự quảng cáo.';

        try {
            $response = Http::withOptions([
                'verify' => (bool) config('ai.http.verify_ssl', true),
            ])->timeout(25)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $prompt]],
                        ],
                    ],
                    'tools' => [
                        ['google_search' => new \stdClass],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'maxOutputTokens' => 1024,
                    ],
                ]);

            if ($response->failed()) {
                Log::warning('[GeminiSourceDiscovery] Gemini grounding API failed', [
                    'article_id' => $article->id,
                    'status' => $response->status(),
                ]);

                return [];
            }

            $payload = (array) $response->json();

            // Ghi nhận chi phí thực tế của bước tìm nguồn vào trần chi phí bài viết
            $usage = (array) ($payload['usageMetadata'] ?? []);
            $promptTokens = (int) ($usage['promptTokenCount'] ?? 0);
            $completionTokens = (int) ($usage['candidatesTokenCount'] ?? 0);
            $totalTokens = (int) ($usage['totalTokenCount'] ?? ($promptTokens + $completionTokens));

            $rates = config("ai_costs.models.{$model}", config('ai_costs.fallback_model_rate', ['input' => 0.15, 'output' => 0.60]));
            $costUsd = round(
                ($promptTokens / 1_000_000) * (float) ($rates['input'] ?? 0.15)
                + ($completionTokens / 1_000_000) * (float) ($rates['output'] ?? 0.60),
                6
            );

            // Cộng phí gọi Google Search Grounding tối thiểu nếu có dùng tool
            if ($costUsd <= 0.0) {
                $costUsd = (float) config('ai_costs.gemini_grounding_min_cost_usd', 0.002);
            }

            $this->costGuard->recordStepCost(
                articleId: $article->id,
                step: 'gemini_source_discovery',
                tokens: $totalTokens,
                costUsd: $costUsd,
                provider: 'gemini',
                model: $model
            );

            $rawCandidates = $this->extractUrlsFromGroundingPayload($payload);

            return $this->filterIndependentSources($rawCandidates, $existingUrls, $ownWebsiteDomain, $limit, resolveRedirects: true);
        } catch (Throwable $e) {
            Log::warning('[GeminiSourceDiscovery] Exception while discovering sources', [
                'article_id' => $article->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Trích URL từ groundingMetadata.groundingChunks (và URL xuất hiện trong text nếu có).
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array{url: string, title: string}>
     */
    protected function extractUrlsFromGroundingPayload(array $payload): array
    {
        $candidates = [];

        $chunks = (array) data_get($payload, 'candidates.0.groundingMetadata.groundingChunks', []);
        foreach ($chunks as $chunk) {
            $uri = trim((string) data_get($chunk, 'web.uri', ''));
            $title = trim((string) data_get($chunk, 'web.title', ''));
            if ($uri !== '') {
                $candidates[] = ['url' => $uri, 'title' => $title];
            }
        }

        // Bổ sung URL nếu xuất hiện trực tiếp trong text response
        $parts = (array) data_get($payload, 'candidates.0.content.parts', []);
        foreach ($parts as $part) {
            $text = (string) ($part['text'] ?? '');
            if ($text !== '' && preg_match_all('#https?://[^\s\)\]\>"\'<]+#iu', $text, $matches)) {
                foreach ($matches[0] as $foundUrl) {
                    $clean = rtrim($foundUrl, '.,;:)');
                    $candidates[] = ['url' => $clean, 'title' => ''];
                }
            }
        }

        return $candidates;
    }

    /**
     * Lọc chỉ giữ tối đa $limit nguồn độc lập, hợp lệ, an toàn SSRF, không trùng SERP/domain nội bộ,
     * loại bỏ Facebook/YouTube và ưu tiên nguồn bệnh viện/cơ quan chính thức.
     *
     * @param  array<int, array{url: string, title: string}>  $rawCandidates
     * @param  array<int, string>  $existingUrls
     * @return array<int, array{url: string, title: string, domain: string, origin: string, authority_tier: int}>
     */
    public function filterIndependentSources(
        array $rawCandidates,
        array $existingUrls = [],
        ?string $ownWebsiteDomain = null,
        int $limit = self::MAX_INDEPENDENT_SOURCES,
        bool $resolveRedirects = false
    ): array {
        $seenUrls = [];
        $seenDomains = [];

        foreach ($existingUrls as $existing) {
            $norm = $this->normalizeUrl($existing);
            if ($norm !== '') {
                $seenUrls[$norm] = true;
            }
            $dom = $this->extractDomain($existing);
            if ($dom !== '') {
                $seenDomains[$dom] = true;
            }
        }

        $ownDom = $this->extractDomain((string) $ownWebsiteDomain);

        $results = [];
        foreach ($rawCandidates as $item) {
            $url = trim((string) ($item['url'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            if ($url === '' || ! UrlSafetyValidator::isSafeUrl($url)) {
                continue;
            }

            // Gemini Google Search Grounding trả URL redirect dạng vertexaisearch.cloud.google.com/grounding-api-redirect/...
            // Nếu không giải mã redirect, tất cả chunk đều trùng 1 domain vertexaisearch.cloud.google.com và bị loại sạch sau chunk #0!
            $isVertexRedirect = $this->isVertexGroundingRedirect($url);
            if ($isVertexRedirect && $resolveRedirects) {
                $resolved = $this->resolveGroundingRedirectUrl($url);
                if ($resolved !== null && UrlSafetyValidator::isSafeUrl($resolved)) {
                    $url = $resolved;
                    $isVertexRedirect = $this->isVertexGroundingRedirect($url);
                } else {
                    // Không trả URL redirect chưa giải mã được của vertexaisearch vào danh sách nguồn
                    continue;
                }
            }

            $normUrl = $this->normalizeUrl($url);
            // Nếu vẫn là vertex redirect (vd trong môi trường test không mock HTTP redirect), dùng domain thật từ title nếu có
            $domain = $isVertexRedirect && $this->looksLikeDomain($title)
                ? $this->extractDomain($title)
                : $this->extractDomain($url);

            if ($domain === '' || isset($seenUrls[$normUrl])) {
                continue;
            }

            // Loại tuyệt đối mạng xã hội/video (Facebook, YouTube, TikTok...)
            if ($this->authorityPolicy->isExcludedDomain($domain) || $this->authorityPolicy->isExcludedDomain($url)) {
                continue;
            }

            if (! $isVertexRedirect && isset($seenDomains[$domain])) {
                continue;
            }
            if ($isVertexRedirect && $domain !== 'vertexaisearch.cloud.google.com' && isset($seenDomains[$domain])) {
                continue;
            }

            // Loại bỏ trang của chính website để đảm bảo tính độc lập của nguồn đối chiếu
            if ($ownDom !== '' && ($domain === $ownDom || str_ends_with($domain, '.'.$ownDom))) {
                continue;
            }

            $seenUrls[$normUrl] = true;
            if ($domain !== 'vertexaisearch.cloud.google.com') {
                $seenDomains[$domain] = true;
            }

            $results[] = [
                'url' => $url,
                'title' => $title !== '' ? $title : $domain,
                'domain' => $domain,
                'origin' => 'gemini_search',
                'authority_tier' => $this->authorityPolicy->authorityTier($domain),
            ];
        }

        // Sắp xếp nguồn bệnh viện / cơ quan chính thức (Tier 1) lên trước, rồi cắt theo $limit
        usort($results, static fn (array $a, array $b): int => ($a['authority_tier'] ?? 3) <=> ($b['authority_tier'] ?? 3));

        return array_slice($results, 0, $limit);
    }

    /**
     * Giải mã URL redirect từ Vertex AI Search Grounding sang URL đích thật (kiểm tra SSRF trên mọi hop).
     */
    public function resolveGroundingRedirectUrl(string $redirectUrl, int $maxHops = 3): ?string
    {
        $current = trim($redirectUrl);

        for ($hop = 0; $hop < $maxHops; $hop++) {
            if (! UrlSafetyValidator::isSafeUrl($current)) {
                return null;
            }

            try {
                $response = Http::timeout(8)
                    ->withHeaders([
                        'User-Agent' => 'AuraSEO-FactVerifier/1.0 (+https://auraseo.vn)',
                    ])
                    ->withOptions([
                        'allow_redirects' => false,
                        'verify' => (bool) config('ai.http.verify_ssl', true),
                    ])
                    ->get($current);

                $status = $response->status();
                if (in_array($status, [301, 302, 303, 307, 308], true)) {
                    $location = trim((string) $response->header('Location'));
                    if ($location === '') {
                        return null;
                    }

                    if (! preg_match('/^https?:\/\//i', $location)) {
                        $parts = parse_url($current);
                        $scheme = $parts['scheme'] ?? 'https';
                        $host = $parts['host'] ?? '';
                        $location = str_starts_with($location, '//')
                            ? $scheme.':'.$location
                            : $scheme.'://'.$host.'/'.ltrim($location, '/');
                    }

                    if (! UrlSafetyValidator::isSafeUrl($location)) {
                        return null;
                    }

                    $current = $location;
                    if (! $this->isVertexGroundingRedirect($current)) {
                        return $current;
                    }

                    continue;
                }

                return $this->isVertexGroundingRedirect($current) ? null : $current;
            } catch (Throwable) {
                return null;
            }
        }

        return $this->isVertexGroundingRedirect($current) ? null : $current;
    }

    protected function isVertexGroundingRedirect(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        return $host === 'vertexaisearch.cloud.google.com'
            && str_contains($path, 'grounding-api-redirect');
    }

    protected function looksLikeDomain(string $value): bool
    {
        $clean = trim(strtolower($value));

        return $clean !== '' && (bool) preg_match('/^[a-z0-9][a-z0-9\-]*(?:\.[a-z0-9\-]+)+$/', $clean);
    }

    protected function normalizeUrl(string $url): string
    {
        return rtrim(strtolower(trim($url)), '/');
    }

    protected function extractDomain(string $urlOrDomain): string
    {
        $raw = trim($urlOrDomain);
        if ($raw === '') {
            return '';
        }

        $host = str_contains($raw, '://') ? (string) parse_url($raw, PHP_URL_HOST) : $raw;
        $host = strtolower(trim($host));

        return preg_replace('/^www\./', '', $host) ?: '';
    }
}
