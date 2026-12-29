<?php

namespace App\Actions\Publishing;

use App\Enums\ArticleStatus;
use App\Jobs\Publishing\PublishToWordPressJob;
use App\Models\Article;
use App\Services\Quality\PublishContentGateService;
use Lorisleiva\Actions\Concerns\AsAction;

class PushToWordPressAction
{
    use AsAction;

    public function handle(Article $article): void
    {
        if ($article->status !== ArticleStatus::APPROVED) {
            throw new \InvalidArgumentException('Article status must be approved before publishing.');
        }

        $gateResult = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: true);
        if (! $gateResult['passed']) {
            throw new \DomainException(implode(' ', $gateResult['blocking_errors']));
        }

        $wordpressSiteId = $article->wordpress_site_id;

        if (! $wordpressSiteId) {
            throw new \RuntimeException('No WordPress site assigned to this article.');
        }

        PublishToWordPressJob::dispatch($article->id, $wordpressSiteId)
            ->onQueue('publishing');
    }
}
