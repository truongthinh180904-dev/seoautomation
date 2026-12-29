<?php

namespace App\Console\Commands;

use App\Enums\ArticleStatus;
use App\Jobs\Publishing\PublishToWordPressJob;
use App\Models\Article;
use App\Models\PublishingChannel;
use App\Models\WebsiteAutomationRule;
use App\Services\Publishing\PublishingChannelManager;
use App\Services\Quality\PublishContentGateService;
use App\Services\Quality\YmylPolicyService;
use App\Services\SEO\Automation\AutoIndexingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAutopilotPublishingCommand extends Command
{
    protected $signature = 'seo:process-autopilot-publish {--website= : Specific website ID}';

    protected $description = 'Tự động xuất bản các bài viết đến lịch hoặc đạt chuẩn QA theo giờ setup (Autopilot) và ping Google/IndexNow.';

    public function handle(
        PublishingChannelManager $channelManager,
        AutoIndexingService $autoIndexing
    ): int {
        $lock = Cache::lock('seo:autopilot:publish:lock', 240);
        if (! $lock->get()) {
            $this->info('Autopilot publish lock already active, skipping.');

            return self::SUCCESS;
        }

        $publishedCount = 0;

        try {
            // 1. Explicitly scheduled articles whose scheduled_publish_at <= now()
            $dueQuery = Article::query()
                ->whereIn('status', [ArticleStatus::APPROVED, ArticleStatus::REVIEW, ArticleStatus::DRAFT])
                ->whereNotNull('scheduled_publish_at')
                ->where('scheduled_publish_at', '<=', now())
                ->whereNull('published_at');

            if ($this->option('website')) {
                $dueQuery->where('website_id', (int) $this->option('website'));
            }

            $dueArticles = $dueQuery->orderBy('scheduled_publish_at')->limit(20)->get();

            $ymylPolicy = app(YmylPolicyService::class);

            foreach ($dueArticles as $article) {
                if ($ymylPolicy->isYmylArticle($article) && ! $ymylPolicy->hasHumanApproval($article)) {
                    Log::info('[AutopilotPublish] Skipped YMYL article requiring human approval', [
                        'article_id' => $article->id,
                        'website_id' => $article->website_id,
                    ]);

                    continue;
                }

                if ($this->dispatchPublishForArticle($article, $channelManager, $autoIndexing)) {
                    $publishedCount++;
                }
            }

            // 2. Full-Auto websites: pick approved articles when inside configured publish_schedule_hours window
            $rulesQuery = WebsiteAutomationRule::query()
                ->where('autopilot_mode', 'full_auto')
                ->with('website');

            if ($this->option('website')) {
                $rulesQuery->where('website_id', (int) $this->option('website'));
            }

            foreach ($rulesQuery->get() as $rule) {
                if ($ymylPolicy->isYmylWebsite($rule->website)) {
                    Log::info('[AutopilotPublish] Skipped full_auto for YMYL website', [
                        'website_id' => $rule->website_id,
                    ]);

                    continue;
                }
                $tz = $rule->timezone ?: 'Asia/Ho_Chi_Minh';
                $nowLocal = Carbon::now($tz);
                $daysOfWeek = is_array($rule->publish_days_of_week) && ! empty($rule->publish_days_of_week)
                    ? $rule->publish_days_of_week
                    : [1, 2, 3, 4, 5, 6, 7];

                if (! in_array($nowLocal->dayOfWeekIso, array_map('intval', $daysOfWeek), true)) {
                    continue;
                }

                $hours = is_array($rule->publish_schedule_hours) && ! empty($rule->publish_schedule_hours)
                    ? $rule->publish_schedule_hours
                    : ['08:30', '14:00', '20:00'];

                $inWindow = false;
                foreach ($hours as $hhmm) {
                    if (! is_string($hhmm) || ! preg_match('/^\d{1,2}:\d{2}$/', $hhmm)) {
                        continue;
                    }
                    [$h, $m] = array_map('intval', explode(':', $hhmm));
                    $slotTime = $nowLocal->copy()->setTime($h, $m, 0);
                    if (abs($nowLocal->diffInMinutes($slotTime, false)) <= 5) {
                        $inWindow = true;
                        break;
                    }
                }

                if (! $inWindow) {
                    continue;
                }

                // Respect daily article limit
                $publishedToday = Article::query()
                    ->where('website_id', $rule->website_id)
                    ->whereDate('published_at', $nowLocal->toDateString())
                    ->count();

                $dailyLimit = max(1, (int) ($rule->articles_per_day_limit ?: 2));
                if ($publishedToday >= $dailyLimit) {
                    continue;
                }

                $minQa = max(50, (int) ($rule->min_qa_score_for_auto_publish ?: 90));
                $candidate = Article::query()
                    ->where('website_id', $rule->website_id)
                    ->whereIn('status', [ArticleStatus::APPROVED, ArticleStatus::REVIEW])
                    ->whereNull('published_at')
                    ->where(function ($q) use ($minQa) {
                        $q->where('seo_score', '>=', $minQa)
                            ->orWhereNull('seo_score');
                    })
                    ->orderBy('id')
                    ->first();

                if ($candidate && $this->dispatchPublishForArticle($candidate, $channelManager, $autoIndexing, $rule)) {
                    $publishedCount++;
                }
            }

            $this->info("Autopilot publisher processed {$publishedCount} article(s).");

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    protected function dispatchPublishForArticle(
        Article $article,
        PublishingChannelManager $channelManager,
        AutoIndexingService $autoIndexing,
        ?WebsiteAutomationRule $rule = null
    ): bool {
        try {
            // Bài viết bị qa_degraded (lỗi AI QA) KHÔNG được tự động xuất bản
            if ((bool) data_get($article->pipeline_status, 'qa_degraded', false)) {
                Log::warning('[AutopilotPublish] Skipped qa_degraded article requiring manual review', [
                    'article_id' => $article->id,
                ]);

                return false;
            }

            $gateResult = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: true);
            if (! $gateResult['passed']) {
                Log::warning('[AutopilotPublish] Blocked by PublishContentGateService', [
                    'article_id' => $article->id,
                    'blocking_errors' => $gateResult['blocking_errors'],
                ]);

                return false;
            }

            $rule = $rule ?? ($article->workspace_id && $article->website_id
                ? WebsiteAutomationRule::getOrCreateForWebsite($article->workspace_id, $article->website_id)
                : null);

            // Priority 1: Multi-platform PublishingChannel connected in workspace
            $channel = PublishingChannel::query()
                ->where('workspace_id', $article->workspace_id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

            if ($channel) {
                $result = $channelManager->publish($channel, $article, ['status' => 'publish']);
                if (! empty($result['success'])) {
                    $externalUrl = $result['external_url'] ?? null;
                    $article->update([
                        'status' => ArticleStatus::PUBLISHED,
                        'published_at' => now(),
                        'wordpress_post_url' => $externalUrl ?: $article->wordpress_post_url,
                    ]);

                    if (($rule?->auto_ping_index_enabled ?? true) && $externalUrl) {
                        $autoIndexing->pingUrl($externalUrl);
                    }

                    return true;
                }

                return false;
            }

            // Priority 2: Legacy WordPressSite queue job
            if ($article->wordpress_site_id) {
                $article->update(['status' => ArticleStatus::PUBLISHING]);
                PublishToWordPressJob::dispatch($article->id, $article->wordpress_site_id);

                return true;
            }

            return false;
        } catch (Throwable $e) {
            Log::warning('[AutopilotPublish] Failed to publish article', [
                'article_id' => $article->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
