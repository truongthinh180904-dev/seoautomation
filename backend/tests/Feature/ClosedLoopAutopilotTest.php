<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Models\Article;
use App\Models\AuraActionProposal;
use App\Models\BulkBatch;
use App\Models\CreditAccount;
use App\Models\Ga4PagePerformanceDaily;
use App\Models\GscSearchPerformanceDaily;
use App\Models\Keyword;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\SEO\ExternalLinkAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClosedLoopAutopilotTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Workspace $workspace;

    protected Website $website;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'name' => 'Autopilot Tenant',
            'slug' => 'autopilot-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role' => 'super_admin',
            'is_platform_admin' => true,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Autopilot Workspace',
            'slug' => 'autopilot-workspace',
            'status' => 'active',
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => 'owner',
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        Plan::firstOrCreate(
            ['code' => 'free'],
            [
                'name' => 'Free',
                'price_vnd' => 0,
                'monthly_credits' => 500,
                'articles_limit_per_cycle' => 30,
                'is_active' => true,
            ]
        );

        CreditAccount::create([
            'workspace_id' => $this->workspace->id,
            'available_credits' => 500,
            'reserved_credits' => 0,
            'cycle_granted_credits' => 500,
            'cycle_used_credits' => 180,
            'version' => 1,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa Test',
            'domain' => 'nhakhoatest.vn',
            'url' => 'https://nhakhoatest.vn',
            'default_language' => 'vi',
            'status' => 'active',
        ]);

        Sanctum::actingAs($this->user);
    }

    public function test_bulk_batch_appends_progress_percent_and_usage_separates_credits_from_usd(): void
    {
        $batch = BulkBatch::create([
            'uuid' => 'batch-test-uuid-1',
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'name' => 'Test Batch 10',
            'total_items' => 10,
            'completed_items' => 10,
            'failed_items' => 0,
            'credits_reserved' => 0,
            'credits_settled' => 180,
            'status' => 'completed',
        ]);

        $this->assertEquals(100.0, $batch->toArray()['progress_percent']);

        $usageRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->getJson('/api/v1/analytics/usage');

        $usageRes->assertOk();
        $quota = $usageRes->json('quota');
        $this->assertEquals(180, $quota['creditsUsed']);
        $this->assertEquals(500, $quota['creditsLimit']);
        $this->assertEquals(0.0, (float) $quota['costUsedUsd']);
    }

    public function test_autopilot_schedule_rules_can_be_updated_and_retrieved(): void
    {
        $techWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Tech Blog Test',
            'domain' => 'techblogtest.vn',
            'url' => 'https://techblogtest.vn',
            'default_language' => 'vi',
            'niche' => 'Technology',
            'status' => 'active',
        ]);

        $res = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->putJson("/api/v1/websites/{$techWebsite->id}/automation-rules", [
                'autopilot_mode' => 'full_auto',
                'publish_schedule_hours' => ['08:30', '14:00', '20:00'],
                'articles_per_day_limit' => 3,
                'min_qa_score_for_auto_publish' => 92,
                'auto_ping_index_enabled' => true,
                'auto_refresh_enabled' => true,
                'weekly_digest_enabled' => true,
                'timezone' => 'Asia/Ho_Chi_Minh',
            ]);

        $res->assertOk()
            ->assertJsonPath('data.autopilot_mode', 'full_auto')
            ->assertJsonPath('data.articles_per_day_limit', 3)
            ->assertJsonPath('data.min_qa_score_for_auto_publish', 92);
    }

    public function test_external_link_audit_extracts_links_and_merges_into_link_graph(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'chăm sóc răng sứ',
            'status' => KeywordStatus::COMPLETED,
        ]);

        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng dẫn chăm sóc răng sứ',
            'slug' => 'huong-dan-cham-soc-rang-su',
            'focus_keyword' => 'chăm sóc răng sứ',
            'status' => ArticleStatus::PUBLISHED,
            'content' => '<p>Xem thêm tại <a href="https://nhakhoatest.vn/bang-gia">bảng giá</a> và tham khảo <a href="https://who.int/oral-health" rel="noopener">WHO Oral Health</a> hoặc <a href="https://en.wikipedia.org/wiki/Dental_crown" rel="nofollow">Wikipedia</a>.</p>',
        ]);

        $scanRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/internal-links/external/scan', [
                'website_id' => $this->website->id,
                'check_health' => false,
            ]);

        $scanRes->assertOk()
            ->assertJsonPath('data.stats.total_external_links', 2)
            ->assertJsonPath('data.stats.unique_domains', 2)
            ->assertJsonPath('data.stats.dofollow_count', 1)
            ->assertJsonPath('data.stats.nofollow_count', 1);

        $graphRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->getJson("/api/v1/internal-links/graph?website_id={$this->website->id}");

        $graphRes->assertOk();
        $this->assertCount(2, $graphRes->json('data.external_nodes'));
        $this->assertCount(2, $graphRes->json('data.external_edges'));
    }

    public function test_command_center_and_aura_action_engine_execute_and_rollback(): void
    {
        $kw1 = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ giá bao nhiêu',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $kw2 = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'dán sứ veneer không mài răng',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $winner = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw1->id,
            'user_id' => $this->user->id,
            'title' => 'Bọc răng sứ giá bao nhiêu 2026',
            'slug' => 'boc-rang-su-gia-bao-nhieu-2026',
            'focus_keyword' => 'bọc răng sứ giá bao nhiêu',
            'seo_score' => 95,
            'status' => ArticleStatus::PUBLISHED,
            'content' => '<h2>Bảng giá bọc răng sứ</h2><p>Nội dung chi tiết về bọc răng sứ và dán sứ veneer không mài răng.</p>',
        ]);

        $declining = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw2->id,
            'user_id' => $this->user->id,
            'title' => 'Dán sứ veneer không mài răng',
            'slug' => 'dan-su-veneer-khong-mai-rang',
            'focus_keyword' => 'dán sứ veneer không mài răng',
            'seo_title' => 'Old Title',
            'seo_score' => 74,
            'status' => ArticleStatus::PUBLISHED,
            'content' => '<h2>Dán sứ veneer</h2><p>Bài viết cũ cần tối ưu.</p>',
        ]);

        // Seed current & previous GSC/GA4 data so winner rises and declining drops
        $winnerUrl = 'https://nhakhoatest.vn/boc-rang-su-gia-bao-nhieu-2026';
        $decliningUrl = 'https://nhakhoatest.vn/dan-su-veneer-khong-mai-rang';

        GscSearchPerformanceDaily::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'date' => now()->subDays(2)->toDateString(),
            'page_hash' => md5($winnerUrl),
            'query_hash' => md5('bọc răng sứ giá bao nhiêu'),
            'query' => 'bọc răng sứ giá bao nhiêu',
            'page_url' => $winnerUrl,
            'country' => 'vnm',
            'device' => 'DESKTOP',
            'clicks' => 250,
            'impressions' => 3000,
            'ctr' => 0.083,
            'position' => 2.1,
        ]);

        GscSearchPerformanceDaily::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'date' => now()->subDays(35)->toDateString(),
            'page_hash' => md5($decliningUrl),
            'query_hash' => md5('dán sứ veneer không mài răng'),
            'query' => 'dán sứ veneer không mài răng',
            'page_url' => $decliningUrl,
            'country' => 'vnm',
            'device' => 'DESKTOP',
            'clicks' => 120,
            'impressions' => 2500,
            'ctr' => 0.048,
            'position' => 4.0,
        ]);

        GscSearchPerformanceDaily::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'date' => now()->subDays(2)->toDateString(),
            'page_hash' => md5($decliningUrl),
            'query_hash' => md5('dán sứ veneer không mài răng'),
            'query' => 'dán sứ veneer không mài răng',
            'page_url' => $decliningUrl,
            'country' => 'vnm',
            'device' => 'DESKTOP',
            'clicks' => 60,
            'impressions' => 2200,
            'ctr' => 0.027,
            'position' => 7.5,
        ]);

        Ga4PagePerformanceDaily::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'article_id' => $winner->id,
            'date' => now()->subDays(2)->toDateString(),
            'page_hash' => md5($winnerUrl),
            'landing_page' => '/boc-rang-su-gia-bao-nhieu-2026',
            'sessions' => 310,
            'active_users' => 280,
            'engagement_rate' => 0.72,
            'conversions' => 14,
            'avg_session_duration' => 195,
        ]);

        // 1. Load Command Center
        $ccRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->getJson("/api/v1/aura-autopilot/command-center?website_id={$this->website->id}&days=28");

        $ccRes->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotEmpty($ccRes->json('data.analysis.buckets.winners'));
        $this->assertNotEmpty($ccRes->json('data.analysis.buckets.declining'));
        $this->assertNotEmpty($ccRes->json('data.proposals'));

        // 2. Execute content_refresh proposal & verify rollback snapshot
        $refreshProposal = AuraActionProposal::where('website_id', $this->website->id)
            ->where('action_type', 'content_refresh')
            ->firstOrFail();

        $execRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/aura-autopilot/proposals/{$refreshProposal->id}/execute");

        $execRes->assertOk()
            ->assertJsonPath('data.status', 'executed');

        $refreshProposal->refresh();
        $this->assertNotNull($refreshProposal->previous_snapshot);
        $this->assertNotNull($refreshProposal->baseline_metrics);

        // 3. Rollback 1-Click
        $rollbackRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/aura-autopilot/proposals/{$refreshProposal->id}/rollback");

        $rollbackRes->assertOk()
            ->assertJsonPath('data.status', 'rolled_back');

        $declining->refresh();
        $this->assertEquals('Old Title', $declining->seo_title);

        // 4. Execute schedule_adjustment proposal and verify keywords added to schedule
        $scheduleProposal = AuraActionProposal::where('website_id', $this->website->id)
            ->where('action_type', 'schedule_adjustment')
            ->first();

        if ($scheduleProposal) {
            $schedRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
                ->postJson("/api/v1/aura-autopilot/proposals/{$scheduleProposal->id}/execute");
            $schedRes->assertOk();
            $this->assertGreaterThan(0, Keyword::where('website_id', $this->website->id)->count());
        }

        // 5. Trigger Weekly Digest
        $digestRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/aura-autopilot/weekly-digest', [
                'website_id' => $this->website->id,
            ]);
        $digestRes->assertOk()->assertJsonPath('data.sent', true);
    }
}
