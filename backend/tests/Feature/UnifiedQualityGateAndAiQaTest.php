<?php

namespace Tests\Feature;

use App\Agents\QAValidationAgent;
use App\DTOs\AgentResultDTO;
use App\Enums\AgentType;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\AI\QAValidationJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WordPressSite;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Article\ArticlePipelineService;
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
        $mockAgent->shouldReceive('execute')->once()->andReturnUsing(function (array $ctx) use (&$capturedContext) {
            $capturedContext = $ctx;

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
    }
}
