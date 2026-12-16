<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use Illuminate\Support\Facades\Http;

class WordPressSelfHostedDriver implements PublishingDriverInterface
{
    public function platform(): string
    {
        return PublishingChannel::PLATFORM_WORDPRESS;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $baseUrl = rtrim((string) $channel->site_url, '/');
        $creds = (array) ($channel->credentials ?? []);
        $username = (string) ($creds['username'] ?? '');
        $appPassword = (string) ($creds['app_password'] ?? '');

        if ($baseUrl === '' || $username === '' || $appPassword === '') {
            return ['success' => false, 'message' => 'Thiếu Site URL, Username hoặc Application Password.'];
        }

        $endpoint = str_contains($baseUrl, '/wp-json')
            ? rtrim($baseUrl, '/').'/wp/v2/users/me'
            : $baseUrl.'/wp-json/wp/v2/users/me';

        try {
            $response = Http::withOptions(['verify' => (bool) env('WP_HTTP_VERIFY_SSL', false)])
                ->timeout(15)
                ->withBasicAuth($username, $appPassword)
                ->acceptJson()
                ->get($endpoint);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Kết nối WordPress thành công.',
                    'meta' => ['user' => $response->json('name') ?? $username],
                ];
            }

            return [
                'success' => false,
                'message' => 'WordPress từ chối kết nối (HTTP '.$response->status().'): '.($response->json('message') ?? 'Kiểm tra lại Application Password.'),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi kết nối WordPress: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $baseUrl = rtrim((string) $channel->site_url, '/');
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $username = (string) ($creds['username'] ?? '');
        $appPassword = (string) ($creds['app_password'] ?? '');

        $endpoint = str_contains($baseUrl, '/wp-json')
            ? rtrim($baseUrl, '/').'/wp/v2/posts'
            : $baseUrl.'/wp-json/wp/v2/posts';

        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'draft');
        $payload = [
            'title' => (string) ($article->title ?? 'Untitled'),
            'content' => (string) ($article->content_html ?? $article->content ?? ''),
            'excerpt' => (string) ($article->meta_description ?? ''),
            'status' => in_array($status, ['publish', 'draft', 'pending', 'future'], true) ? $status : 'draft',
            'slug' => (string) ($article->slug ?? ''),
        ];

        if (! empty($config['default_category_id'])) {
            $payload['categories'] = [(int) $config['default_category_id']];
        }

        try {
            $response = Http::withOptions(['verify' => (bool) env('WP_HTTP_VERIFY_SSL', false)])
                ->timeout(30)
                ->withBasicAuth($username, $appPassword)
                ->acceptJson()
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'success' => true,
                    'external_id' => isset($data['id']) ? (string) $data['id'] : null,
                    'external_url' => isset($data['link']) ? (string) $data['link'] : null,
                    'message' => 'Đã xuất bản lên WordPress thành công.',
                    'raw' => is_array($data) ? $data : [],
                ];
            }

            return [
                'success' => false,
                'message' => 'Xuất bản WordPress thất bại (HTTP '.$response->status().'): '.($response->json('message') ?? $response->body()),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi xuất bản WordPress: '.$e->getMessage()];
        }
    }
}
