<?php

namespace App\Http\Controllers\Api\V1\SEO;

use App\Http\Controllers\Controller;
use App\Models\AuraActionProposal;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\SEO\Intelligence\AuraActionEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuraAutopilotController extends Controller
{
    public function __construct(
        protected AuraActionEngineService $actionEngine
    ) {}

    /**
     * GET /api/v1/aura-autopilot/command-center
     */
    public function commandCenter(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $websiteId = $request->query('website_id') ? (int) $request->query('website_id') : null;
        $days = max(7, min(90, (int) $request->query('days', 28)));

        $data = $this->actionEngine->getCommandCenter($workspace, $websiteId, $days);

        return response()->json([
            'success' => true,
            'message' => 'Tải dữ liệu Trung tâm Chỉ huy SEO thành công.',
            'data' => $data,
        ]);
    }

    /**
     * POST /api/v1/aura-autopilot/analyze
     */
    public function analyze(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $validated = $request->validate([
            'website_id' => 'required|integer',
            'days' => 'sometimes|integer|min:7|max:90',
            'use_claude' => 'sometimes|boolean',
        ]);

        $data = $this->actionEngine->analyzeAndPropose(
            workspace: $workspace,
            websiteId: (int) $validated['website_id'],
            days: (int) ($validated['days'] ?? 28),
            useClaudeApi: (bool) ($validated['use_claude'] ?? true)
        );

        return response()->json([
            'success' => true,
            'message' => 'Claude SEO Analyst đã hoàn tất phân tích dữ liệu GA4 & GSC và cập nhật đề xuất Aura.',
            'data' => $data,
        ]);
    }

    /**
     * POST /api/v1/aura-autopilot/proposals/{id}/execute
     */
    public function executeProposal(Request $request, int $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $proposal = AuraActionProposal::query()
            ->where('workspace_id', $workspace->id)
            ->findOrFail($id);

        $result = $this->actionEngine->executeProposal($proposal, $request->user());

        return response()->json([
            'success' => true,
            'message' => $result['summary'] ?: 'Đã áp dụng đề xuất SEO của Trợ lý Aura.',
            'data' => $result['proposal'],
        ]);
    }

    /**
     * POST /api/v1/aura-autopilot/proposals/{id}/rollback
     */
    public function rollbackProposal(Request $request, int $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $proposal = AuraActionProposal::query()
            ->where('workspace_id', $workspace->id)
            ->findOrFail($id);

        $updated = $this->actionEngine->rollbackProposal($proposal);

        return response()->json([
            'success' => true,
            'message' => 'Đã hoàn tác bài viết về phiên bản trước khi thực thi.',
            'data' => $updated,
        ]);
    }

    /**
     * POST /api/v1/aura-autopilot/proposals/{id}/dismiss
     */
    public function dismissProposal(Request $request, int $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $proposal = AuraActionProposal::query()
            ->where('workspace_id', $workspace->id)
            ->findOrFail($id);

        $proposal->update(['status' => 'dismissed']);

        return response()->json([
            'success' => true,
            'message' => 'Đã bỏ qua đề xuất.',
            'data' => $proposal->fresh(),
        ]);
    }

    /**
     * POST /api/v1/aura-autopilot/weekly-digest
     */
    public function sendWeeklyDigest(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $validated = $request->validate([
            'website_id' => 'required|integer',
        ]);

        $website = Website::query()
            ->where('workspace_id', $workspace->id)
            ->findOrFail((int) $validated['website_id']);

        $result = $this->actionEngine->sendWeeklyDigest($website);

        return response()->json([
            'success' => true,
            'message' => 'Đã gửi Báo cáo SEO Tuần vào hệ thống thông báo.',
            'data' => $result,
        ]);
    }

    protected function resolveWorkspace(Request $request): Workspace
    {
        /** @var Workspace|null $workspace */
        $workspace = $request->attributes->get('current_workspace');
        if (! $workspace) {
            $wsId = $request->header('X-Workspace-Id')
                ?: $request->query('workspace_id')
                ?: $request->user()?->default_workspace_id;
            if ($wsId) {
                $workspace = Workspace::find((int) $wsId);
            }
        }
        if (! $workspace && $request->user()) {
            $workspace = $request->user()->workspaces()->wherePivot('is_active', true)->first();
        }
        if (! $workspace) {
            abort(404, 'Không tìm thấy Workspace hợp lệ.');
        }

        return $workspace;
    }
}
