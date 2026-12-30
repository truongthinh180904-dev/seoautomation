<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\MediaSourceType;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\Media\GeminiImageGenerationService;
use App\Services\Quality\ArticleFactVerificationService;
use App\Services\Quality\PublishContentGateService;
use App\Services\Quality\SourceAuthorityPolicyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Article26ApartmentSecurityGateRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Workspace $workspace;

    private Website $website;

    private BrandKnowledgeBase $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->workspace = Workspace::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'An Ninh An Thiên Long WS',
            'slug' => 'an-ninh-an-thien-long-ws-26',
            'owner_id' => $this->user->id,
        ]);
        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'An Ninh An Thiên Long',
            'domain' => 'www.anninhanthienlong.com',
            'url' => 'https://www.anninhanthienlong.com',
            'niche' => 'Dịch vụ bảo vệ chuyên nghiệp & Giải pháp an ninh',
        ]);
        $this->brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'An Ninh An Thiên Long',
            'industry_key' => 'other',
            'is_default' => true,
            'product_catalog' => [
                [
                    'name' => 'Bảo vệ Chung cư & Khu dân cư',
                    'unit' => 'tháng',
                    'price_range' => '16.500.000 đồng/tháng (1 vị trí 24/7, chưa VAT) | 66.000.000 đồng/tháng (ví dụ 4 vị trí, 8 nhân viên, 2 ca x 12 giờ)',
                ],
            ],
            'business_profile' => [
                'brand_name' => 'An Ninh An Thiên Long',
                'primary_industry' => 'Dịch vụ bảo vệ chuyên nghiệp & Giải pháp an ninh',
                'pricing_info' => "BẢNG GIÁ THAM KHẢO (12/2026, chưa VAT):\n- Bảo vệ chung cư, 1 vị trí trực 24/7: 16.500.000 đồng/tháng.\n- Ví dụ 4 vị trí (cổng vào, cổng ra, tuần tra, phòng camera), 8 nhân viên, 2 ca x 12 giờ: 66.000.000 đồng/tháng.\n- Giá đã gồm: lương, thưởng, bảo hiểm cho nhân viên, quản lý giám sát, tuyển dụng đào tạo, đồng phục, bộ đàm, đèn pin, sổ sách, công cụ.\n- Giá thực tế tùy mục tiêu, cần khảo sát miễn phí.",
                'brand_media_library' => [
                    [
                        'alt' => 'Đội ngũ bảo vệ An Ninh An Thiên Long huấn luyện nghiệp vụ võ thuật',
                        'caption' => 'Huấn luyện nghiệp vụ bảo vệ chuyên nghiệp — An Ninh An Thiên Long',
                        'mime_type' => 'image/webp',
                        'local_path' => 'media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp',
                        'public_url' => '/storage/media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/_next/static/media/1.d3cf3f0b.jpg',
                        'width' => 1200,
                        'height' => 900,
                    ],
                ],
            ],
            'eeat_credentials' => [
                'content_reviewer' => 'Hồ Thịnh',
                'operating_license' => 'MST: 0318629368',
                'verified_claims' => [],
            ],
        ]);
    }

    private function makeArticle26(string $content): Article
    {
        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => 'giá thuê bảo vệ chung cư',
            'status' => 'completed',
        ]);

        return Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $keyword->id,
            'title' => 'Cập Nhật Bảng Giá Thuê Bảo Vệ Chung Cư Chuyên Nghiệp & Chi Tiết Nhất',
            'seo_title' => 'Bảng Giá Thuê Bảo Vệ Chung Cư Chuyên Nghiệp',
            'seo_description' => 'Cập nhật bảng giá thuê bảo vệ chung cư 24/7 minh bạch từ An Ninh An Thiên Long.',
            'focus_keyword' => 'giá thuê bảo vệ chung cư',
            'slug' => 'gia-thue-bao-ve-chung-cu-'.uniqid(),
            'status' => ArticleStatus::REVIEW,
            'content' => $content,
            'word_count' => 1200,
        ]);
    }

    public function test_industry_competitor_detection_blocks_security_competitors_without_serp_list_and_drops_unused_sources(): void
    {
        // KHÔNG tạo bản ghi CompetitorAnalysis nào — đối thủ phải bị nhận diện thuần theo ngành nghề website
        $authority = app(SourceAuthorityPolicyService::class);
        $this->assertTrue($authority->isIndustryCompetitor(
            'https://congtybaovevesi.com/bao-gia-dich-vu-bao-ve/',
            'Bảng Báo Giá Dịch Vụ Bảo Vệ 24/7',
            $this->website->domain,
            $this->website->niche,
            'Dịch vụ bảo vệ chuyên nghiệp & Giải pháp an ninh',
            $this->brand->product_catalog
        ));
        $this->assertTrue($authority->isIndustryCompetitor(
            'https://sekin.vn/bao-gia-thue-dich-vu-bao-ve-chuyen-nghiep/',
            'Báo Giá Dịch Vụ Bảo Vệ Chuyên Nghiệp',
            $this->website->domain,
            $this->website->niche,
            'Dịch vụ bảo vệ chuyên nghiệp & Giải pháp an ninh',
            $this->brand->product_catalog
        ));
        $this->assertFalse($authority->isIndustryCompetitor(
            'https://tphcm.chinhphu.vn/thanh-pho-ban-hanh-khung-gia-dich-vu-quan-ly-van-hanh-nha-chung-cu-101261110120737316.htm',
            'chinhphu.vn',
            $this->website->domain,
            $this->website->niche
        ));

        $html = '<p>Giá thuê bảo vệ chung cư tham khảo từ An Ninh An Thiên Long là 16.500.000 đồng/tháng cho 1 vị trí trực 24/7.</p>'
            .'<h2>Tổng quan bảng giá thuê bảo vệ chung cư</h2>'
            .'<p>Mức giá trọn gói 16.500.000 đồng/tháng áp dụng cho 1 vị trí trực 24/7 và 66.000.000 đồng/tháng cho 4 vị trí.</p>'
            .'<h2>Nguồn tham khảo</h2>'
            .'<ul>'
            .'<li><a href="https://congtybaovevesi.com/bao-gia-dich-vu-bao-ve/">Bảng Báo Giá Dịch Vụ Bảo Vệ 24/7 (congtybaovevesi.com)</a></li>'
            .'<li><a href="https://sekin.vn/bao-gia-thue-dich-vu-bao-ve-chuyen-nghiep/">Báo Giá Dịch Vụ Bảo Vệ Chuyên Nghiệp (sekin.vn)</a></li>'
            .'<li><a href="https://tphcm.chinhphu.vn/khung-gia-chung-cu.htm">chinhphu.vn</a></li>'
            .'</ul>';

        $article = $this->makeArticle26($html);

        // Fact từ nguồn chính phủ nhưng KHÔNG chứng minh câu nào trong thân bài
        ArticleFact::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'claim_text' => 'Khung giá dịch vụ quản lý vận hành nhà chung cư tại TPHCM dao động từ 600 đồng đến 13.700 đồng/m2/tháng.',
            'quote_text' => 'Khung giá dịch vụ quản lý vận hành nhà chung cư tại TPHCM dao động từ 600 đồng đến 13.700 đồng/m2/tháng.',
            'source_url' => 'https://tphcm.chinhphu.vn/khung-gia-chung-cu.htm',
            'source_domain' => 'tphcm.chinhphu.vn',
            'source_title' => 'chinhphu.vn',
            'source_origin' => ArticleFact::ORIGIN_GEMINI_SEARCH,
            'verification_status' => ArticleFact::STATUS_VERIFIED,
        ]);

        // Fact từ đối thủ nhưng gắn origin gemini_search (không qua SERP) -> vẫn phải bị loại theo ngành nghề!
        ArticleFact::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'claim_text' => 'Giá thuê bảo vệ chung cư trọn gói 16.500.000 đồng/tháng cho 1 vị trí trực 24/7.',
            'quote_text' => 'Giá thuê bảo vệ chung cư trọn gói 16.500.000 đồng/tháng cho 1 vị trí trực 24/7.',
            'source_url' => 'https://sekin.vn/bao-gia-thue-dich-vu-bao-ve-chuyen-nghiep/',
            'source_domain' => 'sekin.vn',
            'source_title' => 'Báo Giá Dịch Vụ Bảo Vệ Chuyên Nghiệp',
            'source_origin' => ArticleFact::ORIGIN_GEMINI_SEARCH,
            'verification_status' => ArticleFact::STATUS_VERIFIED,
        ]);

        $gateBefore = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $refCheckBefore = collect($gateBefore['checks'])->firstWhere('key', 'references_clean_and_used');
        $this->assertFalse($refCheckBefore['passed']);
        $this->assertStringContainsString('congtybaovevesi.com', $refCheckBefore['message']);
        $this->assertStringContainsString('sekin.vn', $refCheckBefore['message']);
        $this->assertStringContainsString('tphcm.chinhphu.vn', $refCheckBefore['message']);

        // Khi làm sạch Nguồn tham khảo: cả đối thủ lẫn nguồn không chứng minh câu nào đều bị bỏ -> xóa hẳn mục Nguồn tham khảo
        $cleaned = app(ArticleFactVerificationService::class)->appendOrRefreshReferenceSection($html, $article);
        $this->assertStringNotContainsString('Nguồn tham khảo', $cleaned);
        $this->assertStringNotContainsString('congtybaovevesi.com', $cleaned);
        $this->assertStringNotContainsString('sekin.vn', $cleaned);
        $this->assertStringNotContainsString('tphcm.chinhphu.vn', $cleaned);
    }

    public function test_unverified_company_promise_like_no_hidden_fees_is_blocked(): void
    {
        $htmlWithFabricatedPromise = '<p>Bảng giá thuê bảo vệ chung cư 16.500.000 đồng/tháng cho 1 vị trí trực 24/7.</p>'
            .'<h2>Tổng quan bảng giá thuê bảo vệ chung cư</h2>'
            .'<p>Mức giá đã bao gồm lương, thưởng, bảo hiểm và đồng phục. Quý khách hàng không phát sinh thêm chi phí ẩn ngoài hợp đồng cho các hạng mục này.</p>';

        $article = $this->makeArticle26($htmlWithFabricatedPromise);
        $gateEval = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $claimCheck = collect($gateEval['checks'])->firstWhere('key', 'unverified_claims_blocked');

        $this->assertFalse($claimCheck['passed']);
        $this->assertStringContainsString('không phát sinh thêm chi phí ẩn', $claimCheck['message']);
    }

    public function test_redundant_idea_repetition_in_body_is_blocked_while_intro_and_faq_are_exempt(): void
    {
        // Lặp lại cùng một ý "khảo sát mục tiêu miễn phí trước khi đưa ra báo giá chính thức..." giữa 2 mục H2 thân bài -> CHẶN
        $repetitiveBodyHtml = '<p>An Ninh An Thiên Long cung cấp dịch vụ bảo vệ chung cư 16.500.000 đồng/tháng, khảo sát mục tiêu miễn phí trước khi báo giá chính thức.</p>'
            .'<h2>Tổng quan bảng giá thuê bảo vệ chung cư</h2>'
            .'<p>Chúng tôi luôn tiến hành khảo sát mục tiêu miễn phí trước khi đưa ra báo giá chính thức để đảm bảo phương án phù hợp nhất với ngân sách và yêu cầu an ninh thực tế của từng chung cư.</p>'
            .'<h2>Câu hỏi thường gặp</h2>'
            .'<h3>Làm sao để nhận báo giá chính xác?</h3>'
            .'<p>Chúng tôi luôn tiến hành khảo sát mục tiêu miễn phí trước khi đưa ra báo giá chính thức để đảm bảo phương án phù hợp nhất với ngân sách và yêu cầu an ninh thực tế của từng chung cư.</p>'
            .'<h2>Kết luận</h2>'
            .'<p>An Ninh An Thiên Long luôn khảo sát mục tiêu miễn phí trước khi đưa ra báo giá chính thức, đảm bảo phương án phù hợp ngân sách và yêu cầu an ninh thực tế của từng chung cư.</p>';

        $repetitiveArticle = $this->makeArticle26($repetitiveBodyHtml);
        $repEval = app(PublishContentGateService::class)->evaluate($repetitiveArticle, requireSystemApproval: false);
        $repCheck = collect($repEval['checks'])->firstWhere('key', 'no_redundant_repetition');

        $this->assertFalse($repCheck['passed'], 'Phải chặn khi lặp cùng một ý giữa 2 mục H2 thân bài (Tổng quan và Kết luận).');

        // Chỉ nêu ở mở đầu (tóm tắt) + 1 lần duy nhất trong thân bài + nhắc lại trong FAQ -> ĐẠT
        $cleanHtml = '<p>An Ninh An Thiên Long cung cấp dịch vụ bảo vệ chung cư 16.500.000 đồng/tháng, khảo sát mục tiêu miễn phí trước khi báo giá chính thức.</p>'
            .'<h2>Tổng quan bảng giá thuê bảo vệ chung cư</h2>'
            .'<p>Chúng tôi luôn tiến hành khảo sát mục tiêu miễn phí trước khi đưa ra báo giá chính thức để đảm bảo phương án phù hợp nhất với ngân sách và yêu cầu an ninh thực tế của từng chung cư.</p>'
            .'<h2>Câu hỏi thường gặp</h2>'
            .'<h3>Làm sao để nhận báo giá chính xác?</h3>'
            .'<p>Chúng tôi luôn tiến hành khảo sát mục tiêu miễn phí trước khi đưa ra báo giá chính thức để đảm bảo phương án phù hợp nhất với ngân sách và yêu cầu an ninh thực tế của từng chung cư.</p>'
            .'<h2>Kết luận</h2>'
            .'<p>Quý ban quản lý vui lòng liên hệ Hotline 0776 657 513 (TP.HCM) hoặc 0931 300 950 (Miền Tây) để được hỗ trợ phương án nhân sự phù hợp.</p>';

        $cleanArticle = $this->makeArticle26($cleanHtml);
        $cleanEval = app(PublishContentGateService::class)->evaluate($cleanArticle, requireSystemApproval: false);
        $cleanRepCheck = collect($cleanEval['checks'])->firstWhere('key', 'no_redundant_repetition');

        $this->assertTrue($cleanRepCheck['passed'], $cleanRepCheck['message'] ?? '');
    }

    public function test_article_26_gets_brand_library_image_with_valid_source_type(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp', 'fake-webp');

        $article = $this->makeArticle26('<p>Mở bài giá thuê bảo vệ chung cư.</p><h2>Bảng giá</h2><p>Chi tiết giá.</p>');

        $created = app(GeminiImageGenerationService::class)->ensureInlineImages($article, attachToContent: true);
        $this->assertGreaterThanOrEqual(1, $created);

        $asset = MediaAsset::where('article_id', $article->id)->first();
        $this->assertNotNull($asset);
        $this->assertSame(MediaSourceType::UPLOADED, $asset->source_type);
        $this->assertSame('brand_library', data_get($asset->metadata, 'provider'));
        $this->assertStringContainsString('<img', (string) $article->fresh()->content);
    }
}
