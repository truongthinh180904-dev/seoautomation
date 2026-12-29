<?php

namespace App\Services\Bulk;

use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\BulkBatchItem;
use App\Models\CompetitorAnalysis;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Quality\ArticleFactVerificationService;
use App\Services\Quality\IndustryRiskPolicyService;

/**
 * Xử lý thiếu dữ liệu tự động cho luồng hàng loạt và lịch tự động (không dừng chờ người chọn tiêu đề):
 * 1. Định nghĩa rõ "đủ dữ liệu viết bài có ích" theo từng loại bài (top_listicle, pricing, comparison, high_risk, informational).
 * 2. Thiếu dữ liệu: tự quét thêm tối đa 2 vòng (có kiểm tra trần chi phí).
 * 3. Thiếu ý chính: tự đổi tiêu đề và search intent, kiểm tra chống trùng sau đổi tiêu đề, ghi lại lý do.
 * 4. Không đủ dữ liệu để viết bài có ích (hoặc trùng sau đổi tiêu đề): bỏ qua để hệ thống lấy từ khóa kế tiếp.
 */
class AutonomousDataRecoveryService
{
    public const MAX_EXTRA_SCAN_ROUNDS = 2;

    public const TYPE_TOP_LISTICLE = 'top_listicle';

    public const TYPE_PRICING = 'pricing';

    public const TYPE_COMPARISON = 'comparison';

    public const TYPE_HIGH_RISK = 'high_risk';

    public const TYPE_INFORMATIONAL = 'informational';

    public function __construct(
        protected ?ArticleFactVerificationService $factVerifier = null,
        protected ?KeywordIntentDeduplicationService $deduplicator = null,
        protected ?IndustryRiskPolicyService $riskPolicy = null,
        protected ?ArticleCostGuardService $costGuard = null
    ) {
        $this->factVerifier = $this->factVerifier ?? app(ArticleFactVerificationService::class);
        $this->deduplicator = $this->deduplicator ?? app(KeywordIntentDeduplicationService::class);
        $this->riskPolicy = $this->riskPolicy ?? app(IndustryRiskPolicyService::class);
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
    }

    /**
     * Phân loại bài viết để áp dụng ngưỡng "đủ dữ liệu viết bài có ích".
     */
    public function classifyArticleType(Article $article, ?string $overrideTitle = null): string
    {
        $text = mb_strtolower(trim((string) ($overrideTitle ?: ($article->focus_keyword ?: $article->title))), 'UTF-8');

        if (preg_match('/\b(top\s*\d+|danh\s+sách|tổng\s+hợp\s+\d+)\b/iu', $text)) {
            return self::TYPE_TOP_LISTICLE;
        }

        if (preg_match('/(bảng\s+giá|báo\s+giá|giá\s+bao\s+nhiêu|chi\s+phí\s+.*bao\s+nhiêu)/iu', $text)) {
            return self::TYPE_PRICING;
        }

        if (preg_match('/\b(so\s+sánh|vs\.?|khác\s+nhau|nên\s+chọn\s+.*\s+hay\s+)/iu', $text)) {
            return self::TYPE_COMPARISON;
        }

        $policy = $this->riskPolicy->resolveForArticle($article);
        if (($policy['risk_level'] ?? '') === IndustryRiskPolicyService::RISK_HIGH) {
            return self::TYPE_HIGH_RISK;
        }

        return self::TYPE_INFORMATIONAL;
    }

    /**
     * Định nghĩa rõ ràng bằng code "đủ dữ liệu viết bài có ích" theo từng loại bài.
     *
     * @return array{
     *     useful: bool,
     *     article_type: string,
     *     missing_core: bool,
     *     reason: string|null,
     *     metrics: array<string, int|bool>
     * }
     */
    public function evaluateUsefulness(
        Article $article,
        ?BrandKnowledgeBase $brand = null,
        ?string $overrideType = null
    ): array {
        $articleType = $overrideType ?: $this->classifyArticleType($article);

        $verifiedFactsCount = ArticleFact::query()
            ->where('article_id', $article->id)
            ->where('verification_status', ArticleFact::STATUS_VERIFIED)
            ->count();

        $crawledSourcesCount = $article->keyword_id
            ? CompetitorAnalysis::query()
                ->where('keyword_id', $article->keyword_id)
                ->where('analysis_completed', true)
                ->count()
            : 0;

        $verifiedEntities = (array) data_get($article->pipeline_status, 'content_brief.verified_entities', []);
        $validEntitiesCount = count(array_filter($verifiedEntities, fn ($e) => is_array($e) && ! empty($e['name']) && ! empty($e['source_url'])));

        $hasPricingInfo = $brand !== null && (
            filled(trim((string) data_get($brand->business_profile, 'pricing_info', '')))
            || collect((array) ($brand->product_catalog ?? []))->contains(fn ($p) => is_array($p) && filled($p['price_range'] ?? null))
        );

        $brandVerifiedClaimsCount = $brand !== null
            ? count(array_filter((array) data_get($brand->eeat_credentials, 'verified_claims', []), fn ($c) => is_array($c) && ! empty($c['claim']) && ! empty($c['evidence']) && ! empty($c['verified_by'])))
            : 0;

        $totalVerifiedEvidence = $verifiedFactsCount + $brandVerifiedClaimsCount;

        $metrics = [
            'verified_facts' => $verifiedFactsCount,
            'brand_verified_claims' => $brandVerifiedClaimsCount,
            'crawled_sources' => $crawledSourcesCount,
            'verified_entities' => $validEntitiesCount,
            'has_pricing_info' => $hasPricingInfo,
        ];

        return match ($articleType) {
            self::TYPE_TOP_LISTICLE => [
                'useful' => $validEntitiesCount >= 3,
                'article_type' => $articleType,
                'missing_core' => $validEntitiesCount < 3,
                'reason' => $validEntitiesCount < 3
                    ? "Bài dạng Top yêu cầu tối thiểu 3 đơn vị đã xác minh nguồn độc lập (hiện có {$validEntitiesCount})."
                    : null,
                'metrics' => $metrics,
            ],
            self::TYPE_PRICING => [
                'useful' => $hasPricingInfo,
                'article_type' => $articleType,
                'missing_core' => ! $hasPricingInfo,
                'reason' => ! $hasPricingInfo
                    ? 'Bài bảng giá/chi phí yêu cầu có pricing_info hoặc product_catalog.price_range đã khai báo trong Hồ sơ Thương hiệu.'
                    : null,
                'metrics' => $metrics,
            ],
            self::TYPE_COMPARISON => [
                'useful' => $totalVerifiedEvidence >= 3,
                'article_type' => $articleType,
                'missing_core' => $totalVerifiedEvidence < 3,
                'reason' => $totalVerifiedEvidence < 3
                    ? "Bài so sánh yêu cầu tối thiểu 3 dữ kiện đã xác minh (hiện có {$totalVerifiedEvidence})."
                    : null,
                'metrics' => $metrics,
            ],
            self::TYPE_HIGH_RISK => [
                'useful' => $totalVerifiedEvidence >= 2,
                'article_type' => $articleType,
                'missing_core' => $totalVerifiedEvidence < 2,
                'reason' => $totalVerifiedEvidence < 2
                    ? "Ngành rủi ro cao yêu cầu tối thiểu 2 dữ kiện đã xác minh từ nguồn uy tín hoặc doanh nghiệp (hiện có {$totalVerifiedEvidence})."
                    : null,
                'metrics' => $metrics,
            ],
            default => [
                // Informational / Guide: cần tối thiểu 1 verified fact HOẶC >= 2 nguồn SERP crawl thành công
                'useful' => ($totalVerifiedEvidence >= 1) || ($crawledSourcesCount >= 2),
                'article_type' => self::TYPE_INFORMATIONAL,
                'missing_core' => ($totalVerifiedEvidence < 1) && ($crawledSourcesCount < 2),
                'reason' => (($totalVerifiedEvidence < 1) && ($crawledSourcesCount < 2))
                    ? "Chưa đủ dữ liệu viết bài hướng dẫn có ích (cần tối thiểu 1 dữ kiện xác minh hoặc 2 nguồn SERP đối chiếu; hiện có {$totalVerifiedEvidence} fact, {$crawledSourcesCount} nguồn)."
                    : null,
                'metrics' => $metrics,
            ],
        };
    }

    /**
     * Thực thi vòng lặp tự phục hồi cho chế độ batch / scheduled:
     * - Quét thêm tối đa 2 vòng nếu thiếu dữ liệu (không vượt trần chi phí).
     * - Nếu thiếu ý chính (top_listicle / pricing): tự đổi tiêu đề + search intent, kiểm tra trùng lặp.
     * - Nếu vẫn không đủ dữ liệu viết bài có ích hoặc trùng sau đổi tiêu đề: trả action = 'skip'.
     *
     * @return array{
     *     action: string,
     *     extra_rounds_run: int,
     *     original_title?: string,
     *     rewritten_title?: string,
     *     original_intent?: string,
     *     rewritten_intent?: string,
     *     rewrite_reason?: string,
     *     skip_reason?: string,
     *     usefulness: array<string, mixed>
     * }
     */
    public function attemptRecoveryForArticle(
        Article $article,
        ?BrandKnowledgeBase $brand = null,
        ?BulkBatchItem $batchItem = null,
        bool $allowLiveExtraScan = true
    ): array {
        $eval = $this->evaluateUsefulness($article, $brand);
        $extraRounds = 0;

        // 1. Nếu chưa đủ dữ liệu: tự quét thêm tối đa 2 vòng (trừ khi đã chạm trần chi phí)
        if (! $eval['useful'] && $allowLiveExtraScan) {
            while ($extraRounds < self::MAX_EXTRA_SCAN_ROUNDS && ! $this->costGuard->isOverBudget($article->fresh())) {
                $extraRounds++;
                $this->factVerifier->collectAndVerifyForArticle(
                    article: $article->fresh(),
                    brand: $brand,
                    explicitSources: null,
                    useGeminiDiscovery: true
                );

                $eval = $this->evaluateUsefulness($article->fresh(), $brand);
                if ($eval['useful']) {
                    break;
                }
            }
        }

        if ($eval['useful']) {
            return [
                'action' => 'proceed',
                'extra_rounds_run' => $extraRounds,
                'usefulness' => $eval,
            ];
        }

        // 2. Thiếu ý chính của bài Top hoặc Bảng giá -> tự đổi tiêu đề & search intent sang informational
        $originalKeyword = trim((string) ($article->focus_keyword ?: $article->title));
        $originalIntent = $this->deduplicator->normalizeIntent($article->search_intent, $originalKeyword);

        if (in_array($eval['article_type'], [self::TYPE_TOP_LISTICLE, self::TYPE_PRICING], true)) {
            $rewrittenTitle = $this->buildSafeAlternativeTitle($originalKeyword, $eval['article_type']);
            $rewrittenIntent = 'informational';
            $rewriteReason = (string) ($eval['reason'] ?? 'Thiếu dữ liệu chính cho tiêu đề gốc, tự động chuyển hướng sang bài hướng dẫn tiêu chí.');

            // Kiểm tra trùng lặp sau khi đổi tiêu đề (yêu cầu #5)
            $dup = $article->website_id
                ? $this->deduplicator->findDuplicate(
                    websiteId: (int) $article->website_id,
                    keywordOrTitle: $rewrittenTitle,
                    searchIntent: $rewrittenIntent,
                    excludeArticleId: $article->id,
                    excludeBatchItemId: $batchItem?->id
                )
                : null;

            if ($dup !== null) {
                return [
                    'action' => 'skip',
                    'extra_rounds_run' => $extraRounds,
                    'skip_reason' => 'duplicate_after_title_rewrite: '.$dup['reason'],
                    'usefulness' => $eval,
                ];
            }

            // Kiểm tra lại xem với hướng informational mới có đủ dữ liệu viết bài có ích không
            $policy = $this->riskPolicy->resolveForArticle($article);
            $fallbackType = ($policy['risk_level'] ?? '') === IndustryRiskPolicyService::RISK_HIGH
                ? self::TYPE_HIGH_RISK
                : self::TYPE_INFORMATIONAL;

            $rewrittenEval = $this->evaluateUsefulness($article, $brand, $fallbackType);
            if (! $rewrittenEval['useful']) {
                return [
                    'action' => 'skip',
                    'extra_rounds_run' => $extraRounds,
                    'skip_reason' => 'insufficient_data_after_rewrite: '.($rewrittenEval['reason'] ?? 'Thiếu dữ liệu.'),
                    'usefulness' => $rewrittenEval,
                ];
            }

            // Lưu lại lý do đổi tiêu đề & search intent vào article + bulk_batch_items
            $status = (array) ($article->pipeline_status ?? []);
            $status['autonomous_rewrite'] = [
                'original_title' => $originalKeyword,
                'rewritten_title' => $rewrittenTitle,
                'original_intent' => $originalIntent,
                'rewritten_intent' => $rewrittenIntent,
                'rewrite_reason' => $rewriteReason,
                'extra_rounds_run' => $extraRounds,
                'rewritten_at' => now()->toIso8601String(),
            ];
            $article->forceFill([
                'title' => $rewrittenTitle,
                'search_intent' => $rewrittenIntent,
                'pipeline_status' => $status,
            ])->save();

            if ($batchItem) {
                $batchItem->forceFill([
                    'original_title' => $originalKeyword,
                    'rewritten_title' => $rewrittenTitle,
                    'original_intent' => $originalIntent,
                    'rewritten_intent' => $rewrittenIntent,
                    'rewrite_reason' => $rewriteReason,
                ])->save();
            }

            return [
                'action' => 'rewrite_title',
                'extra_rounds_run' => $extraRounds,
                'original_title' => $originalKeyword,
                'rewritten_title' => $rewrittenTitle,
                'original_intent' => $originalIntent,
                'rewritten_intent' => $rewrittenIntent,
                'rewrite_reason' => $rewriteReason,
                'usefulness' => $rewrittenEval,
            ];
        }

        // 3. Không đủ viết bài có ích -> bỏ qua
        return [
            'action' => 'skip',
            'extra_rounds_run' => $extraRounds,
            'skip_reason' => 'insufficient_data_for_useful_article: '.($eval['reason'] ?? 'Thiếu dữ liệu xác minh.'),
            'usefulness' => $eval,
        ];
    }

    protected function buildSafeAlternativeTitle(string $originalKeyword, string $articleType): string
    {
        $coreTopic = trim((string) preg_replace(
            '/^(top\s*\d+\s*|danh\s+sách\s+|tổng\s+hợp\s+\d+\s*|bảng\s+giá\s+|báo\s+giá\s+|giá\s+)/iu',
            '',
            $originalKeyword
        ));
        $coreTopic = trim((string) preg_replace('/\s*(giá\s+bao\s+nhiêu|bao\s+nhiêu|mới\s+nhất|20\d{2})\s*$/iu', '', $coreTopic));
        if ($coreTopic === '') {
            $coreTopic = $originalKeyword;
        }

        if ($articleType === self::TYPE_PRICING) {
            return "Các yếu tố ảnh hưởng chi phí {$coreTopic} và kinh nghiệm tối ưu";
        }

        return "Tiêu chí lựa chọn {$coreTopic} uy tín và những lưu ý quan trọng";
    }
}
