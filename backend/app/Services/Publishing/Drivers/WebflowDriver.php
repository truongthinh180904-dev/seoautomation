<?php

namespace App\Services\Publishing\Drivers;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use Illuminate\Support\Facades\Http;

class WebflowDriver implements PublishingDriverInterface
{
    public function platform(): string
    {
        return PublishingChannel::PLATFORM_WEBFLOW;
    }

    public function testConnection(PublishingChannel $channel): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $apiToken = (string) ($creds['api_token'] ?? '');
        $collectionId = (string) ($config['collection_id'] ?? '');

        if ($apiToken === '' || $collectionId === '') {
            return ['success' => false, 'message' => 'Thiếu Webflow API Token hoặc CMS Collection ID.'];
        }

        try {
            $response = Http::timeout(15)
                ->withToken($apiToken)
                ->acceptJson()
                ->get("https://api.webflow.com/v2/collections/{$collectionId}");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Kết nối Webflow CMS thành công.',
                    'meta' => ['collection' => $response->json('displayName') ?? $collectionId],
                ];
            }

            return [
                'success' => false,
                'message' => 'Webflow từ chối kết nối (HTTP '.$response->status().'): '.($response->json('message') ?? 'Kiểm tra API Token và Collection ID.'),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi kết nối Webflow: '.$e->getMessage()];
        }
    }

    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $creds = (array) ($channel->credentials ?? []);
        $config = (array) ($channel->config ?? []);
        $apiToken = (string) ($creds['api_token'] ?? '');
        $collectionId = (string) ($config['collection_id'] ?? '');
        $status = (string) ($options['status'] ?? $config['default_status'] ?? 'draft');
        $isLive = $status === 'publish';

        $bodyField = (string) ($config['body_field_slug'] ?? 'post-body');
        $summaryField = (string) ($config['summary_field_slug'] ?? 'post-summary');

        $fieldData = [
            'name' => (string) ($article->title ?? 'Untitled'),
            'slug' => (string) ($article->slug ?? ''),
            $bodyField => (string) ($article->content_html ?? $article->content ?? ''),
        ];

        if (! empty($article->meta_description)) {
            $fieldData[$summaryField] = (string) $article->meta_description;
        }

        $endpoint = $isLive
            ? "https://api.webflow.com/v2/collections/{$collectionId}/items/live"
            : "https://api.webflow.com/v2/collections/{$collectionId}/items";

        try {
            $response = Http::timeout(30)
                ->withToken($apiToken)
                ->acceptJson()
                ->post($endpoint, [
                    'isArchived' => false,
                    'isDraft' => ! $isLive,
                    'fieldData' => $fieldData,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $baseUrl = rtrim((string) $channel->site_url, '/');
                $slug = (string) ($data['fieldData']['slug'] ?? $article->slug ?? '');

                return [
                    'success' => true,
                    'external_id' => isset($data['id']) ? (string) $data['id'] : null,
                    'external_url' => $baseUrl !== '' && $slug !== '' ? "{$baseUrl}/{$slug}" : null,
                    'message' => 'Đã tạo bài viết trên Webflow CMS thành công.',
                    'raw' => is_array($data) ? $data : [],
                ];
            }

            return [
                'success' => false,
                'message' => 'Xuất bản Webflow thất bại (HTTP '.$response->status().'): '.($response->json('message') ?? $response->body()),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Lỗi xuất bản Webflow: '.$e->getMessage()];
        }
    }
}
