<?php

namespace App\Services\SEO\Intelligence;

use App\Enums\KeywordStatus;
use App\Models\Article;
use App\Models\AuraActionProposal;
use App\Models\Ga4PagePerformanceDaily;
use App\Models\GscSearchPerformanceDaily;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\Workspace;
use App\Services\Notifications\NotificationService;
use App\Services\SEO\Automation\SeoAutomationSchedulerService;
use App\Services\SEO\InternalLinkingEngine;
use App\Services\SEO\SEOAutoFixService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuraActionEngineService
{
    public function __construct(
        protected ClaudeSeoDataAnalystService $analyst,
        protected SeoIntelligenceService $intelligenceService,
        protected SeoAutomationSchedulerService $schedulerService,
        protected InternalLinkingEngine $linkingEngine,
        protected SEOAutoFixService $autoFixService,
        protected ?NotificationService $notificationService = null,
    ) {
        $this->notificationService = $notificationService ?? app(NotificationService::class);
    }

    /**
     * Load the Command Center payload for the main Dashboard (fast, non-blocking).
     *
     * @return array<string, mixed>
     */
    public function getCommandCenter(Workspace $workspace, ?int $websiteId = null, int $days = 28): array
    {
        $websites = Website::query()
            ->where('workspace_id', $workspace->id)
            ->orderBy('id')
            ->get();

        $website = $websiteId
            ? $websites->firstWhere('id', $websiteId)
            : $websites->first();

        if (! $website) {
            return [
                'websites' => [],
                'active_website' => null,
                'analysis' => null,
                'proposals' => [],
                'impact_summary' => [
                    'executed_count' => 0,
                    'pending_count' => 0,
                    'avg_clicks_lift_pct' => 0,
                ],
                'autopilot_rule' => null,
            ];
        }

        // Fast deterministic analysis on initial Dashboard load (0 AI wait time)
        $analysis = $this->analyst->analyzeWebsite($website, $days, useClaudeApi: false);

        // Seed initial proposals if none exist yet for this website
        $existingProposalsCount = AuraActionProposal::query()
            ->where('website_id', $website->id)
            ->count();

        if ($existingProposalsCount === 0 && ! empty($analysis['diagnosis']['recommended_actions'])) {
            $this->syncProposalsFromRecommendations($workspace, $website, $analysis['diagnosis']['recommended_actions']);
        }

        $this->evaluateImpact($website->id);

        $proposals = AuraActionProposal::query()
            ->where('website_id', $website->id)
            ->with(['article:id,title,slug,seo_score,status'])
            ->orderByRaw("CASE status WHEN 'pending' THEN 1 WHEN 'executed' THEN 2 WHEN 'rolled_back' THEN 3 ELSE 4 END")
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $executed = $proposals->where('status', 'executed');
        $lifts = $executed
            ->map(fn ($p) => data_get($p->impact_metrics, 'clicks_lift_pct'))
            ->filter(fn ($v) => is_numeric($v));

        $rule = WebsiteAutomationRule::getOrCreateForWebsite($workspace->id, $website->id);

        return [
            'websites' => $websites->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'domain' => $w->domain,
                'url' => $w->url,
            ])->values()->all(),
            'active_website' => [
                'id' => $website->id,
                'name' => $website->name,
                'domain' => $website->domain,
                'url' => $website->url,
            ],
            'analysis' => $analysis,
            'proposals' => $proposals->values()->all(),
            'impact_summary' => [
                'executed_count' => $executed->count(),
                'pending_count' => $proposals->where('status', 'pending')->count(),
                'avg_clicks_lift_pct' => $lifts->isNotEmpty() ? round((float) $lifts->avg(), 1) : 0.0,
            ],
            'autopilot_rule' => $rule,
        ];
    }

    /**
     * Run deep Claude API SEO Data Analysis on GA4 + GSC and generate fresh Aura Action Proposals.
     *
     * @return array<string, mixed>
     */
    public function analyzeAndPropose(Workspace $workspace, int $websiteId, int $days = 28, bool $useClaudeApi = true): array
    {
        $website = Website::query()
            ->where('workspace_id', $workspace->id)
            ->findOrFail($websiteId);

        // 1. Refresh deterministic insights first (0 credit)
        try {
            $this->intelligenceService->analyzeWebsite($website);
        } catch (Throwable $e) {
            Log::debug('[AuraActionEngine] Insight refresh warning: '.$e->getMessage());
        }

        // 2. Run Claude SEO Data Analyst
        $analysis = $this->analyst->analyzeWebsite($website, $days, useClaudeApi: $useClaudeApi);

        // 3. Persist new actionable proposals
        $recommended = (array) ($analysis['diagnosis']['recommended_actions'] ?? []);
        $this->syncProposalsFromRecommendations($workspace, $website, $recommended);

        $commandCenter = $this->getCommandCenter($workspace, $website->id, $days);
        $commandCenter['analysis'] = $analysis;

        return $commandCenter;
    }

    /**
     * Execute an Aura Action Proposal (1-Click Apply) with snapshot for Rollback & T+0 baseline for Impact Tracking.
     *
     * @return array<string, mixed>
     */
    public function executeProposal(AuraActionProposal $proposal, ?User $actor = null): array
    {
        $workspace = Workspace::findOrFail($proposal->workspace_id);
        $website = Website::findOrFail($proposal->website_id);
        $payload = (array) ($proposal->payload ?? []);

        $baseline = $this->captureBaselineMetrics($website, $proposal->article_id);
        $previousSnapshot = null;
        $executionSummary = '';

        $article = $proposal->article_id
            ? Article::where('workspace_id', $workspace->id)->find($proposal->article_id)
            : null;

        if ($article) {
            $previousSnapshot = [
                'article_id' => $article->id,
                'title' => $article->title,
                'seo_title' => $article->seo_title,
                'seo_description' => $article->seo_description,
                'content' => $article->content,
                'status' => $article->status?->value ?? (string) $article->status,
                'scheduled_publish_at' => $article->scheduled_publish_at?->toIso8601String(),
            ];
        }

        DB::transaction(function () use ($proposal, $workspace, $website, $article, $payload, $actor, $baseline, $previousSnapshot, &$executionSummary): void {
            switch ($proposal->action_type) {
                case 'content_refresh':
                case 'meta_ctr_optimization':
                    if ($article) {
                        $this->autoFixService->autoFix($article);
                        $article->refresh();
                        $rule = WebsiteAutomationRule::getOrCreateForWebsite($workspace->id, $website->id);
                        $nextSlot = $this->schedulerService->calculateNextPublishSlot($rule);
                        $article->update([
                            'last_optimized_at' => now(),
                            'optimization_notes' => 'Aura AI Action Engine đã tối ưu theo phân tích GA4/GSC: '.$proposal->rationale,
                            'scheduled_publish_at' => $article->scheduled_publish_at ?? $nextSlot,
                        ]);
                        $executionSummary = "Đã làm mới SEO Meta/FAQ & đánh dấu lịch cập nhật cho bài #{$article->id}.";
                    } else {
                        $executionSummary = 'Đã ghi nhận yêu cầu tối ưu nội dung.';
                    }
                    break;

                case 'internal_link_boost':
                    $sourceId = (int) ($payload['source_article_id'] ?? 0);
                    $targetId = (int) ($payload['target_article_id'] ?? $proposal->article_id ?? 0);
                    $source = $sourceId ? Article::where('website_id', $website->id)->find($sourceId) : null;
                    $target = $targetId ? Article::where('website_id', $website->id)->find($targetId) : null;

                    if (! $source) {
                        $source = Article::where('website_id', $website->id)
                            ->when($target, fn ($q) => $q->where('id', '!=', $target->id))
                            ->orderByDesc('seo_score')
                            ->first();
                    }
                    if (! $target) {
                        $target = Article::where('website_id', $website->id)
                            ->when($source, fn ($q) => $q->where('id', '!=', $source->id))
                            ->orderBy('seo_score')
                            ->first();
                    }

                    if ($source && $target) {
                        $anchor = trim((string) ($payload['anchor_text'] ?? $target->focus_keyword ?? $target->title));
                        $suggestion = InternalLinkSuggestion::firstOrCreate(
                            [
                                'workspace_id' => $workspace->id,
                                'website_id' => $website->id,
                                'source_article_id' => $source->id,
                                'target_article_id' => $target->id,
                            ],
                            [
                                'suggested_anchor_text' => mb_substr($anchor, 0, 120),
                                'relevance_score' => 92,
                                'status' => 'accepted',
                            ]
                        );
                        $this->linkingEngine->applySuggestion($suggestion);
                        $executionSummary = "Đã chèn Internal Link từ bài #{$source->id} sang bài #{$target->id} với anchor \"{$anchor}\".";
                    } else {
                        $executionSummary = 'Website cần ít nhất 2 bài viết để tạo Internal Link.';
                    }
                    break;

                case 'schedule_adjustment':
                case 'new_cluster_keywords':
                    $keywordsToAdd = array_values(array_filter(array_map('trim', (array) ($payload['keywords'] ?? []))));
                    $rule = WebsiteAutomationRule::getOrCreateForWebsite($workspace->id, $website->id);
                    $createdCount = 0;
                    $slot = $this->schedulerService->calculateNextPublishSlot($rule);
                    $tenantId = (int) ($workspace->legacy_tenant_id ?: $workspace->id);

                    foreach (array_slice($keywordsToAdd, 0, 5) as $idx => $kwText) {
                        $kw = Keyword::firstOrCreate(
                            [
                                'workspace_id' => $workspace->id,
                                'website_id' => $website->id,
                                'keyword' => $kwText,
                            ],
                            [
                                'tenant_id' => $tenantId,
                                'user_id' => $actor?->id ?: ($workspace->owner_id ?: 1),
                                'language' => $website->default_language ?: 'vi',
                                'search_intent' => 'informational',
                                'status' => KeywordStatus::PENDING,
                                'scheduled_at' => $slot->copy()->addDays($idx),
                            ]
                        );
                        if ($kw->wasRecentlyCreated) {
                            $createdCount++;
                        }
                    }

                    if (! empty($payload['articles_per_day_limit'])) {
                        $rule->update(['articles_per_day_limit' => min(10, max(1, (int) $payload['articles_per_day_limit']))]);
                    }

                    $executionSummary = "Đã nạp {$createdCount} từ khóa vệ tinh mới vào hàng đợi lịch sản xuất tự động.";
                    break;

                default:
                    $executionSummary = 'Đã ghi nhận thực thi đề xuất SEO.';
            }

            $proposal->update([
                'status' => 'executed',
                'baseline_metrics' => $baseline,
                'previous_snapshot' => $previousSnapshot,
                'executed_at' => now(),
                'impact_metrics' => [
                    'status' => 'monitoring',
                    'execution_summary' => $executionSummary,
                    'evaluated_at' => now()->toIso8601String(),
                ],
            ]);
        });

        return [
            'proposal' => $proposal->fresh(['article:id,title,slug,seo_score,status']),
            'summary' => $executionSummary,
        ];
    }

    /**
     * 1-Click Rollback an executed proposal using its saved previous_snapshot.
     */
    public function rollbackProposal(AuraActionProposal $proposal): AuraActionProposal
    {
        $snapshot = (array) ($proposal->previous_snapshot ?? []);
        if (! empty($snapshot['article_id'])) {
            $article = Article::where('workspace_id', $proposal->workspace_id)->find((int) $snapshot['article_id']);
            if ($article) {
                $article->update([
                    'title' => $snapshot['title'] ?? $article->title,
                    'seo_title' => $snapshot['seo_title'] ?? $article->seo_title,
                    'seo_description' => $snapshot['seo_description'] ?? $article->seo_description,
                    'content' => $snapshot['content'] ?? $article->content,
                ]);
            }
        }

        $proposal->update([
            'status' => 'rolled_back',
            'rolled_back_at' => now(),
        ]);

        return $proposal->fresh(['article:id,title,slug,seo_score,status']);
    }

    /**
     * Evaluate post-execution impact (T+7 / T+14 / T+30) against T+0 baseline metrics.
     */
    public function evaluateImpact(int $websiteId): void
    {
        $executed = AuraActionProposal::query()
            ->where('website_id', $websiteId)
            ->where('status', 'executed')
            ->whereNotNull('executed_at')
            ->limit(15)
            ->get();

        if ($executed->isEmpty()) {
            return;
        }

        $website = Website::find($websiteId);
        if (! $website) {
            return;
        }

        foreach ($executed as $proposal) {
            $baseline = (array) ($proposal->baseline_metrics ?? []);
            $current = $this->captureBaselineMetrics($website, $proposal->article_id);
            $daysElapsed = max(0, (int) $proposal->executed_at->diffInDays(now()));

            $baseClicks = (int) ($baseline['clicks'] ?? 0);
            $currClicks = (int) ($current['clicks'] ?? 0);
            $clicksLiftPct = $baseClicks > 0
                ? round((($currClicks - $baseClicks) / $baseClicks) * 100, 1)
                : ($currClicks > 0 ? 100.0 : 0.0);

            $basePos = (float) ($baseline['position'] ?? 0);
            $currPos = (float) ($current['position'] ?? 0);
            $posDelta = ($basePos > 0 && $currPos > 0) ? round($basePos - $currPos, 2) : 0.0;

            $impact = array_merge((array) ($proposal->impact_metrics ?? []), [
                'days_elapsed' => $daysElapsed,
                'current_clicks' => $currClicks,
                'clicks_lift_pct' => $clicksLiftPct,
                'position_improvement' => $posDelta,
                'needs_rollback_review' => $daysElapsed >= 14 && $clicksLiftPct <= -15,
                'evaluated_at' => now()->toIso8601String(),
            ]);

            $proposal->update(['impact_metrics' => $impact]);
        }
    }

    /**
     * Send Weekly Executive SEO Digest notification for a website.
     *
     * @return array<string, mixed>
     */
    public function sendWeeklyDigest(Website $website): array
    {
        $analysis = $this->analyst->analyzeWebsite($website, days: 7, useClaudeApi: false);
        $summaryText = (string) data_get($analysis, 'diagnosis.executive_summary', '');
        $focus = (string) data_get($analysis, 'diagnosis.strategic_focus', '');

        $tenantId = (int) ($website->workspace?->legacy_tenant_id ?: $website->workspace_id);
        $owner = $website->workspace?->owner;

        $this->notificationService->send(
            tenantId: $tenantId,
            type: \App\Enums\NotificationType::WEEKLY_SEO_DIGEST,
            subject: "Báo cáo SEO Tuần — {$website->domain}",
            message: trim($summaryText."\n\nƯu tiên tuần tới: ".$focus),
            data: [
                'website_id' => $website->id,
                'domain' => $website->domain,
                'period_days' => 7,
            ],
            userId: $owner?->id
        );

        return [
            'website_id' => $website->id,
            'sent' => true,
            'subject' => "Báo cáo SEO Tuần — {$website->domain}",
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $recommendations
     */
    protected function syncProposalsFromRecommendations(Workspace $workspace, Website $website, array $recommendations): void
    {
        foreach (array_slice($recommendations, 0, 8) as $rec) {
            $title = trim((string) ($rec['title'] ?? ''));
            $actionType = (string) ($rec['action_type'] ?? 'content_refresh');
            if ($title === '') {
                continue;
            }

            $exists = AuraActionProposal::query()
                ->where('website_id', $website->id)
                ->where('status', 'pending')
                ->where('action_type', $actionType)
                ->where('title', $title)
                ->exists();

            if ($exists) {
                continue;
            }

            AuraActionProposal::create([
                'workspace_id' => $workspace->id,
                'website_id' => $website->id,
                'article_id' => ! empty($rec['article_id']) ? (int) $rec['article_id'] : null,
                'action_type' => $actionType,
                'priority' => in_array($rec['priority'] ?? '', ['critical', 'high', 'medium'], true) ? $rec['priority'] : 'medium',
                'title' => mb_substr($title, 0, 250),
                'rationale' => (string) ($rec['rationale'] ?? ''),
                'expected_impact' => mb_substr((string) ($rec['expected_impact'] ?? ''), 0, 250),
                'payload' => (array) ($rec['payload'] ?? []),
                'status' => 'pending',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function captureBaselineMetrics(Website $website, ?int $articleId = null): array
    {
        $from = now()->subDays(14)->toDateString();
        $to = now()->toDateString();

        $gscQuery = GscSearchPerformanceDaily::query()
            ->where('website_id', $website->id)
            ->whereBetween('date', [$from, $to]);

        if ($articleId) {
            $slug = Article::whereKey($articleId)->value('slug');
            if ($slug) {
                $gscQuery->where('page_url', 'like', '%'.$slug.'%');
            }
        }

        $gsc = $gscQuery->selectRaw('SUM(clicks) as clicks, SUM(impressions) as impressions, AVG(position) as position')->first();

        $ga4Query = Ga4PagePerformanceDaily::query()
            ->where('website_id', $website->id)
            ->whereBetween('date', [$from, $to]);
        if ($articleId) {
            $ga4Query->where('article_id', $articleId);
        }
        $ga4 = $ga4Query->selectRaw('SUM(sessions) as sessions, SUM(conversions) as conversions')->first();

        return [
            'captured_at' => now()->toIso8601String(),
            'clicks' => (int) ($gsc->clicks ?? 0),
            'impressions' => (int) ($gsc->impressions ?? 0),
            'position' => round((float) ($gsc->position ?? 0), 2),
            'sessions' => (int) ($ga4->sessions ?? 0),
            'conversions' => (int) ($ga4->conversions ?? 0),
        ];
    }
}
