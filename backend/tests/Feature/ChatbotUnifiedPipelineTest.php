<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\Bulk\ProcessBulkBatchJob;
use App\Jobs\SERP\SerpResearchJob;
use App\Models\Article;
use App\Models\BulkBatch;
use App\Models\Conversation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Billing\CreditLedgerService;
use App\Services\Chatbot\AuraBulkPlanService;
use App\Services\Quality\PublishContentGateService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatbotUnifiedPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected Website $website;

    protected CreditLedgerService $creditLedger;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();

        $this->seed(PlanSeeder::class);
        $this->creditLedger = app(CreditLedgerService::class);

        $this->tenant = Tenant::create([
            'name' => 'Chatbot Unified Tenant',
            'slug' => 'chatbot-unified-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'chatbot-unified@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Chatbot Unified Workspace',
            'slug' => 'chatbot-unified-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Tech Cloud VN',
            'domain' => 'techcloud.vn',
            'url' => 'https://techcloud.vn',
            'niche' => 'Công nghệ phần mềm',
        ]);

        $account = $this->creditLedger->getOrCreateAccount($this->workspace);
        $account->update(['available_credits' => 500, 'reserved_credits' => 0]);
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

    protected function createConversation(): Conversation
    {
        return Conversation::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'title' => 'Test Unified Chat',
            'status' => 'active',
        ]);
    }

    public function test_chatbot_single_article_uses_unified_pipeline_no_template_and_is_idempotent_on_duplicate_request(): void
    {
        Queue::fake([SerpResearchJob::class]);
        Sanctum::actingAs($this->user);

        $conv = $this->createConversation();

        // Lần 1: Gửi yêu cầu viết bài đơn
        $res1 = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/conversations/{$conv->uuid}/interact", [
                'content' => 'viết bài về bảo mật kubernetes doanh nghiệp',
                'website_id' => $this->website->id,
                'chat_mode' => 'write',
            ]);

        $res1->assertSuccessful()
            ->assertJsonPath('data.metadata.actionType', 'article_queued')
            ->assertJsonPath('data.metadata.reusedExisting', false);

        $reply1 = (string) $res1->json('data.reply');
        $this->assertStringNotContainsString('Đã hoàn thiện bài viết', $reply1, 'Không được báo đã xong khi job còn đang chạy');
        $this->assertStringNotContainsString('Bước 5 - Nghiệm thu', $reply1);

        $articleId = $res1->json('data.article.id');
        $article = Article::findOrFail($articleId);
        $this->assertEquals(ArticleStatus::DRAFT, $article->status);
        $this->assertSame('', (string) $article->content, 'Không được tạo nội dung văn mẫu giả');
        $this->assertNull($article->seo_score, 'Không được gán cứng seo_score = 92');
        $this->assertNull($article->readability_score, 'Không được gán cứng readability_score = 90');
        $this->assertSame(0, (int) $article->word_count, 'Không được ép sàn word_count');
        $this->assertEquals('queued', data_get($article->pipeline_status, 'current'));

        Queue::assertPushed(SerpResearchJob::class, 1);

        // Lần 2: Gửi trùng đúng yêu cầu đó -> tái sử dụng bài đang chạy, không tạo bài thứ 2
        $res2 = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/conversations/{$conv->uuid}/interact", [
                'content' => 'viết bài về bảo mật kubernetes doanh nghiệp',
                'website_id' => $this->website->id,
                'chat_mode' => 'write',
            ]);

        $res2->assertSuccessful()
            ->assertJsonPath('data.metadata.actionType', 'article_queued')
            ->assertJsonPath('data.metadata.reusedExisting', true)
            ->assertJsonPath('data.article.id', $articleId);

        $this->assertDatabaseCount('articles', 1);
        Queue::assertPushed(SerpResearchJob::class, 1);
    }

    public function test_chatbot_single_article_error_does_not_create_fake_article_or_deduct_credits(): void
    {
        Queue::fake([SerpResearchJob::class]);
        Sanctum::actingAs($this->user);

        // Hết credit -> phải báo lỗi rõ, không tạo bài giả, không trừ credit
        $account = $this->creditLedger->getOrCreateAccount($this->workspace);
        $account->update(['available_credits' => 5, 'reserved_credits' => 0]);

        $conv = $this->createConversation();

        $res = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/conversations/{$conv->uuid}/interact", [
                'content' => 'viết bài về triển khai docker swarm',
                'website_id' => $this->website->id,
                'chat_mode' => 'write',
            ]);

        $res->assertSuccessful()
            ->assertJsonPath('data.metadata.actionType', 'article_error')
            ->assertJsonPath('data.metadata.errorCode', 'INSUFFICIENT_CREDITS')
            ->assertJsonPath('data.article', null);

        $this->assertDatabaseCount('articles', 0);
        $this->assertEquals(5, $account->fresh()->available_credits);
        Queue::assertNotPushed(SerpResearchJob::class);
    }

    public function test_chatbot_bulk_plan_confirm_uses_unified_batch_pipeline_and_is_idempotent(): void
    {
        Queue::fake([ProcessBulkBatchJob::class, SerpResearchJob::class]);

        $plan = [
            'plan_name' => 'Kế hoạch Cloud Tháng 12',
            'articles_per_day' => 2,
            'publish_hours' => ['08:30', '14:00'],
            'autopilot_mode' => 'semi_auto',
            'keywords' => [
                ['keyword' => 'kiến trúc zero trust'],
                ['keyword' => 'giám sát hệ thống opentelemetry'],
            ],
        ];

        $service = app(AuraBulkPlanService::class);

        // Xác nhận lần 1 -> tạo 1 BulkBatch, giữ 40 credit, trần lô = 2 * 0.50 = 1.00
        $res1 = $service->confirmAndSchedulePlan($plan, $this->workspace, $this->website, $this->user);
        $this->assertEquals('bulk_plan_confirmed', $res1['metadata']['actionType']);
        $this->assertFalse($res1['metadata']['reusedBatch']);
        $this->assertNotEmpty($res1['metadata']['batchUuid']);
        $this->assertStringContainsString('chưa hoàn tất', $res1['reply']);

        $this->assertDatabaseCount('bulk_batches', 1);
        $batch = BulkBatch::firstOrFail();
        $this->assertEquals(40, $batch->credits_reserved);
        $this->assertEquals(1.00, (float) $batch->max_cost_usd);

        // Gửi xác nhận trùng lần 2 -> tái sử dụng lô đang chạy, không tạo lô thứ 2 và không trừ thêm credit
        $res2 = $service->confirmAndSchedulePlan($plan, $this->workspace, $this->website, $this->user);
        $this->assertTrue($res2['metadata']['reusedBatch']);
        $this->assertEquals($batch->id, $res2['metadata']['batchId']);
        $this->assertDatabaseCount('bulk_batches', 1);

        $account = $this->creditLedger->getOrCreateAccount($this->workspace)->fresh();
        $this->assertEquals(460, $account->available_credits); // 500 - 40 đúng 1 lần
        $this->assertEquals(40, $account->reserved_credits);
    }

    public function test_price_gate_blocks_chi_phi_tham_khao_without_real_prices(): void
    {
        $kw = \App\Models\Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'dịch vụ bảo mật cloud doanh nghiệp',
            'status' => 'pending',
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Dịch vụ bảo mật cloud doanh nghiệp',
            'slug' => 'dich-vu-bao-mat-cloud',
            'seo_description' => 'Tìm hiểu chi tiết quy trình triển khai và chi phí tham khảo 2026.',
            'content' => '<h2>Tổng quan</h2><p>Giải pháp bảo mật cloud giúp bảo vệ dữ liệu doanh nghiệp.</p>',
            'status' => ArticleStatus::DRAFT,
        ]);

        $gate = app(PublishContentGateService::class)->evaluate($article);
        $priceCheck = collect($gate['checks'])->firstWhere('key', 'price_promise_verified');

        $this->assertFalse($gate['passed']);
        $this->assertFalse($priceCheck['passed'], 'Gate giá phải chặn cụm "chi phí tham khảo" khi bài không có số liệu giá thật');
    }
}
