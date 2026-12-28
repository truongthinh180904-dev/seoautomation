<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Requests\UpdateCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Repositories\Contracts\CampaignRepositoryInterface;
use App\Services\Campaign\CampaignService;
use App\Services\Campaign\CampaignStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function __construct(
        protected CampaignRepositoryInterface $campaigns,
        protected CampaignService $campaignService,
        protected CampaignStatsService $statsService
    ) {}

    public function index(Request $request)
    {
        $filters = $request->only(['status', 'wordpress_site_id', 'search']);
        $perPage = min($request->integer('per_page', 20), 100);

        return CampaignResource::collection(
            $this->campaigns->paginateForTenant($request->user()->tenant_id, $filters, $perPage)
        );
    }

    public function store(StoreCampaignRequest $request)
    {
        $data = $request->validated();
        $workspace = $request->attributes->get('current_workspace');
        $workspaceId = $workspace?->id ?: $request->user()->default_workspace_id;
        if ($workspaceId) {
            $data['workspace_id'] = $workspaceId;
        }

        $campaign = $this->campaignService->create(
            $data,
            $request->user()->tenant_id,
            $request->user()->id
        );

        return new CampaignResource($campaign->load(['wordpressSite:id,name,url', 'creator:id,name']));
    }

    public function show(Request $request, int $id)
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return new CampaignResource($campaign);
    }

    public function update(UpdateCampaignRequest $request, int $id)
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return new CampaignResource($this->campaignService->update($campaign, $request->validated()));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! $this->campaigns->deleteForTenant($id, $request->user()->tenant_id)) {
            abort(404);
        }

        return response()->json(null, 204);
    }

    public function stats(Request $request, int $id): JsonResponse
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return response()->json($this->statsService->getStats($campaign));
    }

    public function start(Request $request, int $id): CampaignResource
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return new CampaignResource($this->campaignService->start($campaign, $request->user()));
    }

    public function pause(Request $request, int $id): CampaignResource
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return new CampaignResource($this->campaignService->pause($campaign));
    }

    public function resume(Request $request, int $id): CampaignResource
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return new CampaignResource($this->campaignService->resume($campaign, $request->user()));
    }

    /**
     * POST /api/v1/campaigns/{id}/schedule-keywords
     * Tự động phân bổ lịch đăng bài theo ngày cho toàn bộ từ khóa trong Chiến dịch (Silo Cadence).
     */
    public function scheduleKeywords(Request $request, int $id): JsonResponse
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        $validated = $request->validate([
            'articles_per_day' => 'required|integer|min:1|max:50',
            'start_date' => 'required|date',
            'publish_hours' => 'nullable|array',
            'publish_hours.*' => 'integer|min:0|max:23',
            'prioritize_pillars' => 'nullable|boolean',
        ]);

        $perDay = (int) $validated['articles_per_day'];
        $startDate = \Carbon\Carbon::parse($validated['start_date'])->startOfDay();
        $hours = ! empty($validated['publish_hours']) ? $validated['publish_hours'] : [9, 14, 16, 20];
        $prioritizePillars = filter_var($validated['prioritize_pillars'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $query = $campaign->keywords()->whereNotIn('status', ['completed', 'skipped']);

        if ($prioritizePillars) {
            // Đưa pillar keywords lên trước (dựa theo topic_cluster pillar_keyword_id hoặc funnel/priority)
            $query->orderBy('priority', 'desc')->orderBy('id', 'asc');
        } else {
            $query->orderBy('id', 'asc');
        }

        $keywords = $query->get();
        if ($keywords->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Chiến dịch chưa có từ khóa nào cần lập lịch đăng.',
            ], 422);
        }

        $dayIndex = 0;
        $slotIndex = 0;
        $scheduledCount = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($keywords, $startDate, $perDay, $hours, &$dayIndex, &$slotIndex, &$scheduledCount) {
            foreach ($keywords as $kw) {
                $currentDate = $startDate->copy()->addDays($dayIndex);
                $hour = $hours[$slotIndex % count($hours)] ?? 9;
                $scheduledTime = $currentDate->copy()->setHour($hour)->setMinute(0)->setSecond(0);

                $kw->update(['scheduled_at' => $scheduledTime]);
                $scheduledCount++;

                $slotIndex++;
                if ($slotIndex >= $perDay) {
                    $slotIndex = 0;
                    $dayIndex++;
                }
            }
        });

        // Lưu cài đặt cadence vào campaign settings
        $settings = $campaign->settings ?? [];
        $settings['cadence'] = [
            'articles_per_day' => $perDay,
            'start_date' => $startDate->toDateString(),
            'total_days' => max(1, (int) ceil($scheduledCount / $perDay)),
            'publish_hours' => $hours,
        ];
        $campaign->update(['settings' => $settings]);

        return response()->json([
            'success' => true,
            'message' => sprintf('Đã phân chia lịch đăng cho %d từ khóa (mỗi ngày %d bài, trong %d ngày).', $scheduledCount, $perDay, ceil($scheduledCount / $perDay)),
            'data' => [
                'scheduled_count' => $scheduledCount,
                'articles_per_day' => $perDay,
                'total_days' => (int) ceil($scheduledCount / $perDay),
                'start_date' => $startDate->toDateString(),
                'end_date' => $startDate->copy()->addDays(max(0, ceil($scheduledCount / $perDay) - 1))->toDateString(),
            ],
        ]);
    }

    protected function transition(Request $request, int $id, CampaignStatus $status): CampaignResource
    {
        $campaign = $this->campaigns->findByIdForTenant($id, $request->user()->tenant_id);
        if (! $campaign) {
            abort(404);
        }

        return new CampaignResource($this->campaignService->setStatus($campaign, $status));
    }
}
