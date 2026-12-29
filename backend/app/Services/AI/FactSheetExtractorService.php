<?php

namespace App\Services\AI;

use App\Models\BrandKnowledgeBase;
use Illuminate\Support\Collection;

class FactSheetExtractorService
{
    /**
     * Build a grounded Fact Sheet from Top-N SERP Competitor Analyses and Brand Knowledge.
     * Prevents AI hallucination by giving the writer a strict, verified knowledge boundary.
     *
     * @param  Collection<int, mixed>|array<int, mixed>  $competitorAnalyses
     * @return array<string, mixed>
     */
    public function buildFactSheet(
        string $keyword,
        Collection|array $competitorAnalyses,
        ?BrandKnowledgeBase $brand = null
    ): array {
        $items = $competitorAnalyses instanceof Collection ? $competitorAnalyses : collect($competitorAnalyses);

        $topSources = [];
        $verifiedEntities = [];
        $verifiedTopics = [];
        $verifiedFaqs = [];
        $verifiedNumbers = [];

        foreach ($items->take(10) as $index => $comp) {
            $url = (string) (data_get($comp, 'url') ?? data_get($comp, 'competitor_url') ?? '');
            $title = (string) (data_get($comp, 'title') ?? data_get($comp, 'page_title') ?? '');
            $wordCount = (int) (data_get($comp, 'word_count') ?? 0);

            if ($url !== '' || $title !== '') {
                $topSources[] = [
                    'rank' => $index + 1,
                    'title' => $title,
                    'url' => $url,
                    'word_count' => $wordCount,
                ];
            }

            foreach ((array) data_get($comp, 'semantic_entities', []) as $entity) {
                if (is_string($entity) && trim($entity) !== '') {
                    $verifiedEntities[] = trim($entity);
                }
            }

            foreach ((array) data_get($comp, 'headings', []) as $heading) {
                $hText = is_array($heading) ? trim((string) ($heading['text'] ?? '')) : trim((string) $heading);
                if ($hText !== '' && mb_strlen($hText) >= 5) {
                    $verifiedTopics[] = $hText;
                }
            }

            foreach ((array) data_get($comp, 'faqs', []) as $faq) {
                if (is_array($faq) && ! empty($faq['question'])) {
                    $verifiedFaqs[] = [
                        'question' => trim((string) $faq['question']),
                        'answer' => trim((string) ($faq['answer'] ?? '')),
                    ];
                } elseif (is_string($faq) && trim($faq) !== '') {
                    $verifiedFaqs[] = ['question' => trim($faq), 'answer' => ''];
                }
            }

            // Extract factual numeric patterns from competitor summary/text if available
            $rawText = (string) (data_get($comp, 'summary') ?? data_get($comp, 'content_summary') ?? '');
            if ($rawText !== '' && preg_match_all('/\b\d+(?:[.,]\d+)?\s*(?:%|năm|tháng|ngày|giờ|phút|triệu|tỷ|VNĐ|VND|USD|mm|cm|mg|ml|kg)\b/iu', $rawText, $matches)) {
                foreach ($matches[0] as $numFact) {
                    $verifiedNumbers[] = trim($numFact);
                }
            }
        }

        $brandFacts = [];
        if ($brand) {
            $bp = is_array($brand->business_profile) ? $brand->business_profile : [];
            $eeat = is_array($brand->eeat_credentials) ? $brand->eeat_credentials : [];

            // Chỉ đưa verified_claims đã có đủ claim + evidence + verified_by; KHÔNG đưa unique_selling_points chưa xác minh vào prompt.
            $verifiedClaims = [];
            foreach ((array) ($eeat['verified_claims'] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $c = trim((string) ($item['claim'] ?? $item['text'] ?? ''));
                $ev = trim((string) ($item['evidence'] ?? ''));
                $vb = trim((string) ($item['verified_by'] ?? ''));
                if ($c !== '' && $ev !== '' && $vb !== '') {
                    $verifiedClaims[] = ['claim' => $c, 'evidence' => $ev, 'verified_by' => $vb];
                }
            }

            // Chỉ đưa các sản phẩm/dịch vụ liên quan đúng chủ đề từ khóa để tránh CTA quảng cáo dịch vụ lạc chủ đề
            $relevantProducts = [];
            foreach ((array) ($brand->product_catalog ?? []) as $prod) {
                $prodText = is_array($prod)
                    ? trim((string) (($prod['name'] ?? '').' '.($prod['description'] ?? '')))
                    : trim((string) $prod);
                if ($prodText === '') {
                    continue;
                }
                if (\App\Services\Article\ContentStrategyService::isTopicallyRelevantInternalLink($keyword, $prodText)) {
                    $relevantProducts[] = $prod;
                }
            }

            $brandFacts = array_filter([
                'brand_name' => $brand->brand_name,
                'tagline' => $brand->tagline,
                'verified_claims' => $verifiedClaims,
                'products_services' => $relevantProducts,
                'contact_info' => array_filter([
                    'hotline' => $bp['hotline'] ?? $bp['phone'] ?? null,
                    'address' => $bp['address'] ?? null,
                    'contact_info' => $bp['contact_info'] ?? null,
                    'website' => $brand->website?->url ?? null,
                ]),
                'pricing_info' => $bp['pricing_info'] ?? null,
                'eeat_credentials' => array_filter([
                    'operating_license' => $eeat['operating_license'] ?? null,
                    'content_reviewer' => $eeat['content_reviewer'] ?? null,
                    'content_reviewer_credentials' => $eeat['content_reviewer_credentials'] ?? null,
                    'expert_team' => $eeat['expert_team'] ?? null,
                    'verified_qualifications' => $eeat['verified_qualifications'] ?? null,
                    'years_in_business' => $eeat['years_in_business'] ?? null,
                    'certifications' => $eeat['certifications'] ?? null,
                    'author_credentials' => $eeat['author_credentials'] ?? null,
                ]),
            ]);
        }

        return [
            'keyword' => $keyword,
            'top_serp_sources' => $topSources,
            'verified_entities' => array_values(array_unique($verifiedEntities)),
            'verified_topics' => array_values(array_slice(array_unique($verifiedTopics), 0, 20)),
            'verified_faqs' => array_slice($verifiedFaqs, 0, 8),
            'verified_numeric_facts' => array_values(array_slice(array_unique($verifiedNumbers), 0, 15)),
            'brand_verified_facts' => $brandFacts,
        ];
    }

    /**
     * Format the Fact Sheet into a strict grounding block for the Writing Agent prompt.
     *
     * @param  array<string, mixed>  $factSheet
     */
    public function buildPromptBlock(array $factSheet): string
    {
        $lines = [
            '=== BẢNG SỰ THẬT ĐÃ XÁC MINH (GROUNDED FACT SHEET — CHỐNG BỊA ĐẶT) ===',
            'NGUYÊN TẮC BẮT BUỘC: Chỉ sử dụng dữ liệu, thông số, sản phẩm và thông tin doanh nghiệp dưới đây hoặc kiến thức phổ quát đã được công nhận. TUYỆT ĐỐI KHÔNG tự bịa số liệu thống kê (%), bảng giá, địa chỉ, số điện thoại, năm thành lập hay chứng chỉ nếu không xuất hiện trong bảng này.',
            'QUY TẮC CẤM LIÊN KẾT ĐỐI THỦ (HARD RULE): TUYỆT ĐỐI KHÔNG chèn bất kỳ thẻ <a> hay đường dẫn (hyperlink/URL) nào trỏ ra tên miền của đối thủ Top 10 SERP bên dưới. Nguồn đối thủ chỉ dùng để đối chiếu kiến thức. Chỉ được phép gắn Internal Link trỏ về website chính của doanh nghiệp.',
        ];

        if (! empty($factSheet['top_serp_sources'])) {
            $lines[] = "\n[Nguồn đối chiếu Top 10 SERP]:";
            foreach ($factSheet['top_serp_sources'] as $src) {
                $lines[] = "- Top {$src['rank']}: {$src['title']} ({$src['url']})";
            }
        }

        if (! empty($factSheet['verified_topics'])) {
            $lines[] = "\n[Các khía cạnh / chủ đề chính có trên Top 10 SERP]:";
            $lines[] = '- '.implode(' | ', array_slice($factSheet['verified_topics'], 0, 15));
        }

        if (! empty($factSheet['verified_entities'])) {
            $lines[] = "\n[Thực thể & Thuật ngữ chuyên môn đã xác minh]:";
            $lines[] = implode(', ', array_slice($factSheet['verified_entities'], 0, 25));
        }

        if (! empty($factSheet['verified_numeric_facts'])) {
            $lines[] = "\n[Số liệu xuất hiện trong nguồn Top 10]:";
            $lines[] = implode(', ', $factSheet['verified_numeric_facts']);
        }

        if (! empty($factSheet['brand_verified_facts'])) {
            $lines[] = "\n[Thông tin THẬT của doanh nghiệp (được phép dùng cho CTA & E-E-A-T)]:";
            $lines[] = json_encode($factSheet['brand_verified_facts'], JSON_UNESCAPED_UNICODE);
        }

        return implode("\n", $lines);
    }
}
