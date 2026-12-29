<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\CreditTransactionType;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Models\Article;
use App\Models\CreditTransaction;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Billing\CreditLedgerService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RecoverLegacyPlaceholderArticlesTest extends TestCase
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
            'name' => 'Recovery Tenant',
            'slug' => 'recovery-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'recovery@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Recovery Workspace',
            'slug' => 'recovery-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Smile Dental',
            'domain' => 'smiledental.vn',
            'url' => 'https://smiledental.vn',
            'niche' => 'Nha khoa',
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

    public function test_dry_run_makes_no_changes_and_real_run_is_strictly_idempotent(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ thẩm mỹ giá bao nhiêu',
            'status' => KeywordStatus::PROCESSING,
            'scheduled_at' => now()->addDay(),
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Bài viết: bọc răng sứ thẩm mỹ giá bao nhiêu',
            'slug' => 'boc-rang-su-placeholder',
            'content' => '<h1>bọc răng sứ</h1><p>Nội dung đang được khởi tạo hàng loạt bởi AI Content Pipeline...</p>',
            'status' => ArticleStatus::APPROVED,
            'scheduled_publish_at' => now()->addHours(2),
        ]);

        // Giả lập giao dịch trừ 18 credit gốc
        $originalTx = $this->creditLedger->deductCredits(
            workspace: $this->workspace,
            amount: 18,
            referenceType: 'bulk_batch_article',
            referenceId: $article->id,
            idempotencyKey: 'legacy:deduct:'.$article->id,
            fromReserved: false
        );

        $this->assertEquals(982, $this->creditLedger->getOrCreateAccount($this->workspace)->fresh()->available_credits);

        // 1. Chạy --dry-run -> KHÔNG thay đổi gì trên DB
        $exitDry = Artisan::call('seo:recover-legacy-placeholders', ['--dry-run' => true]);
        $this->assertEquals(0, $exitDry);
        $this->assertEquals(ArticleStatus::APPROVED, $article->fresh()->status);
        $this->assertNotNull($article->fresh()->scheduled_publish_at);
        $this->assertEquals(KeywordStatus::PROCESSING, $kw->fresh()->status);
        $this->assertNotNull($kw->fresh()->scheduled_at);
        $this->assertEquals(982, $this->creditLedger->getOrCreateAccount($this->workspace)->fresh()->available_credits);

        // 2. Chạy thật lần 1 -> draft, gỡ lịch, hoàn +18 bằng giao dịch mới (giữ nguyên giao dịch cũ), keyword pending & scheduled_at = null
        $exitRun1 = Artisan::call('seo:recover-legacy-placeholders');
        $this->assertEquals(0, $exitRun1);

        $this->assertEquals(ArticleStatus::DRAFT, $article->fresh()->status);
        $this->assertNull($article->fresh()->scheduled_publish_at);
        $this->assertEquals(KeywordStatus::PENDING, $kw->fresh()->status);
        $this->assertNull($kw->fresh()->scheduled_at);
        $this->assertEquals(1000, $this->creditLedger->getOrCreateAccount($this->workspace)->fresh()->available_credits);
        $this->assertDatabaseHas('credit_transactions', ['id' => $originalTx->id]); // Giao dịch cũ còn nguyên
        $this->assertEquals(1, CreditTransaction::where('type', CreditTransactionType::RELEASE_REFUND)->count());

        // 3. Chạy thật lần 2 -> KHÔNG hoàn credit lần 2 (idempotent tuyệt đối)
        $exitRun2 = Artisan::call('seo:recover-legacy-placeholders');
        $this->assertEquals(0, $exitRun2);
        $this->assertEquals(1000, $this->creditLedger->getOrCreateAccount($this->workspace)->fresh()->available_credits);
        $this->assertEquals(1, CreditTransaction::where('type', CreditTransactionType::RELEASE_REFUND)->count());
    }
}
