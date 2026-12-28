<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use App\Services\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;

class CustomWebhookDriver implements PublishingDriverInterface
{
    public function __construct(
        private readonly UrlSafetyValidator $urlValidator
    ) {}

    public function platform(): string
    {
        return PublishingChannel::PLATFORM_WEBHOOK;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $url = trim((string) $channel->site_url);
        if ($url === '') {
            return ['success' => false, 'message' => 'Thiếu Webhook Endpoint URL.'];
        }

        if (! $this->isSafeUrl($url)) {
            return ['success' => false, 'message' => 'URL Webhook không hợp lệ hoặc không được phép truy cập (SSRF protection).'];
        }

        $payload = [
            'event' => 'auraseo.ping',
            'timestamp' => now()->toIso8601String(),
            'channel' => [
                'id' => $channel->id,
                'name' => $channel->name,
                'platform' => $channel->platform,
            ],
        ];

        try {
            $response = Http::timeout(15)
                ->withHeaders($this->buildHeaders($channel, $payload))
                ->acceptJson()
                ->post($url, $payload);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Webhook phản hồi thành công (HTTP '.$response->status().').',
                    'meta' => ['status' => $response->status()],
                ];
            }

            return [
                'success' => false,
                'message' => 'Webhook trả về lỗi HTTP '.$response->status().'.',
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi gọi Webhook: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $url = trim((string) $channel->site_url);
        if ($url === '' || ! $this->isSafeUrl($url)) {
            return ['success' => false, 'message' => 'Webhook URL không hợp lệ hoặc bị chặn bởi chính sách bảo mật.'];
        }

        $config = (array) ($channel->config ?? []);
        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'publish');

        $payload = [
            'event' => 'article.published',
            'timestamp' => now()->toIso8601String(),
            'status' => $status,
            'article' => [
                'id' => $article->id,
                'title' => (string) ($article->title ?? ''),
                'slug' => (string) ($article->slug ?? ''),
                'meta_title' => (string) ($article->meta_title ?? $article->title ?? ''),
                'meta_description' => (string) ($article->meta_description ?? ''),
                'content_html' => (string) ($article->content_html ?? $article->content ?? ''),
                'featured_image_url' => $article->featured_image_url,
                'seo_score' => $article->seo_score,
                'word_count' => $article->word_count,
                'tags' => $options['tags'] ?? [],
            ],
        ];

        try {
            $response = Http::timeout(30)
                ->withHeaders($this->buildHeaders($channel, $payload))
                ->acceptJson()
                ->post($url, $payload);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'success' => true,
                    'external_id' => is_array($data) ? (string) ($data['id'] ?? $data['post_id'] ?? $data['data']['id'] ?? '') ?: null : null,
                    'external_url' => is_array($data) ? (string) ($data['url'] ?? $data['link'] ?? $data['data']['url'] ?? '') ?: null : null,
                    'message' => 'Đã gửi bài viết tới Webhook thành công (HTTP '.$response->status().').',
                    'raw' => is_array($data) ? $data : ['status' => $response->status()],
                ];
            }

            return [
                'success' => false,
                'message' => 'Webhook từ chối dữ liệu (HTTP '.$response->status().'): '.$response->body(),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi gửi Webhook: '.$e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function buildHeaders(PublishingChannel $channel, array $payload): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $headers = [
            'Content-Type' => 'application/json',
            'X-AuraSEO-Event' => (string) ($payload['event'] ?? 'article.published'),
        ];

        if (! empty($creds['api_token'])) {
            $headers['Authorization'] = 'Bearer '.(string) $creds['api_token'];
        }

        if (! empty($creds['webhook_secret'])) {
            $json = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers['X-AuraSEO-Signature'] = 'sha256='.hash_hmac('sha256', $json, (string) $creds['webhook_secret']);
        }

        if (! empty($config['custom_headers']) && is_array($config['custom_headers'])) {
            foreach ($config['custom_headers'] as $k => $v) {
                if (is_string($k) && is_string($v) && trim($k) !== '') {
                    $headers[trim($k)] = $v;
                }
            }
        }

        return $headers;
    }

    private function isSafeUrl(string $url): bool
    {
        if (method_exists($this->urlValidator, 'isSafe')) {
            return (bool) $this->urlValidator->isSafe($url);
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https?://#i', $url) === 1;
    }
}
