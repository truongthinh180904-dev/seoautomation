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
use App\Jobs\Bulk\ProcessBulkBatchJob;
use App\Jobs\Publishing\PublishToWordPressJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\WordPressSite;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Article\ArticlePipelineService;
use App\Services\Billing\CreditLedgerService;
use App\Services\Bulk\BulkGenerationService;
use App\Services\SEO\ArticleQualityReportService;
use App\Services\WordPress\WordPressPreflightCheckService;
use App\Services\WordPress\WordPressPublishService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class PublishingSafetyAndYmylGuardTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected WordPressSite $wpSite;

    protected Website $techWebsite;

    protected Website $ymylWebsite;

    protected Keyword $techKeyword;

    protected Keyword $ymylKeyword;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();

        $this->seed(PlanSeeder::class);

        $this->tenant = Tenant::create([
            'name' => 'Safety Tenant',
            'slug' => 'safety-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'safety@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Safety Workspace',
            'slug' => 'safety-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $account = app(CreditLedgerService::class)->getOrCreateAccount($this->workspace);
        $account->update(['available_credits' => 1000]);

        $this->wpSite = WordPressSite::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Test WP Site',
            'url' => 'https://example-wp.test',
            'api_url' => 'https://example-wp.test/wp-json',
            'username' => 'admin',
            'app_password' => 'secret-pass',
            'is_active' => true,
        ]);

        $this->techWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'wordpress_site_id' => $this->wpSite->id,
            'name' => 'Tech Blog VN',
            'domain' => 'techblog.test',
            'url' => 'https://techblog.test',
            'default_language' => 'vi',
            'niche' => 'Technology & SaaS',
        ]);

        $this->ymylWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'wordpress_site_id' => $this->wpSite->id,
            'name' => 'Nha Khoa Thẩm Mỹ Demo',
            'domain' => 'nhakhoademo.test',
            'url' => 'https://nhakhoademo.test',
            'default_language' => 'vi',
            'niche' => 'Nha khoa thẩm mỹ & Chăm sóc răng miệng',
        ]);

        BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'brand_name' => 'Nha Khoa Demo',
            'industry_key' => 'healthcare',
            'is_default' => true,
        ]);

        $this->techKeyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'user_id' => $this->user->id,
            'keyword' => 'tối ưu laravel queue',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $this->ymylKeyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'user_id' => $this->user->id,
            'keyword' => 'cấy ghép implant an toàn',
            'status' => KeywordStatus::COMPLETED,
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
    // 2. BulkGenerationService: không đăng khi bài chỉ mới có placeholder / chưa duyệt
    // -------------------------------------------------------------------------

    public function test_bulk_generation_does_not_publish_or_approve_placeholder_articles(): void
    {
        Queue::fake([ProcessBulkBatchJob::class, PublishToWordPressJob::class]);

        $bulkService = app(BulkGenerationService::class);

        $batch = $bulkService->createBatch($this->workspace, $this->techWebsite, [
            'name' => 'Bulk Auto Publish Test',
            'keywords' => ['hướng dẫn docker cơ bản', 'tối ưu laravel queue'],
            'publish_mode' => 'publish',
            'auto_publish' => true,
            'delay_seconds' => 0,
        ], $this->user);

        $bulkService->processBatch($batch);

        Queue::assertNotPushed(PublishToWordPressJob::class);

        $articles = Article::where('workspace_id', $this->workspace->id)->get();
        $this->assertCount(2, $articles);

        foreach ($articles as $article) {
            $this->assertEquals(ArticleStatus::DRAFT, $article->status);
            $this->assertEquals('draft', $article->wp_status);
            $this->assertNull($article->scheduled_publish_at);
        }
    }

    public function test_bulk_generation_scheduled_mode_does_not_publish_placeholder_articles(): void
    {
        Queue::fake([ProcessBulkBatchJob::class, PublishToWordPressJob::class]);

        $bulkService = app(BulkGenerationService::class);

        $batch = $bulkService->createBatch($this->workspace, $this->techWebsite, [
            'name' => 'Bulk Scheduled Test',
            'keywords' => ['cài đặt redis trên ubuntu'],
            'publish_mode' => 'scheduled',
            'delay_seconds' => 0,
        ], $this->user);

        $bulkService->processBatch($batch);

        Queue::assertNotPushed(PublishToWordPressJob::class);

        $article = Article::where('workspace_id', $this->workspace->id)->firstOrFail();
        $this->assertEquals(ArticleStatus::DRAFT, $article->status);
        $this->assertEquals('draft', $article->wp_status);
        $this->assertNull($article->scheduled_publish_at);
    }

    // -------------------------------------------------------------------------
    // 3. WordPressPreflightCheckService: chặn khi seo_score null hoặc nội dung placeholder
    // -------------------------------------------------------------------------

    public function test_preflight_blocks_when_seo_score_is_null(): void
    {
        Http::fake([
            'https://example-wp.test/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $this->techKeyword->id,
            'user_id' => $this->user->id,
            'title' => 'Bài viết hoàn chỉnh chưa chấm điểm SEO',
            'slug' => 'bai-viet-chua-cham-diem-seo',
            'content' => '<h2>Giới thiệu</h2><p>Đây là nội dung bài viết đầy đủ, đã biên tập kỹ lưỡng cho người đọc.</p>',
            'seo_score' => null,
            'status' => ArticleStatus::APPROVED,
        ]);

        $result = app(WordPressPreflightCheckService::class)->runAll($article, $this->wpSite);

        $this->assertFalse($result['passed']);
        $seoCheck = collect($result['checks'])->firstWhere('key', 'seo_score_threshold');
        $this->assertNotNull($seoCheck);
        $this->assertFalse($seoCheck['passed']);
    }

    public function test_preflight_blocks_when_content_is_placeholder(): void
    {
        Http::fake([
            'https://example-wp.test/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $this->techKeyword->id,
            'user_id' => $this->user->id,
            'title' => 'Bài viết placeholder',
            'slug' => 'bai-viet-placeholder',
            'content' => '<h1>Test</h1><p>Nội dung đang được khởi tạo hàng loạt bởi AI Content Pipeline...</p>',
            'seo_score' => 92,
            'status' => ArticleStatus::APPROVED,
        ]);

        $result = app(WordPressPreflightCheckService::class)->runAll($article, $this->wpSite);

        $this->assertFalse($result['passed']);
        $placeholderCheck = collect($result['checks'])->firstWhere('key', 'content_not_placeholder');
        $this->assertNotNull($placeholderCheck);
        $this->assertFalse($placeholderCheck['passed']);
    }

    // -------------------------------------------------------------------------
    // 4. Ngành YMYL: tắt tự động đăng, bắt buộc người duyệt
    // -------------------------------------------------------------------------

    public function test_ymyl_website_cannot_enable_full_auto_autopilot_mode(): void
    {
        Sanctum::actingAs($this->user);

        $res = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->putJson("/api/v1/websites/{$this->ymylWebsite->id}/automation-rules", [
                'autopilot_mode' => 'full_auto',
            ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['autopilot_mode']);
    }

    public function test_qa_validation_job_does_not_auto_approve_ymyl_article(): void
    {
        WebsiteAutomationRule::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'autopilot_mode' => 'full_auto',
            'min_qa_score_for_auto_publish' => 85,
        ]);

        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ có đau không',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'keyword_id' => $keyword->id,
            'user_id' => $this->user->id,
            'title' => 'Bọc răng sứ có đau không? Giải đáp từ chuyên gia',
            'slug' => 'boc-rang-su-co-dau-khong',
            'content' => '<h2>Bọc răng sứ có đau không</h2><p>Nội dung tư vấn y khoa chi tiết.</p>',
            'status' => ArticleStatus::REVIEW,
            'seo_score' => 95,
        ]);

        $mockAgent = Mockery::mock(QAValidationAgent::class);
        $mockAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::QA_VALIDATION,
            data: ['score' => 98, 'passed' => true, 'qa_report' => ['summary' => 'ok']],
            tokens: 100
        ));

        $mockQualityReport = Mockery::mock(ArticleQualityReportService::class);
        $mockQualityReport->shouldReceive('generate')->once();

        (new QAValidationJob($article->id))->handle(
            $mockAgent,
            $mockQualityReport,
            app(ArticlePipelineService::class)
        );

        $article->refresh();
        $this->assertEquals(ArticleStatus::REVIEW, $article->status);
        $this->assertNull($article->scheduled_publish_at);
    }

    public function test_autopilot_command_skips_ymyl_articles_without_human_approval(): void
    {
        Queue::fake([PublishToWordPressJob::class]);

        WebsiteAutomationRule::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'autopilot_mode' => 'full_auto',
            'publish_schedule_hours' => [now('Asia/Ho_Chi_Minh')->format('H:i')],
            'publish_days_of_week' => [1, 2, 3, 4, 5, 6, 7],
            'min_qa_score_for_auto_publish' => 80,
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $this->ymylKeyword->id,
            'user_id' => $this->user->id,
            'title' => 'Cấy ghép implant có an toàn không',
            'slug' => 'cay-ghep-implant-co-an-toan-khong',
            'content' => '<h2>An toàn khi cấy ghép Implant</h2><p>Thông tin tham khảo y khoa.</p>',
            'status' => ArticleStatus::APPROVED,
            'seo_score' => 95,
            'scheduled_publish_at' => now()->subMinute(),
            // Không có reviewed_by / approved_at -> chưa được người duyệt
            'reviewed_by' => null,
            'approved_at' => null,
        ]);

        Artisan::call('seo:process-autopilot-publish', ['--website' => $this->ymylWebsite->id]);

        Queue::assertNotPushed(PublishToWordPressJob::class);
        $this->assertEquals(ArticleStatus::APPROVED, $article->fresh()->status);
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_publish_job_blocks_ymyl_article_without_human_approval(): void
    {
        Http::fake([
            'https://example-wp.test/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
            'https://example-wp.test/wp-json/wp/v2/posts' => Http::response(['id' => 777, 'link' => 'https://example-wp.test/post'], 201),
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $this->ymylKeyword->id,
            'user_id' => $this->user->id,
            'title' => 'Tẩy trắng răng tại phòng khám',
            'slug' => 'tay-trang-rang-tai-phong-kham',
            'content' => '<h2>Tẩy trắng răng</h2><p>Nội dung hướng dẫn chăm sóc răng miệng đầy đủ.</p>',
            'status' => ArticleStatus::APPROVED,
            'seo_score' => 92,
            'reviewed_by' => null,
            'approved_at' => null,
        ]);

        (new PublishToWordPressJob($article->id, $this->wpSite->id))->handle(
            publishService: app(WordPressPublishService::class),
            preflight: app(WordPressPreflightCheckService::class),
            pipeline: app(ArticlePipelineService::class)
        );

        $article->refresh();
        $this->assertEquals(ArticleStatus::REVIEW, $article->status);
        $this->assertNull($article->wordpress_post_id);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/wp/v2/posts'));
    }

    public function test_publish_job_allows_ymyl_article_after_explicit_human_approval(): void
    {
        BrandKnowledgeBase::where('website_id', $this->ymylWebsite->id)->update([
            'eeat_credentials' => [
                'content_reviewer' => 'BS.CKI Nguyễn Văn An',
                'operating_license' => '01234/HCM-GPHĐ',
            ],
        ]);

        Http::fake([
            'https://example-wp.test/wp-json/wp/v2/users/me' => Http::response(['id' => 1], 200),
            'https://example-wp.test/wp-json/wp/v2/posts' => Http::response([
                'id' => 778,
                'link' => 'https://example-wp.test/tay-trang-rang-chuan-y-khoa',
            ], 201),
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->ymylWebsite->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $this->ymylKeyword->id,
            'user_id' => $this->user->id,
            'title' => 'Tẩy trắng răng chuẩn y khoa',
            'slug' => 'tay-trang-rang-chuan-y-khoa',
            'content' => '<h2>Tẩy trắng răng chuẩn y khoa</h2><p>Nội dung hướng dẫn chăm sóc răng miệng đầy đủ, đã có bác sĩ kiểm duyệt.</p>',
            'status' => ArticleStatus::APPROVED,
            'seo_score' => 92,
            'reviewed_by' => $this->user->id,
            'approved_at' => now(),
        ]);

        (new PublishToWordPressJob($article->id, $this->wpSite->id))->handle(
            publishService: app(WordPressPublishService::class),
            preflight: app(WordPressPreflightCheckService::class),
            pipeline: app(ArticlePipelineService::class)
        );

        $article->refresh();
        $this->assertEquals(ArticleStatus::PUBLISHED, $article->status);
        $this->assertEquals(778, $article->wordpress_post_id);
    }
}
