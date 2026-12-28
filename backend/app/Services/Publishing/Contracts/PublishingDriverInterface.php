<?php

namespace App\Services\Publishing\Contracts;

use App\Models\Article;
use App\Models\PublishingChannel;

interface PublishingDriverInterface
{
    public function platform(): string;

    /**
     * Test connectivity and authentication for the given channel.
     *
     * @return array{success: bool, message: string, meta?: array<string, mixed>}
     */
    public function testConnection(PublishingChannel $channel): array;

    /**
     * Publish an article to the target platform.
     *
     * @param  array<string, mixed>  $options
     * @return array{success: bool, external_id?: string|null, external_url?: string|null, message: string, raw?: array<string, mixed>}
     */
    public function publish(PublishingChannel $channel, Article $article, array $options = []): array;
}
