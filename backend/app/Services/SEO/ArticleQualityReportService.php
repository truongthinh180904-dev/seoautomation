<?php

namespace App\Services\SEO;

use App\Models\Article;
use App\Models\QualityReport;
use App\Services\Quality\ContentQualityScoringService;
use App\Services\Quality\PublishContentGateService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ArticleQualityReportService
{
    public function generate(Article $article): QualityReport
    {
        $article->loadMissing(['keyword', 'wordpressSite', 'website', 'mediaAssets']);

        $checks = [];
        $warnings = [];
        $blockingErrors = [];
        $autoFixable = [];

        $rawKeyword = mb_strtolower($article->keyword->keyword ?? $article->focus_keyword ?? '');
        $keyword = $this->resolveEffectiveScoringKeyword($article, $rawKeyword);
        $title = mb_strtolower($article->title ?? '');
        $contentText = mb_strtolower(strip_tags((string) $article->content));
        $wordCount = $article->word_count ?: str_word_count($contentText);
        $metaTitleLength = mb_strlen((string) $article->seo_title);
        $metaDescLength = mb_strlen((string) $article->seo_description);
        $headingCount = preg_match_all('/<h[12][^>]*>/i', (string) $article->content);

        $seoScore = 0;
        $seoScore += $this->check($checks, 'keyword_in_title', $keyword !== '' && KeywordNormalizer::containsKeyword($title, $keyword), 10, 'Keyword xuất hiện trong title', null, 'seo');
        $seoScore += $this->check($checks, 'keyword_in_first_paragraph', $keyword !== '' && KeywordNormalizer::containsKeyword(mb_substr($contentText, 0, 500), $keyword), 5, 'Keyword xuất hiện sớm trong nội dung', null, 'seo');
        $seoScore += $this->check($checks, 'meta_title_length_ok', $metaTitleLength >= config('quality.meta_title_min') && $metaTitleLength <= config('quality.meta_title_max'), 10, 'Meta title đúng độ dài', null, 'seo');
        $seoScore += $this->check($checks, 'meta_desc_length_ok', $metaDescLength >= config('quality.meta_desc_min') && $metaDescLength <= config('quality.meta_desc_max'), 10, 'Meta description đúng độ dài', null, 'seo');
        $internalLinksCount = $this->countInternalLinks($article);
        $seoScore += $this->check($checks, 'internal_links_count_ok', $internalLinksCount >= config('quality.min_internal_links'), 5, 'Đủ internal links', null, 'seo');

        $readabilityScore = 0;
        $readabilityScore += $this->check($checks, 'word_count_ok', $wordCount >= config('quality.min_word_count'), 10, 'Đạt số từ tối thiểu', null, 'readability');
        $readabilityScore += $this->check($checks, 'heading_structure_ok', $headingCount >= config('quality.min_heading_count'), 10, 'Đủ heading chính', null, 'readability');
        $publishGateService = app(PublishContentGateService::class);
        $incompleteHtmlFaqs = $publishGateService->findIncompleteHtmlFaqQuestions((string) $article->content);
        $hasEmptyJsonFaq = false;
        foreach ((array) ($article->faqs ?? []) as $faqItem) {
            if (is_array($faqItem) && trim((string) ($faqItem['question'] ?? '')) !== '') {
                $ans = trim(strip_tags((string) ($faqItem['answer'] ?? '')));
                if (mb_strlen($ans, 'UTF-8') < 10) {
                    $hasEmptyJsonFaq = true;
                    break;
                }
            }
        }
        $faqPassed = (! config('quality.faq_required') || ! empty($article->faqs)) && empty($incompleteHtmlFaqs) && ! $hasEmptyJsonFaq;
        $readabilityScore += $this->check($checks, 'faq_exists', $faqPassed, 5, $faqPassed ? 'FAQ đạt yêu cầu' : 'FAQ thiếu câu trả lời hoàn chỉnh', null, 'readability');
        $readabilityScore += $this->check($checks, 'no_placeholder_text', ! preg_match('/lorem ipsum|placeholder|TODO/i', (string) $article->content), 5, 'Không có placeholder text', null, 'readability');

        $mediaScore = 0;
        $featuredEval = $this->evaluateFeaturedImage($article);
        $mediaScore += $this->check($checks, 'featured_image_exists', $featuredEval['passed'], 10, $featuredEval['message'], $featuredEval['status'], 'media');

        $altEval = $this->evaluateImagesAlt($article);
        $mediaScore += $this->check($checks, 'images_have_alt', $altEval['passed'], 5, $altEval['message'], $altEval['status'], 'media');

        $wpScore = 0;
        $wpScore += $this->check($checks, 'slug_exists', filled($article->wp_slug) || filled($article->slug), 5, 'Có slug WordPress', null, 'wordpress');
        $hasPublishSite = filled($article->wordpress_site_id)
            || filled($article->website?->url)
            || filled($article->website?->domain);
        $wpScore += $this->check($checks, 'wordpress_site_exists', $hasPublishSite, 5, $article->wordpress_site_id ? 'Có WordPress site' : 'Đã gắn website xuất bản', null, 'wordpress');
        $wpScore += $this->check($checks, 'content_not_empty', trim($contentText) !== '', 5, 'Content không rỗng', null, 'wordpress');

        // Kiểm tra các cổng chặn đăng bằng code (PublishContentGateService)
        $publishGate = app(PublishContentGateService::class)->evaluate($article, requireSystemApproval: false);
        foreach ($publishGate['checks'] as $gateCheck) {
            $checks[] = [
                'key' => $gateCheck['key'],
                'category' => 'publish_gate',
                'passed' => $gateCheck['passed'],
                'status' => $gateCheck['status'],
                'points' => 0,
                'points_earned' => 0,
                'max_points' => 0,
                'message' => $gateCheck['message'],
            ];
            if (! $gateCheck['passed']) {
                $blockingErrors[] = $gateCheck['message'];
            }
        }

        foreach ($checks as $check) {
            if (! $check['passed']) {
                $warnings[] = $check['message'];
                if (in_array($check['key'], ['meta_title_length_ok', 'meta_desc_length_ok', 'internal_links_count_ok', 'featured_image_exists'], true)) {
                    $autoFixable[] = $check['key'];
                }
            }
        }

        if ($wordCount < 300 || trim($contentText) === '') {
            $blockingErrors[] = 'Bài viết quá ngắn hoặc rỗng, không nên publish.';
        }

        $officialScore = min(100, $seoScore + $readabilityScore + $mediaScore + $wpScore);

        $report = QualityReport::create([
            'article_id' => $article->id,
            'seo_score' => min(40, $seoScore),
            'readability_score' => min(30, $readabilityScore),
            'media_score' => min(15, $mediaScore),
            'wordpress_readiness_score' => min(15, $wpScore),
            'total_score' => $officialScore,
            'checks' => $checks,
            'warnings' => $warnings,
            'blocking_errors' => array_values(array_unique($blockingErrors)),
            'auto_fixable' => $autoFixable,
            'generated_at' => now(),
        ]);

        $qualityReportArray = $report->toArray();
        $qualityReportArray['official_score'] = $officialScore;
        $qualityReportArray['score_breakdown'] = [
            'seo' => ['earned' => min(40, $seoScore), 'max' => 40],
            'readability' => ['earned' => min(30, $readabilityScore), 'max' => 30],
            'media' => ['earned' => min(15, $mediaScore), 'max' => 15],
            'wordpress' => ['earned' => min(15, $wpScore), 'max' => 15],
            'publish_gate_passed' => $publishGate['passed'],
            'criteria' => $checks,
        ];

        $scoringEnabled = (bool) config('quality.content_quality_scoring.enabled', true);
        $scoringMode = (string) config('quality.content_quality_scoring.mode', 'log_only');

        try {
            if ($scoringEnabled && app()->bound(ContentQualityScoringService::class)) {
                $isLogOnly = $scoringMode !== 'enforce';
                $engineEvaluation = app(ContentQualityScoringService::class)->evaluateAndPackage($article, ! $isLogOnly);

                if ($isLogOnly) {
                    $qualityReportArray['shadow_content_quality_scoring'] = [
                        'mode' => 'log_only',
                        'total_score' => $engineEvaluation['scoring']['total_score'] ?? null,
                        'gate_status' => $engineEvaluation['scoring']['gate_status'] ?? null,
                        'critical_errors' => $engineEvaluation['scoring']['critical_errors'] ?? [],
                        'evaluated_at' => now()->toIso8601String(),
                    ];
                    if (! empty($engineEvaluation['schema_markup'])) {
                        $qualityReportArray['schema_markup'] = $engineEvaluation['schema_markup'];
                    }

                    Log::info('[ContentQualityScoring][log_only] Shadow evaluation completed', [
                        'article_id' => $article->id,
                        'official_score' => $officialScore,
                        'shadow_score' => $engineEvaluation['scoring']['total_score'] ?? null,
                        'shadow_gate_status' => $engineEvaluation['scoring']['gate_status'] ?? null,
                        'shadow_critical_errors' => $engineEvaluation['scoring']['critical_errors'] ?? [],
                    ]);
                } else {
                    $qualityReportArray['content_quality_scoring'] = $engineEvaluation['scoring'];
                    $qualityReportArray['review_pipeline_4_roles'] = $engineEvaluation['review_pipeline'];
                    $qualityReportArray['schema_markup'] = $engineEvaluation['schema_markup'];
                    $qualityReportArray['output_package_19_fields'] = $engineEvaluation['output_package_19_fields'];

                    if (! empty($engineEvaluation['scoring']['critical_errors'])) {
                        $qualityReportArray['blocking_errors'] = array_values(array_unique(array_merge(
                            $qualityReportArray['blocking_errors'] ?? [],
                            $engineEvaluation['scoring']['critical_errors']
                        )));
                    }
                }
            }
        } catch (Throwable) {
            // Giữ an toàn cho báo cáo cơ bản nếu có lỗi ngoại lệ
        }

        $updatePayload = [
            'quality_report' => $qualityReportArray,
            'seo_score' => $officialScore,
            'readability_score' => (int) round((min(30, $readabilityScore) / 30) * 100),
        ];

        try {
            if (Schema::hasColumn('articles', 'schema_markup') && isset($qualityReportArray['schema_markup'])) {
                $updatePayload['schema_markup'] = $qualityReportArray['schema_markup'];
            }
            if (Schema::hasColumn('articles', 'review_pipeline_report') && isset($qualityReportArray['review_pipeline_4_roles'])) {
                $updatePayload['review_pipeline_report'] = $qualityReportArray['review_pipeline_4_roles'];
                $updatePayload['gate_status'] = $qualityReportArray['content_quality_scoring']['gate_status'] ?? 'PASS';
            }
        } catch (Throwable) {
        }

        $article->update($updatePayload);

        return $report;
    }

    protected function check(array &$checks, string $key, bool $passed, int $points, string $message, ?string $status = null, string $category = 'general'): int
    {
        $resolvedStatus = $status ?? ($passed ? 'passed' : 'failed');
        $earned = $passed ? $points : 0;
        $checks[] = [
            'key' => $key,
            'category' => $category,
            'passed' => $passed,
            'status' => $resolvedStatus,
            'points' => $points,
            'points_earned' => $earned,
            'max_points' => $points,
            'message' => $message,
        ];

        return $earned;
    }

    /**
     * Đếm tổng số internal link từ cả mảng internal_links và thẻ <a> đã có sẵn trong HTML bài viết.
     */
    protected function countInternalLinks(Article $article): int
    {
        $urls = [];

        foreach ((array) $article->internal_links as $item) {
            $url = is_array($item) ? (string) ($item['url'] ?? $item['target_url'] ?? '') : (string) $item;
            $normalized = $this->normalizeInternalUrl($url);
            if ($normalized !== '') {
                $urls[$normalized] = true;
            }
        }

        $hosts = array_filter(array_unique([
            strtolower((string) ($article->website?->domain ?? '')),
            strtolower((string) parse_url((string) ($article->website?->url ?? ''), PHP_URL_HOST)),
            strtolower((string) parse_url((string) ($article->wordpressSite?->url ?? ''), PHP_URL_HOST)),
        ]));

        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', (string) $article->content, $matches)) {
            foreach ($matches[1] as $href) {
                $href = trim((string) $href);
                if ($href === '' || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'mailto:') || str_starts_with(strtolower($href), 'tel:')) {
                    continue;
                }

                $isRelativeInternal = str_starts_with($href, '/') && ! str_starts_with($href, '//');
                $hrefHost = strtolower((string) parse_url($href, PHP_URL_HOST));
                $isSameDomain = $hrefHost !== '' && ! empty($hosts) && in_array($hrefHost, $hosts, true);

                if ($isRelativeInternal || $isSameDomain) {
                    $normalized = $this->normalizeInternalUrl($href);
                    if ($normalized !== '') {
                        $urls[$normalized] = true;
                    }
                }
            }
        }

        return count($urls);
    }

    protected function normalizeInternalUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        return rtrim(strtolower($path !== '' ? $path : $url), '/');
    }

    /**
     * Kiểm tra featured image thật (không pass mặc định khi chưa có ảnh; trả status=pending nếu ảnh chưa tải xong).
     *
     * @return array{passed: bool, status: string, message: string}
     */
    protected function evaluateFeaturedImage(Article $article): array
    {
        $assets = $article->relationLoaded('mediaAssets') ? $article->mediaAssets : $article->mediaAssets()->get();

        $hasFeaturedAssetReady = $assets->contains(function ($asset) {
            $role = data_get($asset->metadata, 'role');
            $isReady = filled($asset->local_path) || filled($asset->wordpress_media_url);

            return $isReady && ($role === 'featured' || $role === null);
        });

        $hasRealFeaturedImage = filled($article->featured_image_url)
            || filled(data_get($article->image_assets, 'featured.wordpress_media_url'))
            || filled(data_get($article->image_assets, 'featured.local_path'))
            || $hasFeaturedAssetReady;

        if ($hasRealFeaturedImage) {
            return [
                'passed' => true,
                'status' => 'passed',
                'message' => 'Featured image đạt yêu cầu',
            ];
        }

        $hasPendingAssets = $assets->contains(fn ($asset) => ($asset->status?->value ?? (string) $asset->status) === 'pending');
        $mediaStepStatus = (string) data_get($article->pipeline_status, 'steps.media_download.status', '');
        $hasPlannedFeatured = filled(data_get($article->media_plan, 'featured_image_url'))
            || (bool) data_get($article->media_plan, 'include_images', false);

        if ($hasPendingAssets || in_array($mediaStepStatus, ['pending', 'running'], true) || $hasPlannedFeatured) {
            return [
                'passed' => false,
                'status' => 'pending',
                'message' => 'Featured image chưa tải xong (pending)',
            ];
        }

        return [
            'passed' => false,
            'status' => 'failed',
            'message' => 'Chưa có featured image thật',
        ];
    }

    /**
     * Kiểm tra thuộc tính alt của ảnh thật trong HTML và MediaAsset; trả status=pending nếu ảnh chưa tải xong.
     *
     * @return array{passed: bool, status: string, message: string}
     */
    protected function evaluateImagesAlt(Article $article): array
    {
        $assets = $article->relationLoaded('mediaAssets') ? $article->mediaAssets : $article->mediaAssets()->get();
        $hasPendingAssets = $assets->contains(fn ($asset) => ($asset->status?->value ?? (string) $asset->status) === 'pending');

        preg_match_all('/<img\b[^>]*>/i', (string) $article->content, $imgMatches);
        $imgTags = $imgMatches[0] ?? [];

        if (! empty($imgTags)) {
            $missingAlt = 0;
            foreach ($imgTags as $tag) {
                if (! preg_match('/\balt\s*=\s*(["\'])(.*?)\1/i', $tag, $altMatch) || trim($altMatch[2]) === '') {
                    $missingAlt++;
                }
            }

            if ($missingAlt > 0) {
                return [
                    'passed' => false,
                    'status' => 'failed',
                    'message' => "Có {$missingAlt} ảnh trong bài viết thiếu thuộc tính alt",
                ];
            }

            if ($hasPendingAssets) {
                return [
                    'passed' => false,
                    'status' => 'pending',
                    'message' => 'Một số ảnh chưa tải xong (pending)',
                ];
            }

            return [
                'passed' => true,
                'status' => 'passed',
                'message' => 'Tất cả ảnh đều có thuộc tính alt hợp lệ',
            ];
        }

        if ($hasPendingAssets) {
            return [
                'passed' => false,
                'status' => 'pending',
                'message' => 'Ảnh chưa tải xong, đang chờ kiểm tra alt (pending)',
            ];
        }

        $readyAssets = $assets->filter(fn ($asset) => filled($asset->local_path) || filled($asset->wordpress_media_url));
        if ($readyAssets->isNotEmpty()) {
            $allHaveAlt = $readyAssets->every(fn ($asset) => filled(trim((string) $asset->alt_text)));

            return [
                'passed' => $allHaveAlt,
                'status' => $allHaveAlt ? 'passed' : 'failed',
                'message' => $allHaveAlt ? 'Tất cả ảnh đã tải đều có alt hợp lệ' : 'Một số ảnh đã tải thiếu alt text',
            ];
        }

        return [
            'passed' => false,
            'status' => 'pending',
            'message' => 'Chưa có ảnh thật trong bài viết (pending)',
        ];
    }

    /**
     * Nếu bài dạng "top" thiếu nguồn kiểm chứng (đang chờ chọn tiêu đề mới hoặc đã bỏ "top"),
     * bỏ tiền tố "top ..." khỏi từ khóa khi chấm điểm keyword_in_title / keyword_in_first_paragraph
     * để không phạt bài viết vì đã đổi sang tiêu đề trung thực không dùng chữ "top".
     */
    protected function resolveEffectiveScoringKeyword(Article $article, string $rawKeyword): string
    {
        if ($rawKeyword === '' || ! preg_match('/^\s*top\s*\d*\s+/iu', $rawKeyword)) {
            return $rawKeyword;
        }

        $listicleStatus = data_get($article->outline, 'strategy_analysis.step_4_content_strategy.listicle_verification_status')
            ?? data_get($article->pipeline_status, 'listicle_verification_status');
        $awaitingTitle = (bool) data_get($article->pipeline_status, 'awaiting_title_selection', false);
        $verifiedEntities = (array) (data_get($article->outline, 'strategy_analysis.step_4_content_strategy.verified_listicle_entities')
            ?? data_get($article->pipeline_status, 'content_brief.verified_entities')
            ?? []);

        $lacksTopSources = $listicleStatus === 'insufficient_verified_sources'
            || $awaitingTitle
            || count($verifiedEntities) < 3;

        if (! $lacksTopSources) {
            return $rawKeyword;
        }

        $stripped = trim((string) preg_replace('/^\s*top\s*\d*\s+/iu', '', $rawKeyword));

        return $stripped !== '' ? $stripped : $rawKeyword;
    }
}
