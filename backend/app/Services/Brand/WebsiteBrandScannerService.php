<?php

namespace App\Services\Brand;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\BrandKnowledgeBase;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\AI\JsonResponseParser;
use App\Services\Security\UrlSafetyValidator;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class WebsiteBrandScannerService
{
    public function __construct(
        protected IndustryProfileRegistry $industryRegistry,
        protected BrandKnowledgeService $brandKnowledgeService,
        protected ?AIProviderService $aiProviderService = null,
        protected ?JsonResponseParser $jsonParser = null,
    ) {
        $this->jsonParser = $jsonParser ?? app(JsonResponseParser::class);
    }

    /**
     * Scan a business website and synthesize a structured Brand Knowledge draft.
     *
     * @param  array{
     *   website_url: string,
     *   brand_name?: ?string,
     *   main_products_services?: ?string,
     *   industry_hint?: ?string,
     *   content_goal?: ?string,
     *   target_audience?: ?string,
     *   save_profile?: bool,
     *   website_id?: ?int
     * }  $input
     * @return array<string, mixed>
     */
    public function scanWebsite(Workspace $workspace, array $input, ?User $actor = null): array
    {
        $url = $this->normalizeUrl((string) ($input['website_url'] ?? ''));
        if (! UrlSafetyValidator::isSafeUrl($url)) {
            throw new InvalidArgumentException("URL {$url} không hợp lệ hoặc bị chặn bởi lớp bảo vệ SSRF.");
        }

        $parsed = parse_url($url);
        $baseOrigin = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '');

        // 1. Crawl homepage + key subpages (about, services, contact)
        $homepage = $this->fetchPage($url);
        $pages = [$homepage];

        $subpageCandidates = $this->discoverKeySubpages($homepage['links'] ?? [], $baseOrigin);
        foreach (array_slice($subpageCandidates, 0, 3) as $subUrl) {
            try {
                if (UrlSafetyValidator::isSafeUrl($subUrl)) {
                    $pages[] = $this->fetchPage($subUrl);
                }
            } catch (Throwable $e) {
                Log::debug("WebsiteBrandScanner: skipped subpage {$subUrl}: ".$e->getMessage());
            }
        }

        // 2. Discover internal link URLs from sitemap.xml (fallback to homepage links) & external links + content inventory
        $sitemapUrls = $this->discoverSitemapUrls($baseOrigin, $homepage['links'] ?? []);
        $baseHost = strtolower((string) ($parsed['host'] ?? ''));
        $externalUrls = [];
        $contentInventory = [];
        foreach ($pages as $p) {
            $contentInventory[] = [
                'url' => $p['url'],
                'title' => $p['title'],
                'word_count' => $p['word_count'],
                'headings' => array_slice($p['headings'] ?? [], 0, 8),
            ];
            foreach ($p['links'] ?? [] as $lnk) {
                $href = (string) ($lnk['href'] ?? '');
                if (preg_match('#^https?://#i', $href)) {
                    $linkHost = strtolower((string) (parse_url($href, PHP_URL_HOST) ?? ''));
                    if ($linkHost !== '' && $linkHost !== $baseHost && ! str_ends_with($linkHost, '.'.$baseHost)) {
                        $externalUrls[$href] = [
                            'url' => $href,
                            'domain' => $linkHost,
                            'anchor' => $lnk['text'] ?? '',
                        ];
                    }
                }
            }
        }
        $externalLinksList = array_values(array_slice($externalUrls, 0, 40));

        // 3. Extract deterministic signals (phone, email, headings, text)
        $combinedText = $this->buildCombinedText($pages);
        $contactSignals = $this->extractContactSignals($combinedText);
        $fallbackProfile = $this->buildDeterministicProfile($url, $pages, $input, $contactSignals, $sitemapUrls);

        // 4. Enrich with Gemini Flash (utility route) when available
        $profileDraft = $this->enrichWithAI($workspace, $url, $combinedText, $input, $fallbackProfile);
        $profileDraft['scanned_meta'] = [
            'website_url' => $url,
            'pages_scanned' => count($pages),
            'internal_urls_discovered' => count($sitemapUrls),
            'internal_urls' => array_slice($sitemapUrls, 0, 30),
            'external_urls_discovered' => count($externalLinksList),
            'external_urls' => $externalLinksList,
            'content_inventory_count' => count($contentInventory),
            'scanned_at' => now()->toIso8601String(),
        ];

        $savedBrand = null;
        $website = null;

        if (! empty($input['save_profile'])) {
            $website = $this->resolveOrCreateWebsite($workspace, $url, $profileDraft['brand_name'] ?? '', $input['website_id'] ?? null);

            $createPayload = [
                'brand_name' => $profileDraft['brand_name'],
                'tagline' => $profileDraft['tagline'] ?? null,
                'tone_of_voice' => $profileDraft['tone_of_voice'] ?? 'professional',
                'industry_key' => $profileDraft['industry_key'] ?? 'general',
                'business_model' => $profileDraft['business_model'] ?? 'b2c',
                'target_personas' => $profileDraft['target_personas'] ?? [],
                'unique_selling_points' => $profileDraft['unique_selling_points'] ?? [],
                'product_catalog' => $profileDraft['product_catalog'] ?? [],
                'taboo_words' => $profileDraft['taboo_words'] ?? [],
                'preferred_terms' => $profileDraft['preferred_terms'] ?? [],
                'custom_rules' => $profileDraft['custom_rules'] ?? null,
                'business_profile' => array_merge($profileDraft['business_profile'] ?? [], [
                    'scanned_website_url' => $url,
                    'internal_urls' => array_slice($sitemapUrls, 0, 30),
                    'external_urls' => $externalLinksList,
                    'content_inventory' => $contentInventory,
                ]),
                'eeat_credentials' => $profileDraft['eeat_credentials'] ?? [],
                'brand_orientation' => $profileDraft['brand_orientation'] ?? [],
                'is_default' => true,
            ];

            $savedBrand = $this->brandKnowledgeService->createBrandKnowledge(
                $workspace,
                $website->id,
                $createPayload,
                $actor
            );
        }

        return [
            'profile_draft' => $profileDraft,
            'scanned_pages' => array_map(fn ($p) => [
                'url' => $p['url'],
                'title' => $p['title'],
                'word_count' => $p['word_count'],
            ], $pages),
            'internal_urls' => array_slice($sitemapUrls, 0, 30),
            'website' => $website ? [
                'id' => $website->id,
                'name' => $website->name,
                'domain' => $website->domain,
                'url' => $website->url,
            ] : null,
            'brand_knowledge' => $savedBrand,
        ];
    }

    protected function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            throw new InvalidArgumentException('Vui lòng nhập đường dẫn website doanh nghiệp.');
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        return rtrim($url, '/');
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetchPage(string $url): array
    {
        $response = Http::withoutVerifying()
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; AuraSEOBot/1.0; +https://auraseo.local)',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'vi-VN,vi;q=0.9,en;q=0.7',
            ])
            ->timeout(12)
            ->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException("Không thể truy cập {$url} (HTTP {$response->status()}).");
        }

        return $this->parseHtml($url, $response->body());
    }

    /**
     * @return array<string, mixed>
     */
    protected function parseHtml(string $url, string $html): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOBLANKS | LIBXML_NOERROR);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        $title = trim((string) ($xpath->query('//title')->item(0)?->textContent ?? ''));
        $metaDesc = trim((string) ($xpath->query('//meta[@name="description"]/@content')->item(0)?->nodeValue ?? ''));

        // Collect internal links before removing nav/header/footer
        $links = [];
        foreach ($xpath->query('//a[@href]') as $aNode) {
            $href = trim((string) $aNode->getAttribute('href'));
            $text = trim((string) $aNode->textContent);
            if ($href !== '' && ! str_starts_with($href, '#') && ! str_starts_with($href, 'javascript:') && ! str_starts_with($href, 'mailto:') && ! str_starts_with($href, 'tel:')) {
                $links[] = ['href' => $href, 'text' => mb_substr($text, 0, 80)];
            }
        }

        foreach ($xpath->query('//script | //style | //noscript | //iframe | //svg') as $node) {
            $node->parentNode?->removeChild($node);
        }

        $headings = [];
        foreach ($xpath->query('//h1 | //h2 | //h3') as $hNode) {
            $hText = trim(preg_replace('/\s+/', ' ', (string) $hNode->textContent) ?? '');
            if ($hText !== '' && mb_strlen($hText) >= 3) {
                $headings[] = mb_substr($hText, 0, 140);
            }
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        $rawText = $body ? (string) $body->textContent : '';
        $cleanText = trim(preg_replace('/\s+/u', ' ', $rawText) ?? '');
        $words = preg_split('/\s+/u', $cleanText, -1, PREG_SPLIT_NO_EMPTY);

        return [
            'url' => $url,
            'title' => $title,
            'meta_description' => $metaDesc,
            'headings' => array_slice(array_values(array_unique($headings)), 0, 20),
            'text' => mb_substr($cleanText, 0, 4500),
            'word_count' => is_array($words) ? count($words) : 0,
            'links' => $links,
        ];
    }

    /**
     * @param  array<int, array{href: string, text: string}>  $links
     * @return array<int, string>
     */
    protected function discoverKeySubpages(array $links, string $baseOrigin): array
    {
        $priorityPatterns = [
            '/gioi-thieu/i', '/about/i', '/ve-chung-toi/i',
            '/dich-vu/i', '/services/i', '/san-pham/i', '/products/i',
            '/lien-he/i', '/contact/i',
        ];

        $host = parse_url($baseOrigin, PHP_URL_HOST);
        $candidates = [];

        foreach ($links as $link) {
            $resolved = $this->resolveRelativeUrl($link['href'], $baseOrigin);
            if (! $resolved || parse_url($resolved, PHP_URL_HOST) !== $host) {
                continue;
            }
            $path = (string) parse_url($resolved, PHP_URL_PATH);
            if ($path === '' || $path === '/') {
                continue;
            }

            foreach ($priorityPatterns as $pattern) {
                if (preg_match($pattern, $path) || preg_match($pattern, $link['text'])) {
                    $candidates[] = rtrim($resolved, '/');
                    break;
                }
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @param  array<int, array{href: string, text: string}>  $fallbackLinks
     * @return array<int, string>
     */
    protected function discoverSitemapUrls(string $baseOrigin, array $fallbackLinks): array
    {
        $urls = [];
        $sitemapUrl = $baseOrigin.'/sitemap.xml';

        try {
            if (UrlSafetyValidator::isSafeUrl($sitemapUrl)) {
                $response = Http::withoutVerifying()->timeout(8)->get($sitemapUrl);
                if ($response->successful() && str_contains($response->body(), '<loc>')) {
                    if (preg_match_all('#<loc>\s*(https?://[^<\s]+)\s*</loc>#i', $response->body(), $matches)) {
                        foreach ($matches[1] as $loc) {
                            if (! str_ends_with(strtolower($loc), '.xml')) {
                                $urls[] = trim($loc);
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::debug("WebsiteBrandScanner: sitemap fetch skipped for {$baseOrigin}: ".$e->getMessage());
        }

        if (empty($urls)) {
            $host = parse_url($baseOrigin, PHP_URL_HOST);
            foreach ($fallbackLinks as $link) {
                $resolved = $this->resolveRelativeUrl($link['href'], $baseOrigin);
                if ($resolved && parse_url($resolved, PHP_URL_HOST) === $host) {
                    $urls[] = rtrim($resolved, '/');
                }
            }
        }

        return array_values(array_unique($urls));
    }

    protected function resolveRelativeUrl(string $href, string $baseOrigin): ?string
    {
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '//')) {
            return 'https:'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $baseOrigin.$href;
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $pages
     */
    protected function buildCombinedText(array $pages): string
    {
        $chunks = [];
        foreach ($pages as $page) {
            $chunks[] = "URL: {$page['url']}\nTITLE: {$page['title']}\nMETA: {$page['meta_description']}\nHEADINGS: "
                .implode(' | ', $page['headings'])."\nCONTENT: ".mb_substr((string) $page['text'], 0, 2200);
        }

        return mb_substr(implode("\n\n---\n\n", $chunks), 0, 10000);
    }

    /**
     * @return array{phone: ?string, email: ?string}
     */
    protected function extractContactSignals(string $text): array
    {
        $phone = null;
        if (preg_match('/(?:\+84|0)(?:[\s.\-]?\d){8,10}/', $text, $m)) {
            $phone = trim($m[0]);
        }

        $email = null;
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m)) {
            $email = strtolower(trim($m[0]));
        }

        return ['phone' => $phone, 'email' => $email];
    }

    /**
     * @param  array<int, array<string, mixed>>  $pages
     * @param  array<string, mixed>  $input
     * @param  array{phone: ?string, email: ?string}  $contactSignals
     * @param  array<int, string>  $sitemapUrls
     * @return array<string, mixed>
     */
    protected function buildDeterministicProfile(
        string $url,
        array $pages,
        array $input,
        array $contactSignals,
        array $sitemapUrls
    ): array {
        $home = $pages[0] ?? [];
        $host = (string) parse_url($url, PHP_URL_HOST);
        $brandName = trim((string) ($input['brand_name'] ?? ''));
        if ($brandName === '') {
            $brandName = trim(explode('|', explode('-', (string) ($home['title'] ?? ''))[0])[0]);
        }
        if ($brandName === '') {
            $brandName = ucfirst(str_replace(['www.', '.com', '.vn', '.net'], '', $host));
        }

        $products = array_values(array_filter(array_map(
            'trim',
            preg_split('/[,;\n]+/', (string) ($input['main_products_services'] ?? '')) ?: []
        )));

        $detectedIndustry = $this->industryRegistry->detectIndustry([
            'primary_industry' => $input['industry_hint'] ?? '',
            'brand_name' => $brandName,
            'tagline' => $home['meta_description'] ?? '',
            'product_catalog' => $products,
        ]);

        return [
            'brand_name' => $brandName,
            'tagline' => mb_substr((string) ($home['meta_description'] ?: ($home['title'] ?? '')), 0, 220),
            'tone_of_voice' => 'professional',
            'industry_key' => $detectedIndustry,
            'business_model' => 'b2c',
            'target_personas' => ! empty($input['target_audience']) ? [trim((string) $input['target_audience'])] : [],
            'unique_selling_points' => array_slice($home['headings'] ?? [], 0, 5),
            'product_catalog' => $products,
            'taboo_words' => [],
            'preferred_terms' => [$brandName],
            'custom_rules' => ! empty($input['content_goal'])
                ? 'Mục tiêu nội dung: '.trim((string) $input['content_goal'])
                : null,
            'business_profile' => array_filter([
                'company_name' => $brandName,
                'primary_industry' => ($input['industry_hint'] ?? null) ?: $detectedIndustry,
                'website_url' => $url,
                'hotline' => $contactSignals['phone'],
                'email' => $contactSignals['email'],
                'content_goal' => $input['content_goal'] ?? null,
                'internal_urls' => array_slice($sitemapUrls, 0, 30),
            ]),
            'eeat_credentials' => [],
            'brand_orientation' => array_filter([
                'primary_goal' => $input['content_goal'] ?? 'Tăng trưởng SEO và chuyển đổi khách hàng',
                'cta_style' => $contactSignals['phone']
                    ? "Liên hệ {$brandName} qua hotline {$contactSignals['phone']} để được tư vấn chi tiết."
                    : "Liên hệ {$brandName} tại {$url} để được hỗ trợ.",
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    protected function enrichWithAI(
        Workspace $workspace,
        string $url,
        string $combinedText,
        array $input,
        array $fallback
    ): array {
        $aiService = $this->aiProviderService;
        if (! $aiService && app()->bound(AIProviderService::class)) {
            $aiService = app(AIProviderService::class);
        }

        if (! $aiService) {
            return $fallback;
        }

        $systemPrompt = 'Bạn là chuyên gia phân tích thương hiệu & SEO E-E-A-T. Nhiệm vụ của bạn là đọc dữ liệu quét thực tế từ website doanh nghiệp và trích xuất hồ sơ thương hiệu (Brand Knowledge) trung thực 100%, KHÔNG ĐƯỢC BỊA thông tin không có trong văn bản. Trả về DUY NHẤT JSON hợp lệ, không bọc markdown.';

        $userPrompt = "Thông tin ngắn từ chủ doanh nghiệp:\n"
            .'- Tên thương hiệu: '.($input['brand_name'] ?? 'Tự nhận diện từ web')."\n"
            .'- Website: '.$url."\n"
            .'- Sản phẩm/Dịch vụ chính: '.($input['main_products_services'] ?? 'Tự nhận diện từ web')."\n"
            .'- Ngành gợi ý: '.($input['industry_hint'] ?? 'Tự nhận diện')."\n"
            .'- Mục tiêu nội dung: '.($input['content_goal'] ?? 'SEO tăng traffic & chuyển đổi')."\n"
            .'- Đối tượng khách hàng: '.($input['target_audience'] ?? 'Tự nhận diện')."\n\n"
            ."Dữ liệu quét thực tế từ website:\n{$combinedText}\n\n"
            ."Hãy trả về JSON với đúng cấu trúc sau (chỉ điền thông tin CÓ THẬT từ dữ liệu trên):\n"
            .'{"brand_name":"","tagline":"","tone_of_voice":"professional|friendly|authoritative|conversational|technical","business_model":"b2b|b2c|local_service|ecommerce|saas","target_personas":[""],"unique_selling_points":[""],"product_catalog":[""],"preferred_terms":[""],"business_profile":{"company_name":"","primary_industry":"","hotline":"","email":"","address":"","summary":""},"eeat_credentials":{"years_in_business":"","certifications":[],"awards":[]},"brand_orientation":{"primary_goal":"","cta_style":""}}';

        try {
            $response = $aiService->complete(new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                model: '',
                agentType: AgentType::CONTENT_ANALYSIS,
                tenantId: (int) ($workspace->legacy_tenant_id ?? 0),
                maxTokens: 2000,
                temperature: 0.2,
                workspaceId: $workspace->id,
            ));

            $parsed = $this->jsonParser->parse($response->content);
            if (! is_array($parsed) || empty($parsed['brand_name'])) {
                return $fallback;
            }

            return array_replace_recursive($fallback, array_filter($parsed, fn ($v) => $v !== null && $v !== ''));
        } catch (Throwable $e) {
            Log::info('WebsiteBrandScanner: AI enrichment fallback used: '.$e->getMessage());

            return $fallback;
        }
    }

    protected function resolveOrCreateWebsite(Workspace $workspace, string $url, string $brandName, ?int $websiteId = null): Website
    {
        if ($websiteId) {
            $existing = Website::where('workspace_id', $workspace->id)->find($websiteId);
            if ($existing) {
                return $existing;
            }
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $domain = preg_replace('/^www\./', '', $host) ?: $host;

        $existingByDomain = Website::where('workspace_id', $workspace->id)
            ->where(function ($q) use ($domain, $host, $url) {
                $q->where('domain', $domain)->orWhere('domain', $host)->orWhere('url', $url);
            })
            ->first();

        if ($existingByDomain) {
            return $existingByDomain;
        }

        return Website::create([
            'tenant_id' => $workspace->legacy_tenant_id,
            'workspace_id' => $workspace->id,
            'name' => $brandName ?: $domain,
            'domain' => $domain,
            'url' => $url,
            'status' => 'active',
        ]);
    }
}
