<?php

namespace App\Jobs\AI;

use App\Agents\OutlineAgent;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\TaskStatus;
use App\Models\Article;
use App\Models\CompetitorAnalysis;
use App\Models\Keyword;
use App\Models\Task;
use App\Models\Website;
use App\Services\Article\ArticlePipelineService;
use App\Services\Article\ContentStrategyService;
use App\Services\Brand\BrandKnowledgeService;
use App\Services\Queue\TaskService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class GenerateOutlineJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $backoff = [60, 180];

    public $timeout = 180;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'outline_article_'.$this->articleId;
    }

    public function __construct(
        public int $keywordId,
        public int $articleId
    ) {
        $this->onQueue('ai-writing');
    }

    public function handle(OutlineAgent $agent, ArticlePipelineService $pipeline): void
    {
        $article = Article::find($this->articleId);
        $keyword = Keyword::find($this->keywordId);

        if (! $article || ! $keyword) {
            return;
        }

        if ($article->tenant_id !== $keyword->tenant_id) {
            Log::error("GenerateOutlineJob aborted: Tenant mismatch between article #{$article->id} and keyword #{$keyword->id}");

            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled' || $article->status === ArticleStatus::FAILED) {
            Log::info("GenerateOutlineJob aborted: Article #{$article->id} was cancelled or failed.");

            return;
        }

        try {
            BelongsToTenant::setExecutionContext($article->tenant_id);
            BelongsToWorkspace::setExecutionContext($article->workspace_id);

            // Update Task running status
            if ($task = Task::where('article_id', $this->articleId)->where('status', '!=', TaskStatus::CANCELLED)->latest('id')->first()) {
                app(TaskService::class)->startTask($task, 'outline');
            }

            $pipeline->complete($article, 'queued', 'Queue worker đã bắt đầu xử lý.');
            $pipeline->start($article, 'outline', 'AI Content Strategy Engine đang phân tích 5 bước chiến lược & lập dàn ý.');

            $competitorAnalyses = CompetitorAnalysis::where('keyword_id', $this->keywordId)
                ->where('analysis_completed', true)
                ->get();

            // Lấy Content Brief đã lưu từ pipeline_status.content_brief hoặc outline.content_brief
            $brief = (array) (data_get($article->pipeline_status, 'content_brief')
                ?? data_get($article->outline, 'content_brief')
                ?? []);

            $brandKnowledgeId = $article->brand_knowledge_id
                ?: (isset($brief['brand_knowledge_id']) ? (int) $brief['brand_knowledge_id'] : null);
            $brandKnowledgeService = app(BrandKnowledgeService::class);
            $strategyService = app(ContentStrategyService::class);

            $brandModel = null;
            if ($brandKnowledgeId) {
                $brandModel = \App\Models\BrandKnowledgeBase::withoutGlobalScopes()
                    ->where('id', $brandKnowledgeId)
                    ->where('workspace_id', $article->workspace_id)
                    ->first();
            }

            $website = $article->website
                ?: ($article->website_id ? Website::find($article->website_id) : null)
                ?: ($brandModel?->website_id ? Website::find($brandModel->website_id) : null)
                ?: ($article->workspace_id ? Website::where('workspace_id', $article->workspace_id)->latest('id')->first() : null);

            if ($website && ! $article->website_id) {
                $article->forceFill(['website_id' => $website->id])->save();
            }

            if (! $brandModel && $website && $article->workspace) {
                $brandModel = $brandKnowledgeService->getForWebsite($article->workspace, $website->id, $brandKnowledgeId);
            }

            $brandContext = $website
                ? $brandKnowledgeService->buildPromptContext($website, $brandModel?->id ?? $brandKnowledgeId, $keyword->keyword)
                : '';

            // Thu thập & kiểm chứng article_facts từ Top 10 SERP + tối đa 10 nguồn độc lập Gemini (ngoài testing offline)
            $factVerifier = app(\App\Services\Quality\ArticleFactVerificationService::class);
            if (
                (! app()->environment('testing') || (bool) config('quality.enable_live_fact_fetch_in_tests', false))
                && empty(data_get($article->pipeline_status, 'fact_verification'))
            ) {
                $factVerifier->collectAndVerifyForArticle($article, $brandModel);
                $article->refresh();
            }
            $verifiedFactsBlock = $factVerifier->buildVerifiedFactsPromptBlock($article, $brandModel);

            $brief['article_id'] = $article->id;

            $strategyAnalysis = $website
                ? $strategyService->analyzeBeforeWriting($website, $keyword, $brief)
                : [];

            // Chế độ hàng loạt / lịch tự động: KHÔNG dừng chờ chọn tiêu đề;
            // tự quét thêm tối đa 2 vòng -> đổi tiêu đề & search intent (có chống trùng) -> hoặc bỏ qua để lấy từ khóa kế tiếp.
            $executionMode = (string) ($brief['execution_mode'] ?? 'single');
            if (in_array($executionMode, ['batch', 'scheduled'], true)) {
                $batchItemId = $brief['bulk_batch_item_id'] ?? null;
                $batchItem = $batchItemId ? \App\Models\BulkBatchItem::find((int) $batchItemId) : null;
                $allowLiveExtraScan = ! app()->environment('testing') || (bool) config('quality.enable_live_fact_fetch_in_tests', false);

                $recovery = app(\App\Services\Bulk\AutonomousDataRecoveryService::class)
                    ->attemptRecoveryForArticle($article, $brandModel, $batchItem, $allowLiveExtraScan);

                if (($recovery['action'] ?? '') === 'skip') {
                    app(\App\Services\Bulk\BulkGenerationService::class)
                        ->markItemSkipped($article, (string) ($recovery['skip_reason'] ?? 'insufficient_data_for_useful_article'));
                    $pipeline->complete($article->fresh(), 'outline', 'Bỏ qua tự động: '.($recovery['skip_reason'] ?? 'thiếu dữ liệu'));

                    return;
                }

                if (($recovery['action'] ?? '') === 'rewrite_title' && ! empty($recovery['rewritten_title'])) {
                    $brief['selected_title_override'] = $recovery['rewritten_title'];
                    $article->refresh();
                }
            }

            // Nếu là bài "top" / listicle (chế độ tạo bài đơn thủ công) nhưng thiếu nguồn kiểm chứng và người dùng chưa chọn tiêu đề thay thế:
            // dừng pipeline và chuyển bài sang chờ người chọn tiêu đề mới (không tự viết bài Top thiếu nguồn).
            $listicleStatus = data_get($strategyAnalysis, 'step_4_content_strategy.listicle_verification_status');
            if ($executionMode === 'single' && $listicleStatus === 'insufficient_verified_sources' && empty($brief['selected_title_override'])) {
                $alternatives = (array) data_get($strategyAnalysis, 'step_4_content_strategy.suggested_title_alternatives', []);
                $currentPipelineStatus = (array) ($article->pipeline_status ?? []);
                $currentPipelineStatus['awaiting_title_selection'] = true;
                $currentPipelineStatus['listicle_verification_status'] = 'insufficient_verified_sources';
                $currentPipelineStatus['suggested_title_alternatives'] = $alternatives;

                $outlineDraft = is_array($article->outline) ? $article->outline : [];
                $outlineDraft['content_brief'] = $brief;
                $outlineDraft['strategy_analysis'] = $strategyAnalysis;

                $article->forceFill([
                    'status' => ArticleStatus::REVIEW,
                    'outline' => $outlineDraft,
                    'pipeline_status' => $currentPipelineStatus,
                    'review_notes' => 'Thiếu nguồn kiểm chứng cho bài dạng "Top". Vui lòng chọn tiêu đề mới trước khi tiếp tục tạo nội dung.',
                ])->save();

                $pipeline->complete($article->fresh(), 'outline', 'Thiếu nguồn bài Top — đang chờ người dùng chọn tiêu đề mới.');

                return;
            }

            $strategyBlock = ! empty($strategyAnalysis)
                ? $strategyService->buildStrategyPromptBlock($strategyAnalysis)
                : '';

            $userTargetWordCount = (int) ($brief['target_word_count'] ?? 0);
            $resolvedTargetWordCount = $userTargetWordCount > 0
                ? $userTargetWordCount
                : ((int) ($keyword->target_word_count ?? 0) > 0
                    ? (int) $keyword->target_word_count
                    : (int) (data_get($strategyAnalysis, 'step_4_content_strategy.target_word_count') ?: 1800));
            $resolvedIntent = (string) (
                data_get($strategyAnalysis, 'step_2_keyword_analysis.primary_search_intent')
                ?: ($keyword->search_intent ?: 'informational')
            );

            $memoryBlock = app(\App\Services\Memory\WorkspaceKnowledgeMemoryService::class)
                ->buildMemoryPromptBlock($article, $brandModel);

            $context = [
                'keyword' => $keyword->keyword,
                'search_intent' => $resolvedIntent,
                'target_word_count' => $resolvedTargetWordCount,
                'competitor_data' => $competitorAnalyses->toArray(),
                'brand_context' => $brandContext,
                'strategy_block' => $strategyBlock,
                'verified_facts_block' => $verifiedFactsBlock,
                'memory_block' => $memoryBlock,
                'strategy_analysis' => $strategyAnalysis,
                'keyword_id' => $this->keywordId,
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'article_id' => $this->articleId,
            ];

            $result = $agent->execute($context);

            if (! $result->success) {
                throw new \RuntimeException($result->error ?? 'Outline generation failed.');
            }

            $outlinePayload = $result->data['outline'];
            if (is_array($outlinePayload) && ! empty($brief)) {
                $outlinePayload['content_brief'] = $brief;
            }
            if (is_array($outlinePayload) && ! empty($strategyAnalysis)) {
                $outlinePayload['strategy_analysis'] = $strategyAnalysis;
            }

            $updatePayload = [
                'outline' => $outlinePayload,
            ];

            if (! empty($strategyAnalysis['step_4_content_strategy']['recommended_cta']) && empty($article->primary_cta)) {
                $updatePayload['primary_cta'] = $strategyAnalysis['step_4_content_strategy']['recommended_cta'];
            }

            // Nếu CSDL đã có các cột mở rộng thì ghi đồng thời vào cột mở rộng
            try {
                if (Schema::hasColumn('articles', 'content_type')) {
                    $updatePayload['content_type'] = data_get($strategyAnalysis, 'step_4_content_strategy.content_type');
                    $updatePayload['search_intent'] = data_get($strategyAnalysis, 'step_2_keyword_analysis.primary_search_intent');
                    $updatePayload['secondary_intents'] = data_get($strategyAnalysis, 'step_2_keyword_analysis.secondary_search_intents', []);
                    $updatePayload['secondary_keywords'] = data_get($strategyAnalysis, 'step_2_keyword_analysis.secondary_keywords', []);
                    $updatePayload['content_brief'] = $brief;
                    $updatePayload['strategy_analysis'] = $strategyAnalysis;
                    if ($brandKnowledgeId) {
                        $updatePayload['brand_knowledge_id'] = $brandKnowledgeId;
                    }
                }
            } catch (Throwable) {
                // Bỏ qua nếu không kiểm tra được schema, dữ liệu đã an toàn trong cột outline JSON
            }

            $article->update($updatePayload);

            // Ghi log token & chi phí thật của bước tạo dàn ý vào step_costs
            app(\App\Services\Cost\ArticleCostGuardService::class)->recordStepCost(
                articleId: $article->id,
                step: 'outline',
                tokens: (int) ($result->tokensUsed ?? 0),
                costUsd: (float) ($result->data['ai_cost_usd'] ?? 0.0),
                provider: $result->data['ai_provider'] ?? null,
                model: $result->data['ai_model'] ?? null
            );

            $pipeline->complete($article->fresh(), 'outline', 'Đã hoàn thành phân tích chiến lược 5 bước & lập dàn ý.');

            // Nếu người dùng yêu cầu dừng lại để duyệt dàn ý trước khi viết (require_outline_approval = true)
            if (! empty($brief['require_outline_approval'])) {
                $pipeline->start($article->fresh(), 'writing', 'Đang chờ duyệt dàn ý trước khi viết nội dung.');

                return;
            }

            GenerateArticleJob::dispatch($this->keywordId, $this->articleId)->onQueue('ai-writing');
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);
        }
    }

    public function failed(Throwable $exception): void
    {
        if ($article = Article::find($this->articleId)) {
            app(ArticlePipelineService::class)->fail($article, 'outline', $exception->getMessage());
            app(\App\Services\Bulk\BulkGenerationService::class)->markItemFailed($article, $exception->getMessage());
        }

        Article::whereKey($this->articleId)->update([
            'status' => ArticleStatus::FAILED,
            'review_notes' => 'Outline generation failed: '.$exception->getMessage(),
        ]);

        Keyword::whereKey($this->keywordId)->update([
            'status' => KeywordStatus::FAILED,
        ]);

        if ($task = Task::where('article_id', $this->articleId)->where('status', '!=', TaskStatus::CANCELLED)->latest('id')->first()
            ?: Task::where('keyword_id', $this->keywordId)->where('status', '!=', TaskStatus::CANCELLED)->latest('id')->first()) {
            app(TaskService::class)->failTask($task, $exception->getMessage());
        }
    }
}
