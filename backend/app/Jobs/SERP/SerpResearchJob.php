<?php

namespace App\Jobs\SERP;

use App\Agents\SerpResearchAgent;
use App\Enums\ArticleStatus;
use App\Enums\CampaignStatus;
use App\Enums\KeywordStatus;
use App\Enums\TaskStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Jobs\AI\GenerateOutlineJob;
use App\Jobs\Crawl\CrawlCompetitorJob;
use App\Models\Article;
use App\Models\Keyword;
use App\Models\SerpResult;
use App\Models\Task;
use App\Models\Workspace;
use App\Services\Article\ArticlePipelineService;
use App\Services\Billing\CreditLedgerService;
use App\Services\Cost\CostTrackingService;
use App\Services\Queue\TaskService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SerpResearchJob implements ShouldBeUnique, ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [30, 120, 300];

    public $timeout = 180;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'serp_keyword_'.$this->keyword->id;
    }

    public function __construct(
        public Keyword $keyword,
        public ?int $articleId = null
    ) {
        $this->onQueue('ai-research');
    }

    public function handle(
        SerpResearchAgent $agent,
        ArticlePipelineService $pipeline,
        CostTrackingService $costTracking,
        TaskService $taskService,
        CreditLedgerService $creditLedger
    ): void {
        if ($this->batch() && $this->batch()->cancelled()) {
            return;
        }

        $this->keyword->refresh();

        if ($this->keyword->campaign && $this->keyword->campaign->status === CampaignStatus::PAUSED) {
            Log::info("SerpResearchJob aborted: Campaign is PAUSED for keyword #{$this->keyword->id}");

            return;
        }

        // 1. Quota check
        $workspace = $this->keyword->workspace_id
            ? Workspace::find($this->keyword->workspace_id)
            : null;

        if ($workspace) {
            $quota = $costTracking->checkWorkspaceQuota($workspace);
            if (! $quota->canProceed) {
                Log::warning("SerpResearchJob aborted: Quota exceeded for workspace #{$workspace->id} on keyword #{$this->keyword->id}");
                $this->keyword->update(['status' => KeywordStatus::FAILED]);

                return;
            }
        } elseif ($this->keyword->tenant_id) {
            $quota = $costTracking->checkQuota($this->keyword->tenant_id);
            if (! $quota->canProceed) {
                Log::warning("SerpResearchJob aborted: Quota exceeded for tenant #{$this->keyword->tenant_id} on keyword #{$this->keyword->id}");
                $this->keyword->update(['status' => KeywordStatus::FAILED]);

                return;
            }
        }

        // 2. Task & Credit Reservation (bỏ qua nếu bài thuộc BulkBatch đã giữ credit theo lô -> chống trừ tiền 2 lần)
        $existingArticleForBatch = $this->articleId ? Article::find($this->articleId) : null;
        $isManagedByBulkBatch = ! empty(data_get($existingArticleForBatch?->pipeline_status, 'content_brief.bulk_batch_id'));

        $task = Task::where('keyword_id', $this->keyword->id)
            ->where('status', '!=', TaskStatus::CANCELLED)
            ->latest('id')
            ->first();

        $creditCost = (int) config('ai_costs.credits.standard_article', 20);

        if (! $isManagedByBulkBatch && ! $task && $this->keyword->workspace_id) {
            try {
                $task = $taskService->createTask([
                    'workspace_id' => $this->keyword->workspace_id,
                    'campaign_id' => $this->keyword->campaign_id,
                    'keyword_id' => $this->keyword->id,
                    'triggered_by' => $this->keyword->user_id,
                    'type' => 'full_article_pipeline',
                    'current_step' => 'serp_research',
                    'credits_reserved' => $creditCost,
                    'payload' => [
                        'keyword_id' => $this->keyword->id,
                        'keyword' => $this->keyword->keyword,
                    ],
                ]);
            } catch (InsufficientCreditsException $e) {
                Log::warning("SerpResearchJob aborted: Insufficient credits for keyword #{$this->keyword->id}: {$e->getMessage()}");
                $this->keyword->update(['status' => KeywordStatus::FAILED]);

                return;
            }
        }

        if ($task) {
            $taskService->startTask($task, 'serp_research');
        }

        try {
            BelongsToTenant::setExecutionContext($this->keyword->tenant_id);
            BelongsToWorkspace::setExecutionContext($this->keyword->workspace_id);

            // Find or auto-provision an Article for this keyword (preserving existing article & content_brief)
            $article = $this->articleId
                ? Article::where('id', $this->articleId)->where('tenant_id', $this->keyword->tenant_id)->first()
                : null;

            if (! $article) {
                $article = Article::where('keyword_id', $this->keyword->id)
                    ->where('tenant_id', $this->keyword->tenant_id)
                    ->latest('id')
                    ->first();
            }

            $isNewArticle = false;
            if (! $article) {
                $isNewArticle = true;
                $keywordMeta = $this->keyword->meta ?? [];
                $article = Article::create([
                    'tenant_id' => $this->keyword->tenant_id,
                    'workspace_id' => $this->keyword->workspace_id,
                    'website_id' => $this->keyword->website_id,
                    'keyword_id' => $this->keyword->id,
                    'campaign_id' => $this->keyword->campaign_id,
                    'wordpress_site_id' => $this->keyword->wordpress_site_id,
                    'user_id' => $this->keyword->user_id,
                    'title' => 'Bài viết: '.$this->keyword->keyword,
                    'slug' => Str::slug($this->keyword->keyword),
                    'focus_keyword' => $this->keyword->keyword,
                    'featured_image_url' => $keywordMeta['featured_image_url'] ?? null,
                    'media_plan' => array_filter([
                        'featured_image_url' => $keywordMeta['featured_image_url'] ?? null,
                        'image_urls' => $keywordMeta['image_urls'] ?? null,
                        'internal_links' => $keywordMeta['internal_links'] ?? null,
                        'image_source' => $keywordMeta['image_source'] ?? config('ai.image_generation.source_strategy', 'hybrid'),
                        'inline_image_count' => $keywordMeta['inline_image_count'] ?? config('ai.image_generation.default_inline_count', 3),
                    ]),
                    'status' => ArticleStatus::DRAFT,
                ]);
            }

            if ($task && ! $task->article_id) {
                $task->update(['article_id' => $article->id]);
            }

            if ($isNewArticle) {
                $pipeline->reset($article);
            }

            $pipeline->start($article, 'serp_research', 'Đang phân tích SERP và tìm nguồn đối chiếu thực tế.');

            $context = [
                'keyword' => $this->keyword->keyword,
                'keyword_id' => $this->keyword->id,
                'tenant_id' => $this->keyword->tenant_id,
                'workspace_id' => $this->keyword->workspace_id,
            ];

            $serpFailedReason = null;
            try {
                $result = $agent->execute($context);
                if (! $result->success) {
                    $serpFailedReason = $result->error ?? 'SerpResearchAgent failed without specific error message.';
                }
            } catch (Throwable $serpErr) {
                $serpFailedReason = $serpErr->getMessage();
            }

            // Nếu SERP lỗi (đặc biệt trên production khi không dùng mock): ghi cảnh báo rõ và cho phép chạy tiếp
            if ($serpFailedReason !== null) {
                Log::warning("SerpResearchJob degraded (no SERP) for keyword #{$this->keyword->id}: {$serpFailedReason}");
                $this->recordDegradedSerpWarning($article, $pipeline, $serpFailedReason);

                GenerateOutlineJob::dispatch($this->keyword->id, $article->id)->onQueue('ai-writing');

                return;
            }

            $pipeline->complete($article->fresh(), 'serp_research', 'Đã thu thập dữ liệu SERP.');

            // Ghi log chi phí thật của bước SERP vào step_costs
            app(\App\Services\Cost\ArticleCostGuardService::class)->recordStepCost(
                articleId: $article->id,
                step: 'serp_research',
                tokens: (int) ($result->tokensUsed ?? 0),
                costUsd: (float) config('ai_costs.serper_cost_per_call_usd', 0.001),
                provider: 'serper',
                model: 'serper_search'
            );

            // Mọi bài viết đều lấy Top 10 SERP để đối chiếu dữ kiện thực tế
            $crawlLimit = 10;

            $serpResults = SerpResult::where('keyword_id', $this->keyword->id)
                ->orderBy('position')
                ->take($crawlLimit)
                ->get();

            $crawlJobs = [];
            foreach ($serpResults as $serpResult) {
                $url = trim((string) ($serpResult->url ?? ''));
                if ($url === '' || preg_match('/^https?:\/\/(?:www\.|m\.)?(?:facebook\.com|fb\.com|youtube\.com|youtu\.be|tiktok\.com|instagram\.com|pinterest\.com|twitter\.com|x\.com)\b/i', $url)) {
                    continue;
                }
                $crawlJobs[] = new CrawlCompetitorJob(
                    $serpResult->id,
                    $this->keyword->id,
                    $this->keyword->tenant_id,
                    $url,
                    $this->keyword->keyword,
                    $this->keyword->workspace_id
                );
            }

            $keywordId = $this->keyword->id;
            $articleId = $article->id;

            if (! empty($crawlJobs)) {
                $pipeline->start($article->fresh(), 'competitor_crawl', 'Đang thu thập và kiểm chứng nội dung từ '.count($crawlJobs).' nguồn SERP.');

                try {
                    Bus::batch($crawlJobs)
                        ->name("crawl_competitors_kw_{$keywordId}")
                        ->onQueue('ai-research')
                        ->allowFailures()
                        ->finally(function () use ($keywordId, $articleId) {
                            $art = Article::find($articleId);
                            if ($art) {
                                $crawledCount = \App\Models\CompetitorAnalysis::where('keyword_id', $keywordId)
                                    ->where('analysis_completed', true)
                                    ->count();
                                if ($crawledCount === 0) {
                                    $status = (array) ($art->pipeline_status ?? []);
                                    $status['degraded_no_serp'] = true;
                                    $warnings = (array) ($status['warnings'] ?? []);
                                    $warnings[] = 'Không thu thập được nội dung từ nguồn đối thủ SERP; bài viết sẽ chạy tiếp không bịa số liệu.';
                                    $status['warnings'] = array_values(array_unique($warnings));
                                    $art->forceFill(['pipeline_status' => $status])->save();
                                    app(ArticlePipelineService::class)->complete($art->fresh(), 'competitor_crawl', 'Cảnh báo: 0 nguồn đối thủ crawl thành công, tiếp tục với dữ liệu xác minh.');
                                } else {
                                    app(ArticlePipelineService::class)->complete($art->fresh(), 'competitor_crawl', "Đã thu thập {$crawledCount} nguồn đối chiếu.");
                                }
                            }
                            GenerateOutlineJob::dispatch($keywordId, $articleId)->onQueue('ai-writing');
                        })
                        ->dispatch();
                } catch (Throwable $e) {
                    foreach ($crawlJobs as $job) {
                        try {
                            dispatch($job);
                        } catch (Throwable $crawlErr) {
                            Log::warning('Fallback CrawlCompetitorJob skipped for failed competitor URL', [
                                'url' => $job->url ?? null,
                                'error' => $crawlErr->getMessage(),
                            ]);
                        }
                    }
                    $pipeline->complete($article->fresh(), 'competitor_crawl', 'Đã thu thập các nguồn đối thủ khả dụng.');
                    GenerateOutlineJob::dispatch($keywordId, $articleId)->onQueue('ai-writing');
                }
            } else {
                $this->recordDegradedSerpWarning($article, $pipeline, 'Không tìm thấy URL kết quả SERP nào để đối chiếu.');
                GenerateOutlineJob::dispatch($keywordId, $articleId)->onQueue('ai-writing');
            }
        } finally {
            BelongsToTenant::setExecutionContext(null);
            BelongsToWorkspace::setExecutionContext(null);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error("SerpResearchJob permanently failed for keyword #{$this->keyword->id}: ".$exception->getMessage());
        $this->keyword->update(['status' => KeywordStatus::FAILED]);

        if ($this->articleId && ($article = Article::find($this->articleId))) {
            app(\App\Services\Bulk\BulkGenerationService::class)->markItemFailed($article, $exception->getMessage());
        }

        $task = Task::where('keyword_id', $this->keyword->id)
            ->where('status', '!=', TaskStatus::CANCELLED)
            ->latest('id')
            ->first();

        if ($task) {
            app(TaskService::class)->failTask($task, $exception->getMessage());
        }
    }

    protected function recordDegradedSerpWarning(Article $article, ArticlePipelineService $pipeline, string $reason): void
    {
        $warning = 'Thiếu dữ liệu SERP/đối thủ (không dùng dữ liệu giả): '.$reason;
        $pipeline->complete($article->fresh(), 'serp_research', 'Cảnh báo: '.$warning);

        $fresh = $article->fresh();
        $status = (array) ($fresh->pipeline_status ?? []);
        $status['degraded_no_serp'] = true;
        $warnings = (array) ($status['warnings'] ?? []);
        $warnings[] = $warning;
        $status['warnings'] = array_values(array_unique($warnings));

        $fresh->forceFill([
            'pipeline_status' => $status,
            'review_notes' => trim(($fresh->review_notes ? $fresh->review_notes."\n" : '').'[Cảnh báo SERP] '.$warning),
        ])->save();
    }
}
