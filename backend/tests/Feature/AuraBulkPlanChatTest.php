<?php

namespace Tests\Feature;

use App\Jobs\Bulk\ProcessBulkBatchJob;
use App\Models\BulkBatch;
use App\Models\Conversation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\Workspace;
use App\Services\Billing\CreditLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuraBulkPlanChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_propose_revise_and_confirm_bulk_schedule_plan_in_chat(): void
    {
        Queue::fake();

        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $workspace = Workspace::factory()->create([
            'owner_id' => $user->id,
            'legacy_tenant_id' => $tenant->id,
        ]);
        app(CreditLedgerService::class)->getOrCreateAccount($workspace)->update(['available_credits' => 500]);
        $workspace->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        $user->update(['default_workspace_id' => $workspace->id]);

        $website = Website::factory()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Smile Luxury',
            'domain' => 'smileluxury.vn',
            'niche' => 'nha khoa thẩm mỹ',
        ]);

        $conv = Conversation::create([
            'uuid' => (string) Str::uuid(),
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'website_id' => $website->id,
            'title' => 'Lập kế hoạch SEO',
        ]);

        // Tạo sẵn 14 tin nhắn cũ (> limit 10) để đảm bảo Aura luôn đọc 10 tin nhắn MỚI NHẤT
        for ($i = 1; $i <= 14; $i++) {
            $conv->messages()->create([
                'uuid' => (string) Str::uuid(),
                'workspace_id' => $workspace->id,
                'role' => $i % 2 === 1 ? 'user' : 'assistant',
                'content' => "Tin nhắn lịch sử #{$i}",
                'status' => 'completed',
            ]);
        }

        // 1. Yêu cầu Aura gợi ý chủ đề & lên lịch hàng loạt
        $res1 = $this->actingAs($user)
            ->withHeader('X-Workspace-Id', (string) $workspace->id)
            ->postJson("/api/v1/conversations/{$conv->uuid}/interact", [
                'content' => 'Gợi ý chủ đề viết thêm và lên lịch hàng loạt dựa trên dữ liệu GSC/GA4',
                'website_id' => $website->id,
            ]);

        $res1->assertOk();
        $plan1 = $res1->json('data.metadata.bulk_plan');
        $this->assertSame('draft', $plan1['status'] ?? null);
        $this->assertGreaterThanOrEqual(3, count($plan1['keywords'] ?? []));
        $initialCount = count($plan1['keywords']);

        // 2. Sửa kế hoạch ngay trong chat: bỏ từ khóa số 2, đổi thành 1 bài/ngày
        $res2 = $this->actingAs($user)
            ->withHeader('X-Workspace-Id', (string) $workspace->id)
            ->postJson("/api/v1/conversations/{$conv->uuid}/interact", [
                'content' => 'Bỏ số 2 và đổi thành mỗi ngày 1 bài',
                'website_id' => $website->id,
            ]);

        $res2->assertOk();
        $plan2 = $res2->json('data.metadata.bulk_plan');
        $this->assertSame('draft', $plan2['status'] ?? null);
        $this->assertSame(1, $plan2['articles_per_day'] ?? null);
        $this->assertSame($initialCount - 1, count($plan2['keywords'] ?? []));

        // 3. Duyệt kế hoạch -> Aura tự cài lịch Autopilot & tạo BulkBatch
        $res3 = $this->actingAs($user)
            ->withHeader('X-Workspace-Id', (string) $workspace->id)
            ->postJson("/api/v1/conversations/{$conv->uuid}/interact", [
                'content' => 'Duyệt, lên lịch đi',
                'website_id' => $website->id,
            ]);

        $res3->assertOk();
        $this->assertSame('bulk_plan_confirmed', $res3->json('data.metadata.actionType'));
        $batchId = $res3->json('data.metadata.batchId');
        $this->assertNotNull($batchId);

        $batch = BulkBatch::find($batchId);
        $this->assertNotNull($batch);
        $this->assertSame($initialCount - 1, $batch->total_items);

        $rule = WebsiteAutomationRule::where('website_id', $website->id)->first();
        $this->assertNotNull($rule);
        $this->assertSame(1, $rule->articles_per_day_limit);

        Queue::assertPushed(ProcessBulkBatchJob::class);
    }
}
