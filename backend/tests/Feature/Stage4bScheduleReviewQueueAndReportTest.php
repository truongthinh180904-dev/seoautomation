<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\Keywords\ProcessKeywordBatchJob;
use App\Jobs\Publishing\PublishToWordPressJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\BulkBatch;
use App\Models\BulkBatchItem;
use App\Models\DailyProductionReport;
use App\Models\Keyword;
use App\Models\Schedule;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Queue\JobDispatcherService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Stage4bScheduleReviewQueueAndReportTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $adminUser;

    protected User $viewerUser;

    protected Workspace $workspace;

    protected Website $techWebsite;

    protected Website $medicalWebsite;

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
            'name' => 'Stage4b Tenant',
            'slug' => 'stage4b-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'name' => 'Admin Approver',
            'email' => 'admin-4b@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->viewerUser = User::factory()->create([
            'name' => 'Viewer User',
            'email' => 'viewer-4b@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::VIEWER,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->adminUser->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Stage4b Workspace',
            'slug' => 'stage4b-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->adminUser->update(['default_workspace_id' => $this->workspace->id]);
        $this->viewerUser->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->adminUser->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->viewerUser->id,
            'role' => WorkspaceMemberRole::VIEWER,
            'is_active' => true,
        ]);

        $this->techWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Tech Blog VN',
            'domain' => 'techblog4b.vn',
            'url' => 'https://techblog4b.vn',
            'niche' => 'Công nghệ phần mềm',
        ]);
        BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'brand_name' => 'Tech Blog VN',
            'industry_key' => 'technology',
            'is_default' => true,
        ]);

        $this->medicalWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa An Tâm',
            'domain' => 'nhakhoaantam4b.vn',
            'url' => 'https://nhakhoaantam4b.vn',
            'niche' => 'Nha khoa y tế',
        ]);
        BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->medicalWebsite->id,
            'brand_name' => 'Nha Khoa An Tâm',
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

    public function test_unapproved_article_at_publish_time_is_not_published_and_rescheduled_to_next_slot(): void
    {
        Queue::fake([PublishToWordPressJob::class]);

        WebsiteAutomationRule::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->medicalWebsite->id,
            'autopilot_mode' => 'semi_auto',
            'publish_schedule_hours' => ['08:30', '14:00', '20:00'],
            'publish_days_of_week' => [1, 2, 3, 4, 5, 6, 7],
            'production_lead_days' => 4,
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->medicalWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'chăm sóc sau cấy ghép implant',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $dueTime = now()->subMinutes(5);
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->medicalWebsite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->adminUser->id,
            'title' => 'Chăm sóc sau cấy ghép implant',
            'slug' => 'cham-soc-sau-cay-ghep-implant',
            'content' => '<h2>Hướng dẫn chăm sóc</h2><p>Vệ sinh nhẹ nhàng theo hướng dẫn bác sĩ.</p>',
            'status' => ArticleStatus::REVIEW, // Chưa duyệt!
            'scheduled_publish_at' => $dueTime,
        ]);

        Artisan::call('seo:process-autopilot-publish', ['--website' => $this->medicalWebsite->id]);

        Queue::assertNotPushed(PublishToWordPressJob::class);

        $fresh = $article->fresh();
        $this->assertNull($fresh->published_at, 'Bài chưa duyệt tuyệt đối không được đăng');
        $this->assertTrue($fresh->scheduled_publish_at->gt(now()), 'Bài chưa duyệt phải được dời sang lịch đăng kế tiếp');
        $this->assertEquals(1, (int) data_get($fresh->pipeline_status, 'rescheduled_unapproved.count'));
    }

    public function test_bulk_approve_blocks_high_risk_industry_and_allows_low_risk(): void
    {
        $kwTech = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'tối ưu database postgresql',
            'status' => KeywordStatus::COMPLETED,
        ]);
        $techArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'keyword_id' => $kwTech->id,
            'user_id' => $this->adminUser->id,
            'title' => 'Tối ưu database PostgreSQL',
            'slug' => 'toi-uu-postgresql',
            'content' => '<h2>Index cơ bản</h2><p>Dùng B-Tree index hợp lý.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);

        $kwMed = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->medicalWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'viêm nha chu có nguy hiểm không',
            'status' => KeywordStatus::COMPLETED,
        ]);
        $medArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->medicalWebsite->id,
            'keyword_id' => $kwMed->id,
            'user_id' => $this->adminUser->id,
            'title' => 'Viêm nha chu có nguy hiểm không',
            'slug' => 'viem-nha-chu',
            'content' => '<h2>Dấu hiệu nhận biết</h2><p>Chảy máu chân răng kéo dài.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);

        Sanctum::actingAs($this->adminUser);

        // 1. Review queue gắn can_bulk_approve = false cho bài ngành healthcare (high) và true cho technology (low)
        $queueRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->getJson('/api/v1/articles/review-queue');
        $queueRes->assertOk();
        $queueItems = collect($queueRes->json('data'));
        $this->assertFalse($queueItems->firstWhere('id', $medArticle->id)['can_bulk_approve']);
        $this->assertTrue($queueItems->firstWhere('id', $techArticle->id)['can_bulk_approve']);

        // 2. Bulk approve có chứa bài ngành rủi ro cao -> 422 bị chặn hoàn toàn
        $blockedRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/articles/bulk-approve', [
                'article_ids' => [$techArticle->id, $medArticle->id],
            ]);
        $blockedRes->assertStatus(422)
            ->assertJsonPath('high_risk_article_ids.0', $medArticle->id);
        $this->assertEquals(ArticleStatus::REVIEW, $medArticle->fresh()->status);

        // 3. Viewer không có quyền -> 403
        Sanctum::actingAs($this->viewerUser);
        $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/articles/bulk-approve', ['article_ids' => [$techArticle->id]])
            ->assertStatus(403);

        // 4. Admin duyệt hàng loạt bài rủi ro thấp -> 200 OK
        Sanctum::actingAs($this->adminUser);
        $okRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/articles/bulk-approve', [
                'article_ids' => [$techArticle->id],
            ]);
        $okRes->assertOk()->assertJsonPath('approved_ids.0', $techArticle->id);
        $this->assertEquals(ArticleStatus::APPROVED, $techArticle->fresh()->status);
        $this->assertEquals($this->adminUser->id, $techArticle->fresh()->reviewed_by);
    }

    public function test_schedules_table_and_4_day_lead_time_feed_unified_pipeline(): void
    {
        Queue::fake([ProcessKeywordBatchJob::class]);

        // 1. Bản ghi trong bảng `schedules` đến hạn -> phải tạo keyword vào chung pipeline
        $schedule = Schedule::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'name' => 'Lịch viết tự động bảng schedules',
            'type' => 'keyword_batch',
            'scheduled_at' => now()->subMinute(),
            'is_recurring' => false,
            'status' => 'active',
            'config' => ['keywords' => ['tự động hóa ci cd laravel']],
            'created_by' => $this->adminUser->id,
        ]);

        // 2. Keyword có lịch đăng sau 3 ngày (trong vùng viết trước 4 ngày) -> phải được đẩy viết ngay
        $leadKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'kiến trúc queue redis horizon',
            'status' => KeywordStatus::PENDING,
            'scheduled_at' => now()->addDays(3),
        ]);

        // 3. Keyword có lịch đăng sau 10 ngày (ngoài vùng 4 ngày) -> CHƯA đẩy viết
        $farKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'kế hoạch tháng sau',
            'status' => KeywordStatus::PENDING,
            'scheduled_at' => now()->addDays(10),
        ]);

        $dispatched = app(JobDispatcherService::class)->dispatchScheduledKeywords();

        $this->assertEquals(2, $dispatched, 'Phải dispatch cả keyword từ bảng schedules và keyword trong vùng viết trước 4 ngày');
        $this->assertEquals('completed', $schedule->fresh()->status);
        $this->assertEquals(KeywordStatus::PROCESSING, $leadKw->fresh()->status);
        $this->assertEquals(KeywordStatus::PENDING, $farKw->fresh()->status);
        Queue::assertPushed(ProcessKeywordBatchJob::class, 1);
    }

    public function test_daily_production_report_command_aggregates_all_5_sections(): void
    {
        $batch = BulkBatch::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'name' => 'Daily Report Batch',
            'total_items' => 2,
            'completed_items' => 1,
            'skipped_items' => 1,
            'credits_reserved' => 0,
            'credits_settled' => 20,
            'status' => 'completed',
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'top 10 công cụ monitor',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->adminUser->id,
            'title' => 'Tiêu chí lựa chọn công cụ monitor uy tín',
            'slug' => 'tieu-chi-cong-cu-monitor',
            'focus_keyword' => 'top 10 công cụ monitor',
            'status' => ArticleStatus::REVIEW,
            'ai_cost_usd' => 0.12,
            'pipeline_status' => [
                'autonomous_rewrite' => [
                    'original_title' => 'top 10 công cụ monitor',
                    'rewritten_title' => 'Tiêu chí lựa chọn công cụ monitor uy tín',
                    'rewrite_reason' => 'Thiếu verified_entities cho bài Top',
                ],
                'missing_data_notices' => ['Thiếu pricing_info trong Hồ sơ Thương hiệu.'],
            ],
        ]);

        BulkBatchItem::create([
            'bulk_batch_id' => $batch->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'keyword_id' => $kw->id,
            'article_id' => $article->id,
            'slot_index' => 0,
            'original_keyword' => 'top 10 công cụ monitor',
            'rewritten_title' => 'Tiêu chí lựa chọn công cụ monitor uy tín',
            'rewrite_reason' => 'Thiếu verified_entities cho bài Top',
            'status' => BulkBatchItem::STATUS_COMPLETED,
            'credits_settled' => 20,
        ]);

        BulkBatchItem::create([
            'bulk_batch_id' => $batch->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->techWebsite->id,
            'slot_index' => 1,
            'original_keyword' => 'từ khóa bị trùng lặp',
            'skip_reason' => 'duplicate_keyword_or_intent',
            'status' => BulkBatchItem::STATUS_SKIPPED,
        ]);

        Artisan::call('seo:send-daily-production-report', ['--workspace' => $this->workspace->id]);

        $report = DailyProductionReport::where('workspace_id', $this->workspace->id)->first();
        $this->assertNotNull($report);
        $this->assertEquals(1, $report->summary['completed_count']);
        $this->assertEquals(1, $report->summary['rewritten_count']);
        $this->assertEquals(1, $report->summary['skipped_count']);
        $this->assertEquals(1, $report->summary['pending_review_count']);
        $this->assertEquals(1, $report->summary['missing_business_data_count']);
    }
}
