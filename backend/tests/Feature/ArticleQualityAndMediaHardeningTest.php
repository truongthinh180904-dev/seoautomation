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
    }
}
