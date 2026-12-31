<?php

namespace Tests\Feature;

use App\DTOs\AIRequestDTO;
use App\DTOs\AIResponseDTO;
use App\Enums\AgentType;
use App\Enums\AIProvider;
use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\SerpResult;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Providers\AI\AnthropicProvider;
use App\Services\AI\AIProviderService;
use App\Services\Brand\EditorialStylePlaybookRegistry;
use App\Services\Media\GeminiImageGenerationService;
use App\Services\Memory\WorkspaceKnowledgeMemoryService;
use App\Services\Quality\ArticleFactVerificationService;
use App\Services\Quality\EditorialPolishService;
use App\Services\SEO\GoogleSeoPolicyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class EditorialQualityUpgradeFourPhasesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Workspace $workspace;

    private Website $website;

    private BrandKnowledgeBase $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->workspace = Workspace::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Editorial Upgrade WS',
            'slug' => 'editorial-upgrade-ws',
            'owner_id' => $this->user->id,
        ]);
        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'An Ninh An Thiên Long',
            'domain' => 'www.anninhanthienlong.com',
            'url' => 'https://www.anninhanthienlong.com',
            'niche' => 'Dịch vụ bảo vệ chuyên nghiệp & Giải pháp an ninh',
        ]);
        $this->brand = BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'An Ninh An Thiên Long',
            'business_model' => 'B2B',
            'industry_key' => 'other',
            'is_default' => true,
            'product_catalog' => [
                [
                    'name' => 'Bảo vệ Chung cư & Khu dân cư',
                    'price_range' => '16.500.000 đồng/tháng',
                ],
                [
                    'name' => 'Bảo vệ Nhà máy & Khu Công nghiệp (KCN)',
                ],
            ],
            'business_profile' => [
                'brand_name' => 'An Ninh An Thiên Long',
                'primary_industry' => 'Dịch vụ bảo vệ chuyên nghiệp & Giải pháp an ninh',
                'benchmark_competitor_urls' => [
                    'https://congtybaovevesi.com/bao-gia-dich-vu-bao-ve/',
                ],
                'brand_media_library' => [
                    [
                        'alt' => 'Nhân viên bảo vệ An Ninh An Thiên Long diễn tập PCCC tại khu công nghiệp',
                        'caption' => 'Đào tạo nghiệp vụ PCCC cho mục tiêu khu công nghiệp',
                        'local_path' => 'media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/img/kcn.jpg',
                    ],
                    [
                        'alt' => 'Nhân viên bảo vệ tòa nhà tại văn phòng đại diện An Ninh An Thiên Long',
                        'caption' => 'Đội ngũ bảo vệ tòa nhà chuyên nghiệp',
                        'local_path' => 'media/brand/anninhanthienlong/van-phong-dai-dien-bao-ve-toa-nha.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/img/toanha.jpg',
                    ],
                    [
                        'alt' => 'Lực lượng bảo vệ An Ninh An Thiên Long kiểm soát an ninh cổng ra vào chung cư',
                        'caption' => 'Kiểm soát an ninh cổng ra vào 24/7',
                        'local_path' => 'media/brand/anninhanthienlong/kiem-soat-ra-vao-muc-tieu.webp',
                        'source_url' => 'https://www.anninhanthienlong.com/img/cong.jpg',
                    ],
                ],
            ],
            'eeat_credentials' => [
                'content_reviewer' => 'Hồ Thịnh',
                'trusted_industry_sources' => [
                    'https://tphcm.chinhphu.vn/khung-gia-dich-vu-quan-ly-chung-cu.htm',
                ],
                'real_case_studies' => [
                    [
                        'title' => 'Tối ưu 4 chốt trực chung cư Bình Dương',
                        'service_type' => 'Bảo vệ chung cư',
                        'scenario' => 'Một khu chung cư 2 block tại Dĩ An gặp ùn tắc hầm xe giờ cao điểm 17h–19h do thiếu chốt điều phối cổng phụ.',
                        'outcome' => 'Sau khi khảo sát và bố trí lại ca trực 2 ca x 12 giờ kèm quy trình giao ca trước 15 phút, lưu lượng ra vào ổn định hoàn toàn.',
                        'verified_by' => 'Hồ Thịnh',
                    ],
                    [
                        'title' => 'Kiểm soát xuất nhập kho bãi',
                        'service_type' => 'Bảo vệ kho bãi',
                        'scenario' => 'Kho logistics cần kiểm soát xe container ra vào ban đêm.',
                        'outcome' => 'Giảm sai lệch chứng từ xuất nhập kho.',
                        'verified_by' => 'Hồ Thịnh',
                    ],
                ],
            ],
            'brand_orientation' => [
                'editorial_playbook' => EditorialStylePlaybookRegistry::PLAYBOOK_B2B_THOUGHT_LEADERSHIP,
            ],
        ]);
    }

    // =========================================================================
    // PHASE 1: Prompt v1.2.0, Editorial Style Playbooks, Prompt Caching & Thinking
    // =========================================================================

    public function test_phase_1_prompt_v120_playbooks_and_policy_blocks_are_active(): void
    {
        $writingPrompt = DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::WRITING->value)
            ->where('version', '1.2.0')
            ->first();
        $outlinePrompt = DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::OUTLINE->value)
            ->where('version', '1.2.0')
            ->first();

        $this->assertNotNull($writingPrompt);
        $this->assertTrue((bool) $writingPrompt->is_default);
        $this->assertStringContainsString('1. Viết như người thật', (string) $writingPrompt->system_prompt);
        $this->assertNotNull($outlinePrompt);
        $this->assertStringContainsString('editorial_angle', (string) $outlinePrompt->user_prompt_template);

        $registry = app(EditorialStylePlaybookRegistry::class);
        $this->assertCount(4, $registry->all());

        $playbook = $registry->resolveForBrand($this->brand, 'commercial_article');
        $this->assertSame(EditorialStylePlaybookRegistry::PLAYBOOK_B2B_THOUGHT_LEADERSHIP, $playbook['key']);
        $block = $registry->buildPromptBlock($playbook);
        $this->assertStringContainsString('EDITORIAL STYLE PLAYBOOK', $block);
        $this->assertStringContainsString('Base Resources', $block);

        $policy = app(GoogleSeoPolicyService::class)->writingPolicyBlock(1800, 1530, 2070, false);
        $this->assertStringContainsString('1 Ý – 1 VÍ DỤ', $policy);
        $this->assertStringContainsString('Điều quan trọng là', $policy);
        $this->assertStringContainsString('QUY TRÌNH TỰ RÀ SOÁT NỘI BỘ', $policy);
    }

    public function test_phase_1_anthropic_provider_sends_prompt_caching_and_extended_thinking(): void
    {
        config()->set('ai.providers.anthropic.api_key', 'test-anthropic-key');
        config()->set('ai.providers.anthropic.base_url', 'https://api.anthropic.com');
        config()->set('ai.providers.anthropic.prompt_caching', true);

        $capturedPayload = null;
        Http::fake([
            'https://api.anthropic.com/v1/messages' => function ($request) use (&$capturedPayload) {
                $capturedPayload = $request->data();

                return Http::response([
                    'model' => 'claude-sonnet-4-6',
                    'content' => [
                        ['type' => 'thinking', 'thinking' => 'Internal reasoning about editorial angle...'],
                        ['type' => 'text', 'text' => '{"title":"Bài test","content":"<p>Nội dung sạch</p>","excerpt":"Tóm tắt"}'],
                    ],
                    'usage' => [
                        'input_tokens' => 500,
                        'cache_creation_input_tokens' => 1000,
                        'cache_read_input_tokens' => 2000,
                        'output_tokens' => 400,
                    ],
                ], 200);
            },
        ]);

        $longSystem = str_repeat('Quy tắc biên tập chuẩn SEO chuyên sâu tiếng Việt. ', 60);
        $provider = new AnthropicProvider;
        $resp = $provider->complete(new AIRequestDTO(
            systemPrompt: $longSystem,
            userPrompt: 'Viết bài bảo vệ chung cư',
            model: 'claude-sonnet-4-6',
            agentType: AgentType::WRITING,
            maxTokens: 4000,
            temperature: 0.65,
            thinkingBudgetTokens: 2048,
        ));

        $this->assertIsArray($capturedPayload);
        $this->assertSame('ephemeral', $capturedPayload['system'][0]['cache_control']['type'] ?? null);
        $this->assertSame('enabled', $capturedPayload['thinking']['type'] ?? null);
        $this->assertSame(2048, $capturedPayload['thinking']['budget_tokens'] ?? null);
        $this->assertArrayNotHasKey('temperature', $capturedPayload);
        $this->assertStringContainsString('Nội dung sạch', $resp->content);
        $this->assertStringNotContainsString('Internal reasoning', $resp->content);
    }

    // =========================================================================
    // PHASE 2: Editorial Polish Pass with strict JSON schema & number preservation lock
    // =========================================================================

    public function test_phase_2_editorial_polish_applies_clean_edits_and_rejects_fabricated_numbers(): void
    {
        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'status' => 'completed',
        ]);
        $originalHtml = '<p>Điều quan trọng là giá thuê bảo vệ chung cư là 16.500.000 đồng/tháng cho 1 vị trí trực 24/7.</p>'
            .'<h2>Câu hỏi thường gặp</h2>'
            .'<h3>Chi phí đã gồm đồng phục chưa?</h3>'
            .'<p>Mức giá 16.500.000 đồng/tháng đã bao gồm đồng phục, bộ đàm và bảo hiểm nhân viên theo hợp đồng.</p>';

        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $keyword->id,
            'title' => 'Giá thuê bảo vệ chung cư Bình Dương',
            'focus_keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'slug' => 'gia-thue-bao-ve-polish-test',
            'status' => ArticleStatus::DRAFT,
            'content' => $originalHtml,
            'word_count' => 120,
        ]);

        // Case A: Polish lỡ thêm con số bịa mới "giảm 25%" -> BỊ TỪ CHỐI, giữ nguyên bản gốc
        $badPolishJson = json_encode([
            'status' => 'polished',
            'html' => '<p>Giá thuê bảo vệ chung cư là 16.500.000 đồng/tháng cho 1 vị trí trực 24/7, giúp tiết kiệm 25% chi phí.</p>'
                .'<h2>Câu hỏi thường gặp</h2>'
                .'<h3>Chi phí đã gồm đồng phục chưa?</h3>'
                .'<p>Mức giá 16.500.000 đồng/tháng đã bao gồm đồng phục, bộ đàm và bảo hiểm nhân viên theo hợp đồng.</p>',
            'edits_summary' => ['Thêm phần trăm tiết kiệm'],
        ], JSON_UNESCAPED_UNICODE);

        $mockAi = Mockery::mock(AIProviderService::class);
        $mockAi->shouldReceive('complete')
            ->twice()
            ->andReturn(
                new AIResponseDTO($badPolishJson, AIProvider::ANTHROPIC, 'claude-sonnet-4-6', 500, 300, 800, 400, []),
                new AIResponseDTO(json_encode([
                    'status' => 'polished',
                    'html' => '<p>Giá thuê bảo vệ chung cư ở mức 16.500.000 đồng/tháng cho 1 vị trí trực 24/7.</p>'
                        .'<h2>Câu hỏi thường gặp</h2>'
                        .'<h3>Chi phí đã gồm đồng phục chưa?</h3>'
                        .'<p>Mức giá 16.500.000 đồng/tháng đã bao gồm đồng phục, bộ đàm và bảo hiểm nhân viên theo hợp đồng.</p>',
                    'edits_summary' => ['Cắt cụm AI "Điều quan trọng là"'],
                ], JSON_UNESCAPED_UNICODE), AIProvider::ANTHROPIC, 'claude-sonnet-4-6', 500, 300, 800, 400, [])
            );
        $this->app->instance(AIProviderService::class, $mockAi);

        $polishService = app(EditorialPolishService::class);

        $rejected = $polishService->polish($article, $originalHtml, $this->brand, 'commercial_article');
        $this->assertFalse($rejected['applied']);
        $this->assertStringContainsString('introduced_unverified_numbers', (string) $rejected['reason']);
        $this->assertSame($originalHtml, $rejected['html']);

        // Case B: Polish sạch, giữ nguyên 100% số liệu & cắt cụm AI -> ĐƯỢC CHẤP NHẬN
        $accepted = $polishService->polish($article, $originalHtml, $this->brand, 'commercial_article');
        $this->assertTrue($accepted['applied']);
        $this->assertStringNotContainsString('Điều quan trọng là', $accepted['html']);
        $this->assertStringContainsString('16.500.000 đồng/tháng', $accepted['html']);
    }

    // =========================================================================
    // PHASE 3: 3-Layer Facts (Trusted Sources + Competitor Isolation) & Context-Aware Brand Images
    // =========================================================================

    public function test_phase_3_facts_use_trusted_sources_and_isolate_competitors_from_article_facts(): void
    {
        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'status' => 'completed',
        ]);
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $keyword->id,
            'title' => 'Giá thuê bảo vệ chung cư Bình Dương',
            'focus_keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'slug' => 'gia-thue-bao-ve-3-layer-test',
            'status' => ArticleStatus::DRAFT,
            'content' => '<p>Nội dung thử nghiệm.</p>',
        ]);

        // SERP có đối thủ thương mại -> phải bị CÁCH LY khỏi article_facts
        SerpResult::create([
            'tenant_id' => $this->tenant->id,
            'keyword_id' => $keyword->id,
            'position' => 1,
            'title' => 'Bảng Báo Giá Dịch Vụ Bảo Vệ 24/7',
            'url' => 'https://congtybaovevesi.com/bao-gia-dich-vu-bao-ve/',
            'domain' => 'congtybaovevesi.com',
        ]);

        Http::fake([
            'https://tphcm.chinhphu.vn/khung-gia-dich-vu-quan-ly-chung-cu.htm' => Http::response(
                '<html><head><title>Khung giá chung cư</title></head><body>'
                .'<p>Khung giá dịch vụ quản lý vận hành và bảo vệ chung cư có thang máy từ 1.800 đồng đến 13.700 đồng/m2/tháng.</p>'
                .'<p>Xe ô tô điện iCAUR V23 ra mắt bảo hành tới 1 triệu km.</p>'
                .'</body></html>',
                200
            ),
            'https://congtybaovevesi.com/*' => Http::response(
                '<html><body><p>Giá thuê bảo vệ chung cư chỉ từ 14 triệu đồng/tháng.</p></body></html>',
                200
            ),
        ]);

        $verifier = app(ArticleFactVerificationService::class);
        $summary = $verifier->collectAndVerifyForArticle(
            article: $article,
            brand: $this->brand,
            explicitSources: null,
            useGeminiDiscovery: false
        );

        $this->assertGreaterThanOrEqual(1, $summary['verified_count']);

        $storedFacts = ArticleFact::where('article_id', $article->id)->get();
        // Có nguồn uy tín tphcm.chinhphu.vn
        $this->assertTrue($storedFacts->contains(fn ($f) => str_contains((string) $f->source_url, 'tphcm.chinhphu.vn')));
        // KHÔNG có đối thủ congtybaovevesi.com
        $this->assertFalse($storedFacts->contains(fn ($f) => str_contains((string) $f->source_url, 'congtybaovevesi.com')));
        // KHÔNG có tin rác lạc đề iCAUR V23
        $this->assertFalse($storedFacts->contains(fn ($f) => str_contains((string) $f->claim_text, 'iCAUR')));
    }

    public function test_phase_3_brand_image_selector_penalizes_factory_photo_for_apartment_article(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response(['results' => [], 'photos' => []], 200)]);
        Storage::disk('public')->put('media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp', 'kcn-bytes');
        Storage::disk('public')->put('media/brand/anninhanthienlong/van-phong-dai-dien-bao-ve-toa-nha.webp', 'toanha-bytes');
        Storage::disk('public')->put('media/brand/anninhanthienlong/kiem-soat-ra-vao-muc-tieu.webp', 'cong-bytes');

        $keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'status' => 'completed',
        ]);
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $keyword->id,
            'title' => 'Giá thuê bảo vệ chung cư Bình Dương',
            'focus_keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'slug' => 'gia-thue-bao-ve-chung-cu-image-test',
            'status' => ArticleStatus::DRAFT,
            'content' => '<p>Mở bài.</p><h2>Bảng giá</h2><p>Chi tiết giá thuê bảo vệ chung cư.</p>',
            'word_count' => 800,
            'media_plan' => ['inline_image_count' => 2],
        ]);

        // Yêu cầu 2 ảnh: PHẢI ưu tiên 2 ảnh chung cư/tòa nhà/cổng ra vào, KHÔNG lấy ảnh khu công nghiệp lên trước
        app(GeminiImageGenerationService::class)->ensureInlineImages($article, attachToContent: true);

        $paths = MediaAsset::where('article_id', $article->id)->pluck('local_path')->all();
        $this->assertCount(2, $paths);
        $this->assertNotContains('media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp', $paths);
        $this->assertContains('media/brand/anninhanthienlong/van-phong-dai-dien-bao-ve-toa-nha.webp', $paths);
        $this->assertContains('media/brand/anninhanthienlong/kiem-soat-ra-vao-muc-tieu.webp', $paths);
    }

    // =========================================================================
    // PHASE 4: Light RAG Memory (Related Internal Links + Existing Angles + Case Studies)
    // =========================================================================

    public function test_phase_4_workspace_memory_retrieves_internal_links_existing_angles_and_case_studies(): void
    {
        $kwOld = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => 'dịch vụ bảo vệ chung cư tphcm',
            'status' => 'completed',
        ]);
        $existingArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $kwOld->id,
            'title' => 'Dịch Vụ Bảo Vệ Chung Cư TP.HCM Chuyên Nghiệp 24/7',
            'focus_keyword' => 'dịch vụ bảo vệ chung cư tphcm',
            'slug' => 'dich-vu-bao-ve-chung-cu-tphcm',
            'status' => ArticleStatus::PUBLISHED,
            'content' => '<p>Bài đã xuất bản về bảo vệ chung cư.</p>',
        ]);

        $kwNew = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'status' => 'processing',
        ]);
        $newArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $kwNew->id,
            'title' => 'Giá thuê bảo vệ chung cư Bình Dương',
            'focus_keyword' => 'giá thuê bảo vệ chung cư bình dương',
            'slug' => 'gia-thue-bao-ve-chung-cu-binh-duong',
            'status' => ArticleStatus::DRAFT,
            'content' => '<p>Bài mới.</p>',
        ]);

        $memory = app(WorkspaceKnowledgeMemoryService::class);

        $related = $memory->findRelatedArticlesForInternalLinks($newArticle, 3);
        $this->assertNotEmpty($related);
        $this->assertSame($existingArticle->id, $related[0]['article_id']);
        $this->assertSame('https://www.anninhanthienlong.com/dich-vu-bao-ve-chung-cu-tphcm', $related[0]['url']);

        $cases = $memory->retrieveRelevantCaseStudies($this->brand, 'giá thuê bảo vệ chung cư bình dương', 2);
        $this->assertNotEmpty($cases);
        // Case chung cư Bình Dương phải xếp #1 trên case kho bãi
        $this->assertStringContainsString('chung cư Bình Dương', $cases[0]['title']);

        $block = $memory->buildMemoryPromptBlock($newArticle, $this->brand);
        $this->assertStringContainsString('WORKSPACE KNOWLEDGE MEMORY', $block);
        $this->assertStringContainsString('Dịch Vụ Bảo Vệ Chung Cư TP.HCM', $block);
        $this->assertStringContainsString('Tối ưu 4 chốt trực chung cư Bình Dương', $block);
    }
}
