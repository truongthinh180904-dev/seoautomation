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
        protected ?IndustryProfileRegistry $industryRegistry = null
    ) {
        $this->industryRegistry = $this->industryRegistry ?? app(IndustryProfileRegistry::class);
    }

    /**
     * Xác định website (hoặc brand đi kèm) có thuộc nhóm ngành YMYL hay không.
     */
    public function isYmylWebsite(?Website $website, ?BrandKnowledgeBase $brand = null): bool
    {
        if (! $brand && $website) {
            $brand = BrandKnowledgeBase::query()
                ->where('website_id', $website->id)
                ->orderByDesc('is_default')
                ->first();
        }

        if ($brand) {
            $profile = $brand->industry_profile;
            if (is_array($profile) && $this->isProfileYmyl($profile)) {
                return true;
            }
        }

        if ($website) {
            $industryKey = $this->industryRegistry->detectIndustry([
                'primary_industry' => (string) ($website->niche ?? ''),
                'brand_name' => (string) ($website->name ?? ''),
                'company_intro' => (string) ($website->domain ?? ''),
            ]);

            $profile = $this->industryRegistry->getProfile($industryKey);
            if ($this->isProfileYmyl($profile)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Xác định bài viết có thuộc ngành YMYL hay không.
     */
    public function isYmylArticle(Article $article): bool
    {
        $brand = null;
        if ($article->brand_knowledge_id) {
            $brand = BrandKnowledgeBase::find($article->brand_knowledge_id);
        }

        $website = $article->relationLoaded('website')
            ? $article->website
            : ($article->website_id ? Website::find($article->website_id) : null);

        return $this->isYmylWebsite($website, $brand);
    }

    /**
     * Kiểm tra bài viết đã được người dùng duyệt tường minh hay chưa.
     */
    public function hasHumanApproval(Article $article): bool
    {
        return $article->status === ArticleStatus::APPROVED
            && filled($article->reviewed_by)
            && filled($article->approved_at);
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
