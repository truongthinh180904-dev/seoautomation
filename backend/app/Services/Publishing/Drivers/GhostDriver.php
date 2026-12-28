<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use Illuminate\Support\Facades\Http;

class GhostDriver implements PublishingDriverInterface
{
    public function platform(): string
    {
        return PublishingChannel::PLATFORM_GHOST;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $baseUrl = rtrim((string) $channel->site_url, '/');
        $creds = (array) ($channel->credentials ?? []);
        $adminApiKey = (string) ($creds['admin_api_key'] ?? '');

        if ($baseUrl === '' || ! str_contains($adminApiKey, ':')) {
            return ['success' => false, 'message' => 'Thiếu Ghost URL hoặc Admin API Key (định dạng id:secret).'];
        }

        try {
            $jwt = $this->generateAdminJwt($adminApiKey);
            $response = Http::timeout(15)
                ->withHeaders(['Authorization' => "Ghost {$jwt}"])
                ->acceptJson()
                ->get("{$baseUrl}/ghost/api/admin/site/");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Kết nối Ghost CMS thành công.',
                    'meta' => ['title' => $response->json('site.title') ?? $baseUrl],
                ];
            }

            return [
                'success' => false,
                'message' => 'Ghost từ chối kết nối (HTTP '.$response->status().'): '.($response->json('errors.0.message') ?? 'Kiểm tra lại Admin API Key.'),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi kết nối Ghost: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $baseUrl = rtrim((string) $channel->site_url, '/');
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $adminApiKey = (string) ($creds['admin_api_key'] ?? '');

        if ($baseUrl === '' || ! str_contains($adminApiKey, ':')) {
            return ['success' => false, 'message' => 'Cấu hình Ghost Admin API Key không hợp lệ.'];
        }

        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'draft');
        $ghostStatus = $status === 'publish' ? 'published' : 'draft';

        try {
            $jwt = $this->generateAdminJwt($adminApiKey);
            $post = [
                'title' => (string) ($article->title ?? 'Untitled'),
                'slug' => (string) ($article->slug ?? ''),
                'html' => (string) ($article->content_html ?? $article->content ?? ''),
                'status' => $ghostStatus,
                'meta_title' => (string) ($article->meta_title ?? $article->title ?? ''),
                'meta_description' => (string) ($article->meta_description ?? ''),
            ];

            if (! empty($article->featured_image_url)) {
                $post['feature_image'] = (string) $article->featured_image_url;
            }

            $response = Http::timeout(30)
                ->withHeaders(['Authorization' => "Ghost {$jwt}"])
                ->acceptJson()
                ->post("{$baseUrl}/ghost/api/admin/posts/?source=html", [
                    'posts' => [$post],
                ]);

            if ($response->successful()) {
                $created = $response->json('posts.0') ?? [];

                return [
                    'success' => true,
                    'external_id' => isset($created['id']) ? (string) $created['id'] : null,
                    'external_url' => isset($created['url']) ? (string) $created['url'] : null,
                    'message' => 'Đã xuất bản lên Ghost CMS thành công.',
                    'raw' => is_array($created) ? $created : [],
                ];
            }

            return [
                'success' => false,
                'message' => 'Xuất bản Ghost thất bại (HTTP '.$response->status().'): '.($response->json('errors.0.message') ?? $response->body()),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi xuất bản Ghost: '.$e->getMessage()];
        }
    }

    /**
     * Build HS256 JWT required by Ghost Admin API.
     */
    private function generateAdminJwt(string $adminApiKey): string
    {
        [$id, $secretHex] = explode(':', $adminApiKey, 2);
        $secretBin = hex2bin($secretHex);
        if ($secretBin === false) {
            throw new \InvalidArgumentException('Ghost Admin API secret phải là chuỗi hex hợp lệ.');
        }

        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => $id]));
        $payload = $this->base64UrlEncode((string) json_encode([
            'iat' => $now,
            'exp' => $now + 300,
            'aud' => '/admin/',
        ]));

        $signature = $this->base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $secretBin, true));

        return "{$header}.{$payload}.{$signature}";
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
