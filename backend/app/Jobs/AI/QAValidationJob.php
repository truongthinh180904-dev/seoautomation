<?php

namespace App\Jobs\AI;

use App\Agents\QAValidationAgent;
use App\Models\Article;
use App\Services\Article\ArticlePipelineService;
use App\Services\SEO\ArticleQualityReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class QAValidationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $backoff = [60, 180];

    public function __construct(public int $articleId)
    {
        $this->onQueue('ai-writing');
    }

    public function handle(
        QAValidationAgent $agent,
        ArticleQualityReportService $qualityReportService,
        ArticlePipelineService $pipeline
    ): void {
        $article = Article::with('keyword')->find($this->articleId);

        if (! $article) {
            return;
        }

        $pipeline->start($article, 'quality_check', 'AI đang kiểm tra chất lượng bài viết.');

        $keyword = $article->keyword->keyword ?? '';
        $wordCount = $article->word_count ?? 0;
        $density = 0;

        $rawHtml = (string) ($article->content ?? '');
        $plainText = trim(strip_tags($rawHtml));
        $contentLower = mb_strtolower($plainText);

        // Giữ marker heading để QA không "nhìn nhầm" thiếu H2/H3 sau khi strip_tags.
        $markedHtml = (string) preg_replace('/<h([23])\b[^>]*>(.*?)<\/h\1>/is', "\n[H$1] $2\n", $rawHtml);
        $qaText = trim(strip_tags($markedHtml));
        if (! empty($keyword) && $wordCount > 0) {
            $keywordCount = substr_count($contentLower, mb_strtolower($keyword));
            $density = ($keywordCount / $wordCount) * 100;
        }

        $h1Count = preg_match_all('/<h1\b/i', $rawHtml) ?: 0;
        $h2Count = preg_match_all('/<h2\b/i', $rawHtml) ?: 0;
        $h3Count = preg_match_all('/<h3\b/i', $rawHtml) ?: 0;
        $tableCount = preg_match_all('/<table\b/i', $rawHtml) ?: 0;
        $listCount = preg_match_all('/<(ul|ol)\b/i', $rawHtml) ?: 0;
        $linkCount = preg_match_all('/<a\s[^>]*href=/i', $rawHtml) ?: 0;
        $imgCount = preg_match_all('/<img\b/i', $rawHtml) ?: 0;
        $imgWithAltCount = preg_match_all('/<img\b[^>]*\balt\s*=\s*["\'][^"\']+["\']/i', $rawHtml) ?: 0;

        $articleData = [
            'keyword' => $keyword,
            'title' => $article->title,
            'seo_title' => $article->seo_title,
            'seo_title_length' => mb_strlen($article->seo_title ?? ''),
            'seo_description' => $article->seo_description,
            'seo_description_length' => mb_strlen($article->seo_description ?? ''),
            'word_count' => $wordCount,
            'keyword_density_percentage' => round($density, 2),
            'has_faqs' => ! empty($article->faqs),
            'structure' => [
                'h1_in_body' => $h1Count,
                'h2_count' => $h2Count,
                'h3_count' => $h3Count,
                'table_count' => $tableCount,
                'list_count' => $listCount,
                'link_count' => $linkCount,
                'image_count' => $imgCount,
                'images_missing_alt' => max(0, $imgCount - $imgWithAltCount),
            ],
            'full_content' => mb_substr(trim((string) preg_replace('/[ \t\r\f\v]+/u', ' ', preg_replace('/\n\s*\n+/u', "\n", $qaText))), 0, 14000),
        ];

        $context = [
            'article_data' => $articleData,
            'tenant_id' => $article->tenant_id,
            'workspace_id' => $article->workspace_id,
            'article_id' => $article->id,
            'keyword_id' => $article->keyword_id,
        ];

        $result = $agent->execute($context);

        if ($result->success) {
            $data = $result->data;
            $report = $data['qa_report'] ?? [];

            if (isset($data['score']) && is_numeric($data['score'])) {
                // Combine algorithmic score with AI score (average or override)
                // We use AI override here
                $article->seo_score = $data['score'];
                $article->save();
            }

            $qualityReportService->generate($article->fresh(['keyword', 'wordpressSite']));
            $pipeline->complete($article->fresh(), 'quality_check', 'Đã kiểm tra chất lượng bài viết.');

            Log::info("QA Validation Report for Article {$article->id}: ".json_encode($report));
        } else {
            $pipeline->fail($article, 'quality_check', $result->error ?? 'QA Validation Agent failed.');
            Log::warning("QA Validation Agent failed for Article {$article->id}: ".$result->error);
        }
    }

    public function failed(Throwable $exception): void
    {
        if ($article = Article::find($this->articleId)) {
            app(ArticlePipelineService::class)->fail($article, 'quality_check', $exception->getMessage());
        }
    }
}
