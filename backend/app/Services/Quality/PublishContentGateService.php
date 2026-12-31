<?php

namespace App\Services\Quality;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Models\CompetitorAnalysis;
use App\Models\Website;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Brand\IndustryProfileRegistry;

/**
 * Bộ kiểm tra chặn đăng bằng code (deterministic) trước khi cho phép xuất bản trên MỌI kênh:
 * 1. Giá trong bài phải khớp pricing_info (hoặc product_catalog.price_range) đã nhập; hứa bảng giá phải có giá thật.
 * 2. Bài "top" phải có danh sách thực thể và MỖI mục phải khớp verified_entities có source_url hợp lệ (không tính trang đối thủ tự quảng cáo).
 * 3. USP không mặc nhiên là đã xác minh; AI trích claim, code đối chiếu với verified_claims (có bằng chứng + người xác nhận) và dữ liệu xác minh.
 * 4. Duyệt y khoa theo từng bài; sửa nội dung sau khi duyệt thì phải duyệt lại.
 * 5. Hậu kiểm post_writing_fact_check rớt thì chặn đăng.
 */
class PublishContentGateService
{
    public function __construct(
        protected ?IndustryProfileRegistry $industryRegistry = null,
        protected ?ClaimExtractionService $claimExtractor = null
    ) {
        $this->industryRegistry = $this->industryRegistry ?? app(IndustryProfileRegistry::class);
        $this->claimExtractor = $this->claimExtractor ?? app(ClaimExtractionService::class);
    }

    /**
     * @return array{
     *     passed: bool,
     *     checks: array<int, array{key: string, passed: bool, status: string, message: string, details?: array<int, string>}>,
     *     blocking_errors: array<int, string>
     * }
     */
    public function evaluate(Article $article, bool $requireSystemApproval = false): array
    {
        $brand = $this->resolveBrand($article);
        $website = $article->relationLoaded('website')
            ? $article->website
            : ($article->website_id ? Website::find($article->website_id) : null);

        $checks = [
            $this->checkAiConversationalText($article),
            $this->checkNoInternalMarkers($article),
            $this->checkPricePromiseAndAccuracy($article, $brand),
            $this->checkTopListPromise($article),
            $this->checkUnverifiedClaims($article, $brand),
            $this->checkMedicalReviewer($article, $website, $brand, $requireSystemApproval),
            $this->checkPostWritingFactCheck($article),
            $this->checkArticleFactsGrounding($article, $brand),
            $this->checkLegalFactsOfficialAndInForce($article),
            $this->checkNoUnsourcedFrequencyClaims($article, $brand),
            $this->checkTimelineConsistency($article),
            $this->checkNoDuplicateImages($article),
            $this->checkCtaTopicAlignment($article),
            $this->checkFaqAnswersComplete($article),
            $this->checkReferencesCleanAndUsed($article, $website, $brand),
            $this->checkNoRedundantRepetition($article),
            $this->checkContentCoherenceIntegrity($article, $website, $brand),
            $this->checkWordCountWithinTarget($article),
            $this->checkInternalLinksPublishedOnly($article, $website),
        ];

        $blockingErrors = [];
        foreach ($checks as $check) {
            if (! $check['passed']) {
                $blockingErrors[] = $check['message'];
            }
        }

        return [
            'passed' => empty($blockingErrors),
            'checks' => $checks,
            'blocking_errors' => $blockingErrors,
        ];
    }

    /**
     * Gate 0: Phát hiện văn hội thoại / lời phản hồi của AI lọt vào nội dung bài viết
     * hoặc bước tự viết lại trả về đầu ra sai schema.
     */
    protected function checkAiConversationalText(Article $article): array
    {
        $html = (string) $article->content;
        $matches = $this->detectAiConversationalText($html);
        $rewriteInvalid = (bool) data_get($article->pipeline_status, 'gate_auto_repair.rewrite_output_invalid', false);
        $rewriteReason = trim((string) data_get($article->pipeline_status, 'gate_auto_repair.rewrite_rejected_reason', ''));

        $details = $matches;
        if ($rewriteInvalid) {
            $details[] = $rewriteReason !== ''
                ? $rewriteReason
                : 'Đầu ra bước tự viết lại sai schema; đã giữ bản cũ và chặn đăng.';
        }

        if (! empty($details)) {
            $summary = ! empty($matches)
                ? 'Chặn đăng: Phát hiện văn hội thoại / lời phản hồi của AI lọt vào nội dung bài viết.'
                : 'Chặn đăng: Đầu ra AI tự viết lại không hợp lệ theo schema (đã giữ bản cũ).';

            return [
                'key' => 'no_ai_conversational_text',
                'passed' => false,
                'status' => 'failed',
                'message' => $summary,
                'details' => array_values(array_unique($details)),
            ];
        }

        return [
            'key' => 'no_ai_conversational_text',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Không phát hiện văn hội thoại của AI trong nội dung bài viết',
        ];
    }

    /**
     * Gate 0B: Chặn tuyệt đối mã tham chiếu nội bộ hệ thống ([@Fact1], [Fact #1], [Source #1], [TODO...]) lọt vào bài viết.
     */
    protected function checkNoInternalMarkers(Article $article): array
    {
        $fields = [
            (string) $article->title,
            (string) $article->content,
            (string) $article->excerpt,
            (string) $article->seo_title,
            (string) $article->seo_description,
        ];
        foreach ((array) ($article->faqs ?? []) as $faq) {
            if (is_array($faq)) {
                $fields[] = (string) ($faq['question'] ?? '');
                $fields[] = (string) ($faq['answer'] ?? '');
            }
        }

        $markers = ArticleContentFormatter::detectInternalMarkers(implode("\n", array_filter($fields)));

        if (! empty($markers)) {
            return [
                'key' => 'no_internal_markers',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($markers).' mã tham chiếu nội bộ còn sót trong bài viết ('.implode(', ', array_slice($markers, 0, 8)).').',
                'details' => $markers,
            ];
        }

        return [
            'key' => 'no_internal_markers',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Không phát hiện mã tham chiếu nội bộ ([@Fact...], [Fact #...]) trong bài viết',
        ];
    }

    /**
     * Gate 6B: Dữ kiện pháp luật phải từ nguồn chính thức và nêu văn bản còn hiệu lực;
     * chặn quy định/văn bản đã bãi bỏ (vd: vốn pháp định 2 tỷ cho dịch vụ bảo vệ) hoặc viện dẫn mơ hồ.
     */
    protected function checkLegalFactsOfficialAndInForce(Article $article): array
    {
        $facts = ArticleFact::query()
            ->where('article_id', $article->id)
            ->get();

        $audit = app(LegalFactPolicyService::class)->auditArticleHtmlForLegalClaims(
            (string) $article->content,
            $facts
        );

        if (! $audit['passed']) {
            return [
                'key' => 'legal_facts_official_and_in_force',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($audit['violations']).' lỗi dữ kiện pháp luật (phải từ nguồn chính thức và nêu văn bản còn hiệu lực) — '.implode(' | ', array_slice($audit['violations'], 0, 3)),
                'details' => $audit['violations'],
            ];
        }

        return [
            'key' => 'legal_facts_official_and_in_force',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Dữ kiện pháp luật hợp lệ, không chứa quy định đã bãi bỏ hoặc viện dẫn mơ hồ',
        ];
    }

    /**
     * Gate 6C: Chặn khẳng định tần suất / thống kê so sánh nhất không có nguồn ("nhiều vụ", "nhiều nhất", "phổ biến nhất"...).
     */
    protected function checkNoUnsourcedFrequencyClaims(Article $article, ?BrandKnowledgeBase $brand = null): array
    {
        $html = (string) $article->content;
        if (trim($html) === '') {
            return [
                'key' => 'no_unsourced_frequency_claims',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không phát hiện khẳng định tần suất không có nguồn',
            ];
        }

        $bodyHtml = (string) preg_replace(
            '/<h2\b[^>]*>\s*Nguồn\s+tham\s+khảo\s*<\/h2>[\s\S]*?(?=<h2\b|<blockquote\b|$)/iu',
            '',
            $html
        );
        $spaced = preg_replace('/<\/(p|li|h[1-6]|tr|td|th|div|br)>/iu', ". \n", $bodyHtml) ?? $bodyHtml;
        $plain = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $sentences = preg_split('/(?<=[\.\!\?])\s+|\n+/u', $plain) ?: [];

        $frequencyPatterns = [
            '/(?<![\p{L}\p{N}])(?:rất\s+)?nhiều\s+vụ(?![\p{L}\p{N}])/iu' => 'nhiều vụ',
            '/(?<![\p{L}\p{N}])(?:hàng\s+loạt|hàng\s+trăm|hàng\s+nghìn|hàng\s+ngàn|đa\s+số|phần\s+lớn(?:\s+các)?)\s+vụ(?![\p{L}\p{N}])/iu' => 'tần suất vụ việc không có số liệu',
            '/(?<![\p{L}\p{N}])(?:lặp\s+lại|xảy\s+ra|gặp|mắc\s+phải|phát\s+sinh|bị\s+phản\s+ánh|thường\s+gặp|bị\s+khiếu\s+nại)\s+nhiều\s+nhất(?![\p{L}\p{N}])/iu' => 'nhiều nhất',
            '/(?<![\p{L}\p{N}])(?:tình\s+huống|sự\s+cố|rủi\s+ro|lỗi|vấn\s+đề|khiếu\s+nại)[\p{L}\p{N}\s,]{0,40}nhiều\s+nhất(?![\p{L}\p{N}])/iu' => 'nhiều nhất',
            '/(?<![\p{L}\p{N}])(?:nguyên\s+nhân|lý\s+do|sai\s+lầm|lỗ\s+hổng|tình\s+huống|sự\s+cố)\s+(?:phổ\s+biến|thường\s+gặp|xảy\s+ra)\s+nhất(?![\p{L}\p{N}])/iu' => 'phổ biến nhất',
            '/(?<![\p{L}\p{N}])chiếm\s+(?:đa\s+số|tỷ\s+lệ\s+cao\s+nhất|tỷ\s+lệ\s+lớn\s+nhất)(?![\p{L}\p{N}])/iu' => 'chiếm đa số/tỷ lệ cao nhất',
        ];

        $verifiedFacts = ArticleFact::query()
            ->where('article_id', $article->id)
            ->where('verification_status', ArticleFact::STATUS_VERIFIED)
            ->get();

        $verifiedClaims = [];
        foreach ((array) data_get($brand?->eeat_credentials, 'verified_claims', []) as $vc) {
            if (is_array($vc) && ! empty($vc['claim']) && ! empty($vc['evidence']) && ! empty($vc['verified_by'])) {
                $verifiedClaims[] = mb_strtolower((string) $vc['claim'], 'UTF-8');
            }
        }

        $violations = [];
        foreach ($sentences as $rawSentence) {
            $sent = trim((string) preg_replace('/\s+/u', ' ', $rawSentence));
            if (mb_strlen($sent, 'UTF-8') < 12) {
                continue;
            }

            $matchedPhrase = null;
            foreach ($frequencyPatterns as $pattern => $label) {
                if (preg_match($pattern, $sent, $m)) {
                    $matchedPhrase = trim($m[0]);
                    break;
                }
            }

            if ($matchedPhrase === null) {
                continue;
            }

            // Kiểm tra câu có được chống lưng bởi article_facts (verified) hoặc verified_claims hay không
            $isSupported = false;
            $sentLower = mb_strtolower($sent, 'UTF-8');

            foreach ($verifiedFacts as $fact) {
                $factText = mb_strtolower(trim((string) $fact->quote_text.' '.(string) $fact->claim_text), 'UTF-8');
                if (str_contains($factText, mb_strtolower($matchedPhrase, 'UTF-8'))) {
                    $isSupported = true;
                    break;
                }
                if ($this->textMatchesReference($sent, $factText)) {
                    $isSupported = true;
                    break;
                }
            }

            if (! $isSupported) {
                foreach ($verifiedClaims as $vcText) {
                    if (str_contains($vcText, mb_strtolower($matchedPhrase, 'UTF-8')) || $this->textMatchesReference($sent, $vcText)) {
                        $isSupported = true;
                        break;
                    }
                }
            }

            if (! $isSupported) {
                $violations[] = sprintf(
                    'Khẳng định tần suất không có nguồn ("%s"): "%s"',
                    $matchedPhrase,
                    mb_substr($sent, 0, 150, 'UTF-8')
                );
            }
        }

        if (! empty($violations)) {
            $violations = array_values(array_unique($violations));

            return [
                'key' => 'no_unsourced_frequency_claims',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($violations).' khẳng định tần suất không có nguồn ("nhiều vụ", "nhiều nhất", "phổ biến nhất"...) — '.implode(' | ', array_slice($violations, 0, 3)),
                'details' => $violations,
            ];
        }

        return [
            'key' => 'no_unsourced_frequency_claims',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Không phát hiện khẳng định tần suất không có nguồn',
        ];
    }

    /**
     * Gate 13: Độ dài bài viết phải nằm trong giới hạn cho phép so với độ dài mục tiêu (target_word_count).
     */
    protected function checkWordCountWithinTarget(Article $article): array
    {
        $target = (int) (
            data_get($article->outline, 'content_brief.target_word_count')
            ?: data_get($article->pipeline_status, 'content_brief.target_word_count')
            ?: data_get($article->media_plan, 'target_word_count')
            ?: ($article->keyword?->target_word_count ?? 0)
        );

        if ($target <= 0) {
            return [
                'key' => 'word_count_within_target',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không có giới hạn độ dài mục tiêu bắt buộc cho bài viết này',
            ];
        }

        $bodyHtml = (string) preg_replace(
            '/<h2\b[^>]*>\s*Nguồn\s+tham\s+khảo\s*<\/h2>[\s\S]*?(?=<h2\b|<blockquote\b|$)/iu',
            '',
            (string) $article->content
        );
        // Không tính chú thích ảnh (<figcaption>) vào số từ thân bài
        $bodyHtml = (string) preg_replace('/<figcaption\b[^>]*>[\s\S]*?<\/figcaption>/iu', '', $bodyHtml);
        $actualWords = app(ArticleContentFormatter::class)->wordCount($bodyHtml);

        $minRatio = (float) config('ai.content_length.min_ratio', 0.85);
        $maxRatio = (float) config('ai.content_length.max_ratio', 1.05);
        $minAllowed = max(300, (int) round($target * $minRatio));
        $maxAllowed = (int) round($target * $maxRatio);

        if ($actualWords > $maxAllowed) {
            return [
                'key' => 'word_count_within_target',
                'passed' => false,
                'status' => 'failed',
                'message' => "Chặn đăng: Bài viết quá dài ({$actualWords} từ), vượt trần độ dài mục tiêu {$target} từ (tối đa {$maxAllowed} từ).",
                'details' => [
                    "Thực tế: {$actualWords} từ | Mục tiêu: {$target} từ | Giới hạn cho phép: {$minAllowed}–{$maxAllowed} từ",
                ],
            ];
        }

        if ($actualWords < $minAllowed) {
            return [
                'key' => 'word_count_within_target',
                'passed' => false,
                'status' => 'failed',
                'message' => "Chặn đăng: Bài viết quá ngắn ({$actualWords} từ), dưới ngưỡng tối thiểu của mục tiêu {$target} từ (tối thiểu {$minAllowed} từ).",
                'details' => [
                    "Thực tế: {$actualWords} từ | Mục tiêu: {$target} từ | Giới hạn cho phép: {$minAllowed}–{$maxAllowed} từ",
                ],
            ];
        }

        return [
            'key' => 'word_count_within_target',
            'passed' => true,
            'status' => 'passed',
            'message' => "Độ dài bài viết ({$actualWords} từ) nằm đúng trong giới hạn mục tiêu {$target} từ ({$minAllowed}–{$maxAllowed} từ)",
        ];
    }

    /**
     * Gate 12B: Kiểm tra toàn vẹn ngữ nghĩa & cấu trúc sau biên tập/tự sửa (đa ngành):
     * danh sách đủ số thứ tự, bảng không có ô vô nghĩa/rỗng, không có tiêu đề mồ côi, không có câu trỏ tới ý đã bị xóa.
     */
    protected function checkContentCoherenceIntegrity(
        Article $article,
        ?Website $website = null,
        ?BrandKnowledgeBase $brand = null
    ): array {
        $policy = app(IndustryRiskPolicyService::class)->resolveForWebsite($website, $brand);
        $industryKey = (string) ($policy['industry_key'] ?? 'other');
        $result = app(ContentCoherenceValidator::class)->analyze((string) $article->content, $industryKey);

        if (! $result['passed']) {
            return [
                'key' => 'content_coherence_integrity',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($result['issues']).' lỗi mạch lạc/toàn vẹn cấu trúc nội dung — '.implode(' | ', array_slice($result['issues'], 0, 3)),
                'details' => $result['issues'],
            ];
        }

        return [
            'key' => 'content_coherence_integrity',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Nội dung mạch lạc: danh sách đủ thứ tự, bảng biểu hợp lệ, không có câu trỏ lơ lửng hay tiêu đề rỗng',
        ];
    }

    /**
     * Gate 14: Internal link CHỈ được trỏ tới bài viết ĐÃ ĐĂNG (`status = published`), cấm trỏ bài draft/review/approved/failed.
     */
    protected function checkInternalLinksPublishedOnly(Article $article, ?Website $website = null): array
    {
        $html = (string) $article->content;
        if (trim($html) === '') {
            return [
                'key' => 'internal_links_published_only',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Tất cả liên kết nội bộ đều hợp lệ (chỉ trỏ bài đã đăng)',
            ];
        }

        $bodyHtml = (string) preg_replace(
            '/<h2\b[^>]*>\s*Nguồn\s+tham\s+khảo\s*<\/h2>[\s\S]*?(?=<h2\b|<blockquote\b|$)/iu',
            '',
            $html
        );

        if (! preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']+)\1[^>]*>([\s\S]*?)<\/a>/iu', $bodyHtml, $links, PREG_SET_ORDER)) {
            return [
                'key' => 'internal_links_published_only',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Tất cả liên kết nội bộ đều hợp lệ (chỉ trỏ bài đã đăng)',
            ];
        }

        $authority = app(SourceAuthorityPolicyService::class);
        $ownUrl = (string) ($website?->domain ?: $website?->url ?: '');
        $ownDomain = $authority->extractDomain($ownUrl);

        $siteArticles = $article->website_id
            ? Article::query()
                ->where('website_id', $article->website_id)
                ->get(['id', 'title', 'slug', 'wp_slug', 'wordpress_post_url', 'canonical_url', 'status'])
            : collect();

        $violations = [];

        foreach ($links as $link) {
            $href = trim(html_entity_decode($link[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
                continue;
            }

            $isRelative = str_starts_with($href, '/') && ! str_starts_with($href, '//');
            $hrefDomain = $isRelative ? $ownDomain : $authority->extractDomain($href);

            // Chỉ kiểm tra internal link trỏ về chính website hoặc đường dẫn nội bộ
            if (! $isRelative && ($ownDomain === '' || $hrefDomain !== $ownDomain)) {
                continue;
            }

            $normHref = rtrim(strtolower($href), '/');
            $path = trim((string) parse_url($href, PHP_URL_PATH), '/');
            $slugCandidate = $path !== '' ? basename($path) : '';

            if ($path === '' && ! $isRelative) {
                // Trang chủ doanh nghiệp -> hợp lệ
                continue;
            }

            foreach ($siteArticles as $cand) {
                $candStatus = $cand->status instanceof ArticleStatus ? $cand->status->value : (string) $cand->status;
                $candWpUrl = rtrim(strtolower(trim((string) ($cand->wordpress_post_url ?? ''))), '/');
                $candCanonUrl = rtrim(strtolower(trim((string) ($cand->canonical_url ?? ''))), '/');
                $candSlug = trim((string) ($cand->slug ?? ''));
                $candWpSlug = trim((string) ($cand->wp_slug ?? ''));

                $matchesArticle = ($candWpUrl !== '' && $normHref === $candWpUrl)
                    || ($candCanonUrl !== '' && $normHref === $candCanonUrl)
                    || ($slugCandidate !== '' && $candSlug !== '' && strtolower($slugCandidate) === strtolower($candSlug))
                    || ($slugCandidate !== '' && $candWpSlug !== '' && strtolower($slugCandidate) === strtolower($candWpSlug))
                    || ($isRelative && $path === 'articles/'.$cand->id);

                if (! $matchesArticle) {
                    continue;
                }

                if ($candStatus !== ArticleStatus::PUBLISHED->value) {
                    $violations[] = sprintf(
                        'Liên kết nội bộ trỏ tới bài viết CHƯA ĐĂNG (#%d, trạng thái: %s): %s',
                        $cand->id,
                        $candStatus,
                        $href
                    );
                }
                break;
            }
        }

        if (! empty($violations)) {
            $violations = array_values(array_unique($violations));

            return [
                'key' => 'internal_links_published_only',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($violations).' liên kết nội bộ trỏ tới bài viết chưa đăng — '.implode('; ', $violations),
                'details' => $violations,
            ];
        }

        return [
            'key' => 'internal_links_published_only',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Tất cả liên kết nội bộ đều hợp lệ (chỉ trỏ bài đã đăng)',
        ];
    }

    /**
     * Quét HTML bài viết để phát hiện lời phản hồi / giải thích / văn hội thoại của AI.
     *
     * @return array<int, string>
     */
    public function detectAiConversationalText(string $html): array
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return [];
        }

        $found = [];

        // 1. Văn bản trần nằm trước thẻ HTML đầu tiên chứa dấu hiệu lời phản hồi AI
        if (preg_match('/^([^<]{15,})/u', $trimmed, $leadingMatch)) {
            $leading = trim($leadingMatch[1]);
            if (preg_match('/(?:tôi\s+(?:không|đã|sẽ|xin|trả\s+về)|vì\s+vậy\s+tôi|dưới\s+đây\s+là|chắc\s+chắn\s+rồi|html\s+bài\s+viết|lỗi\s+(?:gate|giá)|article_facts|fact\s*#\d+|here\s+is|i\s+cannot|as\s+an\s+ai)/iu', $leading)) {
                $found[] = 'Đoạn mở đầu chứa lời phản hồi của AI: "'.mb_substr($leading, 0, 140, 'UTF-8').'"';
            }
        }

        // 2. Các mẫu văn hội thoại / meta-commentary của AI ở bất kỳ đâu trong bài
        $plainText = $this->htmlToSpacedPlainText($trimmed);
        $patterns = [
            '/tôi\s+không\s+(?:thể\s+)?tìm\s+thấy\s+(?:lỗi|giá|mục)/iu' => 'Lời giải thích của AI ("Tôi không tìm thấy lỗi/giá...")',
            '/tôi\s+không\s+thấy\s+(?:lỗi|giá)\s+["“]/iu' => 'Lời giải thích của AI ("Tôi không thấy lỗi/giá...")',
            '/vì\s+vậy\s+tôi\s+trả\s+về\s+nguyên\s+văn/iu' => 'Lời phản hồi của AI ("Vì vậy tôi trả về nguyên văn...")',
            '/không\s+có\s+thay\s+đổi\s+nào\s+cần\s+thiết\s+để\s+khắc\s+phục\s+lỗi\s+gate/iu' => 'Bình luận kỹ thuật về gate của AI',
            '/trong\s+html\s+bài\s+viết\s+hiện\s+tại/iu' => 'Nhắc trực tiếp "HTML bài viết hiện tại"',
            '/\barticle_facts\b|\bfact\s*#\d+\b|\bpublish\s+gate\b/iu' => 'Nhắc thuật ngữ nội bộ hệ thống (article_facts / Fact # / Publish Gate)',
            '/(?:^|[\.\!\?\n]\s*)(?:dưới\s+đây\s+là\s+(?:bài\s+viết|phiên\s+bản|nội\s+dung\s+html)\s+(?:đã\s+(?:chỉnh\s+sửa|viết\s+lại|sửa\s+sạch|hoàn\s+thiện)|sau\s+khi\s+sửa)|chắc\s+chắn\s+rồi[,\!]|tôi\s+đã\s+(?:viết\s+lại|chỉnh\s+sửa|cập\s+nhật)\s+(?:bài\s+viết|html)|như\s+bạn\s+đã\s+yêu\s+cầu)/iu' => 'Câu mở đầu hội thoại của AI',
            '/\b(?:here\s+is\s+the\s+(?:rewritten|updated|revised)\s+(?:html|article)|i\s+cannot\s+find\s+the\s+(?:price|error)|as\s+an\s+ai\s+(?:language\s+)?model)\b/iu' => 'Lời phản hồi hội thoại tiếng Anh của AI',
        ];

        foreach ($patterns as $pattern => $label) {
            if (preg_match($pattern, $plainText, $m)) {
                $found[] = $label.': "'.trim($m[0]).'"';
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Gate 1: Hứa giá mà không có giá thật HOẶC giá nêu trong bài không khớp pricing_info đã nhập
     * HOẶC dùng giá của loại dịch vụ khác (vd: giá chung cư áp cho nhà máy).
     */
    protected function checkPricePromiseAndAccuracy(Article $article, ?BrandKnowledgeBase $brand): array
    {
        $metaText = implode(' ', array_filter([
            (string) $article->title,
            (string) $article->seo_title,
            (string) $article->seo_description,
        ]));

        $promisesPrice = (bool) preg_match('/bảng\s+giá|bảng\s+chi\s+phí|giá\s+chi\s+tiết|báo\s+giá|chi\s+phí\s+tham\s+khảo|(?:mức\s+)?giá\s+tham\s+khảo|dự\s+toán\s+chi\s+phí|ước\s+tính\s+chi\s+phí|chi\s+phí\s+dự\s+kiến|chi\s+phí\s+dịch\s+vụ/iu', $metaText);
        $plainContent = $this->htmlToSpacedPlainText((string) $article->content);
        $articlePrices = $this->extractPriceValues($plainContent);

        $declaredEntries = $this->collectDeclaredPricingEntries($brand);
        $declaredRanges = [];
        foreach ($declaredEntries as $entry) {
            foreach ($entry['ranges'] as $r) {
                $declaredRanges[] = $r;
            }
        }

        $articleService = $this->resolveArticleServiceProfile($article, $brand);
        $hasSurveyNotice = (bool) preg_match('/cần\s+khảo\s+sát|khảo\s+sát\s+(?:thực\s+tế|trực\s+tiếp|miễn\s+phí|riêng)|liên\s+hệ\s+.*khảo\s+sát/iu', $plainContent);

        if ($promisesPrice && empty($articlePrices)) {
            $applicableEntries = $this->filterPricingEntriesForService($declaredEntries, $articleService);
            // Nếu chưa có bảng giá riêng cho đúng loại dịch vụ và bài đã ghi rõ cần khảo sát -> hợp lệ
            if (empty($applicableEntries) && $articleService['has_specific_service'] && $hasSurveyNotice) {
                return [
                    'key' => 'price_promise_verified',
                    'passed' => true,
                    'status' => 'passed',
                    'message' => 'Chưa có bảng giá riêng cho loại dịch vụ mục tiêu; bài viết đã ghi rõ cần khảo sát thực tế',
                ];
            }

            if (empty($applicableEntries) && $articleService['has_specific_service'] && ! $hasSurveyNotice) {
                return [
                    'key' => 'price_promise_verified',
                    'passed' => false,
                    'status' => 'failed',
                    'message' => 'Chặn đăng: Chưa có giá đúng loại dịch vụ ('.$articleService['label'].'); cần ghi rõ cần khảo sát thực tế thay vì hứa bảng giá.',
                ];
            }

            return [
                'key' => 'price_promise_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Tiêu đề/mô tả hứa hẹn bảng giá hoặc bảng chi phí nhưng nội dung không có số liệu giá thật.',
            ];
        }

        if (empty($articlePrices)) {
            return [
                'key' => 'price_promise_verified',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không hứa bảng giá hoặc không nêu giá cụ thể cần đối chiếu',
            ];
        }

        if (empty($declaredRanges)) {
            return [
                'key' => 'price_promise_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Bài viết nêu số liệu giá nhưng hồ sơ thương hiệu chưa khai báo pricing_info để đối chiếu.',
                'details' => array_map(fn ($p) => $p['raw'], $articlePrices),
            ];
        }

        $mismatches = [];
        $serviceMismatches = [];

        foreach ($articlePrices as $priceItem) {
            if (! $this->priceMatchesDeclaredRanges($priceItem['amount'], $priceItem['currency'], $declaredRanges)) {
                $mismatches[] = $priceItem['raw'];

                continue;
            }

            // Kiểm tra loại dịch vụ: giá của loại dịch vụ khác (vd: chung cư) KHÔNG được dùng cho loại dịch vụ của bài (vd: nhà máy)
            if ($articleService['has_specific_service']) {
                $matchingEntries = $this->findEntriesMatchingPrice($priceItem['amount'], $priceItem['currency'], $declaredEntries);
                $hasCompatibleService = false;
                $conflictingServices = [];

                foreach ($matchingEntries as $entry) {
                    if ($this->isPricingEntryCompatibleWithService($entry, $articleService)) {
                        $hasCompatibleService = true;
                        break;
                    }
                    if ($entry['service_label'] !== '') {
                        $conflictingServices[] = $entry['service_label'];
                    }
                }

                if (! $hasCompatibleService && ! empty($conflictingServices)) {
                    $serviceMismatches[] = $priceItem['raw'].' (thuộc: '.implode(', ', array_unique($conflictingServices)).')';
                }
            }
        }

        if (! empty($mismatches)) {
            return [
                'key' => 'price_promise_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Giá nêu trong bài không khớp pricing_info đã nhập: '.implode(', ', array_unique($mismatches)),
                'details' => array_values(array_unique($mismatches)),
            ];
        }

        if (! empty($serviceMismatches)) {
            return [
                'key' => 'price_promise_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Giá nêu trong bài gắn với loại dịch vụ khác, không áp dụng cho "'.$articleService['label'].'" (khi không có giá đúng loại phải ghi cần khảo sát): '.implode('; ', array_unique($serviceMismatches)),
                'details' => array_values(array_unique($serviceMismatches)),
            ];
        }

        return [
            'key' => 'price_promise_verified',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Số liệu giá trong bài khớp với pricing_info và đúng loại dịch vụ đã khai báo',
        ];
    }

    /**
     * Gate 2: Bài "top" phải có danh sách thực thể và MỖI mục phải khớp verified_entities có source_url.
     * Trang đối thủ tự quảng cáo không tính là xác minh.
     */
    protected function checkTopListPromise(Article $article): array
    {
        $metaText = implode(' ', array_filter([
            (string) $article->title,
            (string) $article->seo_title,
            (string) $article->seo_description,
        ]));

        $promisesTop = (bool) preg_match('/\btop\s+(?:\d+\s+)?[a-zà-ỹ]/iu', $metaText);
        if (! $promisesTop) {
            return [
                'key' => 'top_list_verified',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không phải bài dạng Top hoặc không yêu cầu danh sách thực thể',
            ];
        }

        $listItems = $this->extractTopListItems((string) $article->content);
        if (count($listItems) < 3) {
            return [
                'key' => 'top_list_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Tiêu đề/mô tả hứa hẹn "Top" nhưng nội dung không có danh sách tối thiểu 3 đơn vị/phòng khám thực tế.',
            ];
        }

        $verifiedEntities = $this->resolveVerifiedEntitiesForArticle($article);
        if (empty($verifiedEntities)) {
            return [
                'key' => 'top_list_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Bài dạng "Top" thiếu danh sách verified_entities có source_url hợp lệ để đối chiếu.',
                'details' => $listItems,
            ];
        }

        $unmatchedItems = [];
        foreach ($listItems as $itemLabel) {
            if (! $this->matchesAnyVerifiedEntity($itemLabel, $verifiedEntities)) {
                $unmatchedItems[] = $itemLabel;
            }
        }

        if (! empty($unmatchedItems)) {
            return [
                'key' => 'top_list_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Các mục trong danh sách Top chưa khớp verified_entities có source_url hợp lệ: '.implode('; ', $unmatchedItems),
                'details' => $unmatchedItems,
            ];
        }

        return [
            'key' => 'top_list_verified',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Tất cả mục trong danh sách Top đều khớp verified_entities có source_url hợp lệ',
        ];
    }

    /**
     * Gate 3: USP không mặc nhiên là đã xác minh. Claim cần có bằng chứng và người xác nhận.
     * AI trích claim, code đối chiếu, không khớp thì chặn.
     */
    protected function checkUnverifiedClaims(Article $article, ?BrandKnowledgeBase $brand): array
    {
        $bp = $brand && is_array($brand->business_profile) ? $brand->business_profile : [];
        $eeat = $brand && is_array($brand->eeat_credentials) ? $brand->eeat_credentials : [];

        $verifiedClaims = $this->collectValidVerifiedClaims($eeat, $bp);
        $extractedClaims = $this->claimExtractor->extract($article, $brand, allowAiExtraction: false);

        $violations = [];
        foreach ($extractedClaims as $claim) {
            $claimText = $claim['text'];
            $category = $claim['category'];

            // 1. Kiểm tra khớp với verified_claims (BẮT BUỘC có đủ claim + evidence + verified_by)
            if ($this->claimMatchesVerifiedClaims($claimText, $verifiedClaims)) {
                continue;
            }

            // 2. Các tuyên bố y khoa tuyệt đối (không đau 100%, cam kết khỏi 100%) luôn chặn nếu không có verified_claim
            if ($category === 'medical_absolute') {
                $violations[] = 'Claim y khoa phóng đại/chưa xác minh: "'.$claimText.'"';

                continue;
            }

            // 2b. Kinh nghiệm lâm sàng / trải nghiệm thực tế điều trị bịa đặt (chưa có verified_claim & tác giả xác minh)
            if ($category === 'clinical_experience') {
                $violations[] = 'Kinh nghiệm lâm sàng/trải nghiệm điều trị chưa có bằng chứng & nguồn xác minh: "'.$claimText.'"';

                continue;
            }

            // 3. USP không mặc nhiên là đã xác minh — bắt buộc phải có trong verified_claims có bằng chứng & người xác nhận
            if ($category === 'usp') {
                $violations[] = 'USP chưa có bằng chứng & người xác nhận trong verified_claims: "'.$claimText.'"';

                continue;
            }

            // 4. Đối chiếu với trường Tier A tương ứng nếu không nằm trong verified_claims
            if ($category === 'warranty') {
                $warrantyPolicy = trim((string) ($bp['warranty_policy'] ?? ''));
                if ($warrantyPolicy !== '' && $this->textMatchesReference($claimText, $warrantyPolicy)) {
                    continue;
                }
                $violations[] = 'Claim bảo hành chưa được xác minh trong warranty_policy hoặc verified_claims: "'.$claimText.'"';

                continue;
            }

            if ($category === 'license') {
                $operatingLicense = trim((string) ($eeat['operating_license'] ?? ''));
                if ($operatingLicense !== '' && $this->licenseMatchesReference($claimText, $operatingLicense)) {
                    continue;
                }
                $violations[] = 'Số giấy phép nêu trong bài chưa khớp eeat_credentials.operating_license: "'.$claimText.'"';

                continue;
            }

            if ($category === 'qualification') {
                $qualPool = implode(' ', array_merge(
                    (array) ($eeat['expert_team'] ?? []),
                    (array) ($eeat['verified_qualifications'] ?? [])
                ));
                if (trim($qualPool) !== '' && $this->textMatchesReference($claimText, $qualPool)) {
                    continue;
                }
                $violations[] = 'Claim bằng cấp/tu nghiệp chưa có trong eeat_credentials hoặc verified_claims: "'.$claimText.'"';

                continue;
            }

            if ($category === 'business_promise') {
                $businessPool = implode("\n", array_filter([
                    (string) ($bp['pricing_info'] ?? ''),
                    (string) ($bp['sales_policy'] ?? ''),
                    (string) ($bp['warranty_policy'] ?? ''),
                    (string) ($bp['competitive_differentiation'] ?? ''),
                ]));
                if (trim($businessPool) !== '' && $this->textMatchesReference($claimText, $businessPool)) {
                    continue;
                }
                $violations[] = 'Khẳng định/cam kết doanh nghiệp chưa có trong dữ liệu thương hiệu đã xác minh: "'.$claimText.'"';

                continue;
            }

            // Các claim khác (AI trích xuất, chứng nhận, giải thưởng, số liệu thành tựu) không khớp verified_claims -> chặn!
            $violations[] = 'Claim chưa có bằng chứng & người xác nhận (verified_claims): "'.$claimText.'"';
        }

        $passed = empty($violations);

        return [
            'key' => 'unverified_claims_blocked',
            'passed' => $passed,
            'status' => $passed ? 'passed' : 'failed',
            'message' => $passed
                ? 'Tất cả claim trích xuất đều khớp bằng chứng đã xác minh'
                : 'Chặn đăng: Phát hiện claim chưa xác minh — '.implode('; ', $violations),
            'details' => $violations,
        ];
    }

    /**
     * Gate 4: Kiểm tra duyệt bài theo chính sách rủi ro ngành (IndustryRiskPolicyService):
     * - Ngành rủi ro cao (healthcare, legal, finance): bắt buộc có người duyệt chuyên môn + duyệt từng bài (sửa phải duyệt lại).
     * - Ngành rủi ro trung bình (beauty, real_estate, education, food_beverage, other/chưa rõ): bắt buộc duyệt tay từng bài trước khi đăng (sửa phải duyệt lại).
     * - Ngành rủi ro thấp (technology, ecommerce, travel, manufacturing): không bắt buộc duyệt chuyên môn (trừ khi website siết chặt hơn).
     */
    protected function checkMedicalReviewer(
        Article $article,
        ?Website $website,
        ?BrandKnowledgeBase $brand,
        bool $requireSystemApproval
    ): array {
        $policy = app(IndustryRiskPolicyService::class)->resolveForWebsite($website, $brand);

        if ($policy['requires_specialist_reviewer']) {
            $eeat = $brand && is_array($brand->eeat_credentials) ? $brand->eeat_credentials : [];
            $hasSpecialistProfile = filled(trim((string) ($eeat['content_reviewer'] ?? '')))
                || filled(trim((string) ($article->medical_reviewer_name ?? '')));

            if (! $hasSpecialistProfile) {
                return [
                    'key' => 'medical_reviewer_required',
                    'passed' => false,
                    'status' => 'failed',
                    'message' => 'Chặn đăng: Bài viết nhóm rủi ro cao ('.$policy['industry_key'].') thiếu thông tin người duyệt chuyên môn (eeat_credentials.content_reviewer).',
                ];
            }

            if ($requireSystemApproval && ! $article->hasValidMedicalApproval()) {
                return [
                    'key' => 'medical_reviewer_required',
                    'passed' => false,
                    'status' => 'failed',
                    'message' => 'Chặn đăng: Bài viết nhóm rủi ro cao ('.$policy['industry_key'].') chưa được duyệt chuyên môn theo từng bài hoặc nội dung đã bị sửa sau khi duyệt (cần duyệt lại).',
                ];
            }

            return [
                'key' => 'medical_reviewer_required',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Đã có duyệt chuyên môn hợp lệ cho bài viết này',
            ];
        }

        if ($policy['requires_human_approval'] && $requireSystemApproval && ! $article->hasValidMedicalApproval()) {
            return [
                'key' => 'medical_reviewer_required',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Ngành rủi ro trung bình ('.$policy['industry_key'].') bắt buộc duyệt tay theo từng bài trước khi xuất bản (hoặc cần duyệt lại sau khi sửa nội dung).',
            ];
        }

        return [
            'key' => 'medical_reviewer_required',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Đạt yêu cầu phê duyệt theo mức rủi ro ngành ('.$policy['industry_key'].' / '.$policy['risk_level'].')',
        ];
    }

    /**
     * Gate 5: Hậu kiểm post_writing_fact_check rớt thì chặn đăng, không chỉ ghi log.
     */
    protected function checkPostWritingFactCheck(Article $article): array
    {
        $factCheck = data_get($article->pipeline_status, 'post_writing_fact_check');
        if (! is_array($factCheck)) {
            return [
                'key' => 'post_writing_fact_check_passed',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Chưa có cờ lỗi hậu kiểm sau viết bài',
            ];
        }

        $passed = (bool) ($factCheck['passed'] ?? true);
        $violations = (array) ($factCheck['claim_violations'] ?? []);
        $criticalErrors = (array) ($factCheck['critical_errors'] ?? []);

        if (! $passed || ! empty($violations) || ! empty($criticalErrors)) {
            $details = [];
            foreach ($criticalErrors as $err) {
                $details[] = is_string($err) ? $err : json_encode($err, JSON_UNESCAPED_UNICODE);
            }
            foreach ($violations as $v) {
                $details[] = is_array($v) ? (string) ($v['message'] ?? $v['matched'] ?? 'Vi phạm xác thực') : (string) $v;
            }
            $details = array_values(array_unique(array_filter($details)));

            return [
                'key' => 'post_writing_fact_check_passed',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Hậu kiểm tính chính xác sau khi viết (post_writing_fact_check) thất bại'.(! empty($details) ? ' — '.implode('; ', $details) : '.'),
                'details' => $details,
            ];
        }

        return [
            'key' => 'post_writing_fact_check_passed',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Hậu kiểm tính chính xác sau khi viết đạt yêu cầu',
        ];
    }

    /**
     * Gate 7: Kiểm tra mâu thuẫn mốc thời gian trong cùng bài viết (tiêu đề giai đoạn vs nội dung bên trong, hoặc 2 câu trái ngược cho cùng hành động).
     */
    protected function checkTimelineConsistency(Article $article): array
    {
        $result = app(TimelineConsistencyService::class)->analyze((string) $article->content);
        if (! $result['passed']) {
            return [
                'key' => 'timeline_consistency_checked',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện mốc thời gian mâu thuẫn trong bài viết — '.implode(' | ', $result['conflicts']),
                'details' => $result['conflicts'],
            ];
        }

        return [
            'key' => 'timeline_consistency_checked',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Các mốc thời gian trong bài viết nhất quán',
        ];
    }

    /**
     * Gate 8: Không cho phép lặp cùng một URL hình ảnh nhiều lần trong bài viết.
     */
    protected function checkNoDuplicateImages(Article $article): array
    {
        $html = (string) $article->content;
        if ($html === '' || ! preg_match_all('/<img\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/iu', $html, $matches)) {
            return [
                'key' => 'no_duplicate_images',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không phát hiện ảnh bị chèn lặp lại trong bài viết',
            ];
        }

        $counts = [];
        foreach ($matches[2] as $rawSrc) {
            $norm = trim(html_entity_decode($rawSrc, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($norm === '') {
                continue;
            }
            $counts[$norm] = ($counts[$norm] ?? 0) + 1;
        }

        $duplicates = array_keys(array_filter($counts, static fn (int $c) => $c > 1));
        if (! empty($duplicates)) {
            return [
                'key' => 'no_duplicate_images',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($duplicates).' ảnh bị chèn lặp lại nhiều lần trong nội dung bài viết.',
                'details' => $duplicates,
            ];
        }

        return [
            'key' => 'no_duplicate_images',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Không phát hiện ảnh bị chèn lặp lại trong bài viết',
        ];
    }

    /**
     * Gate 9: CTA / phần Kết luận phải bám sát đúng chủ đề bài viết, không quảng cáo dịch vụ lạc chủ đề.
     */
    protected function checkCtaTopicAlignment(Article $article): array
    {
        $html = (string) $article->content;
        if ($html === '') {
            return [
                'key' => 'cta_topic_aligned',
                'passed' => true,
                'status' => 'passed',
                'message' => 'CTA phù hợp với chủ đề bài viết',
            ];
        }

        $topicText = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title)), 'UTF-8');

        // Trích phần Kết luận (từ <h2>Kết luận</h2> trở đi) hoặc 2 đoạn <p> cuối cùng
        $ctaSectionHtml = '';
        if (preg_match('/<h2[^>]*>[^<]*(?:kết\s+luận|tổng\s+kết|liên\s+hệ|đặt\s+lịch)[^<]*<\/h2>([\s\S]*)$/iu', $html, $m)) {
            $ctaSectionHtml = $m[1];
        } elseif (preg_match_all('/<p\b[^>]*>[\s\S]*?<\/p>/iu', $html, $pm) && ! empty($pm[0])) {
            $ctaSectionHtml = implode(' ', array_slice($pm[0], -2));
        }

        $ctaText = mb_strtolower(trim(html_entity_decode(strip_tags($ctaSectionHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'UTF-8');
        if ($ctaText === '') {
            return [
                'key' => 'cta_topic_aligned',
                'passed' => true,
                'status' => 'passed',
                'message' => 'CTA phù hợp với chủ đề bài viết',
            ];
        }

        // Chỉ kiểm tra chéo khi bài viết tập trung vào một dịch vụ/chủ đề chuyên biệt cụ thể
        $specializedServiceClusters = [
            'tooth_extraction' => [
                'label' => 'nhổ răng / chăm sóc sau nhổ răng',
                'pattern' => '/nhổ\s+răng|răng\s+khôn|sau\s+(?:khi\s+)?nhổ/u',
            ],
            'orthodontics' => [
                'label' => 'niềng răng / chỉnh nha',
                'pattern' => '/niềng\s+răng|chỉnh\s+nha|mắc\s+cài|hàm\s+duy\s+trì|invisalign/u',
            ],
            'porcelain' => [
                'label' => 'bọc răng sứ / dán sứ Veneer',
                'pattern' => '/bọc\s+răng\s+sứ|dán\s+sứ|veneer|răng\s+sứ\s+emax/u',
            ],
            'implant' => [
                'label' => 'cấy ghép Implant',
                'pattern' => '/cấy\s+ghép\s+implant|trồng\s+răng\s+implant/u',
            ],
            'whitening' => [
                'label' => 'tẩy trắng răng',
                'pattern' => '/tẩy\s+trắng\s+răng/u',
            ],
        ];

        $topicClusters = [];
        foreach ($specializedServiceClusters as $key => $cfg) {
            if (preg_match($cfg['pattern'], $topicText)) {
                $topicClusters[] = $key;
            }
        }

        // Nếu bài là tổng quan chung (vd "nha khoa uy tín quận 1") không khóa 1 dịch vụ cụ thể -> không chặn chéo
        if (empty($topicClusters)) {
            return [
                'key' => 'cta_topic_aligned',
                'passed' => true,
                'status' => 'passed',
                'message' => 'CTA phù hợp với chủ đề bài viết',
            ];
        }

        $offTopicPromotions = [];
        foreach ($specializedServiceClusters as $key => $cfg) {
            if (in_array($key, $topicClusters, true)) {
                continue;
            }
            if (preg_match($cfg['pattern'], $ctaText)) {
                $offTopicPromotions[] = $cfg['label'];
            }
        }

        if (! empty($offTopicPromotions)) {
            return [
                'key' => 'cta_topic_aligned',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phần Kết luận/CTA đang quảng cáo dịch vụ lạc chủ đề bài viết ('.implode(', ', $offTopicPromotions).'). CTA phải bám sát đúng chủ đề bài viết.',
                'details' => $offTopicPromotions,
            ];
        }

        return [
            'key' => 'cta_topic_aligned',
            'passed' => true,
            'status' => 'passed',
            'message' => 'CTA phù hợp với chủ đề bài viết',
        ];
    }

    /**
     * Gate 10: FAQ không có câu trả lời (trong HTML hoặc dữ liệu faqs) thì chặn đăng.
     */
    protected function checkFaqAnswersComplete(Article $article): array
    {
        $issues = [];

        // 1. Kiểm tra dữ liệu structured faqs (nếu có)
        foreach ((array) ($article->faqs ?? []) as $idx => $faq) {
            if (! is_array($faq)) {
                continue;
            }
            $question = trim((string) ($faq['question'] ?? ''));
            $answer = trim(html_entity_decode(strip_tags((string) ($faq['answer'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($question !== '' && mb_strlen($answer, 'UTF-8') < 10) {
                $issues[] = 'FAQ JSON #'.($idx + 1).' ("'.$question.'") thiếu câu trả lời.';
            }
        }

        // 2. Kiểm tra mục FAQ trong HTML bài viết
        foreach ($this->findIncompleteHtmlFaqQuestions((string) $article->content) as $q) {
            $issues[] = 'Câu hỏi FAQ trong nội dung chưa có câu trả lời: "'.$q.'"';
        }

        if (! empty($issues)) {
            return [
                'key' => 'faq_answers_complete',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Mục FAQ có câu hỏi không có câu trả lời hoàn chỉnh — '.implode('; ', $issues),
                'details' => $issues,
            ];
        }

        return [
            'key' => 'faq_answers_complete',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Tất cả câu hỏi FAQ đều có câu trả lời hoàn chỉnh',
        ];
    }

    /**
     * Tìm các câu hỏi trong phần <h2>Câu hỏi thường gặp / FAQ</h2> của HTML không có câu trả lời
     * hoặc bị cắt cụt thẻ (ví dụ "<p" chưa đóng).
     *
     * @return array<int, string>
     */
    public function findIncompleteHtmlFaqQuestions(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        if (! preg_match('/<h2\b[^>]*>[^<]*(?:câu\s+hỏi\s+thường\s+gặp|\bfaq\b|hỏi\s+đáp|giải\s+đáp\s+thắc\s+mắc)[^<]*<\/h2>([\s\S]*?)(?=<h2\b|<blockquote\b|$)/iu', $html, $secMatch)) {
            return [];
        }

        $faqSection = $secMatch[1];
        if (! preg_match_all('/<(h3|h4|dt)\b[^>]*>([\s\S]*?)<\/\1>/iu', $faqSection, $qMatches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $incomplete = [];
        $count = count($qMatches[0]);

        for ($i = 0; $i < $count; $i++) {
            $questionText = trim(html_entity_decode(strip_tags($qMatches[2][$i][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $startPos = $qMatches[0][$i][1] + strlen($qMatches[0][$i][0]);
            $endPos = ($i + 1 < $count) ? $qMatches[0][$i + 1][1] : strlen($faqSection);
            $answerSlice = substr($faqSection, $startPos, max(0, $endPos - $startPos));

            // Thẻ mở bị cắt cụt (vd "<p" không có ">")
            $hasTruncatedTag = (bool) preg_match('/<[a-zA-Z][^>]*$/u', trim($answerSlice));
            $answerPlain = $this->htmlToSpacedPlainText($answerSlice);

            if ($hasTruncatedTag || mb_strlen($answerPlain, 'UTF-8') < 10) {
                $incomplete[] = $questionText !== '' ? $questionText : 'Câu hỏi #'.($i + 1);
            }
        }

        return $incomplete;
    }

    /**
     * Gate 11: Mục Nguồn tham khảo KHÔNG được liệt kê website đối thủ (theo SERP hoặc ngành nghề của trang)
     * và chỉ giữ nguồn thực sự chứng minh ít nhất 1 câu trong bài.
     */
    protected function checkReferencesCleanAndUsed(Article $article, ?Website $website = null, ?BrandKnowledgeBase $brand = null): array
    {
        $html = (string) $article->content;
        if ($html === '' || ! preg_match('/<h2\b[^>]*>\s*Nguồn\s+tham\s+khảo\s*<\/h2>([\s\S]*?)(?=<h2\b|<blockquote\b|$)/iu', $html, $refMatch)) {
            return [
                'key' => 'references_clean_and_used',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không có mục nguồn tham khảo vi phạm',
            ];
        }

        $refSection = $refMatch[1];
        if (! preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\1[^>]*>([\s\S]*?)<\/a>/iu', $refSection, $links, PREG_SET_ORDER)) {
            return [
                'key' => 'references_clean_and_used',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không có liên kết nguồn tham khảo vi phạm',
            ];
        }

        $authority = app(SourceAuthorityPolicyService::class);
        $competitorDomains = $this->collectCompetitorDomains($article);
        $ownUrl = (string) ($website?->domain ?: $website?->url ?: '');
        $websiteNiche = (string) ($website?->niche ?? '');
        $primaryIndustry = (string) data_get($brand?->business_profile, 'primary_industry', '');
        $productCatalog = is_array($brand?->product_catalog) ? $brand->product_catalog : [];

        // Tách phần thân bài (loại bỏ mục Nguồn tham khảo) để kiểm tra nguồn có thật sự chứng minh câu nào không
        $bodyWithoutRefs = (string) preg_replace(
            '/<h2\b[^>]*>\s*Nguồn\s+tham\s+khảo\s*<\/h2>[\s\S]*?(?=<h2\b|<blockquote\b|$)/iu',
            '',
            $html
        );
        $bodyPlain = $this->htmlToSpacedPlainText($bodyWithoutRefs);
        $bodyLower = mb_strtolower($bodyPlain, 'UTF-8');

        $facts = \App\Models\ArticleFact::query()
            ->where('article_id', $article->id)
            ->where('verification_status', \App\Models\ArticleFact::STATUS_VERIFIED)
            ->get();
        $factVerifier = app(ArticleFactVerificationService::class);

        $competitorFound = [];
        $unusedFound = [];

        foreach ($links as $link) {
            $url = trim(html_entity_decode($link[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $label = trim(html_entity_decode(strip_tags($link[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $domain = $authority->extractDomain($url);

            if ($domain === '' || $authority->isExcludedDomain($url)) {
                $competitorFound[] = $domain ?: $url;

                continue;
            }

            // 1. Kiểm tra đối thủ theo danh sách SERP/CompetitorAnalysis HOẶC theo ngành nghề của trang
            $isOfficialTier1 = $authority->authorityTier($url) === 1;
            $isSerpCompetitor = ! $isOfficialTier1 && in_array($domain, $competitorDomains, true);
            $isIndustryCompetitor = $authority->isIndustryCompetitor(
                $url,
                $label,
                $ownUrl,
                $websiteNiche,
                $primaryIndustry,
                $productCatalog
            );

            if ($isSerpCompetitor || $isIndustryCompetitor) {
                $competitorFound[] = $domain;

                continue;
            }

            // 2. Nếu bài có article_facts: nguồn bắt buộc phải chứng minh ít nhất 1 câu trong thân bài
            if ($facts->isNotEmpty()) {
                $usedInBody = $factVerifier->isSourceUsedInArticleBody($url, $domain, $label, $bodyLower, $bodyPlain, $facts);
                if (! $usedInBody) {
                    $unusedFound[] = $domain;
                }
            }
        }

        $details = [];
        if (! empty($competitorFound)) {
            $details[] = 'Nguồn là đối thủ/không hợp lệ: '.implode(', ', array_values(array_unique($competitorFound)));
        }
        if (! empty($unusedFound)) {
            $details[] = 'Nguồn không chứng minh câu nào trong bài: '.implode(', ', array_values(array_unique($unusedFound)));
        }

        if (! empty($details)) {
            return [
                'key' => 'references_clean_and_used',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Mục Nguồn tham khảo không hợp lệ — '.implode(' | ', $details),
                'details' => $details,
            ];
        }

        return [
            'key' => 'references_clean_and_used',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Mục Nguồn tham khảo sạch, không chứa đối thủ và chỉ giữ nguồn thực sự chứng minh nội dung bài',
        ];
    }

    /**
     * Gate 12: Mỗi ý chỉ nói một lần trong thân bài (ngoại trừ tóm tắt đầu bài trước H2 đầu tiên và mục FAQ).
     */
    protected function checkNoRedundantRepetition(Article $article): array
    {
        $html = (string) $article->content;
        if ($html === '' || ! preg_match('/<h2\b/i', $html)) {
            return [
                'key' => 'no_redundant_repetition',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không phát hiện lặp ý dư thừa giữa các mục thân bài',
            ];
        }

        // Bỏ phần tóm tắt đầu bài (trước <h2> đầu tiên)
        $firstH2Pos = stripos($html, '<h2');
        $bodyHtml = $firstH2Pos !== false ? substr($html, $firstH2Pos) : $html;

        // Tách theo từng mục <h2>
        $sectionParts = preg_split('/(?=<h2\b[^>]*>)/iu', $bodyHtml, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $stopWords = [
            'là', 'của', 'và', 'các', 'cho', 'trong', 'với', 'được', 'có', 'từ', 'tại', 'theo', 'về', 'khi', 'để',
            'này', 'đó', 'những', 'một', 'như', 'hay', 'hoặc', 'nhưng', 'vì', 'do', 'nên', 'thì', 'đã', 'đang', 'sẽ',
            'các', 'cần', 'phải', 'đảm', 'bảo', 'việc', 'người', 'hơn', 'nhất', 'rất', 'cũng', 'trên', 'dưới', 'sau', 'trước',
            'quý', 'khách', 'hàng', 'chúng', 'tôi', 'bạn', 'anh', 'chị', 'luôn', 'mọi', 'từng', 'đều', 'thêm', 'ngoài',
        ];
        $stopMap = array_flip($stopWords);

        $sectionSentences = [];
        foreach ($sectionParts as $secIdx => $secHtml) {
            $heading = '';
            if (preg_match('/<h2\b[^>]*>([\s\S]*?)<\/h2>/iu', $secHtml, $hm)) {
                $heading = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $headingLower = mb_strtolower($heading, 'UTF-8');

            // Bỏ qua mục FAQ và Nguồn tham khảo theo đúng quy tắc ngoại lệ
            if (preg_match('/câu\s+hỏi\s+thường\s+gặp|\bfaq\b|hỏi\s+đáp|nguồn\s+tham\s+khảo/u', $headingLower)) {
                continue;
            }

            // Trích các câu từ <p> và <li> trong mục này
            if (! preg_match_all('/<(p|li)\b[^>]*>([\s\S]*?)<\/\1>/iu', $secHtml, $blocks)) {
                continue;
            }

            foreach ($blocks[2] as $blockInner) {
                $plain = $this->htmlToSpacedPlainText($blockInner);
                $sentences = preg_split('/(?<=[\.\!\?])\s+/u', $plain) ?: [$plain];
                foreach ($sentences as $sent) {
                    $sentClean = trim($sent);
                    if (mb_strlen($sentClean, 'UTF-8') < 40) {
                        continue;
                    }
                    $words = preg_split('/\s+/u', $this->normalizeText($sentClean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $tokens = [];
                    foreach ($words as $w) {
                        if (mb_strlen($w, 'UTF-8') >= 2 && ! isset($stopMap[$w])) {
                            $tokens[] = $w;
                        }
                    }
                    $tokens = array_values(array_unique($tokens));
                    if (count($tokens) < 6) {
                        continue;
                    }
                    $sectionSentences[] = [
                        'section_idx' => $secIdx,
                        'heading' => $heading !== '' ? $heading : 'Mục #'.($secIdx + 1),
                        'text' => $sentClean,
                        'tokens' => $tokens,
                    ];
                }
            }
        }

        $duplicates = [];
        $count = count($sectionSentences);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $sameSection = $sectionSentences[$i]['section_idx'] === $sectionSentences[$j]['section_idx'];
                $tokensA = $sectionSentences[$i]['tokens'];
                $tokensB = $sectionSentences[$j]['tokens'];
                $shared = count(array_intersect($tokensA, $tokensB));
                $minLen = min(count($tokensA), count($tokensB));
                $overlap = $minLen > 0 ? ($shared / $minLen) : 0.0;

                // Phát hiện lặp ý giữa 2 mục H2 khác nhau (>= 6 từ khóa chung & >= 62% trùng)
                // hoặc lặp gần như nguyên ý ngay trong cùng 1 mục H2 (>= 7 từ khóa chung & >= 78% trùng)
                $isCrossSectionDup = ! $sameSection && $shared >= 6 && $overlap >= 0.62;
                $isSameSectionDup = $sameSection && $shared >= 7 && $overlap >= 0.78;

                if ($isCrossSectionDup || $isSameSectionDup) {
                    $pairKey = $sameSection
                        ? 'same-'.$sectionSentences[$i]['section_idx'].'-'.$i
                        : $sectionSentences[$i]['section_idx'].'-'.$sectionSentences[$j]['section_idx'];
                    if (! isset($duplicates[$pairKey])) {
                        $duplicates[$pairKey] = $sameSection
                            ? sprintf(
                                'Lặp ý ngay trong mục "%s": "%s"',
                                $sectionSentences[$i]['heading'],
                                mb_substr($sectionSentences[$j]['text'], 0, 120, 'UTF-8')
                            )
                            : sprintf(
                                'Lặp ý giữa "%s" và "%s": "%s"',
                                $sectionSentences[$i]['heading'],
                                $sectionSentences[$j]['heading'],
                                mb_substr($sectionSentences[$j]['text'], 0, 120, 'UTF-8')
                            );
                    }
                }
            }
        }

        if (! empty($duplicates)) {
            $details = array_values($duplicates);

            return [
                'key' => 'no_redundant_repetition',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Phát hiện '.count($details).' đoạn lặp ý giữa các mục thân bài (mỗi ý chỉ nên nói 1 lần, trừ tóm tắt đầu bài và FAQ).',
                'details' => array_slice($details, 0, 5),
            ];
        }

        return [
            'key' => 'no_redundant_repetition',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Không phát hiện lặp ý dư thừa giữa các mục thân bài',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function collectCompetitorDomains(Article $article): array
    {
        $authority = app(SourceAuthorityPolicyService::class);
        $domains = [];

        foreach ($this->collectCompetitorUrls($article) as $url) {
            $d = $authority->extractDomain($url);
            if ($d !== '') {
                $domains[] = $d;
            }
        }

        // Bổ sung các nguồn SERP thương mại (không phải Tier 1/Tier 2 uy tín) từ article_facts
        $serpFactUrls = \App\Models\ArticleFact::query()
            ->where('article_id', $article->id)
            ->where('source_origin', \App\Models\ArticleFact::ORIGIN_SERP)
            ->pluck('source_url')
            ->filter()
            ->all();

        foreach ($serpFactUrls as $url) {
            if ($authority->authorityTier((string) $url) >= 3) {
                $d = $authority->extractDomain((string) $url);
                if ($d !== '') {
                    $domains[] = $d;
                }
            }
        }

        // Loại bỏ domain của chính website doanh nghiệp
        $ownUrl = (string) ($article->website?->domain ?: $article->website?->url ?: '');
        $ownDomain = $authority->extractDomain($ownUrl);
        if ($ownDomain !== '') {
            $domains = array_values(array_filter($domains, static fn (string $d): bool => $d !== $ownDomain));
        }

        return array_values(array_unique($domains));
    }

    /**
     * Trích xuất các mục thực thể trong bài dạng Top (từ heading đánh số hoặc <ol><li>).
     *
     * @return array<int, string>
     */
    protected function extractTopListItems(string $html): array
    {
        $headingItems = [];

        if (preg_match_all('/<h[23]\b[^>]*>(.*?)<\/h[23]>/is', $html, $matches)) {
            foreach ($matches[1] as $rawHeading) {
                $heading = trim(strip_tags($rawHeading));
                if (preg_match('/^bước\s+\d+/iu', $heading) || str_ends_with($heading, '?')) {
                    continue;
                }
                if (preg_match('/^\d+\.\s+(.+)$/u', $heading, $numMatch)) {
                    $headingItems[] = trim($numMatch[1]);
                }
            }
        }

        if (count($headingItems) >= 3) {
            return $headingItems;
        }

        $bestOlItems = [];
        if (preg_match_all('/<ol\b[^>]*>(.*?)<\/ol>/is', $html, $olMatches)) {
            foreach ($olMatches[1] as $olBody) {
                if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $olBody, $liMatches)) {
                    $items = [];
                    foreach ($liMatches[1] as $li) {
                        $text = trim(strip_tags($li));
                        if ($text !== '' && ! preg_match('/^bước\s+\d+/iu', $text)) {
                            $items[] = $text;
                        }
                    }
                    if (count($items) > count($bestOlItems)) {
                        $bestOlItems = $items;
                    }
                }
            }
        }

        return count($headingItems) >= count($bestOlItems) ? $headingItems : $bestOlItems;
    }

    /**
     * Lấy danh sách verified_entities hợp lệ (có source_url, không phải trang đối thủ tự quảng cáo).
     *
     * @return array<int, array{name: string, source_url: string}>
     */
    protected function resolveVerifiedEntitiesForArticle(Article $article): array
    {
        $rawSources = array_merge(
            (array) data_get($article->outline, 'strategy_analysis.step_4_content_strategy.verified_listicle_entities', []),
            (array) data_get($article->outline, 'content_brief.verified_entities', []),
            (array) data_get($article->pipeline_status, 'content_brief.verified_entities', [])
        );

        $competitorUrls = $this->collectCompetitorUrls($article);
        $valid = [];
        $seen = [];

        foreach ($rawSources as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $url = trim((string) ($item['source_url'] ?? $item['url'] ?? ''));
            if ($name === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            if (self::isCompetitorSelfPromoSource($item, $url, $competitorUrls)) {
                continue;
            }
            $key = mb_strtolower($name.'|'.$url, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $valid[] = ['name' => $name, 'source_url' => $url];
        }

        return $valid;
    }

    /**
     * Kiểm tra một nguồn entity có phải là trang đối thủ tự quảng cáo hay không.
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, string>  $competitorUrls
     */
    public static function isCompetitorSelfPromoSource(array $item, string $sourceUrl, array $competitorUrls = []): bool
    {
        $sourceType = strtolower(trim((string) ($item['source_type'] ?? '')));
        if (in_array($sourceType, ['competitor_self_promo', 'self_promo', 'competitor'], true)) {
            return true;
        }
        if (! empty($item['is_competitor_self_promo']) || ! empty($item['is_self_promotional'])) {
            return true;
        }

        $normalizedUrl = rtrim(strtolower(trim($sourceUrl)), '/');
        $sourceHost = strtolower((string) parse_url($normalizedUrl, PHP_URL_HOST));

        // Cổng thông tin cơ quan nhà nước / danh bạ chính thức không bị coi là tự quảng cáo
        if ($sourceHost !== '' && (str_ends_with($sourceHost, '.gov.vn') || str_contains($sourceHost, 'dichvucong'))) {
            return false;
        }

        foreach ($competitorUrls as $compUrl) {
            $normComp = rtrim(strtolower(trim($compUrl)), '/');
            if ($normComp === '') {
                continue;
            }
            if ($normalizedUrl === $normComp) {
                return true;
            }
            $compHost = strtolower((string) parse_url($normComp, PHP_URL_HOST));
            if ($compHost !== '' && $sourceHost === $compHost) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    protected function collectCompetitorUrls(Article $article): array
    {
        $urls = array_merge(
            (array) data_get($article->outline, 'content_brief.competitor_urls', []),
            (array) data_get($article->pipeline_status, 'content_brief.competitor_urls', [])
        );

        if ($article->keyword_id) {
            $compUrls = CompetitorAnalysis::where('keyword_id', $article->keyword_id)
                ->pluck('url')
                ->filter()
                ->all();
            $urls = array_merge($urls, $compUrls);
        }

        return array_values(array_unique(array_filter(array_map('strval', $urls))));
    }

    /**
     * @param  array<int, array{name: string, source_url: string}>  $verifiedEntities
     */
    protected function matchesAnyVerifiedEntity(string $itemLabel, array $verifiedEntities): bool
    {
        $normLabel = $this->normalizeText($itemLabel);
        if ($normLabel === '') {
            return false;
        }

        foreach ($verifiedEntities as $entity) {
            $normEntity = $this->normalizeText($entity['name']);
            if ($normEntity === '') {
                continue;
            }
            if (str_contains($normLabel, $normEntity) || str_contains($normEntity, $normLabel)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Chuyển HTML sang văn bản thuần có chèn khoảng trắng giữa mọi thẻ HTML
     * để tránh dính số giữa các ô bảng (vd: "12 giờ</td><td>16.500.000 đồng" -> "giờ16.500.000 đồng").
     */
    protected function htmlToSpacedPlainText(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $spaced = (string) preg_replace('/<[^>]+>/u', ' ', $html);
        $decoded = html_entity_decode($spaced, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $decoded));
    }

    /**
     * Trích xuất toàn bộ giá trị tiền tệ nêu trong văn bản.
     *
     * @return array<int, array{raw: string, amount: float, currency: string}>
     */
    protected function extractPriceValues(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $results = [];

        // Khớp dạng khoảng giá: "3.500.000 - 4.500.000 VNĐ" hoặc "15 - 25 triệu"
        $rangePattern = '/(?<![\p{L}\p{N}.,])(\d+(?:[.,]\d+)*)\s*(?:-|–|—|đến|tới)\s*(\d+(?:[.,]\d+)*)\s*(triệu(?:\s*đồng)?|nghìn(?:\s*đồng)?|ngàn(?:\s*đồng)?|vnđ|vnd|đồng|đ(?=\/|\s|$|[.,;])|usd|\$)/iu';
        $maskedText = preg_replace_callback($rangePattern, function (array $m) use (&$results) {
            $unit = $m[3];
            $p1 = $this->parsePriceNumber($m[1], $unit);
            $p2 = $this->parsePriceNumber($m[2], $unit);
            if ($p1 !== null) {
                $results[] = ['raw' => trim($m[0]), 'amount' => $p1['amount'], 'currency' => $p1['currency']];
            }
            if ($p2 !== null) {
                $results[] = ['raw' => trim($m[0]), 'amount' => $p2['amount'], 'currency' => $p2['currency']];
            }

            return str_repeat(' ', strlen($m[0]));
        }, $text) ?? $text;

        // Khớp giá đơn lẻ: "15.000.000 VNĐ", "3,5 triệu", "500.000đ", "$500"
        $singlePattern = '/(?:\$\s*(\d+(?:[.,]\d+)*)|(?<![\p{L}\p{N}.,])(\d+(?:[.,]\d+)*)\s*(triệu(?:\s*đồng)?|nghìn(?:\s*đồng)?|ngàn(?:\s*đồng)?|vnđ|vnd|đồng|đ(?=\/|\s|$|[.,;])|usd|\$))/iu';
        if (preg_match_all($singlePattern, $maskedText, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $numStr = ! empty($m[1]) ? $m[1] : ($m[2] ?? '');
                $unit = ! empty($m[1]) ? '$' : ($m[3] ?? '');
                $parsed = $this->parsePriceNumber($numStr, $unit);
                if ($parsed !== null) {
                    $results[] = [
                        'raw' => trim($m[0]),
                        'amount' => $parsed['amount'],
                        'currency' => $parsed['currency'],
                    ];
                }
            }
        }

        return $results;
    }

    /**
     * Trích xuất các giá trị/khoảng giá [min, max] đã khai báo từ pricing_info & product_catalog.
     *
     * @return array<int, array{min: float, max: float, currency: string}>
     */
    protected function extractPriceRanges(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }

        $ranges = [];

        $rangePattern = '/(?<![\p{L}\p{N}.,])(\d+(?:[.,]\d+)*)\s*(?:-|–|—|đến|tới)\s*(\d+(?:[.,]\d+)*)\s*(triệu(?:\s*đồng)?|nghìn(?:\s*đồng)?|ngàn(?:\s*đồng)?|vnđ|vnd|đồng|đ(?=\/|\s|$|[.,;])|usd|\$)/iu';
        $maskedText = preg_replace_callback($rangePattern, function (array $m) use (&$ranges) {
            $unit = $m[3];
            $p1 = $this->parsePriceNumber($m[1], $unit);
            $p2 = $this->parsePriceNumber($m[2], $unit);
            if ($p1 !== null && $p2 !== null && $p1['currency'] === $p2['currency']) {
                $ranges[] = [
                    'min' => min($p1['amount'], $p2['amount']),
                    'max' => max($p1['amount'], $p2['amount']),
                    'currency' => $p1['currency'],
                ];
            }

            return str_repeat(' ', strlen($m[0]));
        }, $text) ?? $text;

        foreach ($this->extractPriceValues($maskedText) as $single) {
            $ranges[] = [
                'min' => $single['amount'],
                'max' => $single['amount'],
                'currency' => $single['currency'],
            ];
        }

        return $ranges;
    }

    /**
     * @return array{amount: float, currency: string}|null
     */
    protected function parsePriceNumber(string $numStr, string $unit): ?array
    {
        $unitLower = mb_strtolower(trim($unit), 'UTF-8');
        $currency = (str_contains($unitLower, 'usd') || str_contains($unitLower, '$')) ? 'USD' : 'VND';

        $multiplier = 1.0;
        if (str_contains($unitLower, 'triệu')) {
            $multiplier = 1_000_000.0;
        } elseif (str_contains($unitLower, 'nghìn') || str_contains($unitLower, 'ngàn')) {
            $multiplier = 1_000.0;
        }

        // Xử lý dấu phân cách hàng nghìn (vd: 3.500.000 hoặc 3,500,000) vs thập phân (vd: 3,5 triệu hoặc 3.5 triệu)
        if ($multiplier > 1.0) {
            $normalized = str_replace(',', '.', $numStr);
        } elseif (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $numStr)) {
            $normalized = str_replace(['.', ','], '', $numStr);
        } else {
            $normalized = str_replace(',', '.', $numStr);
        }

        if (! is_numeric($normalized)) {
            return null;
        }

        $amount = (float) $normalized * $multiplier;
        if ($amount <= 0) {
            return null;
        }

        return ['amount' => $amount, 'currency' => $currency];
    }

    /**
     * @param  array<int, array{min: float, max: float, currency: string}>  $declaredRanges
     */
    protected function priceMatchesDeclaredRanges(float $amount, string $currency, array $declaredRanges): bool
    {
        foreach ($declaredRanges as $range) {
            if ($range['currency'] !== $currency) {
                continue;
            }
            if ($amount >= ($range['min'] - 0.01) && $amount <= ($range['max'] + 0.01)) {
                return true;
            }
        }

        return false;
    }

    protected function collectDeclaredPricingText(?BrandKnowledgeBase $brand): string
    {
        if (! $brand) {
            return '';
        }

        $parts = [];
        $bp = is_array($brand->business_profile) ? $brand->business_profile : [];
        if (! empty($bp['pricing_info'])) {
            $parts[] = (string) $bp['pricing_info'];
        }

        foreach ((array) ($brand->product_catalog ?? []) as $prod) {
            if (is_array($prod) && ! empty($prod['price_range'])) {
                $parts[] = (string) $prod['price_range'];
            }
        }

        return implode("\n", $parts);
    }

    /**
     * Thu thập từng mục giá kèm LOẠI DỊCH VỤ gắn với mức giá đó từ product_catalog và pricing_info.
     *
     * @return array<int, array{service_label: string, service_keys: array<int, string>, ranges: array<int, array{min: float, max: float, currency: string}>}>
     */
    protected function collectDeclaredPricingEntries(?BrandKnowledgeBase $brand): array
    {
        if (! $brand) {
            return [];
        }

        $entries = [];

        // 1. Từ product_catalog: mỗi sản phẩm/dịch vụ có price_range gắn chặt với name / service_type của nó
        foreach ((array) ($brand->product_catalog ?? []) as $prod) {
            if (! is_array($prod) || empty($prod['price_range'])) {
                continue;
            }
            $ranges = $this->extractPriceRanges((string) $prod['price_range']);
            if (empty($ranges)) {
                continue;
            }
            $label = trim((string) ($prod['service_type'] ?? $prod['name'] ?? ''));
            $entries[] = [
                'service_label' => $label,
                'service_keys' => $this->extractServiceTypeKeys($label, $brand),
                'ranges' => $ranges,
            ];
        }

        // 2. Từ business_profile.pricing_info: phân tách từng dòng để gắn đúng loại dịch vụ theo dòng
        // (các dòng ví dụ tiếp nối như "- Ví dụ 4 vị trí..." kế thừa loại dịch vụ của dòng ngay trước đó)
        $bp = is_array($brand->business_profile) ? $brand->business_profile : [];
        $pricingInfo = trim((string) ($bp['pricing_info'] ?? ''));
        if ($pricingInfo !== '') {
            $lines = preg_split('/\r?\n+/', $pricingInfo) ?: [];
            $currentServiceLabel = '';
            $currentServiceKeys = [];

            foreach ($lines as $rawLine) {
                $line = trim(ltrim(trim($rawLine), "-•* \t"));
                if ($line === '') {
                    continue;
                }

                // Tách phần nhãn trước dấu ":" (nếu có) để nhận diện loại dịch vụ
                $prefix = str_contains($line, ':') ? trim((string) strstr($line, ':', true)) : $line;
                $detectedKeys = $this->extractServiceTypeKeys($prefix, $brand);
                if (! empty($detectedKeys)) {
                    $currentServiceLabel = $prefix;
                    $currentServiceKeys = $detectedKeys;
                }

                $ranges = $this->extractPriceRanges($line);
                if (empty($ranges)) {
                    continue;
                }

                $entries[] = [
                    'service_label' => $currentServiceLabel,
                    'service_keys' => $currentServiceKeys,
                    'ranges' => $ranges,
                ];
            }
        }

        return $entries;
    }

    /**
     * Xác định loại dịch vụ mục tiêu của bài viết từ focus_keyword, title và product_catalog.
     *
     * @return array{has_specific_service: bool, label: string, keys: array<int, string>}
     */
    protected function resolveArticleServiceProfile(Article $article, ?BrandKnowledgeBase $brand): array
    {
        $topicText = trim(implode(' ', array_filter([
            (string) $article->focus_keyword,
            (string) $article->title,
        ])));

        $keys = $this->extractServiceTypeKeys($topicText, $brand);
        $label = '';

        // Ưu tiên lấy tên chuẩn từ product_catalog nếu khớp
        if ($brand && is_array($brand->product_catalog)) {
            foreach ($brand->product_catalog as $prod) {
                if (! is_array($prod) || empty($prod['name'])) {
                    continue;
                }
                $prodName = trim((string) $prod['name']);
                $prodKeys = $this->extractServiceTypeKeys($prodName, $brand);
                if (! empty($prodKeys) && ! empty(array_intersect($keys, $prodKeys))) {
                    $label = $prodName;
                    break;
                }
            }
        }

        if ($label === '' && ! empty($keys)) {
            $label = implode(', ', $keys);
        }

        return [
            'has_specific_service' => ! empty($keys),
            'label' => $label,
            'keys' => $keys,
        ];
    }

    /**
     * Trích mã loại dịch vụ chuẩn hóa (phân biệt rõ chung cư vs nhà máy/KCN vs tòa nhà/văn phòng vs kho bãi vs công trường...).
     *
     * @return array<int, string>
     */
    protected function extractServiceTypeKeys(string $text, ?BrandKnowledgeBase $brand = null): array
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        if ($lower === '') {
            return [];
        }

        $taxonomy = [
            'chung_cu' => '/chung\s+cư|khu\s+dân\s+cư|căn\s+hộ/u',
            'nha_may_kcn' => '/nhà\s+máy|khu\s+công\s+nghiệp|\bkcn\b|nhà\s+xưởng|xí\s+nghiệp|cụm\s+công\s+nghiệp/u',
            'toa_nha_van_phong' => '/tòa\s+nhà|văn\s+phòng|cao\s+ốc/u',
            'kho_bai_ben_cang' => '/kho\s+bãi|bến\s+cảng|kho\s+hàng|logistics/u',
            'cong_truong' => '/công\s+trường|công\s+trình\s+xây\s+dựng/u',
            'su_kien' => '/sự\s+kiện|hội\s+nghị|lễ\s+hội|event/u',
            'ngan_hang' => '/ngân\s+hàng|phòng\s+giao\s+dịch/u',
            'benh_vien_truong_hoc' => '/bệnh\s+viện|trường\s+học/u',
            'sieu_thi' => '/siêu\s+thị|trung\s+tâm\s+thương\s+mại|cửa\s+hàng/u',
            've_si' => '/vệ\s+sĩ|yếu\s+nhân|\bvip\b/u',
            'van_chuyen_tien' => '/vận\s+chuyển\s+tiền|áp\s+tải|hàng\s+giá\s+trị/u',
            'camera_bao_dong' => '/camera|báo\s+động/u',
            'tuan_tra_co_dong' => '/tuần\s+tra\s+cơ\s+động/u',
        ];

        $keys = [];
        foreach ($taxonomy as $key => $pattern) {
            if (preg_match($pattern, $lower)) {
                $keys[] = $key;
            }
        }

        // Bổ sung nhận diện động theo product_catalog của các ngành khác (vd: nha khoa, phần mềm...)
        if (empty($keys) && $brand && is_array($brand->product_catalog)) {
            $normText = $this->normalizeText($text);
            foreach ($brand->product_catalog as $prod) {
                if (! is_array($prod) || empty($prod['name'])) {
                    continue;
                }
                $prodNorm = $this->normalizeText((string) $prod['name']);
                if ($prodNorm !== '' && mb_strlen($prodNorm, 'UTF-8') >= 5 && str_contains($normText, $prodNorm)) {
                    $keys[] = 'catalog:'.$prodNorm;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param  array<int, array{service_label: string, service_keys: array<int, string>, ranges: array<int, array{min: float, max: float, currency: string}>}>  $entries
     * @param  array{has_specific_service: bool, label: string, keys: array<int, string>}  $articleService
     * @return array<int, array{service_label: string, service_keys: array<int, string>, ranges: array<int, array{min: float, max: float, currency: string}>}>
     */
    protected function filterPricingEntriesForService(array $entries, array $articleService): array
    {
        return array_values(array_filter(
            $entries,
            fn (array $entry): bool => $this->isPricingEntryCompatibleWithService($entry, $articleService)
        ));
    }

    /**
     * @param  array<int, array{service_label: string, service_keys: array<int, string>, ranges: array<int, array{min: float, max: float, currency: string}>}>  $entries
     * @return array<int, array{service_label: string, service_keys: array<int, string>, ranges: array<int, array{min: float, max: float, currency: string}>}>
     */
    protected function findEntriesMatchingPrice(float $amount, string $currency, array $entries): array
    {
        $matched = [];
        foreach ($entries as $entry) {
            if ($this->priceMatchesDeclaredRanges($amount, $currency, $entry['ranges'])) {
                $matched[] = $entry;
            }
        }

        return $matched;
    }

    /**
     * @param  array{service_label: string, service_keys: array<int, string>, ranges: array<int, array{min: float, max: float, currency: string}>}  $entry
     * @param  array{has_specific_service: bool, label: string, keys: array<int, string>}  $articleService
     */
    protected function isPricingEntryCompatibleWithService(array $entry, array $articleService): bool
    {
        if (! $articleService['has_specific_service']) {
            return true;
        }

        // Nếu giá không gắn loại dịch vụ cụ thể -> không xung đột
        if (empty($entry['service_keys'])) {
            return true;
        }

        return ! empty(array_intersect($entry['service_keys'], $articleService['keys']));
    }

    /**
     * Chỉ chấp nhận verified_claims có ĐẦY ĐỦ claim + evidence + verified_by.
     *
     * @param  array<string, mixed>  $eeat
     * @param  array<string, mixed>  $bp
     * @return array<int, array{claim: string, evidence: string, verified_by: string}>
     */
    protected function collectValidVerifiedClaims(array $eeat, array $bp): array
    {
        $raw = array_merge(
            (array) ($eeat['verified_claims'] ?? []),
            (array) ($bp['verified_claims'] ?? [])
        );

        $valid = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $claim = trim((string) ($item['claim'] ?? ''));
            $evidence = trim((string) ($item['evidence'] ?? $item['evidence_url'] ?? ''));
            $verifiedBy = trim((string) ($item['verified_by'] ?? ''));
            if ($claim !== '' && $evidence !== '' && $verifiedBy !== '') {
                $valid[] = [
                    'claim' => $claim,
                    'evidence' => $evidence,
                    'verified_by' => $verifiedBy,
                ];
            }
        }

        return $valid;
    }

    /**
     * @param  array<int, array{claim: string, evidence: string, verified_by: string}>  $verifiedClaims
     */
    protected function claimMatchesVerifiedClaims(string $claimText, array $verifiedClaims): bool
    {
        foreach ($verifiedClaims as $verified) {
            if ($this->textMatchesReference($claimText, $verified['claim'])) {
                return true;
            }
        }

        return false;
    }

    protected function textMatchesReference(string $claimText, string $referenceText): bool
    {
        $normClaim = $this->normalizeText($claimText);
        $normRef = $this->normalizeText($referenceText);

        if ($normClaim === '' || $normRef === '') {
            return false;
        }

        // Nếu claim có số liệu cụ thể (vd: "15 năm", "10 năm"), số đó bắt buộc phải xuất hiện trong reference
        if (preg_match_all('/\b\d+\b/', $normClaim, $claimNums) && ! empty($claimNums[0])) {
            foreach ($claimNums[0] as $num) {
                if (! preg_match('/\b'.preg_quote($num, '/').'\b/', $normRef)) {
                    return false;
                }
            }
        }

        if (str_contains($normRef, $normClaim) || str_contains($normClaim, $normRef)) {
            return true;
        }

        // So khớp theo tỷ lệ token có nghĩa (>= 60% từ khóa của claim xuất hiện trong reference)
        $claimTokens = array_values(array_filter(explode(' ', $normClaim), fn ($w) => mb_strlen($w, 'UTF-8') >= 2));
        if (empty($claimTokens)) {
            return false;
        }

        $matched = 0;
        foreach ($claimTokens as $token) {
            if (str_contains($normRef, $token)) {
                $matched++;
            }
        }

        return ($matched / count($claimTokens)) >= 0.6;
    }

    protected function licenseMatchesReference(string $claimText, string $operatingLicense): bool
    {
        if (preg_match('/số\s*[:#]?\s*([A-Z0-9\/\-]{3,})/iu', $claimText, $m)) {
            return mb_stripos($operatingLicense, trim($m[1]), 0, 'UTF-8') !== false;
        }

        return $this->textMatchesReference($claimText, $operatingLicense);
    }

    protected function normalizeText(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $clean = (string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }

    /**
     * Gate 6: Đối chiếu số liệu/khẳng định trong bài viết với article_facts và dữ liệu doanh nghiệp đã xác minh.
     * Nếu sau khi viết hoặc sau Auto-Fix có câu/số liệu không có căn cứ -> CHẶN ĐĂNG.
     */
    protected function checkArticleFactsGrounding(Article $article, ?BrandKnowledgeBase $brand): array
    {
        $existingCheck = data_get($article->pipeline_status, 'fact_grounding_check');
        $hasFactsPipeline = ! empty(data_get($article->pipeline_status, 'fact_verification'))
            || \App\Models\ArticleFact::where('article_id', $article->id)->exists();

        if ($hasFactsPipeline) {
            $freshCheck = app(ArticleFactVerificationService::class)->verifyArticleGroundedAgainstFacts($article, $brand);
            if (! ($freshCheck['passed'] ?? true)) {
                $ungrounded = (array) ($freshCheck['ungrounded_claims'] ?? []);

                return [
                    'key' => 'article_facts_grounded',
                    'passed' => false,
                    'status' => 'failed',
                    'message' => 'Chặn đăng: Phát hiện '.count($ungrounded).' số liệu/khẳng định chưa có căn cứ trong article_facts hoặc dữ liệu doanh nghiệp đã xác minh.',
                    'details' => $ungrounded,
                ];
            }

            return [
                'key' => 'article_facts_grounded',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Tất cả số liệu/khẳng định trong bài đều khớp article_facts hoặc dữ liệu doanh nghiệp đã xác minh',
            ];
        }

        if (is_array($existingCheck) && ($existingCheck['passed'] ?? true) === false) {
            $ungrounded = (array) ($existingCheck['ungrounded_claims'] ?? []);

            return [
                'key' => 'article_facts_grounded',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Hậu kiểm đối chiếu dữ kiện (article_facts) chưa đạt — còn '.count($ungrounded).' câu thiếu căn cứ.',
                'details' => $ungrounded,
            ];
        }

        return [
            'key' => 'article_facts_grounded',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Chưa phát hiện sai lệch dữ kiện đối chiếu',
        ];
    }

    protected function resolveBrand(Article $article): ?BrandKnowledgeBase
    {
        if ($article->brand_knowledge_id) {
            $brand = BrandKnowledgeBase::find($article->brand_knowledge_id);
            if ($brand) {
                return $brand;
            }
        }

        if ($article->website_id) {
            return BrandKnowledgeBase::query()
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        return null;
    }

    protected function isMedicalArticle(?Website $website, ?BrandKnowledgeBase $brand): bool
    {
        if ($brand && $brand->industry_key === IndustryProfileRegistry::INDUSTRY_HEALTHCARE) {
            return true;
        }

        if ($website) {
            $detected = $this->industryRegistry->detectIndustry([
                'primary_industry' => (string) ($website->niche ?? ''),
                'brand_name' => (string) ($website->name ?? ''),
                'company_intro' => (string) ($website->domain ?? ''),
            ]);

            return $detected === IndustryProfileRegistry::INDUSTRY_HEALTHCARE;
        }

        return false;
    }
}
