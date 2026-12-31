<?php

namespace Tests\Feature;

use App\DTOs\AIResponseDTO;
use App\Enums\AIProvider;
use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Media\GeminiImageGenerationService;
use App\Services\Memory\WorkspaceKnowledgeMemoryService;
use App\Services\Quality\ArticleFactVerificationService;
use App\Services\Quality\ArticleGateAutoRepairService;
use App\Services\Quality\ContentCoherenceValidator;
use App\Services\Quality\PublishContentGateService;
use App\Services\SEO\InternalLinkingEngine;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class Article29StrictRulesAndMediaMixTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Workspace $workspace;

    protected User $user;

    protected Website $website;

    protected BrandKnowledgeBase $brand;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);

        $this->tenant = Tenant::create([
            'name' => 'An Thien Long Tenant',
            'slug' => 'an-thien-long-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
        ]);

        $this->workspace = Workspace::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'An Thien Long WS',
            'slug' => 'an-thien-long-ws',
            'owner_id' => $this->user->id,
        ]);

        BelongsToTenant::setExecutionContext($this->tenant->id);
        BelongsToWorkspace::setExecutionContext($this->workspace->id);

        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Công Ty TNHH Tập Đoàn An Ninh An Thiên Long',
            'domain' => 'www.anninhanthienlong.com',
            'url' => 'https://www.anninhanthienlong.com',
            'niche' => 'Dịch vụ bảo vệ chuyên nghiệp',
            'language' => 'vi',
            'status' => 'active',
        ]);

        $this->brand = BrandKnowledgeBase::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'An Ninh An Thiên Long',
            'is_default' => true,
            'business_profile' => [
                'primary_industry' => 'Dịch vụ bảo vệ chuyên nghiệp',
                'pricing_info' => 'Bảo vệ chung cư 1 vị trí 24/7: 16.500.000 đồng/tháng (chưa VAT). Giá thực tế tùy mục tiêu, cần khảo sát.',
                'brand_media_library' => [
                    [
                        'alt' => 'Nhân viên bảo vệ trực chốt tại mục tiêu kho bãi và tòa nhà lớn',
                        'caption' => 'Trực chốt an ninh chuyên nghiệp',
                        'local_path' => 'media/brand/atl/img-1.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/media/1.jpg',
                    ],
                    [
                        'alt' => 'Đào tạo nhân viên bảo vệ mới chuyên nghiệp',
                        'caption' => 'Đào tạo nghiệp vụ bảo vệ',
                        'local_path' => 'media/brand/atl/img-2.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/media/2.jpg',
                    ],
                    [
                        'alt' => 'Kiểm soát an ninh cổng ra vào tòa nhà',
                        'caption' => 'Kiểm soát ra vào 24/7',
                        'local_path' => 'media/brand/atl/img-3.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/media/3.jpg',
                    ],
                ],
            ],
            'eeat_credentials' => [
                'operating_license' => 'MST: 0318629368',
                'content_reviewer' => 'Hồ Thịnh',
                'verified_claims' => [
                    [
                        'claim' => 'CÔNG TY TNHH TẬP ĐOÀN AN NINH AN THIÊN LONG (MST: 0318629368) đã có Giấy chứng nhận đủ điều kiện về an ninh, trật tự',
                        'evidence' => 'https://www.anninhanthienlong.com/',
                        'verified_by' => 'Hồ Thịnh',
                    ],
                ],
            ],
        ]);
    }

    protected function makeArticle29Style(string $html, array $overrides = []): Article
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'tiêu chí lựa chọn công ty bảo vệ uy tín tại tphcm',
            'status' => 'completed',
        ]);

        return Article::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'user_id' => $this->user->id,
            'keyword_id' => $kw->id,
            'title' => 'Tiêu Chí Lựa Chọn Công Ty Bảo Vệ Uy Tín Tại TPHCM: Đánh Giá Pháp Lý Và Quy Trình Vận Hành 2026',
            'seo_title' => 'Tiêu Chí Chọn Công Ty Bảo Vệ Uy Tín Tại TPHCM 2026',
            'seo_description' => 'Hướng dẫn đánh giá pháp lý, quy trình đào tạo, ca trực và hợp đồng khi lựa chọn công ty bảo vệ tại TPHCM.',
            'focus_keyword' => 'tiêu chí lựa chọn công ty bảo vệ uy tín tại tphcm',
            'slug' => 'tieu-chi-lua-chon-cong-ty-bao-ve-uy-tin-tphcm-test',
            'status' => ArticleStatus::REVIEW,
            'content' => $html,
            'word_count' => app(ArticleContentFormatter::class)->wordCount($html),
        ], $overrides));
    }

    // =========================================================================
    // 1. DỮ KIỆN PHÁP LUẬT: NGUỒN CHÍNH THỨC + VĂN BẢN CÒN HIỆU LỰC + VỐN PHÁP ĐỊNH 2 TỶ (ĐÃ BÃI BỎ)
    // =========================================================================

    public function test_repealed_2_billion_statutory_capital_rule_is_rejected_in_facts_and_blocked_by_gate(): void
    {
        $article = $this->makeArticle29Style(
            '<p>Đánh giá tiêu chuẩn pháp lý là bước quan trọng khi thuê dịch vụ bảo vệ tại TP.HCM.</p>'
            .'<h2>Tiêu chuẩn pháp lý của công ty bảo vệ</h2>'
            .'<p>Theo quy định tại Nghị định về an ninh trật tự, mức vốn pháp định đối với ngành nghề kinh doanh dịch vụ bảo vệ là 2.000.000.000 đồng.</p>'
            .'<h2>Nguồn tham khảo</h2>'
            .'<ul><li><a href="https://chinhphu.vn/default.aspx?pageid=27160&docid=63880">chinhphu.vn</a></li></ul>'
        );

        $verifier = app(ArticleFactVerificationService::class);

        // 1a. Dữ kiện "vốn pháp định 2 tỷ" từ chinhphu.vn docid=63880 (Nghị định 52/2008/NĐ-CP đã bãi bỏ) PHẢI bị loại (rejected)
        $repealedPage = 'Nghị định số 52/2008/NĐ-CP quy định mức vốn pháp định đối với ngành nghề kinh doanh dịch vụ bảo vệ là 2.000.000.000 đồng.';
        $factRepealed = $verifier->verifyAndStoreFact(
            article: $article,
            claimText: 'Mức vốn pháp định đối với ngành nghề kinh doanh dịch vụ bảo vệ là 2.000.000.000 đồng',
            quoteText: 'mức vốn pháp định đối với ngành nghề kinh doanh dịch vụ bảo vệ là 2.000.000.000 đồng',
            sourceUrl: 'https://chinhphu.vn/default.aspx?pageid=27160&docid=63880',
            pageText: $repealedPage,
            sourceTitle: 'chinhphu.vn',
            sourceOrigin: ArticleFact::ORIGIN_GEMINI_SEARCH
        );

        $this->assertSame(ArticleFact::STATUS_REJECTED, $factRepealed->verification_status);
        $this->assertStringContainsString('repealed_or_outdated_legal_rule', (string) $factRepealed->rejection_reason);

        // 1b. Dữ kiện pháp luật từ nguồn KHÔNG chính thức (blog tư nhân) PHẢI bị loại (rejected)
        $unofficialPage = 'Theo Nghị định 96/2016/NĐ-CP, doanh nghiệp bảo vệ phải có Giấy chứng nhận đủ điều kiện về an ninh, trật tự.';
        $factUnofficial = $verifier->verifyAndStoreFact(
            article: $article,
            claimText: 'Theo Nghị định 96/2016/NĐ-CP, doanh nghiệp bảo vệ phải có Giấy chứng nhận đủ điều kiện về an ninh, trật tự.',
            quoteText: 'Theo Nghị định 96/2016/NĐ-CP, doanh nghiệp bảo vệ phải có Giấy chứng nhận đủ điều kiện về an ninh, trật tự.',
            sourceUrl: 'https://blog-baove-abc.com/kien-thuc-phap-ly',
            pageText: $unofficialPage,
            sourceTitle: 'Blog Bảo Vệ ABC',
            sourceOrigin: ArticleFact::ORIGIN_SERP
        );

        $this->assertSame(ArticleFact::STATUS_REJECTED, $factUnofficial->verification_status);
        $this->assertSame('legal_fact_requires_official_source', $factUnofficial->rejection_reason);

        // 1c. Dữ kiện pháp luật từ nguồn chính thức (mps.gov.vn) nhưng KHÔNG nêu số hiệu văn bản cụ thể -> chờ người duyệt (pending_review)
        $missingCitationPage = 'Chứng chỉ nghiệp vụ bảo vệ có thời hạn 05 năm kể từ ngày cấp.';
        $factPending = $verifier->verifyAndStoreFact(
            article: $article,
            claimText: 'Chứng chỉ nghiệp vụ bảo vệ có thời hạn 05 năm kể từ ngày cấp.',
            quoteText: 'Chứng chỉ nghiệp vụ bảo vệ có thời hạn 05 năm kể từ ngày cấp.',
            sourceUrl: 'https://mps.gov.vn/chinh-sach-phap-luat/bai-viet/quy-dinh-moi-1773992973',
            pageText: $missingCitationPage,
            sourceTitle: 'mps.gov.vn',
            sourceOrigin: ArticleFact::ORIGIN_GEMINI_SEARCH
        );

        $this->assertSame(ArticleFact::STATUS_PENDING_REVIEW, $factPending->verification_status);
        $this->assertSame('legal_fact_missing_in_force_document_citation', $factPending->rejection_reason);

        // 1d. Dữ kiện pháp luật từ nguồn chính thức (.gov.vn / chinhphu.vn) VÀ nêu rõ văn bản còn hiệu lực (NĐ 96/2016/NĐ-CP) -> verified
        $validLegalPage = 'Theo Nghị định 96/2016/NĐ-CP, cơ sở kinh doanh dịch vụ bảo vệ phải được cấp Giấy chứng nhận đủ điều kiện về an ninh, trật tự trước khi hoạt động.';
        $factValid = $verifier->verifyAndStoreFact(
            article: $article,
            claimText: 'Theo Nghị định 96/2016/NĐ-CP, cơ sở kinh doanh dịch vụ bảo vệ phải được cấp Giấy chứng nhận đủ điều kiện về an ninh, trật tự trước khi hoạt động.',
            quoteText: 'Theo Nghị định 96/2016/NĐ-CP, cơ sở kinh doanh dịch vụ bảo vệ phải được cấp Giấy chứng nhận đủ điều kiện về an ninh, trật tự trước khi hoạt động.',
            sourceUrl: 'https://vanban.chinhphu.vn/chi-tiet-van-ban?id=96-2016',
            pageText: $validLegalPage,
            sourceTitle: 'Cổng Thông tin điện tử Chính phủ',
            sourceOrigin: ArticleFact::ORIGIN_GEMINI_SEARCH
        );

        $this->assertSame(ArticleFact::STATUS_VERIFIED, $factValid->verification_status);

        // 1e. Publish Gate PHẢI chặn bài viết chứa quy định vốn pháp định 2 tỷ đã bãi bỏ & link docid=63880
        $eval = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $legalGate = collect($eval['checks'])->firstWhere('key', 'legal_facts_official_and_in_force');
        $this->assertNotNull($legalGate);
        $this->assertFalse($legalGate['passed'], 'Publish gate phải chặn quy định vốn pháp định 2 tỷ đã bãi bỏ.');
        $this->assertStringContainsString('bãi bỏ', (string) $legalGate['message']);
    }

    // =========================================================================
    // 2. XÓA MÃ [@Fact...], GATE CHẶN MÃ NỘI BỘ & QUÉT BÀI CŨ
    // =========================================================================

    public function test_internal_fact_markers_are_blocked_by_gate_stripped_by_formatter_and_cleaned_across_old_articles(): void
    {
        $dirtyHtml = '<p>Doanh nghiệp bảo vệ cần có giấy chứng nhận ANTT [@Fact1] và quy trình giao ca rõ ràng [Fact #2].</p>';
        $articleDirty = $this->makeArticle29Style($dirtyHtml);

        $oldArticle = $this->makeArticle29Style(
            '<p>Bài cũ còn sót mã [Fact #7] và [@Fact12] ở cuối câu.</p>',
            ['slug' => 'bai-cu-con-sot-ma']
        );

        // Gate phải chặn bài chứa [@Fact1] / [Fact #2]
        $eval = app(PublishContentGateService::class)->evaluate($articleDirty, requireSystemApproval: false);
        $markerGate = collect($eval['checks'])->firstWhere('key', 'no_internal_markers');
        $this->assertNotNull($markerGate);
        $this->assertFalse($markerGate['passed']);
        $this->assertContains('[@Fact1]', $markerGate['details']);
        $this->assertContains('[Fact #2]', $markerGate['details']);

        // ArticleContentFormatter::normalize() phải tự động xóa sạch mã nội bộ
        $normalized = app(ArticleContentFormatter::class)->normalize($dirtyHtml);
        $this->assertStringNotContainsString('[@Fact1]', $normalized);
        $this->assertStringNotContainsString('[Fact #2]', $normalized);
        $this->assertStringContainsString('giấy chứng nhận ANTT và quy trình giao ca rõ ràng.', $normalized);

        // Artisan command quét bài cũ phải dọn sạch cả 2 bài
        $this->artisan('articles:strip-internal-markers')
            ->assertExitCode(0);

        $articleDirty->refresh();
        $oldArticle->refresh();

        $this->assertEmpty(ArticleContentFormatter::detectInternalMarkers((string) $articleDirty->content));
        $this->assertEmpty(ArticleContentFormatter::detectInternalMarkers((string) $oldArticle->content));

        $evalAfter = app(PublishContentGateService::class)->evaluate($articleDirty, requireSystemApproval: false);
        $markerGateAfter = collect($evalAfter['checks'])->firstWhere('key', 'no_internal_markers');
        $this->assertTrue($markerGateAfter['passed']);
    }

    // =========================================================================
    // 3. CHẶN KHẲNG ĐỊNH TẦN SUẤT KHÔNG CÓ NGUỒN ("nhiều vụ", "nhiều nhất")
    // =========================================================================

    public function test_unsourced_frequency_claims_are_blocked_and_never_mechanically_word_swapped(): void
    {
        $originalHtml = '<p>Mất tài sản trong ca trực, nhân viên bỏ chốt giữa đêm — đó là các tình huống lặp lại nhiều nhất khi chọn sai nhà thầu.</p>'
            .'<h2>Quy trình giao ca trực chốt</h2>'
            .'<p>Thực tế ghi nhận nhiều vụ mất tài sản xảy ra đúng vào khoảng giao ca lỏng lẻo giữa hai ca trực.</p>';

        $article = $this->makeArticle29Style($originalHtml);

        $eval = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $freqGate = collect($eval['checks'])->firstWhere('key', 'no_unsourced_frequency_claims');
        $this->assertNotNull($freqGate);
        $this->assertFalse($freqGate['passed']);
        $this->assertCount(2, $freqGate['details']);

        // 1. Khi không gọi AI (allowAiRewrite: false): TUYỆT ĐỐI KHÔNG đổi từ cơ học "nhiều vụ" -> "một số sự cố"; giữ nguyên bản cũ và VẪN CHẶN ĐĂNG!
        $detResult = app(ArticleGateAutoRepairService::class)->repair($article, $this->brand, allowAiRewrite: false);
        $article->refresh();

        $this->assertStringNotContainsString('một số sự cố', (string) $article->content);
        $this->assertFalse($detResult['auto_repairable_passed']);
        $this->assertContains('no_unsourced_frequency_claims', $detResult['final_failed_gates']);

        // 2. Nếu AI cố lách chỉ bằng cách đổi "nhiều vụ" -> "một số sự cố": hệ thống PHẢI TỪ CHỐI bản sửa, giữ bản cũ và chặn đăng!
        $lazySwapJson = json_encode([
            'status' => 'repaired',
            'html' => '<p>Mất tài sản trong ca trực và nhân viên bỏ chốt là rủi ro vận hành đáng lưu ý.</p>'
                .'<h2>Quy trình giao ca trực chốt</h2>'
                .'<p>Thực tế ghi nhận một số sự cố mất tài sản xảy ra đúng vào khoảng giao ca lỏng lẻo giữa hai ca trực.</p>',
            'changes' => ['Đổi nhiều vụ thành một số sự cố'],
        ], JSON_UNESCAPED_UNICODE);

        $mockLazyAi = Mockery::mock(AIProviderService::class);
        $mockLazyAi->shouldReceive('complete')->once()->andReturn(new AIResponseDTO(
            content: (string) $lazySwapJson,
            provider: AIProvider::ANTHROPIC,
            model: 'claude-sonnet-4-6',
            promptTokens: 500,
            completionTokens: 200,
            totalTokens: 700,
            latencyMs: 200,
            rawResponse: [],
        ));
        $this->app->instance(AIProviderService::class, $mockLazyAi);

        $lazyOutcome = app(ArticleGateAutoRepairService::class)->repair($article->fresh(), $this->brand, allowAiRewrite: true);
        $this->assertNotNull($lazyOutcome['rewrite_rejected_reason']);
        $this->assertStringContainsString('đổi từ cơ học', (string) $lazyOutcome['rewrite_rejected_reason']);
        $this->assertStringNotContainsString('một số sự cố', (string) $article->fresh()->content);
    }

    public function test_post_repair_coherence_rejects_broken_sequence_canned_table_and_dangling_reference_across_industries(): void
    {
        $validator = app(ContentCoherenceValidator::class);

        // 1. Kiểm tra bộ lọc đa ngành phát hiện đủ 3 lỗi: mất "Thứ nhất", bảng có "Theo hướng dẫn của bác sĩ", câu mở đầu "Quy định này..." & "Đây là căn cứ..."
        $brokenHtml = '<h2>Tiêu chuẩn pháp lý</h2>'
            .'<h3>Vốn pháp định và năng lực tài chính</h3>'
            .'<p>Quy định này không phải thủ tục hình thức: vốn pháp định phản ánh năng lực tài chính tối thiểu.</p>'
            .'<h3>Chương trình huấn luyện nghiệp vụ</h3>'
            .'<p>Đào tạo bao gồm pháp luật, PCCC, giao tiếp và sơ cứu.</p>'
            .'<p>Đây là căn cứ để khách hàng yêu cầu xuất trình chứng chỉ còn hiệu lực.</p>'
            .'<h2>Bảng tổng hợp tiêu chí</h2>'
            .'<table><thead><tr><th>Tiêu chí</th><th>Yêu cầu</th></tr></thead>'
            .'<tbody><tr><td>Chứng chỉ nghiệp vụ</td><td>Theo hướng dẫn của bác sĩ</td></tr></tbody></table>'
            .'<h2>Kinh nghiệm kiểm tra thực tế</h2>'
            .'<p>Ban quản lý nên thực hiện ba bước kiểm tra cơ bản. Thứ hai, xem mẫu sổ giao ca. Thứ ba, đọc kỹ điều khoản hợp đồng.</p>';

        $check = $validator->analyze($brokenHtml, 'other');
        $this->assertFalse($check['passed']);
        $joined = implode("\n", $check['issues']);
        $this->assertStringContainsString('Thứ nhất', $joined);
        $this->assertStringContainsString('Theo hướng dẫn của bác sĩ', $joined);
        $this->assertStringContainsString('Quy định này', $joined);
        $this->assertStringContainsString('Đây là căn cứ', $joined);

        // 2. Xác minh auto-repair xóa trọn mục <h3> quy định bãi bỏ (bỏ cả tiêu đề) & xóa trọn dòng bảng <tr> lỗi (KHÔNG chèn "Theo hướng dẫn của bác sĩ")
        $articleWithRepealedAndBadRow = $this->makeArticle29Style(
            '<h2>Tiêu chuẩn pháp lý</h2>'
            .'<p>Doanh nghiệp bảo vệ cần có Giấy chứng nhận đủ điều kiện về an ninh, trật tự còn hiệu lực.</p>'
            .'<h3>Vốn pháp định và năng lực tài chính</h3>'
            .'<p>Theo quy định tại Nghị định về an ninh trật tự, mức vốn pháp định đối với ngành nghề kinh doanh dịch vụ bảo vệ là 2.000.000.000 đồng.</p>'
            .'<p>Quy định này không phải thủ tục hình thức mà phản ánh năng lực tài chính.</p>'
            .'<h2>Bảng tiêu chí đánh giá</h2>'
            .'<table><thead><tr><th>Tiêu chí</th><th>Yêu cầu</th></tr></thead><tbody>'
            .'<tr><td>Giấy phép</td><td>Giấy chứng nhận đủ điều kiện về an ninh, trật tự</td></tr>'
            .'<tr><td>Chứng chỉ nghiệp vụ</td><td>Còn hiệu lực trong vòng 05 năm kể từ ngày cấp</td></tr>'
            .'</tbody></table>'
        );

        app(ArticleGateAutoRepairService::class)->repair($articleWithRepealedAndBadRow, $this->brand, allowAiRewrite: false);
        $repaired = (string) $articleWithRepealedAndBadRow->fresh()->content;

        // Phải bỏ trọn cả tiêu đề <h3>Vốn pháp định...</h3> lẫn nội dung, và bỏ trọn dòng bảng 05 năm (KHÔNG chứa "Theo hướng dẫn của bác sĩ")
        $this->assertStringNotContainsString('Vốn pháp định', $repaired);
        $this->assertStringNotContainsString('Quy định này', $repaired);
        $this->assertStringNotContainsString('Theo hướng dẫn của bác sĩ', $repaired);
        $this->assertStringNotContainsString('05 năm', $repaired);
        $this->assertStringContainsString('Giấy chứng nhận đủ điều kiện về an ninh, trật tự', $repaired);
        $this->assertTrue($validator->analyze($repaired, 'other')['passed']);

        // 3. Nếu AI trả về bản sửa bị đứt số thứ tự ("ba bước" mất "Thứ nhất") -> TỪ CHỐI bản sửa, GIỮ BẢN CŨ và CHẶN ĐĂNG!
        $articleNeedsRewrite = $this->makeArticle29Style(
            '<h2>Kinh nghiệm kiểm tra</h2>'
            .'<p>Nhiều vụ mất tài sản xảy ra khi chọn sai nhà thầu.</p>'
        );
        $originalSnapshot = (string) $articleNeedsRewrite->content;

        $incoherentAiJson = json_encode([
            'status' => 'repaired',
            'html' => '<h2>Kinh nghiệm kiểm tra</h2>'
                .'<p>Cần thực hiện ba bước kiểm tra trước khi ký. Thứ hai, xem sổ giao ca. Thứ ba, kiểm tra hợp đồng.</p>',
            'changes' => ['Viết lại mục kiểm tra'],
        ], JSON_UNESCAPED_UNICODE);

        $mockBadAi = Mockery::mock(AIProviderService::class);
        $mockBadAi->shouldReceive('complete')->once()->andReturn(new AIResponseDTO(
            content: (string) $incoherentAiJson,
            provider: AIProvider::ANTHROPIC,
            model: 'claude-sonnet-4-6',
            promptTokens: 500,
            completionTokens: 200,
            totalTokens: 700,
            latencyMs: 200,
            rawResponse: [],
        ));
        $this->app->instance(AIProviderService::class, $mockBadAi);

        $outcome = app(ArticleGateAutoRepairService::class)->repair($articleNeedsRewrite, $this->brand, allowAiRewrite: true);
        $this->assertNotNull($outcome['rewrite_rejected_reason']);
        $this->assertSame($originalSnapshot, (string) $articleNeedsRewrite->fresh()->content, 'Không đạt kiểm tra toàn vẹn thì PHẢI giữ nguyên bản cũ.');
        $this->assertFalse($outcome['gate_result']['passed'], 'Không đạt kiểm tra toàn vẹn thì PHẢI chặn đăng.');
    }

    // =========================================================================
    // 4. MỘT Ý CHỈ VIẾT MỘT LẦN & GIỚI HẠN ĐỘ DÀI THEO ĐỘ DÀI MỤC TIÊU
    // =========================================================================

    public function test_redundant_repetition_and_word_count_over_target_are_blocked(): void
    {
        // 4a. Lặp ý ngay trong cùng 1 mục H2 và giữa 2 mục H2 khác nhau -> phải chặn
        $repetitiveHtml = '<p>Tóm tắt mở bài về tiêu chí chọn công ty bảo vệ uy tín.</p>'
            .'<h2>Tiêu chuẩn pháp lý của đơn vị bảo vệ</h2>'
            .'<p>Doanh nghiệp cần yêu cầu bản sao Giấy chứng nhận đủ điều kiện về an ninh trật tự và mã số thuế để xác minh tư cách pháp nhân.</p>'
            .'<h2>Kinh nghiệm kiểm tra trước khi ký hợp đồng</h2>'
            .'<p>Thứ nhất, yêu cầu bản sao Giấy chứng nhận đủ điều kiện về an ninh trật tự và mã số thuế để xác minh tính pháp nhân.</p>';

        $repArticle = $this->makeArticle29Style($repetitiveHtml);
        $repEval = app(PublishContentGateService::class)->evaluate($repArticle, requireSystemApproval: false);
        $repGate = collect($repEval['checks'])->firstWhere('key', 'no_redundant_repetition');
        $this->assertFalse($repGate['passed']);

        // 4b. Độ dài vượt trần mục tiêu (target = 1000 -> cho phép 850..1050; bài 1200 từ -> CHẶN)
        $longBody = '<p>'.implode(' ', array_fill(0, 1200, 'baove')).'</p>';
        $tooLongArticle = $this->makeArticle29Style($longBody, [
            'outline' => ['content_brief' => ['target_word_count' => 1000]],
        ]);
        $longEval = app(PublishContentGateService::class)->evaluate($tooLongArticle, requireSystemApproval: false);
        $lenGate = collect($longEval['checks'])->firstWhere('key', 'word_count_within_target');
        $this->assertFalse($lenGate['passed']);
        $this->assertStringContainsString('quá dài', (string) $lenGate['message']);

        // 4c. Độ dài nằm trong giới hạn mục tiêu (950 từ trên target 1000 -> ĐẠT)
        $goodBody = '<p>'.implode(' ', array_fill(0, 950, 'baove')).'</p>';
        $goodArticle = $this->makeArticle29Style($goodBody, [
            'outline' => ['content_brief' => ['target_word_count' => 1000]],
        ]);
        $goodEval = app(PublishContentGateService::class)->evaluate($goodArticle, requireSystemApproval: false);
        $goodLenGate = collect($goodEval['checks'])->firstWhere('key', 'word_count_within_target');
        $this->assertTrue($goodLenGate['passed'], $goodLenGate['message'] ?? '');
    }

    // =========================================================================
    // 5. INTERNAL LINK CHỈ TRỎ BÀI ĐÃ ĐĂNG (PUBLISHED ONLY)
    // =========================================================================

    public function test_internal_links_only_target_published_articles_and_gate_blocks_unpublished_links(): void
    {
        $unpublishedReviewArticle = $this->makeArticle29Style('<p>Bài đang chờ review.</p>', [
            'title' => 'Dịch Vụ Bảo Vệ Uy Tín Tại Thành Phố Hồ Chí Minh',
            'focus_keyword' => 'dịch vụ bảo vệ uy tín tại thành phố hồ chí minh',
            'slug' => 'dich-vu-bao-ve-uy-tin-tai-thanh-pho-ho-chi-minh-t9dHR',
            'status' => ArticleStatus::REVIEW,
            'wordpress_post_url' => null,
            'canonical_url' => null,
        ]);

        $publishedArticle = $this->makeArticle29Style('<p>Bài đã đăng chính thức.</p>', [
            'title' => 'Quy Trình Trực Chốt Bảo Vệ Tòa Nhà Tại TP.HCM',
            'focus_keyword' => 'quy trình trực chốt bảo vệ tòa nhà',
            'slug' => 'quy-trinh-truc-chot-bao-ve-toa-nha-tphcm',
            'status' => ArticleStatus::PUBLISHED,
            'wordpress_post_url' => 'https://www.anninhanthienlong.com/quy-trinh-truc-chot-bao-ve-toa-nha-tphcm',
        ]);

        $article29 = $this->makeArticle29Style(
            '<p>Tham khảo thêm <a href="https://www.anninhanthienlong.com/dich-vu-bao-ve-uy-tin-tai-thanh-pho-ho-chi-minh-t9dHR">dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh</a> và <a href="https://www.anninhanthienlong.com/quy-trinh-truc-chot-bao-ve-toa-nha-tphcm">quy trình trực chốt bảo vệ tòa nhà</a>.</p>'
        );

        // 5a. WorkspaceKnowledgeMemoryService CHỈ trả về bài published, KHÔNG trả bài review (#24)
        $related = app(WorkspaceKnowledgeMemoryService::class)->findRelatedArticlesForInternalLinks($article29, 5);
        $relatedIds = array_column($related, 'article_id');
        $this->assertContains($publishedArticle->id, $relatedIds);
        $this->assertNotContains($unpublishedReviewArticle->id, $relatedIds);

        // 5b. InternalLinkingEngine::scanArticle() & applySuggestion() từ chối bài chưa published
        $engine = app(InternalLinkingEngine::class);
        $suggestions = $engine->scanArticle($article29);
        $targetIds = array_map(fn ($s) => $s->target_article_id, $suggestions);
        $this->assertNotContains($unpublishedReviewArticle->id, $targetIds);

        $badSuggestion = InternalLinkSuggestion::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'source_article_id' => $article29->id,
            'target_article_id' => $unpublishedReviewArticle->id,
            'suggested_anchor_text' => 'dịch vụ bảo vệ uy tín',
            'status' => 'pending',
        ]);
        $this->assertFalse($engine->applySuggestion($badSuggestion));

        // 5c. Publish Gate chặn link trỏ bài review (#24) nhưng vẫn giữ link trỏ bài published
        $eval = app(PublishContentGateService::class)->evaluate($article29, requireSystemApproval: false);
        $linkGate = collect($eval['checks'])->firstWhere('key', 'internal_links_published_only');
        $this->assertNotNull($linkGate);
        $this->assertFalse($linkGate['passed']);
        $this->assertStringContainsString('t9dHR', (string) $linkGate['message']);

        // Auto-repair gỡ thẻ <a> chết nhưng giữ nguyên anchor text và giữ nguyên link bài đã đăng
        app(ArticleGateAutoRepairService::class)->repair($article29, $this->brand, allowAiRewrite: false);
        $article29->refresh();
        $this->assertStringNotContainsString('dich-vu-bao-ve-uy-tin-tai-thanh-pho-ho-chi-minh-t9dHR', (string) $article29->content);
        $this->assertStringContainsString('dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh', (string) $article29->content);
        $this->assertStringContainsString('https://www.anninhanthienlong.com/quy-trinh-truc-chot-bao-ve-toa-nha-tphcm', (string) $article29->content);

        $evalAfter = app(PublishContentGateService::class)->evaluate($article29, requireSystemApproval: false);
        $linkGateAfter = collect($evalAfter['checks'])->firstWhere('key', 'internal_links_published_only');
        $this->assertTrue($linkGateAfter['passed']);
    }

    // =========================================================================
    // 6. SMART MIX ẢNH (BRAND LIBRARY + UNSPLASH) & CHỐNG SPAM LẶP ẢNH KHO
    // =========================================================================

    public function test_smart_mix_blends_brand_library_and_unsplash_and_rotates_brand_images(): void
    {
        Queue::fake();
        Storage::fake('public');
        Storage::disk('public')->put('media/brand/atl/img-1.webp', 'fake-1');
        Storage::disk('public')->put('media/brand/atl/img-2.webp', 'fake-2');
        Storage::disk('public')->put('media/brand/atl/img-3.webp', 'fake-3');

        config()->set('ai.image_generation.stock.enabled', true);
        config()->set('ai.image_generation.stock.unsplash_access_key', 'test-unsplash-key');
        config()->set('ai.image_generation.stock.pexels_api_key', '');

        Http::fake([
            'https://api.unsplash.com/search/photos*' => Http::response([
                'results' => [
                    [
                        'urls' => ['regular' => 'https://images.unsplash.com/photo-sec-1?w=1200'],
                        'alt_description' => 'security guard officer monitoring office building entrance',
                        'description' => 'security officer patrol building',
                        'user' => ['name' => 'Photographer One', 'links' => ['html' => 'https://unsplash.com/@p1']],
                        'tags' => [['title' => 'security'], ['title' => 'building']],
                    ],
                    [
                        'urls' => ['regular' => 'https://images.unsplash.com/photo-sec-2?w=1200'],
                        'alt_description' => 'corporate building security guard lobby control',
                        'description' => 'building security guard officer',
                        'user' => ['name' => 'Photographer Two', 'links' => ['html' => 'https://unsplash.com/@p2']],
                        'tags' => [['title' => 'security'], ['title' => 'guard']],
                    ],
                    [
                        'urls' => ['regular' => 'https://images.unsplash.com/photo-sec-3?w=1200'],
                        'alt_description' => 'security officer patrolling commercial building',
                        'description' => 'commercial security building',
                        'user' => ['name' => 'Photographer Three', 'links' => ['html' => 'https://unsplash.com/@p3']],
                        'tags' => [['title' => 'security'], ['title' => 'officer']],
                    ],
                ],
            ], 200),
            '*' => Http::response(['results' => []], 200),
        ]);

        $article1 = $this->makeArticle29Style(
            '<p>Mở bài.</p><h2>Mục 1</h2><p>Đoạn 1.</p><h2>Mục 2</h2><p>Đoạn 2.</p><h2>Mục 3</h2><p>Đoạn 3.</p>',
            ['media_plan' => ['inline_image_count' => 3, 'image_source_strategy' => 'stock']]
        );

        $svc = app(GeminiImageGenerationService::class);
        $created1 = $svc->ensureInlineImages($article1, attachToContent: true);

        $this->assertSame(3, $created1);
        $assets1 = MediaAsset::where('article_id', $article1->id)->get();
        $providers1 = $assets1->map(fn ($m) => data_get($m->metadata, 'provider'))->countBy()->all();

        // Với kho nhỏ (3 ảnh <= 12) & cần 3 ảnh -> Smart Mix: 1 ảnh brand_library + 2 ảnh unsplash
        $this->assertSame(1, $providers1['brand_library'] ?? 0);
        $this->assertSame(2, $providers1['unsplash'] ?? 0);

        $firstBrandPath = $assets1->first(fn ($m) => data_get($m->metadata, 'provider') === 'brand_library')->local_path;

        // Bài thứ 2 cùng website -> xoay vòng chọn ảnh brand khác (không spam lặp lại đúng ảnh bài 1)
        // và ưu tiên ảnh Unsplash chưa dùng ở bài 1!
        $article2 = $this->makeArticle29Style(
            '<p>Mở bài 2.</p><h2>Mục 1</h2><p>Đoạn 1.</p><h2>Mục 2</h2><p>Đoạn 2.</p><h2>Mục 3</h2><p>Đoạn 3.</p>',
            [
                'slug' => 'bai-bao-ve-so-2',
                'media_plan' => ['inline_image_count' => 3, 'image_source_strategy' => 'stock'],
            ]
        );

        $created2 = $svc->ensureInlineImages($article2, attachToContent: true);
        $this->assertSame(3, $created2);

        $assets2 = MediaAsset::where('article_id', $article2->id)->get();
        $secondBrandPath = $assets2->first(fn ($m) => data_get($m->metadata, 'provider') === 'brand_library')->local_path;
        $this->assertNotSame($firstBrandPath, $secondBrandPath, 'Bài 2 phải xoay vòng sang ảnh kho thương hiệu khác để tránh spam.');

        $article2UnsplashUrls = $assets2
            ->filter(fn ($m) => data_get($m->metadata, 'provider') === 'unsplash')
            ->pluck('source_url')
            ->all();
        $hasPhotoSec3 = collect($article2UnsplashUrls)->contains(fn (string $u) => str_contains($u, 'photo-sec-3'));
        $this->assertTrue($hasPhotoSec3, 'Bài 2 phải ưu tiên URL Unsplash chưa dùng ở bài 1.');
    }

    public function test_stock_relevance_filter_rejects_offtopic_photos_and_pillar_article_gets_dynamic_h2_image_count(): void
    {
        $stockSvc = app(\App\Services\Media\StockImageSearchService::class);

        // Chặn ảnh dắt chó đi ngoài đường, ảnh ô tô đậu trước tòa nhà ban đêm, ảnh ghế trống
        $this->assertFalse($stockSvc->isRelevantAndLicensed([
            'url' => 'https://images.unsplash.com/photo-dog',
            'title' => 'A security guard and a dog on a sidewalk in front of a building',
            'alt' => 'A security guard and a dog on a sidewalk in front of a building',
            'provider' => 'unsplash',
            'license' => 'unsplash',
        ], 'security guard officer building'));

        $this->assertFalse($stockSvc->isRelevantAndLicensed([
            'url' => 'https://images.unsplash.com/photo-car',
            'title' => 'a car parked in front of a building at night',
            'alt' => 'a car parked in front of a building at night',
            'provider' => 'unsplash',
            'license' => 'unsplash',
        ], 'security guard officer building'));

        $this->assertFalse($stockSvc->isRelevantAndLicensed([
            'url' => 'https://images.unsplash.com/photo-chairs',
            'title' => 'five black rolling chairs front of desk',
            'alt' => 'five black rolling chairs front of desk',
            'provider' => 'unsplash',
            'license' => 'unsplash',
        ], 'business contract document legal review'));

        // Chấp nhận ảnh thực sự khớp ngữ cảnh H2
        $this->assertTrue($stockSvc->isRelevantAndLicensed([
            'url' => 'https://images.unsplash.com/photo-signing',
            'title' => 'Two businessmen shaking hands at a signing ceremony event',
            'alt' => 'Two businessmen shaking hands at a signing ceremony event',
            'provider' => 'unsplash',
            'license' => 'unsplash',
        ], 'business contract signing handshake agreement'));

        // Kiểm tra bài Pillar 3.000 từ có 8 H2 tự động tính ra 6 ảnh (không bị kẹt ở mặc định 3 ảnh)
        $h2Html = '<p>Mở bài.</p>';
        for ($i = 1; $i <= 8; $i++) {
            $h2Html .= "<h2>Mục nội dung số {$i}</h2><p>".implode(' ', array_fill(0, 380, 'noidung')).'</p>';
        }
        $pillarArticle = $this->makeArticle29Style($h2Html, ['word_count' => 3050, 'media_plan' => []]);

        $imgSvc = app(GeminiImageGenerationService::class);
        $ref = new \ReflectionMethod($imgSvc, 'targetImageCount');
        $ref->setAccessible(true);
        $dynamicCount = $ref->invoke($imgSvc, $pillarArticle);

        $this->assertSame(6, $dynamicCount, 'Bài Pillar ~3.050 từ với 8 H2 phải tự động nhận 6 ảnh inline.');

        // Kiểm tra truy vấn tiếng Anh riêng theo từng tiêu đề H2
        $queriesContract = $imgSvc->buildStockQueriesForHeading('Kinh nghiệm kiểm tra thực tế trước khi ký hợp đồng', $pillarArticle);
        $this->assertStringContainsString('contract signing', $queriesContract[0]);

        $queriesTraining = $imgSvc->buildStockQueriesForHeading('Quy trình tuyển chọn và đào tạo nhân sự', $pillarArticle);
        $this->assertStringContainsString('training', $queriesTraining[0]);
    }
}
