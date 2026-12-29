<?php

namespace Tests\Feature;

use App\Agents\InternalLinkingAgent;
use App\Agents\QAValidationAgent;
use App\Agents\SEOOptimizationAgent;
use App\DTOs\AgentResultDTO;
use App\Enums\AgentType;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Events\ArticleGenerated;
use App\Jobs\AI\GenerateSeoMetadataJob;
use App\Jobs\AI\OptimizeInternalLinksJob;
use App\Jobs\AI\QAValidationJob;
use App\Jobs\Media\GenerateArticleImagesJob;
use App\Models\Article;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WordPressSite;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Article\ArticleMutationService;
use App\Services\Article\ArticlePipelineService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Media\GeminiImageGenerationService;
use App\Services\SEO\ArticleQualityReportService;
use App\Services\SEO\InternalLinkingService;
use App\Services\SEO\SEOAutoFixService;
use App\Services\SEO\SEOScoreService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class Stage1PipelineReliabilityAndCostTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected WordPressSite $wpSite;

    protected Website $website;

    protected Keyword $keyword;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();

        $this->tenant = Tenant::create([
            'name' => 'Stage1 Tenant',
            'slug' => 'stage1-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'stage1@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Stage1 Workspace',
            'slug' => 'stage1-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $this->wpSite = WordPressSite::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Stage1 WP',
            'url' => 'https://example-tech.vn',
            'api_url' => 'https://example-tech.vn/wp-json',
            'username' => 'admin',
            'app_password' => 'secret',
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'wordpress_site_id' => $this->wpSite->id,
            'name' => 'Tech Blog VN',
            'domain' => 'example-tech.vn',
            'url' => 'https://example-tech.vn',
            'default_language' => 'vi',
            'niche' => 'Công nghệ phần mềm',
        ]);

        $this->keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'kiến trúc microservices',
            'status' => KeywordStatus::PROCESSING,
        ]);
    }

    protected function tearDown(): void
    {
        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();
        parent::tearDown();
    }

    protected function createDraftArticle(array $overrides = []): Article
    {
        return Article::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $this->wpSite->id,
            'keyword_id' => $this->keyword->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng dẫn kiến trúc microservices từ cơ bản',
            'slug' => 'kien-truc-microservices',
            'focus_keyword' => 'kiến trúc microservices',
            'content' => '<h2>Tổng quan kiến trúc microservices</h2><p>Kiến trúc microservices giúp tách hệ thống thành các dịch vụ độc lập.</p><h2>Lợi ích thực tế</h2><p>Dễ mở rộng và triển khai từng phần.</p>',
            'word_count' => 900,
            'status' => ArticleStatus::DRAFT,
        ], $overrides));
    }

    public function test_sequential_internal_links_and_image_assembly_preserves_both_without_race_overwrite(): void
    {
        Queue::fake([GenerateArticleImagesJob::class, GenerateSeoMetadataJob::class]);

        $article = $this->createDraftArticle();

        // 1. OptimizeInternalLinksJob chèn link nội bộ và đẩy sang GenerateArticleImagesJob(continuePipeline: true)
        $mockLinkService = Mockery::mock(InternalLinkingService::class);
        $mockLinkService->shouldReceive('fetchRelatedPosts')->once()->andReturn([
            ['id' => 10, 'title' => 'Docker cơ bản', 'link' => 'https://example-tech.vn/docker-co-ban'],
        ]);

        $linkedHtml = '<h2>Tổng quan kiến trúc microservices</h2><p>Kiến trúc microservices kết hợp <a href="https://example-tech.vn/docker-co-ban">Docker cơ bản</a> giúp triển khai linh hoạt.</p><h2>Lợi ích thực tế</h2><p>Dễ mở rộng và triển khai từng phần.</p>';
        $mockLinkAgent = Mockery::mock(InternalLinkingAgent::class);
        $mockLinkAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::INTERNAL_LINKING,
            data: [
                'content' => $linkedHtml,
                'links_added' => [['url' => 'https://example-tech.vn/docker-co-ban', 'anchor_text' => 'Docker cơ bản']],
                'ai_cost_usd' => 0.002,
            ],
            tokens: 450
        ));

        (new OptimizeInternalLinksJob($article->id, continueToImages: true))->handle($mockLinkAgent, $mockLinkService);

        Queue::assertPushed(GenerateArticleImagesJob::class, fn ($job) => $job->articleId === $article->id && $job->continuePipeline === true);
        $this->assertStringContainsString('https://example-tech.vn/docker-co-ban', $article->fresh()->content);

        // 2. GenerateArticleImagesJob tạo MediaAsset (không sửa content trực tiếp) rồi assemble nguyên tử và đẩy sang GenerateSeoMetadataJob
        $mockImageService = Mockery::mock(GeminiImageGenerationService::class);
        $mockImageService->shouldReceive('ensureInlineImages')
            ->once()
            ->withArgs(fn (Article $a, bool $attach) => $a->id === $article->id && $attach === false)
            ->andReturnUsing(function (Article $a) {
                MediaAsset::create([
                    'tenant_id' => $a->tenant_id,
                    'workspace_id' => $a->workspace_id,
                    'article_id' => $a->id,
                    'source_type' => 'ai_generated',
                    'source_url' => 'https://example-tech.vn/storage/microservices-diagram.webp',
                    'local_path' => 'articles/microservices-diagram.webp',
                    'alt_text' => 'Sơ đồ kiến trúc microservices',
                    'caption' => 'Mô hình triển khai microservices',
                    'status' => 'downloaded',
                    'metadata' => ['role' => 'inline', 'target_h2_index' => 0],
                ]);

                return 1;
            });

        (new GenerateArticleImagesJob($article->id, continuePipeline: true))->handle(
            $mockImageService,
            app(ArticlePipelineService::class)
        );

        Queue::assertPushed(GenerateSeoMetadataJob::class, fn ($job) => $job->articleId === $article->id);

        $finalContent = (string) $article->fresh()->content;
        $this->assertStringContainsString('https://example-tech.vn/docker-co-ban', $finalContent, 'Internal link không được bị job ảnh ghi đè mất');
        $this->assertStringContainsString('microservices-diagram.webp', $finalContent, 'Ảnh minh họa phải được chèn nguyên tử vào HTML');
    }

    public function test_internal_link_or_image_job_failure_continues_pipeline_with_warning(): void
    {
        Queue::fake([GenerateArticleImagesJob::class, GenerateSeoMetadataJob::class]);

        $article = $this->createDraftArticle();

        // Lỗi ở OptimizeInternalLinksJob -> vẫn đi tiếp sang GenerateArticleImagesJob kèm cảnh báo
        $failingLinkService = Mockery::mock(InternalLinkingService::class);
        $failingLinkService->shouldReceive('fetchRelatedPosts')->once()->andThrow(new \RuntimeException('WP API timeout'));
        $unusedAgent = Mockery::mock(InternalLinkingAgent::class);

        (new OptimizeInternalLinksJob($article->id, continueToImages: true))->handle($unusedAgent, $failingLinkService);

        $fresh1 = $article->fresh();
        $this->assertTrue((bool) data_get($fresh1->pipeline_status, 'internal_links_degraded'));
        $this->assertNotEmpty(data_get($fresh1->pipeline_status, 'warnings', []));
        Queue::assertPushed(GenerateArticleImagesJob::class, fn ($job) => $job->articleId === $article->id && $job->continuePipeline === true);

        // Lỗi ở GenerateArticleImagesJob -> vẫn đi tiếp sang GenerateSeoMetadataJob kèm cảnh báo
        $failingImageService = Mockery::mock(GeminiImageGenerationService::class);
        $failingImageService->shouldReceive('ensureInlineImages')->once()->andThrow(new \RuntimeException('Gemini quota 429'));

        (new GenerateArticleImagesJob($article->id, continuePipeline: true))->handle(
            $failingImageService,
            app(ArticlePipelineService::class)
        );

        $fresh2 = $article->fresh();
        $this->assertTrue((bool) data_get($fresh2->pipeline_status, 'media_degraded'));
        $this->assertGreaterThanOrEqual(2, count(data_get($fresh2->pipeline_status, 'warnings', [])));
        Queue::assertPushed(GenerateSeoMetadataJob::class, fn ($job) => $job->articleId === $article->id);
    }

    public function test_qa_and_autofix_run_before_review_status_and_rescore_after_autofix(): void
    {
        Queue::fake([QAValidationJob::class]);
        Event::fake([ArticleGenerated::class]);

        $article = $this->createDraftArticle();

        // Bước 1: GenerateSeoMetadataJob phải GIỮ nguyên status DRAFT và đẩy sang QAValidationJob
        $mockSeoAgent = Mockery::mock(SEOOptimizationAgent::class);
        $mockSeoAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::SEO_OPTIMIZATION,
            data: [
                'seo_title' => 'Kiến trúc microservices là gì? Hướng dẫn chi tiết',
                'seo_description' => 'Tìm hiểu kiến trúc microservices từ cơ bản đến thực chiến giúp hệ thống dễ mở rộng và vận hành ổn định.',
                'faqs' => [['question' => 'Microservices là gì?', 'answer' => 'Là kiến trúc tách nhỏ dịch vụ.']],
                'ai_cost_usd' => 0.004,
            ],
            tokens: 600
        ));

        (new GenerateSeoMetadataJob($article->id))->handle(
            $mockSeoAgent,
            app(SEOScoreService::class),
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $afterSeo = $article->fresh();
        $this->assertEquals(ArticleStatus::DRAFT, $afterSeo->status, 'Bài viết PHẢI giữ ở DRAFT trước khi QA & Auto-Fix chạy');
        Event::assertNotDispatched(ArticleGenerated::class);
        Queue::assertPushed(QAValidationJob::class, fn ($job) => $job->articleId === $article->id);

        // Bước 2: QAValidationJob chạy QA (82 điểm) -> chạy Auto-Fix -> chấm lại QA (94 điểm) -> mới chuyển REVIEW và bắn ArticleGenerated
        $mockAutoFix = Mockery::mock(SEOAutoFixService::class);
        $mockAutoFix->shouldReceive('autoFix')->once()->andReturnUsing(fn (Article $a) => $a);
        $this->app->instance(SEOAutoFixService::class, $mockAutoFix);

        $mockQaAgent = Mockery::mock(QAValidationAgent::class);
        $mockQaAgent->shouldReceive('execute')->twice()->andReturn(
            AgentResultDTO::success(
                agent: AgentType::QA_VALIDATION,
                data: ['score' => 82, 'passed' => false, 'qa_report' => ['checks' => []], 'ai_cost_usd' => 0.005],
                tokens: 500
            ),
            AgentResultDTO::success(
                agent: AgentType::QA_VALIDATION,
                data: ['score' => 94, 'passed' => true, 'qa_report' => ['checks' => []], 'ai_cost_usd' => 0.005],
                tokens: 520
            )
        );

        (new QAValidationJob($article->id))->handle(
            $mockQaAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $afterQa = $article->fresh();
        $this->assertEquals(ArticleStatus::REVIEW, $afterQa->status, 'Bài viết phải chuyển sang REVIEW sau khi QA & Auto-Fix hoàn tất');
        $this->assertNotEmpty($afterQa->review_token);
        $this->assertEquals(82, data_get($afterQa->ai_qa_report, 'before_autofix_score'));
        $this->assertEquals(94, data_get($afterQa->ai_qa_report, 'after_autofix_score'));
        $this->assertEquals(94, data_get($afterQa->ai_qa_report, 'score'));
        Event::assertDispatched(ArticleGenerated::class);
    }

    public function test_cost_guard_records_step_costs_and_skips_autofix_when_cost_cap_exceeded(): void
    {
        config(['ai_costs.max_cost_per_article_usd' => 0.15]);

        $article = $this->createDraftArticle([
            'ai_cost_usd' => 0.14,
            'ai_tokens_used' => 10000,
        ]);

        // Ghi nhận thêm 0.02 USD -> vượt trần 0.15 USD
        $summary = app(ArticleCostGuardService::class)->recordStepCost(
            articleId: $article->id,
            step: 'writing',
            tokens: 2000,
            costUsd: 0.02,
            provider: 'anthropic',
            model: 'claude-sonnet-4-6'
        );

        $this->assertTrue($summary['over_budget']);
        $fresh = $article->fresh();
        $this->assertTrue((bool) data_get($fresh->pipeline_status, 'cost_cap_exceeded'));
        $this->assertCount(1, data_get($fresh->pipeline_status, 'step_costs', []));

        // Khi đã vượt trần, QAValidationJob PHẢI bỏ qua Auto-Fix để không đội chi phí
        $mockAutoFix = Mockery::mock(SEOAutoFixService::class);
        $mockAutoFix->shouldNotReceive('autoFix');
        $this->app->instance(SEOAutoFixService::class, $mockAutoFix);

        $mockQaAgent = Mockery::mock(QAValidationAgent::class);
        $mockQaAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::QA_VALIDATION,
            data: ['score' => 78, 'passed' => false, 'qa_report' => ['checks' => []], 'ai_cost_usd' => 0.005],
            tokens: 400
        ));

        (new QAValidationJob($article->id))->handle(
            $mockQaAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $afterQa = $article->fresh();
        $this->assertTrue((bool) data_get($afterQa->pipeline_status, 'autofix_skipped_budget'));
        $this->assertEquals(ArticleStatus::REVIEW, $afterQa->status);
    }

    public function test_qa_degraded_article_cannot_be_auto_approved_or_auto_published(): void
    {
        Queue::fake([\App\Jobs\Publishing\PublishToWordPressJob::class]);

        \App\Models\WebsiteAutomationRule::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'autopilot_mode' => 'full_auto',
            'publish_schedule_hours' => [now('Asia/Ho_Chi_Minh')->format('H:i')],
            'publish_days_of_week' => [1, 2, 3, 4, 5, 6, 7],
            'min_qa_score_for_auto_publish' => 85,
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $article = $this->createDraftArticle([
            'seo_score' => 95,
            'scheduled_publish_at' => now()->subMinute(),
        ]);

        // QA Agent lỗi -> bài bị đánh dấu qa_degraded, chuyển sang REVIEW (KHÔNG tự duyệt APPROVED)
        $failingQaAgent = Mockery::mock(QAValidationAgent::class);
        $failingQaAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::failure(
            agent: AgentType::QA_VALIDATION,
            error: 'AI QA timeout'
        ));

        (new QAValidationJob($article->id))->handle(
            $failingQaAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $fresh = $article->fresh();
        $this->assertTrue((bool) data_get($fresh->pipeline_status, 'qa_degraded'));
        $this->assertEquals(ArticleStatus::REVIEW, $fresh->status, 'Bài bị qa_degraded không được tự duyệt APPROVED');

        // Autopilot publish cũng PHẢI bỏ qua bài bị qa_degraded
        \Illuminate\Support\Facades\Artisan::call('seo:process-autopilot-publish', ['--website' => $this->website->id]);

        Queue::assertNotPushed(\App\Jobs\Publishing\PublishToWordPressJob::class);
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_cost_guard_tracks_serp_outline_and_claim_extraction_steps(): void
    {
        $article = $this->createDraftArticle();
        $costGuard = app(ArticleCostGuardService::class);

        $costGuard->recordStepCost($article->id, 'serp_research', 0, 0.001, 'serper', 'serper_search');
        $costGuard->recordStepCost($article->id, 'outline', 1200, 0.003, 'openai', 'gpt-4.1-mini');
        $costGuard->recordStepCost($article->id, 'claim_extraction', 800, 0.002, 'openai', 'gpt-4.1-mini');

        $fresh = $article->fresh();
        $steps = collect(data_get($fresh->pipeline_status, 'step_costs', []))->pluck('step')->all();

        $this->assertContains('serp_research', $steps);
        $this->assertContains('outline', $steps);
        $this->assertContains('claim_extraction', $steps);
        $this->assertEquals(2000, $fresh->ai_tokens_used);
        $this->assertEqualsWithDelta(0.006, (float) $fresh->ai_cost_usd, 0.0001);
    }
}
