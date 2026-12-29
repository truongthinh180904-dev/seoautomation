<?php

namespace App\Services\Quality;

use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\CompetitorAnalysis;
use App\Models\Website;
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
            $this->checkPricePromiseAndAccuracy($article, $brand),
            $this->checkTopListPromise($article),
            $this->checkUnverifiedClaims($article, $brand),
            $this->checkMedicalReviewer($article, $website, $brand, $requireSystemApproval),
            $this->checkPostWritingFactCheck($article),
            $this->checkArticleFactsGrounding($article, $brand),
            $this->checkTimelineConsistency($article),
            $this->checkNoDuplicateImages($article),
            $this->checkCtaTopicAlignment($article),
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
     * Gate 1: Hứa giá mà không có giá thật HOẶC giá nêu trong bài không khớp pricing_info đã nhập.
     */
    protected function checkPricePromiseAndAccuracy(Article $article, ?BrandKnowledgeBase $brand): array
    {
        $metaText = implode(' ', array_filter([
            (string) $article->title,
            (string) $article->seo_title,
            (string) $article->seo_description,
        ]));

        $promisesPrice = (bool) preg_match('/bảng\s+giá|bảng\s+chi\s+phí|giá\s+chi\s+tiết|báo\s+giá|chi\s+phí\s+tham\s+khảo|(?:mức\s+)?giá\s+tham\s+khảo|dự\s+toán\s+chi\s+phí|ước\s+tính\s+chi\s+phí|chi\s+phí\s+dự\s+kiến|chi\s+phí\s+dịch\s+vụ/iu', $metaText);
        $plainContent = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $article->content)));
        $articlePrices = $this->extractPriceValues($plainContent);

        if ($promisesPrice && empty($articlePrices)) {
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

        // Thu thập toàn bộ mức giá / khoảng giá đã khai báo trong pricing_info và product_catalog
        $declaredPricingText = $this->collectDeclaredPricingText($brand);
        $declaredRanges = $this->extractPriceRanges($declaredPricingText);

        if (trim($declaredPricingText) === '' || empty($declaredRanges)) {
            return [
                'key' => 'price_promise_verified',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Bài viết nêu số liệu giá nhưng hồ sơ thương hiệu chưa khai báo pricing_info để đối chiếu.',
                'details' => array_map(fn ($p) => $p['raw'], $articlePrices),
            ];
        }

        $mismatches = [];
        foreach ($articlePrices as $priceItem) {
            if (! $this->priceMatchesDeclaredRanges($priceItem['amount'], $priceItem['currency'], $declaredRanges)) {
                $mismatches[] = $priceItem['raw'];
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

        return [
            'key' => 'price_promise_verified',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Số liệu giá trong bài khớp với pricing_info đã nhập',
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
        $rangePattern = '/\b(\d+(?:[.,]\d+)*)\s*(?:-|–|—|đến|tới)\s*(\d+(?:[.,]\d+)*)\s*(triệu(?:\s*đồng)?|nghìn(?:\s*đồng)?|ngàn(?:\s*đồng)?|vnđ|vnd|đồng|đ(?=\/|\s|$|[.,;])|usd|\$)/iu';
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
        $singlePattern = '/(?:\$\s*(\d+(?:[.,]\d+)*)|\b(\d+(?:[.,]\d+)*)\s*(triệu(?:\s*đồng)?|nghìn(?:\s*đồng)?|ngàn(?:\s*đồng)?|vnđ|vnd|đồng|đ(?=\/|\s|$|[.,;])|usd|\$))/iu';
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

        $rangePattern = '/\b(\d+(?:[.,]\d+)*)\s*(?:-|–|—|đến|tới)\s*(\d+(?:[.,]\d+)*)\s*(triệu(?:\s*đồng)?|nghìn(?:\s*đồng)?|ngàn(?:\s*đồng)?|vnđ|vnd|đồng|đ(?=\/|\s|$|[.,;])|usd|\$)/iu';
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
