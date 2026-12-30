<?php

namespace Tests\Feature;

use App\Agents\QAValidationAgent;
use App\DTOs\AgentResultDTO;
use App\Enums\AgentType;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\MediaAssetStatus;
use App\Enums\MediaSourceType;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\AI\QAValidationJob;
use App\Models\AIPromptVersion;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\AI\PromptBuilderService;
use App\Services\Article\ArticlePipelineService;
use App\Services\Article\ContentStrategyService;
use App\Services\SEO\ArticleQualityReportService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\AIPromptSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class ContentQualityAndPromptsAuditTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected Website $website;

    protected BrandKnowledgeBase $brand;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();

        $this->tenant = Tenant::create([
            'name' => 'Audit Tenant',
            'slug' => 'audit-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'audit@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Audit Workspace',
            'slug' => 'audit-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa Audit',
            'domain' => 'nhakhoaaudit.vn',
            'url' => 'https://nhakhoaaudit.vn',
            'default_language' => 'vi',
            'niche' => 'Nha khoa thẩm mỹ',
        ]);

        $this->brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Nha Khoa Audit',
            'industry_key' => 'healthcare',
            'is_default' => true,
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

    // -------------------------------------------------------------------------
    // 1. Internal link: select thêm keyword_id, loại chính bài đang viết, đếm link trong HTML
    // -------------------------------------------------------------------------

    public function test_internal_link_opportunities_exclude_current_article_by_keyword_id(): void
    {
        $currentKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ giá bao nhiêu',
            'status' => KeywordStatus::PROCESSING,
        ]);

        $otherKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'dán sứ veneer là gì',
            'status' => KeywordStatus::COMPLETED,
        ]);

        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $currentKw->id,
            'user_id' => $this->user->id,
            'title' => 'Bài hiện tại đang viết',
            'slug' => 'boc-rang-su-gia-bao-nhieu',
            'focus_keyword' => 'bọc răng sứ giá bao nhiêu',
            'status' => ArticleStatus::DRAFT,
        ]);

        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $otherKw->id,
            'user_id' => $this->user->id,
            'title' => 'Dán sứ Veneer là gì',
            'slug' => 'dan-su-veneer-la-gi',
            'focus_keyword' => 'dán sứ veneer là gì',
            'status' => ArticleStatus::PUBLISHED,
        ]);

        $analysis = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $currentKw, []);
        $opps = $analysis['step_4_content_strategy']['internal_link_opportunities'] ?? [];
        $urls = array_column($opps, 'url');

        $this->assertNotContains('https://nhakhoaaudit.vn/boc-rang-su-gia-bao-nhieu', $urls);
        $this->assertContains('https://nhakhoaaudit.vn/dan-su-veneer-la-gi', $urls);
    }

    public function test_quality_report_counts_internal_links_already_in_html(): void
    {
        config(['quality.min_internal_links' => 2]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'chăm sóc răng sứ',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách chăm sóc răng sứ đúng chuẩn',
            'slug' => 'cach-cham-soc-rang-su',
            'focus_keyword' => 'chăm sóc răng sứ',
            'internal_links' => [],
            'content' => '<h2>Chăm sóc răng sứ</h2><p>Xem thêm <a href="https://nhakhoaaudit.vn/bang-gia">bảng giá</a> và <a href="/quy-trinh-boc-su">quy trình</a>. Ngoài ra có link ngoài <a href="https://who.int/oral">WHO</a>.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);

        $report = app(ArticleQualityReportService::class)->generate($article);
        $internalCheck = collect($report->checks)->firstWhere('key', 'internal_links_count_ok');

        $this->assertNotNull($internalCheck);
        $this->assertTrue($internalCheck['passed']);
    }

    // -------------------------------------------------------------------------
    // 2. featured_image_exists & images_have_alt kiểm tra ảnh thật, chưa tải -> "pending"
    // -------------------------------------------------------------------------

    public function test_quality_report_checks_real_images_and_marks_pending_when_not_downloaded(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'niềng răng trong suốt',
            'status' => KeywordStatus::COMPLETED,
        ]);

        // Case A: ảnh đang pending tải, chưa có featured_image_url thật
        $pendingArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Niềng răng trong suốt',
            'slug' => 'nieng-rang-trong-suot',
            'content' => '<h2>Niềng răng</h2><p>Nội dung bài viết.</p>',
            'featured_image_url' => null,
            'status' => ArticleStatus::REVIEW,
        ]);

        MediaAsset::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'article_id' => $pendingArticle->id,
            'source_type' => MediaSourceType::AI_GENERATED,
            'status' => MediaAssetStatus::PENDING,
            'metadata' => ['role' => 'featured'],
        ]);

        $pendingReport = app(ArticleQualityReportService::class)->generate($pendingArticle);
        $featPending = collect($pendingReport->checks)->firstWhere('key', 'featured_image_exists');
        $altPending = collect($pendingReport->checks)->firstWhere('key', 'images_have_alt');

        $this->assertFalse($featPending['passed']);
        $this->assertEquals('pending', $featPending['status'] ?? null);
        $this->assertFalse($altPending['passed']);
        $this->assertEquals('pending', $altPending['status'] ?? null);

        // Case B: có ảnh thật trong HTML nhưng thiếu alt
        $missingAltArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Niềng răng thiếu alt',
            'slug' => 'nieng-rang-thieu-alt',
            'content' => '<h2>Niềng răng</h2><p><img src="https://nhakhoaaudit.vn/img1.webp" /></p>',
            'featured_image_url' => 'https://nhakhoaaudit.vn/featured.webp',
            'status' => ArticleStatus::REVIEW,
        ]);

        $missingAltReport = app(ArticleQualityReportService::class)->generate($missingAltArticle);
        $featOk = collect($missingAltReport->checks)->firstWhere('key', 'featured_image_exists');
        $altFail = collect($missingAltReport->checks)->firstWhere('key', 'images_have_alt');

        $this->assertTrue($featOk['passed']);
        $this->assertEquals('passed', $featOk['status'] ?? null);
        $this->assertFalse($altFail['passed']);
        $this->assertEquals('failed', $altFail['status'] ?? null);
    }

    // -------------------------------------------------------------------------
    // 3. core_problem không được lấy từ sensitive_claims_to_control
    // -------------------------------------------------------------------------

    public function test_core_problem_does_not_use_sensitive_claims_to_control(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ thẩm mỹ',
            'status' => KeywordStatus::PENDING,
        ]);

        $analysis = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $kw, []);
        $coreProblem = (string) ($analysis['step_3_audience_analysis']['core_problem'] ?? '');
        $sensitiveClaims = (array) ($analysis['step_1_business_context']['industry_profile']['sensitive_claims_to_control'] ?? []);

        $this->assertNotEmpty($coreProblem);
        foreach ($sensitiveClaims as $claim) {
            $this->assertNotEquals($claim, $coreProblem);
            $this->assertStringNotContainsString($claim, $coreProblem);
        }
    }

    // -------------------------------------------------------------------------
    // 4. Long-tail không lặp "uy tín"
    // -------------------------------------------------------------------------

    public function test_long_tail_keywords_do_not_repeat_uy_tin(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top nha khoa uy tín quận 1',
            'search_intent' => 'commercial',
            'status' => KeywordStatus::PENDING,
        ]);

        $analysis = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $kw, []);
        $longTails = (array) ($analysis['step_2_keyword_analysis']['long_tail_keywords'] ?? []);

        $this->assertNotEmpty($longTails);
        foreach ($longTails as $lt) {
            $count = preg_match_all('/uy tín/iu', (string) $lt);
            $this->assertLessThanOrEqual(1, $count, "Long-tail '{$lt}' lặp từ 'uy tín'");
        }
    }

    // -------------------------------------------------------------------------
    // 5. target_word_count: người dùng nhập > keyword > mặc định
    // -------------------------------------------------------------------------

    public function test_target_word_count_priority_user_then_keyword_then_default(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'tẩy trắng răng bao nhiêu tiền',
            'target_word_count' => 1500,
            'status' => KeywordStatus::PENDING,
        ]);

        $service = app(ContentStrategyService::class);

        // 1) Người dùng nhập > keyword
        $analysisUser = $service->analyzeBeforeWriting($this->website, $kw, ['target_word_count' => 2400]);
        $this->assertEquals(2400, $analysisUser['step_4_content_strategy']['target_word_count']);

        // 2) Không nhập từ user -> dùng keyword
        $analysisKeyword = $service->analyzeBeforeWriting($this->website, $kw, []);
        $this->assertEquals(1500, $analysisKeyword['step_4_content_strategy']['target_word_count']);

        // 3) Không có cả 2 -> dùng mặc định
        $kwNoTarget = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'chăm sóc nướu răng',
            'target_word_count' => null,
            'status' => KeywordStatus::PENDING,
        ]);
        $analysisDefault = $service->analyzeBeforeWriting($this->website, $kwNoTarget, []);
        $this->assertGreaterThan(0, $analysisDefault['step_4_content_strategy']['target_word_count']);
    }

    // -------------------------------------------------------------------------
    // 6. $keyword->search_intent được đọc đúng thay vì $keyword->intent
    // -------------------------------------------------------------------------

    public function test_content_strategy_reads_keyword_search_intent(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'răng sứ zirconia',
            'search_intent' => 'transactional',
            'status' => KeywordStatus::PENDING,
        ]);

        $analysis = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $kw, []);
        $this->assertEquals('transactional', $analysis['step_2_keyword_analysis']['primary_search_intent']);
    }

    // -------------------------------------------------------------------------
    // 7. Prompt v1.1.0 trong ai_prompt_versions: brief_notes, must_include_points, avoid_topics & related_posts
    // -------------------------------------------------------------------------

    public function test_prompt_v11_in_ai_prompt_versions_renders_brief_fields_and_related_posts(): void
    {
        $this->seed(AIPromptSeeder::class);
        Cache::flush();

        $writingV11 = AIPromptVersion::where('agent_type', AgentType::WRITING->value)
            ->where('version', '1.1.0')
            ->where('is_active', true)
            ->first();
        $this->assertNotNull($writingV11, 'Phải có version 1.1.0 active cho writing trong ai_prompt_versions');

        $linkingV11 = AIPromptVersion::where('agent_type', AgentType::INTERNAL_LINKING->value)
            ->where('version', '1.1.0')
            ->where('is_active', true)
            ->first();
        $this->assertNotNull($linkingV11, 'Phải có version 1.1.0 active cho internal_linking trong ai_prompt_versions');

        $builder = app(PromptBuilderService::class);

        $writingBuilt = $builder->build(AgentType::WRITING, [
            'keyword' => 'bọc răng sứ',
            'outline_json' => '{"h1":"Bọc răng sứ"}',
            'semantic_keywords' => 'răng toàn sứ',
            'entities' => 'Emax',
            'faqs_to_answer' => '[]',
            'target_word_count' => 1600,
            'brief_notes' => 'Nhấn mạnh quy trình vô trùng chuẩn Bộ Y tế',
            'must_include_points' => "- So sánh Emax và Cercon\n- Thời gian bảo hành",
            'avoid_topics' => '- Không cam kết 100% không đau',
        ], $this->tenant->id);

        $this->assertTrue(version_compare((string) $writingBuilt['version'], '1.1.0', '>='), 'Writing prompt mặc định phải từ v1.1.0 trở lên');
        $this->assertStringContainsString('Nhấn mạnh quy trình vô trùng chuẩn Bộ Y tế', $writingBuilt['user_prompt']);
        $this->assertStringContainsString('So sánh Emax và Cercon', $writingBuilt['user_prompt']);
        $this->assertStringContainsString('Không cam kết 100% không đau', $writingBuilt['user_prompt']);

        $linkingBuilt = $builder->build(AgentType::INTERNAL_LINKING, [
            'article_content' => '<p>Bài viết mẫu</p>',
            'related_posts' => '[{"title":"Bảng giá","url":"https://nhakhoaaudit.vn/bang-gia"}]',
        ], $this->tenant->id);

        $this->assertEquals('1.1.0', $linkingBuilt['version']);
        $this->assertStringContainsString('https://nhakhoaaudit.vn/bang-gia', $linkingBuilt['user_prompt']);
        $this->assertStringNotContainsString('{{urls}}', $linkingBuilt['user_prompt']);
        $this->assertStringNotContainsString('{{related_posts}}', $linkingBuilt['user_prompt']);
    }

    // -------------------------------------------------------------------------
    // 8. Lưu ai_qa_report vào database
    // -------------------------------------------------------------------------

    public function test_qa_validation_job_saves_ai_qa_report_to_database(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'dán sứ veneer',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Dán sứ Veneer chuẩn y khoa',
            'slug' => 'dan-su-veneer-chuan-y-khoa',
            'content' => '<h2>Dán sứ Veneer là gì</h2><p>Nội dung chi tiết.</p>',
            'status' => ArticleStatus::REVIEW,
            'seo_score' => 85,
        ]);

        $qaPayload = [
            'summary' => 'Bài viết đầy đủ, mạch lạc, đúng chuẩn E-E-A-T.',
            'issues' => [],
            'criteria_scores' => ['eeat' => 10, 'structure' => 10],
        ];

        $mockAgent = Mockery::mock(QAValidationAgent::class);
        $mockAgent->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::QA_VALIDATION,
            data: ['score' => 96, 'passed' => true, 'qa_report' => $qaPayload],
            tokens: 250
        ));

        (new QAValidationJob($article->id))->handle(
            $mockAgent,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $fresh = $article->fresh();
        $this->assertIsArray($fresh->ai_qa_report);
        $this->assertEquals(96, $fresh->ai_qa_report['score'] ?? null);
        $this->assertTrue($fresh->ai_qa_report['passed'] ?? false);
        $this->assertEquals('Bài viết đầy đủ, mạch lạc, đúng chuẩn E-E-A-T.', $fresh->ai_qa_report['qa_report']['summary'] ?? null);
    }
}
