<?php

namespace Tests\Feature;

use App\Actions\Publishing\PushToWordPressAction;
use App\Agents\OutlineAgent;
use App\Agents\QAValidationAgent;
use App\DTOs\AgentResultDTO;
use App\Enums\AgentType;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\AI\GenerateArticleJob;
use App\Jobs\AI\GenerateOutlineJob;
use App\Jobs\AI\QAValidationJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\CompetitorAnalysis;
use App\Models\Keyword;
use App\Models\PublishingChannel;
use App\Models\SerpResult;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WordPressSite;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Article\ArticlePipelineService;
use App\Services\Article\ContentStrategyService;
use App\Services\Publishing\PublishingChannelManager;
use App\Services\Quality\ContentQualityScoringService;
use App\Services\Quality\PublishContentGateService;
use App\Services\SEO\ArticleQualityReportService;
use App\Services\SEO\GoogleSeoPolicyService;
use App\Services\WordPress\WordPressPreflightCheckService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class UnifiedQualityGateAndAiQaTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected WordPressSite $wpSite;

    protected Website $website;

    protected BrandKnowledgeBase $brand;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();

        $this->tenant = Tenant::create([
            'name' => 'Gate Tenant',
            'slug' => 'gate-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'gate@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Gate Workspace',
            'slug' => 'gate-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $this->wpSite = WordPressSite::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Smile WP',
            'url' => 'https://nhakhoasmile.vn',
            'api_url' => 'https://nhakhoasmile.vn/wp-json',
            'username' => 'admin',
            'app_password' => 'secret',
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'wordpress_site_id' => $this->wpSite->id,
            'name' => 'Nha Khoa Thẩm Mỹ Smile Luxury',
            'domain' => 'nhakhoasmile.vn',
            'url' => 'https://nhakhoasmile.vn',
            'default_language' => 'vi',
            'niche' => 'Nha khoa thẩm mỹ & Chăm sóc răng miệng',
        ]);

        $this->brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Smile Luxury Dental Clinic',
            'industry_key' => 'healthcare',
            'is_default' => true,
        ]);
    }

    protected function tearDown(): void
    {
        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();
        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // 1. Gộp còn 1 điểm chính thức & lưu chi tiết từng tiêu chí
    // -------------------------------------------------------------------------

    public function test_single_official_score_with_detailed_breakdown_not_overwritten_by_ai_qa(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'chăm sóc răng miệng',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng dẫn chăm sóc răng miệng đúng cách',
            'seo_title' => 'Hướng dẫn chăm sóc răng miệng đúng cách hàng ngày',
            'seo_description' => 'Tìm hiểu quy trình chăm sóc răng miệng đúng cách hàng ngày giúp bảo vệ men răng, ngừa sâu răng và giữ hơi thở thơm mát.',
            'slug' => 'cham-soc-rang-mieng',
            'content' => '<h2>Chăm sóc răng miệng cơ bản</h2><p>Chăm sóc răng miệng đúng cách mỗi ngày rất quan trọng.</p><h2>Lưu ý khi đánh răng</h2><p>Dùng bàn chải lông mềm.</p><h2>Khám định kỳ</h2><p>Khám 6 tháng/lần.</p>',
            'word_count' => 950,
            'status' => ArticleStatus::REVIEW,
        ]);

        $mockAgent = Mockery::mock(QAValidationAgent::class);
        $mockAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::QA_VALIDATION,
            data: ['score' => 99, 'passed' => true, 'qa_report' => ['summary' => 'ok', 'checks' => []]],
            tokens: 120
        ));

        (new QAValidationJob($article->id))->handle(
            $mockAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $fresh = $article->fresh();
        $report = $fresh->quality_report;

        $this->assertIsArray($report);
        $this->assertArrayHasKey('official_score', $report);
        $this->assertArrayHasKey('score_breakdown', $report);
        $this->assertEquals($report['official_score'], $fresh->seo_score);
        $this->assertEquals($report['total_score'], $fresh->seo_score);
        $this->assertEquals(99, $fresh->ai_qa_report['score'] ?? null);
        $this->assertNotEquals(99, $fresh->seo_score, 'AI QA score không được ghi đè lên điểm chính thức');
    }

    // -------------------------------------------------------------------------
    // 2. Kiểm tra bằng code, rớt là chặn đăng (4 gate)
    // -------------------------------------------------------------------------

    public function test_publish_content_gate_blocks_price_top_unverified_claim_and_missing_medical_reviewer(): void
    {
        Http::fake([
            'https://nhakhoasmile.vn/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top nha khoa quận 1',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Top Nha Khoa Quận 1 Kèm Bảng Giá Mới Nhất',
            'seo_title' => 'Top nha khoa quận 1: Tiêu chí và bảng giá',
            'seo_description' => 'Khám phá top nha khoa quận 1 và bảng chi phí tham khảo chi tiết nhất.',
            'slug' => 'top-nha-khoa-quan-1',
            'content' => '<h2>Tiêu chí lựa chọn nha khoa</h2><p>Chọn nha khoa cần xem giấy phép. Phòng khám ứng dụng cấy ghép Implant không đau và bảo hành chính hãng điện tử lên đến 15 năm.</p>',
            'seo_score' => 90,
            'status' => ArticleStatus::APPROVED,
        ]);

        $gateResult = app(PublishContentGateService::class)->evaluate($article);
        $this->assertFalse($gateResult['passed']);

        $failedKeys = collect($gateResult['checks'])
            ->filter(fn ($c) => ! $c['passed'])
            ->pluck('key')
            ->all();

        $this->assertContains('price_promise_verified', $failedKeys);
        $this->assertContains('top_list_verified', $failedKeys);
        $this->assertContains('unverified_claims_blocked', $failedKeys);
        $this->assertContains('medical_reviewer_required', $failedKeys);

        // Preflight cũng phải chặn đăng!
        $preflight = app(WordPressPreflightCheckService::class)->runAll($article, $this->wpSite);
        $this->assertFalse($preflight['passed']);
    }

    // -------------------------------------------------------------------------
    // 3. AI QA nhận cả brand_facts, title, description; bắt buộc trích đoạn làm bằng chứng
    // -------------------------------------------------------------------------

    public function test_ai_qa_receives_brand_facts_title_description_and_requires_evidence_quote(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'dán sứ veneer',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Dán sứ Veneer là gì',
            'seo_title' => 'Dán sứ Veneer là gì? Quy trình chuẩn',
            'seo_description' => 'Tìm hiểu dán sứ Veneer là gì và các lưu ý quan trọng trước khi thực hiện.',
            'slug' => 'dan-su-veneer',
            'content' => '<h2>Dán sứ Veneer</h2><p>Nội dung chi tiết.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);

        $capturedContext = null;
        $mockAgent = Mockery::mock(QAValidationAgent::class);
        $mockAgent->shouldReceive('execute')->atLeast()->once()->andReturnUsing(function (array $ctx) use (&$capturedContext) {
            if ($capturedContext === null) {
                $capturedContext = $ctx;
            }

            return AgentResultDTO::success(
                agent: AgentType::QA_VALIDATION,
                data: ['score' => 88, 'passed' => false, 'qa_report' => ['checks' => []]],
                tokens: 100
            );
        });

        (new QAValidationJob($article->id))->handle(
            $mockAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $this->assertNotNull($capturedContext);
        $articleData = $capturedContext['article_data'] ?? [];
        $this->assertArrayHasKey('brand_facts', $articleData);
        $this->assertEquals('Smile Luxury Dental Clinic', $articleData['brand_facts']['brand_name'] ?? null);
        $this->assertEquals('Dán sứ Veneer là gì', $articleData['title'] ?? null);
        $this->assertEquals('Dán sứ Veneer là gì? Quy trình chuẩn', $articleData['seo_title'] ?? null);
        $this->assertEquals('Tìm hiểu dán sứ Veneer là gì và các lưu ý quan trọng trước khi thực hiện.', $articleData['seo_description'] ?? null);

        $qaPolicy = app(GoogleSeoPolicyService::class)->qaAuditPolicyBlock();
        $this->assertStringContainsString('evidence_quote', $qaPolicy);
    }

    // -------------------------------------------------------------------------
    // 4. ContentQualityScoringService: bật chế độ chỉ ghi log trước (log_only)
    // -------------------------------------------------------------------------

    public function test_content_quality_scoring_runs_in_log_only_mode_without_blocking(): void
    {
        $this->assertTrue(app()->bound(ContentQualityScoringService::class));
        $this->assertEquals('log_only', config('quality.content_quality_scoring.mode'));

        Log::shouldReceive('info')
            ->withArgs(fn (string $msg) => str_contains($msg, '[ContentQualityScoring][log_only]'))
            ->atLeast()->once();
        Log::shouldReceive('debug')->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'cách chải răng đúng',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách chải răng đúng',
            'slug' => 'cach-chai-rang-dung',
            'content' => '<h2>Cách chải răng</h2><p>Chải răng 2 lần mỗi ngày.</p>',
            'word_count' => 450,
            'status' => ArticleStatus::REVIEW,
        ]);

        $report = app(ArticleQualityReportService::class)->generate($article);
        $fresh = $article->fresh();

        $this->assertArrayHasKey('shadow_content_quality_scoring', $fresh->quality_report ?? []);
        $this->assertEquals($report->total_score, $fresh->seo_score);
    }

    // -------------------------------------------------------------------------
    // 5. Lấy Article 16 làm test: bài này PHẢI BỊ RỚT
    // -------------------------------------------------------------------------

    public function test_article_16_must_fail_quality_and_publish_gates(): void
    {
        Http::fake([
            'https://nhakhoasmile.vn/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
        ]);

        $jsonPath = base_path('../docs/mau-bai-viet-top-nha-khoa-uy-tin-quan-1.json');
        $this->assertFileExists($jsonPath);
        $fixture = json_decode((string) file_get_contents($jsonPath), true);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => (string) data_get($fixture, 'meta.keyword', 'top nha khoa uy tín quận 1'),
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article16 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => (string) data_get($fixture, 'step_3_generated_article.title'),
            'slug' => (string) data_get($fixture, 'step_3_generated_article.slug'),
            'focus_keyword' => (string) data_get($fixture, 'meta.keyword'),
            'content' => (string) data_get($fixture, 'step_3_generated_article.content_html'),
            'word_count' => (int) data_get($fixture, 'step_3_generated_article.word_count'),
            'seo_title' => (string) data_get($fixture, 'step_4_seo_metadata_and_links.seo_title'),
            'seo_description' => (string) data_get($fixture, 'step_4_seo_metadata_and_links.seo_description'),
            'faqs' => (array) data_get($fixture, 'step_4_seo_metadata_and_links.faqs', []),
            'status' => ArticleStatus::REVIEW,
            'reviewed_by' => null,
            'approved_at' => null,
        ]);

        $report = app(ArticleQualityReportService::class)->generate($article16);
        $article16->refresh();

        $gateResult = app(PublishContentGateService::class)->evaluate($article16);
        $preflight = app(WordPressPreflightCheckService::class)->runAll($article16, $this->wpSite);

        $this->assertFalse($gateResult['passed'], 'Article 16 PHẢI RỚT PublishContentGate');
        $this->assertFalse($preflight['passed'], 'Article 16 PHẢI BỊ CHẶN ở WordPressPreflightCheckService');
        $this->assertNotEmpty($report->blocking_errors, 'Article 16 PHẢI có blocking_errors trong QualityReport');

        $failedKeys = collect($gateResult['checks'])
            ->filter(fn ($c) => ! $c['passed'])
            ->pluck('key')
            ->all();

        $this->assertContains('price_promise_verified', $failedKeys);
        $this->assertContains('top_list_verified', $failedKeys);
        $this->assertContains('unverified_claims_blocked', $failedKeys);
        $this->assertContains('medical_reviewer_required', $failedKeys);

        // Chặn cả trên kênh xuất bản không phải WordPress (Webhook/Shopify/Ghost)
        $webhookChannel = PublishingChannel::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'platform' => PublishingChannel::PLATFORM_WEBHOOK,
            'name' => 'Custom Webhook',
            'site_url' => 'https://example-webhook.test/publish',
            'credentials' => ['webhook_url' => 'https://example-webhook.test/publish'],
            'is_active' => true,
        ]);

        $channelResult = app(PublishingChannelManager::class)->publish($webhookChannel, $article16);
        $this->assertFalse($channelResult['success'], 'Article 16 PHẢI BỊ CHẶN trên mọi kênh xuất bản');
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'example-webhook.test'));
    }

    // -------------------------------------------------------------------------
    // 6. Giá trong bài phải khớp pricing_info đã nhập
    // -------------------------------------------------------------------------

    public function test_price_in_article_must_match_declared_pricing_info(): void
    {
        $this->brand->update([
            'business_profile' => [
                'pricing_info' => 'Bọc răng sứ Zirconia: 3.500.000 - 4.500.000 VNĐ/răng',
            ],
            'eeat_credentials' => [
                'content_reviewer' => 'BS.CKI Nguyễn Văn An',
            ],
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bảng giá bọc răng sứ',
            'status' => KeywordStatus::COMPLETED,
        ]);

        // Bài nêu giá 12.000.000 VNĐ KHÔNG khớp khoảng 3.5 - 4.5 triệu -> RỚT
        $mismatchArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Bảng giá bọc răng sứ Zirconia',
            'slug' => 'bang-gia-boc-rang-su',
            'content' => '<h2>Bảng giá tham khảo</h2><p>Chi phí bọc răng sứ hiện tại là 12.000.000 VNĐ/răng.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);
        $mismatchArticle->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');

        $mismatchGate = app(PublishContentGateService::class)->evaluate($mismatchArticle->fresh(), true);
        $this->assertFalse($mismatchGate['passed']);
        $this->assertContains('price_promise_verified', collect($mismatchGate['checks'])->where('passed', false)->pluck('key')->all());

        // Bài nêu giá 4.000.000 VNĐ khớp trong khoảng 3.500.000 - 4.500.000 VNĐ -> ĐẬU
        $matchArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Bảng giá bọc răng sứ Zirconia',
            'slug' => 'bang-gia-boc-rang-su-dung',
            'content' => '<h2>Bảng giá tham khảo</h2><p>Chi phí bọc răng sứ Zirconia dao động 4.000.000 VNĐ/răng.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);
        $matchArticle->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');

        $matchGate = app(PublishContentGateService::class)->evaluate($matchArticle->fresh(), true);
        $this->assertTrue($matchGate['passed'], 'Giá khớp pricing_info phải ĐẬU: '.implode('; ', $matchGate['blocking_errors']));
    }

    // -------------------------------------------------------------------------
    // 7. Bài Top phải khớp verified_entities có source_url; không tính đối thủ tự quảng cáo
    // -------------------------------------------------------------------------

    public function test_top_list_requires_verified_entities_and_rejects_competitor_self_promo(): void
    {
        $this->brand->update([
            'eeat_credentials' => ['content_reviewer' => 'BS.CKI Nguyễn Văn An'],
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top 3 nha khoa quận 1',
            'status' => KeywordStatus::COMPLETED,
        ]);

        // Trang đối thủ tự quảng cáo lưu trong CompetitorAnalysis
        $serpResult = SerpResult::create([
            'tenant_id' => $this->tenant->id,
            'keyword_id' => $kw->id,
            'position' => 1,
            'url' => 'https://nhakhoa-doithu-a.vn/gioi-thieu',
            'title' => 'Nha Khoa Đối Thủ A - Số 1 Sài Gòn',
            'domain' => 'nhakhoa-doithu-a.vn',
        ]);

        CompetitorAnalysis::create([
            'tenant_id' => $this->tenant->id,
            'keyword_id' => $kw->id,
            'serp_result_id' => $serpResult->id,
            'url' => 'https://nhakhoa-doithu-a.vn/gioi-thieu',
            'title' => 'Nha Khoa Đối Thủ A - Số 1 Sài Gòn',
            'analysis_completed' => true,
        ]);

        // ContentStrategyService KHÔNG được lấy trang đối thủ làm verified_entities
        $strategy = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $kw, [
            'verified_entities' => [
                ['name' => 'Nha Khoa Đối Thủ A', 'source_url' => 'https://nhakhoa-doithu-a.vn/gioi-thieu'],
                ['name' => 'Phòng khám B', 'source_url' => 'https://medinet.hochiminhcity.gov.vn/pk-b'],
                ['name' => 'Phòng khám C', 'source_url' => 'https://medinet.hochiminhcity.gov.vn/pk-c'],
            ],
        ]);
        $this->assertEquals('insufficient_verified_sources', data_get($strategy, 'step_4_content_strategy.listicle_verification_status'));
        $this->assertCount(2, data_get($strategy, 'step_4_content_strategy.verified_listicle_entities', []));

        // Nếu bài Top liệt kê 1 phòng khám không nằm trong verified_entities -> RỚT
        $articleUnverifiedItem = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Top 3 nha khoa quận 1 uy tín',
            'slug' => 'top-3-nha-khoa-q1',
            'content' => '<h2>1. Phòng khám B</h2><p>Chi tiết B.</p><h2>2. Phòng khám C</h2><p>Chi tiết C.</p><h2>3. Nha Khoa Tự Bịa D</h2><p>Chi tiết D.</p>',
            'outline' => [
                'content_brief' => [
                    'verified_entities' => [
                        ['name' => 'Phòng khám B', 'source_url' => 'https://medinet.hochiminhcity.gov.vn/pk-b'],
                        ['name' => 'Phòng khám C', 'source_url' => 'https://medinet.hochiminhcity.gov.vn/pk-c'],
                        ['name' => 'Phòng khám E', 'source_url' => 'https://medinet.hochiminhcity.gov.vn/pk-e'],
                    ],
                ],
            ],
            'status' => ArticleStatus::REVIEW,
        ]);
        $articleUnverifiedItem->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');

        $gateFail = app(PublishContentGateService::class)->evaluate($articleUnverifiedItem->fresh(), true);
        $this->assertFalse($gateFail['passed']);
        $this->assertContains('top_list_verified', collect($gateFail['checks'])->where('passed', false)->pluck('key')->all());
    }

    // -------------------------------------------------------------------------
    // 8. USP không mặc nhiên xác minh; AI trích claim, code đối chiếu verified_claims
    // -------------------------------------------------------------------------

    public function test_usp_is_not_implicitly_verified_and_claims_require_evidence_and_verifier(): void
    {
        $this->brand->update([
            'unique_selling_points' => ['Công nghệ Scan 3D độc quyền châu Âu'],
            'eeat_credentials' => [
                'content_reviewer' => 'BS.CKI Nguyễn Văn An',
                // Thiếu verified_by -> không tính là đã xác minh
                'verified_claims' => [
                    [
                        'claim' => 'Công nghệ Scan 3D độc quyền châu Âu',
                        'evidence' => 'https://nhakhoasmile.vn/ho-so-thiet-bi',
                        'verified_by' => '',
                    ],
                ],
            ],
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'công nghệ nha khoa',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Tìm hiểu công nghệ nha khoa hiện đại',
            'slug' => 'cong-nghe-nha-khoa',
            'content' => '<h2>Thiết bị chẩn đoán</h2><p>Phòng khám ứng dụng Công nghệ Scan 3D độc quyền châu Âu trong khám răng.</p>',
            'ai_qa_report' => [
                'extracted_claims' => [
                    ['text' => 'Công nghệ Scan 3D độc quyền châu Âu', 'category' => 'usp'],
                ],
            ],
            'status' => ArticleStatus::REVIEW,
        ]);
        $article->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');

        // Thiếu verified_by -> CHẶN
        $gateBlocked = app(PublishContentGateService::class)->evaluate($article->fresh(), true);
        $this->assertFalse($gateBlocked['passed']);
        $this->assertContains('unverified_claims_blocked', collect($gateBlocked['checks'])->where('passed', false)->pluck('key')->all());

        // Bổ sung đầy đủ evidence + verified_by -> ĐẬU
        $this->brand->update([
            'eeat_credentials' => [
                'content_reviewer' => 'BS.CKI Nguyễn Văn An',
                'verified_claims' => [
                    [
                        'claim' => 'Công nghệ Scan 3D độc quyền châu Âu',
                        'evidence' => 'https://nhakhoasmile.vn/ho-so-thiet-bi',
                        'verified_by' => 'BS.CKI Nguyễn Văn An',
                    ],
                ],
            ],
        ]);

        $gatePassed = app(PublishContentGateService::class)->evaluate($article->fresh(), true);
        $this->assertTrue($gatePassed['passed'], 'Claim có đủ evidence và verified_by phải ĐẬU: '.implode('; ', $gatePassed['blocking_errors']));
    }

    // -------------------------------------------------------------------------
    // 9. Duyệt y khoa theo từng bài; sửa nội dung sau duyệt phải duyệt lại
    // -------------------------------------------------------------------------

    public function test_medical_approval_is_per_article_and_invalidated_when_content_is_edited(): void
    {
        $this->brand->update([
            'eeat_credentials' => ['content_reviewer' => 'BS.CKI Nguyễn Văn An'],
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'chăm sóc sau nhổ răng khôn',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng dẫn chăm sóc sau nhổ răng khôn',
            'slug' => 'cham-soc-sau-nho-rang-khon',
            'content' => '<h2>Lưu ý sau nhổ răng</h2><p>Chườm lạnh nhẹ nhàng và tái khám đúng hẹn.</p>',
            'status' => ArticleStatus::APPROVED,
        ]);

        // Dù brand đã có content_reviewer nhưng bài này chưa được duyệt y khoa -> CHẶN
        $beforeApproval = app(PublishContentGateService::class)->evaluate($article->fresh(), true);
        $this->assertFalse($beforeApproval['passed']);
        $this->assertContains('medical_reviewer_required', collect($beforeApproval['checks'])->where('passed', false)->pluck('key')->all());

        // Duyệt y khoa cho riêng bài này -> ĐẬU
        $article->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');
        $afterApproval = app(PublishContentGateService::class)->evaluate($article->fresh(), true);
        $this->assertTrue($afterApproval['passed']);
        $this->assertTrue($article->fresh()->hasValidMedicalApproval());

        // Sửa nội dung sau khi duyệt -> tự động hủy duyệt, CHẶN đăng cho đến khi duyệt lại
        $article->update([
            'content' => '<h2>Lưu ý sau nhổ răng</h2><p>Nội dung đã bị chỉnh sửa sau khi bác sĩ duyệt.</p>',
        ]);

        $freshAfterEdit = $article->fresh();
        $this->assertFalse($freshAfterEdit->hasValidMedicalApproval());
        $this->assertNull($freshAfterEdit->medical_approved_at);
        $this->assertEquals(ArticleStatus::REVIEW, $freshAfterEdit->status);

        $afterEditGate = app(PublishContentGateService::class)->evaluate($freshAfterEdit, true);
        $this->assertFalse($afterEditGate['passed']);
        $this->assertContains('medical_reviewer_required', collect($afterEditGate['checks'])->where('passed', false)->pluck('key')->all());
    }

    // -------------------------------------------------------------------------
    // 10. evidence_quote phải được code kiểm tra là có thật trong bài
    // -------------------------------------------------------------------------

    public function test_qa_validation_verifies_evidence_quote_exists_in_article(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'vệ sinh răng miệng',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách vệ sinh răng miệng đúng chuẩn',
            'slug' => 've-sinh-rang-mieng',
            'content' => '<h2>Đánh răng đúng cách</h2><p>Nên chải răng nhẹ nhàng 2 lần mỗi ngày bằng bàn chải lông mềm.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);

        $mockAgent = Mockery::mock(QAValidationAgent::class);
        $mockAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::QA_VALIDATION,
            data: [
                'score' => 96,
                'passed' => true,
                'qa_report' => [
                    'checks' => [
                        [
                            'key' => 'real_quote_check',
                            'passed' => true,
                            'evidence_quote' => 'chải răng nhẹ nhàng 2 lần mỗi ngày',
                        ],
                        [
                            'key' => 'hallucinated_quote_check',
                            'passed' => true,
                            'evidence_quote' => 'đoạn trích này hoàn toàn do AI bịa ra không có trong bài',
                        ],
                    ],
                ],
            ],
            tokens: 150
        ));

        (new QAValidationJob($article->id))->handle(
            $mockAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $fresh = $article->fresh();
        $verification = data_get($fresh->ai_qa_report, 'evidence_verification');

        $this->assertFalse(data_get($fresh->ai_qa_report, 'passed'), 'AI bịa evidence_quote thì ai_qa_report.passed phải bị hạ về false');
        $this->assertFalse($verification['all_quotes_valid']);
        $this->assertEquals(2, $verification['total_quotes_checked']);
        $this->assertEquals(1, $verification['verified_count']);
        $this->assertCount(1, $verification['invalid_quotes']);
    }

    // -------------------------------------------------------------------------
    // 11. post_writing_fact_check rớt thì chặn đăng trên mọi kênh
    // -------------------------------------------------------------------------

    public function test_failed_post_writing_fact_check_blocks_publishing_across_channels(): void
    {
        $this->brand->update([
            'eeat_credentials' => ['content_reviewer' => 'BS.CKI Nguyễn Văn An'],
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'niềng răng thẩm mỹ',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Tìm hiểu niềng răng thẩm mỹ',
            'slug' => 'nieng-rang-tham-my',
            'content' => '<h2>Giới thiệu</h2><p>Nội dung chuẩn bị xuất bản.</p>',
            'status' => ArticleStatus::APPROVED,
            'pipeline_status' => [
                'post_writing_fact_check' => [
                    'passed' => false,
                    'critical_errors' => ['Phát hiện số liệu không khớp hồ sơ doanh nghiệp'],
                    'claim_violations' => [['type' => 'prohibited_absolute_claim', 'message' => 'Tuyên bố phóng đại']],
                ],
            ],
        ]);
        $article->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');

        $gateResult = app(PublishContentGateService::class)->evaluate($article->fresh(), true);
        $this->assertFalse($gateResult['passed']);
        $this->assertContains('post_writing_fact_check_passed', collect($gateResult['checks'])->where('passed', false)->pluck('key')->all());

        // Chặn trên PushToWordPressAction
        $this->expectException(\DomainException::class);
        app(PushToWordPressAction::class)->handle($article->fresh());
    }

    // -------------------------------------------------------------------------
    // 12. Bài "top" thiếu nguồn -> chờ chọn tiêu đề mới & không chấm điểm keyword theo chữ "top"
    // -------------------------------------------------------------------------

    public function test_top_article_without_sources_awaits_title_selection_and_scores_keyword_without_top(): void
    {
        Queue::fake([GenerateArticleJob::class]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top 5 nha khoa uy tín quận 1',
            'status' => KeywordStatus::PROCESSING,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Bài viết: top 5 nha khoa uy tín quận 1',
            'slug' => 'top-5-nha-khoa-uy-tin-quan-1',
            'status' => ArticleStatus::DRAFT,
        ]);

        $mockOutlineAgent = Mockery::mock(OutlineAgent::class);
        $mockOutlineAgent->shouldNotReceive('execute');

        (new GenerateOutlineJob($kw->id, $article->id))->handle(
            $mockOutlineAgent,
            app(ArticlePipelineService::class)
        );

        $fresh = $article->fresh();
        $this->assertEquals(ArticleStatus::REVIEW, $fresh->status);
        $this->assertTrue((bool) data_get($fresh->pipeline_status, 'awaiting_title_selection'));
        $this->assertNotEmpty(data_get($fresh->pipeline_status, 'suggested_title_alternatives', []));
        Queue::assertNotPushed(GenerateArticleJob::class);

        // Khi người dùng đổi sang tiêu đề trung thực (không còn chữ "top"), chấm điểm keyword KHÔNG bị phạt vì thiếu chữ "top"
        $fresh->update([
            'title' => 'Tiêu chí lựa chọn nha khoa uy tín quận 1 an toàn và minh bạch',
            'content' => '<h2>Tiêu chí đánh giá nha khoa uy tín quận 1</h2><p>Khi tìm kiếm nha khoa uy tín quận 1, khách hàng cần kiểm tra giấy phép hoạt động của Sở Y tế.</p>',
            'word_count' => 900,
        ]);

        $report = app(ArticleQualityReportService::class)->generate($fresh->fresh());
        $kwTitleCheck = collect($report->checks)->firstWhere('key', 'keyword_in_title');
        $kwParaCheck = collect($report->checks)->firstWhere('key', 'keyword_in_first_paragraph');

        $this->assertTrue((bool) ($kwTitleCheck['passed'] ?? false), 'Không được phạt keyword_in_title vì đã bỏ chữ "top" khi thiếu nguồn');
        $this->assertTrue((bool) ($kwParaCheck['passed'] ?? false), 'Không được phạt keyword_in_first_paragraph vì đã bỏ chữ "top" khi thiếu nguồn');
    }

    // -------------------------------------------------------------------------
    // 13. Bài viết HỢP LỆ đầy đủ xác minh phải ĐẬU mọi gate & đăng được qua kênh
    // -------------------------------------------------------------------------

    public function test_valid_fully_verified_article_passes_all_gates_and_publishes(): void
    {
        Http::fake([
            'https://nhakhoasmile.vn/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
            'https://example-webhook.test/publish' => Http::response([
                'id' => 'ext-999',
                'url' => 'https://example-webhook.test/posts/boc-rang-su-zirconia',
            ], 200),
        ]);

        $this->brand->update([
            'business_profile' => [
                'address' => '123 Lê Lợi, Quận 1, TP.HCM',
                'pricing_info' => 'Bọc răng sứ Zirconia: 3.500.000 - 4.500.000 VNĐ/răng',
                'warranty_policy' => 'Bảo hành chính hãng 10 năm theo thẻ điện tử.',
            ],
            'eeat_credentials' => [
                'operating_license' => '01234/HCM-GPHĐ',
                'content_reviewer' => 'BS.CKI Nguyễn Văn An',
                'verified_claims' => [
                    [
                        'claim' => 'Bảo hành chính hãng 10 năm',
                        'evidence' => 'Chính sách bảo hành số BH-2026-01',
                        'verified_by' => 'BS.CKI Nguyễn Văn An',
                    ],
                ],
            ],
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ zirconia',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $validArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Bảng giá bọc răng sứ Zirconia chuẩn y khoa',
            'seo_title' => 'Bảng giá bọc răng sứ Zirconia mới nhất tại Smile',
            'seo_description' => 'Tham khảo bảng giá bọc răng sứ Zirconia minh bạch, quy trình chuẩn y khoa và chính sách bảo hành chính hãng 10 năm.',
            'slug' => 'boc-rang-su-zirconia',
            'content' => '<h2>Chi phí bọc răng sứ Zirconia</h2><p>Tại phòng khám, bọc răng sứ Zirconia có mức giá từ 3.500.000 - 4.500.000 VNĐ/răng tùy tình trạng răng.</p><h2>Chính sách bảo hành và pháp lý</h2><p>Phòng khám hoạt động theo giấy phép số 01234/HCM-GPHĐ và áp dụng bảo hành chính hãng 10 năm.</p><h2>Lưu ý y khoa</h2><p>Thông tin mang tính tham khảo, vui lòng thăm khám trực tiếp với bác sĩ chuyên khoa.</p>',
            'word_count' => 950,
            'seo_score' => 90,
            'status' => ArticleStatus::APPROVED,
            'pipeline_status' => [
                'post_writing_fact_check' => [
                    'passed' => true,
                    'is_clean' => true,
                    'critical_errors' => [],
                    'claim_violations' => [],
                ],
            ],
        ]);
        $validArticle->approveMedicalReview($this->user->id, 'BS.CKI Nguyễn Văn An');
        $validArticle->refresh();

        $gateResult = app(PublishContentGateService::class)->evaluate($validArticle, true);
        $this->assertTrue($gateResult['passed'], 'Bài hợp lệ phải ĐẬU PublishContentGateService: '.implode('; ', $gateResult['blocking_errors']));

        $preflight = app(WordPressPreflightCheckService::class)->runAll($validArticle, $this->wpSite);
        $this->assertTrue($preflight['passed'], 'Bài hợp lệ phải ĐẬU WordPressPreflightCheckService');

        $webhookChannel = PublishingChannel::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'platform' => PublishingChannel::PLATFORM_WEBHOOK,
            'name' => 'Custom Webhook',
            'site_url' => 'https://example-webhook.test/publish',
            'credentials' => ['webhook_url' => 'https://example-webhook.test/publish'],
            'is_active' => true,
        ]);

        $publishResult = app(PublishingChannelManager::class)->publish($webhookChannel, $validArticle);
        $this->assertTrue($publishResult['success'], 'Bài hợp lệ phải ĐĂNG ĐƯỢC qua PublishingChannelManager');
    }
}
