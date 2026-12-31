<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Enums\WorkspaceMemberRole;
use App\Enums\WorkspaceStatus;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Keyword;
use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\AI\FactSheetExtractorService;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Article\ArticleMutationService;
use App\Services\Article\ContentStrategyService;
use App\Services\Brand\BrandKnowledgeService;
use App\Services\Media\ImageDownloadService;
use App\Services\Media\ImageOptimizationService;
use App\Services\Media\StockImageSearchService;
use App\Services\Quality\ClaimExtractionService;
use App\Services\Quality\PublishContentGateService;
use App\Services\SEO\GoogleSeoPolicyService;
use App\Traits\BelongsToTenant;
use App\Traits\BelongsToWorkspace;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArticleQualityAndMediaHardeningTest extends TestCase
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
            'name' => 'Smile Luxury Tenant',
            'slug' => 'smile-luxury-tenant',
            'plan' => 'pro',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'editor@nhakhoasmile.vn',
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
            'is_active' => true,
        ]);

        $this->workspace = Workspace::create([
            'owner_id' => $this->user->id,
            'legacy_tenant_id' => $this->tenant->id,
            'name' => 'Smile Luxury Workspace',
            'slug' => 'smile-luxury-workspace',
            'status' => WorkspaceStatus::ACTIVE,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => WorkspaceMemberRole::OWNER,
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Nha Khoa Smile Luxury',
            'domain' => 'nhakhoasmile.vn',
            'url' => 'https://nhakhoasmile.vn',
            'default_language' => 'vi',
            'niche' => 'Nha khoa',
        ]);

        // Tái hiện đúng cấu hình KB của Smile Luxury Dental Clinic trên 2 bài #21 và #22:
        // Có unique_selling_points nhưng KHÔNG có verified_claims / expert_team / warranty_policy.
        $this->brand = BrandKnowledgeBase::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Smile Luxury Dental Clinic',
            'industry_key' => 'healthcare',
            'tagline' => 'Kiến tạo nụ cười chuẩn tỷ lệ vàng',
            'tone_of_voice' => 'professional',
            'unique_selling_points' => [
                'Công nghệ dán sứ Veneer siêu mỏng không mài răng thật',
                'Đội ngũ thạc sĩ bác sĩ tu nghiệp chuyên sâu tại Đức và Thụy Sĩ',
                'Chính sách bảo hành chính hãng điện tử lên đến 15 năm',
            ],
            'business_profile' => [
                'company_name' => 'Smile Luxury Dental Clinic',
                'warranty_policy' => '',
            ],
            'eeat_credentials' => [
                'verified_claims' => [],
                'expert_team' => [],
                'verified_qualifications' => [],
                'content_reviewer' => '',
            ],
        ]);
    }

    protected function makeKeyword(string $text): Keyword
    {
        return Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => $text,
            'status' => KeywordStatus::PROCESSING,
        ]);
    }

    // =========================================================================
    // 1. Tái hiện đúng 2 bài vừa tạo (#21, #22): chặn claim không có bằng chứng
    //    và không đưa USP chưa xác minh vào prompt.
    // =========================================================================

    public function test_unverified_claims_from_article_22_are_blocked_by_gate(): void
    {
        $kw = $this->makeKeyword('chăm sóc răng miệng sau khi niềng răng');
        $article22 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng Dẫn Cách Chăm Sóc Răng Miệng Sau Khi Niềng Răng Chuẩn Y Khoa',
            'slug' => 'huong-dan-cham-soc-rang-mieng-sau-khi-nieng-rang',
            'focus_keyword' => 'chăm sóc răng miệng sau khi niềng răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Chăm sóc răng miệng định kỳ</h2>'
                .'<p>Tại Smile Luxury Dental Clinic, quy trình được xây dựng theo định hướng chuẩn Châu Âu, '
                .'với đội ngũ thạc sĩ bác sĩ tu nghiệp Đức, Thụy Sĩ và tu nghiệp chuyên sâu tại Đức và Thụy Sĩ.</p>',
        ]);

        $extracted = app(ClaimExtractionService::class)->extract($article22, $this->brand, allowAiExtraction: false);
        $extractedTexts = array_map(fn ($c) => mb_strtolower($c['text'], 'UTF-8'), $extracted);

        $this->assertTrue(
            collect($extractedTexts)->contains(fn ($t) => str_contains($t, 'chuẩn châu âu')),
            'Phải trích được claim "chuẩn Châu Âu"'
        );
        $this->assertTrue(
            collect($extractedTexts)->contains(fn ($t) => str_contains($t, 'tu nghiệp')),
            'Phải trích được claim "tu nghiệp Đức, Thụy Sĩ"'
        );

        $gate = app(PublishContentGateService::class)->evaluate($article22, requireSystemApproval: false);
        $claimCheck = collect($gate['checks'])->firstWhere('key', 'unverified_claims_blocked');

        $this->assertFalse($gate['passed']);
        $this->assertNotNull($claimCheck);
        $this->assertFalse($claimCheck['passed']);
        $this->assertStringContainsString('chuẩn Châu Âu', $claimCheck['message']);
        $this->assertStringContainsString('tu nghiệp', $claimCheck['message']);
    }

    public function test_unverified_claims_from_article_21_are_blocked_by_gate(): void
    {
        $kw = $this->makeKeyword('nha khoa uy tín quận 1');
        $article21 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Tiêu chí chọn nha khoa uy tín quận 1',
            'slug' => 'tieu-chi-chon-nha-khoa-uy-tin-quan-1',
            'focus_keyword' => 'nha khoa uy tín quận 1',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Chính sách phục hình và bảo hành</h2>'
                .'<p>Phòng khám áp dụng Công nghệ dán sứ Veneer siêu mỏng không mài răng thật '
                .'cùng chính sách bảo hành chính hãng điện tử lên đến 15 năm cho dịch vụ phục hình.</p>',
        ]);

        $gate = app(PublishContentGateService::class)->evaluate($article21, requireSystemApproval: false);
        $claimCheck = collect($gate['checks'])->firstWhere('key', 'unverified_claims_blocked');

        $this->assertFalse($gate['passed']);
        $this->assertNotNull($claimCheck);
        $this->assertFalse($claimCheck['passed']);
        $this->assertStringContainsString('15 năm', $claimCheck['message']);
    }

    public function test_verified_claims_with_evidence_and_verifier_pass_claim_gate(): void
    {
        $this->brand->update([
            'eeat_credentials' => [
                'content_reviewer' => 'BS.CKI Nguyễn Văn A',
                'verified_claims' => [
                    [
                        'claim' => 'định hướng chuẩn Châu Âu',
                        'evidence' => 'Chứng nhận hệ thống vô trùng EN 13060 số EU-2025-01',
                        'verified_by' => 'BS.CKI Nguyễn Văn A',
                    ],
                    [
                        'claim' => 'tu nghiệp Đức, Thụy Sĩ',
                        'evidence' => 'Chứng chỉ đào tạo chỉnh nha tại Đại học Zurich & Berlin',
                        'verified_by' => 'BS.CKI Nguyễn Văn A',
                    ],
                ],
            ],
        ]);

        $kw = $this->makeKeyword('chăm sóc răng miệng sau khi niềng răng verified');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc răng miệng sau khi niềng răng',
            'slug' => 'cham-soc-rang-mieng-verified',
            'focus_keyword' => 'chăm sóc răng miệng sau khi niềng răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Chăm sóc định kỳ</h2>'
                .'<p>Quy trình theo định hướng chuẩn Châu Âu với bác sĩ tu nghiệp Đức, Thụy Sĩ.</p>',
        ]);

        $gate = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        $claimCheck = collect($gate['checks'])->firstWhere('key', 'unverified_claims_blocked');

        $this->assertNotNull($claimCheck);
        $this->assertTrue($claimCheck['passed']);
    }

    public function test_unverified_usps_are_not_injected_into_writing_prompts(): void
    {
        $brandContext = app(BrandKnowledgeService::class)->buildPromptContext($this->website, $this->brand->id);
        $factSheet = app(FactSheetExtractorService::class)->buildFactSheet(
            keyword: 'chăm sóc răng miệng sau khi niềng răng',
            competitorAnalyses: collect(),
            brand: $this->brand
        );
        $factBlock = app(FactSheetExtractorService::class)->buildPromptBlock($factSheet);

        $this->assertStringNotContainsString('tu nghiệp chuyên sâu tại Đức và Thụy Sĩ', $brandContext);
        $this->assertStringNotContainsString('bảo hành chính hãng điện tử lên đến 15 năm', $brandContext);
        $this->assertStringNotContainsString('tu nghiệp chuyên sâu tại Đức và Thụy Sĩ', $factBlock);
        $this->assertStringNotContainsString('bảo hành chính hãng điện tử lên đến 15 năm', $factBlock);
        $this->assertArrayNotHasKey('unique_selling_points', $factSheet['brand_verified_facts'] ?? []);
    }

    // =========================================================================
    // 2. Ảnh stock lạc đề (ảnh tư liệu 1946), giấy phép thương mại & tên file
    // =========================================================================

    public function test_stock_search_rejects_archival_1946_non_commercial_and_offtopic_photos(): void
    {
        config([
            'ai.image_generation.stock.enabled' => true,
            'ai.image_generation.stock.pexels_api_key' => '',
            'ai.image_generation.stock.unsplash_access_key' => '',
        ]);

        Http::fake([
            'api.openverse.org/*' => Http::response([
                'results' => [
                    [
                        'url' => 'https://live.staticflickr.com/5530/18198162543_2f9b97b980_b.jpg',
                        'title' => 'Rail Dental Clinic, 1946',
                        'creator' => 'Queensland State Archives',
                        'license' => 'pdm',
                        'width' => 1024,
                    ],
                    [
                        'url' => 'https://live.staticflickr.com/968/28368615508_3dd464f9e7_b.jpg',
                        'title' => 'Surgery in the Rail Dental Clinic',
                        'creator' => 'Queensland State Archives',
                        'license' => 'pdm',
                        'width' => 1024,
                    ],
                    [
                        'url' => 'https://example.com/non-commercial-dental.jpg',
                        'title' => 'Modern dental clinic room',
                        'creator' => 'Photographer X',
                        'license' => 'by-nc',
                        'width' => 1200,
                    ],
                    [
                        'url' => 'https://example.com/mountain-sunset.jpg',
                        'title' => 'Mountain sunset landscape',
                        'creator' => 'Nature Lover',
                        'license' => 'cc0',
                        'width' => 1200,
                    ],
                ],
            ], 200),
            'commons.wikimedia.org/*' => Http::response(['query' => ['pages' => []]], 200),
        ]);

        $results = app(StockImageSearchService::class)->search('orthodontic dental care', 3);

        // Không có ảnh phù hợp & hợp lệ -> bỏ trống (không nhồi ảnh lạc đề hay tư liệu 1946)
        $this->assertSame([], $results);
    }

    public function test_stock_search_keeps_relevant_commercial_photo_and_strips_filenames(): void
    {
        config([
            'ai.image_generation.stock.enabled' => true,
            'ai.image_generation.stock.pexels_api_key' => '',
            'ai.image_generation.stock.unsplash_access_key' => '',
        ]);

        Http::fake([
            'api.openverse.org/*' => Http::response([
                'results' => [
                    [
                        'url' => 'https://example.com/modern-dental-care.jpg',
                        'title' => 'Modern orthodontic dental care chair IMG_9981.jpg',
                        'creator' => 'Studio Dental',
                        'license' => 'by-sa',
                        'width' => 1200,
                    ],
                ],
            ], 200),
            'commons.wikimedia.org/*' => Http::response(['query' => ['pages' => []]], 200),
        ]);

        $results = app(StockImageSearchService::class)->search('orthodontic dental care', 3);

        $this->assertCount(1, $results);
        $this->assertStringNotContainsString('IMG_9981.jpg', $results[0]['alt']);
        $this->assertStringContainsString('Modern orthodontic dental care chair', $results[0]['alt']);
    }

    public function test_article_mutation_strips_raw_filenames_from_alt_and_figcaption(): void
    {
        $kw = $this->makeKeyword('chăm sóc răng sau niềng fn');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc răng sau niềng',
            'slug' => 'cham-soc-rang-sau-nieng-fn',
            'focus_keyword' => 'chăm sóc răng miệng sau khi niềng răng',
            'status' => ArticleStatus::DRAFT,
            'content' => '<h2>Vệ sinh răng miệng</h2><p>Nội dung hướng dẫn chi tiết.</p>',
        ]);

        MediaAsset::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'source_type' => 'external_url',
            'source_url' => 'https://images.example.com/28368615508_3dd464f9e7_b.jpg',
            'local_path' => 'media/1/dental-care.webp',
            'alt_text' => 'IMG_20260401.jpg',
            'caption' => '28368615508_3dd464f9e7_b.jpg',
            'status' => 'downloaded',
            'metadata' => ['role' => 'inline'],
        ]);

        $updated = app(ArticleMutationService::class)->assemblePendingImagesIntoContent($article->id);

        $this->assertStringContainsString('/storage/media/1/dental-care.webp', (string) $updated->content);
        $this->assertStringNotContainsString('IMG_20260401.jpg', (string) $updated->content);
        $this->assertStringNotContainsString('28368615508_3dd464f9e7_b.jpg', (string) $updated->content);
        $this->assertStringNotContainsString('<figcaption>', (string) $updated->content);
    }

    // =========================================================================
    // 3. Nén WebP <= 100KB + lưu public disk + đồng bộ thay URL ngoài trong bài
    // =========================================================================

    public function test_image_download_compresses_to_webp_under_100kb_and_updates_article_preview_urls(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');

        // Tạo ảnh PNG kích thước lớn (1400x900) để chắc chắn phải resize + nén sang WebP <= 100KB
        $gd = imagecreatetruecolor(1400, 900);
        for ($y = 0; $y < 900; $y += 4) {
            $col = imagecolorallocate($gd, ($y * 3) % 255, ($y * 5) % 255, ($y * 7) % 255);
            imagefilledrectangle($gd, 0, $y, 1400, $y + 4, $col);
        }
        ob_start();
        imagepng($gd, null, 0);
        $rawPng = (string) ob_get_clean();
        imagedestroy($gd);

        $externalUrl = 'https://images.unsplash.com/photo-dental-clinic-demo?fm=jpg&w=1200';

        $kw = $this->makeKeyword('nha khoa webp');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Bài test ảnh WebP',
            'slug' => 'bai-test-anh-webp',
            'focus_keyword' => 'nha khoa',
            'status' => ArticleStatus::DRAFT,
            'featured_image_url' => $externalUrl,
            'content' => '<h2>Minh họa</h2><figure><img src="'.e($externalUrl).'" alt="Nha khoa" /></figure>',
        ]);

        $asset = MediaAsset::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'source_type' => 'external_url',
            'source_url' => $externalUrl,
            'alt_text' => 'Phòng khám nha khoa hiện đại',
            'status' => 'pending',
        ]);

        Http::fake([
            $externalUrl => Http::response($rawPng, 200, ['Content-Type' => 'image/png']),
        ]);

        $downloaded = app(ImageDownloadService::class)->download($asset);

        $this->assertSame('downloaded', $downloaded->status->value);
        $this->assertStringEndsWith('.webp', (string) $downloaded->local_path);
        $this->assertSame('image/webp', data_get($downloaded->metadata, 'mime_type'));
        $this->assertLessThanOrEqual(100 * 1024, (int) data_get($downloaded->metadata, 'size_bytes'));
        Storage::disk('public')->assertExists((string) $downloaded->local_path);

        $article->refresh();
        $expectedLocalUrl = '/storage/'.ltrim((string) $downloaded->local_path, '/');
        $this->assertSame($expectedLocalUrl, $article->featured_image_url);
        $this->assertStringContainsString($expectedLocalUrl, (string) $article->content);
        $this->assertStringNotContainsString($externalUrl, (string) $article->content);
    }

    // =========================================================================
    // 4. Link Markdown -> <a> & chỉ chèn Internal Link đã đăng + đúng chủ đề
    // =========================================================================

    public function test_article_content_formatter_converts_markdown_links_inside_html_and_blocks_javascript(): void
    {
        $htmlWithMdLinks = '<h2>Chăm sóc răng miệng</h2>'
            .'<p>Xem thêm [hướng dẫn vệ sinh sau niềng răng](https://nhakhoasmile.vn/ve-sinh-sau-nieng) '
            .'và [liên kết nội bộ](/tai-kham-chinh-nha). '
            .'Không chuyển [link độc hại](javascript:alert(1)).</p>';

        $normalized = app(ArticleContentFormatter::class)->normalize($htmlWithMdLinks);

        $this->assertStringContainsString('<a href="https://nhakhoasmile.vn/ve-sinh-sau-nieng">hướng dẫn vệ sinh sau niềng răng</a>', $normalized);
        $this->assertStringContainsString('<a href="/tai-kham-chinh-nha">liên kết nội bộ</a>', $normalized);
        $this->assertStringNotContainsString('](https://', $normalized);
        $this->assertStringNotContainsString('javascript:alert', $normalized);
    }

    public function test_internal_link_opportunities_only_include_published_and_topically_relevant_articles(): void
    {
        $targetKw = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'chăm sóc răng miệng sau khi niềng răng',
            'status' => KeywordStatus::PROCESSING,
        ]);

        // 1. Đúng chủ đề nhưng CHƯA ĐĂNG (review) -> PHẢI LOẠI
        $kw1 = $this->makeKeyword('niềng răng trong suốt giá bao nhiêu');
        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw1->id,
            'user_id' => $this->user->id,
            'title' => 'Niềng răng trong suốt giá bao nhiêu',
            'slug' => 'nieng-rang-trong-suot-chua-dang',
            'focus_keyword' => 'niềng răng trong suốt giá bao nhiêu',
            'status' => ArticleStatus::REVIEW,
        ]);

        // 2. Đã đăng nhưng LẠC CHỦ ĐỀ (bọc răng sứ trong bài niềng răng) -> PHẢI LOẠI
        $kw2 = $this->makeKeyword('bọc răng sứ thẩm mỹ');
        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw2->id,
            'user_id' => $this->user->id,
            'title' => 'Bọc răng sứ thẩm mỹ có bền không',
            'slug' => 'boc-rang-su-tham-my-6275',
            'focus_keyword' => 'bọc răng sứ thẩm mỹ',
            'status' => ArticleStatus::PUBLISHED,
            'published_at' => now()->subDays(2),
        ]);

        // 3. Đã đăng VÀ ĐÚNG CHỦ ĐỀ (niềng răng / hàm duy trì) -> ĐƯỢC CHÈN
        $kw3 = $this->makeKeyword('đeo hàm duy trì sau niềng răng');
        Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw3->id,
            'user_id' => $this->user->id,
            'title' => 'Đeo hàm duy trì sau niềng răng bao lâu',
            'slug' => 'deo-ham-duy-tri-sau-nieng-rang',
            'focus_keyword' => 'đeo hàm duy trì sau niềng răng',
            'status' => ArticleStatus::PUBLISHED,
            'published_at' => now()->subDay(),
        ]);

        $analysis = app(ContentStrategyService::class)->analyzeBeforeWriting($this->website, $targetKw, []);
        $urls = array_column($analysis['step_4_content_strategy']['internal_link_opportunities'] ?? [], 'url');

        $this->assertNotContains('https://nhakhoasmile.vn/nieng-rang-trong-suot-chua-dang', $urls);
        $this->assertNotContains('https://nhakhoasmile.vn/boc-rang-su-tham-my-6275', $urls);
        $this->assertContains('https://nhakhoasmile.vn/deo-ham-duy-tri-sau-nieng-rang', $urls);
    }

    // =========================================================================
    // 5. Chỉ dùng "Bước 1, 2" cho nội dung thật sự là quy trình
    // =========================================================================

    public function test_seo_policy_restricts_step_numbering_to_genuine_processes(): void
    {
        $policy = app(GoogleSeoPolicyService::class);
        $outlineBlock = $policy->outlinePolicyBlock();
        $writingBlock = $policy->writingPolicyBlock(1500, 1200, 1800);

        $this->assertStringContainsString('CHỈ dùng nhãn "Bước 1, Bước 2', $outlineBlock);
        $this->assertStringContainsString('CHỈ dùng đánh số "Bước 1", "Bước 2"', $writingBlock);
        $this->assertStringContainsString('TUYỆT ĐỐI KHÔNG viết link dạng Markdown', $writingBlock);
        $this->assertStringContainsString('Trong thực tế lâm sàng, nhiều bệnh nhân', $writingBlock);
        $this->assertStringContainsString('ĐỒNG NHẤT MỐC THỜI GIAN', $writingBlock);
        $this->assertStringContainsString('ĐÚNG CHỦ ĐỀ BÀI VIẾT', $writingBlock);
    }

    // =========================================================================
    // 6. Tái hiện đúng Bài #23: kinh nghiệm lâm sàng bịa, mốc thời gian mâu thuẫn,
    //    lặp ảnh do &amp; URL, CTA lạc chủ đề & lọc nguồn fact rác/ngôi thứ nhất
    // =========================================================================

    public function test_fabricated_clinical_experience_from_article_23_is_blocked_and_not_imported_into_facts(): void
    {
        $kw = $this->makeKeyword('cách chăm sóc răng miệng sau khi nhổ răng');
        $article23 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách Chăm Sóc Răng Miệng Sau Khi Nhổ Răng An Toàn Và Chuẩn Y Khoa',
            'slug' => 'cham-soc-rang-mieng-sau-khi-nho-rang-23',
            'focus_keyword' => 'cách chăm sóc răng miệng sau khi nhổ răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Vệ sinh sau nhổ răng</h2>'
                .'<p>Trong thực tế lâm sàng, nhiều bệnh nhân vì "sợ đụng vào" mà không dám súc miệng suốt 3 ngày, kết quả là thức ăn ứ đọng và phải điều trị viêm ổ răng.</p>',
        ]);

        $gate = app(PublishContentGateService::class)->evaluate($article23, requireSystemApproval: false);
        $claimCheck = collect($gate['checks'])->firstWhere('key', 'unverified_claims_blocked');

        $this->assertFalse($gate['passed']);
        $this->assertNotNull($claimCheck);
        $this->assertFalse($claimCheck['passed']);
        $this->assertStringContainsString('Kinh nghiệm lâm sàng', $claimCheck['message']);

        // Kiểm tra ArticleFactVerificationService KHÔNG nạp câu kể ngôi thứ nhất hoặc JSON Facebook rác vào article_facts
        Http::fake([
            'https://clinic-source.example.com/nho-rang' => Http::response(
                '<html><head><title>Hướng dẫn nhổ răng</title></head><body>'
                .'<p>Trong thực tế lâm sàng, tôi từng gặp nhiều bệnh nhân không súc miệng suốt 3 ngày dẫn đến viêm ổ răng.</p>'
                .'<p>H\u1ed3 Ch\u00ed Minh","short_name":"B\u1ec7nh vi\u1ec7n R\u0103ng H\u00e0m M\u1eb7t 24 giờ.</p>'
                .'<p>Thời gian cắn gạc cầm máu sau nhổ răng thường kéo dài khoảng 30 phút theo hướng dẫn chuyên môn.</p>'
                .'</body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        $result = app(\App\Services\Quality\ArticleFactVerificationService::class)->collectAndVerifyForArticle(
            article: $article23,
            brand: $this->brand,
            explicitSources: [
                ['url' => 'https://clinic-source.example.com/nho-rang', 'title' => 'Hướng dẫn nhổ răng', 'origin' => 'serp'],
            ],
            useGeminiDiscovery: false
        );

        $this->assertSame(1, $result['urls_attempted']);
        $this->assertSame(1, $result['urls_fetched']);
        $this->assertSame(0, $result['urls_failed']);
        $this->assertSame(1, $result['verified_count']);

        $facts = \App\Models\ArticleFact::where('article_id', $article23->id)->pluck('claim_text')->all();
        $this->assertCount(1, $facts);
        $this->assertStringContainsString('30 phút', $facts[0]);
        $this->assertStringNotContainsString('thực tế lâm sàng', implode(' ', $facts));
        $this->assertStringNotContainsString('short_name', implode(' ', $facts));
    }

    public function test_contradictory_timelines_from_article_23_are_blocked_by_gate(): void
    {
        $kw = $this->makeKeyword('chăm sóc sau nhổ răng timeline');
        $articleWithConflict = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc răng miệng sau khi nhổ răng',
            'slug' => 'cham-soc-sau-nho-rang-timeline-conflict',
            'focus_keyword' => 'chăm sóc răng miệng sau khi nhổ răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Nguyên tắc vệ sinh</h2>'
                .'<h3>Giai đoạn từ ngày thứ 3 đến ngày thứ 10: Khôi phục vệ sinh gần như bình thường</h3>'
                .'<p>Sau 24 giờ kể từ khi nhổ răng, bạn có thể dùng chỉ nha khoa và chải răng bình thường. Về súc miệng, sau 1 ngày phẫu thuật bạn nên súc miệng nhẹ nhàng bằng nước muối loãng.</p>',
        ]);

        $gate = app(PublishContentGateService::class)->evaluate($articleWithConflict, requireSystemApproval: false);
        $timelineCheck = collect($gate['checks'])->firstWhere('key', 'timeline_consistency_checked');

        $this->assertFalse($gate['passed']);
        $this->assertNotNull($timelineCheck);
        $this->assertFalse($timelineCheck['passed']);
        $this->assertStringContainsString('Mâu thuẫn mốc thời gian', $timelineCheck['message']);

        // Bài có mốc thời gian nhất quán giữa tiêu đề mục và nội dung -> ĐẠT
        $kwOk = $this->makeKeyword('chăm sóc sau nhổ răng timeline ok');
        $consistentArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kwOk->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc răng miệng sau khi nhổ răng nhất quán',
            'slug' => 'cham-soc-sau-nho-rang-timeline-ok',
            'focus_keyword' => 'chăm sóc răng miệng sau khi nhổ răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Nguyên tắc vệ sinh</h2>'
                .'<h3>Giai đoạn 24–48 giờ đầu</h3>'
                .'<p>Cắn chặt miếng gạc trong 30 phút và tránh chạm vào huyệt ổ răng trong 24–48 giờ đầu.</p>'
                .'<h3>Giai đoạn từ ngày thứ 3 đến ngày thứ 7</h3>'
                .'<p>Từ ngày thứ 3 trở đi, tiếp tục vệ sinh răng miệng nhẹ nhàng và súc miệng nước muối loãng.</p>',
        ]);

        $consistentGate = app(PublishContentGateService::class)->evaluate($consistentArticle, requireSystemApproval: false);
        $consistentCheck = collect($consistentGate['checks'])->firstWhere('key', 'timeline_consistency_checked');
        $this->assertTrue($consistentCheck['passed']);
    }

    public function test_images_with_ampersand_query_urls_are_never_duplicated_across_repeated_assembly_calls(): void
    {
        $kw = $this->makeKeyword('chăm sóc sau nhổ răng không lặp ảnh');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc sau nhổ răng',
            'slug' => 'cham-soc-sau-nho-rang-no-dup-img',
            'focus_keyword' => 'chăm sóc sau nhổ răng',
            'status' => ArticleStatus::DRAFT,
            'content' => '<h2>Mục 1</h2><p>Đoạn 1.</p><h2>Mục 2</h2><p>Đoạn 2.</p><h2>Mục 3</h2><p>Đoạn 3.</p><h2>Mục 4</h2><p>Đoạn 4.</p>',
        ]);

        $urls = [
            'https://images.unsplash.com/photo-1?fit=max&fm=jpg&q=82&w=1200',
            'https://images.unsplash.com/photo-2?fit=max&fm=jpg&q=82&w=1200',
            'https://images.unsplash.com/photo-3?fit=max&fm=jpg&q=82&w=1200',
        ];
        foreach ($urls as $idx => $url) {
            MediaAsset::create([
                'tenant_id' => $this->tenant->id,
                'workspace_id' => $this->workspace->id,
                'article_id' => $article->id,
                'source_type' => 'external_url',
                'source_url' => $url,
                'alt_text' => 'Phòng khám nha khoa '.($idx + 1),
                'caption' => 'Ảnh minh họa — Author '.($idx + 1).' (Unsplash)',
                'status' => 'pending',
                'metadata' => ['role' => 'inline'],
            ]);
        }

        $mutation = app(ArticleMutationService::class);
        // Gọi assemble 2 lần liên tiếp (mô phỏng GenerateArticleImagesJob -> GenerateSeoMetadataJob)
        $mutation->assemblePendingImagesIntoContent($article->id);
        $afterSecondCall = $mutation->assemblePendingImagesIntoContent($article->id);

        $this->assertSame(3, substr_count((string) $afterSecondCall->content, '<figure'));
        $this->assertSame(3, substr_count((string) $afterSecondCall->content, '<img '));
        // Đảm bảo caption được làm sạch nhãn kho ảnh "(Unsplash)" và tiền tố "Ảnh minh họa —"
        $this->assertStringContainsString('<figcaption>Author 1</figcaption>', (string) $afterSecondCall->content);
        $this->assertStringNotContainsString('(Unsplash)</figcaption>', (string) $afterSecondCall->content);
        // Ngoặc đóng hợp lệ không phải nhãn kho ảnh (như địa danh) vẫn được giữ nguyên
        $this->assertSame('Phòng khám nha khoa (TP.HCM)', ArticleMutationService::sanitizeMediaText('Phòng khám nha khoa (TP.HCM)'));

        // Nếu bài cố tình có ảnh lặp lại -> Gate no_duplicate_images PHẢI CHẶN
        $afterSecondCall->update([
            'content' => '<figure><img src="/storage/media/1/4.webp" alt="A" /></figure><figure><img src="/storage/media/1/4.webp" alt="A" /></figure>',
        ]);
        $dupGate = app(PublishContentGateService::class)->evaluate($afterSecondCall->fresh(), requireSystemApproval: false);
        $dupCheck = collect($dupGate['checks'])->firstWhere('key', 'no_duplicate_images');
        $this->assertFalse($dupCheck['passed']);
    }

    public function test_offtopic_cta_and_catalog_items_are_filtered_and_blocked_for_tooth_extraction_article(): void
    {
        $this->brand->update([
            'product_catalog' => [
                'Bọc răng sứ Emax / Cercon HT / Lava Plus',
                'Dán sứ Veneer Thụy Sĩ',
                'Niềng răng trong suốt Invisalign',
            ],
        ]);

        // Prompt cho bài nhổ răng KHÔNG được đưa các dịch vụ thẩm mỹ lạc chủ đề vào
        $brandContext = app(BrandKnowledgeService::class)->buildPromptContext(
            $this->website,
            $this->brand->id,
            'cách chăm sóc răng miệng sau khi nhổ răng'
        );
        $this->assertStringNotContainsString('Bọc răng sứ Emax', $brandContext);
        $this->assertStringNotContainsString('Dán sứ Veneer Thụy Sĩ', $brandContext);
        $this->assertStringNotContainsString('Niềng răng trong suốt Invisalign', $brandContext);

        // Bài #23 có CTA kết luận quảng cáo bọc răng sứ / Veneer / Invisalign trong bài nhổ răng -> PHẢI CHẶN
        $kw = $this->makeKeyword('cách chăm sóc răng miệng sau khi nhổ răng cta');
        $offTopicCtaArticle = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách Chăm Sóc Răng Miệng Sau Khi Nhổ Răng',
            'slug' => 'cham-soc-sau-nho-rang-cta-offtopic',
            'focus_keyword' => 'cách chăm sóc răng miệng sau khi nhổ răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Kết luận</h2>'
                .'<p>Nếu bạn đang cân nhắc giải pháp thẩm mỹ, phòng khám có dịch vụ bọc răng sứ Emax, dán sứ Veneer Thụy Sĩ hay niềng răng trong suốt Invisalign.</p>',
        ]);

        $gate = app(PublishContentGateService::class)->evaluate($offTopicCtaArticle, requireSystemApproval: false);
        $ctaCheck = collect($gate['checks'])->firstWhere('key', 'cta_topic_aligned');
        $this->assertFalse($gate['passed']);
        $this->assertNotNull($ctaCheck);
        $this->assertFalse($ctaCheck['passed']);

        // CTA đúng chủ đề (tái khám & chăm sóc sau nhổ răng) -> ĐẠT
        $offTopicCtaArticle->update([
            'content' => '<h2>Kết luận</h2>'
                .'<p>Nếu xuất hiện dấu hiệu sưng đau bất thường sau nhổ răng, bạn nên đặt lịch tái khám và tư vấn chăm sóc sau nhổ răng cùng bác sĩ chuyên khoa.</p>',
        ]);
        $onTopicGate = app(PublishContentGateService::class)->evaluate($offTopicCtaArticle->fresh(), requireSystemApproval: false);
        $onTopicCtaCheck = collect($onTopicGate['checks'])->firstWhere('key', 'cta_topic_aligned');
        $this->assertTrue($onTopicCtaCheck['passed']);
    }

    // =========================================================================
    // 7. Đăng WordPress (mock): ảnh WebP local được upload lên WP và đổi toàn bộ
    //    URL /storage/... trong content & featured_media sang URL của WordPress
    // =========================================================================

    public function test_wordpress_publish_uploads_webp_images_and_replaces_local_storage_urls_with_wp_urls(): void
    {
        Storage::fake('public');

        $localRelPath = 'media/1/4-test-dental.webp';
        Storage::disk('public')->put($localRelPath, 'RIFFxxxxWEBPVP8 ');

        $site = \App\Models\WordPressSite::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Demo WP Site',
            'url' => 'https://wp.example.com',
            'api_url' => 'https://wp.example.com/wp-json',
            'username' => 'wp_admin',
            'app_password' => 'app_secret_pass',
            'is_active' => true,
        ]);

        $kw = $this->makeKeyword('chăm sóc răng miệng sau khi nhổ răng wp');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'wordpress_site_id' => $site->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Hướng dẫn chăm sóc sau nhổ răng',
            'slug' => 'huong-dan-cham-soc-sau-nho-rang-wp',
            'focus_keyword' => 'chăm sóc sau nhổ răng',
            'seo_title' => 'Hướng dẫn chăm sóc sau nhổ răng an toàn chuẩn y khoa',
            'seo_description' => 'Hướng dẫn chi tiết chăm sóc răng miệng sau khi nhổ răng an toàn, giúp cầm máu ổn định và lành thương đúng tiến độ.',
            'status' => ArticleStatus::APPROVED,
            'featured_image_url' => '/storage/'.$localRelPath,
            'content' => '<h2>Chăm sóc ban đầu</h2>'
                .'<figure class="wp-block-image size-large" data-media-asset-id="1">'
                .'<img src="/storage/'.$localRelPath.'" alt="Phòng khám nha khoa" loading="lazy" />'
                .'<figcaption>Ảnh minh họa — Benyamin Bohlouli (Unsplash)</figcaption>'
                .'</figure>'
                .'<p>Giữ nguyên miếng gạc vô trùng và theo dõi theo chỉ định bác sĩ.</p>',
        ]);
        $article->forceFill([
            'reviewed_by' => $this->user->id,
            'approved_at' => now(),
        ])->save();

        $asset = MediaAsset::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'article_id' => $article->id,
            'source_type' => 'external_url',
            'source_url' => 'https://images.unsplash.com/photo-demo?fit=max&fm=jpg',
            'local_path' => $localRelPath,
            'alt_text' => 'Phòng khám nha khoa',
            'caption' => 'Ảnh minh họa — Benyamin Bohlouli (Unsplash)',
            'status' => 'downloaded',
            'metadata' => ['role' => 'inline', 'mime_type' => 'image/webp'],
        ]);

        $wpMediaUrl = 'https://wp.example.com/wp-content/uploads/2026/12/4-test-dental.webp';
        $capturedPostPayload = null;

        Http::fake([
            'https://wp.example.com/wp-json/wp/v2/media' => Http::response([
                'id' => 901,
                'source_url' => $wpMediaUrl,
            ], 201),
            'https://wp.example.com/wp-json/wp/v2/media/901' => Http::response([
                'id' => 901,
                'source_url' => $wpMediaUrl,
            ], 200),
            'https://wp.example.com/wp-json/wp/v2/users/me*' => Http::response([
                'id' => 1,
                'name' => 'wp_admin',
            ], 200),
            'https://wp.example.com/wp-json/wp/v2/posts*' => function (\Illuminate\Http\Client\Request $request) use (&$capturedPostPayload) {
                if ($request->method() === 'POST') {
                    $capturedPostPayload = $request->data();

                    return Http::response([
                        'id' => 555,
                        'link' => 'https://wp.example.com/huong-dan-cham-soc-sau-nho-rang-wp/',
                    ], 201);
                }

                return Http::response([], 200);
            },
        ]);

        // Bước 1: Upload ảnh WebP local lên WordPress media library
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\Publishing\PublishToWordPressJob::class]);
        (new \App\Jobs\Media\UploadToWordPressMediaJob($asset->id, $site->id))->handle(
            app(\App\Services\WordPress\WordPressMediaService::class),
            app(\App\Services\Article\ArticlePipelineService::class)
        );

        $asset->refresh();
        $article->refresh();
        $this->assertSame('uploaded', $asset->status->value);
        $this->assertSame(901, $asset->wordpress_media_id);
        $this->assertSame($wpMediaUrl, $asset->wordpress_media_url);
        $this->assertStringContainsString($wpMediaUrl, (string) $article->content);
        $this->assertStringNotContainsString('/storage/media/', (string) $article->content);
        $this->assertSame($wpMediaUrl, $article->featured_image_url);
        // Trạng thái APPROVED phải được giữ nguyên sau khi đổi src ảnh sang URL WordPress (không bị tụt về REVIEW)
        $this->assertSame(ArticleStatus::APPROVED, $article->status);
        $this->assertNotNull($article->approved_at);

        // Bước 2: Giả lập trường hợp content vẫn còn biến thể http://localhost:8000/storage/... trước khi đẩy WP
        $article->forceFill([
            'content' => '<h2>Chăm sóc ban đầu</h2>'
                .'<figure class="wp-block-image"><img src="http://localhost:8000/storage/'.$localRelPath.'" alt="Phòng khám nha khoa" /></figure>'
                .'<p>Nội dung hướng dẫn chăm sóc răng miệng sau khi nhổ răng an toàn.</p>',
            'status' => ArticleStatus::APPROVED,
            'reviewed_by' => $this->user->id,
            'approved_at' => now()->addSecond(),
        ])->save();

        $preflightMock = \Mockery::mock(\App\Services\WordPress\WordPressPreflightCheckService::class);
        $preflightMock->shouldReceive('runAll')->once()->andReturn(['passed' => true, 'checks' => []]);

        (new \App\Jobs\Publishing\PublishToWordPressJob($article->id, $site->id))->handle(
            app(\App\Services\WordPress\WordPressPublishService::class),
            $preflightMock,
            app(\App\Services\Article\ArticlePipelineService::class)
        );

        $this->assertNotNull($capturedPostPayload, 'Phải gửi POST tạo bài lên WordPress');
        $this->assertSame(901, $capturedPostPayload['featured_media'] ?? null);
        $sentHtml = (string) ($capturedPostPayload['content'] ?? '');
        $this->assertSame(1, substr_count($sentHtml, $wpMediaUrl), 'Ảnh WordPress xuất hiện đúng 1 lần, không lặp');
        $this->assertStringNotContainsString('/storage/media/', $sentHtml);
        $this->assertStringNotContainsString('localhost:8000', $sentHtml);
    }

    // =========================================================================
    // 8. Nâng chất lượng bài viết (Test kịch bản Article #23):
    //    - Gemini giải mã redirect vertexaisearch -> thu thập được nhiều nguồn bệnh viện
    //    - Loại Facebook/YouTube, ưu tiên bệnh viện/cơ quan chính thức
    //    - Gate Auto-Repair tối đa 2 vòng -> qua toàn bộ gate nội dung (không nới gate y khoa)
    //    - Gắn mục "Nguồn tham khảo" + quy tắc không ghép 2 nguồn / mở bài thẳng / không câu đệm
    // =========================================================================

    public function test_gemini_source_discovery_resolves_vertex_redirects_prioritizes_hospitals_and_excludes_social(): void
    {
        config(['ai.providers.gemini.api_key' => 'test-gemini-key']);

        $kw = $this->makeKeyword('cách chăm sóc răng miệng sau khi nhổ răng gemini');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc sau nhổ răng',
            'slug' => 'cham-soc-sau-nho-rang-gemini',
            'focus_keyword' => 'cách chăm sóc răng miệng sau khi nhổ răng',
            'status' => ArticleStatus::DRAFT,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Danh sách nguồn bệnh viện uy tín.']]],
                    'groundingMetadata' => [
                        'groundingChunks' => [
                            ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA1', 'title' => 'facebook.com']],
                            ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA2', 'title' => 'blognhakhoa.vn']],
                            ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA3', 'title' => 'bvdaihoc.com.vn']],
                            ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA4', 'title' => 'vinmec.com']],
                            ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA5', 'title' => 'youtube.com']],
                        ],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 200, 'totalTokenCount' => 300],
            ], 200),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA1' => Http::response('', 302, ['Location' => 'https://www.facebook.com/bvranghammat.vn/posts/123']),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA2' => Http::response('', 302, ['Location' => 'https://blognhakhoa.vn/cham-soc-sau-nho-rang']),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA3' => Http::response('', 302, ['Location' => 'https://bvdaihoc.com.vn/cham-soc-sau-nho-rang']),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA4' => Http::response('', 302, ['Location' => 'https://www.vinmec.com/vie/bai-viet/cham-soc-sau-nho-rang']),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA5' => Http::response('', 302, ['Location' => 'https://www.youtube.com/watch?v=abc']),
        ]);

        $sources = app(\App\Services\Quality\GeminiSourceDiscoveryService::class)->discoverIndependentSources(
            article: $article,
            keyword: 'cách chăm sóc răng miệng sau khi nhổ răng',
            existingUrls: [],
            ownWebsiteDomain: 'nhakhoasmile.vn',
            maxSources: 10
        );

        // Phải giải mã được cả 3 nguồn hợp lệ (không bị trùng vertexaisearch.cloud.google.com) và loại Facebook + YouTube
        $urls = array_column($sources, 'url');
        $this->assertCount(3, $sources);
        $this->assertNotContains('https://www.facebook.com/bvranghammat.vn/posts/123', $urls);
        $this->assertNotContains('https://www.youtube.com/watch?v=abc', $urls);
        // Nguồn bệnh viện Tier 1 (bvdaihoc.com.vn, vinmec.com) phải xếp trước blog thường (blognhakhoa.vn)
        $this->assertSame(1, $sources[0]['authority_tier']);
        $this->assertSame(1, $sources[1]['authority_tier']);
        $this->assertSame('blognhakhoa.vn', $sources[2]['domain']);
    }

    public function test_fact_collection_excludes_facebook_youtube_and_prioritizes_hospital_sources(): void
    {
        $kw = $this->makeKeyword('chăm sóc sau nhổ răng ưu tiên nguồn');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Chăm sóc sau nhổ răng',
            'slug' => 'cham-soc-sau-nho-rang-priority',
            'focus_keyword' => 'chăm sóc sau nhổ răng',
            'status' => ArticleStatus::DRAFT,
        ]);

        Http::fake([
            'https://tamanhhospital.vn/huong-dan' => Http::response(
                '<html><head><title>Bệnh viện Đa khoa Tâm Anh</title></head><body><p>Trong 24 giờ đầu sau nhổ răng, cần giữ cục máu đông ổn định và tránh súc miệng mạnh.</p></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            'https://www.facebook.com/*' => Http::response('<html><body><p>Cắn gạc 30 phút sau nhổ răng.</p></body></html>', 200),
            'https://www.youtube.com/*' => Http::response('<html><body><p>Cắn gạc 30 phút sau nhổ răng.</p></body></html>', 200),
        ]);

        $res = app(\App\Services\Quality\ArticleFactVerificationService::class)->collectAndVerifyForArticle(
            article: $article,
            brand: $this->brand,
            explicitSources: [
                ['url' => 'https://www.facebook.com/bvranghammat.vn/posts/1', 'title' => 'Facebook', 'origin' => 'serp'],
                ['url' => 'https://www.youtube.com/watch?v=JtCMAKpLJMM', 'title' => 'YouTube', 'origin' => 'serp'],
                ['url' => 'https://tamanhhospital.vn/huong-dan', 'title' => 'Bệnh viện Đa khoa Tâm Anh', 'origin' => 'serp'],
            ],
            useGeminiDiscovery: false
        );

        $this->assertSame(1, $res['urls_attempted']);
        $this->assertSame(1, $res['urls_fetched']);
        $this->assertCount(2, $res['excluded_urls']);
        $this->assertSame(1, $res['verified_count']);

        $factUrls = \App\Models\ArticleFact::where('article_id', $article->id)->pluck('source_url')->all();
        $this->assertSame(['https://tamanhhospital.vn/huong-dan'], $factUrls);
    }

    public function test_gate_auto_repair_fixes_article_23_violations_in_max_2_rounds_without_weakening_human_gate(): void
    {
        $kw = $this->makeKeyword('cách chăm sóc răng miệng sau khi nhổ răng');
        $article23 = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Cách Chăm Sóc Răng Miệng Sau Khi Nhổ Răng An Toàn Và Chuẩn Y Khoa',
            'slug' => 'article-23-auto-repair-test',
            'focus_keyword' => 'cách chăm sóc răng miệng sau khi nhổ răng',
            'status' => ArticleStatus::REVIEW,
            'content' => '<h2>Tầm quan trọng của việc vệ sinh răng miệng</h2>'
                .'<figure class="wp-block-image"><img src="/storage/media/1/4-7a2f942a.webp" alt="Phòng khám" /></figure>'
                .'<p>Trong 24–48 giờ đầu, cục máu đông hình thành tại huyệt ổ răng bảo vệ xương và thần kinh bên dưới.</p>'
                .'<p>Trong thực tế lâm sàng, nhiều bệnh nhân vì sợ đụng vào mà không dám súc miệng suốt 3 ngày dẫn đến viêm ổ răng.</p>'
                .'<h2>Hướng dẫn cầm máu và chườm lạnh</h2>'
                .'<figure class="wp-block-image"><img src="/storage/media/1/4-7a2f942a.webp" alt="Phòng khám" /></figure>'
                .'<p>Thời gian cho việc cắn gạc là khoảng 30 phút đến 45 phút theo hướng dẫn của bác sĩ.</p>'
                .'<p>Bạn có thể lặp lại sau mỗi 1–2 giờ nếu vùng má vẫn còn sưng để tránh bỏng lạnh da.</p>'
                .'<h3>Giai đoạn từ ngày thứ 3 đến ngày thứ 10: Khôi phục vệ sinh</h3>'
                .'<p>Sau 24 giờ kể từ khi nhổ răng, bạn có thể sử dụng chải răng và chỉ nha khoa bình thường để giữ miệng sạch sẽ.</p>'
                .'<p>Về súc miệng, sau 1 ngày phẫu thuật bạn nên súc miệng nhẹ nhàng bằng nước muối pha loãng, thực hiện khoảng 4–5 lần/ngày.</p>'
                .'<h2>Kết luận</h2>'
                .'<p>Chăm sóc đúng cách giúp vết thương phục hồi thuận lợi.</p>'
                .'<p>Nếu bạn đang cân nhắc giải pháp thẩm mỹ, Smile Luxury Dental Clinic có các dịch vụ như bọc răng sứ Emax, dán sứ Veneer Thụy Sĩ hay niềng răng trong suốt Invisalign.</p>'
                .'<blockquote><p>Thông tin trong bài viết mang tính chất tham khảo kiến thức y khoa.</p></blockquote>',
        ]);

        // Nạp đúng các article_facts đã xác minh từ nguồn bệnh viện (không có Facebook/YouTube)
        $factsData = [
            ['Trong 24–48 giờ đầu, cục máu đông hình thành tại huyệt ổ răng bảo vệ xương và thần kinh bên dưới.', 'https://benhvienthucuc.vn/nho-rang', 'Bệnh viện Đa khoa Quốc tế Thu Cúc'],
            ['Thời gian cho việc cắn gạc là khoảng 30 phút đến 45 phút, hoặc tùy cơ địa theo hướng dẫn của Bác sĩ.', 'https://benhvienbmt.com/nho-rang', 'Bệnh viện Đại học Y Dược Buôn Ma Thuột'],
            ['Sau 24 giờ kể từ khi nhổ răng, bạn có thể sử dụng chải răng và chỉ nha khoa bình thường để giữ miệng sạch sẽ.', 'https://tamanhhospital.vn/nho-rang', 'Bệnh viện Đa khoa Tâm Anh'],
            ['Sau 1 ngày phẫu thuật, bạn nên súc miệng nhẹ nhàng bằng nước súc miệng có chứa chlorhexidine hoặc nước muối pha loãng.', 'https://tamanhhospital.vn/nho-rang', 'Bệnh viện Đa khoa Tâm Anh'],
            ['Việc súc miệng nên thực hiện khoảng 4-5 lần/ ngày.', 'https://benhvienbmt.com/nho-rang', 'Bệnh viện Đại học Y Dược Buôn Ma Thuột'],
        ];
        foreach ($factsData as [$text, $url, $title]) {
            \App\Models\ArticleFact::create([
                'tenant_id' => $this->tenant->id,
                'workspace_id' => $this->workspace->id,
                'article_id' => $article23->id,
                'claim_text' => $text,
                'quote_text' => $text,
                'source_url' => $url,
                'source_domain' => parse_url($url, PHP_URL_HOST),
                'source_title' => $title,
                'source_origin' => 'serp',
                'verification_status' => 'verified',
                'verified_at' => now(),
            ]);
        }

        // Trước khi sửa: bài #23 rớt đồng loạt 5 gate nội dung + gate người duyệt y khoa
        $beforeGate = app(PublishContentGateService::class)->evaluate($article23, requireSystemApproval: false);
        $this->assertFalse($beforeGate['passed']);
        $beforeFailed = collect($beforeGate['checks'])->where('passed', false)->pluck('key')->all();
        $this->assertContains('unverified_claims_blocked', $beforeFailed);
        $this->assertContains('article_facts_grounded', $beforeFailed);
        $this->assertContains('timeline_consistency_checked', $beforeFailed);
        $this->assertContains('no_duplicate_images', $beforeFailed);
        $this->assertContains('cta_topic_aligned', $beforeFailed);

        // Chạy tự sửa theo gate (tối đa 2 vòng, chế độ deterministic không gọi mạng)
        $repairResult = app(\App\Services\Quality\ArticleGateAutoRepairService::class)->repair(
            article: $article23,
            brand: $this->brand,
            allowAiRewrite: false
        );

        $this->assertLessThanOrEqual(2, $repairResult['rounds_run']);
        $this->assertGreaterThanOrEqual(1, $repairResult['rounds_run']);
        $this->assertTrue($repairResult['auto_repairable_passed'], 'Mọi gate nội dung phải PASS sau tối đa 2 vòng tự sửa');

        // Gate người duyệt chuyên môn y khoa (healthcare) VẪN PHẢI CHẶN — chứng minh KHÔNG nới gate!
        $this->assertContains('medical_reviewer_required', $repairResult['final_failed_gates']);
        $this->assertFalse($repairResult['gate_result']['passed']);

        $article23->refresh();
        $repairedHtml = (string) $article23->content;
        $this->assertStringNotContainsString('Trong thực tế lâm sàng', $repairedHtml);
        $this->assertStringNotContainsString('1–2 giờ', $repairedHtml);
        $this->assertStringNotContainsString('bọc răng sứ Emax', $repairedHtml);
        $this->assertSame(1, substr_count($repairedHtml, '/storage/media/1/4-7a2f942a.webp'));
        $this->assertStringContainsString('<h2>Nguồn tham khảo</h2>', $repairedHtml);
        $this->assertStringContainsString('tamanhhospital.vn', $repairedHtml);
        $this->assertStringNotContainsString('facebook.com', $repairedHtml);
        $this->assertStringNotContainsString('youtube.com', $repairedHtml);
    }

    public function test_editorial_policy_enforces_direct_intro_no_filler_and_single_source_stats(): void
    {
        $policy = app(GoogleSeoPolicyService::class);
        $writingBlock = $policy->writingPolicyBlock(1500, 1200, 1800);

        $this->assertStringContainsString('KHÔNG GHÉP 2 NGUỒN VÀO 1 CÂU', $writingBlock);
        $this->assertStringContainsString('<h2>Nguồn tham khảo</h2>', $writingBlock);
        $this->assertStringContainsString('Mở bài trả lời thẳng', $writingBlock);
        $this->assertStringContainsString('KHÔNG MỞ MỤC BẰNG CÂU ĐỆM', $writingBlock);
    }

    public function test_image_generator_prioritizes_real_brand_media_library_photos_over_stock(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp', 'RIFFxxxxWEBPVP8 ');
        Storage::disk('public')->put('media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp', 'RIFFxxxxWEBPVP8 ');

        $bp = $this->brand->business_profile ?? [];
        $bp['brand_media_library'] = [
            [
                'local_path' => 'media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp',
                'public_url' => '/storage/media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp',
                'source_url' => 'https://www.anninhanthienlong.com/_next/static/media/2.5636a84b.jpg',
                'alt' => 'Nhân viên bảo vệ diễn tập PCCC tại khu công nghiệp',
                'caption' => 'Bảo vệ khu công nghiệp — An Ninh An Thiên Long',
                'mime_type' => 'image/webp',
            ],
            [
                'local_path' => 'media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp',
                'public_url' => '/storage/media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp',
                'source_url' => 'https://www.anninhanthienlong.com/_next/static/media/1.d3cf3f0b.jpg',
                'alt' => 'Huấn luyện nghiệp vụ bảo vệ chuyên nghiệp',
                'caption' => 'Huấn luyện nghiệp vụ — An Ninh An Thiên Long',
                'mime_type' => 'image/webp',
            ],
        ];
        $this->brand->update(['business_profile' => $bp]);

        $kw = $this->makeKeyword('dịch vụ bảo vệ khu công nghiệp chuyên nghiệp');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Dịch vụ bảo vệ khu công nghiệp chuyên nghiệp',
            'slug' => 'dich-vu-bao-ve-khu-cong-nghiep',
            'focus_keyword' => 'dịch vụ bảo vệ khu công nghiệp',
            'status' => ArticleStatus::DRAFT,
            'media_plan' => ['inline_image_count' => 2],
            'content' => '<h2>Tiêu chuẩn bảo vệ khu công nghiệp</h2><p>Nội dung 1.</p><h2>Quy trình đào tạo nghiệp vụ</h2><p>Nội dung 2.</p>',
        ]);

        // Không được gọi stock API khi brand_media_library đã đủ ảnh thật
        Http::fake(fn () => Http::response([], 500));

        $created = app(\App\Services\Media\GeminiImageGenerationService::class)->ensureInlineImages($article, attachToContent: true);

        $this->assertSame(2, $created);
        $assets = MediaAsset::where('article_id', $article->id)->get();
        $this->assertCount(2, $assets);
        $this->assertTrue($assets->every(fn ($a) => $a->status->value === 'downloaded' && data_get($a->metadata, 'provider') === 'brand_library'));

        $article->refresh();
        $this->assertStringContainsString('/storage/media/brand/anninhanthienlong/bao-ve-khu-cong-nghiep-pccc.webp', (string) $article->content);
        $this->assertStringContainsString('/storage/media/brand/anninhanthienlong/huan-luyen-nghiep-vu-bao-ve.webp', (string) $article->content);
    }

    public function test_brand_media_library_api_upload_list_update_and_delete_with_webp_compression(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required.');
        }

        Storage::fake('public');

        $gd = imagecreatetruecolor(800, 600);
        $blue = imagecolorallocate($gd, 25, 110, 210);
        imagefilledrectangle($gd, 0, 0, 800, 600, $blue);
        $tmpFile = tempnam(sys_get_temp_dir(), 'brand_upload_').'.png';
        imagepng($gd, $tmpFile, 0);
        imagedestroy($gd);

        $uploadedFile = new \Illuminate\Http\UploadedFile($tmpFile, 'bao-ve-toa-nha.png', 'image/png', null, true);

        // 1. POST upload ảnh -> tự nén WebP <= 100KB và lưu vào brand_media_library
        $uploadRes = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->post('/api/v1/brand-knowledge/'.$this->brand->id.'/media', [
                'images' => [$uploadedFile],
                'alt' => 'Đội ngũ bảo vệ tòa nhà An Thiên Long',
                'caption' => 'Trực chốt an ninh 24/7',
            ], ['Accept' => 'application/json']);

        @unlink($tmpFile);

        $uploadRes->assertCreated()->assertJsonPath('success', true);
        $uploadedItem = $uploadRes->json('data.uploaded.0');
        $this->assertNotNull($uploadedItem);
        $this->assertStringEndsWith('.webp', $uploadedItem['local_path']);
        $this->assertSame('image/webp', $uploadedItem['mime_type']);
        $this->assertLessThanOrEqual(100 * 1024, (int) $uploadedItem['size_bytes']);
        Storage::disk('public')->assertExists($uploadedItem['local_path']);

        // 2. GET danh sách kho ảnh
        $listRes = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->getJson('/api/v1/brand-knowledge/'.$this->brand->id.'/media');

        $listRes->assertOk()->assertJsonCount(1, 'data');

        // 3. PATCH cập nhật ALT & Caption
        $patchRes = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->patchJson('/api/v1/brand-knowledge/'.$this->brand->id.'/media', [
                'local_path' => $uploadedItem['local_path'],
                'alt' => 'ALT mới chuẩn SEO bảo vệ',
                'caption' => 'Chú thích mới',
            ]);

        $patchRes->assertOk()
            ->assertJsonPath('data.0.alt', 'ALT mới chuẩn SEO bảo vệ')
            ->assertJsonPath('data.0.caption', 'Chú thích mới');

        // 4. DELETE xóa ảnh khỏi kho và xóa file trên public disk
        $delRes = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->deleteJson('/api/v1/brand-knowledge/'.$this->brand->id.'/media?local_path='.urlencode($uploadedItem['local_path']));

        $delRes->assertOk()->assertJsonCount(0, 'data');
        Storage::disk('public')->assertMissing($uploadedItem['local_path']);
    }

    // =========================================================================
    // 9. Article #24 Regression Guards:
    //    - Lọc sạch dữ kiện lạc đề từ trang .gov.vn/VCCI (không liên quan dịch vụ bảo vệ)
    //    - Giữ dữ kiện đúng chủ đề & luôn nạp brand_verified claims từ Brand KB
    //    - OutlineAgent tự gỡ "Top công ty hàng đầu" khi từ khóa không phải Top
    //    - BrandKnowledgeService lưu tenant_id từ workspace & GenerateOutlineJob tự suy website_id
    // =========================================================================

    public function test_article_fact_verification_filters_offtopic_gov_snippets_and_keeps_security_and_brand_facts(): void
    {
        $this->brand->update([
            'brand_name' => 'Công Ty TNHH Tập Đoàn An Ninh An Thiên Long',
            'industry_key' => 'other',
            'eeat_credentials' => [
                'verified_claims' => [
                    [
                        'claim' => 'Giá tham khảo bảo vệ chung cư 1 vị trí trực 24/7 là 16.500.000 đồng/tháng (chưa VAT).',
                        'evidence' => 'Bảng giá tham khảo 12/2026 do doanh nghiệp cung cấp',
                        'verified_by' => 'Hồ Thịnh',
                    ],
                ],
            ],
        ]);

        $kw = $this->makeKeyword('dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh');
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => null, // Cố tình để null giống lỗi Article #24
            'brand_knowledge_id' => $this->brand->id,
            'keyword_id' => $kw->id,
            'user_id' => $this->user->id,
            'title' => 'Dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh',
            'slug' => 'dich-vu-bao-ve-uy-tin-tphcm-test',
            'focus_keyword' => 'dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh',
            'status' => ArticleStatus::DRAFT,
        ]);

        Http::fake([
            'https://vcci-hcm.org.vn/chu-de*' => Http::response(
                '<html><head><title>VCCI Tin tức</title></head><body>'
                .'<p>Thủ tướng Cộng hòa Séc thăm chính thức Việt Nam ngày 20 tháng 4 năm 2023 và dự diễn đàn 120 doanh nghiệp.</p>'
                .'<p>Triển lãm Asia Fashion Show 2026 tại TP.HCM thu hút hơn 500 doanh nghiệp dệt may tham gia trong 3 ngày.</p>'
                .'</body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            'https://dichvucong.gov.vn/bao-ve-antt' => Http::response(
                '<html><head><title>Điều kiện kinh doanh dịch vụ bảo vệ</title></head><body>'
                .'<p>Nhân viên dịch vụ bảo vệ phải trực ca 12 giờ theo đúng quy trình bàn giao và đủ điều kiện an ninh trật tự theo Nghị định 96/2016/NĐ-CP.</p>'
                .'</body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        $result = app(\App\Services\Quality\ArticleFactVerificationService::class)->collectAndVerifyForArticle(
            article: $article,
            brand: $this->brand,
            explicitSources: [
                ['url' => 'https://vcci-hcm.org.vn/chu-de', 'title' => 'VCCI Tin tức', 'origin' => 'gemini_discovery'],
                ['url' => 'https://dichvucong.gov.vn/bao-ve-antt', 'title' => 'Điều kiện kinh doanh dịch vụ bảo vệ', 'origin' => 'serp'],
            ],
            useGeminiDiscovery: false
        );

        $facts = \App\Models\ArticleFact::where('article_id', $article->id)->get();
        $claimsText = $facts->pluck('claim_text')->implode(' | ');

        // Dữ kiện lạc đề từ VCCI phải bị loại hoàn toàn
        $this->assertStringNotContainsString('Cộng hòa Séc', $claimsText);
        $this->assertStringNotContainsString('Asia Fashion Show', $claimsText);

        // Dữ kiện đúng chủ đề bảo vệ + dữ kiện đã xác minh từ Brand KB phải được giữ lại
        $this->assertStringContainsString('Nghị định 96/2016/NĐ-CP', $claimsText);
        $this->assertStringContainsString('16.500.000', $claimsText);
        $this->assertGreaterThanOrEqual(2, $result['verified_count']);
    }

    public function test_outline_agent_strips_hallucinated_top_listicle_from_h1_for_non_top_keyword(): void
    {
        $agent = app(\App\Agents\OutlineAgent::class);
        $method = new \ReflectionMethod($agent, 'normalizeOutline');
        $method->setAccessible(true);

        $normalized = $method->invoke(
            $agent,
            [
                'h1' => 'Dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh: Tiêu chí và Top công ty hàng đầu',
                'sections' => [
                    ['heading' => 'Tiêu chí chọn công ty bảo vệ', 'tag' => 'h2'],
                ],
            ],
            'dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh',
            []
        );

        $this->assertIsArray($normalized);
        $this->assertStringNotContainsString('Top', (string) $normalized['h1']);
        $this->assertStringContainsString('Dịch vụ bảo vệ uy tín tại thành phố Hồ Chí Minh', (string) $normalized['h1']);
    }

    public function test_writing_agent_detects_explicit_ai_refusal_instead_of_word_count_fallback(): void
    {
        $agent = app(\App\Agents\WritingAgent::class);
        $method = new \ReflectionMethod($agent, 'isAiRefusalResponse');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($agent, "I can't write this article as requested. Here's why:\nThe fact sheet provided contains almost no usable data."));
        $this->assertTrue($method->invoke($agent, 'Tôi không thể viết bài viết này vì thiếu dữ kiện xác minh.'));
        $this->assertFalse($method->invoke($agent, '{"title":"Dịch vụ bảo vệ uy tín","content":"<h2>Tổng quan</h2><p>Nội dung chuẩn.</p>"}'));
    }
}
