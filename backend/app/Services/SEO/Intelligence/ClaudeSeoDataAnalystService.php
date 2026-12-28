<?php

namespace App\Services\SEO\Intelligence;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\Article;
use App\Models\Ga4PagePerformanceDaily;
use App\Models\GscSearchPerformanceDaily;
use App\Models\SeoIntelligenceInsight;
use App\Models\Website;
use App\Services\AI\AIProviderService;
use App\Services\AI\JsonResponseParser;
use App\Services\SEO\Analytics\SeoAnalyticsAggregatorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ClaudeSeoDataAnalystService
{
    public function __construct(
        protected SeoAnalyticsAggregatorService $aggregator,
        protected ?AIProviderService $aiProvider = null,
        protected ?JsonResponseParser $jsonParser = null,
    ) {
        $this->aiProvider = $aiProvider ?? app(AIProviderService::class);
        $this->jsonParser = $jsonParser ?? app(JsonResponseParser::class);
    }

    /**
     * Collect real GA4 + GSC metrics, classify rising/falling/opportunity pages,
     * and synthesize strategic diagnosis via Claude API (with deterministic fallback).
     *
     * @return array<string, mixed>
     */
    public function analyzeWebsite(Website $website, int $days = 28, bool $useClaudeApi = true): array
    {
        $days = max(7, min(90, $days));
        $dateTo = Carbon::now()->toDateString();
        $dateFrom = Carbon::now()->subDays($days - 1)->toDateString();
        $prevDateTo = Carbon::parse($dateFrom)->subDay()->toDateString();
        $prevDateFrom = Carbon::parse($prevDateTo)->subDays($days - 1)->toDateString();

        $overview = $this->aggregator->getPerformanceOverview(
            workspaceId: $website->workspace_id,
            websiteId: $website->id,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            compare: true
        );

        $buckets = $this->classifyContentPerformance($website, $dateFrom, $dateTo, $prevDateFrom, $prevDateTo);

        $activeInsights = SeoIntelligenceInsight::query()
            ->where('website_id', $website->id)
            ->whereIn('status', ['detected', 'in_progress'])
            ->with('article:id,title,slug,focus_keyword,seo_score')
            ->orderByDesc('opportunity_score')
            ->limit(15)
            ->get();

        $deterministicReport = $this->buildDeterministicDiagnosis($website, $overview['summary'] ?? [], $buckets, $activeInsights);

        $aiReport = null;
        $aiProviderUsed = 'deterministic';
        $aiModelUsed = null;

        if ($useClaudeApi && ! app()->runningUnitTests()) {
            try {
                $aiResult = $this->callClaudeAnalyst($website, $overview['summary'] ?? [], $buckets, $activeInsights);
                if (! empty($aiResult)) {
                    $aiReport = $aiResult['report'];
                    $aiProviderUsed = $aiResult['provider'];
                    $aiModelUsed = $aiResult['model'];
                }
            } catch (Throwable $e) {
                Log::warning('[ClaudeSeoDataAnalyst] Falling back to deterministic analysis: '.$e->getMessage(), [
                    'website_id' => $website->id,
                ]);
            }
        }

        $finalReport = $aiReport ?? $deterministicReport;

        return [
            'website' => [
                'id' => $website->id,
                'name' => $website->name,
                'domain' => $website->domain,
            ],
            'period' => [
                'days' => $days,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
            'performance_summary' => $overview['summary'] ?? [],
            'timeseries' => $overview['timeseries'] ?? [],
            'buckets' => $buckets,
            'diagnosis' => [
                'executive_summary' => $finalReport['executive_summary'],
                'key_highlights' => $finalReport['key_highlights'],
                'critical_warnings' => $finalReport['critical_warnings'],
                'strategic_focus' => $finalReport['strategic_focus'] ?? '',
                'recommended_actions' => $finalReport['recommended_actions'] ?? [],
                'analyst_engine' => $aiProviderUsed,
                'analyst_model' => $aiModelUsed,
                'analyzed_at' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * Classify website pages into Winners, Declining (Decay), Striking Distance, Low CTR, and Cannibalization.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    protected function classifyContentPerformance(
        Website $website,
        string $dateFrom,
        string $dateTo,
        string $prevDateFrom,
        string $prevDateTo
    ): array {
        $currentGscPages = GscSearchPerformanceDaily::query()
            ->where('website_id', $website->id)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->select([
                'page_url',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('ROUND(AVG(ctr), 4) as ctr'),
                DB::raw('ROUND(AVG(position), 2) as position'),
            ])
            ->groupBy('page_url')
            ->get()
            ->keyBy('page_url');

        $prevGscPages = GscSearchPerformanceDaily::query()
            ->where('website_id', $website->id)
            ->whereBetween('date', [$prevDateFrom, $prevDateTo])
            ->select([
                'page_url',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('ROUND(AVG(position), 2) as position'),
            ])
            ->groupBy('page_url')
            ->get()
            ->keyBy('page_url');

        $ga4Pages = Ga4PagePerformanceDaily::query()
            ->where('website_id', $website->id)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->select([
                'landing_page',
                'article_id',
                DB::raw('SUM(sessions) as sessions'),
                DB::raw('SUM(conversions) as conversions'),
                DB::raw('ROUND(AVG(engagement_rate), 4) as engagement_rate'),
            ])
            ->groupBy('landing_page', 'article_id')
            ->get();

        $ga4ByArticle = $ga4Pages->whereNotNull('article_id')->keyBy('article_id');
        $articles = Article::query()
            ->where('website_id', $website->id)
            ->get(['id', 'title', 'slug', 'focus_keyword', 'seo_score', 'status', 'last_optimized_at', 'wordpress_post_url']);

        $winners = [];
        $declining = [];
        $strikingDistance = [];
        $lowCtr = [];

        foreach ($currentGscPages as $pageUrl => $row) {
            $prev = $prevGscPages->get($pageUrl);
            $clicks = (int) $row->clicks;
            $prevClicks = (int) ($prev->clicks ?? 0);
            $impressions = (int) $row->impressions;
            $ctr = (float) $row->ctr;
            $position = (float) $row->position;
            $prevPosition = (float) ($prev->position ?? $position);

            $clicksDeltaPct = $prevClicks > 0
                ? round((($clicks - $prevClicks) / $prevClicks) * 100, 1)
                : ($clicks > 0 ? 100.0 : 0.0);

            $matchedArticle = $articles->first(function (Article $a) use ($pageUrl) {
                return ($a->slug && str_contains($pageUrl, $a->slug))
                    || ($a->wordpress_post_url && $a->wordpress_post_url === $pageUrl);
            });

            $ga4Row = $matchedArticle ? $ga4ByArticle->get($matchedArticle->id) : null;

            $entry = [
                'article_id' => $matchedArticle?->id,
                'title' => $matchedArticle?->title ?: basename(parse_url($pageUrl, PHP_URL_PATH) ?: $pageUrl),
                'url' => $pageUrl,
                'keyword' => $matchedArticle?->focus_keyword,
                'clicks' => $clicks,
                'prev_clicks' => $prevClicks,
                'clicks_delta_pct' => $clicksDeltaPct,
                'impressions' => $impressions,
                'ctr' => round($ctr * 100, 2),
                'position' => $position,
                'position_delta' => round($prevPosition - $position, 2),
                'sessions' => (int) ($ga4Row->sessions ?? 0),
                'conversions' => (int) ($ga4Row->conversions ?? 0),
                'engagement_rate' => round(((float) ($ga4Row->engagement_rate ?? 0)) * 100, 1),
            ];

            if ($clicksDeltaPct >= 10 || ($position <= 5 && $clicks > 0 && $clicksDeltaPct >= 0)) {
                $winners[] = $entry;
            }
            if ($clicksDeltaPct <= -15 || ($position - $prevPosition) >= 2.5) {
                $declining[] = $entry;
            }
            if ($position >= 4.0 && $position <= 12.5 && $impressions >= 50) {
                $strikingDistance[] = $entry;
            }
            if ($impressions >= 200 && $ctr < 0.03) {
                $lowCtr[] = $entry;
            }
        }

        // Supplement with detected insights (e.g., stale articles / demo insights when GSC data only covers subset of URLs)
        $insights = SeoIntelligenceInsight::query()
            ->where('website_id', $website->id)
            ->whereIn('status', ['detected', 'in_progress'])
            ->with('article:id,title,slug,focus_keyword,seo_score')
            ->get();

        foreach ($insights as $ins) {
            $metrics = (array) ($ins->metrics_snapshot ?? []);
            if (in_array($ins->type, ['traffic_decay', 'clicks_drop', 'ranking_drop'], true)) {
                $exists = collect($declining)->contains('article_id', $ins->article_id);
                if (! $exists && $ins->article) {
                    $declining[] = [
                        'article_id' => $ins->article->id,
                        'title' => $ins->article->title,
                        'url' => rtrim((string) $website->url, '/').'/'.$ins->article->slug,
                        'keyword' => $ins->article->focus_keyword,
                        'clicks' => (int) ($metrics['current_clicks'] ?? 0),
                        'prev_clicks' => (int) ($metrics['previous_clicks'] ?? 0),
                        'clicks_delta_pct' => -abs((float) ($metrics['clicks_drop_pct'] ?? 25)),
                        'impressions' => (int) ($metrics['impressions'] ?? 0),
                        'ctr' => round(((float) ($metrics['current_ctr'] ?? 0.02)) * 100, 2),
                        'position' => (float) ($metrics['position'] ?? 8.0),
                        'position_delta' => -abs((float) ($metrics['rank_drop'] ?? 2.0)),
                        'sessions' => 0,
                        'conversions' => 0,
                        'engagement_rate' => 0,
                    ];
                }
            } elseif ($ins->type === 'striking_distance') {
                $exists = collect($strikingDistance)->contains('keyword', $ins->article?->focus_keyword ?? $ins->title);
                if (! $exists) {
                    $strikingDistance[] = [
                        'article_id' => $ins->article_id,
                        'title' => $ins->article?->title ?: $ins->title,
                        'url' => $ins->article ? rtrim((string) $website->url, '/').'/'.$ins->article->slug : $website->url,
                        'keyword' => $ins->article?->focus_keyword,
                        'clicks' => (int) ($metrics['clicks'] ?? 0),
                        'prev_clicks' => 0,
                        'clicks_delta_pct' => 0,
                        'impressions' => (int) ($metrics['search_volume'] ?? 0),
                        'ctr' => round(((float) ($metrics['current_ctr'] ?? 0.04)) * 100, 2),
                        'position' => (float) ($metrics['position'] ?? 7.0),
                        'position_delta' => 0,
                        'sessions' => 0,
                        'conversions' => 0,
                        'engagement_rate' => 0,
                    ];
                }
            }
        }

        // Cannibalization detection: queries ranking >= 2 distinct URLs
        $cannibalization = GscSearchPerformanceDaily::query()
            ->where('website_id', $website->id)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->select(['query', DB::raw('COUNT(DISTINCT page_url) as url_count'), DB::raw('SUM(clicks) as clicks'), DB::raw('SUM(impressions) as impressions')])
            ->groupBy('query')
            ->havingRaw('COUNT(DISTINCT page_url) > 1')
            ->orderByDesc('impressions')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'query' => $r->query,
                'url_count' => (int) $r->url_count,
                'clicks' => (int) $r->clicks,
                'impressions' => (int) $r->impressions,
            ])
            ->values()
            ->all();

        usort($winners, fn ($a, $b) => $b['clicks'] <=> $a['clicks']);
        usort($declining, fn ($a, $b) => $a['clicks_delta_pct'] <=> $b['clicks_delta_pct']);
        usort($strikingDistance, fn ($a, $b) => $a['position'] <=> $b['position']);
        usort($lowCtr, fn ($a, $b) => $b['impressions'] <=> $a['impressions']);

        return [
            'winners' => array_slice($winners, 0, 8),
            'declining' => array_slice($declining, 0, 8),
            'striking_distance' => array_slice($strikingDistance, 0, 8),
            'low_ctr' => array_slice($lowCtr, 0, 8),
            'cannibalization' => $cannibalization,
        ];
    }

    /**
     * Call Anthropic Claude Sonnet API as a dedicated SEO Data Analyst.
     *
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $buckets
     * @return array<string, mixed>|null
     */
    protected function callClaudeAnalyst(Website $website, array $summary, array $buckets, $activeInsights): ?array
    {
        $claudeModel = (string) config('ai.providers.anthropic.writing_model', 'claude-sonnet-4-6');
        $hasAnthropicKey = ! empty(config('ai.providers.anthropic.api_key'));
        if (! $hasAnthropicKey) {
            return null;
        }

        $systemPrompt = <<<'TXT'
Bạn là Chuyên gia Phân tích Dữ liệu SEO (Claude SEO Data Analyst) của hệ thống AuraSEO.
Nhiệm vụ của bạn: đọc số liệu thực tế từ Google Search Console (GSC) và Google Analytics 4 (GA4) của website, đưa ra nhận định sắc bén, thực chiến bằng tiếng Việt, và đề xuất hành động cụ thể có thể thực thi tự động lên lịch đăng bài, cập nhật bài viết và tối ưu liên kết nội bộ.

Yêu cầu ĐẦU RA: Trả về DUY NHẤT JSON hợp lệ (không bọc markdown ```json) gồm các khóa:
{
  "executive_summary": "Tóm tắt 2-3 câu ngắn gọn tình hình SEO thực tế kỳ này (traffic tăng/giảm vì sao, điểm nổi bật nhất).",
  "key_highlights": ["Điểm sáng 1", "Điểm sáng 2", "Điểm sáng 3"],
  "critical_warnings": ["Cảnh báo 1", "Cảnh báo 2"],
  "strategic_focus": "1 câu chốt chiến lược ưu tiên số 1 cho tuần tới.",
  "recommended_actions": [
    {
      "action_type": "content_refresh | meta_ctr_optimization | internal_link_boost | schedule_adjustment | new_cluster_keywords",
      "priority": "critical | high | medium",
      "article_id": null,
      "title": "Tiêu đề hành động ngắn gọn",
      "rationale": "Lý do dựa trên số liệu GA4/GSC cụ thể",
      "expected_impact": "Tác động dự kiến (vd: +25% clicks / lọt Top 3)",
      "payload": {}
    }
  ]
}
TXT;

        $snapshotPayload = [
            'website' => ['name' => $website->name, 'domain' => $website->domain, 'niche' => $website->niche],
            'gsc_ga4_summary' => $summary,
            'winners' => array_slice($buckets['winners'] ?? [], 0, 5),
            'declining' => array_slice($buckets['declining'] ?? [], 0, 5),
            'striking_distance' => array_slice($buckets['striking_distance'] ?? [], 0, 5),
            'low_ctr' => array_slice($buckets['low_ctr'] ?? [], 0, 5),
            'cannibalization' => array_slice($buckets['cannibalization'] ?? [], 0, 5),
            'active_insights' => $activeInsights->map(fn ($i) => [
                'id' => $i->id,
                'type' => $i->type,
                'severity' => $i->severity,
                'article_id' => $i->article_id,
                'title' => $i->title,
                'suggested_action' => $i->suggested_action,
            ])->all(),
        ];

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: "Phân tích dữ liệu GA4 & GSC sau và xuất kế hoạch hành động SEO JSON:\n".json_encode($snapshotPayload, JSON_UNESCAPED_UNICODE),
            model: $claudeModel,
            agentType: AgentType::WRITING,
            tenantId: (int) ($website->workspace?->legacy_tenant_id ?: $website->workspace_id),
            maxTokens: 1800,
            temperature: 0.35,
            workspaceId: $website->workspace_id,
        );

        $response = $this->aiProvider->complete($request);
        $parsed = $this->jsonParser->parse($response->content);

        if (! is_array($parsed) || empty($parsed['executive_summary'])) {
            return null;
        }

        return [
            'provider' => $response->provider->value,
            'model' => $response->model,
            'report' => [
                'executive_summary' => (string) $parsed['executive_summary'],
                'key_highlights' => array_values(array_filter((array) ($parsed['key_highlights'] ?? []))),
                'critical_warnings' => array_values(array_filter((array) ($parsed['critical_warnings'] ?? []))),
                'strategic_focus' => (string) ($parsed['strategic_focus'] ?? ''),
                'recommended_actions' => array_values((array) ($parsed['recommended_actions'] ?? [])),
            ],
        ];
    }

    /**
     * Build immediate deterministic SEO diagnosis from real GA4/GSC data (0 credit, instant load).
     *
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $buckets
     * @return array<string, mixed>
     */
    protected function buildDeterministicDiagnosis(Website $website, array $summary, array $buckets, $activeInsights): array
    {
        $clicks = (int) ($summary['clicks']['current'] ?? 0);
        $clicksDelta = (float) ($summary['clicks']['delta_percent'] ?? 0);
        $impressions = (int) ($summary['impressions']['current'] ?? 0);
        $ctr = round(((float) ($summary['ctr']['current'] ?? 0)) * 100, 2);
        $position = round((float) ($summary['position']['current'] ?? 0), 1);
        $sessions = (int) ($summary['sessions']['current'] ?? 0);
        $conversions = (int) ($summary['conversions']['current'] ?? 0);

        $winners = $buckets['winners'] ?? [];
        $declining = $buckets['declining'] ?? [];
        $striking = $buckets['striking_distance'] ?? [];
        $lowCtr = $buckets['low_ctr'] ?? [];

        $trendText = $clicksDelta >= 0
            ? "tăng +{$clicksDelta}%"
            : "giảm {$clicksDelta}%";

        $execSummary = sprintf(
            'Website %s đạt %s lượt clicks từ Google (%s so với kỳ trước), %s lượt hiển thị (CTR %s%%, vị trí TB #%s) và %s phiên truy cập GA4 (%s chuyển đổi). Hiện có %d bài đang giữ đà tăng tốt, %d bài có dấu hiệu suy giảm cần làm mới và %d cơ hội cận Top 3.',
            $website->domain,
            number_format($clicks),
            $trendText,
            number_format($impressions),
            $ctr,
            $position ?: '—',
            number_format($sessions),
            number_format($conversions),
            count($winners),
            count($declining),
            count($striking)
        );

        $highlights = [];
        if (! empty($winners[0])) {
            $w = $winners[0];
            $highlights[] = sprintf('Bài dẫn đầu "%s" đạt %s clicks (vị trí #%s, %s chuyển đổi GA4).', $w['title'], number_format($w['clicks']), $w['position'], $w['conversions']);
        }
        if ($ctr >= 4.0) {
            $highlights[] = "CTR tìm kiếm trung bình đạt {$ctr}% — cao hơn mặt bằng chung, tiêu đề đang thu hút click tốt.";
        }
        if (! empty($striking)) {
            $highlights[] = sprintf('Có %d bài/từ khóa đang đứng cận Top 3 (#4–#12) — chỉ cần bổ sung Internal Link là dễ bứt phá.', count($striking));
        }

        $warnings = [];
        if (! empty($declining)) {
            $d = $declining[0];
            $warnings[] = sprintf('Bài "%s" đang suy giảm (%s%% clicks) — cần Aura AI Content Refresh ngay để giữ thứ hạng.', $d['title'], $d['clicks_delta_pct']);
        }
        if (! empty($lowCtr)) {
            $warnings[] = sprintf('Có %d trang có lượt hiển thị cao nhưng CTR thấp (<3%%) — cần tối ưu lại SEO Title & Meta Description.', count($lowCtr));
        }
        if (! empty($buckets['cannibalization'])) {
            $warnings[] = sprintf('Phát hiện %d từ khóa bị nhiều URL tranh hạng (Keyword Cannibalization).', count($buckets['cannibalization']));
        }

        $actions = [];
        foreach (array_slice($declining, 0, 2) as $d) {
            $actions[] = [
                'action_type' => 'content_refresh',
                'priority' => 'critical',
                'article_id' => $d['article_id'] ?? null,
                'title' => 'Làm mới & Cập nhật bài viết: '.$d['title'],
                'rationale' => sprintf('Dữ liệu GSC/GA4 ghi nhận mức suy giảm %s%%. Bổ sung ý mới, cập nhật số liệu & FAQ theo truy vấn người dùng mới nhất.', $d['clicks_delta_pct']),
                'expected_impact' => 'Phục hồi +20% đến +45% lượng clicks trong 14–30 ngày',
                'payload' => ['article_id' => $d['article_id'] ?? null, 'target_keyword' => $d['keyword'] ?? $d['title']],
            ];
        }

        if (! empty($striking[0])) {
            $s = $striking[0];
            $sourceWinner = $winners[0] ?? null;
            $actions[] = [
                'action_type' => 'internal_link_boost',
                'priority' => 'high',
                'article_id' => $s['article_id'] ?? null,
                'title' => 'Đẩy Internal Link từ bài Top vào: '.$s['title'],
                'rationale' => sprintf('Trang đang đứng hạng #%s cận Top 3. Kéo sức mạnh liên kết từ bài Winner sẽ giúp bứt phá lên Top 3 nhanh chóng.', $s['position']),
                'expected_impact' => 'Tăng 2–4 bậc thứ hạng Google trong 14 ngày',
                'payload' => [
                    'source_article_id' => $sourceWinner['article_id'] ?? null,
                    'target_article_id' => $s['article_id'] ?? null,
                    'anchor_text' => $s['keyword'] ?: $s['title'],
                ],
            ];
        }

        if (! empty($winners[0])) {
            $w = $winners[0];
            $baseKw = (string) ($w['keyword'] ?: $w['title']);
            $actions[] = [
                'action_type' => 'schedule_adjustment',
                'priority' => 'medium',
                'article_id' => $w['article_id'] ?? null,
                'title' => 'Nhân rộng cụm bài vệ tinh vào lịch chạy tự động',
                'rationale' => sprintf('Chủ đề "%s" đang kéo traffic & chuyển đổi tốt nhất trên GA4. Nên nạp thêm 3 từ khóa vệ tinh vào lịch tự động để củng cố Topical Authority.', $baseKw),
                'expected_impact' => 'Mở rộng +30% độ phủ từ khóa dài (Long-tail) trong tháng tới',
                'payload' => [
                    'keywords' => [
                        $baseKw.' có tốt không',
                        'kinh nghiệm '.$baseKw.' mới nhất',
                        'quy trình '.$baseKw.' chi tiết',
                    ],
                ],
            ];
        }

        return [
            'executive_summary' => $execSummary,
            'key_highlights' => $highlights ?: ['Dữ liệu GSC & GA4 đang được theo dõi tự động hàng ngày.'],
            'critical_warnings' => $warnings ?: ['Chưa phát hiện cảnh báo sụt giảm nghiêm trọng nào trong kỳ này.'],
            'strategic_focus' => ! empty($declining)
                ? 'Ưu tiên cứu các bài Traffic Decay trước, đồng thời bơm Internal Link đẩy bài cận Top 3.'
                : 'Tiếp tục duy trì lịch xuất bản tự động đều đặn và mở rộng cụm bài vệ tinh quanh các bài Winners.',
            'recommended_actions' => $actions,
        ];
    }
}
