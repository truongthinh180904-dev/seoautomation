<?php

namespace App\Console\Commands;

use App\Enums\ArticleStatus;
use App\Jobs\Publishing\PublishToWordPressJob;
use App\Models\Article;
use App\Models\PublishingChannel;
use App\Models\WebsiteAutomationRule;
use App\Services\Publishing\PublishingChannelManager;
use App\Services\Quality\IndustryRiskPolicyService;
use App\Services\Quality\PublishContentGateService;
use App\Services\SEO\Automation\AutoIndexingService;
use App\Services\SEO\Automation\SeoAutomationSchedulerService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAutopilotPublishingCommand extends Command
{
    protected $signature = 'seo:process-autopilot-publish {--website= : Specific website ID}';

    protected $description = 'Tự động xuất bản các bài viết đến lịch (chỉ khi đã duyệt & qua gate; chưa duyệt thì dời lịch kế tiếp và báo người duyệt).';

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
        $rescheduledCount = 0;

        try {
            $riskPolicy = app(IndustryRiskPolicyService::class);
            $scheduler = app(SeoAutomationSchedulerService::class);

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

            foreach ($dueArticles as $article) {
                $policy = $riskPolicy->resolveForArticle($article);
                $requiresHumanApproval = ($policy['requires_human_approval'] ?? true) || ! ($policy['allow_auto_publish'] ?? false);
                $isApproved = $article->status === ArticleStatus::APPROVED
                    && (! $requiresHumanApproval || $article->hasValidMedicalApproval());

                // Sửa đổi #1: Đến giờ đăng mà chưa duyệt -> KHÔNG đăng, dời sang lịch kế tiếp và báo người duyệt
                if (! $isApproved) {
                    $this->rescheduleUnapprovedArticle($article, $scheduler, 'Đến giờ đăng nhưng bài viết chưa được phê duyệt hợp lệ.');
                    $rescheduledCount++;

                    continue;
                }

                if ($this->dispatchPublishForArticle($article, $channelManager, $autoIndexing)) {
                    $publishedCount++;
                }
            }

            // 2. Full-Auto websites: CHỈ chạy cho ngành được phép tự đăng (IndustryRiskPolicyService)
            $rulesQuery = WebsiteAutomationRule::query()
                ->where('autopilot_mode', 'full_auto')
                ->with('website');

            if ($this->option('website')) {
                $rulesQuery->where('website_id', (int) $this->option('website'));
            }

            foreach ($rulesQuery->get() as $rule) {
                if (! $riskPolicy->canAutoPublishWebsite($rule->website)) {
                    Log::info('[AutopilotPublish] Skipped full_auto for industry forbidding auto publish', [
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

                $publishedToday = Article::query()
                    ->where('website_id', $rule->website_id)
                    ->whereDate('published_at', $nowLocal->toDateString())
                    ->count();

                $dailyLimit = max(1, (int) ($rule->articles_per_day_limit ?: 2));
                if ($publishedToday >= $dailyLimit) {
                    continue;
                }

                $minQa = max(85, (int) ($rule->min_qa_score_for_auto_publish ?: 90));
                $candidate = Article::query()
                    ->where('website_id', $rule->website_id)
                    ->where('status', ArticleStatus::APPROVED)
                    ->whereNull('published_at')
                    ->where(function ($q) use ($minQa) {
                        $q->where('seo_score', '>=', $minQa)
                            ->orWhereNull('seo_score');
                    })
                    ->orderBy('id')
                    ->first();

                if ($candidate && $riskPolicy->canAutoPublishArticle($candidate) && $this->dispatchPublishForArticle($candidate, $channelManager, $autoIndexing, $rule)) {
                    $publishedCount++;
                }
            }

            $this->info("Autopilot publisher processed {$publishedCount} article(s), rescheduled {$rescheduledCount} unapproved article(s).");

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    /**
     * Dời bài viết chưa duyệt sang slot đăng kế tiếp và ghi nhận thông báo cho người duyệt.
     */
    protected function rescheduleUnapprovedArticle(
        Article $article,
        SeoAutomationSchedulerService $scheduler,
        string $reason
    ): void {
        $oldSlot = $article->scheduled_publish_at?->toIso8601String();
        $rule = ($article->workspace_id && $article->website_id)
            ? WebsiteAutomationRule::getOrCreateForWebsite($article->workspace_id, $article->website_id)
            : null;

        $nextSlot = $rule
            ? $scheduler->calculateNextPublishSlot($rule)->setTimezone(config('app.timezone', 'UTC'))
            : now()->addDay()->setTime(8, 30, 0);

        if ($nextSlot->lte(now())) {
            $nextSlot = now()->addDay()->setTime(8, 30, 0);
        }

        $status = (array) ($article->pipeline_status ?? []);
        $prevCount = (int) data_get($status, 'rescheduled_unapproved.count', 0);
        $status['rescheduled_unapproved'] = [
            'count' => $prevCount + 1,
            'previous_scheduled_at' => $oldSlot,
            'next_scheduled_at' => $nextSlot->toIso8601String(),
            'reason' => $reason,
            'notified_at' => now()->toIso8601String(),
        ];

        $article->forceFill([
            'scheduled_publish_at' => $nextSlot,
            'pipeline_status' => $status,
        ])->save();

        Log::notice('[AutopilotPublish] Unapproved article rescheduled to next slot; reviewer notified', [
            'article_id' => $article->id,
            'website_id' => $article->website_id,
            'previous_slot' => $oldSlot,
            'next_slot' => $nextSlot->toIso8601String(),
            'reason' => $reason,
        ]);
    }

    protected function dispatchPublishForArticle(
        Article $article,
        PublishingChannelManager $channelManager,
        AutoIndexingService $autoIndexing,
        ?WebsiteAutomationRule $rule = null
    ): bool {
        try {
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
