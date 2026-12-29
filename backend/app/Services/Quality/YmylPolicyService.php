<?php

namespace App\Services\Quality;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Website;
use App\Services\Brand\IndustryProfileRegistry;

class YmylPolicyService
{
    public function __construct(
        protected ?IndustryProfileRegistry $industryRegistry = null,
        protected ?IndustryRiskPolicyService $riskPolicy = null
    ) {
        $this->industryRegistry = $this->industryRegistry ?? app(IndustryProfileRegistry::class);
        $this->riskPolicy = $this->riskPolicy ?? app(IndustryRiskPolicyService::class);
    }

    /**
     * Xác định website (hoặc brand đi kèm) có bị cấm tự động duyệt/đăng hay không
     * (bao gồm toàn bộ ngành YMYL high: healthcare/legal/finance, cộng beauty, real_estate, và các ngành medium/other).
     */
    public function isYmylWebsite(?Website $website, ?BrandKnowledgeBase $brand = null): bool
    {
        return ! $this->riskPolicy->canAutoPublishWebsite($website, $brand);
    }

    /**
     * Xác định bài viết có bị cấm tự động duyệt/đăng hay không.
     */
    public function isYmylArticle(Article $article): bool
    {
        return ! $this->riskPolicy->canAutoPublishArticle($article);
    }

    /**
     * Kiểm tra bài viết đã được người dùng duyệt tường minh và nội dung chưa bị sửa sau khi duyệt hay chưa.
     */
    public function hasHumanApproval(Article $article): bool
    {
        return $article->status === ArticleStatus::APPROVED
            && $article->hasValidMedicalApproval();
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function isProfileYmyl(array $profile): bool
    {
        if (! empty($profile['is_ymyl'])) {
            return true;
        }

        return in_array(strtolower((string) ($profile['ymyl_level'] ?? 'low')), ['high'], true);
    }
}
