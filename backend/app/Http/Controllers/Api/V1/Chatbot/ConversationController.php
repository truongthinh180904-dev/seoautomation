<?php

namespace App\Http\Controllers\Api\V1\Chatbot;

use App\DTOs\Chatbot\UserIntentDTO;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chatbot\SendMessageRequest;
use App\Http\Requests\Chatbot\StoreConversationRequest;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Conversation;
use App\Models\Keyword;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\Chatbot\AiOrchestratorService;
use App\Services\Chatbot\AuraAgentBrain;
use App\Services\Chatbot\AuraBulkPlanService;
use App\Services\Chatbot\ConversationService;
use App\Services\Chatbot\IntentParserService;
use App\Services\Chatbot\SmartCopilotService;
use App\Services\Media\ImageOptimizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ConversationController extends Controller
{
    public function __construct(
        protected ConversationService $conversationService,
        protected ?AiOrchestratorService $orchestrator = null,
        protected ?IntentParserService $intentParser = null
    ) {
        $this->orchestrator = $this->orchestrator ?? app(AiOrchestratorService::class);
        $this->intentParser = $this->intentParser ?? app(IntentParserService::class);
    }

    /**
     * GET /api/v1/conversations
     * Danh sách các cuộc trò chuyện theo Workspace hiện tại.
     */
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $websiteId = $request->query('website_id') ? (int) $request->query('website_id') : null;
        $search = $request->query('search');
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $paginator = $this->conversationService->list(
            workspaceId: $workspace->id,
            websiteId: $websiteId,
            search: $search ? (string) $search : null,
            perPage: $perPage
        );

        return response()->json([
            'success' => true,
            'message' => 'Lấy danh sách cuộc trò chuyện thành công.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /**
     * POST /api/v1/conversations
     * Khởi tạo cuộc trò chuyện mới.
     */
    public function store(StoreConversationRequest $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);

        try {
            $conversation = $this->conversationService->createConversation(
                workspaceId: $workspace->id,
                userId: (int) $request->user()->id,
                data: $request->validated()
            );

            return response()->json([
                'success' => true,
                'message' => 'Khởi tạo cuộc trò chuyện thành công.',
                'data' => $conversation->load(['website:id,name,url']),
            ], 201);
        } catch (Throwable $e) {
            Log::error('Conversation store error: '.$e->getMessage(), [
                'exception' => $e,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi tạo cuộc trò chuyện.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/conversations/{uuid}
     * Chi tiết cuộc trò chuyện và các tin nhắn gần nhất.
     */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy cuộc trò chuyện.',
            ], 404);
        }

        $history = $this->conversationService->getRecentHistory($conversation, 20);

        return response()->json([
            'success' => true,
            'message' => 'Lấy chi tiết cuộc trò chuyện thành công.',
            'data' => [
                'conversation' => $conversation,
                'context_summary' => $history['context_summary'],
                'current_mode' => $history['current_mode'],
                'recent_messages' => $history['messages'],
            ],
        ]);
    }

    /**
     * PUT /api/v1/conversations/{uuid}
     * Cập nhật thông tin cuộc trò chuyện.
     */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy cuộc trò chuyện để cập nhật.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'title' => ['nullable', 'string', 'max:255'],
            'pinned' => ['nullable', 'boolean'],
            'current_mode' => ['nullable', 'string', 'in:general,research,writing,audit,bulk'],
            'context_summary' => ['nullable', 'string'],
            'website_id' => [
                'nullable',
                'integer',
                Rule::exists('websites', 'id')->where('workspace_id', $workspace->id),
            ],
        ], [
            'website_id.exists' => 'Website được chọn không tồn tại hoặc không thuộc Không gian làm việc này.',
            'current_mode.in' => 'Chế độ hội thoại không hợp lệ.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu cập nhật không hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->conversationService->updateConversation(
                conversation: $conversation,
                data: $validator->validated()
            );

            return response()->json([
                'success' => true,
                'message' => 'Cập nhật cuộc trò chuyện thành công.',
                'data' => $updated,
            ]);
        } catch (Throwable $e) {
            Log::error('Conversation update error: '.$e->getMessage(), [
                'uuid' => $uuid,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi cập nhật cuộc trò chuyện.',
            ], 500);
        }
    }

    /**
     * DELETE /api/v1/conversations/{uuid}
     * Xóa cuộc trò chuyện và toàn bộ tin nhắn.
     */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy cuộc trò chuyện để xóa.',
            ], 404);
        }

        try {
            $this->conversationService->deleteConversation($conversation);

            return response()->json([
                'success' => true,
                'message' => 'Đã xóa cuộc trò chuyện thành công.',
            ]);
        } catch (Throwable $e) {
            Log::error('Conversation delete error: '.$e->getMessage(), [
                'uuid' => $uuid,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi xóa cuộc trò chuyện.',
            ], 500);
        }
    }

    /**
     * GET /api/v1/conversations/{uuid}/messages
     * Lấy danh sách tin nhắn của cuộc trò chuyện.
     */
    public function messages(Request $request, string $uuid): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy cuộc trò chuyện.',
            ], 404);
        }

        $limit = min(max((int) $request->query('limit', 50), 1), 200);
        $history = $this->conversationService->getRecentHistory($conversation, $limit);

        return response()->json([
            'success' => true,
            'message' => 'Lấy lịch sử tin nhắn thành công.',
            'data' => $history['messages'],
            'meta' => [
                'context_summary' => $history['context_summary'],
                'current_mode' => $history['current_mode'],
                'count' => $history['messages']->count(),
            ],
        ]);
    }

    /**
     * POST /api/v1/conversations/{uuid}/messages
     * Gửi tin nhắn mới vào cuộc trò chuyện.
     */
    public function sendMessage(SendMessageRequest $request, string $uuid): JsonResponse
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }

        $workspace = $this->resolveWorkspace($request);
        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy cuộc trò chuyện.',
            ], 404);
        }

        $validated = $request->validated();
        $role = $validated['role'] ?? 'user';
        $content = $validated['content'];

        $metadata = $validated['metadata'] ?? [];
        if (! empty($validated['images'])) {
            $metadata['images'] = $validated['images'];
        }

        try {
            $message = $this->conversationService->addMessage(
                conversation: $conversation,
                role: $role,
                content: $content,
                options: [
                    'user_id' => $role === 'user' ? $request->user()?->id : null,
                    'tool_calls' => $validated['tool_calls'] ?? null,
                    'tool_results' => $validated['tool_results'] ?? null,
                    'metadata' => ! empty($metadata) ? $metadata : null,
                    'action_type' => $validated['action_type'] ?? null,
                    'status' => $validated['status'] ?? 'completed',
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Tin nhắn đã được gửi thành công.',
                'data' => $message->load('user:id,name,email'),
            ], 201);
        } catch (Throwable $e) {
            Log::error('Send message error: '.$e->getMessage(), [
                'uuid' => $uuid,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi gửi tin nhắn.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/conversations/{uuid}/clear
     * Làm trống toàn bộ tin nhắn trong cuộc trò chuyện.
     */
    public function clear(Request $request, string $uuid): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy cuộc trò chuyện.',
            ], 404);
        }

        try {
            $this->conversationService->clearMessages($conversation);

            return response()->json([
                'success' => true,
                'message' => 'Đã làm trống lịch sử tin nhắn.',
            ]);
        } catch (Throwable $e) {
            Log::error('Clear messages error: '.$e->getMessage(), [
                'uuid' => $uuid,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi làm trống tin nhắn.',
            ], 500);
        }
    }

    /**
     * POST /api/v1/conversations/{uuid}/interact
     * Xử lý tin nhắn người dùng, phân tích ý định, tự động tạo bài viết SEO nháp hoặc thực thi công cụ và trả về phản hồi trợ lý.
     */
    public function interact(Request $request, string $uuid): JsonResponse
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }

        $workspace = $this->resolveWorkspace($request);
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'content' => ['required', 'string', 'max:5000'],
            'website_id' => ['nullable', 'integer'],
            'mode' => ['nullable', 'string'],
            'images' => ['nullable', 'array'],
            'last_keyword' => ['nullable', 'string', 'max:255'],
            'length_tier' => ['nullable', 'string', 'max:50'],
            'image_pacing' => ['nullable', 'string', 'max:50'],
            'content_type' => ['nullable', 'string', 'max:80'],
            'brand_knowledge_id' => ['nullable', 'integer'],
            'skill_id' => ['nullable', 'integer'],
            'writing_settings' => ['nullable', 'array'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Nội dung tin nhắn không hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $content = trim((string) $validated['content']);
        $websiteId = ! empty($validated['website_id']) ? (int) $validated['website_id'] : null;

        /** @var Website|null $website */
        $website = $websiteId
            ? Website::where('workspace_id', $workspace->id)->find($websiteId)
            : Website::where('workspace_id', $workspace->id)->first();

        $conversation = $this->conversationService->getConversation($workspace->id, $uuid);
        if (! $conversation) {
            $conversation = Conversation::firstOrCreate(
                ['uuid' => $uuid],
                [
                    'workspace_id' => $workspace->id,
                    'user_id' => (int) $user->id,
                    'website_id' => $website?->id,
                    'title' => Str::limit($content, 50) ?: 'Cuộc trò chuyện mới',
                    'current_mode' => $validated['mode'] ?? 'general',
                    'pinned' => false,
                    'last_message_at' => now(),
                ]
            );
        }

        // 1. Lưu tin nhắn của user
        $userMessage = $this->conversationService->addMessage(
            conversation: $conversation,
            role: 'user',
            content: $content,
            options: [
                'user_id' => $user->id,
                'metadata' => ! empty($validated['images']) ? ['images' => $validated['images']] : null,
                'status' => 'completed',
            ]
        );

        // 2. Thu thập ngữ cảnh lịch sử tối đa 50 tin nhắn MỚI NHẤT của cuộc trò chuyện (reorder() để bỏ orderBy('id','asc') mặc định của quan hệ)
        $recentHistoryMessages = $conversation->messages()
            ->reorder()
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        $historyContextText = '';
        foreach ($recentHistoryMessages as $hMsg) {
            $sender = $hMsg->role === 'user' ? 'Khách hàng' : 'Trợ lý Aura';
            $snippet = mb_strlen((string) $hMsg->content, 'UTF-8') > 600
                ? mb_substr((string) $hMsg->content, 0, 600).'...'
                : (string) $hMsg->content;
            $historyContextText .= "{$sender}: {$snippet}\n";
        }

        // Tìm từ khóa ngữ cảnh gần nhất trong hội thoại nếu người dùng bấm/gõ xác nhận ("tạo ngay", "viết đi", "ok")
        $lastKeyword = $validated['last_keyword'] ?? null;
        if (! $lastKeyword) {
            foreach ($recentHistoryMessages as $msg) {
                if (! empty($msg->metadata['keyword'])) {
                    $lastKeyword = (string) $msg->metadata['keyword'];
                    break;
                }
            }
        }

        // Kiểm tra xem trong cuộc trò chuyện có bản nháp kế hoạch viết hàng loạt đang chờ duyệt/sửa không (luôn lấy bản mới nhất theo id)
        $pendingBulkPlan = null;
        foreach ($recentHistoryMessages->sortByDesc('id') as $msg) {
            $bp = $msg->metadata['bulk_plan'] ?? null;
            if (is_array($bp)) {
                if (($bp['status'] ?? null) === 'draft') {
                    $pendingBulkPlan = $bp;
                }
                break;
            }
        }

        $lower = mb_strtolower($content, 'UTF-8');
        $isConfirmation = ! $pendingBulkPlan && (bool) preg_match('/^(tạo đi|viết đi|tạo ngay|tạo bài|tạo bài viết nháp|lập dàn ý)/ui', $lower);

        $intent = $this->intentParser->parse($content, [
            'workspace_id' => $workspace->id,
            'website_id' => $website?->id,
            'user_id' => $user->id,
            'last_keyword' => $lastKeyword,
        ]);

        // 2.1 Xử lý Ý định Chuyển đổi / Kích hoạt Skill Doanh Nghiệp (Brand Knowledge & Industry Profile)
        if ($intent->intent === UserIntentDTO::INTENT_SKILL_SWITCH) {
            $skillQuery = (string) $intent->getParameter('skill_query');

            return $this->handleSkillSwitchInteraction(
                workspace: $workspace,
                conversation: $conversation,
                user: $user,
                website: $website,
                skillQuery: $skillQuery
            );
        }

        // Xác định Skill Doanh Nghiệp (Brand Knowledge) mục tiêu
        $requestedSkillId = ! empty($validated['brand_knowledge_id'])
            ? (int) $validated['brand_knowledge_id']
            : (! empty($validated['skill_id']) ? (int) $validated['skill_id'] : null);

        $skillQueryFromIntent = (string) $intent->getParameter('skill_query');
        if (! $requestedSkillId && $skillQueryFromIntent !== '') {
            $matchedSkill = BrandKnowledgeBase::where('workspace_id', $workspace->id)
                ->where(function ($q) use ($skillQueryFromIntent) {
                    $q->where('brand_name', 'LIKE', "%{$skillQueryFromIntent}%")
                      ->orWhere('industry_key', 'LIKE', "%{$skillQueryFromIntent}%")
                      ->orWhere('tagline', 'LIKE', "%{$skillQueryFromIntent}%");
                })
                ->first();
            if ($matchedSkill) {
                $requestedSkillId = $matchedSkill->id;
            }
        }

        if (! $requestedSkillId) {
            if ($conversation->context_summary && preg_match('/\[ID:(\d+)\]/', (string) $conversation->context_summary, $mId)) {
                $requestedSkillId = (int) $mId[1];
            } else {
                foreach ($recentHistoryMessages as $msg) {
                    if (! empty($msg->metadata['skillId'])) {
                        $requestedSkillId = (int) $msg->metadata['skillId'];
                        break;
                    }
                }
            }
        }

        // Nếu người dùng xác nhận tạo bài từ lượt hội thoại trước hoặc yêu cầu tạo bài viết có từ khóa
        $extractedKeyword = (string) ($intent->getParameter('keyword') ?: ($isConfirmation ? $lastKeyword : ''));
        if (! $extractedKeyword && preg_match('/(?:từ khóa|từ khoá|về|chủ đề|bài viết)\s+["\']?([^"\',.;!?\n]{3,90})["\']?/ui', $content, $m)) {
            $candidate = trim($m[1]);
            if (! in_array(mb_strtolower($candidate, 'UTF-8'), ['đi', 'mới', 'nháp', 'ngay', 'cho tôi', 'giúp tôi', 'nào'], true)) {
                $extractedKeyword = $candidate;
            }
        }

        $smartCopilot = app(SmartCopilotService::class);
        $isAdvisoryOrControl = $smartCopilot->isAdvisoryOrSystemControl($content, $validated['mode'] ?? null);

        $isOtherToolCommand = $isAdvisoryOrControl || (bool) preg_match('/(chấm điểm|audit|đăng bài|wordpress|publish|search console|gsc|ga4|thứ hạng|rank|làm mới|refresh|top 3|đối thủ)/ui', $lower);
        $isWriteModeDirectTopic = (($validated['mode'] ?? '') === 'writing' && ! $isOtherToolCommand && mb_strlen($content, 'UTF-8') >= 4 && mb_strlen($content, 'UTF-8') <= 140);
        if (! $extractedKeyword && ($isWriteModeDirectTopic || str_contains($lower, 'tạo bài') || str_contains($lower, 'viết bài') || str_contains($lower, 'soạn bài') || str_contains($lower, 'lên bài'))) {
            $candidate = preg_replace('/^(?:hãy\s+|giúp tôi\s+|cho tôi\s+)?(?:tạo bài viết|viết bài chuẩn seo|viết bài seo|viết bài|soạn bài|tạo bài|lên bài)\s*(?:về|cho|theo)?\s*(?:từ khóa|từ khoá|chủ đề)?\s*[:\-]?\s*/iu', '', $content) ?? $content;
            $candidate = trim($candidate, " \t\n\r\0\x0B\"':;,-.");
            if (mb_strlen($candidate, 'UTF-8') >= 3 && mb_strlen($candidate, 'UTF-8') <= 120) {
                $extractedKeyword = $candidate;
            }
        }

        if (! empty($extractedKeyword)) {
            $extractedKeyword = preg_replace('/^(?:từ khóa|từ khoá|về từ khóa|cho từ khóa|chủ đề)\s*[:\-]?\s*/iu', '', $extractedKeyword);
            $extractedKeyword = trim($extractedKeyword, " \t\n\r\0\x0B\"':;,-");
            // Bỏ tiểu từ đuôi câu ("nha", "nhé", "đi"...) để từ khóa không bị dính lời nói thường ngày
            $extractedKeyword = AuraAgentBrain::normalizeKeyword($extractedKeyword);
        }

        // Bộ não LLM: hiểu ý định thật (viết bài / lập kế hoạch hàng loạt / phân tích GSC-GA4 / đề xuất Aura / hỏi lại / tư vấn)
        $brain = app(AuraAgentBrain::class);
        $hasPendingBulkPlan = $pendingBulkPlan !== null;
        $skipBrain = ! $hasPendingBulkPlan && AuraAgentBrain::isGreeting($content);
        $decision = $skipBrain ? null : $brain->decide($content, $historyContextText, $workspace, $website, $lastKeyword, $hasPendingBulkPlan);
        $brainResult = null;
        $forceWrite = false;
        $brainUnderstanding = null;
        if ($decision) {
            switch ($decision['action']) {
                case AuraAgentBrain::ACTION_WRITE_ARTICLE:
                    $extractedKeyword = (string) $decision['keyword'];
                    $forceWrite = true;
                    $brainUnderstanding = trim(($decision['understanding'] ?? '').(! empty($decision['angle']) ? " Góc tiếp cận: {$decision['angle']}" : ''));
                    if (! empty($decision['angle'])) {
                        $historyContextText .= "\nGóc tiếp cận gợi ý cho bài (search intent: ".($decision['search_intent'] ?? 'auto')."): {$decision['angle']}";
                    }
                    break;
                case AuraAgentBrain::ACTION_BULK_PLAN:
                    $brainResult = app(AuraBulkPlanService::class)->proposePlan($content, $workspace, $website, $decision['keyword']);
                    break;
                case AuraAgentBrain::ACTION_REVISE_PLAN:
                    if ($pendingBulkPlan) {
                        $brainResult = app(AuraBulkPlanService::class)->revisePlan($content, $pendingBulkPlan, $workspace, $website);
                    }
                    break;
                case AuraAgentBrain::ACTION_CONFIRM_PLAN:
                    if ($pendingBulkPlan) {
                        $brainResult = app(AuraBulkPlanService::class)->confirmAndSchedulePlan($pendingBulkPlan, $workspace, $website, $user);
                    }
                    break;
                case AuraAgentBrain::ACTION_SMALLTALK:
                    if (! empty($decision['reply'])) {
                        $brainResult = ['reply' => $decision['reply'], 'tool_calls' => [], 'metadata' => ['actionType' => 'smalltalk']];
                    }
                    break;
                case AuraAgentBrain::ACTION_ANALYZE:
                    $brainResult = $brain->analyzePerformance($workspace, $website);
                    break;
                case AuraAgentBrain::ACTION_PROPOSALS:
                    $brainResult = $brain->pendingProposals($workspace, $website);
                    break;
                case AuraAgentBrain::ACTION_CLARIFY:
                    if (! empty($decision['clarify_question'])) {
                        $brainResult = [
                            'reply' => (string) $decision['clarify_question'],
                            'tool_calls' => [],
                            'metadata' => ['actionType' => 'clarification', 'missing' => $decision['missing']],
                        ];
                    }
                    break;
            }
        }

        // Deterministic fallback cho luồng Kế hoạch hàng loạt (khi chạy test hoặc LLM tạm bỏ qua)
        if ($brainResult === null && ! $forceWrite) {
            if ($pendingBulkPlan && AuraAgentBrain::isBulkPlanConfirmation($content)) {
                $brainResult = app(AuraBulkPlanService::class)->confirmAndSchedulePlan($pendingBulkPlan, $workspace, $website, $user);
            } elseif ($pendingBulkPlan && AuraAgentBrain::isBulkPlanEdit($content)) {
                $brainResult = app(AuraBulkPlanService::class)->revisePlan($content, $pendingBulkPlan, $workspace, $website);
            } elseif (AuraAgentBrain::isBulkPlanRequest($content)) {
                $brainResult = app(AuraBulkPlanService::class)->proposePlan($content, $workspace, $website);
            }
        }

        $extractedTone = $intent->getParameter('tone');
        $writingSettings = array_merge(
            is_array($validated['writing_settings'] ?? null) ? $validated['writing_settings'] : [],
            array_filter([
                'length_tier' => $validated['length_tier'] ?? null,
                'image_pacing' => $validated['image_pacing'] ?? null,
                'content_type' => $validated['content_type'] ?? null,
                'tone' => $validated['writing_settings']['tone'] ?? ($validated['writing_settings']['tone_of_voice'] ?? ($extractedTone ?: null)),
                'brand_knowledge_id' => $requestedSkillId ?: null,
            ])
        );

        $createdArticle = null;
        $replyContent = '';
        $toolCalls = [];
        $metadata = [];

        if ($brainResult === null && AuraAgentBrain::isGreeting($content)) {
            $brainResult = AuraAgentBrain::greetingReply($website);
        }

        $shouldWriteArticle = $forceWrite || $brainResult === null && (
            $intent->intent === UserIntentDTO::INTENT_ARTICLE_WRITE
            || $isConfirmation
            || $isWriteModeDirectTopic
            || str_contains($lower, 'tạo bài')
            || str_contains($lower, 'viết bài')
            || str_contains($lower, 'soạn bài')
            || str_contains($lower, 'từ khóa')
            || str_contains($lower, 'từ khoá')
        ) && ! $isOtherToolCommand && ! empty($extractedKeyword);

        if ($shouldWriteArticle) {
            try {
                $dispatchResult = $this->dispatchSeoArticlePipelineFromChat(
                    workspace: $workspace,
                    website: $website,
                    userId: (int) $user->id,
                    tenantId: (int) ($user->tenant_id ?: $workspace->legacy_tenant_id ?: 1),
                    keywordText: $extractedKeyword,
                    writingSettings: $writingSettings
                );

                $createdArticle = $dispatchResult['article'];
                $reusedExisting = (bool) ($dispatchResult['reused'] ?? false);
                $appliedSkillName = (string) ($dispatchResult['skill_name'] ?: ($website?->name ?: 'Hồ sơ Doanh nghiệp'));
                $lengthTierLabel = (string) ($dispatchResult['length_tier_label'] ?: 'Chuyên sâu');
                $creditCost = (int) ($dispatchResult['credit_cost'] ?? config('ai_costs.credits.standard_article', 20));

                $toolCalls = [
                    [
                        'id' => 'tc-pipeline',
                        'tool' => "article_pipeline (Article #{$createdArticle->id} · {$appliedSkillName})",
                        'status' => 'running',
                    ],
                ];

                $metadata = [
                    'actionType' => 'article_queued',
                    'liveProgressType' => 'single_article',
                    'articleId' => $createdArticle->id,
                    'articleUrl' => "/articles/{$createdArticle->id}",
                    'articleTitle' => $createdArticle->title,
                    'seoScore' => $createdArticle->seo_score,
                    'wordCount' => $createdArticle->word_count,
                    'lengthTier' => $dispatchResult['length_tier'] ?? 'comprehensive',
                    'skillId' => $dispatchResult['skill_id'] ?? null,
                    'skillName' => $appliedSkillName,
                    'keyword' => $extractedKeyword,
                    'targetWebsite' => $website?->name ?: 'Website Doanh Nghiệp',
                    'articleCreatedAt' => $createdArticle->created_at?->toISOString() ?: now()->toISOString(),
                    'status' => $createdArticle->status instanceof \App\Enums\ArticleStatus ? $createdArticle->status->value : (string) $createdArticle->status,
                    'pipelineStep' => data_get($createdArticle->pipeline_status, 'current', 'queued'),
                    'reusedExisting' => $reusedExisting,
                    'creditCost' => $creditCost,
                ];

                if ($reusedExisting) {
                    $replyContent = "⏳ Yêu cầu viết bài cho từ khóa **\"{$extractedKeyword}\"** hiện đã có bài viết **#{$createdArticle->id}** đang được xử lý trong hàng đợi (không tạo trùng bài và không trừ thêm credit).\n\n"
                        ."- **Bài viết:** [#{$createdArticle->id} — {$createdArticle->title}](/articles/{$createdArticle->id})\n"
                        .'- **Trạng thái hiện tại:** `'.data_get($createdArticle->pipeline_status, 'current', 'queued').'` (chưa hoàn tất — theo dõi tiến độ trực tiếp bên dưới).';
                } else {
                    $replyContent = "⏳ **Đã đưa yêu cầu viết bài cho từ khóa \"{$extractedKeyword}\" vào hàng đợi sản xuất SEO (đang xử lý, chưa hoàn tất).**\n\n"
                        ."- **Mã bài viết:** [#{$createdArticle->id}](/articles/{$createdArticle->id})\n"
                        ."- **Pipeline chung:** Top 10 SERP → Nguồn độc lập Gemini & kiểm chứng `article_facts` → Dàn ý → Viết bài → Internal Link & Ảnh → SEO Metadata → QA & Gate kiểm duyệt.\n"
                        ."- **Hồ sơ áp dụng:** **{$appliedSkillName}** · Độ dài mục tiêu **{$lengthTierLabel}**\n"
                        ."- **Chi phí dự kiến:** **{$creditCost} credit** (trần chi phí AI tối đa **\$".number_format((float) config('ai_costs.max_cost_per_article_usd', 0.50), 2)." USD/bài**)\n\n"
                        ."👉 Theo dõi tiến độ thật của bài ngay khung bên dưới hoặc mở trực tiếp tại [Bài viết #{$createdArticle->id}](/articles/{$createdArticle->id}).";
                }

                if ($brainUnderstanding) {
                    $replyContent = "🧠 **Mình hiểu yêu cầu của bạn:** {$brainUnderstanding}\n\n".$replyContent;
                }
            } catch (\App\Exceptions\InsufficientCreditsException $e) {
                Log::warning('Chatbot single article aborted: insufficient credits', [
                    'workspace_id' => $workspace->id,
                    'keyword' => $extractedKeyword,
                    'error' => $e->getMessage(),
                ]);
                $metadata = [
                    'actionType' => 'article_error',
                    'errorCode' => 'INSUFFICIENT_CREDITS',
                    'keyword' => $extractedKeyword,
                ];
                $replyContent = "❌ **Không thể khởi tạo bài viết cho \"{$extractedKeyword}\":** Số dư credit hiện không đủ ({$e->getMessage()}). Không tạo bài giả và chưa trừ credit nào.";
            } catch (Throwable $e) {
                Log::error('Chatbot single article dispatch failed (no fallback template created)', [
                    'workspace_id' => $workspace->id,
                    'keyword' => $extractedKeyword,
                    'error' => $e->getMessage(),
                ]);
                $metadata = [
                    'actionType' => 'article_error',
                    'errorCode' => 'PIPELINE_DISPATCH_FAILED',
                    'keyword' => $extractedKeyword,
                ];
                $replyContent = "❌ **Không thể khởi tạo bài viết cho \"{$extractedKeyword}\":** {$e->getMessage()}.\n\nHệ thống đã ghi log lỗi, **không tạo bài giả** và **không trừ credit**.";
            }
        } elseif ($brainResult !== null) {
            $replyContent = $brainResult['reply'];
            $toolCalls = $brainResult['tool_calls'];
            $metadata = array_merge($metadata, $brainResult['metadata']);
        } elseif ($intent->intent === UserIntentDTO::INTENT_ARTICLE_WRITE && empty($extractedKeyword)) {
            $replyContent = 'Bạn muốn mình tạo bài viết chuẩn SEO cho **từ khóa chính** nào? Hãy nhập trực tiếp từ khóa (ví dụ: *"viết bài về nha khoa smile uy tín"* hoặc *"tạo bài viết bọc răng sứ giá bao nhiêu"*), mình sẽ lập tức phân tích Top 10 SERP và khởi tạo bài viết hoàn chỉnh ngay cho bạn!';
        } else {
            // Luồng thông minh riêng: 1) Điều khiển hệ thống/tự động hóa ngay trong chat -> 2) Suy luận tư vấn & phân tích GSC/GA4 thật
            $cmdResult = $smartCopilot->tryExecuteSystemCommand($content, $workspace, $website);

            if ($cmdResult['handled']) {
                $replyContent = (string) ($cmdResult['reply'] ?? '');
                $toolCalls = $cmdResult['tool_calls'] ?? [];
                $metadata = array_merge($metadata, $cmdResult['metadata'] ?? []);
            } else {
                $smartResult = $smartCopilot->generateSmartAdvisoryReply(
                    userPrompt: $content,
                    historyContext: $historyContextText,
                    workspace: $workspace,
                    website: $website
                );
                $replyContent = $smartResult['reply'];
                $toolCalls = $smartResult['tool_calls'];
                $metadata = array_merge($metadata, $smartResult['metadata']);
            }

            if (! empty($extractedKeyword)) {
                $metadata['keyword'] = $extractedKeyword;
            }
        }

        $assistantMessage = $this->conversationService->addMessage(
            conversation: $conversation,
            role: 'assistant',
            content: $replyContent,
            options: [
                'tool_calls' => ! empty($toolCalls) ? $toolCalls : null,
                'metadata' => ! empty($metadata) ? $metadata : null,
                'action_type' => $metadata['actionType'] ?? null,
                'status' => 'completed',
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Xử lý hội thoại thành công.',
            'data' => [
                'conversation_uuid' => $conversation->uuid,
                'user_message' => $userMessage,
                'assistant_message' => $assistantMessage,
                'reply' => $replyContent,
                'tool_calls' => $toolCalls,
                'metadata' => $metadata,
                'article' => $createdArticle ? [
                    'id' => $createdArticle->id,
                    'title' => $createdArticle->title,
                    'slug' => $createdArticle->slug,
                    'seo_score' => $createdArticle->seo_score,
                    'word_count' => $createdArticle->word_count,
                    'status' => $createdArticle->status instanceof ArticleStatus ? $createdArticle->status->value : (string) $createdArticle->status,
                ] : null,
            ],
        ]);
    }

    /**
     * Khởi tạo bài viết đơn từ Chatbot qua ĐÚNG pipeline & gate tạo bài đơn (SerpResearchJob -> ... -> QAValidationJob).
     * - KHÔNG sinh văn mẫu dự phòng; KHÔNG hardcode seo_score/readability_score/word_count.
     * - Kiểm tra trùng yêu cầu đang chạy (idempotent: gửi 2 lần không tạo 2 bài, không trừ tiền 2 lần).
     * - Kiểm tra credit và cấu hình AI trước khi tạo bài; lỗi thì báo rõ và không tạo bài giả.
     *
     * @param  array<string, mixed>  $writingSettings
     * @return array{
     *     article: Article,
     *     reused: bool,
     *     skill_id: int|null,
     *     skill_name: string|null,
     *     length_tier: string,
     *     length_tier_label: string,
     *     credit_cost: int
     * }
     */
    protected function dispatchSeoArticlePipelineFromChat(
        Workspace $workspace,
        ?Website $website,
        int $userId,
        int $tenantId,
        string $keywordText,
        array $writingSettings = []
    ): array {
        $cleanKw = trim($keywordText);
        $cleanKw = preg_replace('/^(?:từ khóa|từ khoá|về từ khóa|cho từ khóa|chủ đề)\s*[:\-]?\s*/iu', '', $cleanKw);
        $cleanKw = trim((string) $cleanKw, " \t\n\r\0\x0B\"':;,-");

        if ($cleanKw === '') {
            throw new \InvalidArgumentException('Từ khóa viết bài không được để trống.');
        }

        // Kiểm tra ít nhất 1 AI provider khả dụng (trừ khi chạy unit/feature test đã mock)
        $hasAnyAiKey = filled(config('ai.providers.anthropic.api_key'))
            || filled(config('ai.providers.openai.api_key'))
            || filled(config('ai.providers.gemini.api_key'));

        if (! app()->runningUnitTests() && ! $hasAnyAiKey) {
            throw new \RuntimeException('Chưa cấu hình API key AI (Anthropic/OpenAI/Gemini). Vui lòng kiểm tra cấu hình hệ thống.');
        }

        $requestedTier = strtolower(trim((string) ($writingSettings['length_tier'] ?? 'auto')));
        $requestedContentType = strtolower(trim((string) ($writingSettings['content_type'] ?? 'auto')));
        $requestedTone = trim((string) ($writingSettings['tone'] ?? ($writingSettings['tone_of_voice'] ?? 'auto')));

        $effectiveTier = $this->resolveEffectiveLengthTier($cleanKw, $requestedTier, $requestedContentType);
        $tierSpecs = [
            'short' => ['min' => 800, 'max' => 1200, 'label' => 'Ngắn (800–1.200 từ)'],
            'standard' => ['min' => 1200, 'max' => 1800, 'label' => 'Tiêu chuẩn (1.200–1.800 từ)'],
            'comprehensive' => ['min' => 1800, 'max' => 2500, 'label' => 'Chuyên sâu (1.800–2.500 từ)'],
            'advanced' => ['min' => 2500, 'max' => 3500, 'label' => 'Pillar / Toàn diện (2.500–3.500+ từ)'],
        ];
        $spec = $tierSpecs[$effectiveTier] ?? $tierSpecs['comprehensive'];

        $selectedSkillId = ! empty($writingSettings['brand_knowledge_id']) ? (int) $writingSettings['brand_knowledge_id'] : null;
        $brandKnowledge = null;
        if ($selectedSkillId) {
            $brandKnowledge = BrandKnowledgeBase::where('workspace_id', $workspace->id)->find($selectedSkillId);
        }
        if (! $brandKnowledge && $this->orchestrator) {
            $brandKnowledge = $this->orchestrator->loadBrandKnowledge($website ?: $workspace->id, $workspace->id);
        }

        // Luôn bảo đảm $website được resolve từ BrandKnowledge hoặc Website mới nhất của workspace
        // để pipeline Outline/Writing luôn nạp đủ Brand Knowledge & verified_claims
        if (! $website && $brandKnowledge?->website_id) {
            $website = Website::where('workspace_id', $workspace->id)->find($brandKnowledge->website_id);
        }
        if (! $website) {
            $website = Website::where('workspace_id', $workspace->id)->latest('id')->first();
        }

        $creditCost = (int) config('ai_costs.credits.standard_article', 20);

        // Idempotency: nếu cùng từ khóa đã có bài đang chạy trong vòng 15 phút gần đây -> tái sử dụng, không tạo 2 bài hay trừ tiền 2 lần
        $existingRunning = Article::query()
            ->where('workspace_id', $workspace->id)
            ->when($website, fn ($q) => $q->where('website_id', $website->id))
            ->whereRaw('LOWER(focus_keyword) = ?', [mb_strtolower($cleanKw, 'UTF-8')])
            ->where('status', ArticleStatus::DRAFT)
            ->where('created_at', '>=', now()->subMinutes(15))
            ->latest('id')
            ->first();

        if ($existingRunning) {
            $currentStep = (string) data_get($existingRunning->pipeline_status, 'current', '');
            if (in_array($currentStep, ['queued', 'serp_research', 'competitor_crawl', 'outline', 'writing', 'seo_metadata', 'quality_check'], true)) {
                return [
                    'article' => $existingRunning,
                    'reused' => true,
                    'skill_id' => $brandKnowledge?->id,
                    'skill_name' => $brandKnowledge?->brand_name,
                    'length_tier' => $effectiveTier,
                    'length_tier_label' => $spec['label'],
                    'credit_cost' => $creditCost,
                ];
            }
        }

        // Kiểm tra số dư credit trước khi tạo bài (thiếu credit ném InsufficientCreditsException, không tạo bài giả)
        app(\App\Services\Billing\CreditLedgerService::class)->checkCredits($workspace, $creditCost);

        $keyword = Keyword::firstOrCreate(
            [
                'workspace_id' => $workspace->id,
                'website_id' => $website?->id,
                'keyword' => $cleanKw,
            ],
            [
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'language' => $website?->default_language ?? 'vi',
                'status' => KeywordStatus::PENDING,
            ]
        );
        $keyword->update(['status' => KeywordStatus::PROCESSING]);

        $article = Article::create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspace->id,
            'website_id' => $website?->id,
            'brand_knowledge_id' => $brandKnowledge?->id,
            'wordpress_site_id' => $website?->wordpress_site_id,
            'keyword_id' => $keyword->id,
            'user_id' => $userId,
            'title' => $cleanKw,
            'slug' => Str::slug($cleanKw).'-'.Str::random(5),
            'focus_keyword' => $cleanKw,
            'content' => '',
            'word_count' => 0,
            'seo_score' => null,
            'readability_score' => null,
            'status' => ArticleStatus::DRAFT,
            'wp_status' => 'draft',
            'media_plan' => [
                'length_tier' => $effectiveTier,
                'length_tier_label' => $spec['label'],
                'content_type' => $requestedContentType,
                'tone' => $requestedTone,
                'skill_id' => $brandKnowledge?->id,
                'skill_name' => $brandKnowledge?->brand_name,
            ],
            'pipeline_status' => [
                'current' => 'queued',
                'content_brief' => [
                    'execution_mode' => 'single',
                    'source' => 'chatbot',
                    'target_word_count' => (int) round(($spec['min'] + $spec['max']) / 2),
                    'brand_knowledge_id' => $brandKnowledge?->id,
                    'content_type' => $requestedContentType !== 'auto' ? $requestedContentType : null,
                    'tone' => $requestedTone !== 'auto' ? $requestedTone : null,
                ],
            ],
        ]);

        // Đẩy vào đúng pipeline bài đơn: SerpResearchJob -> ... -> QAValidationJob -> PublishContentGateService
        \App\Jobs\SERP\SerpResearchJob::dispatch($keyword, $article->id)->onQueue('ai-research');

        return [
            'article' => $article,
            'reused' => false,
            'skill_id' => $brandKnowledge?->id,
            'skill_name' => $brandKnowledge?->brand_name,
            'length_tier' => $effectiveTier,
            'length_tier_label' => $spec['label'],
            'credit_cost' => $creditCost,
        ];
    }

    /**
     * Tự động nhận diện bậc độ dài bài viết phù hợp nhất với chủ đề/từ khóa nếu user để chế độ 'auto'.
     */
    protected function resolveEffectiveLengthTier(string $keyword, string $requestedTier, string $contentType = 'auto'): string
    {
        if (in_array($requestedTier, ['short', 'standard', 'comprehensive', 'advanced'], true)) {
            return $requestedTier;
        }

        if ($contentType === 'pillar_page') {
            return 'advanced';
        }
        if (in_array($contentType, ['news_industry_update', 'product_description'], true)) {
            return 'short';
        }
        if (in_array($contentType, ['commercial_article', 'comparison_article', 'service_landing_page'], true)) {
            return 'comprehensive';
        }

        $lowerKw = mb_strtolower($keyword, 'UTF-8');
        if (preg_match('/(toàn tập|cẩm nang|tất tần tật|a-z|pillar|chuyên sâu)/iu', $lowerKw)) {
            return 'advanced';
        }
        if (preg_match('/(tin tức|cập nhật|thông báo|mới nhất hôm nay)/iu', $lowerKw)) {
            return 'short';
        }
        if (preg_match('/(giá|bảng giá|so sánh|đánh giá|review|kinh nghiệm|uy tín|tốt nhất|quy trình)/iu', $lowerKw)) {
            return 'comprehensive';
        }

        return 'comprehensive';
    }

    /**
     * Sinh bài viết chuẩn SEO chuyên sâu đa ngành bằng Model Gemini 3.1 Pro Thinking API.
     *
     * @param  array<string, mixed>  $industryProfile
     * @param  array<string, mixed>  $lengthSpec
     * @return array{title: string, content: string, tone_label?: string}
     */
    protected function generateHighQualitySeoArticleWithAi(
        string $keyword,
        ?Website $website,
        mixed $brandKnowledge,
        string $historyContext = '',
        string $industryKey = 'other',
        array $industryProfile = [],
        array $lengthSpec = [],
        string $contentType = 'auto',
        string $tone = 'auto'
    ): array {
        $year = date('Y');
        $brandName = is_object($brandKnowledge) ? ($brandKnowledge->brand_name ?? $website?->name ?? 'Doanh nghiệp') : ($website?->name ?? 'Doanh nghiệp');

        $toneMap = [
            'professional' => 'Chuyên nghiệp, chính xác, khách quan, giàu chiều sâu chuyên môn và đáng tin cậy',
            'chuyên nghiệp' => 'Chuyên nghiệp, chính xác, khách quan, giàu chiều sâu chuyên môn và đáng tin cậy',
            'friendly' => 'Thân thiện, gần gũi, ấm áp, thấu cảm, dễ hiểu và truyền cảm hứng kết nối',
            'thân thiện' => 'Thân thiện, gần gũi, ấm áp, thấu cảm, dễ hiểu và truyền cảm hứng kết nối',
            'authoritative' => 'Chuyên gia uy tín, uy quyền khoa học, lập luận sâu sắc và chứng cứ xác thực',
            'chuyên gia' => 'Chuyên gia uy tín, uy quyền khoa học, lập luận sâu sắc và chứng cứ xác thực',
            'casual' => 'Tự nhiên, trò chuyện, thoải mái, bình dị và dễ tiếp cận',
            'tự nhiên' => 'Tự nhiên, trò chuyện, thoải mái, bình dị và dễ tiếp cận',
            'inspirational' => 'Truyền cảm hứng, tạo động lực mạnh mẽ, khích lệ thay đổi và hành động',
            'truyền cảm hứng' => 'Truyền cảm hứng, tạo động lực mạnh mẽ, khích lệ thay đổi và hành động',
            'humorous' => 'Hài hước, hóm hỉnh, dí dỏm, cuốn hút nhưng vẫn chính xác và tinh tế',
            'hài hước' => 'Hài hước, hóm hỉnh, dí dỏm, cuốn hút nhưng vẫn chính xác và tinh tế',
            'technical' => 'Kỹ thuật chuyên sâu, phân tích chi tiết, thuật ngữ chuyên ngành chuẩn xác',
            'kỹ thuật' => 'Kỹ thuật chuyên sâu, phân tích chi tiết, thuật ngữ chuyên ngành chuẩn xác',
            'học thuật' => 'Học thuật trang trọng, có cấu trúc nghiên cứu và dẫn luận vững vàng',
        ];

        $effectiveTone = 'Chuyên nghiệp, khách quan, giàu chiều sâu chuyên môn và đáng tin cậy';
        if ($tone !== '' && $tone !== 'auto') {
            $effectiveTone = $toneMap[mb_strtolower($tone, 'UTF-8')] ?? $tone;
        } elseif (is_object($brandKnowledge) && ! empty($brandKnowledge->tone_of_voice)) {
            $bTone = mb_strtolower($brandKnowledge->tone_of_voice, 'UTF-8');
            $effectiveTone = $toneMap[$bTone] ?? $brandKnowledge->tone_of_voice;
        }

        $industryName = $industryProfile['name'] ?? 'Đa ngành';
        $industryRulesText = ! empty($industryProfile['content_rules'])
            ? implode("\n   - ", $industryProfile['content_rules'])
            : 'Cung cấp thông tin trung thực, có căn cứ, không phóng đại hoặc cam kết tuyệt đối.';
        $disclaimerText = ! empty($industryProfile['required_disclaimer'])
            ? "\n- Cuối bài phải đính kèm lưu ý: \"{$industryProfile['required_disclaimer']}\""
            : '';

        $minWords = (int) ($lengthSpec['min'] ?? 1500);
        $maxWords = (int) ($lengthSpec['max'] ?? 2200);
        $h2Min = (int) ($lengthSpec['h2_min'] ?? 5);
        $h2Max = (int) ($lengthSpec['h2_max'] ?? 7);
        $contentTypeHint = ($contentType !== '' && $contentType !== 'auto')
            ? "- Loại bài viết (Content Type): {$contentType}"
            : '- Loại bài viết: Tự động tối ưu cấu trúc theo Search Intent của từ khóa';

        $brandContextBlock = '';
        if ($website) {
            $brandId = is_object($brandKnowledge) ? ($brandKnowledge->id ?? null) : null;
            $brandContextBlock = app(\App\Services\Brand\BrandKnowledgeService::class)->buildPromptContext($website, $brandId);
        }

        $prompt = <<<PROMPT
Bạn là Chuyên gia Chiến lược Nội dung SEO (Senior SEO Content Strategist) am hiểu sâu sắc lĩnh vực "{$industryName}". Hãy phân tích chiến lược và viết một bài viết SEO toàn diện, tự nhiên và chuyên sâu về từ khóa: "{$keyword}".

NGỮ CẢNH DOANH NGHIỆP & HỆ THỐNG:
- Thương hiệu / Doanh nghiệp: {$brandName}
- Hồ sơ ngành nghề (Industry Profile): {$industryName}
- Phong cách & Giọng văn yêu cầu (Tone of voice): {$effectiveTone}
{$contentTypeHint}
- Năm hiện tại: {$year}
{$brandContextBlock}
- Ngữ cảnh thảo luận gần đây trong phiên chat của khách hàng:
{$historyContext}

QUY TẮC VIẾT BÀI & CHỐNG HALLUCINATION BẮT BUỘC:
1. Tập trung 100% vào đúng trọng tâm từ khóa "{$keyword}" và ngành "{$industryName}".
2. Viết tự nhiên như chuyên gia thực thụ; không mở đầu bằng câu sáo rỗng; không nhồi nhét từ khóa máy móc.
3. TUYỆT ĐỐI KHÔNG tự bịa đặt số liệu nghiên cứu, giấy phép, chứng nhận, tên bác sĩ/luật sư/chuyên gia hoặc đánh giá khách hàng nếu chưa có trong hồ sơ doanh nghiệp ở trên.
4. Quy tắc chuyên ngành bắt buộc:
   - {$industryRulesText}{$disclaimerText}
5. Cấu trúc bài viết sử dụng chuẩn HTML sạch (chỉ dùng thẻ <h2>, <h3>, <p>, <ul>, <ol>, <li>, <table>, <thead>, <tbody>, <tr>, <th>, <td>, <strong>, <em>). MỖI MỤC <h2> BẮT BUỘC PHẢI MỞ ĐẦU BẰNG ÍT NHẤT 1 ĐOẠN VĂN <p>...</p> dẫn nhập phân tích trước khi liệt kê <ul>/<ol>/<table>.
6. Bài viết phải đạt độ dài từ {$minWords} - {$maxWords} từ tiếng Việt với từ {$h2Min} đến {$h2Max} mục <h2> chính, bao gồm:
   - Phần mở đầu đi thẳng vào nhu cầu và vấn đề cốt lõi của người tìm kiếm "{$keyword}".
   - Phân tích chuyên sâu bản chất, các tiêu chí đánh giá chất lượng hoặc phân loại giải pháp.
   - Bảng so sánh hoặc bảng tổng hợp tiêu chí/chi phí tham khảo minh bạch.
   - Quy trình triển khai / hướng dẫn thực tế từng bước rõ ràng.
   - Các lưu ý quan trọng giúp phòng tránh rủi ro và tối ưu hiệu quả.
   - Phần Câu hỏi thường gặp (FAQ) trả lời trực diện 3-5 thắc mắc thực tế.
7. Trả về đúng định dạng JSON thuần túy (không bọc trong markdown block ```json):
{
  "title": "Tiêu đề bài viết H1 chứa từ khóa",
  "content": "Nội dung bài viết HTML chuẩn thẻ h2 h3 p table ul"
}
PROMPT;

        // Ưu tiên Claude Sonnet (model viết bài chính của hệ thống) kèm Google SEO policy; lỗi mới rơi sang Gemini
        $rawResponse = $this->callClaudeWriter($prompt, $keyword, $lengthSpec, $website?->workspace_id);
        $apiKey = config('ai.providers.gemini.api_key');
        if (! $rawResponse && ! $apiKey) {
            return [
                'title' => mb_convert_case($keyword, MB_CASE_TITLE, 'UTF-8').": Phân Tích Chi Tiết, Tiêu Chí Đánh Giá & Giải Pháp Tối Ưu {$year}",
                'content' => "<h2>Tổng quan về {$keyword}</h2><p>Bài viết phân tích chuyên sâu...</p>",
                'tone_label' => $effectiveTone,
            ];
        }

        // Ưu tiên model Gemini 3.1 Pro cao cấp chuyên suy nghĩ sâu và viết content
        $contentModel = config('ai.providers.gemini.content_model', 'gemini-3.1-pro-preview');
        $fallbackModel = 'gemini-2.5-flash';

        if (! $rawResponse && $apiKey) {
            $rawResponse = $this->callGeminiApi($contentModel, $prompt, $apiKey, asJson: true, timeout: 60);
            if (! $rawResponse) {
                $rawResponse = $this->callGeminiApi($fallbackModel, $prompt, $apiKey, asJson: true, timeout: 50);
            }
        }

        if ($rawResponse) {
            $cleaned = trim($rawResponse);
            $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
            $cleaned = preg_replace('/\s*```$/', '', $cleaned);

            // 1. Thử giải mã JSON hợp lệ
            $json = json_decode($cleaned, true);
            if (is_array($json) && ! empty($json['content'])) {
                $rawTitle = $json['title'] ?? (mb_convert_case($keyword, MB_CASE_TITLE, 'UTF-8').": Cẩm Nang Chuyên Sâu {$year}");

                return [
                    'title' => $this->sanitizeCleanTitle($rawTitle, $keyword, $year),
                    'content' => $this->cleanArticleHtmlContent($json['content']),
                    'tone_label' => $effectiveTone,
                ];
            }

            // 2. Fallback bóc tách Regex an toàn khi JSON unclosed (do bài viết dài chạm token limit)
            $extractedTitle = null;
            if (preg_match('/"title"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $cleaned, $tm)) {
                $decodedTitle = json_decode('"'.$tm[1].'"');
                $extractedTitle = is_string($decodedTitle) ? $decodedTitle : stripcslashes($tm[1]);
            } elseif (preg_match('/"title"\s*:\s*"(.*?)(?:",|\n|$)/u', $cleaned, $tm)) {
                $extractedTitle = stripcslashes($tm[1]);
            }

            if (preg_match('/"content"\s*:\s*"(.*)/su', $cleaned, $cm)) {
                $rawContent = preg_replace('/"\s*\}?\s*$/u', '', $cm[1]) ?? $cm[1];
                $cleanContent = $this->cleanArticleHtmlContent($rawContent);

                if (! empty($cleanContent) && strlen($cleanContent) > 200) {
                    return [
                        'title' => $this->sanitizeCleanTitle($extractedTitle ?: '', $keyword, $year),
                        'content' => $cleanContent,
                        'tone_label' => $effectiveTone,
                    ];
                }
            }

            // 3. Fallback nếu rawResponse là HTML trực tiếp
            if (str_contains($rawResponse, '<h2') || str_contains($rawResponse, '<p') || str_contains($rawResponse, '## ')) {
                $cleanHtml = $rawResponse;
                if (preg_match('/\{[\s\S]*?"content"\s*:\s*"/u', $cleanHtml, $prefixMatch)) {
                    $cleanHtml = substr($cleanHtml, strlen($prefixMatch[0]));
                    $cleanHtml = preg_replace('/"\s*\}?\s*$/u', '', $cleanHtml);
                }

                $cleanHtml = $this->cleanArticleHtmlContent($cleanHtml);
                $title = $extractedTitle ?: (mb_convert_case($keyword, MB_CASE_TITLE, 'UTF-8').": Phân Tích Chi Tiết, Quy Trình & Giải Pháp Tối Ưu {$year}");
                if (preg_match('/<h1[^>]*>(.*?)<\/h1>/i', $cleanHtml, $h1Match)) {
                    $title = strip_tags($h1Match[1]);
                }

                return [
                    'title' => $this->sanitizeCleanTitle($title, $keyword, $year),
                    'content' => $cleanHtml,
                    'tone_label' => $effectiveTone,
                ];
            }
        }

        $cleanTitle = mb_convert_case($keyword, MB_CASE_TITLE, 'UTF-8').": Phân Tích Toàn Diện, Tiêu Chí Đánh Giá & Quy Trình Chuẩn {$year}";
        $disclaimerHtml = ! empty($industryProfile['required_disclaimer'])
            ? "<p><em><strong>Lưu ý chuyên môn:</strong> {$industryProfile['required_disclaimer']}</em></p>"
            : '';

        $fullTemplateContent = <<<HTML
<h2>1. Tổng Quan &amp; Bản Chất Cốt Lõi Về {$keyword}</h2>
<p>Khi tìm hiểu về <strong>{$keyword}</strong> trong lĩnh vực {$industryName}, việc nắm vững các tiêu chuẩn chất lượng, quy trình triển khai và điều kiện áp dụng thực tế là yếu tố then chốt giúp khách hàng và doanh nghiệp đưa ra quyết định chính xác. Bài viết dưới đây phân tích khách quan các khía cạnh trọng tâm cập nhật năm {$year}.</p>
<p>Một giải pháp {$keyword} đạt chuẩn cần đảm bảo tính minh bạch về thông tin chuyên môn, phù hợp với nhu cầu thực tế và đi kèm chính sách hỗ trợ rõ ràng từ {$brandName}.</p>

<h2>2. 5 Tiêu Chí Quan Trọng Khi Đánh Giá &amp; Lựa Chọn {$keyword}</h2>
<ul>
  <li><strong>Năng lực chuyên môn và tính minh bạch:</strong> Thông tin tư vấn rõ ràng, giải thích đầy đủ cơ chế hoạt động, phạm vi đáp ứng và các điều kiện áp dụng thực tế.</li>
  <li><strong>Quy trình triển khai tiêu chuẩn:</strong> Các bước thực hiện được chuẩn hóa khoa học, giúp kiểm soát chất lượng và tiết kiệm thời gian cho khách hàng.</li>
  <li><strong>Công nghệ và giải pháp tối ưu:</strong> Ứng dụng phương pháp hiện đại phù hợp với đặc thù ngành {$industryName}, đảm bảo tính ổn định và an toàn.</li>
  <li><strong>Minh bạch về cấu trúc chi phí:</strong> Mức phí được phân tích rõ theo từng hạng mục, không phát sinh chi phí ẩn ngoài thỏa thuận.</li>
  <li><strong>Chính sách đồng hành và hỗ trợ sau triển khai:</strong> Cam kết hỗ trợ kỹ thuật, bảo hành hoặc giải đáp vướng mắc kịp thời trong suốt quá trình sử dụng.</li>
</ul>

<h2>3. Bảng So Sánh Các Phương Án &amp; Tiêu Chí Triển Khai {$keyword}</h2>
<table>
  <thead>
    <tr>
      <th>Hạng Mục / Phương Án</th>
      <th>Đặc Điểm &amp; Phạm Vi Đáp Ứng</th>
      <th>Chi Phí Tham Khảo</th>
      <th>Đối Tượng Phù Hợp</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>Tư vấn &amp; Đánh giá nhu cầu ban đầu</td>
      <td>Phân tích hiện trạng và xác định mục tiêu cụ thể</td>
      <td>Theo chính sách tư vấn của {$brandName}</td>
      <td>Mọi khách hàng đang tìm hiểu {$keyword}</td>
    </tr>
    <tr>
      <td>Giải pháp {$keyword} Tiêu chuẩn</td>
      <td>Đáp ứng đầy đủ các tiêu chí kỹ thuật và vận hành cốt lõi</td>
      <td>Báo giá minh bạch theo khối lượng/tình trạng thực tế</td>
      <td>Nhu cầu phổ thông, tối ưu ngân sách</td>
    </tr>
    <tr>
      <td>Giải pháp {$keyword} Chuyên sâu / Toàn diện</td>
      <td>Tùy chỉnh chuyên biệt theo yêu cầu cao cấp và hỗ trợ ưu tiên</td>
      <td>Liên hệ nhận phương án &amp; dự toán chi tiết</td>
      <td>Yêu cầu tiêu chuẩn cao, quy mô mở rộng</td>
    </tr>
  </tbody>
</table>

<h2>4. Quy Trình Triển Khai {$keyword} 5 Bước Chuẩn Mực</h2>
<ol>
  <li><strong>Bước 1 - Tiếp nhận thông tin &amp; Khảo sát hiện trạng:</strong> Lắng nghe nhu cầu cụ thể và thu thập dữ liệu cần thiết liên quan đến {$keyword}.</li>
  <li><strong>Bước 2 - Phân tích chuyên môn &amp; Đề xuất phương án:</strong> Xây dựng lộ trình giải pháp phù hợp kèm phân tích ưu nhược điểm và dự toán chi phí minh bạch.</li>
  <li><strong>Bước 3 - Chuẩn bị điều kiện &amp; Tiêu chuẩn kỹ thuật:</strong> Hoàn thiện các bước chuẩn bị cần thiết trước khi tiến hành triển khai chính thức.</li>
  <li><strong>Bước 4 - Thực hiện triển khai theo quy trình chuẩn:</strong> Đảm bảo tuân thủ nghiêm ngặt các quy định an toàn và chất lượng chuyên môn.</li>
  <li><strong>Bước 5 - Nghiệm thu, Bàn giao &amp; Hướng dẫn theo dõi:</strong> Kiểm tra kết quả thực tế, bàn giao đầy đủ thông tin và đồng hành hỗ trợ lâu dài.</li>
</ol>

<h2>5. Câu Hỏi Thường Gặp (FAQ) Về {$keyword}</h2>
<p><strong>Hỏi: Cần chuẩn bị những thông tin gì trước khi lựa chọn giải pháp {$keyword}?</strong><br/>
<em>Trả lời:</em> Bạn nên xác định rõ mục tiêu sử dụng, phạm vi nhu cầu thực tế, ngân sách dự kiến và các yêu cầu đặc thù để chuyên viên tại {$brandName} tư vấn phương án sát thực tế nhất.</p>
<p><strong>Hỏi: Chi phí của {$keyword} phụ thuộc vào những yếu tố nào?</strong><br/>
<em>Trả lời:</em> Chi phí thực tế thường phụ thuộc vào mức độ phức tạp của yêu cầu, gói giải pháp/vật liệu lựa chọn, phạm vi triển khai và các chính sách bảo hành đi kèm.</p>
{$disclaimerHtml}
HTML;

        return [
            'title' => $cleanTitle,
            'content' => $fullTemplateContent,
        ];
    }

    /**
     * Viết bài bằng Claude Sonnet qua AIProviderService (log/cost/credit tập trung). Trả về null nếu không khả dụng.
     *
     * @param  array<string, mixed>  $lengthSpec
     */
    protected function callClaudeWriter(string $prompt, string $keyword, array $lengthSpec, ?int $workspaceId = null): ?string
    {
        if (app()->runningUnitTests() || empty(config('ai.providers.anthropic.api_key'))) {
            return null;
        }

        try {
            $policy = app(\App\Services\SEO\GoogleSeoPolicyService::class)->writingPolicyBlock(
                (int) (($lengthSpec['min'] ?? 1500) + ($lengthSpec['max'] ?? 2200)) / 2,
                (int) ($lengthSpec['min'] ?? 1500),
                (int) ($lengthSpec['max'] ?? 2200)
            );
            $playbookRegistry = app(\App\Services\Brand\EditorialStylePlaybookRegistry::class);
            $brandForPlaybook = $workspaceId
                ? \App\Models\BrandKnowledgeBase::where('workspace_id', $workspaceId)->orderByDesc('is_default')->first()
                : null;
            $playbookBlock = $playbookRegistry->buildPromptBlock($playbookRegistry->resolveForBrand($brandForPlaybook));

            $coreSystem = "Bạn là chuyên gia viết nội dung chuyên sâu bằng tiếng Việt, có tư duy thực chiến của người làm nghề trong ngành.\n"
                ."Ưu tiên cụ thể > chung chung (1 ý – 1 tình huống thực tế), tránh cấu trúc template cứng nhắc, cấm cụm từ AI điển hình, phân biệt rõ dữ liệu thực / ước tính / phân tích chuyên môn, thiếu dữ liệu thì nói rõ cần khảo sát/kiểm chứng và không bịa.\n\n"
                .$playbookBlock."\n\n"
                .$policy."\nChỉ trả JSON thuần {\"title\":..., \"content\":...}.";

            $response = app(\App\Services\AI\AIProviderService::class)->complete(new \App\DTOs\AIRequestDTO(
                systemPrompt: $coreSystem,
                userPrompt: $prompt,
                model: (string) config('ai.providers.anthropic.writing_model', config('ai.providers.anthropic.default_model', 'claude-sonnet-4-6')),
                agentType: \App\Enums\AgentType::WRITING,
                maxTokens: 8000,
                temperature: 0.6,
                workspaceId: $workspaceId,
            ));
            $text = trim((string) $response->content);

            return $text !== '' ? $text : null;
        } catch (Throwable $e) {
            Log::warning('Chat Claude writer failed, falling back to Gemini: '.$e->getMessage(), ['keyword' => $keyword]);

            return null;
        }
    }

    /**
     * Chuẩn hóa tiêu đề bài viết: loại bỏ các tiền tố thừa như "từ khóa:" và ký tự JSON rác.
     */
    protected function sanitizeCleanTitle(string $title, string $keyword, string|int $year): string
    {
        $clean = strip_tags(trim($title));
        $clean = preg_replace('/^(?:giải mã\s+)?(?:từ khóa|về từ khóa|cho từ khóa|chủ đề)\s*[:\-]?\s*/iu', '', $clean) ?? $clean;
        $clean = trim($clean, " \t\n\r\0\x0B\"'{}:;,-");

        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 10) {
            $titleKw = mb_convert_case($keyword, MB_CASE_TITLE, 'UTF-8');

            return "{$titleKw}: Đánh Giá Chi Tiết, Bảng Giá & Tiêu Chuẩn Chất Lượng Mới Nhất {$year}";
        }

        return $clean;
    }

    /**
     * Dọn sạch nội dung HTML bài viết: loại bỏ chuỗi JSON thô, code fence và đóng các thẻ bị cắt cụt.
     */
    protected function cleanArticleHtmlContent(string $raw): string
    {
        $cleaned = trim($raw);

        // Nếu vẫn còn bọc nguyên block JSON thì cắt bỏ phần mở đầu {"title": ..., "content": "
        if (preg_match('/^\s*\{[\s\S]*?"content"\s*:\s*"/u', $cleaned, $match)) {
            $cleaned = substr($cleaned, strlen($match[0]));
            $cleaned = preg_replace('/"\s*\}?\s*$/u', '', $cleaned) ?? $cleaned;
        }

        // Giải mã escape JSON (\n, \", \/) khi nội dung được bóc từ JSON chưa đóng
        if (str_contains($cleaned, '\\"') || str_contains($cleaned, '\\n') || str_contains($cleaned, '\\/')) {
            $decoded = json_decode('"'.str_replace(["\r", "\n"], ['', '\\n'], $cleaned).'"');
            $cleaned = is_string($decoded) ? $decoded : stripcslashes($cleaned);
        }

        $cleaned = preg_replace('/^```(?:html|json)?\s*/i', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;

        // Cắt bỏ thẻ dở dang ở cuối (VD: "<td>abc</t") rồi đóng các thẻ còn mở
        $cleaned = preg_replace('/<[^>]*$/', '', $cleaned) ?? $cleaned;
        foreach (['li', 'ul', 'ol', 'td', 'th', 'tr', 'tbody', 'thead', 'table', 'p', 'h3', 'h2', 'strong', 'em'] as $tag) {
            $open = preg_match_all("/<{$tag}(?:\s[^>]*)?>/i", $cleaned);
            $close = preg_match_all("/<\/{$tag}>/i", $cleaned);
            if ($open > $close) {
                $cleaned .= str_repeat("</{$tag}>", $open - $close);
            }
        }

        return trim($cleaned);
    }

    /**
     * Tạo bộ hình ảnh minh họa bài viết (1 Featured + N Inline):
     * Ưu tiên Stock miễn phí (Unsplash/Pexels) nén tối ưu, nếu không có thì dùng AI tạo ảnh TUYỆT ĐỐI KHÔNG CHÈN CHỮ.
     *
     * @param  array<int, string>  $h2Headings
     * @return array{featured_image: string, inline_images: array<int, array{url: string, alt: string, caption: string, target_h2_index?: int}>, attribution_note: string}
     */
    protected function resolveArticleImagesSet(
        string $keyword,
        string $title,
        string $industryKey = 'other',
        int $inlineCount = 3,
        array $h2Headings = [],
        ?int $workspaceId = null
    ): array {
        $slug = Str::slug($keyword);
        $time = time();
        $inlineCount = max(1, min(7, $inlineCount));

        $industryPools = [
            'healthcare' => [
                'featured' => [
                    'url' => 'https://images.unsplash.com/photo-1629909613654-28e377c37b09?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Professional medical or dental consultation in a modern clinic for {$keyword}, no text",
                    'alt' => "Minh họa chuyên gia tư vấn và thăm khám {$keyword}",
                    'caption' => "Hình minh họa quy trình thăm khám và tư vấn chuyên môn về {$keyword}",
                ],
                'inlines' => [
                    [
                        'url' => 'https://images.unsplash.com/photo-1588776814546-1ffcf47267a5?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Clean modern healthcare equipment and treatment room for {$keyword}, no text",
                        'alt' => "Minh họa trang thiết bị và tiêu chuẩn an toàn cho {$keyword}",
                        'caption' => 'Hình minh họa tiêu chuẩn trang thiết bị và quy trình kiểm soát vô trùng',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1576091160550-2173dba999ef?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Patient care and health checkup consultation for {$keyword}, no text",
                        'alt' => "Minh họa hướng dẫn chăm sóc và theo dõi {$keyword}",
                        'caption' => 'Hình minh họa tư vấn lộ trình theo dõi và chăm sóc sức khỏe đúng cách',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1606811841689-23dfddce3e95?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Modern dental and clinical diagnostics technology for {$keyword}, no text",
                        'alt' => "Minh họa công nghệ chẩn đoán và điều trị {$keyword}",
                        'caption' => 'Hình minh họa ứng dụng công nghệ chẩn đoán hiện đại trong quy trình chuyên khoa',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1551076805-e1869033e561?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Medical specialists reviewing clinical treatment plan for {$keyword}, no text",
                        'alt' => "Minh họa hội chẩn và lập phác đồ chuyên môn cho {$keyword}",
                        'caption' => 'Hình minh họa đánh giá chuyên môn và xây dựng phác đồ cá nhân hóa',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1579684385127-1ef15d508118?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Sterile medical instruments and quality assurance for {$keyword}, no text",
                        'alt' => "Minh họa kiểm định chất lượng vật liệu và vô trùng trong {$keyword}",
                        'caption' => 'Hình minh họa quy trình kiểm soát chất lượng và tiêu chuẩn an toàn y tế',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1505751172876-fa1923c5c528?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Dedicated post-treatment care and follow-up support for {$keyword}, no text",
                        'alt' => "Minh họa chính sách đồng hành và chăm sóc sau thực hiện {$keyword}",
                        'caption' => 'Hình minh họa hướng dẫn chăm sóc định kỳ và đồng hành cùng khách hàng',
                    ],
                ],
            ],
            'real_estate' => [
                'featured' => [
                    'url' => 'https://images.unsplash.com/photo-1560518883-ce09059eeffa?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Modern architectural real estate property and urban skyline for {$keyword}, no text",
                    'alt' => "Minh họa tổng quan thị trường và dự án {$keyword}",
                    'caption' => "Hình minh họa quy hoạch không gian và kiến trúc liên quan đến {$keyword}",
                ],
                'inlines' => [
                    [
                        'url' => 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Bright modern living space and property design for {$keyword}, no text",
                        'alt' => "Minh họa không gian tiện ích và thiết kế của {$keyword}",
                        'caption' => 'Hình minh họa tiêu chuẩn thiết kế không gian và hệ thống tiện ích nội khu',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Real estate legal document review and investment planning for {$keyword}, no text",
                        'alt' => "Minh họa thẩm định pháp lý và bài toán tài chính cho {$keyword}",
                        'caption' => 'Hình minh họa quy trình rà soát hồ sơ pháp lý và hoạch định tài chính',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1512917774080-9991f1c4c750?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Green urban residential landscape and infrastructure for {$keyword}, no text",
                        'alt' => "Minh họa hạ tầng kết nối và cảnh quan đô thị {$keyword}",
                        'caption' => 'Hình minh họa hạ tầng giao thông kết nối và cảnh quan sinh thái',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Contemporary apartment interior handover inspection for {$keyword}, no text",
                        'alt' => "Minh họa tiêu chuẩn bàn giao nội thất và nghiệm thu {$keyword}",
                        'caption' => 'Hình minh họa kiểm tra chất lượng hoàn thiện và tiêu chuẩn bàn giao thực tế',
                    ],
                ],
            ],
            'legal' => [
                'featured' => [
                    'url' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Professional legal consultation office and law books for {$keyword}, no text",
                    'alt' => "Minh họa tư vấn pháp lý và quy định về {$keyword}",
                    'caption' => "Hình minh họa tra cứu căn cứ pháp lý và quy trình thực hiện {$keyword}",
                ],
                'inlines' => [
                    [
                        'url' => 'https://images.unsplash.com/photo-1450101499163-c8848c66ca85?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Reviewing legal dossier and official contracts on desk for {$keyword}, no text",
                        'alt' => "Minh họa chuẩn bị hồ sơ và thủ tục cho {$keyword}",
                        'caption' => 'Hình minh họa rà soát danh mục hồ sơ và văn bản theo quy định hiện hành',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1521791136064-7986c2920216?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Professional advisory meeting with client for {$keyword}, no text",
                        'alt' => "Minh họa giải đáp vướng mắc thực tế về {$keyword}",
                        'caption' => 'Hình minh họa trao đổi và làm rõ quyền lợi, nghĩa vụ pháp lý',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1507679799987-c73779587ccf?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Corporate compliance and regulatory workflow for {$keyword}, no text",
                        'alt' => "Minh họa quy trình thẩm định và nộp hồ sơ {$keyword}",
                        'caption' => 'Hình minh họa các bước thực hiện thủ tục hành chính và tuân thủ pháp luật',
                    ],
                ],
            ],
            'technology' => [
                'featured' => [
                    'url' => 'https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Modern SaaS analytics dashboard and cloud software workflow for {$keyword}, no text",
                    'alt' => "Minh họa giao diện giải pháp công nghệ {$keyword}",
                    'caption' => "Hình minh họa hệ thống quản trị dữ liệu và tự động hóa quy trình {$keyword}",
                ],
                'inlines' => [
                    [
                        'url' => 'https://images.unsplash.com/photo-1460925895917-afdab827c52f?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Enterprise software integration and team collaboration for {$keyword}, no text",
                        'alt' => "Minh họa triển khai và tích hợp hệ thống {$keyword}",
                        'caption' => 'Hình minh họa khả năng kết nối dữ liệu và tối ưu hiệu suất làm việc',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1563986768609-322da13575f3?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Data security and cloud infrastructure protection for {$keyword}, no text",
                        'alt' => "Minh họa tiêu chuẩn bảo mật và vận hành {$keyword}",
                        'caption' => 'Hình minh họa kiến trúc bảo mật và hỗ trợ kỹ thuật vận hành',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Software engineering team onboarding and customer success for {$keyword}, no text",
                        'alt' => "Minh họa đào tạo vận hành và chuyển giao công nghệ {$keyword}",
                        'caption' => 'Hình minh họa quy trình hướng dẫn vận hành và đồng hành kỹ thuật',
                    ],
                ],
            ],
            'travel' => [
                'featured' => [
                    'url' => 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Scenic travel destination landscape and resort experience for {$keyword}, no text",
                    'alt' => "Minh họa điểm đến và hành trình trải nghiệm {$keyword}",
                    'caption' => "Hình minh họa không gian cảnh quan và trải nghiệm thực tế cho {$keyword}",
                ],
                'inlines' => [
                    [
                        'url' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Comfortable hospitality resort accommodation and amenities for {$keyword}, no text",
                        'alt' => "Minh họa dịch vụ lưu trú và tiện ích trong hành trình {$keyword}",
                        'caption' => 'Hình minh họa tiêu chuẩn lưu trú và tiện nghi nghỉ dưỡng',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Travel itinerary planning with map and luggage for {$keyword}, no text",
                        'alt' => "Minh họa chuẩn bị lịch trình và kinh nghiệm đi {$keyword}",
                        'caption' => 'Hình minh họa lập kế hoạch lịch trình và chuẩn bị hành trang di chuyển',
                    ],
                    [
                        'url' => 'https://images.unsplash.com/photo-1476514525535-07fb3b4ae5f1?auto=format&fit=crop&w=1200&q=80',
                        'desc' => "Local cultural exploration and nature sightseeing for {$keyword}, no text",
                        'alt' => "Minh họa khám phá văn hóa và ẩm thực địa phương {$keyword}",
                        'caption' => 'Hình minh họa hoạt động tham quan và trải nghiệm văn hóa bản địa',
                    ],
                ],
            ],
        ];

        $defaultPool = [
            'featured' => [
                'url' => 'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=1200&q=80',
                'desc' => "Professional business and product showcase environment for {$keyword}, no text",
                'alt' => "Minh họa tổng quan và tiêu chí đánh giá {$keyword}",
                'caption' => "Hình minh họa phân tích chuyên môn và giải pháp tối ưu cho {$keyword}",
            ],
            'inlines' => [
                [
                    'url' => 'https://images.unsplash.com/photo-1552664730-d307ca884978?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Professional team analyzing quality standards and workflow for {$keyword}, no text",
                    'alt' => "Minh họa quy trình kiểm định chất lượng và triển khai {$keyword}",
                    'caption' => 'Hình minh họa quy trình đánh giá tiêu chuẩn kỹ thuật và chất lượng thực tế',
                ],
                [
                    'url' => 'https://images.unsplash.com/photo-1556761175-5973dc0f32e7?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Customer consultation and support service for {$keyword}, no text",
                    'alt' => "Minh họa tư vấn giải pháp và hỗ trợ khách hàng về {$keyword}",
                    'caption' => 'Hình minh họa đồng hành tư vấn và hỗ trợ khách hàng trong quá trình sử dụng',
                ],
                [
                    'url' => 'https://images.unsplash.com/photo-1542744173-8e7e53415bb0?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Strategic planning and transparent cost comparison for {$keyword}, no text",
                    'alt' => "Minh họa phân tích phương án và tối ưu chi phí {$keyword}",
                    'caption' => 'Hình minh họa đối chiếu các tiêu chí chất lượng và giải pháp triển khai',
                ],
                [
                    'url' => 'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=1200&q=80',
                    'desc' => "Step by step implementation and quality check for {$keyword}, no text",
                    'alt' => "Minh họa nghiệm thu và cam kết chất lượng {$keyword}",
                    'caption' => 'Hình minh họa quy trình kiểm tra kết quả và bàn giao tiêu chuẩn',
                ],
            ],
        ];

        $stockPool = $industryPools[$industryKey] ?? $defaultPool;
        $inlineTemplates = $stockPool['inlines'] ?? $defaultPool['inlines'];

        // 1. Ảnh đại diện (Featured Image)
        $featuredUrl = $this->downloadAndOptimizeStockPhoto($stockPool['featured']['url'], "stock-featured-{$slug}-{$time}");
        if (! $featuredUrl) {
            $featuredUrl = $this->generateAiImageWithoutText($keyword, $stockPool['featured']['desc'], "ai-featured-{$slug}-{$time}");
        }
        $featuredUrl = $featuredUrl ?: $stockPool['featured']['url'];

        // 2. Phân bổ đều N ảnh inline vào các mục H2 của bài viết
        $imagePlanner = app(\App\Services\Media\ImagePlannerService::class);
        $distributedHeadings = $imagePlanner->selectDistributedHeadings($h2Headings, $inlineCount, $keyword);

        $inlineImages = [];
        for ($i = 0; $i < $inlineCount; $i++) {
            $tpl = $inlineTemplates[$i % count($inlineTemplates)];
            $targetH2 = $distributedHeadings[$i]['heading'] ?? '';
            $targetH2Index = (int) ($distributedHeadings[$i]['h2_index'] ?? ($i + 1));
            $cleanH2Text = trim(preg_replace('/^\d+[\.\)]\s*/u', '', $targetH2) ?? $targetH2);

            $inlineSrc = 'Ảnh minh họa Stock Unsplash / Pexels';
            $inlineUrl = $this->downloadAndOptimizeStockPhoto($tpl['url'], "stock-inline-".($i + 1)."-{$slug}-{$time}");
            if (! $inlineUrl) {
                $inlineUrl = $this->generateAiImageWithoutText(
                    $keyword,
                    $tpl['desc'].($cleanH2Text !== '' ? " illustrating {$cleanH2Text}" : ''),
                    "ai-inline-".($i + 1)."-{$slug}-{$time}"
                );
                $inlineSrc = 'Ảnh minh họa AI Photorealistic';
            }
            $inlineUrl = $inlineUrl ?: $tpl['url'];

            $contextualAlt = $cleanH2Text !== ''
                ? "Hình minh họa {$cleanH2Text} — {$keyword}"
                : $tpl['alt'];
            $contextualCaption = $cleanH2Text !== ''
                ? "Hình minh họa cho phần: {$cleanH2Text} ({$inlineSrc})"
                : "{$tpl['caption']} ({$inlineSrc})";

            $inlineImages[] = [
                'url' => $inlineUrl,
                'alt' => $contextualAlt,
                'caption' => $contextualCaption,
                'target_h2_index' => $targetH2Index,
            ];
        }

        $attributionNote = 'Hình ảnh trong bài viết là hình minh họa chuyên đề được phân bổ tự động theo cấu trúc H2 và tối ưu chuẩn WebP từ thư viện thương mại miễn phí bản quyền (Unsplash/Pexels) hoặc AI minh họa ngữ cảnh.';

        return [
            'featured_image' => $featuredUrl,
            'attribution_note' => $attributionNote,
            'inline_images' => $inlineImages,
        ];
    }

    /**
     * Tải ảnh stock từ internet và nén tối ưu dung lượng dưới 120KB lưu vào public storage.
     */
    protected function downloadAndOptimizeStockPhoto(string $url, string $subPath): ?string
    {
        try {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_TIMEOUT, 12);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            $body = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $mimeType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'image/jpeg';
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 300 && ! empty($body)) {
                /** @var ImageOptimizationService $optimizer */
                $optimizer = app(ImageOptimizationService::class);
                $opt = $optimizer->optimize($body, $mimeType);
                $saveContents = $opt['contents'] ?? $body;
                $ext = $opt['extension'] ?? 'jpg';

                $fileName = "articles_media/{$subPath}.{$ext}";
                $fullPath = storage_path('app/public/'.$fileName);
                if (! is_dir(dirname($fullPath))) {
                    mkdir(dirname($fullPath), 0755, true);
                }
                file_put_contents($fullPath, $saveContents);

                return asset('storage/'.$fileName);
            }
        } catch (Throwable $e) {
            Log::warning("downloadAndOptimizeStockPhoto warning: {$e->getMessage()}");
        }

        return null;
    }

    /**
     * Tạo ảnh bằng AI với luật phủ định nghiêm ngặt: TUYỆT ĐỐI KHÔNG CHÈN CHỮ để tránh lỗi chính tả.
     */
    protected function generateAiImageWithoutText(string $keyword, string $themeDescription, string $subPath): ?string
    {
        $apiKey = config('ai.providers.gemini.api_key');
        if (! $apiKey) {
            return null;
        }

        try {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key='.$apiKey;
            // Chỉ thị rõ ràng: KHÔNG chữ, KHÔNG text, KHÔNG logo, KHÔNG biển hiệu
            $imagePrompt = "A professional, photorealistic high-end photography: {$themeDescription}, focus topic: {$keyword}. Bright, clean setting, natural lighting, ultra sharp focus, 8k resolution. STRICT NEGATIVE INSTRUCTIONS: DO NOT INCLUDE ANY TEXT, NO LETTERS, NO WORDS, NO TYPOS, NO TYPOGRAPHY, NO WATERMARKS, NO LOGOS, NO SIGNBOARDS, NO WRITING ON WALLS. PURE PHOTOGRAPHY ONLY.";

            $payload = [
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $imagePrompt]]],
                ],
            ];

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($res === false || $curlErr !== '') {
                Log::error("callGeminiApi cURL error with model {$model}: {$curlErr}");

                return null;
            }

            $json = json_decode((string) $res, true);
            if ($httpCode >= 400 || ! empty($json['error'])) {
                $apiErr = is_array($json['error'] ?? null)
                    ? ($json['error']['message'] ?? json_encode($json['error']))
                    : substr((string) $res, 0, 300);
                Log::error("callGeminiApi HTTP {$httpCode} error with model {$model}: {$apiErr}");

                return null;
            }

            $parts = $json['candidates'][0]['content']['parts'] ?? [];
            foreach ($parts as $part) {
                if (! empty($part['inlineData']['data'])) {
                    $imageData = base64_decode($part['inlineData']['data']);
                    $ext = ($part['inlineData']['mimeType'] ?? '') === 'image/jpeg' ? 'jpg' : 'png';
                    $fileName = "articles_media/{$subPath}.{$ext}";

                    $fullPath = storage_path('app/public/'.$fileName);
                    if (! is_dir(dirname($fullPath))) {
                        mkdir(dirname($fullPath), 0755, true);
                    }
                    file_put_contents($fullPath, $imageData);

                    return asset('storage/'.$fileName);
                }
            }
        } catch (Throwable $e) {
            Log::warning("generateAiImageWithoutText warning: {$e->getMessage()}");
        }

        return null;
    }

    /**
     * Rải đều các ảnh minh họa nội dung (inline images) vào các mục H2 của bài viết
     * và đặt tự nhiên sau đoạn văn <p>...</p> đầu tiên bên trong mỗi mục H2 được chọn.
     *
     * @param  array<int, array{url: string, alt: string, caption: string, target_h2_index?: int}>  $inlineImages
     */
    protected function insertInlineImagesIntoArticle(string $content, array $inlineImages, string $attributionNote = ''): string
    {
        if (empty($inlineImages)) {
            if (! empty($attributionNote)) {
                $content .= "\n\n<div class=\"article-source-attribution text-xs text-slate-500 border-t border-slate-200 pt-3 mt-6 italic\" style=\"font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 12px; margin-top: 24px; font-style: italic;\">📌 <strong>Ghi chú xuất xứ hình ảnh & nội dung:</strong> {$attributionNote}</div>";
            }

            return $content;
        }

        preg_match_all('/<\/h2>/i', $content, $h2CloseMatches, PREG_OFFSET_CAPTURE);
        $totalH2 = count($h2CloseMatches[0] ?? []);
        $totalInline = count($inlineImages);

        if ($totalH2 === 0) {
            $modified = $content;
            foreach ($inlineImages as $img) {
                $modified .= "\n\n".$this->buildFigureHtml($img);
            }
            if (! empty($attributionNote) && ! str_contains($modified, 'article-source-attribution')) {
                $modified .= "\n\n<div class=\"article-source-attribution text-xs text-slate-500 border-t border-slate-200 pt-3 mt-6 italic\" style=\"font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 12px; margin-top: 24px; font-style: italic;\">📌 <strong>Ghi chú xuất xứ hình ảnh & nội dung:</strong> {$attributionNote}</div>";
            }

            return $modified;
        }

        // Xác định chỉ mục H2 (1-based) cho từng ảnh để rải đều từ đầu đến cuối bài
        $usableH2 = ($totalH2 > $totalInline && $totalH2 > 3) ? ($totalH2 - 1) : $totalH2;
        $insertionsByH2Index = [];
        foreach ($inlineImages as $idx => $img) {
            $targetH2Index = (int) ($img['target_h2_index'] ?? 0);
            if ($targetH2Index <= 0 || $targetH2Index > $totalH2) {
                $targetH2Index = (int) floor(($idx * $usableH2) / max(1, $totalInline)) + 1;
                $targetH2Index = max(1, min($totalH2, $targetH2Index));
            }
            $insertionsByH2Index[$targetH2Index][] = $this->buildFigureHtml($img);
        }

        // Chèn từ mục H2 cuối ngược về đầu để không làm lệch offset chuỗi
        krsort($insertionsByH2Index);
        $modified = $content;

        foreach ($insertionsByH2Index as $h2Index1Based => $figuresHtmlList) {
            $combinedFigures = implode("\n", $figuresHtmlList);
            $arrIdx = $h2Index1Based - 1;
            if (! isset($h2CloseMatches[0][$arrIdx])) {
                $modified .= "\n\n".$combinedFigures;
                continue;
            }

            $h2CloseOffset = $h2CloseMatches[0][$arrIdx][1] + strlen($h2CloseMatches[0][$arrIdx][0]);
            $nextH2Offset = isset($h2CloseMatches[0][$arrIdx + 1])
                ? $h2CloseMatches[0][$arrIdx + 1][1]
                : strlen($modified);

            // Tìm thẻ </p> đầu tiên trong phạm vi của mục H2 này để đặt ảnh ngay sau đoạn dẫn nhập
            $sectionSlice = substr($modified, $h2CloseOffset, max(0, $nextH2Offset - $h2CloseOffset));
            if (preg_match('/<\/p>/i', $sectionSlice, $pMatch, PREG_OFFSET_CAPTURE)) {
                $insertPos = $h2CloseOffset + $pMatch[0][1] + strlen($pMatch[0][0]);
            } else {
                $insertPos = $h2CloseOffset;
            }

            $modified = substr($modified, 0, $insertPos)."\n".$combinedFigures."\n".substr($modified, $insertPos);
        }

        if (! empty($attributionNote) && ! str_contains($modified, 'article-source-attribution')) {
            $modified .= "\n\n<div class=\"article-source-attribution text-xs text-slate-500 border-t border-slate-200 pt-3 mt-6 italic\" style=\"font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 12px; margin-top: 24px; font-style: italic;\">📌 <strong>Ghi chú xuất xứ hình ảnh & nội dung:</strong> {$attributionNote}</div>";
        }

        return $modified;
    }

    /**
     * @param  array{url: string, alt: string, caption: string}  $img
     */
    protected function buildFigureHtml(array $img): string
    {
        return <<<HTML
<figure class="my-6 text-center" style="margin: 24px 0; text-align: center;">
  <img src="{$img['url']}" alt="{$img['alt']}" class="rounded-xl shadow-md mx-auto w-full max-h-[460px] object-cover" style="border-radius: 12px; max-height: 460px; width: 100%; object-fit: cover;" loading="lazy" />
  <figcaption class="text-xs text-slate-500 mt-2 italic" style="font-size: 13px; color: #64748b; font-style: italic; margin-top: 8px;">📷 {$img['caption']}</figcaption>
</figure>
HTML;
    }

    /**
     * Gọi Gemini API thoại trực tiếp giữ ngữ cảnh lịch sử.
     */
    protected function generateConversationalAiReply(
        string $userPrompt,
        string $historyContext,
        ?Website $website,
        Workspace $workspace
    ): string {
        $brandKnowledge = $this->orchestrator ? $this->orchestrator->loadBrandKnowledge($website ?: $workspace->id, $workspace->id) : null;
        $brandName = $brandKnowledge?->brand_name ?? $website?->name ?? 'Doanh nghiệp của bạn';

        $prompt = <<<PROMPT
Bạn là Aura SEO Assistant — Cố vấn Chiến lược SEO & Chuyên gia Tối ưu Nội dung cao cấp của hệ thống SaaS AuraSEO.
Thương hiệu phục vụ: {$brandName}
Lịch sử trao đổi trước đó giữa bạn và khách hàng:
{$historyContext}

Câu nói / Yêu cầu mới nhất của khách hàng: "{$userPrompt}"

Hãy trả lời khách hàng một cách thông minh, chuẩn xác, giữ đúng mạch ngữ cảnh của các tin nhắn trước. Nếu khách hàng muốn viết bài, hãy gợi ý cấu trúc outline hoặc từ khóa trọng tâm. Định dạng bằng Markdown đẹp mắt, có bullet points.
PROMPT;

        $apiKey = config('ai.providers.gemini.api_key');
        $model = config('ai.providers.gemini.content_model', 'gemini-3.1-pro-preview');

        $reply = $this->callGeminiApi($model, $prompt, $apiKey);
        if (! $reply) {
            $reply = $this->callGeminiApi('gemini-2.5-flash', $prompt, $apiKey);
        }

        return $reply ?: 'Tôi đã ghi nhận yêu cầu của bạn. Bạn muốn tôi phân tích từ khóa hay bắt đầu khởi tạo bài viết chuẩn SEO ngay?';
    }

    /**
     * Hàm gọi trực tiếp Gemini API với timeout và kiểm tra an toàn.
     */
    protected function callGeminiApi(string $model, string $promptText, string $apiKey, bool $asJson = false, int $timeout = 90): ?string
    {
        try {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent?key='.$apiKey;
            $generationConfig = [
                'temperature' => 0.4,
                'maxOutputTokens' => $asJson ? 8192 : 4000,
            ];

            if ($asJson) {
                $generationConfig['responseMimeType'] = 'application/json';
            }

            $payload = [
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $promptText]]],
                ],
                'generationConfig' => $generationConfig,
            ];

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($res === false || $curlErr !== '') {
                Log::error("callGeminiApi cURL error with model {$model}: {$curlErr}");

                return null;
            }

            $json = json_decode((string) $res, true);
            if ($httpCode >= 400 || ! empty($json['error'])) {
                $apiErr = is_array($json['error'] ?? null)
                    ? ($json['error']['message'] ?? json_encode($json['error']))
                    : substr((string) $res, 0, 300);
                Log::error("callGeminiApi HTTP {$httpCode} error with model {$model}: {$apiErr}");

                return null;
            }

            $parts = $json['candidates'][0]['content']['parts'] ?? [];
            $nonThought = [];
            $allTexts = [];
            if (is_array($parts)) {
                foreach ($parts as $p) {
                    if (is_array($p) && isset($p['text']) && is_string($p['text'])) {
                        $allTexts[] = $p['text'];
                        if (empty($p['thought'])) {
                            $nonThought[] = $p['text'];
                        }
                    }
                }
            }

            if (! empty($nonThought)) {
                return implode("\n", $nonThought);
            }
            if (! empty($allTexts)) {
                return implode("\n", $allTexts);
            }

            return $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
        } catch (Throwable $e) {
            Log::error("callGeminiApi error with model {$model}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Xử lý tương tác chuyển đổi / kích hoạt Skill Doanh Nghiệp (Brand Knowledge & Industry Profile).
     */
    protected function handleSkillSwitchInteraction(
        Workspace $workspace,
        Conversation $conversation,
        mixed $user,
        ?Website $website,
        string $skillQuery
    ): JsonResponse {
        $skillQuery = trim($skillQuery);
        $foundSkill = null;

        if ($skillQuery !== '') {
            $foundSkill = BrandKnowledgeBase::where('workspace_id', $workspace->id)
                ->where(function ($q) use ($skillQuery) {
                    $q->where('brand_name', 'LIKE', "%{$skillQuery}%")
                      ->orWhere('industry_key', 'LIKE', "%{$skillQuery}%")
                      ->orWhere('tagline', 'LIKE', "%{$skillQuery}%");
                })
                ->first();
        }

        // Lấy danh sách tất cả các Skills sẵn có của Workspace để hỗ trợ gợi ý
        $allSkills = BrandKnowledgeBase::where('workspace_id', $workspace->id)->get();

        if (! $foundSkill && $skillQuery === '' && $allSkills->isNotEmpty()) {
            $foundSkill = $allSkills->firstWhere('is_default', true) ?: $allSkills->first();
        }

        if ($foundSkill) {
            // Cập nhật Skill đang hoạt động vào context_summary của Conversation
            $conversation->update([
                'context_summary' => "Skill: {$foundSkill->brand_name} [ID:{$foundSkill->id}] (Ngành: {$foundSkill->industry_key})",
            ]);

            $industryRegistry = app(\App\Services\Brand\IndustryProfileRegistry::class);
            $industryKey = $foundSkill->industry_key ?: 'other';
            $profile = $industryRegistry->getProfile($industryKey);
            $industryName = $profile['name'] ?? ($foundSkill->business_profile['primary_industry'] ?? 'Chuyên sâu');
            $ymylLevel = strtoupper((string) ($profile['ymyl_level'] ?? 'medium'));
            $tone = $foundSkill->tone_of_voice ?: 'Chuyên nghiệp, đáng tin cậy';

            $usps = ! empty($foundSkill->unique_selling_points)
                ? implode(', ', array_slice((array) $foundSkill->unique_selling_points, 0, 3))
                : 'Tiêu chuẩn chất lượng vượt trội';
            $terms = ! empty($foundSkill->preferred_terms)
                ? implode(', ', array_slice((array) $foundSkill->preferred_terms, 0, 4))
                : 'Thuật ngữ ngành chuẩn hóa';

            $replyContent = "🎯 **Đã kích hoạt Skill Doanh Nghiệp: \"{$foundSkill->brand_name}\"!**\n\n"
                ."- **Lĩnh vực & Hồ sơ ngành:** **{$industryName}** (`{$industryKey}`)\n"
                ."- **Tiêu chuẩn E-E-A-T & YMYL:** Mức độ **{$ymylLevel}** (Kiểm duyệt chuyên môn & chống suy diễn thông tin)\n"
                ."- **Phong cách & Giọng văn (Tone):** **{$tone}**\n"
                ."- **Lợi thế cạnh tranh & USPs:** *{$usps}*\n"
                ."- **Thuật ngữ chuyên ngành ưu tiên:** *{$terms}*\n\n"
                ."👉 *Từ bây giờ, tất cả các bài viết chuẩn SEO, dàn ý chiến lược H2/H3 và phản hồi trong cuộc trò chuyện này sẽ tự động tuân thủ theo tri thức, quy tắc và góc nhìn của Skill **{$foundSkill->brand_name}**!*\n\n"
                ."Bạn muốn viết bài về chủ đề hoặc từ khóa nào cho Skill này? (Ví dụ: gõ *\"viết bài về [từ khóa]\"*)";

            $toolCalls = [
                [
                    'id' => 'tc-skill-activate',
                    'tool' => "skill_activator: {$foundSkill->brand_name} ({$industryName})",
                    'status' => 'completed',
                ],
            ];

            $metadata = [
                'actionType' => 'skill_switched',
                'skillId' => $foundSkill->id,
                'skillName' => $foundSkill->brand_name,
                'industryKey' => $industryKey,
                'industryName' => $industryName,
                'tone' => $tone,
            ];

            $assistantMessage = $this->conversationService->addMessage(
                conversation: $conversation,
                role: 'assistant',
                content: $replyContent,
                options: [
                    'tool_calls' => $toolCalls,
                    'metadata' => $metadata,
                    'action_type' => 'skill_switched',
                    'status' => 'completed',
                ]
            );

            return response()->json([
                'success' => true,
                'message' => "Đã kích hoạt Skill Doanh nghiệp: {$foundSkill->brand_name}",
                'data' => [
                    'conversation_id' => $conversation->id,
                    'conversation_uuid' => $conversation->uuid,
                    'assistant_message' => $assistantMessage,
                    'reply' => $replyContent,
                    'tool_calls' => $toolCalls,
                    'metadata' => $metadata,
                ],
            ]);
        }

        // Trường hợp không tìm thấy Skill
        $skillsListText = '';
        if ($allSkills->isNotEmpty()) {
            $skillsListText = "\n\n**Các Skill Doanh nghiệp hiện có sẵn trong hệ thống:**\n";
            foreach ($allSkills as $s) {
                $skillsListText .= "- **{$s->brand_name}** (Ngành: {$s->industry_key}) → Gõ: `dùng skill {$s->brand_name}`\n";
            }
        }

        $replyContent = "⚠️ Hệ thống chưa tìm thấy Skill Doanh nghiệp nào khớp với từ khóa **\"{$skillQuery}\"**."
            .$skillsListText
            ."\n👉 Bạn có thể vào mục **[Hồ Sơ Doanh Nghiệp & Brand Knowledge](/brand-knowledge)** để tạo thêm Skill ngành nghề mới!";

        $assistantMessage = $this->conversationService->addMessage(
            conversation: $conversation,
            role: 'assistant',
            content: $replyContent,
            options: [
                'status' => 'completed',
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Chưa tìm thấy Skill phù hợp.',
            'data' => [
                'conversation_id' => $conversation->id,
                'conversation_uuid' => $conversation->uuid,
                'assistant_message' => $assistantMessage,
                'reply' => $replyContent,
                'tool_calls' => [],
                'metadata' => [],
            ],
        ]);
    }

    /**
     * Xác định Workspace từ Request context hoặc Header/User.
     */
    protected function resolveWorkspace(Request $request): Workspace
    {
        /** @var Workspace|null $workspace */
        $workspace = $request->attributes->get('current_workspace');

        if (! $workspace) {
            $workspaceId = $request->header('X-Workspace-Id')
                ?: $request->query('workspace_id')
                ?: $request->user()?->default_workspace_id;

            if ($workspaceId) {
                $workspace = Workspace::find((int) $workspaceId);
            }
        }

        if (! $workspace && $request->user()) {
            $workspace = $request->user()->workspaces()->wherePivot('is_active', true)->first();
        }

        if (! $workspace) {
            abort(404, 'Không tìm thấy Không gian làm việc (Workspace) hợp lệ.');
        }

        return $workspace;
    }
}
