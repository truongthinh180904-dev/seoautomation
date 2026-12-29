<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\Bulk\ProcessBulkBatchJob;
use App\Jobs\SERP\SerpResearchJob;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\BulkBatch;
use App\Models\BulkBatchItem;
use App\Models\CompetitorAnalysis;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Billing\CreditLedgerService;
use App\Services\Bulk\AutonomousDataRecoveryService;
use App\Services\Bulk\BulkGenerationService;
use App\Services\Cost\ArticleCostGuardService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Stage4aBulkPipelineAndDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected Website $website;

    protected CreditLedgerService $creditLedger;

    protected BulkGenerationService $bulkService;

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
        $this->bulkService = app(BulkGenerationService::class);

        $this->tenant = Tenant::create([
            'name' => 'Stage4a Tenant',
            'slug' => 'stage4a-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'stage4a@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Stage4a Workspace',
            'slug' => 'stage4a-workspace',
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
            'name' => 'Cloud Tech VN',
            'domain' => 'cloudtech.vn',
            'url' => 'https://cloudtech.vn',
            'niche' => 'Công nghệ phần mềm',
        ]);

        $account = $this->creditLedger->getOrCreateAccount($this->workspace);
        $account->update(['available_credits' => 1000, 'reserved_credits' => 0]);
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

    public function test_bulk_batch_is_idempotent_and_never_creates_duplicate_articles_or_double_charges(): void
    {
        Queue::fake([ProcessBulkBatchJob::class, SerpResearchJob::class]);

        $batch = $this->bulkService->createBatch($this->workspace, $this->website, [
            'name' => 'Idempotency Batch',
            'keywords' => ['triển khai kubernetes production', 'giám sát prometheus grafana'],
        ], $this->user);

        // Chạy processBatch 2 lần liên tiếp (mô phỏng job retry)
        $this->bulkService->processBatch($batch);
        $this->bulkService->processBatch($batch->fresh());

        $this->assertDatabaseCount('articles', 2);
        Queue::assertPushed(SerpResearchJob::class, 2);

        // Gọi markItemCompleted 2 lần cho cùng 1 bài -> chỉ trừ tiền 1 lần duy nhất
        $article = Article::firstOrFail();
        $this->bulkService->markItemCompleted($article);
        $this->bulkService->markItemCompleted($article->fresh());

        $batch->refresh();
        $this->assertEquals(1, $batch->completed_items);
        $this->assertEquals(20, $batch->credits_settled);
        $this->assertEquals(20, $batch->credits_reserved);

        $account = $this->creditLedger->getOrCreateAccount($this->workspace)->fresh();
        $this->assertEquals(960, $account->available_credits); // 1000 - 40 reserved
        $this->assertEquals(20, $account->reserved_credits);   // chỉ còn 1 bài chưa xong
    }

    public function test_batch_cost_cap_accounts_for_parallel_running_jobs(): void
    {
        Queue::fake([ProcessBulkBatchJob::class, SerpResearchJob::class]);
        config(['ai_costs.max_cost_per_article_usd' => 0.50]);

        // Tạo lô 3 bài nhưng ép trần lô = 1.00 USD (chỉ đủ cho 2 job song song giữ chỗ 0.50 + 0.50)
        $batch = $this->bulkService->createBatch($this->workspace, $this->website, [
            'name' => 'Parallel Budget Cap Batch',
            'keywords' => ['chủ đề cloud 1', 'chủ đề cloud 2', 'chủ đề cloud 3'],
            'max_cost_usd' => 1.00,
        ], $this->user);

        $this->bulkService->processBatch($batch);

        $batch->refresh();
        $this->assertEquals(1.00, (float) $batch->reserved_cost_usd);
        $this->assertDatabaseCount('articles', 2);
        $this->assertEquals(1, $batch->skipped_items);

        $skipped = BulkBatchItem::where('bulk_batch_id', $batch->id)
            ->where('status', BulkBatchItem::STATUS_SKIPPED)
            ->first();
        $this->assertNotNull($skipped);
        $this->assertEquals('batch_cost_cap_exceeded', $skipped->skip_reason);

        // Credit của bài bị skip (20 credit) phải được hoàn lại ngay
        $account = $this->creditLedger->getOrCreateAccount($this->workspace)->fresh();
        $this->assertEquals(960, $account->available_credits); // 1000 - 60 + 20 hoàn
    }

    public function test_batch_skips_duplicate_keyword_or_intent_and_respects_max_2_replacements_per_slot(): void
    {
        Queue::fake([ProcessBulkBatchJob::class, SerpResearchJob::class]);

        // Tạo sẵn 1 bài viết về "triển khai docker compose"
        $existingKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'triển khai docker compose',
            'status' => 'completed',
        ]);
        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $existingKw->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng dẫn triển khai docker compose mới nhất 2026',
            'slug' => 'trien-khai-docker-compose',
            'focus_keyword' => 'triển khai docker compose',
            'search_intent' => 'informational',
            'status' => ArticleStatus::PUBLISHED,
        ]);

        $batch = $this->bulkService->createBatch($this->workspace, $this->website, [
            'name' => 'Dedup Batch',
            'keywords' => [
                'hướng dẫn triển khai docker compose chi tiết', // Trùng topic + intent với bài đã có
                'kiến trúc event driven kafka',                 // Mới hoàn toàn
            ],
        ], $this->user);

        // Thêm 1 item thay thế có replacement_attempt = 3 (> MAX_REPLACEMENTS_PER_SLOT = 2)
        $kwExtra = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'từ khóa thay thế lần 3',
            'status' => 'pending',
        ]);
        BulkBatchItem::create([
            'bulk_batch_id' => $batch->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kwExtra->id,
            'slot_index' => 0,
            'replacement_attempt' => 3,
            'original_keyword' => 'từ khóa thay thế lần 3',
            'effective_keyword' => 'từ khóa thay thế lần 3',
            'status' => BulkBatchItem::STATUS_PENDING,
            'credits_reserved' => 0,
        ]);

        $this->bulkService->processBatch($batch);

        $skippedReasons = BulkBatchItem::where('bulk_batch_id', $batch->id)
            ->where('status', BulkBatchItem::STATUS_SKIPPED)
            ->pluck('skip_reason')
            ->all();

        $this->assertTrue(collect($skippedReasons)->contains(fn ($r) => str_starts_with((string) $r, 'duplicate_keyword_or_intent')));
        $this->assertContains('max_slot_replacements_exceeded', $skippedReasons);
        Queue::assertPushed(SerpResearchJob::class, 1);
    }

    public function test_usefulness_policy_and_autonomous_title_rewrite_with_post_rewrite_dedup(): void
    {
        $brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Cloud Tech VN',
            'industry_key' => 'technology',
            'is_default' => true,
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top 10 phần mềm quản lý dự án',
            'status' => 'processing',
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Top 10 phần mềm quản lý dự án',
            'slug' => 'top-10-phan-mem-quan-ly-du-an',
            'focus_keyword' => 'top 10 phần mềm quản lý dự án',
            'status' => ArticleStatus::DRAFT,
        ]);

        $recoveryService = app(AutonomousDataRecoveryService::class);

        // 1. Khi 0 fact và 0 nguồn crawl -> kể cả đổi tiêu đề sang informational vẫn KHÔNG đủ viết bài có ích -> SKIP
        $resSkip = $recoveryService->attemptRecoveryForArticle($article, $brand, null, allowLiveExtraScan: false);
        $this->assertEquals('skip', $resSkip['action']);
        $this->assertStringStartsWith('insufficient_data_after_rewrite', (string) $resSkip['skip_reason']);

        // 2. Thêm 1 verified fact -> bài Top vẫn thiếu verified_entities, nhưng tự đổi sang tiêu đề tiêu chí chọn (informational) THÀNH CÔNG!
        ArticleFact::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'claim_text' => '70% nhóm phần mềm dùng mô hình Agile',
            'quote_text' => '70% nhóm phần mềm dùng mô hình Agile trong năm 2026.',
            'source_url' => 'https://report.org/agile',
            'source_domain' => 'report.org',
            'source_origin' => ArticleFact::ORIGIN_SERP,
            'verification_status' => ArticleFact::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);

        $resRewrite = $recoveryService->attemptRecoveryForArticle($article->fresh(), $brand, null, allowLiveExtraScan: false);
        $this->assertEquals('rewrite_title', $resRewrite['action']);
        $this->assertEquals('informational', $resRewrite['rewritten_intent']);
        $this->assertStringContainsString('Tiêu chí lựa chọn', $resRewrite['rewritten_title']);
        $this->assertNotEmpty(data_get($article->fresh()->pipeline_status, 'autonomous_rewrite.rewrite_reason'));

        // 3. Nếu đã có bài viết trùng với tiêu đề sau khi đổi -> tự động SKIP (duplicate_after_title_rewrite)
        $kw2 = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top 5 phần mềm quản lý dự án tốt nhất',
            'status' => 'processing',
        ]);
        $article2 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw2->id,
            'user_id' => $this->user->id,
            'title' => 'Top 5 phần mềm quản lý dự án tốt nhất',
            'slug' => 'top-5-phan-mem-quan-ly-du-an',
            'focus_keyword' => 'top 5 phần mềm quản lý dự án tốt nhất',
            'status' => ArticleStatus::DRAFT,
        ]);

        $resDupAfterRewrite = $recoveryService->attemptRecoveryForArticle($article2, $brand, null, allowLiveExtraScan: false);
        $this->assertEquals('skip', $resDupAfterRewrite['action']);
        $this->assertStringStartsWith('duplicate_after_title_rewrite', (string) $resDupAfterRewrite['skip_reason']);
    }

    public function test_default_batch_cost_cap_equals_items_times_per_article_cap_and_lead_days_is_4(): void
    {
        Queue::fake([ProcessBulkBatchJob::class]);
        config(['ai_costs.max_cost_per_article_usd' => 0.50]);

        $batch = $this->bulkService->createBatch($this->workspace, $this->website, [
            'name' => 'Default Cap & Lead Days',
            'keywords' => ['kw alpha', 'kw beta', 'kw gamma', 'kw delta'],
        ], $this->user);

        $this->assertEquals(2.00, (float) $batch->max_cost_usd); // 4 * 0.50
        $this->assertEquals(4, (int) $batch->lead_days);
    }
}
