<?php

namespace App\Jobs\AI;

use App\Agents\SEOOptimizationAgent;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Models\Article;
use App\Services\Article\ArticleMutationService;
use App\Services\Article\ArticlePipelineService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\SEO\ArticleQualityReportService;
use App\Services\SEO\SEOScoreService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateSeoMetadataJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $backoff = [60, 180];

    public $timeout = 180;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'seo_metadata_article_'.$this->articleId;
    }

    public function __construct(
        public int $articleId
    ) {
        $this->onQueue('ai-writing');
    }

    public function handle(
        SEOOptimizationAgent $agent,
        SEOScoreService $seoScoreService,
        ArticleQualityReportService $qualityReportService,
        ArticlePipelineService $pipeline,
        ?ArticleMutationService $mutationService = null,
        ?ArticleCostGuardService $costGuard = null
    ): void {
        $mutationService = $mutationService ?? app(ArticleMutationService::class);
        $costGuard = $costGuard ?? app(ArticleCostGuardService::class);

        $article = Article::with('keyword')->find($this->articleId);

        if (! $article || ! $article->keyword) {
            return;
        }

        if ($article->tenant_id !== $article->keyword->tenant_id) {
            Log::error("GenerateSeoMetadataJob aborted: Tenant mismatch between article #{$article->id} and keyword #{$article->keyword->id}");

            return;
        }

        if (data_get($article->pipeline_status, 'current') === 'cancelled' || $article->status === ArticleStatus::FAILED) {
            Log::info("GenerateSeoMetadataJob aborted: Article #{$article->id} was cancelled or failed.");

            return;
        }

        try {
            BelongsToTenant::setExecutionContext($article->tenant_id);
            BelongsToWorkspace::setExecutionContext($article->workspace_id);

            // Đảm bảo ảnh đã sẵn sàng được chèn nguyên tử vào HTML trước khi tối ưu SEO & QA
            $mutationService->assemblePendingImagesIntoContent($article->id);
            $article->refresh();

            $pipeline->start($article, 'seo_metadata', 'AI đang tối ưu tiêu đề, mô tả và FAQ.');

            $context = [
                'keyword' => $article->keyword->keyword,
                'article_content' => $article->content,
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'keyword_id' => $article->keyword_id,
                'article_id' => $this->articleId,
            ];

            // Gọi AI hoàn toàn NGOÀI lock
            $result = $agent->execute($context);

            if (! $result->success) {
                throw new \RuntimeException($result->error ?? 'SEO Metadata failed.');
            }

            $data = $result->data;

            // Lưu SEO metadata bằng khóa ngắn hạn; đồng bộ FAQ JSON từ chính HTML hiển thị (chuẩn Google FAQPage Structured Data)
            $mutationService->mutate($article->id, function (Article $locked) use ($data) {
                $locked->seo_title = $data['seo_title'];
                $locked->seo_description = $data['seo_description'];
                $htmlFaqs = \App\Services\Article\ArticleContentFormatter::extractFaqsFromHtml((string) $locked->content);
                if (! empty($htmlFaqs)) {
                    $locked->faqs = $htmlFaqs;
                } elseif (! empty($data['faqs'])) {
                    $locked->faqs = $data['faqs'];
                }
                $locked->save();
            });

            if (($result->tokensUsed ?? 0) > 0 || ! empty($data['ai_cost_usd'])) {
                $costGuard->recordStepCost(
                    articleId: $article->id,
                    step: 'seo_metadata',
                    tokens: (int) ($result->tokensUsed ?? 0),
                    costUsd: (float) ($data['ai_cost_usd'] ?? 0.0),
                    provider: $data['ai_provider'] ?? null,
                    model: $data['ai_model'] ?? null
                );
            }

            $pipeline->complete($article->fresh(), 'seo_metadata', 'Đã tối ưu SEO metadata. Chuyển sang kiểm tra QA & Auto-Fix trước khi duyệt.');
            $article->keyword->update([
                'status' => KeywordStatus::COMPLETED,
                'processed_at' => now(),
            ]);

            // Chuyển sang QAValidationJob (chạy QA + Auto-Fix TRƯỚC khi đổi trạng thái sang review)
            QAValidationJob::dispatch($this->articleId)->onQueue('ai-writing');
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);
        }
    }

    public function failed(Throwable $exception): void
    {
        $article = Article::find($this->articleId);

        if ($article) {
            app(ArticlePipelineService::class)->fail($article, 'seo_metadata', $exception->getMessage());
            $article->update([
                'status' => ArticleStatus::FAILED,
                'review_notes' => 'SEO Metadata failed: '.$exception->getMessage(),
            ]);
            $article->keyword?->update(['status' => KeywordStatus::FAILED]);
        }

        if ($task = Task::where('article_id', $this->articleId)->where('status', '!=', TaskStatus::CANCELLED)->latest('id')->first()) {
            app(TaskService::class)->failTask($task, $exception->getMessage());
        }
    }
}
