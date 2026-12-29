<?php

namespace App\Services\Publishing;

use App\Models\Article;
use App\Models\PublishingChannel;
use App\Services\Publishing\Contracts\PublishingDriverInterface;
use App\Services\Quality\PublishContentGateService;
use App\Services\Publishing\Drivers\CustomWebhookDriver;
use App\Services\Publishing\Drivers\GhostDriver;
use App\Services\Publishing\Drivers\HaravanDriver;
use App\Services\Publishing\Drivers\ShopifyDriver;
use App\Services\Publishing\Drivers\WebflowDriver;
use App\Services\Publishing\Drivers\WordPressComDriver;
use App\Services\Publishing\Drivers\WordPressSelfHostedDriver;
use InvalidArgumentException;

class PublishingChannelManager
{
    /**
     * @var array<string, PublishingDriverInterface>
     */
    private array $drivers = [];

    public function __construct(
        WordPressSelfHostedDriver $wordPressDriver,
        WordPressComDriver $wordPressComDriver,
        GhostDriver $ghostDriver,
        WebflowDriver $webflowDriver,
        CustomWebhookDriver $webhookDriver,
        ShopifyDriver $shopifyDriver,
        HaravanDriver $haravanDriver,
    ) {
        $this->drivers = [
            PublishingChannel::PLATFORM_WORDPRESS => $wordPressDriver,
            PublishingChannel::PLATFORM_WORDPRESS_COM => $wordPressComDriver,
            PublishingChannel::PLATFORM_GHOST => $ghostDriver,
            PublishingChannel::PLATFORM_WEBFLOW => $webflowDriver,
            PublishingChannel::PLATFORM_WEBHOOK => $webhookDriver,
            PublishingChannel::PLATFORM_SHOPIFY => $shopifyDriver,
            PublishingChannel::PLATFORM_HARAVAN => $haravanDriver,
        ];
    }

    public function driver(string $platform): PublishingDriverInterface
    {
        if (! isset($this->drivers[$platform])) {
            throw new InvalidArgumentException("Nền tảng xuất bản '{$platform}' chưa được hỗ trợ.");
        }

        return $this->drivers[$platform];
    }

    /**
     * Return catalog metadata for the 7 supported publishing platforms.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalog(): array
    {
        return [
            [
                'platform' => PublishingChannel::PLATFORM_WORDPRESS,
                'name' => 'WordPress',
                'category' => 'CMS tự lưu trữ',
                'description' => 'Kết nối trang WordPress bằng REST API và mật khẩu ứng dụng.',
            ],
            [
                'platform' => PublishingChannel::PLATFORM_WORDPRESS_COM,
                'name' => 'WordPress.com',
                'category' => 'CMS đám mây',
                'description' => 'Kết nối blog WordPress.com bằng REST API và mã truy cập OAuth2.',
            ],
            [
                'platform' => PublishingChannel::PLATFORM_GHOST,
                'name' => 'Ghost',
                'category' => 'CMS headless',
                'description' => 'Kết nối trang Ghost bằng Admin API và khóa API quản trị.',
            ],
            [
                'platform' => PublishingChannel::PLATFORM_WEBFLOW,
                'name' => 'Webflow',
                'category' => 'Trình xây dựng website',
                'description' => 'Kết nối trang Webflow bằng API token và ID Bộ sưu tập CMS.',
            ],
            [
                'platform' => PublishingChannel::PLATFORM_WEBHOOK,
                'name' => 'Trang web tùy chỉnh',
                'category' => 'Điểm cuối Webhook',
                'description' => 'Gửi nội dung blog hoàn chỉnh đến điểm cuối CMS, route API hoặc hệ thống tự động hóa của bạn.',
            ],
            [
                'platform' => PublishingChannel::PLATFORM_SHOPIFY,
                'name' => 'Shopify',
                'category' => 'API content thương mại',
                'description' => 'Tạo bài blog trực tiếp qua Shopify Admin GraphQL API.',
            ],
            [
                'platform' => PublishingChannel::PLATFORM_HARAVAN,
                'name' => 'Haravan',
                'category' => 'API content thương mại',
                'description' => 'Tạo bài blog trực tiếp qua Haravan Omni Content API.',
            ],
        ];
    }

    /**
     * @return array{success: bool, message: string, meta?: array<string, mixed>}
     */
    public function testConnection(PublishingChannel $channel): array
    {
        $result = $this->driver($channel->platform)->testConnection($channel);

        $channel->update([
            'connection_status' => $result['success'] ? 'connected' : 'error',
            'last_connected_at' => $result['success'] ? now() : $channel->last_connected_at,
            'last_error' => $result['success'] ? null : ($result['message'] ?? 'Connection failed'),
        ]);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{success: bool, external_id?: string|null, external_url?: string|null, message: string, raw?: array<string, mixed>}
     */
    public function publish(PublishingChannel $channel, Article $article, array $options = []): array
    {
        $gateResult = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: true);
        if (! $gateResult['passed']) {
            return [
                'success' => false,
                'message' => implode(' ', $gateResult['blocking_errors']),
                'blocking_errors' => $gateResult['blocking_errors'],
                'gate_result' => $gateResult,
            ];
        }

        $result = $this->driver($channel->platform)->publish($channel, $article, $options);

        if ($result['success']) {
            $channel->update([
                'connection_status' => 'connected',
                'last_connected_at' => now(),
                'last_error' => null,
            ]);

            if (! empty($result['external_url'])) {
                $article->update([
                    'published_url' => $result['external_url'],
                    'published_at' => now(),
                    'status' => ($options['status'] ?? 'publish') === 'publish' ? 'published' : $article->status,
                ]);
            }
        } else {
            $channel->update([
                'last_error' => $result['message'] ?? 'Publish failed',
            ]);
        }

        return $result;
    }
}
