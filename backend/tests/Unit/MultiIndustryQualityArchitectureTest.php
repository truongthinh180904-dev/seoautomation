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
}
