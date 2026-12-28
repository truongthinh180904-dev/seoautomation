<?php

namespace Tests\Feature;

use App\Enums\AgentType;
use App\Enums\AIProvider;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Models\BrandKnowledgeBase;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\AI\FactSheetExtractorService;
use App\Services\AI\WorkspaceAIConfigService;
use App\Services\Brand\StyleProfileExtractorService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HybridAIAndBrandAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Workspace $workspace;

    protected Website $website;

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
            'name' => 'Aura Hybrid Tenant',
            'slug' => 'aura-hybrid-tenant',
        ]);

        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Aura Hybrid Workspace',
            'slug' => 'aura-hybrid-ws',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $this->user->forceFill(['default_workspace_id' => $this->workspace->id])->save();

        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa Smile Luxury',
            'domain' => 'smileluxury.vn',
            'url' => 'https://smileluxury.vn',
            'status' => 'active',
        ]);
    }

    public function test_workspace_ai_provider_settings_encrypts_keys_and_masks_response(): void
    {
        $response = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->putJson('/api/v1/settings/ai-providers', [
                'openai_api_key' => 'sk-proj-testsecret1234567890abcd',
                'gemini_api_key' => 'AIzaSyTestGeminiSecretKey98765',
                'hybrid_routing_enabled' => true,
                'writing_quality_tier' => 'standard',
                'openai_writing_model' => 'gpt-4.1-mini',
                'openai_premium_model' => 'gpt-4.1',
                'gemini_utility_model' => 'gemini-2.5-flash',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.hybrid_routing_enabled', true)
            ->assertJsonPath('data.writing_quality_tier', 'standard')
            ->assertJsonPath('data.providers.openai.configured', true)
            ->assertJsonPath('data.providers.openai.source', 'workspace')
            ->assertJsonPath('data.providers.openai.masked_key', 'sk-pro...abcd')
            ->assertJsonPath('data.providers.gemini.configured', true)
            ->assertJsonPath('data.providers.gemini.source', 'workspace');

        // Plaintext key must never appear in API response
        $this->assertStringNotContainsString('testsecret1234567890', $response->getContent());

        // Service can decrypt the stored key for runtime calls
        $configService = app(WorkspaceAIConfigService::class);
        $this->assertSame(
            'sk-proj-testsecret1234567890abcd',
            $configService->resolveApiKey('openai', $this->workspace->id)
        );
    }

    public function test_hybrid_task_routing_assigns_openai_for_writing_and_gemini_for_utility(): void
    {
        $configService = app(WorkspaceAIConfigService::class);
        $configService->updateConfig($this->workspace, [
            'hybrid_routing_enabled' => true,
            'writing_provider' => 'openai',
            'writing_quality_tier' => 'standard',
            'openai_writing_model' => 'gpt-4.1-mini',
            'openai_premium_model' => 'gpt-4.1',
            'gemini_utility_model' => 'gemini-2.5-flash',
        ]);

        $writingStandard = $configService->resolveTaskRoute(AgentType::WRITING, $this->workspace->id, 'standard');
        $this->assertSame(AIProvider::OPENAI, $writingStandard['providers'][0]);
        $this->assertSame('gpt-4.1-mini', $writingStandard['model_by_provider']['openai']);

        $writingPremium = $configService->resolveTaskRoute(AgentType::WRITING, $this->workspace->id, 'premium');
        $this->assertSame(AIProvider::OPENAI, $writingPremium['providers'][0]);
        $this->assertSame('gpt-4.1', $writingPremium['model_by_provider']['openai']);

        $outlineRoute = $configService->resolveTaskRoute(AgentType::OUTLINE, $this->workspace->id);
        $this->assertSame(AIProvider::GEMINI, $outlineRoute['providers'][0]);
        $this->assertSame('gemini-2.5-flash', $outlineRoute['model_by_provider']['gemini']);
    }

    public function test_fact_sheet_extractor_builds_grounded_anti_hallucination_block(): void
    {
        $brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Nha Khoa Smile Luxury',
            'tagline' => 'Chuyên gia phục hình răng sứ chuẩn Đức',
            'tone_of_voice' => 'professional',
            'unique_selling_points' => ['Bảo hành chính hãng 15 năm'],
            'product_catalog' => ['Bọc răng sứ Emax', 'Trồng răng Implant'],
            'is_default' => true,
        ]);

        $competitors = [
            [
                'url' => 'https://top1.example.com/boc-rang-su',
                'title' => 'Bọc răng sứ giá bao nhiêu? Quy trình 5 bước',
                'word_count' => 1850,
                'semantic_entities' => ['răng sứ Emax', 'mài cùi răng', 'bảo hành răng sứ'],
                'headings' => [['tag' => 'h2', 'text' => 'Quy trình bọc răng sứ chuẩn y khoa']],
                'summary' => 'Thời gian thực hiện từ 2 ngày đến 3 ngày với độ bền trên 15 năm.',
            ],
        ];

        $service = app(FactSheetExtractorService::class);
        $sheet = $service->buildFactSheet('bọc răng sứ', $competitors, $brand);
        $block = $service->buildPromptBlock($sheet);

        $this->assertStringContainsString('GROUNDED FACT SHEET', $block);
        $this->assertStringContainsString('Nha Khoa Smile Luxury', $block);
        $this->assertStringContainsString('răng sứ Emax', $block);
        $this->assertStringContainsString('TUYỆT ĐỐI KHÔNG tự bịa', $block);
    }

    public function test_website_brand_scanner_crawls_website_and_saves_profile(): void
    {
        Http::fake([
            'https://demo-dental.example.com' => Http::response(
                '<html><head><title>Nha Khoa Demo | Phục hình thẩm mỹ</title><meta name="description" content="Hệ thống nha khoa tiêu chuẩn châu Âu tại TP.HCM."></head><body><h1>Nha Khoa Demo</h1><h2>Trồng răng Implant không đau</h2><p>Hotline tư vấn: 0909123456. Email: care@demo-dental.example.com</p><a href="/gioi-thieu">Giới thiệu</a></body></html>',
                200
            ),
            'https://demo-dental.example.com/gioi-thieu' => Http::response(
                '<html><head><title>Giới thiệu Nha Khoa Demo</title></head><body><h1>Về chúng tôi</h1><p>Đội ngũ bác sĩ 12 năm kinh nghiệm chuyên sâu phục hình răng sứ.</p></body></html>',
                200
            ),
            'https://demo-dental.example.com/sitemap.xml' => Http::response(
                '<?xml version="1.0" encoding="UTF-8"?><urlset><url><loc>https://demo-dental.example.com/boc-rang-su</loc></url><url><loc>https://demo-dental.example.com/trong-rang-implant</loc></url></urlset>',
                200
            ),
            '*' => Http::response('', 404),
        ]);

        $response = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/brand-knowledge/scan-website', [
                'website_url' => 'https://demo-dental.example.com',
                'brand_name' => 'Nha Khoa Demo',
                'main_products_services' => 'Bọc răng sứ, Trồng răng Implant',
                'content_goal' => 'Thu hút khách hàng tại TP.HCM',
                'save_profile' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.profile_draft.brand_name', 'Nha Khoa Demo');

        $this->assertGreaterThanOrEqual(2, count($response->json('data.internal_urls')));
        $this->assertNotNull($response->json('data.brand_knowledge.id'));
    }

    public function test_style_cloning_extracts_blueprint_and_attaches_to_brand(): void
    {
        $brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Brand Style Target',
            'tone_of_voice' => 'professional',
            'is_default' => true,
        ]);

        Http::fake([
            'https://blog.example.com/bai-viet-mau' => Http::response(
                '<html><head><title>Hướng dẫn chọn răng sứ đẹp tự nhiên</title></head><body><article><h1>Hướng dẫn chọn răng sứ</h1><p>Bạn đang phân vân không biết nên chọn loại răng sứ nào bền đẹp và an toàn cho sức khỏe răng miệng? Bài viết này sẽ giúp bạn so sánh rõ ràng từng tiêu chí.</p><h2>1. Tiêu chí chọn răng sứ phù hợp?</h2><ul><li><strong>Độ bền cao:</strong> Chịu lực ăn nhai tốt trong nhiều năm.</li><li><strong>Thẩm mỹ tự nhiên:</strong> Màu sắc trong bóng như răng thật.</li></ul><table><tr><th>Loại</th><th>Độ bền</th></tr><tr><td>Emax</td><td>15 năm</td></tr></table><blockquote>Lưu ý quan trọng: Hãy thăm khám trực tiếp với bác sĩ chuyên khoa trước khi quyết định.</blockquote><p>Hy vọng chia sẻ trên giúp bạn dễ dàng lựa chọn giải pháp phù hợp nhất cho nụ cười của mình.</p></article></body></html>',
                200
            ),
            '*' => Http::response('', 404),
        ]);

        $response = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson('/api/v1/brand-knowledge/extract-style', [
                'urls' => ['https://blog.example.com/bai-viet-mau'],
                'brand_knowledge_id' => $brand->id,
                'style_name' => 'Văn phong chuyên gia thân thiện',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.style_blueprint.style_name', 'Văn phong chuyên gia thân thiện')
            ->assertJsonPath('data.samples_analyzed.0.has_tables', true)
            ->assertJsonPath('data.samples_analyzed.0.has_lists', true)
            ->assertJsonPath('data.samples_analyzed.0.has_callouts', true);

        $brand->refresh();
        $blueprint = $brand->getStyleBlueprint();
        $this->assertNotEmpty($blueprint);

        $promptBlock = app(StyleProfileExtractorService::class)->buildPromptBlock($blueprint);
        $this->assertStringContainsString('STYLE BLUEPRINT', $promptBlock);
        $this->assertStringContainsString('Văn phong chuyên gia thân thiện', $promptBlock);
    }

    public function test_claude_sonnet_workspace_configuration_and_writing_routing(): void
    {
        $response = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->putJson('/api/v1/settings/ai-providers', [
                'anthropic_api_key' => 'sk-ant-api03-testsecret9876543210wxyz',
                'writing_provider' => 'anthropic',
                'anthropic_writing_model' => 'claude-sonnet-4-20250514',
                'hybrid_routing_enabled' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.writing_provider', 'anthropic')
            ->assertJsonPath('data.anthropic_writing_model', 'claude-sonnet-4-20250514')
            ->assertJsonPath('data.providers.anthropic.configured', true)
            ->assertJsonPath('data.providers.anthropic.source', 'workspace')
            ->assertJsonPath('data.providers.anthropic.masked_key', 'sk-ant...wxyz');

        $this->assertStringNotContainsString('testsecret9876543210', $response->getContent());

        $configService = app(WorkspaceAIConfigService::class);
        $this->assertSame(
            'sk-ant-api03-testsecret9876543210wxyz',
            $configService->resolveApiKey('anthropic', $this->workspace->id)
        );

        $writingRoute = $configService->resolveTaskRoute(AgentType::WRITING, $this->workspace->id);
        $this->assertSame(AIProvider::ANTHROPIC, $writingRoute['providers'][0]);
        $this->assertSame(AIProvider::OPENAI, $writingRoute['providers'][1]);
        $this->assertSame('claude-sonnet-4-20250514', $writingRoute['model_by_provider']['anthropic']);

        $qaRoute = $configService->resolveTaskRoute(AgentType::QA_VALIDATION, $this->workspace->id);
        $this->assertSame(AIProvider::GEMINI, $qaRoute['providers'][0]);
    }

    public function test_google_seo_policy_service_enforces_people_first_and_anti_spam_standards(): void
    {
        $policy = app(\App\Services\SEO\GoogleSeoPolicyService::class);

        $writingBlock = $policy->writingPolicyBlock(1800, 1350, 2160);
        $this->assertStringContainsString('Keyword Stuffing', $writingBlock);
        $this->assertStringContainsString('Scaled Content Abuse', $writingBlock);
        $this->assertStringContainsString('ZERO HALLUCINATION', $writingBlock);
        $this->assertStringContainsString('Direct Answer', $writingBlock);

        $qaBlock = $policy->qaAuditPolicyBlock();
        $this->assertStringContainsString('Information Gain', $qaBlock);
        $this->assertStringContainsString('Human-Like Prose', $qaBlock);
        $this->assertStringContainsString('Image ALT', $qaBlock);
    }
}
