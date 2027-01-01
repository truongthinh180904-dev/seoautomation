<?php

namespace Tests\Unit;

use App\Services\Article\ArticleContentFormatter;
use App\Services\Article\ArticleMutationService;
use App\Services\Quality\ContentCoherenceValidator;
use App\Services\SEO\KeywordNormalizer;
use App\Services\SEO\SeoMetadataAlignmentService;
use App\Services\SEO\SeoScoringEngine;
use Tests\TestCase;

class MultiIndustryQualityArchitectureTest extends TestCase
{
    public function test_keyword_normalizer_matches_punctuation_and_abbreviation_variants_across_industries(): void
    {
        $this->assertTrue(KeywordNormalizer::containsKeyword(
            'Cách Chọn Nha Khoa Uy Tín Tại TP.HCM: Tiêu Chí Vô Trùng',
            'cách chọn nha khoa uy tín tại tphcm'
        ));

        $this->assertTrue(KeywordNormalizer::containsKeyword(
            'Bảng giá thuê văn phòng hạng A tại Tp. HCM năm 2026',
            'bảng giá thuê văn phòng hạng a tại tphcm'
        ));

        $this->assertSame(2, KeywordNormalizer::countOccurrences(
            'Tìm hiểu cách chọn phần mềm CRM B2B cho doanh nghiệp. Dưới đây là cách chọn phần mềm CRM B.2.B hiệu quả.',
            'cách chọn phần mềm crm b2b'
        ));

        $this->assertSame(10, KeywordNormalizer::keywordWordCount('cách chọn công ty bảo vệ uy tín tại tphcm'));
    }

    public function test_seo_scoring_engine_computes_true_long_tail_keyword_density(): void
    {
        $engine = app(SeoScoringEngine::class);
        $kw = 'cách chọn phần mềm kế toán cho doanh nghiệp nhỏ'; // 10 words
        $filler = str_repeat('Hệ thống vận hành minh bạch giúp kiểm soát dòng tiền và chứng từ kế toán hiệu quả hàng tháng. ', 95);
        $html = "<h2>{$kw} chuẩn xác</h2><p>Khi tìm hiểu {$kw}, chủ doanh nghiệp cần kiểm tra chứng từ điện tử. {$filler}</p><p>Áp dụng đúng {$kw} giúp tối ưu quy trình.</p>";

        $audit = $engine->audit(
            content: $html,
            title: 'Cách chọn phần mềm kế toán cho doanh nghiệp nhỏ 2026',
            seoTitle: 'Cách chọn phần mềm kế toán cho doanh nghiệp nhỏ hiệu quả',
            seoDescription: 'Hướng dẫn cách chọn phần mềm kế toán cho doanh nghiệp nhỏ dựa trên tính pháp lý hóa đơn điện tử và chi phí triển khai. Xem chi tiết ngay!',
            keyword: $kw
        );

        $density = $audit['criteria']['keyword_density'];
        $this->assertSame(15, $density['score']);
        $this->assertSame(3, $density['details']['keyword_count']);
        $this->assertGreaterThanOrEqual(1.0, $density['details']['density_percent']);
        $this->assertLessThanOrEqual(2.0, $density['details']['density_percent']);
    }

    public function test_extract_faqs_from_html_keeps_schema_parity(): void
    {
        $html = <<<'HTML'
<h2>Nội dung chính</h2>
<p>Phân tích chi tiết cho ngành bất động sản và tài chính.</p>
<h2>Câu hỏi thường gặp</h2>
<h3>Hợp đồng thuê văn phòng thường kéo dài bao lâu?</h3>
<p>Thông thường từ 2 đến 5 năm tùy phân khúc tòa nhà và thỏa thuận giữa hai bên.</p>
<h3>Phí quản lý đã bao gồm VAT chưa?</h3>
<p>Mỗi tòa nhà có quy định riêng, doanh nghiệp nên đối chiếu phụ lục hợp đồng trước khi ký.</p>
HTML;

        $faqs = ArticleContentFormatter::extractFaqsFromHtml($html);
        $this->assertCount(2, $faqs);
        $this->assertSame('Hợp đồng thuê văn phòng thường kéo dài bao lâu?', $faqs[0]['question']);
        $this->assertStringContainsString('2 đến 5 năm', $faqs[0]['answer']);
    }

    public function test_sanitize_media_text_removes_robotic_prefixes_and_stock_credits(): void
    {
        $this->assertSame(
            'Quy trình kiểm tra vô trùng phòng khám nha khoa',
            ArticleMutationService::sanitizeMediaText('Hình minh họa: Quy trình kiểm tra vô trùng phòng khám nha khoa — Ảnh minh họa (Unsplash)')
        );

        $this->assertSame(
            'Kiến trúc văn phòng hiện đại tại trung tâm',
            ArticleMutationService::sanitizeMediaText('Kiến trúc văn phòng hiện đại tại trung tâm (Wikimedia Commons)')
        );
    }

    public function test_coherence_validator_detects_dangling_structural_references(): void
    {
        $validator = app(ContentCoherenceValidator::class);

        $broken = '<h2>Tổng quan</h2><p>Phân tích chi tiết tiêu chí đánh giá nhà cung cấp SaaS.</p><h2>Kết luận</h2><p>Hãy đối chiếu checklist ở trên trước khi ký hợp đồng.</p>';
        $resBroken = $validator->analyze($broken);
        $this->assertFalse($resBroken['passed']);
        $this->assertStringContainsString('checklist', mb_strtolower(implode(' ', $resBroken['issues']), 'UTF-8'));

        $valid = '<h2>Checklist trước khi ký</h2><ul><li>Kiểm tra SLA cam kết uptime.</li></ul><h2>Kết luận</h2><p>Hãy đối chiếu checklist ở trên trước khi ký hợp đồng.</p>';
        $resValid = $validator->analyze($valid);
        $this->assertTrue($resValid['passed']);
    }

    public function test_seo_metadata_alignment_ensures_minimum_title_length_without_fake_promises(): void
    {
        $service = app(SeoMetadataAlignmentService::class);
        $res = $service->align(
            seoTitle: 'Cách chọn phần mềm ERP cho SME',
            seoDescription: 'Hướng dẫn cách chọn phần mềm ERP cho doanh nghiệp vừa và nhỏ theo quy trình vận hành thực tế, tránh phát sinh chi phí triển khai. Xem chi tiết!',
            articleContent: '<h2>Tiêu chí chọn ERP</h2><p>Phân tích quy trình tích hợp dữ liệu kế toán và kho vận.</p>',
            keyword: 'cách chọn phần mềm erp cho sme'
        );

        $len = mb_strlen($res['seo_title'], 'UTF-8');
        $this->assertGreaterThanOrEqual(45, $len);
        $this->assertLessThanOrEqual(60, $len);
        $this->assertStringNotContainsString('Bảng giá', $res['seo_title']);
    }

    public function test_award_brand_image_matches_trust_h2_instead_of_problem_h2(): void
    {
        $service = app(\App\Services\Media\GeminiImageGenerationService::class);
        $method = new \ReflectionMethod($service, 'claimBestMatchingH2Slot');
        $method->setAccessible(true);

        $slots = [
            ['h2_index' => 0, 'heading' => 'Thực trạng rủi ro an ninh công trường xây dựng'],
            ['h2_index' => 1, 'heading' => 'Quy trình trực chốt và tuần tra ca đêm'],
            ['h2_index' => 2, 'heading' => 'Cam kết chất lượng dịch vụ và uy tín thương hiệu'],
        ];

        $chosen = $method->invokeArgs($service, [&$slots, 'Lễ vinh danh giải thưởng Top 10 Thương Hiệu Xuất Sắc giai-thuong-top-10.webp']);
        $this->assertSame(2, $chosen['h2_index']);
    }

    public function test_construction_article_builds_construction_stock_queries_not_office_queries(): void
    {
        $service = app(\App\Services\Media\GeminiImageGenerationService::class);
        $article = new \App\Models\Article([
            'focus_keyword' => 'dịch vụ bảo vệ công trình xây dựng tại tphcm',
            'title' => 'Dịch vụ bảo vệ công trình xây dựng tại TPHCM',
        ]);

        $queries = $service->buildStockQueriesForHeading('Thực trạng rủi ro an ninh tại các công trình xây dựng', $article);
        $this->assertNotEmpty($queries);
        $this->assertStringContainsString('construction site', strtolower($queries[0]));
        $this->assertNotContains('office building security surveillance', $queries);
    }

    public function test_outline_normalizer_guarantees_focus_keyword_in_at_least_one_h2(): void
    {
        $agent = app(\App\Agents\OutlineAgent::class);
        $method = new \ReflectionMethod($agent, 'normalizeOutline');
        $method->setAccessible(true);

        $outline = $method->invoke($agent, [
            'h1' => 'Dịch vụ bảo vệ công trình xây dựng tại TPHCM',
            'sections' => [
                ['heading' => 'Thực trạng rủi ro an ninh công trường', 'points' => ['Ý 1', 'Ý 2', 'Ý 3', 'Ý 4']],
                ['heading' => 'Tiêu chuẩn pháp lý và năng lực đơn vị cung cấp', 'points' => ['Ý 1', 'Ý 2']],
                ['heading' => 'Quy trình vận hành ca trực 24/7', 'points' => ['Ý 1', 'Ý 2']],
            ],
        ], 'dịch vụ bảo vệ công trình xây dựng tại tphcm', [], 2000);

        $hasKwInH2 = false;
        foreach ($outline['sections'] as $sec) {
            if (KeywordNormalizer::containsKeyword($sec['heading'], 'dịch vụ bảo vệ công trình xây dựng tại tphcm')) {
                $hasKwInH2 = true;
            }
        }
        $this->assertTrue($hasKwInH2);
        // Điểm con cho mục <= 2.200 từ được giới hạn tối đa 3
        $this->assertLessThanOrEqual(3, count($outline['sections'][0]['points']));
    }

    public function test_reference_title_resolver_never_returns_bare_domain(): void
    {
        $service = app(\App\Services\Quality\ArticleFactVerificationService::class);
        $method = new \ReflectionMethod($service, 'resolveDescriptiveReferenceTitle');
        $method->setAccessible(true);

        $title1 = $method->invoke($service, 'phapluat.gov.vn', 'phapluat.gov.vn', 'https://phapluat.gov.vn/legal-documents/185659', 'Nghị định số 37/2015/NĐ-CP quy định chi tiết về hợp đồng xây dựng.');
        $this->assertNotSame('phapluat.gov.vn', $title1);
        $this->assertStringContainsString('Cổng Pháp luật Quốc gia', $title1);

        $title2 = $method->invoke($service, '', 'moh.gov.vn', 'https://moh.gov.vn/tin-tuc', '');
        $this->assertStringContainsString('Bộ Y tế', $title2);
    }
}
