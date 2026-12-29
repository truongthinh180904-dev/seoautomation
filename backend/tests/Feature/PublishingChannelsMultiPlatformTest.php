<?php

use App\Models\Article;
use App\Models\Keyword;
use App\Models\PublishingChannel;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('connects and publishes to all 7 multi-platform channels', function () {
    $tenant = Tenant::create([
        'name' => 'Test Tenant',
        'slug' => 'test-tenant-'.uniqid(),
        'status' => 'active',
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $workspace = Workspace::create([
        'name' => 'Multi-Channel Workspace',
        'slug' => 'multi-channel-ws-'.uniqid(),
        'owner_id' => $user->id,
        'status' => 'active',
    ]);
    $workspace->members()->create(['user_id' => $user->id, 'role' => 'owner']);
    $user->update(['default_workspace_id' => $workspace->id]);

    $keyword = Keyword::create([
        'tenant_id' => $user->tenant_id ?? 1,
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'keyword' => 'xuất bản đa nền tảng 2026',
        'status' => 'pending',
    ]);

    $article = Article::create([
        'tenant_id' => $user->tenant_id ?? 1,
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'keyword_id' => $keyword->id,
        'title' => 'Bài viết SEO xuất bản đa nền tảng 2026',
        'slug' => 'bai-viet-seo-da-nen-tang-2026',
        'content' => 'Nội dung bài viết chuẩn SEO.',
        'content_html' => '<h2>Giới thiệu</h2><p>Nội dung bài viết chuẩn SEO.</p>',
        'meta_title' => 'Bài viết SEO đa nền tảng',
        'meta_description' => 'Mô tả chuẩn SEO dưới 155 ký tự.',
        'status' => 'approved',
        'reviewed_by' => $user->id,
        'approved_at' => now(),
        'seo_score' => 92,
        'word_count' => 1500,
    ]);

    Http::fake([
        // 1. WordPress Self-Hosted
        'https://demo-wp.vn/wp-json/wp/v2/users/me' => Http::response(['id' => 1, 'name' => 'Admin'], 200),
        'https://demo-wp.vn/wp-json/wp/v2/posts' => Http::response(['id' => 501, 'link' => 'https://demo-wp.vn/bai-viet-seo/'], 201),

        // 2. WordPress.com OAuth2
        'https://public-api.wordpress.com/rest/v1.1/sites/myblog.wordpress.com' => Http::response(['ID' => 99, 'name' => 'My WPCom'], 200),
        'https://public-api.wordpress.com/rest/v1.1/sites/myblog.wordpress.com/posts/new' => Http::response(['ID' => 502, 'URL' => 'https://myblog.wordpress.com/post-502'], 200),

        // 3. Ghost Headless CMS
        'https://blog.ghostdemo.vn/ghost/api/admin/site/' => Http::response(['site' => ['title' => 'Ghost Demo']], 200),
        'https://blog.ghostdemo.vn/ghost/api/admin/posts/?source=html' => Http::response(['posts' => [['id' => 'gh_503', 'url' => 'https://blog.ghostdemo.vn/bai-viet/']]], 201),

        // 4. Webflow CMS API v2
        'https://api.webflow.com/v2/collections/col_abc123' => Http::response(['id' => 'col_abc123', 'displayName' => 'Blog Posts'], 200),
        'https://api.webflow.com/v2/collections/col_abc123/items/live' => Http::response(['id' => 'wf_504', 'fieldData' => ['slug' => 'bai-viet-seo-da-nen-tang-2026']], 200),

        // 5. Custom Webhook
        'https://hooks.mycustomcms.vn/publish' => Http::response(['id' => 'wh_505', 'url' => 'https://mycustomcms.vn/blog/bai-viet'], 200),

        // 6. Shopify Admin GraphQL
        'https://aura-store.myshopify.com/admin/api/2025-01/graphql.json' => Http::sequence()
            ->push(['data' => ['shop' => ['name' => 'Aura Store'], 'blogs' => ['nodes' => []]]], 200)
            ->push(['data' => ['articleCreate' => ['article' => ['id' => 'gid://shopify/Article/506', 'title' => 'Test', 'handle' => 'bai-viet-seo'], 'userErrors' => []]]], 200),

        // 7. Haravan Omni Content API
        'https://apis.haravan.com/web/blogs.json' => Http::response(['blogs' => [['id' => 1000888, 'title' => 'Tin tức']]], 200),
        'https://apis.haravan.com/web/blogs/1000888/articles.json' => Http::response(['article' => ['id' => 507, 'handle' => 'bai-viet-seo']], 201),
    ]);

    $platforms = [
        [
            'platform' => PublishingChannel::PLATFORM_WORDPRESS,
            'site_url' => 'https://demo-wp.vn',
            'credentials' => ['username' => 'admin', 'app_password' => 'abcd efgh ijkl mnop'],
            'config' => ['default_status' => 'publish'],
        ],
        [
            'platform' => PublishingChannel::PLATFORM_WORDPRESS_COM,
            'site_url' => 'myblog.wordpress.com',
            'credentials' => ['site_identifier' => 'myblog.wordpress.com', 'access_token' => 'wpcom_oauth_token_123'],
            'config' => ['default_status' => 'publish'],
        ],
        [
            'platform' => PublishingChannel::PLATFORM_GHOST,
            'site_url' => 'https://blog.ghostdemo.vn',
            'credentials' => ['admin_api_key' => '64f1a2b3c4d5e6f708192a3b:0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef'],
            'config' => ['default_status' => 'publish'],
        ],
        [
            'platform' => PublishingChannel::PLATFORM_WEBFLOW,
            'site_url' => 'https://webflowdemo.vn',
            'credentials' => ['api_token' => 'wf_token_1234567890'],
            'config' => ['collection_id' => 'col_abc123', 'default_status' => 'publish'],
        ],
        [
            'platform' => PublishingChannel::PLATFORM_WEBHOOK,
            'site_url' => 'https://hooks.mycustomcms.vn/publish',
            'credentials' => ['api_token' => 'wh_bearer_123', 'webhook_secret' => 'wh_secret_abc'],
            'config' => ['default_status' => 'publish'],
        ],
        [
            'platform' => PublishingChannel::PLATFORM_SHOPIFY,
            'site_url' => 'aura-store.myshopify.com',
            'credentials' => ['shop_domain' => 'aura-store.myshopify.com', 'access_token' => 'shpat_test_12345'],
            'config' => ['blog_id' => '123456', 'default_status' => 'publish'],
        ],
        [
            'platform' => PublishingChannel::PLATFORM_HARAVAN,
            'site_url' => 'https://aurashop.myharavan.com',
            'credentials' => ['access_token' => 'hrv_token_123456'],
            'config' => ['blog_id' => '1000888', 'default_status' => 'publish'],
        ],
    ];

    $headers = ['X-Workspace-Id' => (string) $workspace->id];

    foreach ($platforms as $p) {
        // 1. Create + Test Connection
        $createRes = $this->actingAs($user, 'sanctum')
            ->withHeaders($headers)
            ->postJson('/api/v1/publishing-channels', [
                'platform' => $p['platform'],
                'name' => "Channel {$p['platform']}",
                'site_url' => $p['site_url'],
                'credentials' => $p['credentials'],
                'config' => $p['config'],
                'test_on_save' => true,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('test_result.success', true)
            ->assertJsonPath('data.connection_status', 'connected');

        $channelId = $createRes->json('data.id');

        // 2. Publish Article
        $publishRes = $this->actingAs($user, 'sanctum')
            ->withHeaders($headers)
            ->postJson("/api/v1/articles/{$article->id}/publish-channel", [
                'publishing_channel_id' => $channelId,
                'status' => 'publish',
            ]);

        $publishRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.platform', $p['platform']);

        expect($publishRes->json('data.external_id'))->not->toBeEmpty();
    }
});
