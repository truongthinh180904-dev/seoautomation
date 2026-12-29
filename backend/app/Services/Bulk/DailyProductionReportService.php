<?php

namespace App\Services\Bulk;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\BulkBatchItem;
use App\Models\DailyProductionReport;
use Carbon\Carbon;

/**
 * Tổng hợp Báo cáo Sản xuất Cuối ngày (21:00 Asia/Ho_Chi_Minh):
 * 1. Đã xong (completed_items + tổng chi phí USD & credit)
 * 2. Đã đổi tiêu đề / search intent (rewritten_items + lý do)
 * 3. Đã bỏ qua (skipped_items + lý do)
 * 4. Đang chờ duyệt & bị dời lịch vì chưa duyệt (pending_review_items, rescheduled_items)
 * 5. Dữ liệu doanh nghiệp cần bổ sung (missing_business_data)
 */
class DailyProductionReportService
{
    public function generateForWorkspace(int $workspaceId, ?int $websiteId = null, ?string $date = null): DailyProductionReport
    {
        $reportDate = $date ? Carbon::parse($date, 'Asia/Ho_Chi_Minh') : Carbon::now('Asia/Ho_Chi_Minh');
        $appTz = (string) config('app.timezone', 'Asia/Ho_Chi_Minh');
        $startOfDay = $reportDate->copy()->startOfDay()->setTimezone($appTz);
        $endOfDay = $reportDate->copy()->endOfDay()->setTimezone($appTz);

        $batchItemsQuery = BulkBatchItem::query()
            ->where('workspace_id', $workspaceId)
            ->when($websiteId, fn ($q) => $q->where('website_id', $websiteId))
            ->whereBetween('updated_at', [$startOfDay, $endOfDay]);

        $batchItems = $batchItemsQuery->get();

        // 1. Đã xong trong ngày
        $completedArticles = Article::query()
            ->where('workspace_id', $workspaceId)
            ->when($websiteId, fn ($q) => $q->where('website_id', $websiteId))
            ->whereIn('status', [ArticleStatus::REVIEW, ArticleStatus::APPROVED, ArticleStatus::PUBLISHED])
            ->whereBetween('updated_at', [$startOfDay, $endOfDay])
            ->get();

        $completedItems = $completedArticles->map(fn (Article $a) => [
            'article_id' => $a->id,
            'title' => $a->title,
            'status' => $a->status?->value,
            'ai_cost_usd' => (float) ($a->ai_cost_usd ?? 0),
            'scheduled_publish_at' => $a->scheduled_publish_at?->toIso8601String(),
        ])->values()->all();

        // 2. Đã tự đổi tiêu đề / search intent
        $rewrittenItems = [];
        foreach ($batchItems->filter(fn (BulkBatchItem $i) => filled($i->rewritten_title)) as $it) {
            $rewrittenItems[] = [
                'article_id' => $it->article_id,
                'original_title' => $it->original_title ?: $it->original_keyword,
                'rewritten_title' => $it->rewritten_title,
                'original_intent' => $it->original_intent,
                'rewritten_intent' => $it->rewritten_intent,
                'reason' => $it->rewrite_reason,
            ];
        }
        foreach ($completedArticles as $a) {
            $rw = data_get($a->pipeline_status, 'autonomous_rewrite');
            if (is_array($rw) && ! empty($rw['rewritten_title'])) {
                $already = collect($rewrittenItems)->contains(fn ($r) => ($r['article_id'] ?? null) === $a->id);
                if (! $already) {
                    $rewrittenItems[] = [
                        'article_id' => $a->id,
                        'original_title' => $rw['original_title'] ?? $a->focus_keyword,
                        'rewritten_title' => $rw['rewritten_title'],
                        'original_intent' => $rw['original_intent'] ?? null,
                        'rewritten_intent' => $rw['rewritten_intent'] ?? null,
                        'reason' => $rw['rewrite_reason'] ?? null,
                    ];
                }
            }
        }

        // 3. Đã bỏ qua (trùng từ khóa/intent, thiếu dữ liệu sau 2 vòng, chạm trần chi phí...)
        $skippedItems = $batchItems
            ->where('status', BulkBatchItem::STATUS_SKIPPED)
            ->map(fn (BulkBatchItem $it) => [
                'item_id' => $it->id,
                'keyword' => $it->original_keyword,
                'skip_reason' => $it->skip_reason,
            ])
            ->values()
            ->all();

        // 4. Đang chờ duyệt & bị dời lịch vì chưa duyệt
        $pendingReviewArticles = Article::query()
            ->where('workspace_id', $workspaceId)
            ->when($websiteId, fn ($q) => $q->where('website_id', $websiteId))
            ->where('status', ArticleStatus::REVIEW)
            ->whereNull('published_at')
            ->orderByRaw('CASE WHEN scheduled_publish_at IS NULL THEN 1 ELSE 0 END, scheduled_publish_at ASC')
            ->limit(100)
            ->get();

        $pendingReviewItems = $pendingReviewArticles->map(fn (Article $a) => [
            'article_id' => $a->id,
            'title' => $a->title,
            'scheduled_publish_at' => $a->scheduled_publish_at?->toIso8601String(),
            'rescheduled_count' => (int) data_get($a->pipeline_status, 'rescheduled_unapproved.count', 0),
        ])->values()->all();

        $rescheduledItems = $pendingReviewArticles
            ->filter(fn (Article $a) => (int) data_get($a->pipeline_status, 'rescheduled_unapproved.count', 0) > 0)
            ->map(fn (Article $a) => [
                'article_id' => $a->id,
                'title' => $a->title,
                'previous_scheduled_at' => data_get($a->pipeline_status, 'rescheduled_unapproved.previous_scheduled_at'),
                'next_scheduled_at' => data_get($a->pipeline_status, 'rescheduled_unapproved.next_scheduled_at'),
                'reason' => data_get($a->pipeline_status, 'rescheduled_unapproved.reason'),
            ])
            ->values()
            ->all();

        // 5. Dữ liệu doanh nghiệp cần bổ sung (gom từ missing_data_notices)
        $noticeCounts = [];
        foreach ($completedArticles->merge($pendingReviewArticles)->unique('id') as $a) {
            foreach ((array) data_get($a->pipeline_status, 'missing_data_notices', []) as $notice) {
                $clean = trim((string) $notice);
                if ($clean === '') {
                    continue;
                }
                $noticeCounts[$clean] = ($noticeCounts[$clean] ?? 0) + 1;
            }
        }
        arsort($noticeCounts);

        $missingBusinessData = [];
        foreach ($noticeCounts as $notice => $count) {
            $missingBusinessData[] = [
                'notice' => $notice,
                'affected_articles' => $count,
            ];
        }

        $totalCostUsd = round((float) $completedArticles->sum('ai_cost_usd'), 4);
        $totalCreditsSettled = (int) $batchItems->sum('credits_settled');

        $summary = [
            'completed_count' => count($completedItems),
            'rewritten_count' => count($rewrittenItems),
            'skipped_count' => count($skippedItems),
            'pending_review_count' => count($pendingReviewItems),
            'rescheduled_unapproved_count' => count($rescheduledItems),
            'missing_business_data_count' => count($missingBusinessData),
            'total_cost_usd' => $totalCostUsd,
            'total_credits_settled' => $totalCreditsSettled,
        ];

        return DailyProductionReport::updateOrCreate(
            [
                'workspace_id' => $workspaceId,
                'website_id' => $websiteId,
                'report_date' => $reportDate->toDateString(),
            ],
            [
                'summary' => $summary,
                'completed_items' => $completedItems,
                'rewritten_items' => $rewrittenItems,
                'skipped_items' => $skippedItems,
                'pending_review_items' => $pendingReviewItems,
                'rescheduled_items' => $rescheduledItems,
                'missing_business_data' => $missingBusinessData,
                'sent_at' => now(),
            ]
        );
    }
}
