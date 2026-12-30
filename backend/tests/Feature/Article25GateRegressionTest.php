<?php

namespace Tests\Feature;

use App\DTOs\AIResponseDTO;
use App\Enums\AIProvider;
use App\Enums\ArticleStatus;
use App\Enums\MediaSourceType;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\CompetitorAnalysis;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\SerpResult;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\Media\GeminiImageGenerationService;
use App\Services\Quality\ArticleFactVerificationService;
use App\Services\Quality\ArticleGateAutoRepairService;
use App\Services\Quality\PublishContentGateService;
use App\Services\SEO\ArticleQualityReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class Article25GateRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Workspace $workspace;

    private Website $website;

    private BrandKnowledgeBase $brand;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->workspace = Workspace::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'An Ninh An Thiên Long Workspace',
            'slug' => 'an-ninh-an-thien-long-ws',
            'owner_id' => $this->user->id,
        ]);
        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'An Ninh An Thiên Long',
            'domain' => 'www.anninhanthienlong.com',
            'url' => 'https://www.anninhanthienlong.com',
            'niche' => 'Dịch vụ bảo vệ chuyên nghiệp',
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
                    'description' => 'Giá thực tế tùy mục tiêu, cần khảo sát.',
                ],
                [
                    'name' => 'Bảo vệ Nhà máy & Khu Công nghiệp (KCN)',
                    'description' => 'Triển khai 3–5 ngày cho mục tiêu phức tạp, tuần tra và PCCC',
                ],
            ],
            'business_profile' => [
                'brand_name' => 'An Ninh An Thiên Long',
                'pricing_info' => "BẢNG GIÁ THAM KHẢO (12/2026, chưa VAT):\n- Bảo vệ chung cư, 1 vị trí trực 24/7: 16.500.000 đồng/tháng.\n- Ví dụ 4 vị trí (cổng vào, cổng ra, tuần tra, phòng camera), 8 nhân viên, 2 ca x 12 giờ: 66.000.000 đồng/tháng.\n- Giá thực tế tùy mục tiêu, cần khảo sát miễn phí.",
                'brand_media_library' => [
                    [
                        'alt' => 'Nhân viên bảo vệ An Ninh An Thiên Long diễn tập PCCC tại khu công nghiệp',
                        'caption' => 'Đào tạo nghiệp vụ PCCC cho mục tiêu khu công nghiệp',
                        'mime_type' => 'image/webp',
                        'local_path' => 'media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp',
                        'public_url' => '/storage/media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/_next/static/media/2.5636a84b.jpg',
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

    private function makeArticle(array $overrides = []): Article
    {
        $keywordText = $overrides['focus_keyword'] ?? 'dịch vụ bảo vệ nhà máy tại các khu công nghiệp bình dương';
        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => $keywordText,
            'status' => 'completed',
        ]);

        return Article::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $keyword->id,
            'title' => 'Dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương chuyên nghiệp, an toàn',
            'seo_title' => 'Dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương',
            'seo_description' => 'Cung cấp dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương 24/7, quy trình chuẩn hóa, khảo sát nhanh.',
            'focus_keyword' => $keywordText,
            'slug' => 'dich-vu-bao-ve-nha-may-binh-duong-'.uniqid(),
            'status' => ArticleStatus::REVIEW,
            'content' => '<p>Nội dung chuẩn về dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương, chi phí thực tế cần khảo sát trực tiếp để báo giá chính xác.</p>',
            'word_count' => 800,
        ], $overrides));
    }

    public function test_price_gate_does_not_falsely_extract_500000_from_adjacent_table_cells(): void
    {
        // Mô phỏng đúng bảng HTML của bài 25 (giờ</td><td>16.500.000 đồng) và bài 24 (24/7</td><td>16.500.000 đồng)
        // dùng cho đúng dịch vụ Bảo vệ chung cư để kiểm tra không còn dính số 500.000 đồng hay 716.500.000 đồng
        $article = $this->makeArticle([
            'title' => 'Bảng giá dịch vụ bảo vệ chung cư tại TP.HCM mới nhất',
            'focus_keyword' => 'dịch vụ bảo vệ chung cư',
            'content' => '<p>Bảng giá bảo vệ chung cư tham khảo:</p>'
                .'<table><tbody>'
                .'<tr><td>1 vị trí trực 24/7</td><td>1 nhân sự/ca, 2 ca x 12 giờ</td><td>16.500.000 đồng/tháng</td></tr>'
                .'<tr><td>24/7</td><td>16.500.000 đồng/tháng</td></tr>'
                .'<tr><td>4 vị trí</td><td>8 nhân viên</td><td>66.000.000 đồng/tháng</td></tr>'
                .'</tbody></table>',
        ]);

        $result = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $priceCheck = collect($result['checks'])->firstWhere('key', 'price_promise_verified');

        $this->assertTrue($priceCheck['passed'], 'Không được tách nhầm 500.000 đồng hoặc 716.500.000 đồng từ </td><td> liền kề: '.($priceCheck['message'] ?? ''));
    }

    public function test_apartment_price_cannot_be_used_for_factory_article_and_requires_survey(): void
    {
        // Bài về bảo vệ NHÀ MÁY nhưng lại chèn giá 16.500.000 đồng/tháng (vốn gắn với Bảo vệ Chung cư) -> PHẢI CHẶN
        $factoryWithApartmentPrice = $this->makeArticle([
            'title' => 'Dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương',
            'focus_keyword' => 'dịch vụ bảo vệ nhà máy tại các khu công nghiệp bình dương',
            'content' => '<p>Dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương.</p>'
                .'<table><tbody><tr><td>1 vị trí trực 24/7</td><td>16.500.000 đồng/tháng</td></tr></tbody></table>',
        ]);

        $blockedResult = app(PublishContentGateService::class)->evaluate($factoryWithApartmentPrice, requireSystemApproval: false);
        $priceCheckBlocked = collect($blockedResult['checks'])->firstWhere('key', 'price_promise_verified');

        $this->assertFalse($priceCheckBlocked['passed']);
        $this->assertStringContainsString('loại dịch vụ khác', $priceCheckBlocked['message']);
        $this->assertStringContainsString('cần khảo sát', $priceCheckBlocked['message']);

        // Bài về bảo vệ NHÀ MÁY không nêu giá chung cư mà ghi rõ "cần khảo sát thực tế" -> ĐẠT
        $factoryWithSurvey = $this->makeArticle([
            'title' => 'Báo giá dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương',
            'focus_keyword' => 'dịch vụ bảo vệ nhà máy tại các khu công nghiệp bình dương',
            'content' => '<p>Chi phí dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương phụ thuộc quy mô phân xưởng và số vị trí trực, cần khảo sát thực tế miễn phí để lập phương án và báo giá chính xác.</p>',
        ]);

        $passedResult = app(PublishContentGateService::class)->evaluate($factoryWithSurvey, requireSystemApproval: false);
        $priceCheckPassed = collect($passedResult['checks'])->firstWhere('key', 'price_promise_verified');

        $this->assertTrue($priceCheckPassed['passed'], $priceCheckPassed['message'] ?? '');
    }

    public function test_ai_conversational_reply_in_rewrite_is_rejected_keeps_old_content_and_blocks_publish(): void
    {
        $originalHtml = '<p>Doanh nghiệp đang tìm dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương cần lực lượng 24/7.</p>'
            .'<table><tbody><tr><td>1 vị trí trực 24/7</td><td>16.500.000 đồng/tháng</td></tr></tbody></table>'
            .'<h2>Câu hỏi thường gặp</h2><h3>Triển khai mất bao lâu?</h3><p>Triển khai trong 24 đến 48 giờ đối với mục tiêu tiêu chuẩn và 3 đến 5 ngày đối với mục tiêu phức tạp.</p>';

        $article = $this->makeArticle(['content' => $originalHtml]);

        // Mock AI trả về đúng lời hội thoại bị lỗi như ở bài viết id 25
        $conversationalReply = 'Tôi không thể tìm thấy lỗi giá "500.000 đồng" trong HTML bài viết hiện tại — bảng giá trong bài chỉ nêu 16.500.000 đồng/tháng, đúng khớp với Fact #6 đã xác minh.'
            ."\nVì vậy tôi trả về nguyên văn HTML bài viết:\n".$originalHtml;

        $mockAi = Mockery::mock(AIProviderService::class);
        $mockAi->shouldReceive('complete')
            ->once()
            ->andReturn(new AIResponseDTO(
                content: $conversationalReply,
                provider: AIProvider::ANTHROPIC,
                model: 'claude-sonnet-4-6',
                promptTokens: 1000,
                completionTokens: 500,
                totalTokens: 1500,
                latencyMs: 500,
                rawResponse: [],
            ));
        $this->app->instance(AIProviderService::class, $mockAi);

        $repairResult = app(ArticleGateAutoRepairService::class)->repair($article, $this->brand, allowAiRewrite: true);
        $fresh = $article->fresh();

        // 1. Giữ nguyên bản cũ, TUYỆT ĐỐI không lưu lời hội thoại của AI vào content
        $this->assertStringNotContainsString('Tôi không thể tìm thấy lỗi giá', (string) $fresh->content);
        $this->assertStringContainsString('Doanh nghiệp đang tìm dịch vụ bảo vệ nhà máy', (string) $fresh->content);
        $this->assertNotNull($repairResult['rewrite_rejected_reason']);

        // 2. Chặn đăng qua gate no_ai_conversational_text
        $gateEval = app(PublishContentGateService::class)->evaluate($fresh, requireSystemApproval: false);
        $this->assertFalse($gateEval['passed']);
        $aiChatCheck = collect($gateEval['checks'])->firstWhere('key', 'no_ai_conversational_text');
        $this->assertFalse($aiChatCheck['passed']);

        // 3. Nếu bài đã lỡ bị lưu lời hội thoại AI vào content (như bài 25 hiện tại), gate cũng phát hiện & chặn ngay
        $corruptedArticle = $this->makeArticle(['content' => $conversationalReply]);
        $corruptedEval = app(PublishContentGateService::class)->evaluate($corruptedArticle, requireSystemApproval: false);
        $corruptedAiCheck = collect($corruptedEval['checks'])->firstWhere('key', 'no_ai_conversational_text');
        $this->assertFalse($corruptedAiCheck['passed']);
        $this->assertNotEmpty($corruptedAiCheck['details']);
    }

    public function test_faq_without_answer_is_blocked_in_gate_and_quality_report(): void
    {
        // Mô phỏng đúng đoạn FAQ bị cắt cụt ở cuối bài viết id 25
        $brokenFaqHtml = '<p>Nội dung dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương, cần khảo sát thực tế để báo giá.</p>'
            .'<h2>Câu hỏi thường gặp</h2>'
            .'<h3>Doanh nghiệp mất bao lâu để triển khai?</h3><p>Triển khai trong 24 đến 48 giờ đối với mục tiêu tiêu chuẩn.</p>'
            .'<h3>Nếu nhân viên bảo vệ không đáp ứng yêu cầu công việc, doanh nghiệp có quyền yêu cầu thay đổi không?</h3><p';

        $article = $this->makeArticle([
            'content' => $brokenFaqHtml,
            'faqs' => [
                ['question' => 'Triển khai mất bao lâu?', 'answer' => 'Triển khai trong 24-48 giờ.'],
            ],
        ]);

        $gateEval = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $faqGate = collect($gateEval['checks'])->firstWhere('key', 'faq_answers_complete');
        $this->assertFalse($faqGate['passed']);
        $this->assertStringContainsString('Nếu nhân viên bảo vệ không đáp ứng yêu cầu công việc', $faqGate['message']);

        $report = app(ArticleQualityReportService::class)->generate($article);
        $faqQualityCheck = collect($report->checks)->firstWhere('key', 'faq_exists');
        $this->assertFalse($faqQualityCheck['passed']);

        // JSON FAQ có câu hỏi nhưng answer rỗng -> cũng chặn
        $emptyJsonFaqArticle = $this->makeArticle([
            'content' => '<p>Nội dung dịch vụ bảo vệ nhà máy tại các khu công nghiệp Bình Dương, cần khảo sát thực tế.</p>',
            'faqs' => [
                ['question' => 'Có hợp đồng ngắn hạn không?', 'answer' => ''],
            ],
        ]);
        $jsonFaqEval = app(PublishContentGateService::class)->evaluate($emptyJsonFaqArticle, requireSystemApproval: false);
        $this->assertFalse(collect($jsonFaqEval['checks'])->firstWhere('key', 'faq_answers_complete')['passed']);
    }

    public function test_references_section_blocks_competitors_and_keeps_only_actually_used_sources(): void
    {
        $article = $this->makeArticle([
            'content' => '<p>Theo quy định pháp luật tại conganthanhhoa.gov.vn, đơn vị kinh doanh dịch vụ bảo vệ cần có giấy chứng nhận đủ điều kiện về an ninh, trật tự.</p>'
                .'<h2>Nguồn tham khảo</h2>'
                .'<ul>'
                .'<li><a href="https://conganthanhhoa.gov.vn/trach-nhiem.html">conganthanhhoa.gov.vn</a></li>'
                .'<li><a href="https://phapluat.gov.vn/legal-documents/169737">phapluat.gov.vn</a></li>'
                .'<li><a href="https://baovevietthienlong.com.vn/bao-ve-kcn">baovevietthienlong.com.vn</a></li>'
                .'<li><a href="https://gfcsecurity.vn/bao-ve-kcn">gfcsecurity.vn</a></li>'
                .'</ul>',
        ]);

        $serpResult = SerpResult::create([
            'tenant_id' => $this->tenant->id,
            'keyword_id' => $article->keyword_id,
            'position' => 1,
            'title' => 'Bảo vệ Việt Thiên Long',
            'url' => 'https://baovevietthienlong.com.vn/bao-ve-kcn',
            'domain' => 'baovevietthienlong.com.vn',
        ]);

        CompetitorAnalysis::create([
            'tenant_id' => $this->tenant->id,
            'keyword_id' => $article->keyword_id,
            'serp_result_id' => $serpResult->id,
            'url' => 'https://baovevietthienlong.com.vn/bao-ve-kcn',
            'title' => 'Bảo vệ Việt Thiên Long',
        ]);

        ArticleFact::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'claim_text' => 'Đơn vị kinh doanh dịch vụ bảo vệ cần giấy chứng nhận đủ điều kiện an ninh trật tự.',
            'quote_text' => 'Đơn vị kinh doanh dịch vụ bảo vệ cần giấy chứng nhận đủ điều kiện an ninh trật tự.',
            'source_url' => 'https://conganthanhhoa.gov.vn/trach-nhiem.html',
            'source_domain' => 'conganthanhhoa.gov.vn',
            'source_title' => 'conganthanhhoa.gov.vn',
            'source_origin' => ArticleFact::ORIGIN_GEMINI_SEARCH,
            'verification_status' => ArticleFact::STATUS_VERIFIED,
        ]);

        ArticleFact::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'claim_text' => 'Căn cứ Luật Bảo vệ môi trường ngày 17 tháng 11 năm 2020.',
            'quote_text' => 'Căn cứ Luật Bảo vệ môi trường ngày 17 tháng 11 năm 2020.',
            'source_url' => 'https://phapluat.gov.vn/legal-documents/169737',
            'source_domain' => 'phapluat.gov.vn',
            'source_title' => 'phapluat.gov.vn',
            'source_origin' => ArticleFact::ORIGIN_GEMINI_SEARCH,
            'verification_status' => ArticleFact::STATUS_VERIFIED,
        ]);

        ArticleFact::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'claim_text' => 'Dịch vụ bảo vệ khu công nghiệp 24/7 tại Bình Dương.',
            'quote_text' => 'Dịch vụ bảo vệ khu công nghiệp 24/7 tại Bình Dương.',
            'source_url' => 'https://gfcsecurity.vn/bao-ve-kcn',
            'source_domain' => 'gfcsecurity.vn',
            'source_title' => 'GFC Security',
            'source_origin' => ArticleFact::ORIGIN_SERP,
            'verification_status' => ArticleFact::STATUS_VERIFIED,
        ]);

        // 1. Gate chặn cả đối thủ lẫn nguồn .gov.vn không dùng trong bài
        $gateBefore = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $refCheckBefore = collect($gateBefore['checks'])->firstWhere('key', 'references_clean_and_used');
        $this->assertFalse($refCheckBefore['passed']);
        $this->assertStringContainsString('baovevietthienlong.com.vn', $refCheckBefore['message']);
        $this->assertStringContainsString('gfcsecurity.vn', $refCheckBefore['message']);
        $this->assertStringContainsString('phapluat.gov.vn', $refCheckBefore['message']);

        // 2. appendOrRefreshReferenceSection dọn sạch đối thủ & nguồn không dùng, CHỈ giữ conganthanhhoa.gov.vn
        $refreshed = app(ArticleFactVerificationService::class)->appendOrRefreshReferenceSection((string) $article->content, $article);
        $this->assertStringContainsString('conganthanhhoa.gov.vn', $refreshed);
        $this->assertStringNotContainsString('baovevietthienlong.com.vn', $refreshed);
        $this->assertStringNotContainsString('gfcsecurity.vn', $refreshed);
        $this->assertStringNotContainsString('phapluat.gov.vn', $refreshed);

        $article->update(['content' => $refreshed]);
        $gateAfter = app(PublishContentGateService::class)->evaluate($article->fresh(), requireSystemApproval: false);
        $refCheckAfter = collect($gateAfter['checks'])->firstWhere('key', 'references_clean_and_used');
        $this->assertTrue($refCheckAfter['passed'], $refCheckAfter['message'] ?? '');
    }

    public function test_brand_library_images_use_valid_media_source_type_enum_value(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp', 'fake-webp-bytes');

        $article = $this->makeArticle([
            'content' => '<p>Mở bài bảo vệ nhà máy.</p><h2>Giải pháp PCCC</h2><p>Chi tiết triển khai tại khu công nghiệp.</p>',
        ]);

        $service = app(GeminiImageGenerationService::class);
        $created = $service->ensureInlineImages($article, attachToContent: true);

        $this->assertGreaterThanOrEqual(1, $created);
        $asset = MediaAsset::where('article_id', $article->id)->first();
        $this->assertNotNull($asset);
        // Phải dùng enum hợp lệ trong DB (`uploaded`), KHÔNG dùng 'brand_library' gây lỗi MySQL Data truncated 1265
        $this->assertSame(MediaSourceType::UPLOADED, $asset->source_type);
        $this->assertSame('brand_library', data_get($asset->metadata, 'provider'));
        $this->assertStringContainsString('<img', (string) $article->fresh()->content);
    }
}
