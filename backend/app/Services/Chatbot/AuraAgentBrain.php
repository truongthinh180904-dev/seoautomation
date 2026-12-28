<?php

namespace App\Services\Chatbot;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\AuraActionProposal;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\AI\JsonResponseParser;
use App\Services\SEO\Intelligence\AuraActionEngineService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Bộ não" của Trợ lý Aura: hiểu ý người dùng bằng LLM (Claude Sonnet) thay vì chỉ regex,
 * chọn đúng hành động trong hệ thống (viết bài, phân tích GSC/GA4, đề xuất Aura, tư vấn, hỏi lại).
 */
class AuraAgentBrain
{
    public const ACTION_WRITE_ARTICLE = 'write_article';

    public const ACTION_ANALYZE = 'analyze_performance';

    public const ACTION_PROPOSALS = 'aura_proposals';

    public const ACTION_CLARIFY = 'clarify';

    public const ACTION_CHAT = 'chat';

    public const ACTION_SMALLTALK = 'smalltalk';

    public const ACTION_BULK_PLAN = 'propose_bulk_plan';

    public const ACTION_REVISE_PLAN = 'revise_bulk_plan';

    public const ACTION_CONFIRM_PLAN = 'confirm_bulk_plan';

    public function __construct(
        protected ?AIProviderService $aiProvider = null,
        protected ?JsonResponseParser $jsonParser = null,
    ) {
        $this->aiProvider = $aiProvider ?? app(AIProviderService::class);
        $this->jsonParser = $jsonParser ?? app(JsonResponseParser::class);
    }

    /**
     * Làm sạch từ khóa lấy từ câu lệnh tự nhiên: bỏ tiểu từ cuối/đầu câu ("nha", "nhé", "đi", "giúp mình"...).
     */
    public static function normalizeKeyword(string $keyword): string
    {
        $k = trim($keyword, " \t\n\r\0\x0B\"'“”‘’:;,.!?-");

        $particles = 'nha|nhé|nhe|nhá|nghen|nghe|đi|đê|đi nha|đi nhé|với|ạ|à|nhanh|ngay|ngay đi|luôn|luôn nhé|giúp mình|giúp tôi|giúp em|cho mình|cho tôi|cho em|dùm|dùm mình|hộ|hộ mình|nữa|thử|xem|thôi|nào|đấy|nhỉ|ha|hen';
        $leading = 'giúp mình|giúp tôi|giúp em|cho mình|cho tôi|cho em|hãy|vui lòng|làm ơn|bạn ơi|aura ơi|ơi';

        for ($i = 0; $i < 4; $i++) {
            $before = $k;
            $k = preg_replace('/(?:\s+|^)(?:'.$particles.')\s*[!.?~]*$/iu', '', $k) ?? $k;
            $k = preg_replace('/^(?:'.$leading.')\s+/iu', '', $k) ?? $k;
            $k = trim($k, " \t\n\r\0\x0B\"'“”‘’:;,.!?-");
            if ($k === $before) {
                break;
            }
        }

        return preg_replace('/\s{2,}/u', ' ', $k) ?? $k;
    }

    /**
     * Hiểu ý định bằng LLM. Trả về null nếu không gọi được (để controller dùng luồng quy tắc cũ).
     *
     * @return array{action: string, keyword: ?string, search_intent: ?string, angle: ?string, understanding: ?string, clarify_question: ?string, missing: array<int, string>}|null
     */
    public function decide(string $message, string $historyContext, Workspace $workspace, ?Website $website, ?string $lastKeyword = null, bool $hasPendingBulkPlan = false): ?array
    {
        $hasAnyKey = ! empty(config('ai.providers.openai.api_key'))
            || ! empty(config('ai.providers.gemini.api_key'))
            || ! empty(config('ai.providers.anthropic.api_key'));
        if (app()->runningUnitTests() || ! $hasAnyKey) {
            return null;
        }

        $system = <<<'TXT'
Bạn là BỘ NÃO ĐIỀU PHỐI của Aura — trợ lý SEO điều hành toàn bộ hệ thống (không chỉ viết bài). Đọc yêu cầu tiếng Việt tự nhiên của người dùng và chọn ĐÚNG MỘT hành động:
- "write_article": người dùng muốn viết/tạo MỘT bài viết cụ thể. Trích "keyword" là TỪ KHÓA/CHỦ ĐỀ THUẦN, đã bỏ mọi từ đệm/lịch sự (nha, nhé, đi, giúp mình, cho tôi...). Ví dụ "viết bài nha khoa sài gòn giá rẻ nha" -> keyword "nha khoa sài gòn giá rẻ".
- "propose_bulk_plan": người dùng muốn gợi ý danh sách nhiều chủ đề/từ khóa viết thêm (dựa trên GSC/GA4/bài đã có hoặc một chủ đề lớn) hoặc lên kế hoạch viết & đăng hàng loạt theo ngày/lịch. Trích "keyword" là chủ đề gốc nếu có (hoặc null để tự lấy từ GSC/GA4).
- "revise_bulk_plan": CHỈ chọn khi `has_pending_bulk_plan = true` VÀ người dùng đang sửa kế hoạch nháp (bỏ/thêm từ khóa, đổi số bài/ngày, đổi giờ đăng, đổi chế độ tự động...).
- "confirm_bulk_plan": CHỈ chọn khi `has_pending_bulk_plan = true` VÀ người dùng duyệt/chốt/xác nhận lên lịch (VD: "duyệt", "ok lên lịch đi", "chốt nhé", "xác nhận").
- "analyze_performance": hỏi về hiệu suất/traffic/thứ hạng, phân tích GSC/GA4, hướng phát triển SEO, bài nào tụt/tăng, nên làm gì tiếp.
- "aura_proposals": muốn xem/áp dụng đề xuất tự động của Aura (làm mới bài tụt hạng, đẩy internal link, từ khóa vệ tinh), tối ưu mạng lưới liên kết.
- "clarify": yêu cầu thiếu dữ kiện cốt lõi để hành động đúng (ví dụ chỉ nói "viết bài đi" mà không có chủ đề và lịch sử không có từ khóa). Đặt đúng 1 câu hỏi ngắn.
- "smalltalk": lời chào, cảm ơn, xã giao, câu hỏi chung chung ("bạn làm được gì", "hello", "ok", "cảm ơn"). Trả lời NGAY trong khóa "reply": thân thiện, tự nhiên như đồng nghiệp, 1–3 câu, xưng "mình", KHÔNG báo cáo số liệu, KHÔNG viết bài; cuối câu gợi ý 2–3 việc cụ thể có thể làm cho website của họ (viết bài, đọc GSC/GA4, tối ưu liên kết...).
- "chat": các câu hỏi/tư vấn/điều khiển cấu hình còn lại (hướng dẫn dùng hệ thống, bật tự động hóa, đổi ảnh, kiểm tra điểm, đăng bài...).

Với "write_article" hãy suy luận thêm: "search_intent" (informational|commercial|transactional|local) và "angle" (1 câu: góc tiếp cận phù hợp để vượt đối thủ, bám dữ kiện thật của doanh nghiệp, không bịa giá/số liệu), "understanding" (1 câu tiếng Việt: mình hiểu bạn muốn gì).

Chỉ trả JSON thuần:
{"action":"...","keyword":null,"search_intent":null,"angle":null,"understanding":null,"clarify_question":null,"reply":null,"missing":[]}
TXT;

        $context = [
            'website' => $website ? ['name' => $website->name, 'domain' => $website->domain ?? $website->url] : null,
            'last_keyword' => $lastKeyword,
            'has_pending_bulk_plan' => $hasPendingBulkPlan,
        ];

        try {
            $response = $this->aiProvider->complete(new AIRequestDTO(
                systemPrompt: $system,
                userPrompt: "Ngữ cảnh: ".json_encode($context, JSON_UNESCAPED_UNICODE)
                    ."\nLịch sử gần đây:\n".($historyContext !== '' ? mb_substr($historyContext, -6000) : '(mở đầu)')
                    ."\n\nYêu cầu mới của người dùng: \"{$message}\"",
                model: (string) config('ai.providers.openai.default_model', 'gpt-4.1-mini'),
                agentType: AgentType::ASSISTANT_CHAT,
                maxTokens: 450,
                temperature: 0.1,
                workspaceId: $workspace->id,
            ));
            $parsed = $this->jsonParser->parse($response->content);
        } catch (Throwable $e) {
            Log::warning('[AuraAgentBrain] decide() fallback to rules: '.$e->getMessage());

            return null;
        }

        $allowed = [
            self::ACTION_WRITE_ARTICLE,
            self::ACTION_BULK_PLAN,
            self::ACTION_REVISE_PLAN,
            self::ACTION_CONFIRM_PLAN,
            self::ACTION_ANALYZE,
            self::ACTION_PROPOSALS,
            self::ACTION_CLARIFY,
            self::ACTION_CHAT,
            self::ACTION_SMALLTALK,
        ];
        if (! is_array($parsed) || ! in_array($parsed['action'] ?? null, $allowed, true)) {
            return null;
        }

        $keyword = isset($parsed['keyword']) && is_string($parsed['keyword']) ? self::normalizeKeyword($parsed['keyword']) : null;
        if ($parsed['action'] === self::ACTION_WRITE_ARTICLE && (! $keyword || mb_strlen($keyword) < 3)) {
            return null;
        }

        return [
            'action' => $parsed['action'],
            'keyword' => $keyword ?: null,
            'search_intent' => is_string($parsed['search_intent'] ?? null) ? $parsed['search_intent'] : null,
            'angle' => is_string($parsed['angle'] ?? null) ? $parsed['angle'] : null,
            'understanding' => is_string($parsed['understanding'] ?? null) ? $parsed['understanding'] : null,
            'clarify_question' => is_string($parsed['clarify_question'] ?? null) ? $parsed['clarify_question'] : null,
            'reply' => is_string($parsed['reply'] ?? null) ? trim($parsed['reply']) : null,
            'missing' => array_values(array_filter((array) ($parsed['missing'] ?? []), 'is_string')),
        ];
    }

    /**
     * Nhận diện lời chào/xã giao thuần túy (không chứa yêu cầu hành động).
     */
    public static function isGreeting(string $message): bool
    {
        $m = mb_strtolower(trim($message), 'UTF-8');
        $m = preg_replace('/[\s!.?~,]+/u', ' ', $m) ?? $m;
        $m = trim($m);

        return mb_strlen($m) <= 40 && (bool) preg_match(
            '/^(?:(?:xin )?chào(?: bạn| aura| em| fen)?|hi|hello|hey|alo|aura ơi|ê|ok|oke|cảm ơn(?: bạn| nhé| nha)?|thanks|thank you|bạn là ai|bạn làm được gì|giúp được gì|làm được gì)(?: nha| nhé| nhe| ạ)?$/u',
            $m
        );
    }

    /**
     * Nhận diện yêu cầu lập kế hoạch nội dung / lên lịch viết hàng loạt.
     */
    public static function isBulkPlanRequest(string $message): bool
    {
        $m = mb_strtolower(trim($message), 'UTF-8');

        return (bool) preg_match(
            '/(lên lịch.*(hàng loạt|viết bài|bài viết)|kế hoạch (viết bài|nội dung|seo)|gợi ý.*(chủ đề|từ khóa).*(viết thêm|lên lịch|hàng loạt)|đề xuất.*(chủ đề|từ khóa).*(viết|lên lịch)|lên chủ đề viết|viết hàng loạt.*(mỗi ngày|lịch|bài\/ngày))/ui',
            $m
        );
    }

    /**
     * Nhận diện xác nhận duyệt kế hoạch hàng loạt đang chờ.
     */
    public static function isBulkPlanConfirmation(string $message): bool
    {
        $m = mb_strtolower(trim($message), 'UTF-8');

        return mb_strlen($m) <= 60 && (bool) preg_match(
            '/^(ok|oke|okay|duyệt|chốt|xác nhận|đồng ý|triển khai|lên lịch đi|ok lên lịch|duyệt kế hoạch|chốt kế hoạch|chạy đi|bắt đầu lên lịch)/ui',
            $m
        );
    }

    /**
     * Nhận diện yêu cầu chỉnh sửa kế hoạch nháp đang chờ.
     */
    public static function isBulkPlanEdit(string $message): bool
    {
        $m = mb_strtolower(trim($message), 'UTF-8');

        return (bool) preg_match(
            '/(bỏ số|xóa số|bỏ từ khóa|xóa từ khóa|thêm từ khóa|đổi thành|bài\/ngày|mỗi ngày \d+|lúc \d+h|giảm còn|giảm xuống|sửa kế hoạch|tự động hoàn toàn|full.?auto)/ui',
            $m
        );
    }

    /**
     * Câu trả lời xã giao dự phòng (không gọi LLM) có gợi ý việc cụ thể theo website.
     *
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public static function greetingReply(?Website $website = null): array
    {
        $site = $website ? " cho **{$website->name}**" : '';

        return [
            'reply' => "Chào bạn! Mình là Aura, trợ lý SEO của bạn 👋 Hôm nay mình giúp gì{$site} được nhỉ?\n\n"
                ."Bạn có thể nói tự nhiên, ví dụ:\n"
                ."- *\"Viết giúp mình bài về bọc răng sứ giá bao nhiêu\"*\n"
                ."- *\"Tuần này traffic web mình thế nào, nên làm gì tiếp?\"*\n"
                ."- *\"Bài nào đang tụt hạng, cần làm mới?\"*\n"
                .'- *"Bật tự động hóa hàng ngày"*',
            'tool_calls' => [],
            'metadata' => ['actionType' => 'greeting'],
        ];
    }

    /**
     * Phân tích dữ liệu GSC + GA4 thật và trả lời bằng tiếng Việt (tái sử dụng Claude SEO Data Analyst).
     *
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function analyzePerformance(Workspace $workspace, ?Website $website): array
    {
        $website ??= Website::where('workspace_id', $workspace->id)->first();
        if (! $website) {
            return [
                'reply' => 'Workspace chưa có website nào. Hãy thêm website tại **Quản lý Websites** rồi kết nối GSC/GA4 để mình phân tích nhé.',
                'tool_calls' => [],
                'metadata' => ['actionType' => 'performance_analysis'],
            ];
        }

        $result = app(AuraActionEngineService::class)->analyzeAndPropose($workspace, $website->id, 28, true);
        $diagnosis = $result['analysis']['diagnosis'] ?? $result['diagnosis'] ?? [];
        $buckets = $result['analysis']['buckets'] ?? $result['buckets'] ?? [];
        $proposals = $result['proposals'] ?? [];

        $lines = ["### Phân tích SEO thực tế — {$website->domain}", ''];
        $lines[] = (string) ($diagnosis['executive_summary'] ?? 'Chưa đủ dữ liệu GSC/GA4 trong 28 ngày qua. Hãy kết nối và đồng bộ tại /analytics.');
        foreach (['key_highlights' => '✅ Điểm sáng', 'critical_warnings' => '⚠️ Cảnh báo'] as $key => $label) {
            if (! empty($diagnosis[$key])) {
                $lines[] = '';
                $lines[] = "**{$label}**";
                foreach ((array) $diagnosis[$key] as $item) {
                    $lines[] = '- '.$item;
                }
            }
        }
        $lines[] = '';
        $lines[] = sprintf(
            '**Phân nhóm:** %d bài đang lên · %d bài đang xuống · %d cận Top 3 · %d CTR thấp · %d từ khóa tranh hạng.',
            count($buckets['winners'] ?? []),
            count($buckets['declining'] ?? []),
            count($buckets['striking_distance'] ?? []),
            count($buckets['low_ctr'] ?? []),
            count($buckets['cannibalization'] ?? [])
        );
        if (! empty($diagnosis['strategic_focus'])) {
            $lines[] = '';
            $lines[] = '🎯 **Ưu tiên tuần này:** '.$diagnosis['strategic_focus'];
        }
        if (! empty($diagnosis['recommended_actions'])) {
            $lines[] = '';
            $lines[] = '**Hành động đề xuất:**';
            foreach (array_slice((array) $diagnosis['recommended_actions'], 0, 5) as $a) {
                $lines[] = '- '.($a['title'] ?? '').(! empty($a['rationale']) ? ' — '.$a['rationale'] : '');
            }
            $lines[] = '';
            $lines[] = 'Nói **"áp dụng đề xuất của Aura"** hoặc mở Trung tâm Chỉ huy SEO ở Dashboard để thực thi 1-click (có hoàn tác).';
        }

        return [
            'reply' => implode("\n", $lines),
            'tool_calls' => [['id' => 'brain-an', 'tool' => 'claude_seo_data_analyst (GSC · GA4)', 'status' => 'completed']],
            'metadata' => [
                'actionType' => 'performance_analysis',
                'engine' => $diagnosis['analyst_engine'] ?? 'deterministic',
                'proposalCount' => is_countable($proposals) ? count($proposals) : 0,
            ],
        ];
    }

    /**
     * Liệt kê các đề xuất Aura đang chờ duyệt.
     *
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function pendingProposals(Workspace $workspace, ?Website $website): array
    {
        $query = AuraActionProposal::query()->where('workspace_id', $workspace->id)->where('status', 'pending');
        if ($website) {
            $query->where('website_id', $website->id);
        }
        $items = $query->latest('id')->limit(8)->get();

        if ($items->isEmpty()) {
            return $this->analyzePerformance($workspace, $website);
        }

        $lines = ['### Đề xuất Aura đang chờ bạn duyệt', ''];
        foreach ($items as $p) {
            $lines[] = "- **#{$p->id}** [{$p->action_type}] {$p->title}";
        }
        $lines[] = '';
        $lines[] = 'Vào **Dashboard → Trung tâm Chỉ huy SEO** để bấm *Áp dụng* (có thể *Hoàn tác* bất cứ lúc nào).';

        return [
            'reply' => implode("\n", $lines),
            'tool_calls' => [['id' => 'brain-prop', 'tool' => 'aura_action_proposals', 'status' => 'completed']],
            'metadata' => ['actionType' => 'aura_proposals', 'count' => $items->count()],
        ];
    }
}
