<?php

namespace App\Services\Chatbot;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\PublishingChannel;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\Workspace;
use App\Services\AI\AIProviderService;
use App\Services\AI\WorkspaceAIConfigService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SmartCopilotService
{
    public function __construct(
        private readonly AIProviderService $aiProviderService,
        private readonly WorkspaceAIConfigService $aiConfigService,
    ) {}

    /**
     * Detect whether the user message is an advisory / GSC-GA4 analysis / system-control request
     * (and therefore should NOT fall into article generation).
     */
    public function isAdvisoryOrSystemControl(string $message, ?string $mode = null): bool
    {
        if ($mode === 'advisory' || $mode === 'control') {
            return true;
        }

        $lower = mb_strtolower(trim($message), 'UTF-8');

        return (bool) preg_match(
            '/(tư vấn|hướng dẫn|cách dùng|làm sao|làm thế nào|giải thích|phân tích|đọc dữ liệu|đánh giá web|tối ưu web|chiến lược seo|gsc|search console|ga4|google analytics|bật tự động|setup tự động|thiết lập tự động|cài đặt tự động|tạo lịch tự động|lập lịch tự động|bật lịch|đổi chế độ ảnh|chuyển sang ảnh|ảnh stock|đổi model|chuyển model|kiểm tra hệ thống|trạng thái hệ thống|kênh xuất bản)/ui',
            $lower
        );
    }

    /**
     * Try executing direct system control commands from natural Vietnamese chat.
     *
     * @return array{handled: bool, reply?: string, tool_calls?: array<int, array<string, mixed>>, metadata?: array<string, mixed>}
     */
    public function tryExecuteSystemCommand(
        string $message,
        Workspace $workspace,
        ?Website $website = null
    ): array {
        $lower = mb_strtolower(trim($message), 'UTF-8');

        // 1. Control Image Mode (stock / hybrid / ai)
        if (preg_match('/(chuyển|đổi|bật|dùng|set|thiết lập).*(ảnh stock|stock 0đ|ảnh kết hợp|hybrid|ảnh ai)/ui', $lower)) {
            $mode = 'stock';
            $label = 'Ảnh Stock miễn phí (0đ — Pexels/Unsplash/Wikimedia)';
            if (str_contains($lower, 'kết hợp') || str_contains($lower, 'hybrid')) {
                $mode = 'hybrid';
                $label = 'Kết hợp Hybrid (Ưu tiên Stock, thiếu mới tạo AI)';
            } elseif (str_contains($lower, 'ảnh ai') || str_contains($lower, 'ai 100')) {
                $mode = 'ai';
                $label = 'AI Tạo ảnh 100% (Gemini Image / OpenAI)';
            }

            $this->aiConfigService->updateConfig($workspace, ['image_source_strategy' => $mode]);

            return [
                'handled' => true,
                'tool_calls' => [
                    ['id' => 'sys-img-1', 'tool' => "workspace_ai_config (image_source_strategy={$mode})", 'status' => 'completed'],
                ],
                'metadata' => ['actionType' => 'system_config_updated', 'image_source_strategy' => $mode],
                'reply' => "✅ **Đã cập nhật chế độ ảnh của Workspace thành: {$label}!**\n\n"
                    ."Từ bây giờ, mọi bài viết tạo từ Trợ lý AI Aura hoặc Sản xuất hàng loạt sẽ tự động áp dụng chế độ **`{$mode}`**.\n\n"
                    .'Bạn có thể kiểm tra lại bất cứ lúc nào tại mục **Cấu hình AI & API Keys** (`/settings/ai-providers`).',
            ];
        }

        // 2. Control Writing Quality Tier (standard gpt-4.1-mini vs premium gpt-4.1)
        if (preg_match('/(chuyển|đổi|bật|dùng|set|thiết lập).*(pillar|chuyên sâu|gpt-4\.1|tiêu chuẩn|standard|mini)/ui', $lower)
            && ! preg_match('/(viết bài|tạo bài|soạn bài)/ui', $lower)
        ) {
            $isPremium = (bool) preg_match('/(pillar|chuyên sâu|premium|gpt-4\.1(?!-mini))/ui', $lower);
            $tier = $isPremium ? 'premium' : 'standard';
            $label = $isPremium
                ? 'Chuyên sâu Pillar (`gpt-4.1` — ~700đ/bài)'
                : 'Tiêu chuẩn (`gpt-4.1-mini` — ~150đ/bài)';

            $this->aiConfigService->updateConfig($workspace, ['writing_quality_tier' => $tier]);

            return [
                'handled' => true,
                'tool_calls' => [
                    ['id' => 'sys-tier-1', 'tool' => "workspace_ai_config (writing_quality_tier={$tier})", 'status' => 'completed'],
                ],
                'metadata' => ['actionType' => 'system_config_updated', 'writing_quality_tier' => $tier],
                'reply' => "✅ **Đã chuyển chế độ viết AI của Workspace sang: {$label}!**\n\n"
                    .'Các bước nghiên cứu SERP/dàn ý vẫn giữ tự động qua `gemini-2.5-flash` để tối ưu chi phí tối đa.',
            ];
        }

        // 3. Setup / Enable SEO Automation Rule directly from chat
        if (preg_match('/(bật tự động|setup tự động|thiết lập tự động|cài đặt tự động|tạo lịch tự động|lập lịch tự động|bật lịch chạy)/ui', $lower)) {
            $targetWebsite = $website ?? Website::where('workspace_id', $workspace->id)->first();
            if (! $targetWebsite) {
                return [
                    'handled' => true,
                    'reply' => '⚠️ Workspace hiện chưa có Website nào. Bạn hãy thêm tên miền tại **Quản lý Websites** (`/websites`) trước, rồi nhắn lại **"bật tự động hóa"** để mình setup lịch chạy tự động ngay cho bạn nhé!',
                ];
            }

            $ruleType = 'seo_sync';
            $ruleLabel = 'Đồng bộ GSC/GA4 & Quét bất thường SEO định kỳ';
            if (str_contains($lower, 'thứ hạng') || str_contains($lower, 'rank')) {
                $ruleType = 'rank_check';
                $ruleLabel = 'Quét thứ hạng từ khóa tự động (Rank Tracker)';
            } elseif (str_contains($lower, 'làm mới') || str_contains($lower, 'refresh')) {
                $ruleType = 'content_refresh';
                $ruleLabel = 'Tự động phát hiện & gợi ý làm mới bài viết cũ';
            }

            $frequency = str_contains($lower, 'tuần') ? 'weekly' : 'daily';

            if (class_exists(WebsiteAutomationRule::class) && Schema::hasTable('website_automation_rules')) {
                $isDisable = (bool) preg_match('/(tắt|dừng|ngưng)/ui', $lower);
                $enabled = ! $isDisable;

                $rule = WebsiteAutomationRule::updateOrCreate(
                    [
                        'workspace_id' => $workspace->id,
                        'website_id' => $targetWebsite->id,
                    ],
                    [
                        'sync_gsc_enabled' => $enabled,
                        'sync_ga4_enabled' => $enabled,
                        'rank_tracking_enabled' => $enabled,
                        'anomaly_scan_enabled' => $enabled,
                        'email_notifications_enabled' => $enabled,
                    ]
                );

                $statusText = $enabled ? '🟢 Đã kích hoạt toàn bộ luồng tự động hóa' : '⏸️ Đã tạm dừng tự động hóa';

                return [
                    'handled' => true,
                    'tool_calls' => [
                        ['id' => 'sys-auto-1', 'tool' => 'automation_rule_setup (GSC · GA4 · Rank · Anomaly)', 'status' => 'completed'],
                    ],
                    'metadata' => [
                        'actionType' => 'automation_rule_configured',
                        'ruleId' => $rule->id,
                        'enabled' => $enabled,
                    ],
                    'reply' => "✅ **{$statusText} ngay từ khung chat!**\n\n"
                        ."- **Website áp dụng:** `{$targetWebsite->name}` ({$targetWebsite->domain})\n"
                        .'- **Đồng bộ GSC & GA4 tự động:** '.($enabled ? 'Bật' : 'Tắt')."\n"
                        .'- **Quét thứ hạng (Rank Tracker) & Bất thường SEO:** '.($enabled ? 'Bật' : 'Tắt')."\n"
                        ."- **Mã cấu hình:** `Rule #{$rule->id}`\n\n"
                        .'Bạn có thể xem sơ đồ luồng trực quan tại **Sản xuất hàng loạt → Flow Tự Động Hóa** (`/bulk-generator`) hoặc quản lý chi tiết tại **Lịch chạy tự động** (`/settings/schedules`).',
                ];
            }
        }

        return ['handled' => false];
    }

    /**
     * Run Smart Reasoning flow with live GSC, GA4, SEO Insights & Workspace telemetry.
     *
     * @return array{reply: string, tool_calls: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function generateSmartAdvisoryReply(
        string $userPrompt,
        string $historyContext,
        Workspace $workspace,
        ?Website $website = null
    ): array {
        $telemetry = $this->collectWorkspaceTelemetry($workspace, $website);

        $toolCalls = [
            ['id' => 'copilot-ctx', 'tool' => 'aura_smart_reasoning (GSC · GA4 · Workspace Context)', 'status' => 'completed'],
        ];

        $systemPrompt = <<<PROMPT
Bạn là **Aura** — trợ lý AI SEO thân thiện, thông minh và am hiểu toàn bộ dữ liệu thực tế của khách hàng trên nền tảng AuraSEO.

### VAI TRÒ & KIẾN TRÚC MODEL CỦA BẠN:
- Khi trò chuyện, tư vấn, giải thích dữ liệu hoặc điều khiển tính năng: bạn trả lời **ngắn gọn, tự nhiên, thân thiện như một đồng nghiệp giỏi SEO** (ưu tiên 3–6 câu hoặc gạch đầu dòng gọn, không viết dài dòng hay liệt kê hướng dẫn thừa).
- Khi khách yêu cầu **viết bài SEO**, hệ thống tự động gọi **Claude Sonnet + Gemini** để soạn bài chuẩn E-E-A-T, chống bịa và tự chèn ảnh.
- Khi khách yêu cầu **phân tích chuyên sâu GSC/GA4**, hệ thống tự động gọi **Claude Sonnet SEO Data Analyst** để phân loại bài tăng/tụt/cận Top 3 và tạo đề xuất hành động 1-click.

### NĂNG LỰC HỆ THỐNG (nắm rõ để tư vấn đúng ngữ cảnh, chỉ nhắc tới tính năng liên quan):
- **Kho Tri Thức (`/brand-knowledge`)**: Quét website, lưu USPs/giọng văn thương hiệu.
- **Sản xuất & Link (`/articles`, `/bulk-generator`, `/internal-links`)**: Viết bài lẻ/hàng loạt, kiểm tra liên kết nội bộ & external links.
- **SEO & Phân tích (`/dashboard`, `/analytics`, `/rank-tracker`)**: Dữ liệu GSC/GA4, theo dõi thứ hạng, Trung tâm Chỉ huy Aura (đề xuất làm mới bài, đẩy internal link, từ khóa vệ tinh).
- **Tự động hóa (`/settings/schedules`)**: Lịch đồng bộ GSC/GA4, Autopilot đăng bài theo khung giờ vàng.

### NGUYÊN TẮC TRẢ LỜI:
- NẾU là lời chào/xã giao/câu hỏi ngắn: trả lời ngắn 1–2 câu thân thiện, KHÔNG báo cáo số liệu hay liệt kê tính năng dài.
- Dựa vào **dữ liệu thật bên dưới** (website, bài viết gần đây, hồ sơ thương hiệu, GSC/GA4, đề xuất Aura, lịch tự động) để trả lời đúng hoàn cảnh của khách. Không bao giờ bịa số liệu.
- Nếu khách hỏi hướng phát triển SEO mà chưa có GSC/GA4, gợi ý ngắn gọn kết nối tại `/websites` và đồng bộ ở `/analytics`, đồng thời dựa trên kho bài viết hiện có để góp ý thiết thực.
- Cuối câu chỉ gợi ý tối đa 1–2 hành động tiếp theo tự nhiên nếu thật sự hữu ích.
PROMPT;

        $userContent = "=== DỮ LIỆU THỰC TẾ CỦA WORKSPACE ===\n"
            .json_encode($telemetry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            ."\n\n=== LỊCH SỬ HỘI THOẠI GẦN ĐÂY ===\n"
            .($historyContext !== '' ? $historyContext : '(Mở đầu hội thoại)')
            ."\n\n=== CÂU HỎI / YÊU CẦU CỦA NGƯỜI DÙNG ===\n{$userPrompt}";

        try {
            $response = $this->aiProviderService->complete(new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userContent,
                model: (string) config('ai.providers.openai.default_model', 'gpt-4.1-mini'),
                agentType: AgentType::ASSISTANT_CHAT,
                maxTokens: 900,
                temperature: 0.45,
                workspaceId: $workspace->id,
            ));

            $reply = trim($response->content);
            if ($reply !== '') {
                return [
                    'reply' => $reply,
                    'tool_calls' => $toolCalls,
                    'metadata' => [
                        'actionType' => 'smart_advisory',
                        'hasGscData' => (bool) ($telemetry['gsc_28d']['has_data'] ?? false),
                        'hasGa4Data' => (bool) ($telemetry['ga4_28d']['has_data'] ?? false),
                    ],
                ];
            }
        } catch (Throwable $e) {
            Log::warning('SmartCopilotService AI fallback triggered: '.$e->getMessage());
        }

        // Deterministic helpful fallback if AI provider is temporarily unavailable
        $gsc = $telemetry['gsc_28d'];
        $ga4 = $telemetry['ga4_28d'];
        $fallback = "### Phân tích nhanh Workspace **{$workspace->name}**\n\n"
            ."- **Kho nội dung:** {$telemetry['articles']['total']} bài viết (đã xuất bản: {$telemetry['articles']['published']}, điểm SEO TB: {$telemetry['articles']['avg_seo_score']}/100)\n"
            ."- **Kênh xuất bản đã kết nối:** {$telemetry['publishing_channels_count']} kênh\n"
            .'- **Google Search Console (28 ngày):** '.($gsc['has_data'] ? "{$gsc['clicks']} clicks · {$gsc['impressions']} hiển thị · vị trí TB {$gsc['avg_position']}" : 'Chưa có dữ liệu đồng bộ — hãy kết nối tại `/websites` rồi bấm **Đồng bộ ngay** ở `/analytics`')."\n"
            .'- **Google Analytics 4 (28 ngày):** '.($ga4['has_data'] ? "{$ga4['sessions']} sessions · {$ga4['users']} users" : 'Chưa đồng bộ GA4')."\n\n"
            ."👉 **Bạn có thể ra lệnh trực tiếp ngay tại đây:**\n"
            ."- `bật tự động hóa hàng ngày` — Tự động tạo lịch đồng bộ & theo dõi SEO\n"
            ."- `chuyển sang ảnh stock 0đ` — Tối ưu chi phí ảnh về 0đ\n"
            .'- `viết bài về [từ khóa]` — Khởi tạo bài viết chuẩn Top 10 SERP';

        return [
            'reply' => $fallback,
            'tool_calls' => $toolCalls,
            'metadata' => ['actionType' => 'smart_advisory'],
        ];
    }

    /**
     * Collect real MySQL telemetry for GSC, GA4, SEO Insights, Articles & Config (0 credits).
     *
     * @return array<string, mixed>
     */
    private function collectWorkspaceTelemetry(Workspace $workspace, ?Website $website): array
    {
        $websiteId = $website?->id ?? Website::where('workspace_id', $workspace->id)->value('id');
        $aiConfig = $this->aiConfigService->getSafeConfig($workspace);

        $totalArticles = Article::where('workspace_id', $workspace->id)->count();
        $publishedArticles = Article::where('workspace_id', $workspace->id)->where('status', 'published')->count();
        $avgSeo = (int) round((float) Article::where('workspace_id', $workspace->id)->avg('seo_score'));
        $recentArticles = Article::where('workspace_id', $workspace->id)
            ->latest('id')
            ->limit(5)
            ->get(['id', 'title', 'focus_keyword', 'seo_score', 'word_count', 'status'])
            ->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'keyword' => $a->focus_keyword,
                'seo_score' => $a->seo_score,
                'words' => $a->word_count,
                'status' => $a->status instanceof \BackedEnum ? $a->status->value : (string) $a->status,
            ])
            ->all();
        $brandProfiles = BrandKnowledgeBase::where('workspace_id', $workspace->id)
            ->limit(5)
            ->get(['brand_name', 'industry_key', 'tone_of_voice'])
            ->map(fn ($b) => [
                'name' => $b->brand_name,
                'industry' => $b->industry_key,
                'tone' => $b->tone_of_voice,
            ])
            ->all();
        $brandCount = count($brandProfiles);
        $channelsCount = Schema::hasTable('publishing_channels')
            ? PublishingChannel::where('workspace_id', $workspace->id)->count()
            : 0;
        $pendingProposals = Schema::hasTable('aura_action_proposals')
            ? DB::table('aura_action_proposals')
                ->where('workspace_id', $workspace->id)
                ->where('status', 'pending')
                ->latest('id')
                ->limit(3)
                ->get(['id', 'action_type', 'title'])
                ->map(fn ($p) => ['id' => $p->id, 'type' => $p->action_type, 'title' => $p->title])
                ->all()
            : [];
        $automationRule = ($websiteId && Schema::hasTable('website_automation_rules'))
            ? WebsiteAutomationRule::where('workspace_id', $workspace->id)->where('website_id', $websiteId)->first()
            : null;

        $since = now()->subDays(28)->toDateString();

        $gscSummary = ['has_data' => false, 'clicks' => 0, 'impressions' => 0, 'avg_position' => 0, 'top_queries' => []];
        if ($websiteId && Schema::hasTable('gsc_search_performance_daily')) {
            $row = DB::table('gsc_search_performance_daily')
                ->where('website_id', $websiteId)
                ->where('date', '>=', $since)
                ->selectRaw('COALESCE(SUM(clicks),0) as clicks, COALESCE(SUM(impressions),0) as impressions, COALESCE(AVG(position),0) as avg_position')
                ->first();

            if ($row && ((int) $row->impressions > 0 || (int) $row->clicks > 0)) {
                $topQueries = DB::table('gsc_search_performance_daily')
                    ->where('website_id', $websiteId)
                    ->where('date', '>=', $since)
                    ->whereNotNull('query')
                    ->groupBy('query')
                    ->selectRaw('query, SUM(clicks) as clicks, SUM(impressions) as impressions, AVG(position) as avg_pos')
                    ->orderByDesc('impressions')
                    ->limit(5)
                    ->get()
                    ->map(fn ($q) => [
                        'query' => $q->query,
                        'clicks' => (int) $q->clicks,
                        'impressions' => (int) $q->impressions,
                        'avg_position' => round((float) $q->avg_pos, 1),
                    ])
                    ->all();

                $gscSummary = [
                    'has_data' => true,
                    'clicks' => (int) $row->clicks,
                    'impressions' => (int) $row->impressions,
                    'avg_position' => round((float) $row->avg_position, 1),
                    'top_queries' => $topQueries,
                ];
            }
        }

        $ga4Summary = ['has_data' => false, 'sessions' => 0, 'users' => 0, 'avg_engagement_rate' => 0];
        if ($websiteId && Schema::hasTable('ga4_page_performance_daily')) {
            $row = DB::table('ga4_page_performance_daily')
                ->where('website_id', $websiteId)
                ->where('date', '>=', $since)
                ->selectRaw('COALESCE(SUM(sessions),0) as sessions, COALESCE(SUM(active_users),0) as users, COALESCE(AVG(engagement_rate),0) as eng_rate')
                ->first();

            if ($row && ((int) $row->sessions > 0 || (int) $row->users > 0)) {
                $ga4Summary = [
                    'has_data' => true,
                    'sessions' => (int) $row->sessions,
                    'users' => (int) $row->users,
                    'avg_engagement_rate' => round((float) $row->eng_rate * 100, 1),
                ];
            }
        }

        $openInsights = [];
        if ($websiteId && Schema::hasTable('seo_intelligence_insights')) {
            $openInsights = DB::table('seo_intelligence_insights')
                ->where('website_id', $websiteId)
                ->whereIn('status', ['detected', 'open', 'new', 'active'])
                ->orderByDesc('opportunity_score')
                ->limit(5)
                ->get(['type', 'severity', 'title', 'opportunity_score', 'suggested_action'])
                ->map(fn ($i) => [
                    'type' => $i->type,
                    'severity' => $i->severity,
                    'title' => $i->title,
                    'score' => $i->opportunity_score,
                    'suggested_action' => $i->suggested_action,
                ])
                ->all();
        }

        return [
            'workspace' => $workspace->name,
            'website' => $website?->domain ?? $website?->url ?? null,
            'articles' => [
                'total' => $totalArticles,
                'published' => $publishedArticles,
                'avg_seo_score' => $avgSeo,
                'recent' => $recentArticles,
            ],
            'brand_profiles_count' => $brandCount,
            'brand_profiles' => $brandProfiles,
            'publishing_channels_count' => $channelsCount,
            'pending_aura_proposals' => $pendingProposals,
            'autopilot' => $automationRule ? [
                'mode' => $automationRule->autopilot_mode ?? 'manual',
                'sync_gsc' => (bool) $automationRule->sync_gsc_enabled,
                'sync_ga4' => (bool) $automationRule->sync_ga4_enabled,
                'daily_limit' => (int) ($automationRule->articles_per_day_limit ?? 2),
            ] : null,
            'ai_config' => [
                'writing_quality_tier' => $aiConfig['writing_quality_tier'] ?? 'standard',
                'image_source_strategy' => $aiConfig['image_source_strategy'] ?? 'stock',
                'hybrid_routing_enabled' => $aiConfig['hybrid_routing_enabled'] ?? true,
            ],
            'gsc_28d' => $gscSummary,
            'ga4_28d' => $ga4Summary,
            'seo_insights' => $openInsights,
        ];
    }
}
