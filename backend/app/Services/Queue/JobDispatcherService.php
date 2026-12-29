<?php

namespace App\Services\Queue;

use App\Enums\CampaignStatus;
use App\Enums\KeywordStatus;
use App\Enums\WorkspaceStatus;
use App\Jobs\Keywords\ProcessKeywordBatchJob;
use App\Models\Keyword;
use App\Models\Schedule;
use App\Models\WebsiteAutomationRule;
use App\Services\Bulk\BulkGenerationService;
use Illuminate\Support\Facades\Log;

class JobDispatcherService
{
    /**
     * Dispatch batch SERP research for:
     * 1. Active rows in `schedules` table (nối cùng 1 pipeline duy nhất, không để 2 bộ lịch).
     * 2. Keywords scheduled due now OR within production_lead_days (mặc định viết trước 4 ngày).
     */
    public function dispatchScheduledKeywords(): int
    {
        $this->processUnifiedSchedulesTable();

        $leadDays = BulkGenerationService::DEFAULT_LEAD_DAYS;

        $keywords = Keyword::query()
            ->where('status', KeywordStatus::PENDING)
            ->where(function ($q) {
                $q->whereNull('workspace_id')
                    ->orWhereDoesntHave('workspace')
                    ->orWhereHas('workspace', function ($w) {
                        $w->where('status', '!=', WorkspaceStatus::SUSPENDED);
                    });
            })
            ->where(function ($q) use ($leadDays) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('scheduled_at')
                        ->where('scheduled_at', '<=', now());
                })->orWhere(function ($sub) {
                    $sub->whereHas('campaign', function ($c) {
                        $c->where('status', CampaignStatus::PROCESSING);
                    })->where(function ($dateQ) {
                        $dateQ->whereNull('scheduled_at')
                            ->orWhere('scheduled_at', '<=', now());
                    });
                })->orWhere(function ($sub) use ($leadDays) {
                    // Viết trước lịch đăng 4 ngày cho keyword đã gán lịch đăng tương lai
                    $sub->whereNotNull('scheduled_at')
                        ->where('scheduled_at', '>', now())
                        ->where('scheduled_at', '<=', now()->addDays($leadDays));
                });
            })
            ->limit(50) // safety cap per cron tick
            ->get();

        // Lọc theo production_lead_days riêng của từng website (mặc định 4 ngày)
        $eligibleIds = [];
        $leadDaysCache = [];

        foreach ($keywords as $kw) {
            if ($kw->scheduled_at && $kw->scheduled_at->isFuture()) {
                $siteLeadDays = $leadDays;
                if ($kw->website_id && $kw->workspace_id) {
                    $cacheKey = $kw->workspace_id.':'.$kw->website_id;
                    if (! array_key_exists($cacheKey, $leadDaysCache)) {
                        $rule = WebsiteAutomationRule::query()
                            ->where('workspace_id', $kw->workspace_id)
                            ->where('website_id', $kw->website_id)
                            ->first();
                        $leadDaysCache[$cacheKey] = max(3, min(5, (int) ($rule?->production_lead_days ?: $leadDays)));
                    }
                    $siteLeadDays = $leadDaysCache[$cacheKey];
                }

                if ($kw->scheduled_at->gt(now()->addDays($siteLeadDays))) {
                    continue;
                }
            }

            $eligibleIds[] = $kw->id;
        }

        if (empty($eligibleIds)) {
            return 0;
        }

        // Batch dispatch — ProcessKeywordBatchJob fans out one SerpResearchJob per keyword
        foreach (array_chunk($eligibleIds, 10) as $chunk) {
            ProcessKeywordBatchJob::dispatch($chunk);
        }

        // Mark as processing so they're not re-picked
        Keyword::whereIn('id', $eligibleIds)->update(['status' => KeywordStatus::PROCESSING]);

        Log::info('JobDispatcherService: dispatched '.count($eligibleIds).' keywords into queue.');

        return count($eligibleIds);
    }

    /**
     * Nối bảng `schedules` vào cùng pipeline sản xuất (không để 2 bộ lịch rời rạc):
     * Đọc các Schedule đang active đến hạn, kích hoạt keyword (hoặc tạo keyword pending với scheduled_at = now)
     * để đi vào chung luồng SerpResearchJob.
     */
    protected function processUnifiedSchedulesTable(): void
    {
        $dueSchedules = Schedule::query()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('next_run_at')->where('next_run_at', '<=', now());
                })->orWhere(function ($sub) {
                    $sub->whereNull('next_run_at')
                        ->whereNotNull('scheduled_at')
                        ->where('scheduled_at', '<=', now());
                });
            })
            ->limit(20)
            ->get();

        foreach ($dueSchedules as $schedule) {
            $config = (array) ($schedule->config ?? []);
            $keywordIds = array_values(array_filter(array_map('intval', (array) ($config['keyword_ids'] ?? []))));
            $rawKeywords = (array) ($config['keywords'] ?? []);

            if (! empty($keywordIds)) {
                Keyword::query()
                    ->whereIn('id', $keywordIds)
                    ->where('status', KeywordStatus::PENDING)
                    ->update(['scheduled_at' => now()]);
            }

            foreach ($rawKeywords as $kwText) {
                $clean = trim((string) $kwText);
                if ($clean === '') {
                    continue;
                }
                Keyword::firstOrCreate(
                    [
                        'workspace_id' => $schedule->workspace_id,
                        'keyword' => $clean,
                    ],
                    [
                        'tenant_id' => $schedule->tenant_id,
                        'website_id' => $schedule->website_id,
                        'user_id' => $schedule->created_by ?: 1,
                        'status' => KeywordStatus::PENDING,
                        'scheduled_at' => now(),
                    ]
                );
            }

            $schedule->forceFill([
                'last_run_at' => now(),
                'run_count' => (int) $schedule->run_count + 1,
                'next_run_at' => $schedule->is_recurring ? now()->addDay() : null,
                'status' => $schedule->is_recurring ? 'active' : 'completed',
            ])->save();
        }
    }

    /**
     * Reset stalled jobs: keywords stuck in PROCESSING > $thresholdMinutes.
     */
    public function resetStalledJobs(int $thresholdMinutes = 10): int
    {
        $stalled = Keyword::query()
            ->where('status', KeywordStatus::PROCESSING)
            ->where('updated_at', '<', now()->subMinutes($thresholdMinutes))
            ->get();

        if ($stalled->isEmpty()) {
            return 0;
        }

        foreach ($stalled as $keyword) {
            $keyword->update(['status' => KeywordStatus::PENDING]);
            Log::warning("JobDispatcherService: reset stalled keyword #{$keyword->id} ({$keyword->keyword})");
        }

        return $stalled->count();
    }
}
