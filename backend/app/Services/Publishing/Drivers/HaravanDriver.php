<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use Illuminate\Support\Facades\Http;

class HaravanDriver implements PublishingDriverInterface
{
    private const DEFAULT_API_BASE = 'https://apis.haravan.com/web';

    public function platform(): string
    {
        return PublishingChannel::PLATFORM_HARAVAN;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $accessToken = (string) ($creds['access_token'] ?? '');
        $apiBase = rtrim((string) ($config['api_base_url'] ?? self::DEFAULT_API_BASE), '/');

        if ($accessToken === '') {
            return ['success' => false, 'message' => 'Thiếu Haravan Omni Access Token.'];
        }

        try {
            $response = Http::timeout(15)
                ->withToken($accessToken)
                ->acceptJson()
                ->get("{$apiBase}/blogs.json");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Kết nối Haravan Omni Content API thành công.',
                    'meta' => ['blogs' => $response->json('blogs') ?? []],
                ];
            }

            return [
                'success' => false,
                'message' => 'Haravan từ chối kết nối (HTTP '.$response->status().'): '.($response->json('errors') ?? 'Kiểm tra lại Access Token.'),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi kết nối Haravan: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $accessToken = (string) ($creds['access_token'] ?? '');
        $blogId = (string) ($options['blog_id'] ?? $config['blog_id'] ?? '');
        $apiBase = rtrim((string) ($config['api_base_url'] ?? self::DEFAULT_API_BASE), '/');

        if ($accessToken === '' || $blogId === '') {
            return ['success' => false, 'message' => 'Thiếu Haravan Access Token hoặc Blog ID.'];
        }

        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'draft');
        $isPublished = $status === 'publish';

        $articleData = [
            'title' => (string) ($article->title ?? 'Untitled'),
            'author' => (string) ($config['author_name'] ?? 'Admin'),
            'body_html' => (string) ($article->content_html ?? $article->content ?? ''),
            'summary_html' => (string) ($article->meta_description ?? ''),
            'handle' => (string) ($article->slug ?? ''),
            'published' => $isPublished,
        ];

        if (! empty($article->featured_image_url)) {
            $articleData['image'] = ['src' => (string) $article->featured_image_url];
        }

        try {
            $response = Http::timeout(30)
                ->withToken($accessToken)
                ->acceptJson()
                ->post("{$apiBase}/blogs/{$blogId}/articles.json", [
                    'article' => $articleData,
                ]);

            if ($response->successful()) {
                $created = $response->json('article') ?? [];
                $siteUrl = rtrim((string) $channel->site_url, '/');
                $handle = (string) ($created['handle'] ?? $article->slug ?? '');

                return [
                    'success' => true,
                    'external_id' => isset($created['id']) ? (string) $created['id'] : null,
                    'external_url' => $siteUrl !== '' && $handle !== '' ? "{$siteUrl}/blogs/news/{$handle}" : null,
                    'message' => 'Đã tạo bài blog trên Haravan thành công.',
                    'raw' => is_array($created) ? $created : [],
                ];
            }

            return [
                'success' => false,
                'message' => 'Xuất bản Haravan thất bại (HTTP '.$response->status().'): '.$response->body(),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi xuất bản Haravan: '.$e->getMessage()];
        }
    }
}
