<?php

namespace App\Services\Chatbot;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Exceptions\InsufficientCreditsException;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\AI\JsonResponseParser;
use App\Services\Bulk\BulkGenerationService;
use App\Services\SEO\Automation\SeoAutomationSchedulerService;
use App\Services\SEO\Intelligence\ClaudeSeoDataAnalystService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lập kế hoạch nội dung hàng loạt từ dữ liệu thật (GSC/GA4 + bài viết đã có + Brand Knowledge),
 * cho phép người dùng chỉnh sửa qua hội thoại tự nhiên và xác nhận để tự tạo BulkBatch + lịch Autopilot.
 */
class AuraBulkPlanService
{
    public function __construct(
        protected AIProviderService $aiProvider,
        protected JsonResponseParser $jsonParser,
        protected BulkGenerationService $bulkGenerationService,
        protected SeoAutomationSchedulerService $schedulerService,
        protected ClaudeSeoDataAnalystService $analystService,
    ) {}

    /**
     * Đề xuất kế hoạch chuỗi bài viết mới dựa trên GSC/GA4, bài viết đã có và yêu cầu người dùng.
     *
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function proposePlan(
        string $userRequest,
        Workspace $workspace,
        ?Website $website,
        ?string $topicHint = null
    ): array {
        $website ??= Website::where('workspace_id', $workspace->id)->first();
        if (! $website) {
            return [
                'reply' => 'Workspace hiện chưa có website nào. Bạn hãy thêm website tại **Quản lý Websites** (`/websites`) trước rồi nhắn lại mình để lên kế hoạch bài viết nhé.',
                'tool_calls' => [],
                'metadata' => ['actionType' => 'bulk_plan_error'],
            ];
        }

        $context = $this->collectPlanningContext($workspace, $website);
        $plan = $this->generatePlanWithAi($userRequest, $topicHint, $workspace, $website, $context);

        return $this->formatDraftPlanResponse($plan, $website, 'Đề xuất kế hoạch nội dung hàng loạt');
    }

    /**
     * Chỉnh sửa bản nháp kế hoạch đang chờ duyệt theo yêu cầu tự nhiên của người dùng
     * (bỏ/thêm từ khóa, đổi số bài/ngày, đổi giờ đăng, đổi chế độ tự động...).
     *
     * @param  array<string, mixed>  $currentPlan
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function revisePlan(
        string $editInstruction,
        array $currentPlan,
        Workspace $workspace,
        ?Website $website
    ): array {
        $website ??= Website::where('workspace_id', $workspace->id)->first();
        $updated = $this->applyRevisionWithAi($editInstruction, $currentPlan, $workspace);

        return $this->formatDraftPlanResponse(
            $updated,
            $website,
            'Đã cập nhật kế hoạch theo yêu cầu của bạn'
        );
    }

    /**
     * Xác nhận kế hoạch: cập nhật lịch Autopilot (số bài/ngày, khung giờ) và tạo BulkBatch chạy tự động.
     *
     * @param  array<string, mixed>  $plan
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function confirmAndSchedulePlan(
        array $plan,
        Workspace $workspace,
        ?Website $website,
        ?User $actor = null
    ): array {
        $website ??= Website::where('workspace_id', $workspace->id)->first();
        if (! $website) {
            return [
                'reply' => 'Không tìm thấy website mục tiêu để lên lịch. Bạn hãy chọn website ở góc trên rồi nhắn **"Duyệt"** lại nhé.',
                'tool_calls' => [],
                'metadata' => ['actionType' => 'bulk_plan_error'],
            ];
        }

        $keywords = array_values(array_filter(array_map(
            fn ($item) => is_array($item) ? trim((string) ($item['keyword'] ?? '')) : trim((string) $item),
            (array) ($plan['keywords'] ?? [])
        )));

        if (empty($keywords)) {
            return [
                'reply' => 'Kế hoạch hiện chưa có từ khóa nào để lên lịch. Bạn nhắn thêm chủ đề/từ khóa muốn viết nhé.',
                'tool_calls' => [],
                'metadata' => ['actionType' => 'bulk_plan_error'],
            ];
        }

        $articlesPerDay = max(1, min(10, (int) ($plan['articles_per_day'] ?? 2)));
        $publishHours = $this->normalizeHours((array) ($plan['publish_hours'] ?? ['09:00', '15:00']), $articlesPerDay);
        $autopilotMode = in_array($plan['autopilot_mode'] ?? 'semi_auto', ['manual', 'semi_auto', 'full_auto'], true)
            ? (string) $plan['autopilot_mode']
            : 'semi_auto';

        // 1. Cập nhật lịch tự động hóa của Website
        $rule = $this->schedulerService->updateRulesForWebsite($workspace->id, $website->id, [
            'articles_per_day_limit' => $articlesPerDay,
            'publish_schedule_hours' => $publishHours,
            'autopilot_mode' => $autopilotMode,
            'sync_gsc_enabled' => true,
            'sync_ga4_enabled' => true,
        ]);

        // 2. Khởi tạo lô sản xuất hàng loạt (BulkBatch + Keywords + Dispatch Queue)
        // Idempotency: nếu kế hoạch này đã tạo BulkBatch đang chờ/chạy trong 10 phút gần đây -> tái sử dụng, không tạo 2 lô hay trừ tiền 2 lần
        $planName = (string) ($plan['plan_name'] ?? ('Kế hoạch Aura - '.now()->format('d/m/Y')));
        $existingBatch = \App\Models\BulkBatch::query()
            ->where('workspace_id', $workspace->id)
            ->where('website_id', $website->id)
            ->where('name', $planName)
            ->whereIn('status', ['pending', 'processing'])
            ->where('created_at', '>=', now()->subMinutes(10))
            ->latest('id')
            ->first();

        $reusedBatch = false;
        if ($existingBatch) {
            $batch = $existingBatch;
            $reusedBatch = true;
        } else {
            try {
                $batch = $this->bulkGenerationService->createBatch(
                    workspace: $workspace,
                    website: $website,
                    data: [
                        'name' => $planName,
                        'keywords' => $keywords,
                        'auto_internal_links' => true,
                        'include_images' => true,
                        'auto_publish' => $autopilotMode === 'full_auto',
                        'publish_mode' => $autopilotMode === 'full_auto' ? 'publish' : 'draft',
                    ],
                    actor: $actor
                );
            } catch (InsufficientCreditsException $e) {
            $needed = $this->bulkGenerationService->calculateTotalCredits(count($keywords));

            return [
                'reply' => "Mình đã lưu sẵn lịch đăng **{$articlesPerDay} bài/ngày** (khung giờ `".implode(', ', $publishHours)."`) cho **{$website->name}**, nhưng số dư credit hiện chưa đủ để tạo lô **".count($keywords)." bài** (cần ~{$needed} credit).\n\n"
                    .'Bạn có thể nhắn *"giảm xuống còn 3 bài"* để mình chỉnh lại kế hoạch gọn hơn, hoặc nạp thêm credit tại `/settings/subscription` nhé.',
                'tool_calls' => [
                    ['id' => 'plan-rule', 'tool' => "automation_schedule ({$articlesPerDay} bài/ngày)", 'status' => 'completed'],
                ],
                'metadata' => [
                    'actionType' => 'bulk_plan_draft',
                    'bulk_plan' => array_merge($plan, ['status' => 'draft']),
                ],
            ];
        }

        }

        $confirmedPlan = array_merge($plan, [
            'status' => 'confirmed',
            'batch_id' => $batch->id,
            'batch_uuid' => $batch->uuid,
            'articles_per_day' => $articlesPerDay,
            'publish_hours' => $publishHours,
            'autopilot_mode' => $autopilotMode,
        ]);

        $hoursText = implode(', ', $publishHours);
        $modeLabel = match ($autopilotMode) {
            'full_auto' => 'Tự động hoàn toàn (chỉ ngành rủi ro thấp đạt QA & qua gate mới tự đăng)',
            'semi_auto' => 'Bán tự động (viết xong lưu hàng chờ duyệt gộp)',
            default => 'Thủ công (viết xong lưu nháp)',
        };

        $reply = ($reusedBatch
            ? "⏳ Lô sản xuất `{$batch->name}` (Batch #{$batch->id}) hiện đã nằm trong hàng đợi xử lý (không tạo trùng lô và không trừ thêm credit).\n\n"
            : "⏳ **Đã đưa lô sản xuất hàng loạt cho {$website->name} vào hàng đợi xử lý (đang chạy, chưa hoàn tất).**\n\n")
            ."- **Lô sản xuất:** `{$batch->name}` (Batch #{$batch->id} · **{$batch->total_items} từ khóa**)\n"
            ."- **Tần suất xuất bản:** **{$articlesPerDay} bài/ngày** vào khung giờ `{$hoursText}` (giờ VN, viết trước 4 ngày)\n"
            ."- **Chế độ Autopilot:** {$modeLabel}\n"
            ."- **Credit đã giữ chỗ:** {$batch->credits_reserved} credit · **Trần chi phí lô:** \$".number_format((float) ($batch->max_cost_usd ?? 0), 2)." USD\n\n"
            .'Theo dõi tiến độ từng bài trực tiếp bên dưới hoặc mở [Hàng chờ duyệt gộp](/articles/review-queue).';

        return [
            'reply' => $reply,
            'tool_calls' => [
                ['id' => 'plan-rule', 'tool' => "automation_schedule (Rule #{$rule->id} · {$articlesPerDay} bài/ngày)", 'status' => 'completed'],
                ['id' => 'plan-batch', 'tool' => "bulk_generation (Batch #{$batch->id} · {$batch->total_items} bài)", 'status' => 'running'],
            ],
            'metadata' => [
                'actionType' => 'bulk_plan_confirmed',
                'liveProgressType' => 'bulk_batch',
                'bulk_plan' => $confirmedPlan,
                'batchId' => $batch->id,
                'batchUuid' => $batch->uuid,
                'reusedBatch' => $reusedBatch,
            ],
        ];
    }

    /**
     * Thu thập dữ liệu thực tế của website (bài đã có, GSC/GA4, Brand Knowledge, lịch hiện tại).
     *
     * @return array<string, mixed>
     */
    protected function collectPlanningContext(Workspace $workspace, Website $website): array
    {
        $existingArticles = Article::query()
            ->where('website_id', $website->id)
            ->latest('id')
            ->limit(30)
            ->get(['title', 'focus_keyword', 'seo_score', 'status'])
            ->map(fn ($a) => [
                'title' => $a->title,
                'keyword' => $a->focus_keyword,
                'status' => $a->status instanceof \BackedEnum ? $a->status->value : (string) $a->status,
            ])
            ->all();

        $analysis = $this->analystService->analyzeWebsite($website, 28, useClaudeApi: false);
        $buckets = $analysis['buckets'] ?? [];

        $brand = BrandKnowledgeBase::query()
            ->where('workspace_id', $workspace->id)
            ->where(fn ($q) => $q->where('website_id', $website->id)->orWhereNull('website_id'))
            ->orderByDesc('is_default')
            ->first();

        $rule = WebsiteAutomationRule::where('workspace_id', $workspace->id)
            ->where('website_id', $website->id)
            ->first();

        return [
            'website' => ['name' => $website->name, 'domain' => $website->domain, 'niche' => $website->niche],
            'brand' => $brand ? ['name' => $brand->brand_name, 'industry' => $brand->industry_key, 'tone' => $brand->tone_of_voice] : null,
            'existing_articles' => $existingArticles,
            'gsc_winners' => array_slice($buckets['winners'] ?? [], 0, 5),
            'gsc_striking_distance' => array_slice($buckets['striking_distance'] ?? [], 0, 5),
            'gsc_declining' => array_slice($buckets['declining'] ?? [], 0, 3),
            'current_schedule' => [
                'articles_per_day' => (int) ($rule->articles_per_day_limit ?? 2),
                'publish_hours' => is_array($rule?->publish_schedule_hours) && ! empty($rule->publish_schedule_hours)
                    ? $rule->publish_schedule_hours
                    : ['09:00', '15:00'],
                'autopilot_mode' => (string) ($rule->autopilot_mode ?? 'semi_auto'),
            ],
        ];
    }

    /**
     * Gọi AI nhanh (gpt-4.1-mini) để lên danh sách từ khóa bổ trợ không trùng bài đã có.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function generatePlanWithAi(
        string $userRequest,
        ?string $topicHint,
        Workspace $workspace,
        Website $website,
        array $context
    ): array {
        $defaultCount = 6;
        $defaultPerDay = (int) ($context['current_schedule']['articles_per_day'] ?? 2);
        $defaultHours = (array) ($context['current_schedule']['publish_hours'] ?? ['09:00', '15:00']);

        $hasAnyKey = ! empty(config('ai.providers.openai.api_key'))
            || ! empty(config('ai.providers.gemini.api_key'))
            || ! empty(config('ai.providers.anthropic.api_key'));

        if (! app()->runningUnitTests() && $hasAnyKey) {
            try {
                $system = <<<'TXT'
Bạn là Aura — chiến lược gia SEO lập kế hoạch nội dung hàng loạt cho website khách hàng.
Dựa vào dữ liệu thật (bài viết đã có, nhóm Winners/Striking Distance từ GSC/GA4, ngành nghề thương hiệu) và yêu cầu của người dùng:
1. Đề xuất 5–8 từ khóa mới (hoặc đúng số lượng người dùng yêu cầu), KHÔNG TRÙNG với các bài đã có.
2. Ưu tiên từ khóa vệ tinh bổ trợ cho bài Winners / Striking Distance hoặc đúng chủ đề người dùng nêu.
3. Chọn tần suất hợp lý (mặc định 2 bài/ngày hoặc theo đúng số bài/ngày và khung giờ người dùng nêu).

CHỈ TRẢ JSON THUẦN:
{
  "plan_name": "Tên kế hoạch ngắn gọn",
  "rationale": "1-2 câu giải thích vì sao chọn cụm chủ đề này dựa trên dữ liệu website",
  "articles_per_day": 2,
  "publish_hours": ["09:00", "15:00"],
  "autopilot_mode": "semi_auto",
  "keywords": [
    {"keyword": "từ khóa tiếng Việt tự nhiên", "intent": "informational|commercial|transactional|local", "reason": "lý do ngắn gọn"}
  ]
}
TXT;
                $response = $this->aiProvider->complete(new AIRequestDTO(
                    systemPrompt: $system,
                    userPrompt: "Yêu cầu người dùng: \"{$userRequest}\""
                        .($topicHint ? "\nChủ đề gợi ý: {$topicHint}" : '')
                        ."\n\nDữ liệu website:\n".json_encode($context, JSON_UNESCAPED_UNICODE),
                    model: (string) config('ai.providers.openai.default_model', 'gpt-4.1-mini'),
                    agentType: AgentType::ASSISTANT_CHAT,
                    maxTokens: 1200,
                    temperature: 0.4,
                    workspaceId: $workspace->id,
                ));

                $parsed = $this->jsonParser->parse($response->content);
                if (is_array($parsed) && ! empty($parsed['keywords'])) {
                    return $this->sanitizePlan($parsed, $defaultPerDay, $defaultHours);
                }
            } catch (Throwable $e) {
                Log::warning('[AuraBulkPlanService] AI plan generation fallback: '.$e->getMessage());
            }
        }

        // Deterministic fallback (dùng khi chạy unit test hoặc provider tạm lỗi)
        $seed = $topicHint ?: ($context['gsc_winners'][0]['keyword'] ?? $website->niche ?? $website->name ?? 'dịch vụ');
        $fallbackKeywords = [
            ['keyword' => "{$seed} uy tín giá bao nhiêu", 'intent' => 'commercial', 'reason' => 'Nhóm tìm kiếm có ý định mua cao'],
            ['keyword' => "kinh nghiệm chọn {$seed} an toàn", 'intent' => 'informational', 'reason' => 'Tăng độ tin cậy E-E-A-T và kéo internal link'],
            ['keyword' => "quy trình thực hiện {$seed} chi tiết", 'intent' => 'informational', 'reason' => 'Giải đáp thắc mắc trước khi đặt lịch'],
            ['keyword' => "so sánh các loại {$seed} phổ biến", 'intent' => 'commercial', 'reason' => 'Hỗ trợ khách ra quyết định nhanh'],
            ['keyword' => "những lưu ý quan trọng khi làm {$seed}", 'intent' => 'informational', 'reason' => 'Mở rộng phủ từ khóa dài'],
        ];

        return $this->sanitizePlan([
            'plan_name' => "Kế hoạch nội dung: {$seed}",
            'rationale' => "Đề xuất {$defaultCount} bài vệ tinh bổ trợ cho chủ đề \"{$seed}\" dựa trên kho bài hiện có của {$website->name}.",
            'articles_per_day' => $defaultPerDay,
            'publish_hours' => $defaultHours,
            'autopilot_mode' => 'semi_auto',
            'keywords' => array_slice($fallbackKeywords, 0, $defaultCount),
        ], $defaultPerDay, $defaultHours);
    }

    /**
     * Áp dụng chỉnh sửa của người dùng lên kế hoạch nháp hiện tại.
     *
     * @param  array<string, mixed>  $currentPlan
     * @return array<string, mixed>
     */
    protected function applyRevisionWithAi(string $editInstruction, array $currentPlan, Workspace $workspace): array
    {
        $perDay = (int) ($currentPlan['articles_per_day'] ?? 2);
        $hours = (array) ($currentPlan['publish_hours'] ?? ['09:00', '15:00']);

        $hasAnyKey = ! empty(config('ai.providers.openai.api_key'))
            || ! empty(config('ai.providers.gemini.api_key'))
            || ! empty(config('ai.providers.anthropic.api_key'));

        if (! app()->runningUnitTests() && $hasAnyKey) {
            try {
                $system = <<<'TXT'
Bạn đang chỉnh sửa bản nháp kế hoạch viết bài hàng loạt theo yêu cầu của người dùng.
Giữ nguyên các mục người dùng không đổi, chỉ áp dụng chính xác yêu cầu sửa (bỏ từ khóa theo số thứ tự/tên, thêm từ khóa mới, giảm/tăng số bài, đổi articles_per_day, đổi publish_hours định dạng HH:MM, đổi autopilot_mode: manual|semi_auto|full_auto).
CHỈ TRẢ JSON THUẦN đúng cấu trúc kế hoạch ban đầu.
TXT;
                $response = $this->aiProvider->complete(new AIRequestDTO(
                    systemPrompt: $system,
                    userPrompt: "Kế hoạch hiện tại:\n".json_encode($currentPlan, JSON_UNESCAPED_UNICODE)
                        ."\n\nYêu cầu chỉnh sửa: \"{$editInstruction}\"",
                    model: (string) config('ai.providers.openai.default_model', 'gpt-4.1-mini'),
                    agentType: AgentType::ASSISTANT_CHAT,
                    maxTokens: 1100,
                    temperature: 0.2,
                    workspaceId: $workspace->id,
                ));

                $parsed = $this->jsonParser->parse($response->content);
                if (is_array($parsed) && ! empty($parsed['keywords'])) {
                    return $this->sanitizePlan($parsed, $perDay, $hours);
                }
            } catch (Throwable $e) {
                Log::warning('[AuraBulkPlanService] AI revision fallback: '.$e->getMessage());
            }
        }

        // Fallback chỉnh sửa cơ bản bằng regex (khi chạy unit test hoặc offline)
        $updated = $currentPlan;
        if (preg_match('/(\d+)\s*bài\s*\/\s*ngày|mỗi ngày\s*(\d+)\s*bài/ui', $editInstruction, $m)) {
            $updated['articles_per_day'] = max(1, min(10, (int) ($m[1] ?: $m[2])));
        }
        if (preg_match('/(?:bỏ|xóa)\s*(?:số|từ khóa|bài)?\s*(\d+)/ui', $editInstruction, $m)) {
            $idx = (int) $m[1] - 1;
            $kws = array_values((array) ($updated['keywords'] ?? []));
            if (isset($kws[$idx])) {
                unset($kws[$idx]);
                $updated['keywords'] = array_values($kws);
            }
        }
        if (preg_match('/tự động hoàn toàn|full.?auto/ui', $editInstruction)) {
            $updated['autopilot_mode'] = 'full_auto';
        }

        return $this->sanitizePlan($updated, (int) ($updated['articles_per_day'] ?? $perDay), $hours);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<int, string>  $defaultHours
     * @return array<string, mixed>
     */
    protected function sanitizePlan(array $plan, int $defaultPerDay, array $defaultHours): array
    {
        $perDay = max(1, min(10, (int) ($plan['articles_per_day'] ?? $defaultPerDay)));
        $hours = $this->normalizeHours((array) ($plan['publish_hours'] ?? $defaultHours), $perDay);
        $mode = in_array($plan['autopilot_mode'] ?? 'semi_auto', ['manual', 'semi_auto', 'full_auto'], true)
            ? (string) $plan['autopilot_mode']
            : 'semi_auto';

        $keywords = [];
        foreach ((array) ($plan['keywords'] ?? []) as $item) {
            if (is_string($item) && trim($item) !== '') {
                $keywords[] = ['keyword' => AuraAgentBrain::normalizeKeyword($item), 'intent' => 'informational', 'reason' => ''];
            } elseif (is_array($item) && ! empty($item['keyword'])) {
                $kw = AuraAgentBrain::normalizeKeyword((string) $item['keyword']);
                if ($kw !== '') {
                    $keywords[] = [
                        'keyword' => $kw,
                        'intent' => (string) ($item['intent'] ?? 'informational'),
                        'reason' => (string) ($item['reason'] ?? ''),
                    ];
                }
            }
        }

        return [
            'status' => 'draft',
            'plan_name' => (string) ($plan['plan_name'] ?? 'Kế hoạch nội dung SEO'),
            'rationale' => (string) ($plan['rationale'] ?? ''),
            'articles_per_day' => $perDay,
            'publish_hours' => $hours,
            'autopilot_mode' => $mode,
            'keywords' => array_slice($keywords, 0, 20),
        ];
    }

    /**
     * @param  array<int, mixed>  $hours
     * @return array<int, string>
     */
    protected function normalizeHours(array $hours, int $perDay): array
    {
        $clean = [];
        foreach ($hours as $h) {
            if (is_string($h) && preg_match('/^(\d{1,2}):(\d{2})$/', trim($h), $m)) {
                $clean[] = sprintf('%02d:%02d', min(23, (int) $m[1]), min(59, (int) $m[2]));
            }
        }
        $defaults = ['09:00', '15:00', '20:00', '11:00', '17:00'];
        if (empty($clean)) {
            $clean = array_slice($defaults, 0, max(1, min(count($defaults), $perDay)));
        }

        return array_values(array_unique($clean));
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    protected function formatDraftPlanResponse(array $plan, ?Website $website, string $heading): array
    {
        $keywords = (array) ($plan['keywords'] ?? []);
        $count = count($keywords);
        $perDay = (int) ($plan['articles_per_day'] ?? 2);
        $daysNeeded = $perDay > 0 ? (int) ceil($count / $perDay) : 1;
        $credits = $this->bulkGenerationService->calculateTotalCredits($count);
        $hours = implode(', ', (array) ($plan['publish_hours'] ?? ['09:00', '15:00']));

        $lines = ["### {$heading}: {$plan['plan_name']}", ''];
        if (! empty($plan['rationale'])) {
            $lines[] = $plan['rationale'];
            $lines[] = '';
        }

        $lines[] = "**Danh sách {$count} từ khóa đề xuất:**";
        foreach ($keywords as $i => $item) {
            $num = $i + 1;
            $kw = is_array($item) ? (string) ($item['keyword'] ?? '') : (string) $item;
            $reason = is_array($item) && ! empty($item['reason']) ? " — *{$item['reason']}*" : '';
            $lines[] = "{$num}. **{$kw}**{$reason}";
        }

        $lines[] = '';
        $lines[] = "**Lịch xuất bản dự kiến:** {$perDay} bài/ngày (khung giờ `{$hours}`, khoảng {$daysNeeded} ngày xong · ước tính ~{$credits} credit).";
        $lines[] = '';
        $lines[] = 'Bạn muốn **sửa/bỏ/thêm từ khóa hay đổi số bài/ngày** thì nhắn trực tiếp nhé (VD: *"bỏ số 3, đổi thành 1 bài/ngày lúc 08:30"*). Nếu ưng ý rồi, chỉ cần nhắn **"Duyệt"** hoặc **"Ok lên lịch đi"** là mình tự tạo lô viết và cài lịch chạy luôn!';

        return [
            'reply' => implode("\n", $lines),
            'tool_calls' => [
                ['id' => 'plan-draft', 'tool' => "aura_bulk_planner ({$count} từ khóa · {$perDay} bài/ngày)", 'status' => 'completed'],
            ],
            'metadata' => [
                'actionType' => 'bulk_plan_draft',
                'bulk_plan' => $plan,
                'websiteName' => $website?->name,
            ],
        ];
    }
}
