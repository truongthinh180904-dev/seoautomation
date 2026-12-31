<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Services\Article\ArticleContentFormatter;
use Illuminate\Console\Command;

/**
 * Quét toàn bộ bài viết trong CSDL và xóa sạch các mã tham chiếu nội bộ
 * ([@Fact1], [Fact #1], [Source #1], [Citation #1]...) còn sót trong content, excerpt, faqs.
 */
class StripArticleInternalMarkersCommand extends Command
{
    protected $signature = 'articles:strip-internal-markers
        {--dry-run : Chỉ quét và báo cáo, không ghi đè CSDL}
        {--article= : Chỉ quét 1 article_id cụ thể}';

    protected $description = 'Quét các bài viết cũ và xóa sạch mã nội bộ ([@Fact...], [Fact #...], [Source #...])';

    public function handle(ArticleContentFormatter $formatter): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $articleId = $this->option('article');

        $query = Article::query()->orderBy('id');
        if ($articleId !== null && is_numeric($articleId)) {
            $query->whereKey((int) $articleId);
        }

        $scanned = 0;
        $affected = 0;
        $totalMarkersRemoved = 0;

        foreach ($query->cursor() as $article) {
            $scanned++;
            $content = (string) ($article->content ?? '');
            $excerpt = (string) ($article->excerpt ?? '');
            $faqs = is_array($article->faqs) ? $article->faqs : [];

            $foundInContent = ArticleContentFormatter::detectInternalMarkers($content);
            $foundInExcerpt = ArticleContentFormatter::detectInternalMarkers($excerpt);
            $foundInFaqs = [];
            foreach ($faqs as $faq) {
                if (is_array($faq)) {
                    $foundInFaqs = array_merge(
                        $foundInFaqs,
                        ArticleContentFormatter::detectInternalMarkers((string) ($faq['question'] ?? '')),
                        ArticleContentFormatter::detectInternalMarkers((string) ($faq['answer'] ?? ''))
                    );
                }
            }

            $allFound = array_values(array_unique(array_merge($foundInContent, $foundInExcerpt, $foundInFaqs)));
            if (empty($allFound)) {
                continue;
            }

            $affected++;
            $totalMarkersRemoved += count($allFound);
            $this->line(sprintf(
                'Article #%d [%s]: phát hiện %d loại mã (%s)',
                $article->id,
                is_object($article->status) ? $article->status->value : (string) $article->status,
                count($allFound),
                implode(', ', array_slice($allFound, 0, 8))
            ));

            if ($dryRun) {
                continue;
            }

            $cleanContent = ArticleContentFormatter::stripInternalMarkers($content);
            $cleanExcerpt = ArticleContentFormatter::stripInternalMarkers($excerpt);
            $cleanFaqs = array_map(static function ($faq) {
                if (! is_array($faq)) {
                    return $faq;
                }
                if (isset($faq['question'])) {
                    $faq['question'] = ArticleContentFormatter::stripInternalMarkers((string) $faq['question']);
                }
                if (isset($faq['answer'])) {
                    $faq['answer'] = ArticleContentFormatter::stripInternalMarkers((string) $faq['answer']);
                }

                return $faq;
            }, $faqs);

            $article->forceFill([
                'content' => $cleanContent,
                'excerpt' => $cleanExcerpt,
                'faqs' => $cleanFaqs,
                'word_count' => $formatter->wordCount($cleanContent),
            ])->save();
        }

        $modeLabel = $dryRun ? '[DRY-RUN]' : '[CLEANED]';
        $this->info("{$modeLabel} Đã quét {$scanned} bài viết; xử lý {$affected} bài chứa mã nội bộ ({$totalMarkersRemoved} nhóm mã).");

        return self::SUCCESS;
    }
}
