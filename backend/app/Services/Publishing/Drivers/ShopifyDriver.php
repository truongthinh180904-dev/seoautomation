<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use Illuminate\Support\Facades\Http;

class ShopifyDriver implements PublishingDriverInterface
{
    private const API_VERSION = '2025-01';

    public function platform(): string
    {
        return PublishingChannel::PLATFORM_SHOPIFY;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $shop = $this->normalizeShopDomain($channel);
        $creds = (array) ($channel->credentials ?? []);
        $accessToken = (string) ($creds['access_token'] ?? '');

        if ($shop === '' || $accessToken === '') {
            return ['success' => false, 'message' => 'Thiếu tên miền Shopify (*.myshopify.com) hoặc Admin Access Token.'];
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders(['X-Shopify-Access-Token' => $accessToken])
                ->acceptJson()
                ->post("https://{$shop}/admin/api/".self::API_VERSION.'/graphql.json', [
                    'query' => '{ shop { name primaryDomain { url } } blogs(first: 10) { nodes { id title handle } } }',
                ]);

            if ($response->successful() && empty($response->json('errors'))) {
                return [
                    'success' => true,
                    'message' => 'Kết nối Shopify Admin GraphQL API thành công.',
                    'meta' => [
                        'shop_name' => $response->json('data.shop.name') ?? $shop,
                        'blogs' => $response->json('data.blogs.nodes') ?? [],
                    ],
                ];
            }

            return [
                'success' => false,
                'message' => 'Shopify từ chối kết nối (HTTP '.$response->status().'): '.($response->json('errors.0.message') ?? 'Kiểm tra lại Admin Access Token.'),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi kết nối Shopify: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $shop = $this->normalizeShopDomain($channel);
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $accessToken = (string) ($creds['access_token'] ?? '');
        $blogId = (string) ($options['blog_id'] ?? $config['blog_id'] ?? '');

        if ($shop === '' || $accessToken === '' || $blogId === '') {
            return ['success' => false, 'message' => 'Thiếu Shop domain, Admin Access Token hoặc Blog ID của Shopify.'];
        }

        if (! str_starts_with($blogId, 'gid://')) {
            $blogId = "gid://shopify/Blog/{$blogId}";
        }

        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'draft');
        $isPublished = $status === 'publish';

        $mutation = <<<'GRAPHQL'
mutation CreateArticle($article: ArticleCreateInput!) {
  articleCreate(article: $article) {
    article {
      id
      title
      handle
    }
    userErrors {
      field
      message
    }
  }
}
GRAPHQL;

        $articleInput = [
            'blogId' => $blogId,
            'title' => (string) ($article->title ?? 'Untitled'),
            'handle' => (string) ($article->slug ?? ''),
            'body' => (string) ($article->content_html ?? $article->content ?? ''),
            'summary' => (string) ($article->meta_description ?? ''),
            'isPublished' => $isPublished,
        ];

        if (! empty($config['author_name'])) {
            $articleInput['author'] = ['name' => (string) $config['author_name']];
        }

        if (! empty($article->featured_image_url)) {
            $articleInput['image'] = [
                'url' => (string) $article->featured_image_url,
                'altText' => (string) ($article->title ?? ''),
            ];
        }

        try {
            $response = Http::timeout(30)
                ->withHeaders(['X-Shopify-Access-Token' => $accessToken])
                ->acceptJson()
                ->post("https://{$shop}/admin/api/".self::API_VERSION.'/graphql.json', [
                    'query' => $mutation,
                    'variables' => ['article' => $articleInput],
                ]);

            $userErrors = $response->json('data.articleCreate.userErrors') ?? [];
            if ($response->successful() && empty($response->json('errors')) && empty($userErrors)) {
                $created = $response->json('data.articleCreate.article') ?? [];
                $handle = (string) ($created['handle'] ?? $article->slug ?? '');

                return [
                    'success' => true,
                    'external_id' => isset($created['id']) ? (string) $created['id'] : null,
                    'external_url' => $handle !== '' ? "https://{$shop}/blogs/news/{$handle}" : null,
                    'message' => 'Đã tạo bài viết trên Shopify thành công.',
                    'raw' => is_array($created) ? $created : [],
                ];
            }

            $errMsg = $userErrors[0]['message'] ?? $response->json('errors.0.message') ?? $response->body();

            return [
                'success' => false,
                'message' => 'Xuất bản Shopify thất bại: '.$errMsg,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi xuất bản Shopify: '.$e->getMessage()];
        }
    }

    private function normalizeShopDomain(PublishingChannel $channel): string
    {
        $creds = (array) ($channel->credentials ?? []);
        $raw = (string) ($creds['shop_domain'] ?? $channel->site_url ?? '');
        $raw = preg_replace('#^https?://#i', '', trim($raw)) ?? '';

        return rtrim($raw, '/');
    }
}
