<?php

namespace App\Services\Cost;

use App\Models\Article;
use App\Services\Article\ArticleMutationService;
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
