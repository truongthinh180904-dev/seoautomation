<?php

namespace App\Services\Brand;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\BrandKnowledgeBase;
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

class StyleProfileExtractorService
{
    public function __construct(
        protected ?AIProviderService $aiProviderService = null,
        protected ?JsonResponseParser $jsonParser = null,
    ) {
        $this->jsonParser = $jsonParser ?? app(JsonResponseParser::class);
    }

    /**
     * Analyze 1-3 sample article URLs and extract a reusable Style Blueprint JSON.
     * Extracts ONLY presentation, tone, rhythm, formatting, and CTA style — NEVER copies facts.
     *
     * @param  array<int, string>  $urls
     * @return array<string, mixed>
     */
    public function extractFromUrls(
        Workspace $workspace,
        array $urls,
        ?int $brandKnowledgeId = null,
        ?string $styleName = null
    ): array {
        $cleanUrls = array_values(array_unique(array_filter(array_map('trim', $urls))));
        if (empty($cleanUrls)) {
            throw new InvalidArgumentException('Vui lòng nhập ít nhất 1 đường dẫn bài viết mẫu.');
        }

        $cleanUrls = array_slice($cleanUrls, 0, 3);
        $samples = [];

        foreach ($cleanUrls as $rawUrl) {
            $url = preg_match('#^https?://#i', $rawUrl) ? $rawUrl : 'https://'.$rawUrl;
            if (! UrlSafetyValidator::isSafeUrl($url)) {
                throw new InvalidArgumentException("URL {$url} không hợp lệ hoặc bị chặn bởi lớp bảo vệ SSRF.");
            }
            $samples[] = $this->crawlStyleSignals($url);
        }

        $fallbackBlueprint = $this->buildDeterministicBlueprint($samples, $cleanUrls, $styleName);
        $blueprint = $this->enrichBlueprintWithAI($workspace, $samples, $fallbackBlueprint);
        $blueprint['source_urls'] = $cleanUrls;
        $blueprint['extracted_at'] = now()->toIso8601String();
        if ($styleName) {
            $blueprint['style_name'] = trim($styleName);
        }

        $attachedBrand = null;
        if ($brandKnowledgeId) {
            /** @var BrandKnowledgeBase|null $brand */
            $brand = BrandKnowledgeBase::where('workspace_id', $workspace->id)->find($brandKnowledgeId);
            if ($brand) {
                $orientation = is_array($brand->brand_orientation) ? $brand->brand_orientation : [];
                $orientation['style_blueprint'] = $blueprint;
                $orientation['style_reference_urls'] = $cleanUrls;

                app(BrandKnowledgeService::class)->updateBrandKnowledge($brand, [
                    'brand_orientation' => $orientation,
                ]);
                $attachedBrand = $brand->fresh();
            }
        }

        return [
            'style_blueprint' => $blueprint,
            'samples_analyzed' => array_map(fn ($s) => [
                'url' => $s['url'],
                'title' => $s['title'],
                'avg_paragraph_words' => $s['metrics']['avg_paragraph_words'],
                'heading_count' => $s['metrics']['h2_count'] + $s['metrics']['h3_count'],
                'has_tables' => $s['metrics']['table_count'] > 0,
                'has_lists' => $s['metrics']['list_count'] > 0,
                'has_callouts' => $s['metrics']['blockquote_count'] > 0,
            ], $samples),
            'brand_knowledge' => $attachedBrand,
        ];
    }

    /**
     * Format a saved Style Blueprint into a strict instruction block for WritingAgent.
     *
     * @param  array<string, mixed>  $blueprint
     */
    public function buildPromptBlock(array $blueprint): string
    {
        if (empty($blueprint)) {
            return '';
        }

        $lines = [
            '=== KHUÔN VĂN PHONG & CÁCH TRÌNH BÀY MẪU (STYLE BLUEPRINT — COPY VĂN PHONG, KHÔNG COPY NỘI DUNG) ===',
            'QUY TẮC TUYỆT ĐỐI: Nội dung & sự thật lấy 100% từ Top 10 SERP, nguồn kiểm chứng (article_facts) và Bảng Sự Thật (Fact Sheet). CHỈ học theo văn phong, nhịp điệu câu, cách xưng hô và cấu trúc trình bày dưới đây:',
        ];

        if (! empty($blueprint['style_name'])) {
            $lines[] = '- Tên phong cách: '.$blueprint['style_name'];
        }
        if (! empty($blueprint['voice_and_tone'])) {
            $lines[] = '- Giọng văn & Cảm xúc: '.$blueprint['voice_and_tone'];
        }
        if (! empty($blueprint['pronoun_usage'])) {
            $lines[] = '- Cách xưng hô: '.$blueprint['pronoun_usage'];
        }
        if (! empty($blueprint['opening_hook_style'])) {
            $lines[] = '- Kiểu mở bài (Hook): '.$blueprint['opening_hook_style'];
        }
        if (! empty($blueprint['paragraph_rhythm'])) {
            $lines[] = '- Nhịp điệu câu & Độ dài đoạn: '.$blueprint['paragraph_rhythm'];
        }
        if (! empty($blueprint['heading_style'])) {
            $lines[] = '- Phong cách đặt tiêu đề H2/H3: '.$blueprint['heading_style'];
        }
        if (! empty($blueprint['formatting_patterns']) && is_array($blueprint['formatting_patterns'])) {
            $lines[] = '- Quy tắc định dạng trình bày: '.implode('; ', $blueprint['formatting_patterns']);
        }
        if (! empty($blueprint['closing_cta_style'])) {
            $lines[] = '- Cách kết bài & dẫn CTA: '.$blueprint['closing_cta_style'];
        }
        if (! empty($blueprint['do_rules']) && is_array($blueprint['do_rules'])) {
            $lines[] = '- NÊN làm: '.implode('; ', $blueprint['do_rules']);
        }
        if (! empty($blueprint['dont_rules']) && is_array($blueprint['dont_rules'])) {
            $lines[] = '- TRÁNH làm: '.implode('; ', $blueprint['dont_rules']);
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    protected function crawlStyleSignals(string $url): array
    {
        $response = Http::withoutVerifying()
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'vi-VN,vi;q=0.9,en;q=0.7',
            ])
            ->timeout(15)
            ->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException("Không thể tải bài viết mẫu {$url} (HTTP {$response->status()}).");
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->body(), LIBXML_NOBLANKS | LIBXML_NOERROR);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $title = trim((string) ($xpath->query('//h1')->item(0)?->textContent ?? $xpath->query('//title')->item(0)?->textContent ?? ''));

        foreach ($xpath->query('//script | //style | //noscript | //nav | //header | //footer | //iframe | //svg | //aside') as $node) {
            $node->parentNode?->removeChild($node);
        }

        // Prefer <article> or <main> if present
        $root = $xpath->query('//article')->item(0)
            ?? $xpath->query('//main')->item(0)
            ?? $dom->getElementsByTagName('body')->item(0);

        $h2List = [];
        $h3List = [];
        $paragraphs = [];
        $listCount = 0;
        $tableCount = 0;
        $blockquoteCount = 0;
        $boldLeadIns = 0;

        if ($root) {
            foreach ($xpath->query('.//h2', $root) as $n) {
                $t = trim(preg_replace('/\s+/', ' ', (string) $n->textContent) ?? '');
                if ($t !== '') {
                    $h2List[] = mb_substr($t, 0, 120);
                }
            }
            foreach ($xpath->query('.//h3', $root) as $n) {
                $t = trim(preg_replace('/\s+/', ' ', (string) $n->textContent) ?? '');
                if ($t !== '') {
                    $h3List[] = mb_substr($t, 0, 120);
                }
            }
            foreach ($xpath->query('.//p', $root) as $n) {
                $t = trim(preg_replace('/\s+/u', ' ', (string) $n->textContent) ?? '');
                if (mb_strlen($t) >= 25) {
                    $paragraphs[] = $t;
                }
            }
            $listCount = $xpath->query('.//ul | .//ol', $root)->length;
            $tableCount = $xpath->query('.//table', $root)->length;
            $blockquoteCount = $xpath->query('.//blockquote', $root)->length;
            $boldLeadIns = $xpath->query('.//li/strong | .//li/b | .//p/strong[1]', $root)->length;
        }

        $paragraphWordCounts = array_map(function (string $p) {
            $words = preg_split('/\s+/u', $p, -1, PREG_SPLIT_NO_EMPTY);

            return is_array($words) ? count($words) : 0;
        }, $paragraphs);

        $avgParaWords = count($paragraphWordCounts) > 0
            ? (int) round(array_sum($paragraphWordCounts) / count($paragraphWordCounts))
            : 45;

        return [
            'url' => $url,
            'title' => $title,
            'h2_examples' => array_slice($h2List, 0, 8),
            'h3_examples' => array_slice($h3List, 0, 6),
            'opening_excerpt' => implode("\n", array_slice($paragraphs, 0, 2)),
            'closing_excerpt' => implode("\n", array_slice($paragraphs, -2)),
            'metrics' => [
                'h2_count' => count($h2List),
                'h3_count' => count($h3List),
                'paragraph_count' => count($paragraphs),
                'avg_paragraph_words' => $avgParaWords,
                'list_count' => $listCount,
                'table_count' => $tableCount,
                'blockquote_count' => $blockquoteCount,
                'bold_lead_ins' => $boldLeadIns,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $samples
     * @param  array<int, string>  $urls
     * @return array<string, mixed>
     */
    protected function buildDeterministicBlueprint(array $samples, array $urls, ?string $styleName): array
    {
        $avgPara = (int) round(collect($samples)->avg('metrics.avg_paragraph_words') ?: 45);
        $usesLists = collect($samples)->sum('metrics.list_count') > 0;
        $usesTables = collect($samples)->sum('metrics.table_count') > 0;
        $usesCallouts = collect($samples)->sum('metrics.blockquote_count') > 0;
        $usesBoldLead = collect($samples)->sum('metrics.bold_lead_ins') >= 2;

        $formatting = [];
        if ($usesLists) {
            $formatting[] = $usesBoldLead
                ? 'Dùng danh sách bullet/numbered list có in đậm cụm từ khóa đầu dòng'
                : 'Dùng danh sách bullet/numbered list để tóm tắt ý rõ ràng';
        }
        if ($usesTables) {
            $formatting[] = 'Chèn bảng so sánh (<table>) cho các tiêu chí hoặc thông số quan trọng';
        }
        if ($usesCallouts) {
            $formatting[] = 'Dùng hộp trích dẫn/lưu ý (<blockquote>) nhấn mạnh điểm quan trọng';
        }
        if (empty($formatting)) {
            $formatting[] = 'Chia mục H2/H3 mạch lạc, đoạn văn ngắn dễ đọc trên điện thoại';
        }

        $rhythm = $avgPara <= 40
            ? "Đoạn văn ngắn gọn (trung bình ~{$avgPara} từ/đoạn, 2–3 câu), nhịp đọc nhanh, dễ lướt trên mobile."
            : ($avgPara <= 70
                ? "Đoạn văn cân đối (trung bình ~{$avgPara} từ/đoạn, 3–4 câu), giải thích rõ ràng, mạch lạc."
                : "Đoạn văn chuyên sâu (trung bình ~{$avgPara} từ/đoạn), phân tích kỹ lưỡng từng luận điểm.");

        $h2Sample = $samples[0]['h2_examples'] ?? [];
        $hasNumberedH2 = collect($h2Sample)->contains(fn ($h) => (bool) preg_match('/^\d+\./', (string) $h));
        $hasQuestionH2 = collect($h2Sample)->contains(fn ($h) => str_contains((string) $h, '?'));
        $headingStyle = $hasNumberedH2
            ? 'Đặt tiêu đề H2 đánh số thứ tự rõ ràng (1., 2., 3...), đi thẳng vào trọng tâm.'
            : ($hasQuestionH2
                ? 'Kết hợp tiêu đề H2 dạng câu hỏi gợi mở vấn đề và H2 hướng dẫn hành động.'
                : 'Tiêu đề H2/H3 rõ ràng, súc tích, thể hiện lợi ích hoặc chủ đề chính của từng phần.');

        return [
            'style_name' => $styleName ?: 'Văn phong tham chiếu từ bài mẫu',
            'voice_and_tone' => 'Tự nhiên, mạch lạc, chuyên môn rõ ràng, không sáo rỗng kiểu AI dịch.',
            'pronoun_usage' => 'Xưng hô tự nhiên với người đọc ("bạn" / "chúng tôi" tùy ngữ cảnh).',
            'opening_hook_style' => 'Đi thẳng vào vấn đề hoặc nỗi đau người đọc đang tìm kiếm trong 2–3 câu đầu.',
            'paragraph_rhythm' => $rhythm,
            'heading_style' => $headingStyle,
            'formatting_patterns' => $formatting,
            'closing_cta_style' => 'Tóm lược giá trị cốt lõi và gợi ý bước hành động tiếp theo một cách tự nhiên.',
            'do_rules' => [
                'Giữ cấu trúc scannable, ngắt đoạn hợp lý',
                'Dùng ví dụ thực tế và diễn đạt tiếng Việt tự nhiên',
            ],
            'dont_rules' => [
                'Không sao chép nội dung hay số liệu từ bài viết mẫu',
                'Không viết câu mở đầu sáo rỗng chung chung',
            ],
            'source_urls' => $urls,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $samples
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    protected function enrichBlueprintWithAI(Workspace $workspace, array $samples, array $fallback): array
    {
        $aiService = $this->aiProviderService;
        if (! $aiService && app()->bound(AIProviderService::class)) {
            $aiService = app(AIProviderService::class);
        }

        if (! $aiService) {
            return $fallback;
        }

        $sampleDigest = json_encode(array_map(fn ($s) => [
            'title' => $s['title'],
            'h2_examples' => $s['h2_examples'],
            'h3_examples' => $s['h3_examples'],
            'opening_excerpt' => mb_substr((string) $s['opening_excerpt'], 0, 700),
            'closing_excerpt' => mb_substr((string) $s['closing_excerpt'], 0, 600),
            'metrics' => $s['metrics'],
        ], $samples), JSON_UNESCAPED_UNICODE);

        $systemPrompt = 'Bạn là chuyên gia biên tập nội dung (Editorial Director). Nhiệm vụ của bạn là phân tích VĂN PHONG và CÁCH TRÌNH BÀY từ các bài viết mẫu để tạo ra 1 Style Blueprint JSON tái sử dụng được cho các bài viết chủ đề khác. TUYỆT ĐỐI KHÔNG copy sự kiện, tên sản phẩm hay kiến thức cụ thể của bài mẫu. Trả về DUY NHẤT JSON hợp lệ, không bọc markdown.';

        $userPrompt = "Dữ liệu cấu trúc & trích đoạn từ bài viết mẫu:\n{$sampleDigest}\n\n"
            ."Hãy trả về JSON Style Blueprint với đúng các khóa sau (viết bằng tiếng Việt ngắn gọn, sắc nét):\n"
            .'{"style_name":"","voice_and_tone":"","pronoun_usage":"","opening_hook_style":"","paragraph_rhythm":"","heading_style":"","formatting_patterns":[""],"closing_cta_style":"","do_rules":[""],"dont_rules":[""]}';

        try {
            $response = $aiService->complete(new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                model: '',
                agentType: AgentType::CONTENT_ANALYSIS,
                tenantId: (int) ($workspace->legacy_tenant_id ?? 0),
                maxTokens: 1200,
                temperature: 0.2,
                workspaceId: $workspace->id,
            ));

            $parsed = $this->jsonParser->parse($response->content);
            if (! is_array($parsed) || empty($parsed['voice_and_tone'])) {
                return $fallback;
            }

            return array_merge($fallback, array_filter($parsed, fn ($v) => $v !== null && $v !== ''));
        } catch (Throwable $e) {
            Log::info('StyleProfileExtractor: AI enrichment fallback used: '.$e->getMessage());

            return $fallback;
        }
    }
}
