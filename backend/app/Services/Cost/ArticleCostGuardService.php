<?php

namespace App\Services\Cost;

use App\Models\Article;
use App\Models\BulkBatch;
use App\Models\BulkBatchItem;
use App\Services\Article\ArticleMutationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ghi nhận token và chi phí thực tế theo từng bước trong pipeline bài viết,
 * đồng thời áp đặt trần chi phí tối đa mỗi bài (max_cost_per_article_usd).
 */
class ArticleCostGuardService
{
    public function __construct(
        protected ?ArticleMutationService $mutationService = null
    ) {
        $this->mutationService = $this->mutationService ?? app(ArticleMutationService::class);
    }

    public function maxCostPerArticleUsd(): float
    {
        return max(0.01, (float) config('ai_costs.max_cost_per_article_usd', 0.50));
    }

    /**
     * Trần chi phí cả lô = số bài x trần mỗi bài.
     */
    public function calculateBatchMaxCostUsd(int $totalItems): float
    {
        return round(max(1, $totalItems) * $this->maxCostPerArticleUsd(), 4);
    }

    /**
     * Giữ chỗ chi phí cho 1 bài trong lô (atomic lockForUpdate),
     * tính cả chi phí thực tế (actual_cost_usd) + chi phí các job đang chạy song song (reserved_cost_usd).
     */
    public function tryReserveBatchItemBudget(int $batchId, int $itemId, ?float $reserveAmount = null): bool
    {
        $amount = round(max(0.01, $reserveAmount ?? $this->maxCostPerArticleUsd()), 4);

        return (bool) DB::transaction(function () use ($batchId, $itemId, $amount) {
            /** @var BulkBatch|null $batch */
            $batch = BulkBatch::query()->whereKey($batchId)->lockForUpdate()->first();
            /** @var BulkBatchItem|null $item */
            $item = BulkBatchItem::query()->whereKey($itemId)->lockForUpdate()->first();

            if (! $batch || ! $item) {
                return false;
            }

            // Idempotent: item đã giữ chỗ rồi thì không giữ đúp
            if ((float) $item->reserved_cost_usd > 0.0) {
                return true;
            }

            $maxCap = (float) ($batch->max_cost_usd ?: $this->calculateBatchMaxCostUsd((int) $batch->total_items));
            $committed = round((float) $batch->actual_cost_usd + (float) $batch->reserved_cost_usd, 4);

            if (round($committed + $amount, 4) > round($maxCap + 0.00001, 4)) {
                return false;
            }

            $item->forceFill(['reserved_cost_usd' => $amount])->save();
            $batch->forceFill([
                'max_cost_usd' => $maxCap,
                'reserved_cost_usd' => round((float) $batch->reserved_cost_usd + $amount, 4),
            ])->save();

            return true;
        });
    }

    /**
     * Chốt chi phí thực tế của 1 item trong lô và giải phóng phần giữ chỗ song song (idempotent).
     */
    public function settleBatchItemBudget(int $batchId, int $itemId, float $actualCostUsd): void
    {
        $safeActual = round(max(0.0, $actualCostUsd), 4);

        DB::transaction(function () use ($batchId, $itemId, $safeActual) {
            /** @var BulkBatch|null $batch */
            $batch = BulkBatch::query()->whereKey($batchId)->lockForUpdate()->first();
            /** @var BulkBatchItem|null $item */
            $item = BulkBatchItem::query()->whereKey($itemId)->lockForUpdate()->first();

            if (! $batch || ! $item) {
                return;
            }

            $prevReserved = (float) $item->reserved_cost_usd;
            $prevActual = (float) $item->actual_cost_usd;
            $deltaActual = max(0.0, round($safeActual - $prevActual, 4));

            $item->forceFill([
                'reserved_cost_usd' => 0.0,
                'actual_cost_usd' => max($prevActual, $safeActual),
            ])->save();

            $batch->forceFill([
                'reserved_cost_usd' => max(0.0, round((float) $batch->reserved_cost_usd - $prevReserved, 4)),
                'actual_cost_usd' => round((float) $batch->actual_cost_usd + $deltaActual, 4),
            ])->save();
        });
    }

    /**
     * Giải phóng phần giữ chỗ chi phí của 1 item khi bị skip/fail/cancel.
     */
    public function releaseBatchItemBudget(int $batchId, int $itemId): void
    {
        $this->settleBatchItemBudget($batchId, $itemId, 0.0);
    }

    /**
     * Kiểm tra bài viết đã chạm hoặc vượt trần chi phí chưa.
     */
    public function isOverBudget(Article $article): bool
    {
        return $this->currentTotalCostUsd($article) >= $this->maxCostPerArticleUsd();
    }

    public function currentTotalCostUsd(Article $article): float
    {
        $columnCost = (float) ($article->ai_cost_usd ?? 0.0);
        $pipelineCost = (float) data_get($article->pipeline_status, 'total_cost_usd', 0.0);

        return round(max($columnCost, $pipelineCost), 6);
    }

    public function remainingBudgetUsd(Article $article): float
    {
        return max(0.0, round($this->maxCostPerArticleUsd() - $this->currentTotalCostUsd($article), 6));
    }

    /**
     * Ghi log token & chi phí thực tế của một bước xử lý AI vào bài viết (atomic, không giữ lock lúc gọi AI).
     *
     * @return array{total_tokens: int, total_cost_usd: float, max_cost_usd: float, over_budget: bool}
     */
    public function recordStepCost(
        int $articleId,
        string $step,
        int $tokens,
        float $costUsd,
        ?string $provider = null,
        ?string $model = null,
        bool $incrementArticleTotals = true
    ): array {
        $safeTokens = max(0, $tokens);
        $safeCost = max(0.0, round($costUsd, 6));
        $maxCap = $this->maxCostPerArticleUsd();

        $summary = $this->mutationService->mutate($articleId, function (Article $locked) use (
            $step,
            $safeTokens,
            $safeCost,
            $provider,
            $model,
            $incrementArticleTotals,
            $maxCap
        ) {
            $status = (array) ($locked->pipeline_status ?? []);
            $stepCosts = (array) ($status['step_costs'] ?? []);

            $stepCosts[] = [
                'step' => $step,
                'provider' => $provider,
                'model' => $model,
                'tokens' => $safeTokens,
                'cost_usd' => $safeCost,
                'recorded_at' => now()->toIso8601String(),
            ];

            $sumTokens = array_sum(array_map(fn ($row) => (int) ($row['tokens'] ?? 0), $stepCosts));
            $sumCost = round(array_sum(array_map(fn ($row) => (float) ($row['cost_usd'] ?? 0.0), $stepCosts)), 6);

            $newArticleTokens = $incrementArticleTotals
                ? max((int) ($locked->ai_tokens_used ?? 0) + $safeTokens, $sumTokens)
                : max((int) ($locked->ai_tokens_used ?? 0), $sumTokens);

            $newArticleCost = $incrementArticleTotals
                ? round(max((float) ($locked->ai_cost_usd ?? 0.0) + $safeCost, $sumCost), 6)
                : round(max((float) ($locked->ai_cost_usd ?? 0.0), $sumCost), 6);

            $overBudget = $newArticleCost >= $maxCap;

            $status['step_costs'] = $stepCosts;
            $status['total_tokens'] = $newArticleTokens;
            $status['total_cost_usd'] = $newArticleCost;
            $status['max_cost_per_article_usd'] = $maxCap;

            if ($overBudget) {
                $status['cost_cap_exceeded'] = true;
                $warnings = (array) ($status['warnings'] ?? []);
                $warnings[] = sprintf(
                    'Chi phí AI bài viết ($%.4f) đã chạm/vượt trần cho phép ($%.2f) tại bước %s.',
                    $newArticleCost,
                    $maxCap,
                    $step
                );
                $status['warnings'] = array_values(array_unique($warnings));
            }

            $locked->forceFill([
                'ai_tokens_used' => $newArticleTokens,
                'ai_cost_usd' => $newArticleCost,
                'pipeline_status' => $status,
            ])->save();

            return [
                'total_tokens' => $newArticleTokens,
                'total_cost_usd' => $newArticleCost,
                'max_cost_usd' => $maxCap,
                'over_budget' => $overBudget,
            ];
        });

        $result = $summary ?? [
            'total_tokens' => $safeTokens,
            'total_cost_usd' => $safeCost,
            'max_cost_usd' => $maxCap,
            'over_budget' => $safeCost >= $maxCap,
        ];

        Log::info('[ArticleCostGuard] Recorded step cost', [
            'article_id' => $articleId,
            'step' => $step,
            'provider' => $provider,
            'model' => $model,
            'tokens' => $safeTokens,
            'cost_usd' => $safeCost,
            'total_cost_usd' => $result['total_cost_usd'],
            'over_budget' => $result['over_budget'],
        ]);

        return $result;
    }
}
