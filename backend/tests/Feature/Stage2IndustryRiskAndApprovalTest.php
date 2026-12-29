<?php

namespace Tests\Feature;

use App\Agents\QAValidationAgent;
use App\DTOs\AgentResultDTO;
use App\Enums\AgentType;
use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Jobs\AI\QAValidationJob;
use App\Jobs\SERP\SerpResearchJob;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Article\ArticlePipelineService;
use App\Services\Quality\IndustryRiskPolicyService;
use App\Services\Quality\PublishContentGateService;
use App\Services\SEO\ArticleQualityReportService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class Stage2IndustryRiskAndApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $adminUser;

    protected User $viewerUser;

    protected Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);
        app()->forgetInstance('current_tenant_id');
        app()->forgetInstance('current_workspace_id');
        Cache::flush();

        $this->seed(\Database\Seeders\PlanSeeder::class);

        $this->tenant = Tenant::create([
            'name' => 'Stage2 Tenant',
            'slug' => 'stage2-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'name' => 'Admin Reviewer',
            'email' => 'admin-s2@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->viewerUser = User::factory()->create([
            'name' => 'Read Only Viewer',
            'email' => 'viewer-s2@example.com',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::VIEWER,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->adminUser->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Stage2 Workspace',
            'slug' => 'stage2-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        $this->adminUser->update(['default_workspace_id' => $this->workspace->id]);
        $this->viewerUser->update(['default_workspace_id' => $this->workspace->id]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->adminUser->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->viewerUser->id,
            'role' => WorkspaceMemberRole::VIEWER,
            'is_active' => true,
        ]);

        $creditAccount = app(\App\Services\Billing\CreditLedgerService::class)->getOrCreateAccount($this->workspace);
        $creditAccount->update(['available_credits' => 1000]);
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

    public function test_industry_risk_matrix_forbids_auto_publish_for_high_beauty_real_estate_and_other(): void
    {
        $service = app(IndustryRiskPolicyService::class);

        foreach (['healthcare', 'legal', 'finance'] as $highIndustry) {
            $p = $service->getBasePolicy($highIndustry);
            $this->assertEquals('high', $p['risk_level'], "{$highIndustry} must be high risk");
            $this->assertFalse($p['allow_auto_publish'], "{$highIndustry} must forbid auto publish");
            $this->assertTrue($p['requires_specialist_reviewer'], "{$highIndustry} must require specialist reviewer");
        }

        foreach (['beauty', 'real_estate', 'other', '', 'unknown_niche'] as $mediumIndustry) {
            $p = $service->getBasePolicy($mediumIndustry);
            $this->assertEquals('medium', $p['risk_level'], "'{$mediumIndustry}' must default to medium risk");
            $this->assertFalse($p['allow_auto_publish'], "'{$mediumIndustry}' must forbid auto publish");
            $this->assertTrue($p['requires_human_approval'], "'{$mediumIndustry}' must require human approval");
        }

        foreach (['technology', 'ecommerce', 'travel', 'manufacturing'] as $lowIndustry) {
            $p = $service->getBasePolicy($lowIndustry);
            $this->assertEquals('low', $p['risk_level'], "{$lowIndustry} must be low risk");
            $this->assertTrue($p['allow_auto_publish'], "{$lowIndustry} allows auto publish when gates pass");
        }
    }

    public function test_website_override_can_only_tighten_never_loosen_industry_policy(): void
    {
        $service = app(IndustryRiskPolicyService::class);

        // Ngành beauty cố tình nới lỏng thành low + allow_auto_publish = true -> PHẢI BỊ BỎ QUA
        $beautyWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Spa Beauty Clinic',
            'domain' => 'spabeauty.vn',
            'url' => 'https://spabeauty.vn',
            'niche' => 'Thẩm mỹ viện & làm đẹp',
            'settings' => [
                'risk_policy' => [
                    'risk_level' => 'low',
                    'allow_auto_publish' => true,
                    'approval_mode' => 'auto_or_editor',
                ],
            ],
        ]);
        $beautyBrand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $beautyWebsite->id,
            'brand_name' => 'Spa Beauty Clinic',
            'industry_key' => 'beauty',
            'is_default' => true,
        ]);

        $effectiveBeauty = $service->resolveForWebsite($beautyWebsite, $beautyBrand);
        $this->assertEquals('medium', $effectiveBeauty['risk_level']);
        $this->assertFalse($effectiveBeauty['allow_auto_publish']);
        $this->assertTrue($effectiveBeauty['requires_human_approval']);

        // Ngành technology siết chặt lên high + cấm auto publish -> ĐƯỢC ÁP DỤNG
        $techWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Enterprise Security Tech',
            'domain' => 'sectech.vn',
            'url' => 'https://sectech.vn',
            'niche' => 'Phần mềm công nghệ',
            'settings' => [
                'risk_policy' => [
                    'risk_level' => 'high',
                    'allow_auto_publish' => false,
                ],
            ],
        ]);
        $techBrand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $techWebsite->id,
            'brand_name' => 'SecTech',
            'industry_key' => 'technology',
            'is_default' => true,
        ]);

        $effectiveTech = $service->resolveForWebsite($techWebsite, $techBrand);
        $this->assertEquals('high', $effectiveTech['risk_level']);
        $this->assertFalse($effectiveTech['allow_auto_publish']);
        $this->assertTrue($effectiveTech['requires_specialist_reviewer']);
    }

    public function test_beauty_and_real_estate_never_auto_approve_even_with_full_auto_and_high_qa(): void
    {
        $realEstateWebsite = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Bất Động Sản An Khang',
            'domain' => 'bdsankhang.vn',
            'url' => 'https://bdsankhang.vn',
            'niche' => 'Bất động sản nhà đất',
        ]);
        BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $realEstateWebsite->id,
            'brand_name' => 'BĐS An Khang',
            'industry_key' => 'real_estate',
            'is_default' => true,
        ]);

        WebsiteAutomationRule::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $realEstateWebsite->id,
            'autopilot_mode' => 'full_auto',
            'min_qa_score_for_auto_publish' => 85,
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $realEstateWebsite->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'kinh nghiệm mua căn hộ chung cư',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $realEstateWebsite->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->adminUser->id,
            'title' => 'Kinh nghiệm mua căn hộ chung cư an toàn pháp lý',
            'slug' => 'kinh-nghiem-mua-can-ho',
            'content' => '<h2>Kiểm tra pháp lý dự án</h2><p>Cần kiểm tra giấy phép xây dựng và sổ hồng.</p>',
            'word_count' => 950,
            'status' => ArticleStatus::DRAFT,
        ]);

        $mockQa = Mockery::mock(QAValidationAgent::class);
        $mockQa->shouldReceive('execute')->once()->andReturn(AgentResultDTO::success(
            agent: AgentType::QA_VALIDATION,
            data: ['score' => 98, 'passed' => true, 'qa_report' => ['checks' => []]],
            tokens: 200
        ));

        (new QAValidationJob($article->id))->handle(
            $mockQa,
            app(ArticleQualityReportService::class),
            app(ArticlePipelineService::class)
        );

        $fresh = $article->fresh();
        $this->assertEquals(ArticleStatus::REVIEW, $fresh->status, 'real_estate KHÔNG được tự duyệt sang APPROVED');

        // Gate cũng chặn đăng nếu chưa có duyệt tay từng bài
        $gate = app(PublishContentGateService::class)->evaluate($fresh, requireSystemApproval: true);
        $this->assertFalse($gate['passed']);
    }

    public function test_only_authorized_users_can_approve_article_and_audit_trail_is_saved(): void
    {
        $website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Văn Phòng Luật Minh Tâm',
            'domain' => 'luatminhtam.vn',
            'url' => 'https://luatminhtam.vn',
            'niche' => 'Tư vấn pháp luật doanh nghiệp',
        ]);
        BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $website->id,
            'brand_name' => 'Luật Minh Tâm',
            'industry_key' => 'legal',
            'eeat_credentials' => ['content_reviewer' => 'LS. Trần Minh Tâm'],
            'is_default' => true,
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $website->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'thủ tục thành lập công ty cổ phần',
            'status' => KeywordStatus::COMPLETED,
        ]);

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->adminUser->id,
            'title' => 'Thủ tục thành lập công ty cổ phần',
            'slug' => 'thu-tuc-thanh-lap-cong-ty-co-phan',
            'content' => '<h2>Hồ sơ cần chuẩn bị</h2><p>Theo Luật Doanh nghiệp hiện hành.</p>',
            'status' => ArticleStatus::REVIEW,
        ]);

        // 1. User VIEWER không có quyền duyệt -> 403 Forbidden
        Sanctum::actingAs($this->viewerUser);
        $viewerRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/articles/{$article->id}/approve", [
                'reviewer_name' => 'LS. Trần Minh Tâm',
            ]);
        $viewerRes->assertStatus(403);
        $this->assertNull($article->fresh()->approved_at);

        // 2. User ADMIN có quyền duyệt -> 200 OK, lưu ai duyệt & lúc nào
        Sanctum::actingAs($this->adminUser);
        $adminRes = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/articles/{$article->id}/approve", [
                'reviewer_name' => 'LS. Trần Minh Tâm',
                'review_notes' => 'Đã kiểm tra trích dẫn Luật Doanh nghiệp.',
            ]);
        $adminRes->assertOk()
            ->assertJsonPath('article.status', 'approved')
            ->assertJsonPath('article.reviewed_by', $this->adminUser->id)
            ->assertJsonPath('article.medical_reviewer_name', 'LS. Trần Minh Tâm')
            ->assertJsonPath('article.has_valid_approval', true)
            ->assertJsonPath('article.risk_policy.risk_level', 'high');

        $approved = $article->fresh();
        $this->assertEquals($this->adminUser->id, $approved->reviewed_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertNotNull($approved->medical_approved_at);
        $this->assertTrue($approved->hasValidMedicalApproval());
    }

    public function test_generate_article_accepts_and_stores_verified_entities(): void
    {
        Queue::fake([SerpResearchJob::class]);

        $website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Review Công Nghệ',
            'domain' => 'reviewtech.vn',
            'url' => 'https://reviewtech.vn',
            'niche' => 'Công nghệ phần mềm',
        ]);

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $website->id,
            'user_id' => $this->adminUser->id,
            'keyword' => 'top 3 nền tảng cloud tại việt nam',
            'status' => KeywordStatus::PENDING,
        ]);

        Sanctum::actingAs($this->adminUser);
        $res = $this->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/articles/generate', [
                'keyword_id' => $kw->id,
                'website_id' => $website->id,
                'primary_keyword' => 'top 3 nền tảng cloud tại việt nam',
                'verified_entities' => [
                    ['name' => 'Cloud A', 'source_url' => 'https://mic.gov.vn/cloud-a'],
                    ['name' => 'Cloud B', 'source_url' => 'https://mic.gov.vn/cloud-b'],
                    ['name' => 'Cloud C', 'source_url' => 'https://mic.gov.vn/cloud-c'],
                ],
            ]);

        $res->assertStatus(202);
        $articleId = $res->json('article.id');
        $article = Article::findOrFail($articleId);
        $storedEntities = data_get($article->pipeline_status, 'content_brief.verified_entities', []);

        $this->assertCount(3, $storedEntities);
        $this->assertEquals('Cloud A', $storedEntities[0]['name']);
        $this->assertEquals('https://mic.gov.vn/cloud-a', $storedEntities[0]['source_url']);
    }
}
