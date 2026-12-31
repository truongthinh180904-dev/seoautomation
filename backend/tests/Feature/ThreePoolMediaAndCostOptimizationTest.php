<?php

namespace Tests\Feature;

use App\Agents\WritingAgent;
use App\Enums\AgentType;
use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\AI\WorkspaceAIConfigService;
use App\Services\Media\GeminiImageGenerationService;
use App\Services\Media\ImageOptimizationService;
use App\Services\Quality\EditorialPolishService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class ThreePoolMediaAndCostOptimizationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Workspace $workspace;

    protected User $user;

    protected Website $website;

    protected BrandKnowledgeBase $brand;

    protected function setUp(): void
    {
        parent::setUp();

        BelongsToTenant::setExecutionContext(null);
        BelongsToWorkspace::setExecutionContext(null);

        $this->tenant = Tenant::create([
            'name' => '3-Pool Tenant',
            'slug' => 'three-pool-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->workspace = Workspace::create([
            'tenant_id' => $this->tenant->id,
            'name' => '3-Pool WS',
            'slug' => 'three-pool-ws',
            'owner_id' => $this->user->id,
        ]);

        BelongsToTenant::setExecutionContext($this->tenant->id);
        BelongsToWorkspace::setExecutionContext($this->workspace->id);

        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'An Ninh An Thiên Long',
            'domain' => 'www.anninhanthienlong.com',
            'url' => 'https://www.anninhanthienlong.com',
            'niche' => 'Dịch vụ bảo vệ chuyên nghiệp',
            'language' => 'vi',
            'status' => 'active',
        ]);

        $brandLib = [];
        for ($i = 1; $i <= 6; $i++) {
            $brandLib[] = [
                'alt' => "Ảnh thực tế đội ngũ bảo vệ mục tiêu số {$i}",
                'caption' => "Ảnh kho thực tế số {$i}",
                'local_path' => "media/brand/pool/real-{$i}.webp",
                'source_url' => "https://www.anninhanthienlong.com/media/real-{$i}.jpg",
            ];
        }

        $this->brand = BrandKnowledgeBase::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'An Ninh An Thiên Long',
            'is_default' => true,
            'business_profile' => [
                'primary_industry' => 'Dịch vụ bảo vệ chuyên nghiệp',
                'brand_media_library' => $brandLib,
            ],
        ]);
    }

    public function test_three_pool_allocation_matches_50_30_20_and_shifts_away_from_spammed_brand_pool(): void
    {
        $svc = app(GeminiImageGenerationService::class);

        // Bài Pillar 6 ảnh, kho còn tươi: 3 kho (50%) + 2 Stock (33%) + 1 AI (17% ≈ 20%)
        $alloc6 = $svc->computeThreePoolAllocation(6, 'hybrid', 8, 8);
        $this->assertSame(['brand' => 3, 'stock' => 2, 'ai' => 1], $alloc6);

        // Bài tiêu chuẩn 4 ảnh: 2 kho (50%) + 1 Stock (25%) + 1 AI (25%)
        $alloc4 = $svc->computeThreePoolAllocation(4, 'hybrid', 8, 8);
        $this->assertSame(['brand' => 2, 'stock' => 1, 'ai' => 1], $alloc4);

        // Khi kho ảnh thật đã bị lặp nhiều (chỉ còn 1 ảnh tươi): hạ brand xuống 1 và nhường thêm sang Stock để tránh spam kho
        $allocSpammed = $svc->computeThreePoolAllocation(6, 'hybrid', 8, 1);
        $this->assertSame(1, $allocSpammed['brand']);
        $this->assertSame(4, $allocSpammed['stock']);
        $this->assertSame(1, $allocSpammed['ai']);
    }

    public function test_hybrid_stock_miss_splits_50_50_between_brand_and_ai_and_reuses_ai_library_at_zero_cost(): void
    {
        Queue::fake();
        Storage::fake('public');
        Storage::fake();

        for ($i = 1; $i <= 6; $i++) {
            Storage::disk('public')->put("media/brand/pool/real-{$i}.webp", "fake-brand-{$i}");
        }

        // Mock ImageOptimizationService để tránh phụ thuộc thư viện GD khi test tạo ảnh giả lập
        $mockOptimizer = Mockery::mock(ImageOptimizationService::class);
        $mockOptimizer->shouldReceive('optimize')->andReturnUsing(function (string $raw) {
            return [
                'contents' => 'optimized-webp-'.$raw,
                'extension' => 'webp',
                'mime_type' => 'image/webp',
                'size_bytes' => 1234,
                'original_size_bytes' => 4567,
                'width' => 1200,
                'height' => 675,
                'optimized' => true,
            ];
        });
        $this->app->instance(ImageOptimizationService::class, $mockOptimizer);

        config()->set('ai.image_generation.enabled', true);
        config()->set('ai.image_generation.stock.enabled', true);
        config()->set('ai.image_generation.stock.unsplash_access_key', 'test-unsplash-key');
        config()->set('ai.providers.gemini.api_key', 'test-gemini-key');
        config()->set('ai_costs.credits.image_generation', 0);

        $geminiCalls = 0;

        Http::fake(function ($request) use (&$geminiCalls) {
            if (str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                $geminiCalls++;

                return Http::response([
                    'predictions' => [['bytesBase64Encoded' => base64_encode('fake-png-binary-'.$geminiCalls)]],
                ], 200);
            }

            // Unsplash/Openverse/Wikimedia trả rỗng (tình huống 30% Stock không khớp nội dung)
            return Http::response(['results' => [], 'photos' => []], 200);
        });

        $kw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'dịch vụ bảo vệ nhà máy chuyên nghiệp',
            'status' => 'completed',
        ]);

        $html = '<p>Mở bài.</p>'
            .'<h2>Thực trạng an ninh nhà máy</h2><p>Đoạn 1.</p>'
            .'<h2>Tiêu chuẩn pháp lý công ty bảo vệ</h2><p>Đoạn 2.</p>'
            .'<h2>Quy trình đào tạo nhân sự bảo vệ</h2><p>Đoạn 3.</p>'
            .'<h2>Quy trình tuần tra và trực chốt ca đêm</h2><p>Đoạn 4.</p>'
            .'<h2>Khảo sát mục tiêu và báo giá minh bạch</h2><p>Đoạn 5.</p>'
            .'<h2>Kinh nghiệm ký hợp đồng bảo vệ</h2><p>Đoạn 6.</p>';

        $article1 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'user_id' => $this->user->id,
            'keyword_id' => $kw->id,
            'title' => 'Dịch Vụ Bảo Vệ Nhà Máy Chuyên Nghiệp 2026',
            'focus_keyword' => 'dịch vụ bảo vệ nhà máy chuyên nghiệp',
            'slug' => 'dich-vu-bao-ve-nha-may-1',
            'status' => ArticleStatus::REVIEW,
            'content' => $html,
            'word_count' => 3000,
            'media_plan' => ['inline_image_count' => 6, 'image_source_strategy' => 'hybrid'],
        ]);

        $svc = app(GeminiImageGenerationService::class);
        $created1 = $svc->ensureInlineImages($article1, attachToContent: true);

        $this->assertSame(6, $created1);
        $assets1 = MediaAsset::where('article_id', $article1->id)->get();
        $providers1 = $assets1->map(fn ($m) => data_get($m->metadata, 'provider'))->countBy()->all();

        // Stock hụt 2/2 -> chia đôi 50/50 (+1 kho, +1 AI) => tổng 4 kho (~67%) + 2 Gemini AI (~33%)
        $this->assertSame(4, $providers1['brand_library'] ?? 0);
        $this->assertSame(2, $providers1['gemini'] ?? 0);
        $this->assertSame(2, $geminiCalls);

        // Kiểm tra 3 kho tách biệt đã tự động lưu 2 ảnh Gemini vào `ai_media_library`
        $summary = $svc->getThreePoolMediaSummary($this->brand->fresh());
        $this->assertSame(6, $summary['brand']['count']);
        $this->assertSame(2, $summary['ai']['count']);

        // Bài thứ 2 cùng chủ đề -> PHẢI tái sử dụng ảnh từ `ai_media_library` (0đ, KHÔNG gọi thêm Gemini API)
        $article2 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'user_id' => $this->user->id,
            'keyword_id' => $kw->id,
            'title' => 'Dịch Vụ Bảo Vệ Nhà Máy Bình Dương 2026',
            'focus_keyword' => 'dịch vụ bảo vệ nhà máy chuyên nghiệp',
            'slug' => 'dich-vu-bao-ve-nha-may-2',
            'status' => ArticleStatus::REVIEW,
            'content' => $html,
            'word_count' => 3000,
            'media_plan' => ['inline_image_count' => 6, 'image_source_strategy' => 'hybrid'],
        ]);

        $callsBeforeArticle2 = $geminiCalls;
        $created2 = $svc->ensureInlineImages($article2, attachToContent: true);
        $this->assertSame(6, $created2);

        $assets2 = MediaAsset::where('article_id', $article2->id)->get();
        $reusedAiCount = $assets2->filter(fn ($m) => (bool) data_get($m->metadata, 'reused_from_ai_library', false))->count();
        $this->assertGreaterThanOrEqual(1, $reusedAiCount, 'Bài 2 phải tái sử dụng ảnh khớp chủ đề từ kho Gemini AI (0đ).');
        $this->assertLessThan($callsBeforeArticle2 + 2, $geminiCalls, 'Phải giảm số lượt gọi API Gemini nhờ tái sử dụng kho AI.');
    }

    public function test_writing_prompt_compaction_polish_gating_and_cost_discount_multiplier(): void
    {
        // 1. Rút gọn outline loại bỏ khóa nặng nhưng giữ nguyên cấu trúc viết bài
        $compacted = WritingAgent::compactOutlineForPrompt([
            'h1' => 'Tiêu chí chọn công ty bảo vệ',
            'editorial_angle' => 'Đánh giá dựa trên quy trình giao ca và năng lực thay quân',
            'sections' => [['h2' => 'Pháp lý']],
            'faqs' => [['q' => 'Có cần khảo sát?']],
            'strategy_analysis' => ['huge' => str_repeat('x', 5000)],
            'serp_data' => ['urls' => ['https://a.com']],
            'competitor_analyses' => [['raw' => 'data']],
            'content_brief' => ['target_word_count' => 3000],
        ]);

        $this->assertArrayHasKey('h1', $compacted);
        $this->assertArrayHasKey('editorial_angle', $compacted);
        $this->assertArrayHasKey('sections', $compacted);
        $this->assertArrayNotHasKey('strategy_analysis', $compacted);
        $this->assertArrayNotHasKey('serp_data', $compacted);
        $this->assertArrayNotHasKey('competitor_analyses', $compacted);
        $this->assertArrayNotHasKey('content_brief', $compacted);

        // 2. Editorial Polish chỉ chạy cho Pillar/Money Page hoặc bài commercial dài >= 2200 từ
        $polish = app(EditorialPolishService::class);
        $shortArticle = new Article(['word_count' => 1500]);
        $pillarArticle = new Article(['word_count' => 3000]);

        $this->assertFalse($polish->shouldPolish($shortArticle, 'standard', 'commercial_article'));
        $this->assertFalse($polish->shouldPolish($shortArticle, 'standard', 'blog_post'));
        $this->assertTrue($polish->shouldPolish($pillarArticle, 'pillar', 'pillar_page'));
        $this->assertTrue($polish->shouldPolish($shortArticle, 'standard', 'service_landing_page'));

        // 3. Hệ số chiết khấu chi phí API (1/10 = 0.1) & định tuyến tầng Pillar -> premium
        $cfgSvc = app(WorkspaceAIConfigService::class);
        $updated = $cfgSvc->updateConfig($this->workspace, ['cost_discount_multiplier' => 0.1]);

        $this->assertEquals(0.1, $updated['cost_discount_multiplier']);
        $this->assertSame(765, $updated['estimated_cost_per_article']['pillar_hybrid_vnd']);

        config()->set('ai.task_routing.writing.standard.model', 'gpt-4.1-mini');
        config()->set('ai.task_routing.writing.premium.model', 'gpt-4.1');
        $routePillar = $cfgSvc->resolveTaskRoute(AgentType::WRITING, $this->workspace->id, 'pillar');
        $routeStandard = $cfgSvc->resolveTaskRoute(AgentType::WRITING, $this->workspace->id, 'standard');

        $this->assertSame('gpt-4.1', $routePillar['model_by_provider']['openai']);
        $this->assertSame('gpt-4.1-mini', $routeStandard['model_by_provider']['openai']);
    }

    public function test_three_pool_manual_upload_deduplicates_across_pools_and_supports_update_delete(): void
    {
        Storage::fake('public');

        // Tạo ảnh PNG hợp lệ bằng GD (hoặc mock optimizer nếu không có GD)
        $mockOptimizer = Mockery::mock(ImageOptimizationService::class);
        $mockOptimizer->shouldReceive('optimize')->andReturnUsing(function (string $raw, string $mime) {
            return [
                'contents' => 'webp-compressed:'.$raw,
                'extension' => 'webp',
                'mime_type' => 'image/webp',
                'size_bytes' => strlen('webp-compressed:'.$raw),
                'original_size_bytes' => strlen($raw),
                'width' => 1200,
                'height' => 800,
                'optimized' => true,
            ];
        });
        $this->app->instance(ImageOptimizationService::class, $mockOptimizer);

        $svc = app(\App\Services\Brand\BrandMediaLibraryService::class);

        $tmpFile1 = tempnam(sys_get_temp_dir(), 'img1_');
        file_put_contents($tmpFile1, 'unique-image-bytes-A');
        $upload1 = new \Illuminate\Http\UploadedFile($tmpFile1, 'anh-bao-ve-a.png', 'image/png', null, true);

        $tmpFile1Copy = tempnam(sys_get_temp_dir(), 'img1c_');
        file_put_contents($tmpFile1Copy, 'unique-image-bytes-A');
        $upload1Copy = new \Illuminate\Http\UploadedFile($tmpFile1Copy, 'anh-bao-ve-a-copy.png', 'image/png', null, true);

        $tmpFile2 = tempnam(sys_get_temp_dir(), 'img2_');
        file_put_contents($tmpFile2, 'unique-image-bytes-B');
        $upload2 = new \Illuminate\Http\UploadedFile($tmpFile2, 'anh-ai-b.png', 'image/png', null, true);

        try {
            // 1. Tải 2 bản giống nhau vào kho `stock` -> chỉ lưu 1 ảnh, bỏ qua 1 ảnh trùng
            $resStock = $svc->upload($this->workspace, $this->brand->id, [$upload1, $upload1Copy], 'Ảnh Stock A', null, 'stock');
            $this->assertSame('stock', $resStock['pool']);
            $this->assertCount(1, $resStock['uploaded']);
            $this->assertCount(1, $resStock['skipped_duplicates']);
            $this->assertStringStartsWith('media/stock/', $resStock['uploaded'][0]['local_path']);
            $this->assertTrue(Storage::disk('public')->exists($resStock['uploaded'][0]['local_path']));

            // 2. Tải lại đúng ảnh A sang kho `ai` -> PHẢI bị chặn chống trùng chéo giữa các kho!
            $tmpFile1Again = tempnam(sys_get_temp_dir(), 'img1x_');
            file_put_contents($tmpFile1Again, 'unique-image-bytes-A');
            $upload1Again = new \Illuminate\Http\UploadedFile($tmpFile1Again, 'anh-trung-kho-khac.png', 'image/png', null, true);

            $resAi = $svc->upload($this->workspace, $this->brand->id, [$upload1Again, $upload2], 'Ảnh Gemini B', null, 'ai');
            @unlink($tmpFile1Again);

            $this->assertSame('ai', $resAi['pool']);
            $this->assertCount(1, $resAi['uploaded']);
            $this->assertCount(1, $resAi['skipped_duplicates']);
            $this->assertSame('stock', $resAi['skipped_duplicates'][0]['existing_pool']);
            $this->assertStringStartsWith('media/ai/', $resAi['uploaded'][0]['local_path']);

            // 3. listAllPools trả đủ cả 3 kho với số lượng chính xác
            $all = $svc->listAllPools($this->workspace, $this->brand->id);
            $this->assertSame(6, $all['counts']['brand']);
            $this->assertSame(1, $all['counts']['stock']);
            $this->assertSame(1, $all['counts']['ai']);
            $this->assertSame(8, $all['counts']['total']);

            // 4. Sửa ALT & xóa ảnh khỏi kho `ai` (file trên public disk cũng bị xóa gọn)
            $aiPath = $resAi['uploaded'][0]['local_path'];
            $updatedAi = $svc->updateItem($this->workspace, $this->brand->id, $aiPath, ['alt' => 'ALT mới cho ảnh AI'], 'ai');
            $this->assertSame('ALT mới cho ảnh AI', $updatedAi[0]['alt']);

            $afterDelete = $svc->deleteItem($this->workspace, $this->brand->id, $aiPath, 'ai');
            $this->assertCount(0, $afterDelete);
            $this->assertFalse(Storage::disk('public')->exists($aiPath));
        } finally {
            @unlink($tmpFile1);
            @unlink($tmpFile1Copy);
            @unlink($tmpFile2);
        }
    }
}
