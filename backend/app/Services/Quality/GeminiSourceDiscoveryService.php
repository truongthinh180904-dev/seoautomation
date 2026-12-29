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
        protected ?ArticleCostGuardService $costGuard = null
    ) {
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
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

        $prompt = "Tìm tối đa {$limit} nguồn tài liệu độc lập, uy tín (cơ quan nhà nước, báo chí chính thống, hiệp hội chuyên ngành, nghiên cứu học thuật) liên quan đến chủ đề: \"{$keyword}\". "
            .'Chỉ liệt kê nguồn thông tin để kiểm chứng dữ kiện, không lấy trang tự quảng cáo.';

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

            return $this->filterIndependentSources($rawCandidates, $existingUrls, $ownWebsiteDomain, $limit);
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
     * Lọc chỉ giữ tối đa $limit nguồn độc lập, hợp lệ, an toàn SSRF, không trùng SERP/domain nội bộ.
     *
     * @param  array<int, array{url: string, title: string}>  $rawCandidates
     * @param  array<int, string>  $existingUrls
     * @return array<int, array{url: string, title: string, domain: string, origin: string}>
     */
    public function filterIndependentSources(
        array $rawCandidates,
        array $existingUrls = [],
        ?string $ownWebsiteDomain = null,
        int $limit = self::MAX_INDEPENDENT_SOURCES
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
            if (count($results) >= $limit) {
                break;
            }

            $url = trim((string) ($item['url'] ?? ''));
            if ($url === '' || ! UrlSafetyValidator::isSafeUrl($url)) {
                continue;
            }

            $normUrl = $this->normalizeUrl($url);
            $domain = $this->extractDomain($url);
            if ($domain === '' || isset($seenUrls[$normUrl]) || isset($seenDomains[$domain])) {
                continue;
            }

            // Loại bỏ trang của chính website để đảm bảo tính độc lập của nguồn đối chiếu
            if ($ownDom !== '' && ($domain === $ownDom || str_ends_with($domain, '.'.$ownDom))) {
                continue;
            }

            $seenUrls[$normUrl] = true;
            $seenDomains[$domain] = true;

            $results[] = [
                'url' => $url,
                'title' => trim((string) ($item['title'] ?? '')) ?: $domain,
                'domain' => $domain,
                'origin' => 'gemini_search',
            ];
        }

        return $results;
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
