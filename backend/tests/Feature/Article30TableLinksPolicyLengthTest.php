<?php

namespace Tests\Feature;

use App\DTOs\AIResponseDTO;
use App\Enums\AIProvider;
use App\Enums\ArticleStatus;
use App\Jobs\AI\OptimizeInternalLinksJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\Memory\WorkspaceKnowledgeMemoryService;
use App\Services\Quality\ArticleGateAutoRepairService;
use App\Services\Quality\ContentCoherenceValidator;
use App\Services\Quality\EditorialPolishService;
use App\Services\Quality\PublishContentGateService;
use App\Services\Security\LiveUrlVerifierService;
use App\Services\SEO\InternalLinkingEngine;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class Article30TableLinksPolicyLengthTest extends TestCase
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

        Cache::flush();
        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);

        $this->tenant = Tenant::create([
            'name' => 'An Thien Long Tenant 30',
            'slug' => 'an-thien-long-tenant-30',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
        ]);

        $this->workspace = Workspace::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'An Thien Long WS 30',
            'slug' => 'an-thien-long-ws-30',
            'owner_id' => $this->user->id,
        ]);

        BelongsToTenant::setExecutionContext($this->tenant->id);
        BelongsToWorkspace::setExecutionContext($this->workspace->id);

        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'An Ninh An Thiên Long',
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
            'industry_key' => 'other',
            'is_default' => true,
            'business_profile' => [
                'pricing_info' => "BẢNG GIÁ THAM KHẢO (12/2026, chưa VAT):\n- Bảo vệ chung cư, 1 vị trí trực 24/7: 16.500.000 đồng/tháng.\n- Ví dụ 4 vị trí, 8 nhân viên, 2 ca x 12 giờ: 66.000.000 đồng/tháng.",
                'sales_policy' => 'Triển khai trong 24-48 giờ với mục tiêu tiêu chuẩn và 3-5 ngày với mục tiêu phức tạp. Thay đổi nhân sự trong 12 giờ với trường hợp thông thường và 2 giờ với sự cố khẩn cấp. Nhân viên nhận ca có mặt trước 15 phút, vận hành 2 ca x 12 giờ.',
                'warranty_policy' => 'Bồi thường theo thiệt hại thực tế xảy ra do lỗi trực tiếp của nhân viên bảo vệ, dựa trên biên bản giám định và chứng từ xác nhận.',
            ],
            'eeat_credentials' => [
                'verified_claims' => [
                    [
                        'claim' => 'Thay đổi nhân sự trong 12 giờ với trường hợp thông thường và 2 giờ với sự cố khẩn cấp.',
                        'evidence' => 'Hợp đồng dịch vụ mẫu An Ninh An Thiên Long',
                        'verified_by' => 'Ban Giám Đốc',
                    ],
                ],
            ],
        ]);
    }

    protected function makeArticle(array $overrides = []): Article
    {
        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => $overrides['focus_keyword'] ?? 'cách chọn công ty bảo vệ uy tín tại tphcm',
            'target_word_count' => $overrides['keyword_target_word_count'] ?? null,
        ]);

        unset($overrides['keyword_target_word_count']);

        return Article::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $keyword->id,
            'user_id' => $this->user->id,
            'title' => 'Cách Chọn Công Ty Bảo Vệ Uy Tín Tại TP.HCM',
            'slug' => 'cach-chon-cong-ty-bao-ve-uy-tin-tai-tphcm-'.substr(md5((string) microtime(true)), 0, 5),
            'focus_keyword' => 'cách chọn công ty bảo vệ uy tín tại tphcm',
            'status' => ArticleStatus::REVIEW,
            'content' => '<p>Nội dung mở bài chuẩn xác.</p>',
        ], $overrides));
    }

    public function test_bloated_pricing_paragraph_in_table_col1_and_column_mismatch_are_blocked_and_rejected_by_post_writing_steps(): void
    {
        // Đúng mẫu lỗi bài #30: đoạn bảng giá 377 ký tự bị nhét vào cột 1 (nhãn hạng mục) của bảng
        $corruptedTableHtml = <<<'HTML'
<h2>Các tiêu chí đánh giá năng lực</h2>
<table>
<thead><tr><th>Hạng mục kiểm tra</th><th>Điều cần xác minh</th><th>Dấu hiệu rủi ro</th></tr></thead>
<tbody>
<tr><td>Pháp lý</td><td>Giấy chứng nhận an ninh trật tự</td><td>Không xuất trình được bản gốc</td></tr>
<tr><td>Quản lý ca</td><td>Sổ giao ca và giám sát định kỳ</td><td>Bỏ chốt giữa ca</td></tr>
<tr><td>Bảng giá tham khảo 12/2026 (chưa VAT): bảo vệ chung cư 1 vị trí trực 24/7 là 16.500.000 đồng/tháng; ví dụ 4 vị trí gồm cổng vào, cổng ra, tuần tra, phòng camera với 8 nhân viên chia 2 ca x 12 giờ là 66.000.000 đồng/tháng; giá đã gồm lương, thưởng, bảo hiểm cho nhân viên, quản lý giám sát, tuyển dụng đào tạo, đồng phục, bộ đàm, đèn pin, sổ sách, công cụ (Nguồn: anninhanthienlong.com).</td><td>Thời lượng và nội dung huấn luyện PCCC định kỳ</td><td>Không có tài liệu đào tạo</td></tr>
</tbody>
</table>
HTML;

        $validator = app(ContentCoherenceValidator::class);
        $analysis = $validator->analyze($corruptedTableHtml);
        $this->assertFalse($analysis['passed']);
        $this->assertNotEmpty(array_filter(
            $analysis['issues'],
            static fn (string $msg) => str_contains($msg, 'cột 1 bị nhồi đoạn văn')
        ));

        // Gate chặn đăng phải bắt lỗi bảng biểu
        $article = $this->makeArticle(['content' => $corruptedTableHtml]);
        $gate = app(PublishContentGateService::class)->evaluate($article, false);
        $coherenceCheck = collect($gate['checks'])->firstWhere('key', 'content_coherence_integrity');
        $this->assertFalse($coherenceCheck['passed']);

        // Kiểm tra thêm lỗi lệch số cột giữa <thead> và <tbody>
        $mismatchColsHtml = '<table><thead><tr><th>Cột 1</th><th>Cột 2</th><th>Cột 3</th></tr></thead><tbody><tr><td>Chỉ có 1 cột</td></tr></tbody></table>';
        $mismatchAnalysis = $validator->analyze($mismatchColsHtml);
        $this->assertFalse($mismatchAnalysis['passed']);
        $this->assertNotEmpty(array_filter(
            $mismatchAnalysis['issues'],
            static fn (string $msg) => str_contains($msg, 'sai cấu trúc cột')
        ));

        // EditorialPolishService: nếu bản polish làm hỏng bảng -> từ chối và giữ nguyên bản gốc sạch!
        $cleanHtml = <<<'HTML'
<h2>Các tiêu chí đánh giá năng lực</h2>
<p>Doanh nghiệp cần kiểm tra kỹ năng lực vận hành thực tế của nhà cung cấp trước khi ký hợp đồng dài hạn.</p>
<table>
<thead><tr><th>Hạng mục kiểm tra</th><th>Điều cần xác minh</th><th>Dấu hiệu rủi ro</th></tr></thead>
<tbody>
<tr><td>Pháp lý</td><td>Giấy chứng nhận an ninh trật tự</td><td>Không xuất trình được bản gốc</td></tr>
<tr><td>Quản lý ca</td><td>Sổ giao ca và giám sát định kỳ</td><td>Bỏ chốt giữa ca</td></tr>
<tr><td>Đào tạo nhân sự</td><td>Thời lượng và nội dung huấn luyện PCCC</td><td>Không có tài liệu đào tạo</td></tr>
</tbody>
</table>
HTML;

        $cleanArticle = $this->makeArticle(['content' => $cleanHtml]);
        $mockAi = Mockery::mock(AIProviderService::class);
        $mockAi->shouldReceive('complete')
            ->once()
            ->andReturn(new AIResponseDTO(
                content: $corruptedTableHtml,
                provider: AIProvider::GEMINI,
                model: 'gemini-2.5-flash',
                promptTokens: 500,
                completionTokens: 400,
                totalTokens: 900,
                latencyMs: 300,
                rawResponse: [],
            ));
        $this->app->instance(AIProviderService::class, $mockAi);

        $polishResult = app(EditorialPolishService::class)->polish($cleanArticle, $cleanHtml, $this->brand, 'pillar_page');
        $this->assertFalse($polishResult['applied']);
        $this->assertSame($cleanHtml, $polishResult['html']);

        // ArticleGateAutoRepairService: nếu AI rewrite trả về bảng hỏng -> từ chối, giữ bản cũ, chặn đăng!
        $repairCheck = app(ArticleGateAutoRepairService::class)->validateAiRewriteResponse(
            json_encode(['status' => 'repaired', 'html' => $corruptedTableHtml, 'changes' => ['sửa bảng']]),
            $cleanHtml
        );
        $this->assertFalse($repairCheck['valid']);
        $this->assertStringContainsString('toàn vẹn ngữ nghĩa', (string) $repairCheck['reason']);
    }

    public function test_links_require_live_http_200_and_unpublished_mangled_or_markdown_links_are_blocked(): void
    {
        config()->set('ai.internal_links.verify_live_http_200', true);

        Http::fake([
            'https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le' => Http::response('<html>OK</html>', 200),
            'https://www.anninhanthienlong.com/bai-viet-da-xoa-404' => Http::response('Not Found', 404),
            'https://www.anninhanthienlong.com/top-5-cong-ve-uy-tin-tai-tphcm-iGOhm' => Http::response('Not Found', 404),
            'https://www.anninhanthienlong.com/*' => Http::response('Not Found', 404),
        ]);

        // Bài đã đăng + URL thật trả 200
        $publishedLive = $this->makeArticle([
            'title' => 'Bài viết đã đăng hợp lệ',
            'slug' => 'bai-viet-da-dang-hop-le',
            'status' => ArticleStatus::PUBLISHED,
            'wordpress_post_url' => 'https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le',
        ]);

        // Bài đã đánh dấu published trong DB nhưng URL trả 404 thật
        $publishedBroken404 = $this->makeArticle([
            'title' => 'Bài viết đã xóa trên web 404',
            'slug' => 'bai-viet-da-xoa-404',
            'status' => ArticleStatus::PUBLISHED,
            'wordpress_post_url' => 'https://www.anninhanthienlong.com/bai-viet-da-xoa-404',
        ]);

        // Bài đang review (giống bài #29 có hậu tố -iGOhm)
        $this->makeArticle([
            'title' => 'Top 5 Công Ty Bảo Vệ Uy Tín Tại TPHCM',
            'slug' => 'top-5-cong-ty-bao-ve-uy-tin-tai-tphcm-iGOhm',
            'status' => ArticleStatus::REVIEW,
            'wordpress_post_url' => null,
        ]);

        // 1. LiveUrlVerifierService kiểm tra 200 vs 404
        $verifier = app(LiveUrlVerifierService::class);
        $this->assertTrue($verifier->isLive200('https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le'));
        $this->assertFalse($verifier->isLive200('https://www.anninhanthienlong.com/bai-viet-da-xoa-404'));

        // 2. WorkspaceKnowledgeMemoryService CHỈ trả về bài published có URL HTTP 200 thật
        $publishedLive->update([
            'title' => 'Cách chọn dịch vụ bảo vệ uy tín tại TP.HCM',
            'focus_keyword' => 'dịch vụ bảo vệ uy tín tại tphcm',
        ]);
        $publishedBroken404->update([
            'title' => 'Cách chọn công ty bảo vệ uy tín tại TP.HCM 404',
            'focus_keyword' => 'công ty bảo vệ uy tín tại tphcm',
        ]);
        $sourceArticle = $this->makeArticle([
            'content' => '<p>Doanh nghiệp cần tìm hiểu kỹ về dịch vụ bảo vệ trước khi ký hợp đồng.</p>',
        ]);
        $candidates = app(WorkspaceKnowledgeMemoryService::class)->findRelatedArticlesForInternalLinks($sourceArticle, 4);
        $candidateIds = collect($candidates)->pluck('article_id')->all();
        $this->assertContains($publishedLive->id, $candidateIds);
        $this->assertNotContains($publishedBroken404->id, $candidateIds);

        // 3. InternalLinkingEngine từ chối chèn suggestion trỏ URL 404
        $suggestion404 = InternalLinkSuggestion::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'source_article_id' => $sourceArticle->id,
            'target_article_id' => $publishedBroken404->id,
            'suggested_anchor_text' => 'dịch vụ bảo vệ',
            'relevance_score' => 0.9,
            'status' => 'pending',
        ]);
        $this->assertFalse(app(InternalLinkingEngine::class)->applySuggestion($suggestion404));

        // 4. PublishContentGateService bắt ĐỒNG THỜI: link 404, link slug bị AI gõ lệch (-iGOhm), và link Markdown [text](url)
        $articleWithBadLinks = $this->makeArticle([
            'content' => '<p>Xem thêm <a href="https://www.anninhanthienlong.com/bai-viet-da-xoa-404">bài 404</a>, '
                .'<a href="https://www.anninhanthienlong.com/top-5-cong-ve-uy-tin-tai-tphcm-iGOhm">top 5 bảo vệ</a> '
                .'và [hướng dẫn chọn bảo vệ](https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le).</p>',
        ]);
        $gateBad = app(PublishContentGateService::class)->evaluate($articleWithBadLinks, false);
        $linkCheckBad = collect($gateBad['checks'])->firstWhere('key', 'internal_links_published_only');
        $this->assertFalse($linkCheckBad['passed']);
        $detailsJoined = implode(' | ', $linkCheckBad['details'] ?? []);
        $this->assertStringContainsString('Markdown', $detailsJoined);
        $this->assertStringContainsString('HTTP 200', $detailsJoined);
        $this->assertStringContainsString('CHƯA ĐĂNG', $detailsJoined);

        // 5. Link HTML chuẩn trỏ bài published trả HTTP 200 -> ĐẠT
        $articleWithGoodLink = $this->makeArticle([
            'content' => '<p>Tham khảo thêm <a href="https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le">bài viết đã đăng hợp lệ</a>.</p>',
        ]);
        $gateGood = app(PublishContentGateService::class)->evaluate($articleWithGoodLink, false);
        $linkCheckGood = collect($gateGood['checks'])->firstWhere('key', 'internal_links_published_only');
        $this->assertTrue($linkCheckGood['passed'], $linkCheckGood['message'] ?? '');

        // 6. OptimizeInternalLinksJob: nếu AI trả về link Markdown hoặc link ngoài whitelist HTTP 200 -> chuyển/gỡ sạch, KHÔNG lưu link hỏng
        Queue::fake();
        $jobArticle = $this->makeArticle([
            'content' => '<p>Hướng dẫn chọn đối tác bảo vệ an ninh chuyên nghiệp tại TP.HCM cho doanh nghiệp vừa và lớn.</p>',
        ]);
        $mockAi = Mockery::mock(AIProviderService::class);
        $mockAi->shouldReceive('complete')
            ->once()
            ->andReturn(new AIResponseDTO(
                content: json_encode([
                    'modified_content' => '<p>Hướng dẫn chọn [đối tác bảo vệ](https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le) và <a href="https://www.anninhanthienlong.com/bai-viet-da-xoa-404">link 404 bịa</a> tại TP.HCM.</p>',
                    'links_added' => [],
                ]),
                provider: AIProvider::GEMINI,
                model: 'gemini-2.5-flash',
                promptTokens: 300,
                completionTokens: 200,
                totalTokens: 500,
                latencyMs: 200,
                rawResponse: [],
            ));
        $this->app->instance(AIProviderService::class, $mockAi);

        app()->call([new OptimizeInternalLinksJob($jobArticle->id), 'handle']);
        $updatedContent = (string) $jobArticle->fresh()->content;
        $this->assertStringNotContainsString('[đối tác bảo vệ](', $updatedContent);
        $this->assertStringNotContainsString('bai-viet-da-xoa-404', $updatedContent);
        $this->assertStringContainsString('href="https://www.anninhanthienlong.com/bai-viet-da-dang-hop-le"', $updatedContent);
    }

    public function test_brand_policy_must_name_company_not_industry_standard_across_multiple_industries(): void
    {
        // Ngành 1: Dịch vụ bảo vệ (An Ninh An Thiên Long) — viết thành "tiêu chuẩn ngành" -> CHẶN
        $misattributedHtml = <<<'HTML'
<h2>Tiêu chí đánh giá hợp đồng dịch vụ</h2>
<p>Tiêu chuẩn hợp lý trong ngành là phải thay thế nhân sự trong vòng 12 giờ đối với trường hợp thông thường và 2 giờ đối với sự cố khẩn cấp.</p>
<p>Nguyên tắc chung trong ngành là bồi thường theo thiệt hại thực tế xảy ra do lỗi trực tiếp của nhân viên bảo vệ, dựa trên biên bản giám định và chứng từ xác nhận.</p>
<h2>Câu hỏi thường gặp</h2>
<h3>Chi phí thuê bảo vệ là bao nhiêu?</h3>
<p>Mức giá tham khảo cho 1 vị trí trực 24/7 là 16.500.000 đồng/tháng.</p>
HTML;

        $badArticle = $this->makeArticle(['content' => $misattributedHtml]);
        $gateBad = app(PublishContentGateService::class)->evaluate($badArticle, false);
        $policyCheckBad = collect($gateBad['checks'])->firstWhere('key', 'brand_policy_properly_attributed');
        $this->assertFalse($policyCheckBad['passed']);
        $this->assertGreaterThanOrEqual(3, count($policyCheckBad['details'] ?? []));

        // Khi ghi rõ tên doanh nghiệp An Ninh An Thiên Long -> ĐẠT
        $properlyAttributedHtml = <<<'HTML'
<h2>Chính sách vận hành và cam kết của An Ninh An Thiên Long</h2>
<p>Theo chính sách của An Ninh An Thiên Long, doanh nghiệp cam kết thay thế nhân sự trong vòng 12 giờ đối với trường hợp thông thường và 2 giờ đối với sự cố khẩn cấp.</p>
<p>An Ninh An Thiên Long áp dụng cơ chế bồi thường theo thiệt hại thực tế xảy ra do lỗi trực tiếp của nhân viên bảo vệ, dựa trên biên bản giám định và chứng từ xác nhận.</p>
<h2>Câu hỏi thường gặp</h2>
<h3>Chi phí thuê bảo vệ tại An Ninh An Thiên Long là bao nhiêu?</h3>
<p>Bảng giá tham khảo của An Ninh An Thiên Long cho 1 vị trí bảo vệ chung cư trực 24/7 là 16.500.000 đồng/tháng (chưa VAT).</p>
HTML;

        $goodArticle = $this->makeArticle(['content' => $properlyAttributedHtml]);
        $gateGood = app(PublishContentGateService::class)->evaluate($goodArticle, false);
        $policyCheckGood = collect($gateGood['checks'])->firstWhere('key', 'brand_policy_properly_attributed');
        $this->assertTrue($policyCheckGood['passed'], $policyCheckGood['message'] ?? '');

        // Ngành 2 (chứng minh 100% ĐA NGÀNH): Nha khoa Minh Tâm
        $dentalSite = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa Minh Tâm',
            'domain' => 'nhakhoaminhtam.vn',
            'url' => 'https://nhakhoaminhtam.vn',
            'niche' => 'Nha khoa thẩm mỹ',
            'language' => 'vi',
            'status' => 'active',
        ]);
        $dentalBrand = BrandKnowledgeBase::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $dentalSite->id,
            'brand_name' => 'Nha Khoa Minh Tâm',
            'industry_key' => 'healthcare',
            'is_default' => true,
            'business_profile' => [
                'pricing_info' => 'Bọc răng sứ Zirconia: 3.500.000 đồng/răng.',
                'warranty_policy' => 'Bảo hành chính hãng 10 năm theo thẻ điện tử, miễn phí tái khám định kỳ 6 tháng một lần.',
            ],
        ]);
        $dentalKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $dentalSite->id,
            'user_id' => $this->user->id,
            'keyword' => 'cách chọn nha khoa bọc răng sứ uy tín',
        ]);

        $dentalBad = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $dentalSite->id,
            'brand_knowledge_id' => $dentalBrand->id,
            'keyword_id' => $dentalKw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách chọn nha khoa bọc răng sứ uy tín',
            'slug' => 'cach-chon-nha-khoa-boc-rang-su-uy-tin',
            'focus_keyword' => 'cách chọn nha khoa bọc răng sứ uy tín',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Chế độ hậu mãi</h2><p>Tiêu chuẩn chung trong ngành là bảo hành chính hãng 10 năm theo thẻ điện tử và miễn phí tái khám định kỳ 6 tháng một lần.</p>',
        ]);
        $dentalBadGate = app(PublishContentGateService::class)->evaluate($dentalBad, false);
        $dentalBadCheck = collect($dentalBadGate['checks'])->firstWhere('key', 'brand_policy_properly_attributed');
        $this->assertFalse($dentalBadCheck['passed']);

        $dentalGood = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $dentalSite->id,
            'brand_knowledge_id' => $dentalBrand->id,
            'keyword_id' => $dentalKw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách chọn nha khoa bọc răng sứ uy tín',
            'slug' => 'cach-chon-nha-khoa-boc-rang-su-uy-tin-dung',
            'focus_keyword' => 'cách chọn nha khoa bọc răng sứ uy tín',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Chế độ hậu mãi của Nha Khoa Minh Tâm</h2><p>Chính sách của Nha Khoa Minh Tâm cam kết bảo hành chính hãng 10 năm theo thẻ điện tử và miễn phí tái khám định kỳ 6 tháng một lần.</p>',
        ]);
        $dentalGoodGate = app(PublishContentGateService::class)->evaluate($dentalGood, false);
        $dentalGoodCheck = collect($dentalGoodGate['checks'])->firstWhere('key', 'brand_policy_properly_attributed');
        $this->assertTrue($dentalGoodCheck['passed'], $dentalGoodCheck['message'] ?? '');
    }

    public function test_word_count_limit_by_article_type_and_bloated_faq_or_company_intro_retelling_body_are_blocked(): void
    {
        // 1. Giới hạn độ dài theo content_type = 'blog_post' (1100–2100 từ) khi không có target_word_count tường minh
        $longBlogText = str_repeat('Phân tích quy trình quản trị rủi ro và kiểm soát an ninh nội bộ doanh nghiệp theo từng ca trực. ', 160); // ~2720 từ
        $overLengthBlog = $this->makeArticle([
            'outline' => ['content_brief' => ['content_type' => 'blog_post']],
            'content' => '<h2>Nội dung bài viết</h2><p>'.$longBlogText.'</p>',
        ]);
        $gateLong = app(PublishContentGateService::class)->evaluate($overLengthBlog, false);
        $wcLong = collect($gateLong['checks'])->firstWhere('key', 'word_count_within_target');
        $this->assertFalse($wcLong['passed']);
        $this->assertStringContainsString("loại bài 'blog_post'", $wcLong['message']);

        // Trong ngưỡng blog_post (~1530 từ) -> ĐẠT
        $okBlogText = str_repeat('Phân tích quy trình quản trị rủi ro và kiểm soát an ninh nội bộ doanh nghiệp theo từng ca trực. ', 90);
        $okBlog = $this->makeArticle([
            'outline' => ['content_brief' => ['content_type' => 'blog_post']],
            'content' => '<h2>Nội dung bài viết</h2><p>'.$okBlogText.'</p>',
        ]);
        $gateOk = app(PublishContentGateService::class)->evaluate($okBlog, false);
        $wcOk = collect($gateOk['checks'])->firstWhere('key', 'word_count_within_target');
        $this->assertTrue($wcOk['passed'], $wcOk['message'] ?? '');

        // 2. FAQ quá dài (>= 60 từ) kể lại thân bài -> CHẶN bởi no_redundant_repetition
        $bloatedFaqHtml = <<<'HTML'
<h2>Quy trình kiểm tra năng lực vận hành</h2>
<p>Doanh nghiệp nên yêu cầu xem sổ giao ca thực tế tại mục tiêu đang triển khai, kiểm tra quy trình xử lý sự cố theo trình tự báo động, ngăn thiệt hại lan rộng, phong tỏa hiện trường, báo công an và bàn giao dữ liệu camera đầy đủ.</p>
<h2>Câu hỏi thường gặp</h2>
<h3>Làm sao kiểm tra năng lực xử lý sự cố của đơn vị bảo vệ?</h3>
<p>Để kiểm tra năng lực xử lý sự cố một cách khách quan trước khi ký hợp đồng dài hạn, doanh nghiệp nên yêu cầu xem sổ giao ca thực tế tại mục tiêu đang triển khai, kiểm tra quy trình xử lý sự cố theo trình tự báo động, ngăn thiệt hại lan rộng, phong tỏa hiện trường, báo công an và bàn giao dữ liệu camera đầy đủ, đồng thời đối chiếu thêm hồ sơ pháp lý và danh sách cán bộ quản lý vùng trực tiếp phụ trách mục tiêu hằng tuần.</p>
HTML;
        $bloatedFaqArticle = $this->makeArticle(['content' => $bloatedFaqHtml]);
        $gateBloatedFaq = app(PublishContentGateService::class)->evaluate($bloatedFaqArticle, false);
        $repBloatedFaq = collect($gateBloatedFaq['checks'])->firstWhere('key', 'no_redundant_repetition');
        $this->assertFalse($repBloatedFaq['passed']);
        $this->assertStringContainsString('FAQ', implode(' | ', $repBloatedFaq['details'] ?? []));

        // 3. FAQ ngắn gọn súc tích (< 60 từ) không kể lại thân bài -> ĐẠT
        $conciseFaqHtml = <<<'HTML'
<h2>Quy trình kiểm tra năng lực vận hành</h2>
<p>Doanh nghiệp nên yêu cầu xem sổ giao ca thực tế tại mục tiêu đang triển khai, kiểm tra quy trình xử lý sự cố theo trình tự báo động, ngăn thiệt hại lan rộng, phong tỏa hiện trường, báo công an và bàn giao dữ liệu camera đầy đủ.</p>
<h2>Câu hỏi thường gặp</h2>
<h3>Làm sao kiểm tra năng lực xử lý sự cố của đơn vị bảo vệ?</h3>
<p>Bạn có thể yêu cầu mô phỏng một tình huống giả định trong buổi khảo sát mục tiêu và đề nghị đơn vị cung cấp bản sao biên bản bàn giao ca mẫu.</p>
HTML;
        $conciseFaqArticle = $this->makeArticle(['content' => $conciseFaqHtml]);
        $gateConciseFaq = app(PublishContentGateService::class)->evaluate($conciseFaqArticle, false);
        $repConciseFaq = collect($gateConciseFaq['checks'])->firstWhere('key', 'no_redundant_repetition');
        $this->assertTrue($repConciseFaq['passed'], $repConciseFaq['message'] ?? '');
    }
}
