<?php

namespace App\Services\WordPress;

use App\Models\Article;
use App\Models\WordPressSite;
use App\Services\Quality\PublishContentGateService;

class WordPressPreflightCheckService
{
    public function __construct(
        protected WordPressPublishService $publishService,
        protected ?PublishContentGateService $contentGate = null
    ) {
        $this->contentGate = $this->contentGate ?? app(PublishContentGateService::class);
    }

    public function runAll(Article $article, WordPressSite $site): array
    {
        $checks = [
            $this->checkContentNotEmpty($article),
            $this->checkContentNotPlaceholder($article),
            $this->checkConnection($site),
            $this->checkSeoScoreThreshold($article),
            $this->checkMediaReady($article),
        ];

        $gateResult = $this->contentGate->evaluate($article, requireSystemApproval: true);
        foreach ($gateResult['checks'] as $gateCheck) {
            $checks[] = $gateCheck;
        }

        return [
            'passed' => collect($checks)->every(fn ($check) => $check['passed']),
            'checks' => $checks,
        ];
    }

    protected function checkConnection(WordPressSite $site): array
    {
        return [
            'key' => 'wordpress_connection',
            'passed' => $this->publishService->testConnection($site),
            'message' => 'WordPress connection/auth check',
        ];
    }

    protected function checkContentNotEmpty(Article $article): array
    {
        return [
            'key' => 'content_not_empty',
            'passed' => trim(strip_tags((string) $article->content)) !== '',
            'message' => 'Article content is not empty',
        ];
    }

    protected function checkContentNotPlaceholder(Article $article): array
    {
        $content = (string) $article->content;
        $isPlaceholder = (bool) preg_match(
            '/nội dung đang được khởi tạo hàng loạt|nội dung đang được (?:tạo|viết|khởi tạo)|lorem ipsum|\bplaceholder\b|\bTODO\b|\bTBD\b|\[insert\s+[^\]]+\]/iu',
            $content
        );

        return [
            'key' => 'content_not_placeholder',
            'passed' => ! $isPlaceholder,
            'message' => 'Article content does not contain placeholder text',
        ];
    }

    protected function checkSeoScoreThreshold(Article $article): array
    {
        $minScore = (int) config('quality.min_seo_score', 70);

        return [
            'key' => 'seo_score_threshold',
            'passed' => $article->seo_score !== null && $article->seo_score >= $minScore,
            'message' => "SEO score must be present and at least {$minScore}",
        ];
    }

    protected function checkMediaReady(Article $article): array
    {
        $required = (bool) config('quality.featured_image_required', false);

        return [
            'key' => 'featured_image',
            'passed' => ! $required || filled($article->featured_image_url) || filled($article->image_assets),
            'message' => 'Featured image is available when required',
        ];
    }
}
