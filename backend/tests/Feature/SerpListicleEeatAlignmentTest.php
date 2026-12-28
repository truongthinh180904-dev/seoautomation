<?php

namespace Tests\Feature;

use App\Agents\SerpResearchAgent;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Exceptions\SEO\SerpApiException;
use App\Jobs\AI\GenerateOutlineJob;
use App\Jobs\SERP\SerpResearchJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\AI\FactSheetExtractorService;
use App\Services\Article\ArticlePipelineService;
use App\Services\Article\ContentStrategyService;
use App\Services\Billing\CreditLedgerService;
use App\Services\Brand\BrandKnowledgeService;
use App\Services\Cost\CostTrackingService;
use App\Services\Queue\TaskService;
use App\Services\SEO\GoogleSeoPolicyService;
use App\Services\SEO\SeoMetadataAlignmentService;
use App\Services\SEO\SerpResearchService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class SerpListicleEeatAlignmentTest extends TestCase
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

        $this->seed(PlanSeeder::class);

        $this->tenant = Tenant::create([
            'name' => 'Grounding Tenant',
            'slug' => 'grounding-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'grounding@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Grounding Workspace',
            'slug' => 'grounding-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $account = app(CreditLedgerService::class)->getOrCreateAccount($this->workspace);
        $account->update(['available_credits' => 1000]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa Minh Bạch',
            'domain' => 'nhakhoaminhbach.vn',
            'url' => 'https://nhakhoaminhbach.vn',
            'default_language' => 'vi',
            'niche' => 'Nha khoa thẩm mỹ',
        ]);

        $this->brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Nha Khoa Minh Bạch',
            'tone_of_voice' => 'Chuyên gia y khoa, tận tâm, sang trọng',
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
    // 1. Luồng tạo bài chuẩn chạy SERP trước Outline; Production không mock, chạy tiếp kèm cảnh báo
    // -------------------------------------------------------------------------

    public function test_article_generate_dispatches_serp_research_job_before_outline(): void
    {
        Queue::fake([SerpResearchJob::class, GenerateOutlineJob::class]);
        Sanctum::actingAs($this->user);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'bọc răng sứ có tốt không',
            'status' => KeywordStatus::PENDING,
        ]);

        $res = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/articles/generate', [
                'keyword_id' => $kw->id,
            ]);

        $res->assertStatus(202);
        Queue::assertPushed(SerpResearchJob::class, function (SerpResearchJob $job) use ($kw) {
            return $job->keyword->id === $kw->id && $job->articleId !== null;
        });
        Queue::assertNotPushed(GenerateOutlineJob::class);
    }

    public function test_serp_job_on_production_never_uses_mock_and_continues_with_warning(): void
    {
        Queue::fake([GenerateOutlineJob::class]);
        config(['seo.serp_api_key' => null]);

        // Giả lập môi trường production cho kiểm tra SerpResearchService
        $originalEnv = app()->environment();
        app()->detectEnvironment(fn () => 'production');

        try {
            $threw = false;
            try {
                app(SerpResearchService::class)->searchWithDetails('bọc răng sứ', $this->tenant->id, 'vi', null, $this->workspace->id, 10, true);
            } catch (SerpApiException $e) {
                $threw = true;
            }
            $this->assertTrue($threw, 'Production thiếu SERP API key phải throw SerpApiException, không dùng mock.');

            $kw = Keyword::create([
                'tenant_id' => $this->tenant->id,
                'workspace_id' => $this->workspace->id,
                'website_id' => $this->website->id,
                'user_id' => $this->user->id,
                'keyword' => 'cấy ghép implant',
                'status' => KeywordStatus::PROCESSING,
            ]);

            $article = Article::create([
                'tenant_id' => $this->tenant->id,
                'workspace_id' => $this->workspace->id,
                'website_id' => $this->website->id,
                'keyword_id' => $kw->id,
                'user_id' => $this->user->id,
                'title' => 'Bài viết: cấy ghép implant',
                'slug' => 'cay-ghep-implant',
                'status' => ArticleStatus::DRAFT,
                'pipeline_status' => [
                    'current' => 'queued',
                    'content_brief' => ['target_word_count' => 1700],
                ],
            ]);

            $failingAgent = Mockery::mock(SerpResearchAgent::class);
            $failingAgent->shouldReceive('execute')->once()->andThrow(new SerpApiException('SERP API Key is not configured.'));

            (new SerpResearchJob($kw, $article->id))->handle(
                $failingAgent,
                app(ArticlePipelineService::class),
                app(CostTrackingService::class),
                app(TaskService::class),
                app(CreditLedgerService::class)
            );

            $article->refresh();
            $this->assertTrue((bool) data_get($article->pipeline_status, 'degraded_no_serp'));
            $this->assertEquals(1700, data_get($article->pipeline_status, 'content_brief.target_word_count'));
            $this->assertNotEmpty(data_get($article->pipeline_status, 'warnings', []));
            Queue::assertPushed(GenerateOutlineJob::class, fn ($job) => $job->articleId === $article->id);
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
        }
    }

    // -------------------------------------------------------------------------
    // 2. Listicle cho từ khóa "top": chỉ dùng nguồn kiểm chứng, thiếu thì đề xuất đổi tiêu đề
    // -------------------------------------------------------------------------

    public function test_listicle_detects_top_keyword_and_suggests_title_change_when_insufficient_sources(): void
    {
        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'top 5 nha khoa uy tín quận 1',
            'search_intent' => 'commercial',
            'status' => KeywordStatus::PENDING,
        ]);

        // Case A: thiếu nguồn kiểm chứng (< 3 phòng khám có URL nguồn)
        $analysisInsufficient = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $kw, [
            'verified_entities' => [
                ['name' => 'Phòng khám A', 'source_url' => 'https://phongkhama.vn'],
            ],
        ]);

        $s4 = $analysisInsufficient['step_4_content_strategy'];
        $this->assertEquals('listicle', $s4['content_type']);
        $this->assertEquals('insufficient_verified_sources', $s4['listicle_verification_status'] ?? null);
        $this->assertNotEmpty($s4['suggested_title_alternatives'] ?? []);

        // Case B: đủ >= 3 phòng khám có nguồn kiểm chứng
        $analysisVerified = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $kw, [
            'verified_entities' => [
                ['name' => 'Phòng khám A', 'source_url' => 'https://phongkhama.vn'],
                ['name' => 'Phòng khám B', 'source_url' => 'https://phongkhamb.vn'],
                ['name' => 'Phòng khám C', 'source_url' => 'https://phongkhamc.vn'],
                ['name' => 'Phòng khám không nguồn', 'source_url' => ''], // phải bị loại
            ],
        ]);

        $s4v = $analysisVerified['step_4_content_strategy'];
        $this->assertEquals('listicle', $s4v['content_type']);
        $this->assertEquals('verified', $s4v['listicle_verification_status'] ?? null);
        $this->assertCount(3, $s4v['verified_listicle_entities'] ?? []);
    }

    // -------------------------------------------------------------------------
    // 3. Chỗ nhập giá, địa chỉ, giấy phép, bác sĩ duyệt bài trong Brand Knowledge
    // -------------------------------------------------------------------------

    public function test_brand_knowledge_stores_and_injects_pricing_address_license_and_reviewer(): void
    {
        Sanctum::actingAs($this->user);

        $res = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->putJson("/api/v1/brand-knowledge/{$this->brand->id}", [
                'website_id' => $this->website->id,
                'brand_name' => 'Nha Khoa Minh Bạch',
                'business_profile' => [
                    'address' => '123 Lê Lợi, Quận 1, TP.HCM',
                    'pricing_info' => 'Bọc răng sứ Zirconia: 3.500.000 - 4.500.000 VNĐ/răng',
                ],
                'product_catalog' => [
                    [
                        'name' => 'Bọc răng sứ Zirconia',
                        'description' => 'Toàn sứ Đức chính hãng',
                        'price_range' => '3.500.000 - 4.500.000 VNĐ/răng',
                    ],
                ],
                'eeat_credentials' => [
                    'operating_license' => 'Số 01234/HCM-GPHĐ (Sở Y tế TP.HCM)',
                    'content_reviewer' => 'BS.CKI Nguyễn Văn An',
                    'content_reviewer_credentials' => 'Chuyên khoa Răng Hàm Mặt - CCHN số 005678/HCM-CCHN',
                ],
            ]);

        $res->assertOk()
            ->assertJsonPath('data.business_profile.address', '123 Lê Lợi, Quận 1, TP.HCM')
            ->assertJsonPath('data.business_profile.pricing_info', 'Bọc răng sứ Zirconia: 3.500.000 - 4.500.000 VNĐ/răng')
            ->assertJsonPath('data.eeat_credentials.operating_license', 'Số 01234/HCM-GPHĐ (Sở Y tế TP.HCM)')
            ->assertJsonPath('data.eeat_credentials.content_reviewer', 'BS.CKI Nguyễn Văn An')
            ->assertJsonPath('data.eeat_credentials.content_reviewer_credentials', 'Chuyên khoa Răng Hàm Mặt - CCHN số 005678/HCM-CCHN');

        $promptContext = app(BrandKnowledgeService::class)->buildPromptContext($this->website, $this->brand->id);
        $this->assertStringContainsString('123 Lê Lợi, Quận 1, TP.HCM', $promptContext);
        $this->assertStringContainsString('3.500.000 - 4.500.000 VNĐ/răng', $promptContext);
        $this->assertStringContainsString('01234/HCM-GPHĐ', $promptContext);
        $this->assertStringContainsString('BS.CKI Nguyễn Văn An', $promptContext);
        $this->assertStringContainsString('005678/HCM-CCHN', $promptContext);
    }

    // -------------------------------------------------------------------------
    // 4. Title / description chỉ được hứa thứ bài thực sự có
    // -------------------------------------------------------------------------

    public function test_seo_metadata_alignment_flags_and_cleans_ungrounded_promises(): void
    {
        $service = app(SeoMetadataAlignmentService::class);

        $articleContent = '<h2>Tiêu chí chọn nha khoa an toàn</h2><p>Khi lựa chọn phòng khám nha khoa, bạn nên kiểm tra giấy phép hoạt động, quy trình vô trùng và vật liệu chính hãng.</p>';

        $result = $service->align(
            seoTitle: 'Top 10 Nha Khoa Quận 1 & Bảng Giá 2026 - Bác Sĩ Khuyên',
            seoDescription: 'Xem bảng giá chi tiết và top 10 địa chỉ nha khoa uy tín được bác sĩ khuyên dùng.',
            articleContent: $articleContent,
            keyword: 'tiêu chí chọn nha khoa quận 1'
        );

        $this->assertFalse($result['aligned']);
        $this->assertNotEmpty($result['violations']);
        $this->assertStringNotContainsStringIgnoringCase('bảng giá', $result['seo_title']);
        $this->assertStringNotContainsStringIgnoringCase('top 10', $result['seo_title']);
        $this->assertStringNotContainsStringIgnoringCase('bảng giá', $result['seo_description']);
        $this->assertStringNotContainsStringIgnoringCase('top 10', $result['seo_description']);
    }

    // -------------------------------------------------------------------------
    // 5. Gỡ chỉ dẫn mâu thuẫn trong prompt & bỏ giọng "chuyên gia" khi không có tác giả thật
    // -------------------------------------------------------------------------

    public function test_prompt_removes_contradiction_and_drops_expert_voice_without_verified_author(): void
    {
        $policy = app(GoogleSeoPolicyService::class)->writingPolicyBlock(1500, 1275, 1725, false);

        $this->assertStringNotContainsString('như một chuyên gia đầu ngành', $policy);
        $this->assertStringContainsString('biên tập', mb_strtolower($policy));

        // Brand có tone "Chuyên gia y khoa" nhưng eeat_credentials.expert_team & content_reviewer RỖNG
        $brandContext = app(BrandKnowledgeService::class)->buildPromptContext($this->website, $this->brand->id);
        $this->assertStringNotContainsString('Tone of Voice: Chuyên gia y khoa', $brandContext);
        $this->assertStringContainsString('khách quan', mb_strtolower($brandContext));
    }

    // -------------------------------------------------------------------------
    // Bonus (yêu cầu user): FactSheet lấy tối đa 10 nguồn thông tin liên quan
    // -------------------------------------------------------------------------

    public function test_fact_sheet_supports_up_to_10_verified_sources(): void
    {
        $sources = [];
        for ($i = 1; $i <= 12; $i++) {
            $sources[] = [
                'url' => "https://source{$i}.example.vn/bai-viet",
                'title' => "Nguồn tham khảo số {$i}",
                'word_count' => 1200,
                'semantic_entities' => ["Thực thể {$i}"],
                'headings' => ["Tiêu đề {$i}"],
            ];
        }

        $sheet = app(FactSheetExtractorService::class)->buildFactSheet('nha khoa quận 1', $sources, $this->brand);
        $this->assertCount(10, $sheet['top_serp_sources']);
    }
}
