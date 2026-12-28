<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\AI\WorkspaceAIConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIProviderSettingsController extends Controller
{
    public function __construct(
        protected WorkspaceAIConfigService $aiConfigService
    ) {}

    public function show(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        if (! $workspace) {
            return response()->json(['message' => 'Không tìm thấy Workspace hiện tại.'], 404);
        }

        return response()->json([
            'data' => $this->aiConfigService->getSafeConfig($workspace),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        if (! $workspace) {
            return response()->json(['message' => 'Không tìm thấy Workspace hiện tại.'], 404);
        }

        $validated = $request->validate([
            'anthropic_api_key' => ['nullable', 'string', 'max:500'],
            'openai_api_key' => ['nullable', 'string', 'max:500'],
            'gemini_api_key' => ['nullable', 'string', 'max:500'],
            'pexels_api_key' => ['nullable', 'string', 'max:500'],
            'unsplash_access_key' => ['nullable', 'string', 'max:500'],
            'hybrid_routing_enabled' => ['nullable', 'boolean'],
            'writing_provider' => ['nullable', 'string', 'in:auto,anthropic,openai,gemini'],
            'writing_quality_tier' => ['nullable', 'string', 'in:standard,premium'],
            'image_source_strategy' => ['nullable', 'string', 'in:stock,hybrid,ai'],
            'anthropic_writing_model' => ['nullable', 'string', 'max:100'],
            'openai_writing_model' => ['nullable', 'string', 'max:100'],
            'openai_premium_model' => ['nullable', 'string', 'max:100'],
            'gemini_utility_model' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = $this->aiConfigService->updateConfig($workspace, $validated);

        return response()->json([
            'message' => 'Đã lưu cấu hình AI Providers & Hybrid Routing thành công.',
            'data' => $updated,
        ]);
    }

    protected function resolveWorkspace(Request $request): ?Workspace
    {
        $workspace = $request->attributes->get('current_workspace')
            ?: $request->attributes->get('workspace');
        if ($workspace instanceof Workspace) {
            return $workspace;
        }

        $user = $request->user();
        if (! $user) {
            return null;
        }

        $workspaceId = $request->header('X-Workspace-Id')
            ?: $request->query('workspace_id')
            ?: $user->default_workspace_id;
        if ($workspaceId) {
            $found = Workspace::find((int) $workspaceId);
            if ($found) {
                return $found;
            }
        }

        return $user->workspaces()->wherePivot('is_active', true)->first()
            ?: $user->workspaces()->first();
    }
}
