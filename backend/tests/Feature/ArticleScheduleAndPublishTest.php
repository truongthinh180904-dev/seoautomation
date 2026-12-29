<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Keyword;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Models\WordPressSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ArticleScheduleAndPublishTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;
    protected Workspace $workspace;
    protected Website $website;
    protected WordPressSite $wpSite;
    protected Keyword $keyword;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->tenant = Tenant::create([
            'name' => 'Smile Luxury Corp',
            'slug' => 'smile-luxury-corp',
        ]);
        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role' => UserRole::ADMIN,
        ]);

        $this->workspace = Workspace::create([
            'name' => 'Main Workspace',
            'slug' => 'main-workspace',
            'legacy_tenant_id' => $this->tenant->id,
            'owner_id' => $this->user->id,
        ]);

        WorkspaceMember::create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->user->update(['default_workspace_id' => $this->workspace->id]);

        $this->wpSite = WordPressSite::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'name' => 'Smile WP Site',
            'url' => 'https://nhakhoasmile.vn',
            'api_url' => 'https://nhakhoasmile.vn/wp-json',
            'username' => 'admin',
            'application_password' => 'test-pass-1234',
            'is_active' => true,
        ]);

        $this->website = Website::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'wordpress_site_id' => $this->wpSite->id,
            'name' => 'Nha Khoa Smile Luxury',
            'domain' => 'nhakhoasmile.vn',
            'url' => 'https://nhakhoasmile.vn',
        ]);

        \App\Models\BrandKnowledgeBase::create([
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'brand_name' => 'Nha Khoa Smile Luxury',
            'industry_key' => 'healthcare',
            'eeat_credentials' => ['content_reviewer' => 'BS.CKI Nguyễn Văn An'],
            'is_default' => true,
        ]);

        $this->keyword = Keyword::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'user_id' => $this->user->id,
            'keyword' => 'cấy ghép implant uy tín',
            'status' => KeywordStatus::COMPLETED,
        ]);
    }

    public function test_can_approve_and_publish_article_with_auto_attached_wordpress_site(): void
    {
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $this->keyword->id,
            'user_id' => $this->user->id,
            'title' => 'Bài viết cấy ghép Implant Smile Luxury',
            'slug' => 'cay-ghep-implant-smile-luxury',
            'content' => '<p>Nội dung chuyên sâu về cấy ghép Implant</p>',
            'status' => ArticleStatus::DRAFT,
            // wordpress_site_id is intentionally null to test auto-fallback
            'wordpress_site_id' => null,
        ]);

        $response = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/articles/{$article->id}/approve-publish");

        $response->assertStatus(202);
        $article->refresh();

        $this->assertEquals(ArticleStatus::APPROVED, $article->status);
        $this->assertEquals($this->wpSite->id, $article->wordpress_site_id);
    }

    public function test_can_schedule_article_publishing(): void
    {
        $article = Article::create([
            'tenant_id' => $this->tenant->id,
            'workspace_id' => $this->workspace->id,
            'website_id' => $this->website->id,
            'keyword_id' => $this->keyword->id,
            'wordpress_site_id' => $this->wpSite->id,
            'user_id' => $this->user->id,
            'title' => 'Bài viết bọc răng sứ thẩm mỹ',
            'slug' => 'boc-rang-su-tham-my',
            'content' => '<p>Hướng dẫn bọc răng sứ chuẩn y khoa</p>',
            'status' => ArticleStatus::DRAFT,
        ]);

        $scheduleTime = now()->addDays(2)->setTime(8, 30, 0);

        $response = $this->actingAs($this->user)
            ->withHeader('X-Workspace-Id', (string) $this->workspace->id)
            ->postJson("/api/v1/articles/{$article->id}/schedule", [
                'scheduled_at' => $scheduleTime->toISOString(),
            ]);

        $response->assertOk();
        $response->assertJsonPath('article.status', 'approved');

        $article->refresh();
        $this->assertEquals(ArticleStatus::APPROVED, $article->status);
        $this->assertEquals('future', $article->wp_status);
        $this->assertNotNull($article->scheduled_publish_at);
        $this->assertEquals($scheduleTime->timestamp, $article->scheduled_publish_at->timestamp);
    }
}
