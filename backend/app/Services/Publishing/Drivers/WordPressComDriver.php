<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use Illuminate\Support\Facades\Http;

class WordPressComDriver implements PublishingDriverInterface
{
    public function platform(): string
    {
        return PublishingChannel::PLATFORM_WORDPRESS_COM;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $siteId = $this->resolveSiteIdentifier($channel, $creds);
        $token = (string) ($creds['access_token'] ?? '');

        if ($siteId === '' || $token === '') {
            return ['success' => false, 'message' => 'Thiếu tên miền/Site ID WordPress.com hoặc OAuth2 Access Token.'];
        }

        try {
            $response = Http::timeout(15)
                ->withToken($token)
                ->acceptJson()
                ->get("https://public-api.wordpress.com/rest/v1.1/sites/{$siteId}");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Kết nối WordPress.com thành công.',
                    'meta' => ['site_name' => $response->json('name') ?? $siteId],
                ];
            }

            return [
                'success' => false,
                'message' => 'WordPress.com từ chối kết nối (HTTP '.$response->status().'): '.($response->json('message') ?? 'Token không hợp lệ.'),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi kết nối WordPress.com: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $siteId = $this->resolveSiteIdentifier($channel, $creds);
        $token = (string) ($creds['access_token'] ?? '');
        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'draft');

        try {
            $response = Http::timeout(30)
                ->withToken($token)
                ->acceptJson()
                ->post("https://public-api.wordpress.com/rest/v1.1/sites/{$siteId}/posts/new", [
                    'title' => (string) ($article->title ?? 'Untitled'),
                    'content' => (string) ($article->content_html ?? $article->content ?? ''),
                    'excerpt' => (string) ($article->meta_description ?? ''),
                    'slug' => (string) ($article->slug ?? ''),
                    'status' => in_array($status, ['publish', 'draft', 'pending', 'private'], true) ? $status : 'draft',
                ]);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'success' => true,
                    'external_id' => isset($data['ID']) ? (string) $data['ID'] : null,
                    'external_url' => isset($data['URL']) ? (string) $data['URL'] : null,
                    'message' => 'Đã xuất bản lên WordPress.com thành công.',
                    'raw' => is_array($data) ? $data : [],
                ];
            }

            return [
                'success' => false,
                'message' => 'Xuất bản WordPress.com thất bại (HTTP '.$response->status().'): '.($response->json('message') ?? $response->body()),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi xuất bản WordPress.com: '.$e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $creds
     */
    private function resolveSiteIdentifier(PublishingChannel $channel, array $creds): string
    {
        $raw = (string) ($creds['site_identifier'] ?? $channel->site_url ?? '');
        $raw = preg_replace('#^https?://#i', '', trim($raw)) ?? '';

        return rtrim($raw, '/');
    }
}
