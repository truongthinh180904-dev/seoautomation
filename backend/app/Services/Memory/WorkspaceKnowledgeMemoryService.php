<?php

namespace App\Services\Memory;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Giai đoạn 4 — Light RAG Memory cho Workspace & Website (không cần Azure AI):
 * 1. Nhớ các bài đã viết/xuất bản trên cùng website để đề xuất Internal Links tự động & tránh trùng góc viết.
 * 2. Truy xuất các tình huống / case study thực tế đã xác minh (`real_case_studies`) từ Brand Knowledge
 *    để Claude dùng làm ví dụ sống động đúng chủ đề mà vẫn 100% có căn cứ.
 * 3. Hỗ trợ so khớp lai: vector token TF-cosine deterministic (0đ, offline-safe) + tùy chọn nâng cấp
 *    embedding `text-embedding-3-small` khi bật `config('ai.memory.use_embeddings', false)`.
 */
class WorkspaceKnowledgeMemoryService
{
    /**
     * @var array<int, string>
     */
    protected const STOPWORDS = [
        'là', 'của', 'và', 'các', 'cho', 'trong', 'với', 'được', 'có', 'từ', 'tại', 'theo', 'về', 'khi', 'để',
        'này', 'đó', 'những', 'một', 'như', 'hay', 'hoặc', 'nhưng', 'vì', 'do', 'nên', 'thì', 'đã', 'đang', 'sẽ',
        'dịch', 'vụ', 'công', 'ty', 'mới', 'nhất', 'tốt', 'uy', 'tín', 'chuyên', 'nghiệp', 'hiện', 'nay',
    ];

    /**
     * Tìm các bài viết liên quan nhất trên cùng Website/Workspace để làm ứng viên Internal Link.
     *
     * @return array<int, array{article_id: int, title: string, url: string, anchor: string, score: float}>
     */
    public function findRelatedArticlesForInternalLinks(Article $article, int $limit = 4): array
    {
        $queryText = trim(implode(' ', array_filter([
            (string) ($article->focus_keyword ?: $article->keyword?->keyword),
            (string) $article->title,
        ])));

        if ($queryText === '') {
            return [];
        }

        $website = $article->relationLoaded('website')
            ? $article->website
            : ($article->website_id ? Website::find($article->website_id) : null);

        $candidates = Article::query()
            ->where('workspace_id', $article->workspace_id)
            ->when($article->website_id, fn ($q) => $q->where('website_id', $article->website_id))
            ->where('id', '!=', $article->id)
            ->where('status', ArticleStatus::PUBLISHED->value)
            ->whereNotNull('title')
            ->orderByDesc('id')
            ->limit(120)
            ->get(['id', 'title', 'slug', 'wp_slug', 'wordpress_post_url', 'canonical_url', 'focus_keyword', 'excerpt']);

        $baseUrl = rtrim((string) ($website?->url ?: ($website?->domain ? 'https://'.ltrim((string) $website->domain, '/') : '')), '/');
        $queryEmbedding = $this->maybeFetchEmbedding($queryText);

        $scored = [];
        if ($candidates->isNotEmpty()) {
            $urlVerifier = app(\App\Services\Security\LiveUrlVerifierService::class);
            foreach ($candidates as $cand) {
                $candUrl = trim((string) ($cand->wordpress_post_url ?: $cand->canonical_url ?: ''));
                if ($candUrl === '' && $baseUrl !== '' && filled($cand->wp_slug ?: $cand->slug)) {
                    $candUrl = $baseUrl.'/'.ltrim((string) ($cand->wp_slug ?: $cand->slug), '/');
                }
                if ($candUrl === '' || ! str_starts_with($candUrl, 'http')) {
                    continue;
                }

                // Link chỉ được đề xuất/chèn khi URL đích thực sự trả về HTTP 200
                if (! $urlVerifier->isLive200($candUrl)) {
                    continue;
                }

                $candText = trim(implode(' ', array_filter([
                    (string) $cand->title,
                    (string) $cand->focus_keyword,
                    (string) $cand->excerpt,
                ])));

                $score = $this->computeSimilarity($queryText, $candText, $queryEmbedding);
                if ($score < 0.15) {
                    continue;
                }

                $anchor = trim((string) ($cand->focus_keyword ?: $cand->title));
                $scored[] = [
                    'article_id' => $cand->id,
                    'title' => (string) $cand->title,
                    'url' => $candUrl,
                    'anchor' => mb_substr($anchor, 0, 70, 'UTF-8'),
                    'score' => round($score, 4),
                ];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $results = array_slice($scored, 0, max(1, $limit));

        // Fallback đa ngành không phụ thuộc CMS: nếu kho bài đã đăng chưa đủ link, tự động khám phá trang HTTP 200 sống từ chính website (sitemap / trang chủ / trang dịch vụ)
        if (count($results) < $limit && $website) {
            $existingUrls = array_map(static fn (array $r): string => rtrim(strtolower($r['url']), '/'), $results);
            $livePages = app(\App\Services\SEO\WebsiteInternalLinkDiscoveryService::class)
                ->discoverLiveInternalPages($website, 20);

            $siteScored = [];
            foreach ($livePages as $page) {
                $normUrl = rtrim(strtolower($page['url']), '/');
                if (in_array($normUrl, $existingUrls, true)) {
                    continue;
                }
                $pathOnly = strtolower((string) parse_url($page['url'], PHP_URL_PATH));
                $candText = trim($page['title'].' '.$page['anchor'].' '.str_replace(['/', '-', '_'], ' ', $pathOnly));
                $sim = $this->computeSimilarity($queryText, $candText, $queryEmbedding);
                $isGeneralCorePage = (bool) preg_match('/\/(?:about|gioi-thieu|profile|ho-so|contact|lien-he|blog|tin-tuc)(?:\/|$)/i', $pathOnly);
                $isServiceRootPage = (bool) preg_match('/\/(?:services?|dich-vu|san-pham|products?)\/?$/i', $pathOnly);
                $isSpecializedSubService = (bool) preg_match('/\/(?:services?|dich-vu|san-pham|products?)\/([a-z0-9\-_]+)/i', $pathOnly, $subMatch);

                // Tránh gán nhầm trang dịch vụ chuyên biệt (vd: /services/industrial) cho bài thuộc phân khúc khác (chung cư, sự kiện, văn phòng...)
                $subServiceMismatchPenalty = 0.0;
                if ($isSpecializedSubService) {
                    $subSlug = strtolower((string) ($subMatch[1] ?? ''));
                    $queryNorm = mb_strtolower($queryText, 'UTF-8');
                    $industrialSignals = ['nhà máy', 'khu công nghiệp', 'kcn', 'nhà xưởng', 'kho bãi', 'industrial', 'factory', 'warehouse', 'công nghiệp'];
                    if (in_array($subSlug, ['industrial', 'factory', 'warehouse', 'cong-nghiep', 'nha-may'], true)) {
                        $matchesIndustrial = false;
                        foreach ($industrialSignals as $sig) {
                            if (str_contains($queryNorm, $sig)) {
                                $matchesIndustrial = true;
                                break;
                            }
                        }
                        if (! $matchesIndustrial) {
                            $subServiceMismatchPenalty = -0.35;
                        }
                    }
                }

                $isCorePage = $isGeneralCorePage || $isServiceRootPage;
                $finalScore = round($sim + ($isCorePage ? 0.12 : 0.0) + $subServiceMismatchPenalty, 4);

                if ($finalScore <= 0.0 && ! $isCorePage) {
                    continue;
                }
                if ($subServiceMismatchPenalty < 0) {
                    continue;
                }

                $siteScored[] = [
                    'article_id' => 0,
                    'title' => $page['title'],
                    'url' => $page['url'],
                    'anchor' => mb_substr($page['anchor'], 0, 70, 'UTF-8'),
                    'score' => $finalScore,
                ];
            }

            usort($siteScored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $needed = max(0, $limit - count($results));
            $results = array_merge($results, array_slice($siteScored, 0, $needed));
        }

        return $results;
    }

    /**
     * Trả về danh sách tiêu đề/góc viết các bài gần nhất trên cùng Website để OutlineAgent tránh viết trùng góc.
     *
     * @return array<int, string>
     */
    public function findSimilarExistingAngles(
        int $workspaceId,
        ?int $websiteId,
        string $keyword,
        ?int $excludeArticleId = null,
        int $limit = 5
    ): array {
        $candidates = Article::query()
            ->where('workspace_id', $workspaceId)
            ->when($websiteId, fn ($q) => $q->where('website_id', $websiteId))
            ->when($excludeArticleId, fn ($q) => $q->where('id', '!=', $excludeArticleId))
            ->whereIn('status', [
                ArticleStatus::PUBLISHED->value,
                ArticleStatus::APPROVED->value,
                ArticleStatus::REVIEW->value,
            ])
            ->whereNotNull('title')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'title', 'focus_keyword']);

        $scored = [];
        foreach ($candidates as $cand) {
            $candText = trim((string) $cand->title.' '.(string) $cand->focus_keyword);
            $score = $this->computeTokenCosine($keyword, $candText);
            if ($score >= 0.20) {
                $scored[] = ['title' => (string) $cand->title, 'score' => $score];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_map(static fn (array $r): string => $r['title'], array_slice($scored, 0, $limit));
    }

    /**
     * Truy xuất các tình huống / case study thực tế đã xác minh phù hợp nhất với chủ đề bài viết.
     *
     * @return array<int, array{title: string, scenario: string, outcome: string, service_type: string, verified_by: string}>
     */
    public function retrieveRelevantCaseStudies(?BrandKnowledgeBase $brand, string $topicKeyword, int $limit = 3): array
    {
        $rawCases = (array) data_get($brand?->eeat_credentials, 'real_case_studies', []);
        if (empty($rawCases)) {
            return [];
        }

        $scored = [];
        foreach ($rawCases as $idx => $case) {
            if (! is_array($case)) {
                continue;
            }
            $scenario = trim((string) ($case['scenario'] ?? ''));
            if ($scenario === '') {
                continue;
            }
            $searchable = trim(implode(' ', [
                (string) ($case['title'] ?? ''),
                (string) ($case['service_type'] ?? ''),
                $scenario,
                (string) ($case['outcome'] ?? ''),
            ]));

            $score = $this->computeTokenCosine($topicKeyword, $searchable);
            $scored[] = [
                'idx' => $idx,
                'score' => $score,
                'item' => [
                    'title' => trim((string) ($case['title'] ?? '')),
                    'scenario' => $scenario,
                    'outcome' => trim((string) ($case['outcome'] ?? '')),
                    'service_type' => trim((string) ($case['service_type'] ?? '')),
                    'verified_by' => trim((string) ($case['verified_by'] ?? '')),
                ],
            ];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $a['idx'] <=> $b['idx'];
        });

        return array_map(static fn (array $r) => $r['item'], array_slice($scored, 0, max(1, $limit)));
    }

    /**
     * Xây dựng khối Prompt Memory (Internal Links + Tránh trùng góc bài cũ + Case Studies thật của doanh nghiệp).
     */
    public function buildMemoryPromptBlock(Article $article, ?BrandKnowledgeBase $brand = null): string
    {
        $topic = (string) ($article->focus_keyword ?: $article->keyword?->keyword ?: $article->title);
        $relatedLinks = $this->findRelatedArticlesForInternalLinks($article, 4);
        $existingAngles = $this->findSimilarExistingAngles(
            (int) $article->workspace_id,
            $article->website_id,
            $topic,
            $article->id,
            4
        );
        $caseStudies = $this->retrieveRelevantCaseStudies($brand, $topic, 3);

        if (empty($relatedLinks) && empty($existingAngles) && empty($caseStudies)) {
            return '';
        }

        $lines = ['=== TRÍ NHỚ TRI THỨC WEBSITE & DOANH NGHIỆP (WORKSPACE KNOWLEDGE MEMORY) ==='];

        if (! empty($existingAngles)) {
            $lines[] = '- Các bài viết cùng chủ đề ĐÃ TỒN TẠI trên website (PHẢI chọn góc nhìn mới khác biệt, không lặp lại cấu trúc các bài này):';
            foreach ($existingAngles as $title) {
                $lines[] = '  * '.$title;
            }
        }

        if (! empty($relatedLinks)) {
            $lines[] = '- Liên kết nội bộ (Internal Links) gợi ý từ kho bài viết thật (chèn tự nhiên 2–3 link bằng thẻ <a href="URL">anchor</a> khi đúng ngữ cảnh):';
            foreach ($relatedLinks as $link) {
                $lines[] = sprintf('  * %s -> %s (Anchor gợi ý: "%s")', $link['title'], $link['url'], $link['anchor']);
            }
        }

        if (! empty($caseStudies)) {
            $lines[] = '- TÌNH HUỐNG / CASE STUDY THỰC TẾ ĐÃ XÁC MINH CỦA DOANH NGHIỆP (được phép dẫn chứng làm ví dụ sống động, KHÔNG bịa thêm chi tiết ngoài mô tả):';
            foreach ($caseStudies as $cs) {
                $label = $cs['title'] !== '' ? $cs['title'].': ' : '';
                $outcome = $cs['outcome'] !== '' ? ' -> Kết quả: '.$cs['outcome'] : '';
                $lines[] = '  * '.$label.$cs['scenario'].$outcome;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, float>|null  $queryEmbedding
     */
    protected function computeSimilarity(string $query, string $document, ?array $queryEmbedding = null): float
    {
        $lexical = $this->computeTokenCosine($query, $document);

        if ($queryEmbedding !== null) {
            $docEmbedding = $this->maybeFetchEmbedding($document);
            if ($docEmbedding !== null) {
                $semantic = $this->cosineVectors($queryEmbedding, $docEmbedding);

                return (0.65 * $semantic) + (0.35 * $lexical);
            }
        }

        return $lexical;
    }

    public function computeTokenCosine(string $a, string $b): float
    {
        $vecA = $this->tokenFrequencyVector($a);
        $vecB = $this->tokenFrequencyVector($b);

        if (empty($vecA) || empty($vecB)) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        foreach ($vecA as $tok => $w) {
            $normA += $w * $w;
            if (isset($vecB[$tok])) {
                $dot += $w * $vecB[$tok];
            }
        }
        foreach ($vecB as $w) {
            $normB += $w * $w;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    /**
     * @return array<string, float>
     */
    protected function tokenFrequencyVector(string $text): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text, 'UTF-8'));
        $words = preg_split('/\s+/u', trim((string) $clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stopMap = array_flip(self::STOPWORDS);

        $vec = [];
        foreach ($words as $w) {
            if (mb_strlen($w, 'UTF-8') < 2 || isset($stopMap[$w])) {
                continue;
            }
            $vec[$w] = ($vec[$w] ?? 0.0) + 1.0;
        }

        // Bổ sung bigram cụm 2 từ để nắm ngữ nghĩa tiếng Việt tốt hơn (vd: "bảo vệ", "chung cư", "nhà máy")
        $filteredWords = array_values(array_filter($words, static fn (string $w): bool => mb_strlen($w, 'UTF-8') >= 2 && ! isset($stopMap[$w])));
        $cnt = count($filteredWords);
        for ($i = 0; $i < $cnt - 1; $i++) {
            $bigram = $filteredWords[$i].'_'.$filteredWords[$i + 1];
            $vec[$bigram] = ($vec[$bigram] ?? 0.0) + 1.5;
        }

        return $vec;
    }

    /**
     * Tùy chọn gọi OpenAI `text-embedding-3-small` khi bật `config('ai.memory.use_embeddings', false)` (có cache 24h).
     *
     * @return array<int, float>|null
     */
    protected function maybeFetchEmbedding(string $text): ?array
    {
        if (app()->environment('testing') || ! (bool) config('ai.memory.use_embeddings', false)) {
            return null;
        }

        $apiKey = trim((string) config('ai.providers.openai.api_key', ''));
        if ($apiKey === '' || trim($text) === '') {
            return null;
        }

        $cacheKey = 'rag_emb:'.md5($text);

        return Cache::remember($cacheKey, now()->addHours(24), static function () use ($apiKey, $text): ?array {
            try {
                $resp = Http::withToken($apiKey)
                    ->timeout(10)
                    ->post('https://api.openai.com/v1/embeddings', [
                        'model' => (string) config('ai.memory.embedding_model', 'text-embedding-3-small'),
                        'input' => mb_substr($text, 0, 2000, 'UTF-8'),
                    ]);

                if (! $resp->successful()) {
                    return null;
                }

                $vec = $resp->json('data.0.embedding');

                return is_array($vec) && ! empty($vec) ? array_map('floatval', $vec) : null;
            } catch (Throwable $e) {
                Log::debug('[WorkspaceKnowledgeMemory] Embedding fetch skipped: '.$e->getMessage());

                return null;
            }
        });
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    protected function cosineVectors(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0) {
            return 0.0;
        }
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        for ($i = 0; $i < $len; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }

        return ($na > 0 && $nb > 0) ? max(0.0, $dot / (sqrt($na) * sqrt($nb))) : 0.0;
    }
}
