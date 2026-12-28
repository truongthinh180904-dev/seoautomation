<?php

namespace App\Services\Quality;

use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Website;
use App\Services\Brand\IndustryProfileRegistry;

/**
 * Bộ kiểm tra chặn đăng bằng code (deterministic) trước khi cho phép xuất bản:
 * 1. Hứa giá mà không có số liệu giá thật.
 * 2. Hứa "top" mà không có danh sách đơn vị/phòng khám thực tế.
 * 3. Claim chưa xác minh so với hồ sơ Brand Knowledge (Tier A).
 * 4. Bài y khoa/YMYL healthcare thiếu người duyệt bài y khoa.
 */
class PublishContentGateService
{
    public function __construct(
        protected ?IndustryProfileRegistry $industryRegistry = null
    ) {
        $this->industryRegistry = $this->industryRegistry ?? app(IndustryProfileRegistry::class);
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
            $this->checkPricePromise($article),
            $this->checkTopListPromise($article),
            $this->checkUnverifiedClaims($article, $brand),
            $this->checkMedicalReviewer($article, $website, $brand, $requireSystemApproval),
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
     * Gate 1: Hứa giá mà không có giá thật trong nội dung.
     */
    protected function checkPricePromise(Article $article): array
    {
        $metaText = implode(' ', array_filter([
            (string) $article->title,
            (string) $article->seo_title,
            (string) $article->seo_description,
        ]));

        $promisesPrice = (bool) preg_match('/bảng\s+giá|bảng\s+chi\s+phí|giá\s+chi\s+tiết|báo\s+giá/iu', $metaText);
        if (! $promisesPrice) {
            return [
                'key' => 'price_promise_verified',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không hứa bảng giá hoặc đã có số liệu giá tương ứng',
            ];
        }

        $plainContent = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $article->content)));
        $hasNumericPrice = (bool) preg_match('/\b\d+(?:[.,]\d+)?\s*(?:vnđ|vnd|đồng|đ\/|triệu|nghìn|usd|\$)/iu', $plainContent);

        return [
            'key' => 'price_promise_verified',
            'passed' => $hasNumericPrice,
            'status' => $hasNumericPrice ? 'passed' : 'failed',
            'message' => $hasNumericPrice
                ? 'Bài viết có số liệu giá tương ứng với lời hứa ở tiêu đề/mô tả'
                : 'Chặn đăng: Tiêu đề/mô tả hứa hẹn bảng giá hoặc bảng chi phí nhưng nội dung không có số liệu giá thật.',
        ];
    }

    /**
     * Gate 2: Hứa "top" mà không có danh sách đơn vị/phòng khám thực tế.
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
                'message' => 'Không phải bài dạng Top hoặc có đủ danh sách thực tế',
            ];
        }

        $html = (string) $article->content;
        $entityHeadings = 0;

        if (preg_match_all('/<h[23]\b[^>]*>(.*?)<\/h[23]>/is', $html, $matches)) {
            foreach ($matches[1] as $rawHeading) {
                $heading = trim(strip_tags($rawHeading));
                // Bỏ qua các bước quy trình ("Bước 1: ...") hoặc câu hỏi FAQ
                if (preg_match('/^bước\s+\d+/iu', $heading) || str_ends_with($heading, '?')) {
                    continue;
                }
                // Đếm heading đánh số mục danh sách thực thể (vd: "1. Nha khoa ...", "2. Phòng khám ...")
                if (preg_match('/^\d+\.\s+\S+/u', $heading)) {
                    $entityHeadings++;
                }
            }
        }

        // Hoặc có <ol> chứa >= 3 mục không phải bước quy trình
        $olItems = 0;
        if (preg_match_all('/<ol\b[^>]*>(.*?)<\/ol>/is', $html, $olMatches)) {
            foreach ($olMatches[1] as $olBody) {
                if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $olBody, $liMatches)) {
                    $nonStepItems = array_filter($liMatches[1], fn ($li) => ! preg_match('/^bước\s+\d+/iu', trim(strip_tags($li))));
                    $olItems = max($olItems, count($nonStepItems));
                }
            }
        }

        $hasList = max($entityHeadings, $olItems) >= 3;

        return [
            'key' => 'top_list_verified',
            'passed' => $hasList,
            'status' => $hasList ? 'passed' : 'failed',
            'message' => $hasList
                ? 'Bài dạng Top có danh sách thực thể cụ thể'
                : 'Chặn đăng: Tiêu đề/mô tả hứa hẹn "Top" nhưng nội dung không có danh sách tối thiểu 3 đơn vị/phòng khám thực tế.',
        ];
    }

    /**
     * Gate 3: Claim chưa xác minh so với hồ sơ Brand Knowledge (Tier A).
     */
    protected function checkUnverifiedClaims(Article $article, ?BrandKnowledgeBase $brand): array
    {
        $plainContent = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $article->content)));
        $bp = $brand && is_array($brand->business_profile) ? $brand->business_profile : [];
        $eeat = $brand && is_array($brand->eeat_credentials) ? $brand->eeat_credentials : [];

        $hasWarrantyPolicy = filled(trim((string) ($bp['warranty_policy'] ?? '')));
        $hasExpertTeam = ! empty($eeat['expert_team']) && count(array_filter((array) $eeat['expert_team'])) > 0;
        $hasQualifications = ! empty($eeat['verified_qualifications']) && count(array_filter((array) $eeat['verified_qualifications'])) > 0;
        $hasOperatingLicense = filled(trim((string) ($eeat['operating_license'] ?? '')));

        $violations = [];

        // 1. Tuyên bố y khoa tuyệt đối / không đau
        if (preg_match('/cấy\s+ghép\s+implant\s+không\s+đau|không\s+đau\s+100%|cam\s+kết\s+(?:chữa\s+)?khỏi\s+100%/iu', $plainContent, $m)) {
            $violations[] = 'Claim y khoa phóng đại/chưa xác minh: "'.$m[0].'"';
        }

        // 2. Claim bảo hành cụ thể theo năm/trọn đời nhưng warranty_policy trong hồ sơ thương hiệu rỗng
        if (! $hasWarrantyPolicy && preg_match('/bảo\s+hành[^.,;\n]{0,40}(?:\d+\s*năm|trọn\s+đời)/iu', $plainContent, $m)) {
            $violations[] = 'Claim bảo hành chưa có trong hồ sơ xác minh (warranty_policy rỗng): "'.trim($m[0]).'"';
        }

        // 3. Claim bác sĩ tu nghiệp nước ngoài nhưng expert_team & verified_qualifications đều rỗng
        if (! $hasExpertTeam && ! $hasQualifications && preg_match('/tu\s+nghiệp[^.,;\n]{0,40}(?:đức|thụy\s+sĩ|mỹ|nhật|châu\s+âu|pháp|hàn\s+quốc)/iu', $plainContent, $m)) {
            $violations[] = 'Claim bằng cấp/tu nghiệp chưa có trong eeat_credentials: "'.trim($m[0]).'"';
        }

        // 4. Nêu số giấy phép cụ thể nhưng operating_license rỗng
        if (! $hasOperatingLicense && preg_match('/giấy\s+phép[^.,;\n]{0,30}số\s*[:#]?\s*[A-Z0-9\/\-]{3,}/iu', $plainContent, $m)) {
            $violations[] = 'Số giấy phép nêu trong bài chưa được khai báo trong eeat_credentials.operating_license: "'.trim($m[0]).'"';
        }

        $passed = empty($violations);

        return [
            'key' => 'unverified_claims_blocked',
            'passed' => $passed,
            'status' => $passed ? 'passed' : 'failed',
            'message' => $passed
                ? 'Không phát hiện claim chưa xác minh trong nội dung'
                : 'Chặn đăng: Phát hiện claim chưa xác minh — '.implode('; ', $violations),
            'details' => $violations,
        ];
    }

    /**
     * Gate 4: Bài y khoa (healthcare) bắt buộc có người duyệt bài y khoa.
     */
    protected function checkMedicalReviewer(
        Article $article,
        ?Website $website,
        ?BrandKnowledgeBase $brand,
        bool $requireSystemApproval
    ): array {
        if (! $this->isMedicalArticle($website, $brand)) {
            return [
                'key' => 'medical_reviewer_required',
                'passed' => true,
                'status' => 'passed',
                'message' => 'Không thuộc nhóm bài y khoa bắt buộc bác sĩ duyệt',
            ];
        }

        $eeat = $brand && is_array($brand->eeat_credentials) ? $brand->eeat_credentials : [];
        $hasMedicalReviewerProfile = filled(trim((string) ($eeat['content_reviewer'] ?? '')));
        $hasSystemReviewer = filled($article->reviewed_by) && filled($article->approved_at);

        if (! $hasMedicalReviewerProfile) {
            return [
                'key' => 'medical_reviewer_required',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Bài viết y khoa thiếu thông tin bác sĩ/người duyệt chuyên môn (eeat_credentials.content_reviewer).',
            ];
        }

        if ($requireSystemApproval && ! $hasSystemReviewer) {
            return [
                'key' => 'medical_reviewer_required',
                'passed' => false,
                'status' => 'failed',
                'message' => 'Chặn đăng: Bài viết y khoa chưa được người duyệt phê duyệt trên hệ thống (reviewed_by/approved_at).',
            ];
        }

        return [
            'key' => 'medical_reviewer_required',
            'passed' => true,
            'status' => 'passed',
            'message' => 'Đã có người duyệt bài y khoa xác thực',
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
