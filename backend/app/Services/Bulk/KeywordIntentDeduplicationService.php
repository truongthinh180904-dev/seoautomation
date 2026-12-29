<?php

namespace App\Services\Bulk;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\BulkBatchItem;
use Illuminate\Support\Str;

/**
 * Chống trùng từ khóa và search intent trong cùng Website / Lô sản xuất,
 * áp dụng cả trước khi đưa vào pipeline lẫn sau khi tự động đổi tiêu đề.
 */
class KeywordIntentDeduplicationService
{
    /**
     * @var array<int, string>
     */
    protected const NOISE_TOKENS = [
        'la', 'gi', 'nhu', 'the', 'nao', 'o', 'dau', 'tot', 'nhat', 'uy', 'tin', 'moi', 'chi', 'tiet',
        'huong', 'dan', 'kinh', 'nghiem', 'danh', 'gia', 'review', 'top', 'va', 'cho', 'cua', 'tai',
        'nam', 'hien', 'nay', 'gia', 're', 'chuan', 'an', 'toan', 'bai', 'viet',
    ];

    /**
     * Tìm bản ghi trùng từ khóa hoặc trùng (chủ đề chuẩn hóa + search intent) trong cùng website.
     *
     * @return array{type: string, id: int, matched_text: string, similarity: float, reason: string}|null
     */
    public function findDuplicate(
        int $websiteId,
        string $keywordOrTitle,
        ?string $searchIntent = null,
        ?int $excludeArticleId = null,
        ?int $excludeBatchItemId = null
    ): ?array {
        $normalizedIntent = $this->normalizeIntent($searchIntent, $keywordOrTitle);
        $targetTokens = $this->extractCoreTokens($keywordOrTitle);
        $targetExact = $this->normalizeExact($keywordOrTitle);

        if ($targetExact === '') {
            return null;
        }

        // 1. Kiểm tra kho bài viết hiện có của website (trừ FAILED)
        $articles = Article::query()
            ->where('website_id', $websiteId)
            ->where('status', '!=', ArticleStatus::FAILED)
            ->when($excludeArticleId, fn ($q) => $q->where('id', '!=', $excludeArticleId))
            ->get(['id', 'title', 'focus_keyword', 'search_intent', 'pipeline_status']);

        foreach ($articles as $article) {
            $candidates = array_filter([
                (string) $article->focus_keyword,
                (string) $article->title,
                (string) data_get($article->pipeline_status, 'autonomous_rewrite.rewritten_title', ''),
            ]);

            $existingIntent = $this->normalizeIntent(
                (string) ($article->search_intent ?: data_get($article->pipeline_status, 'autonomous_rewrite.rewritten_intent', '')),
                (string) ($article->focus_keyword ?: $article->title)
            );

            foreach ($candidates as $cand) {
                $match = $this->compareCandidate($targetExact, $targetTokens, $normalizedIntent, $cand, $existingIntent);
                if ($match !== null) {
                    return [
                        'type' => 'article',
                        'id' => (int) $article->id,
                        'matched_text' => $cand,
                        'similarity' => $match['similarity'],
                        'reason' => $match['reason'],
                    ];
                }
            }
        }

        // 2. Kiểm tra các item đang chạy / chờ / hoàn tất trong bulk_batch_items của cùng website
        $batchItems = BulkBatchItem::query()
            ->where('website_id', $websiteId)
            ->whereIn('status', [
                BulkBatchItem::STATUS_PENDING,
                BulkBatchItem::STATUS_DISPATCHED,
                BulkBatchItem::STATUS_COMPLETED,
            ])
            ->when($excludeBatchItemId, fn ($q) => $q->where('id', '!=', $excludeBatchItemId))
            ->get(['id', 'original_keyword', 'effective_keyword', 'rewritten_title', 'original_intent', 'rewritten_intent']);

        foreach ($batchItems as $item) {
            $candidates = array_filter([
                (string) $item->original_keyword,
                (string) $item->effective_keyword,
                (string) $item->rewritten_title,
            ]);

            $existingIntent = $this->normalizeIntent(
                (string) ($item->rewritten_intent ?: $item->original_intent),
                (string) ($item->rewritten_title ?: $item->effective_keyword ?: $item->original_keyword)
            );

            foreach ($candidates as $cand) {
                $match = $this->compareCandidate($targetExact, $targetTokens, $normalizedIntent, $cand, $existingIntent);
                if ($match !== null) {
                    return [
                        'type' => 'batch_item',
                        'id' => (int) $item->id,
                        'matched_text' => $cand,
                        'similarity' => $match['similarity'],
                        'reason' => $match['reason'],
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Suy luận search intent chuẩn hóa nếu chưa được truyền rõ.
     */
    public function normalizeIntent(?string $intent, string $text): string
    {
        $clean = strtolower(trim((string) $intent));
        if (in_array($clean, ['informational', 'commercial', 'transactional', 'navigational'], true)) {
            return $clean;
        }

        $lower = mb_strtolower($text, 'UTF-8');
        if (preg_match('/\b(mua|đặt lịch|đăng ký|báo giá|bảng giá|giá bao nhiêu|chi phí)\b/iu', $lower)) {
            return 'transactional';
        }
        if (preg_match('/\b(top\s*\d*|so sánh|review|đánh giá|tốt nhất|nên chọn|uy tín)\b/iu', $lower)) {
            return 'commercial';
        }

        return 'informational';
    }

    /**
     * @param  array<int, string>  $targetTokens
     * @return array{similarity: float, reason: string}|null
     */
    protected function compareCandidate(
        string $targetExact,
        array $targetTokens,
        string $targetIntent,
        string $candidateText,
        string $candidateIntent
    ): ?array {
        $candExact = $this->normalizeExact($candidateText);
        if ($candExact === '') {
            return null;
        }

        if ($targetExact === $candExact) {
            return [
                'similarity' => 1.0,
                'reason' => 'Trùng chính xác từ khóa/tiêu đề đã có.',
            ];
        }

        $candTokens = $this->extractCoreTokens($candidateText);
        $similarity = $this->jaccardSimilarity($targetTokens, $candTokens);

        if ($similarity >= 0.80 && $targetIntent === $candidateIntent) {
            return [
                'similarity' => $similarity,
                'reason' => "Trùng chủ đề và search intent ({$targetIntent}, độ tương đồng ".round($similarity * 100).'%).',
            ];
        }

        if ($similarity >= 0.90) {
            return [
                'similarity' => $similarity,
                'reason' => 'Trùng chủ đề cốt lõi (độ tương đồng '.round($similarity * 100).'%).',
            ];
        }

        return null;
    }

    public function normalizeExact(string $text): string
    {
        $ascii = strtolower(Str::ascii($text));
        $ascii = (string) preg_replace('/\b20\d{2}\b/', ' ', $ascii);
        $ascii = (string) preg_replace('/[^a-z0-9]+/', ' ', $ascii);

        return trim((string) preg_replace('/\s+/', ' ', $ascii));
    }

    /**
     * @return array<int, string>
     */
    public function extractCoreTokens(string $text): array
    {
        $normalized = $this->normalizeExact($text);
        if ($normalized === '') {
            return [];
        }

        $tokens = preg_split('/\s+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $filtered = [];

        foreach ($tokens as $tok) {
            if (strlen($tok) < 2 && ! is_numeric($tok)) {
                continue;
            }
            if (in_array($tok, self::NOISE_TOKENS, true)) {
                continue;
            }
            $filtered[] = $tok;
        }

        if (empty($filtered)) {
            $filtered = $tokens;
        }

        $filtered = array_values(array_unique($filtered));
        sort($filtered);

        return $filtered;
    }

    /**
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    protected function jaccardSimilarity(array $a, array $b): float
    {
        if (empty($a) || empty($b)) {
            return 0.0;
        }

        $intersection = count(array_intersect($a, $b));
        $union = count(array_unique(array_merge($a, $b)));

        return $union > 0 ? round($intersection / $union, 4) : 0.0;
    }
}
