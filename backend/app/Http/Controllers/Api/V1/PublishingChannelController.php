<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\PublishingChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublishingChannelController extends Controller
{
    public function __construct(
        private readonly PublishingChannelManager $manager
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);
        $channels = PublishingChannel::query()
            ->where('workspace_id', $workspaceId)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        $grouped = $channels->groupBy('platform');

        $catalog = array_map(function (array $item) use ($grouped) {
            $platformChannels = $grouped->get($item['platform'], collect());
            $connectedCount = $platformChannels->where('connection_status', 'connected')->count();

            return [
                ...$item,
                'connected' => $connectedCount > 0 || $platformChannels->count() > 0,
                'connected_count' => $platformChannels->count(),
                'channels' => $platformChannels->map(fn (PublishingChannel $ch) => $this->serializeChannel($ch))->values(),
            ];
        }, $this->manager->catalog());

        return response()->json([
            'success' => true,
            'data' => $catalog,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);
        $query = PublishingChannel::query()
            ->where('workspace_id', $workspaceId)
            ->orderByDesc('is_default')
            ->orderByDesc('id');

        if ($request->filled('platform')) {
            $query->where('platform', (string) $request->input('platform'));
        }

        $channels = $query->get()->map(fn (PublishingChannel $ch) => $this->serializeChannel($ch));

        return response()->json([
            'success' => true,
            'data' => $channels,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);

        $validated = $request->validate([
            'platform' => ['required', 'string', Rule::in(PublishingChannel::PLATFORMS)],
            'name' => ['required', 'string', 'max:150'],
            'site_url' => ['nullable', 'string', 'max:500'],
            'website_id' => ['nullable', 'integer'],
            'credentials' => ['required', 'array'],
            'config' => ['nullable', 'array'],
            'is_default' => ['nullable', 'boolean'],
            'test_on_save' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            PublishingChannel::query()
                ->where('workspace_id', $workspaceId)
                ->update(['is_default' => false]);
        }

        $channel = PublishingChannel::query()->create([
            'tenant_id' => $request->user()?->tenant_id,
            'workspace_id' => $workspaceId,
            'website_id' => $validated['website_id'] ?? null,
            'platform' => $validated['platform'],
            'name' => $validated['name'],
            'site_url' => $validated['site_url'] ?? null,
            'credentials' => $validated['credentials'],
            'config' => $validated['config'] ?? [],
            'is_active' => true,
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'connection_status' => 'disconnected',
        ]);

        $testResult = null;
        if (! empty($validated['test_on_save'])) {
            $testResult = $this->manager->testConnection($channel);
            $channel->refresh();
        }

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu kênh xuất bản thành công.',
            'data' => $this->serializeChannel($channel),
            'test_result' => $testResult,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);
        $channel = PublishingChannel::query()
            ->where('workspace_id', $workspaceId)
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'site_url' => ['nullable', 'string', 'max:500'],
            'website_id' => ['nullable', 'integer'],
            'credentials' => ['nullable', 'array'],
            'config' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            PublishingChannel::query()
                ->where('workspace_id', $workspaceId)
                ->where('id', '!=', $channel->id)
                ->update(['is_default' => false]);
        }

        $updateData = collect($validated)->except(['credentials'])->all();

        if (! empty($validated['credentials'])) {
            $existingCreds = is_array($channel->credentials) ? $channel->credentials : [];
            $mergedCreds = array_merge($existingCreds, array_filter(
                $validated['credentials'],
                fn ($v) => is_string($v) && trim($v) !== ''
            ));
            $updateData['credentials'] = $mergedCreds;
        }

        $channel->update($updateData);
        $channel->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật kênh xuất bản.',
            'data' => $this->serializeChannel($channel),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);
        $channel = PublishingChannel::query()
            ->where('workspace_id', $workspaceId)
            ->findOrFail($id);

        $channel->delete();

        return response()->json([
            'success' => true,
            'message' => 'Đã ngắt kết nối và xóa kênh xuất bản.',
        ]);
    }

    public function test(Request $request, int $id): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);
        $channel = PublishingChannel::query()
            ->where('workspace_id', $workspaceId)
            ->findOrFail($id);

        $result = $this->manager->testConnection($channel);
        $channel->refresh();

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'meta' => $result['meta'] ?? [],
            'data' => $this->serializeChannel($channel),
        ], $result['success'] ? 200 : 422);
    }

    public function publishArticle(Request $request, int $articleId): JsonResponse
    {
        $workspaceId = $this->resolveWorkspaceId($request);

        $validated = $request->validate([
            'publishing_channel_id' => ['required', 'integer'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'publish'])],
            'blog_id' => ['nullable', 'string', 'max:120'],
            'tags' => ['nullable', 'array'],
        ]);

        $article = Article::query()
            ->where('workspace_id', $workspaceId)
            ->findOrFail($articleId);

        $channel = PublishingChannel::query()
            ->where('workspace_id', $workspaceId)
            ->findOrFail((int) $validated['publishing_channel_id']);

        $result = $this->manager->publish($channel, $article, [
            'status' => $validated['status'] ?? 'publish',
            'blog_id' => $validated['blog_id'] ?? null,
            'tags' => $validated['tags'] ?? [],
        ]);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'blocking_errors' => $result['blocking_errors'] ?? [],
            'data' => [
                'external_id' => $result['external_id'] ?? null,
                'external_url' => $result['external_url'] ?? null,
                'platform' => $channel->platform,
                'channel_name' => $channel->name,
            ],
        ], $result['success'] ? 200 : 422);
    }

    private function resolveWorkspaceId(Request $request): int
    {
        $id = $request->attributes->get('current_workspace_id')
            ?? $request->attributes->get('current_workspace')?->id
            ?? $request->attributes->get('workspace_id')
            ?? $request->attributes->get('workspace')?->id
            ?? $request->header('X-Workspace-Id')
            ?? $request->user()?->default_workspace_id;

        if ($id) {
            return (int) $id;
        }

        $firstWorkspaceId = $request->user()?->workspaces()->value('workspaces.id');
        if ($firstWorkspaceId) {
            return (int) $firstWorkspaceId;
        }

        abort(404, 'Không tìm thấy Workspace hiện tại.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeChannel(PublishingChannel $channel): array
    {
        return [
            'id' => $channel->id,
            'platform' => $channel->platform,
            'name' => $channel->name,
            'site_url' => $channel->site_url,
            'website_id' => $channel->website_id,
            'masked_credentials' => $channel->maskedCredentials(),
            'config' => $channel->config ?? [],
            'is_active' => $channel->is_active,
            'is_default' => $channel->is_default,
            'connection_status' => $channel->connection_status,
            'last_connected_at' => $channel->last_connected_at?->toIso8601String(),
            'last_error' => $channel->last_error,
            'created_at' => $channel->created_at?->toIso8601String(),
        ];
    }
}
