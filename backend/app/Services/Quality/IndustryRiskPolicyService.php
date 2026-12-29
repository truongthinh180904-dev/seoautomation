<?php

namespace App\Services\Quality;

use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Models\Website;
use App\Services\Brand\IndustryProfileRegistry;

/**
 * Chính sách mức rủi ro và yêu cầu duyệt theo từng ngành (đa ngành).
 *
 * Quy tắc bắt buộc:
 * - healthcare, legal, finance: risk_level = high, CẤM tự đăng, bắt buộc người duyệt chuyên môn theo từng bài.
 * - beauty, real_estate: risk_level = medium, CẤM tự đăng, bắt buộc duyệt tay theo từng bài.
 * - education, food_beverage, other (hoặc chưa rõ ngành): risk_level = medium, mặc định tắt tự đăng, duyệt tay theo từng bài.
 * - technology, ecommerce, travel, manufacturing: risk_level = low, cho phép tự đăng khi bật full_auto + đạt QA >= 85 + qua 100% gate.
 * - Website / Brand chỉ được SIẾT CHẶT HƠN mức sàn của ngành, tuyệt đối KHÔNG ĐƯỢC NỚI LỎNG.
 */
class IndustryRiskPolicyService
{
    public const RISK_LOW = 'low';

    public const RISK_MEDIUM = 'medium';

    public const RISK_HIGH = 'high';

    public const APPROVAL_AUTO_OR_EDITOR = 'auto_or_editor';

    public const APPROVAL_EDITOR_PER_ARTICLE = 'editor_per_article';

    public const APPROVAL_SPECIALIST_PER_ARTICLE = 'specialist_per_article';

    protected const RISK_RANK = [
        self::RISK_LOW => 1,
        self::RISK_MEDIUM => 2,
        self::RISK_HIGH => 3,
    ];

    protected const APPROVAL_RANK = [
        self::APPROVAL_AUTO_OR_EDITOR => 1,
        self::APPROVAL_EDITOR_PER_ARTICLE => 2,
        self::APPROVAL_SPECIALIST_PER_ARTICLE => 3,
    ];

    /**
     * Ma trận chính sách sàn theo từng ngành.
     *
     * @var array<string, array{
     *     risk_level: string,
     *     allow_auto_publish: bool,
     *     approval_mode: string,
     *     requires_specialist_reviewer: bool,
     *     requires_human_approval: bool,
     *     max_source_age_months: int
     * }>
     */
    protected const INDUSTRY_POLICIES = [
        IndustryProfileRegistry::INDUSTRY_HEALTHCARE => [
            'risk_level' => self::RISK_HIGH,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_SPECIALIST_PER_ARTICLE,
            'requires_specialist_reviewer' => true,
            'requires_human_approval' => true,
            'max_source_age_months' => 24,
        ],
        IndustryProfileRegistry::INDUSTRY_LEGAL => [
            'risk_level' => self::RISK_HIGH,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_SPECIALIST_PER_ARTICLE,
            'requires_specialist_reviewer' => true,
            'requires_human_approval' => true,
            'max_source_age_months' => 24,
        ],
        IndustryProfileRegistry::INDUSTRY_FINANCE => [
            'risk_level' => self::RISK_HIGH,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_SPECIALIST_PER_ARTICLE,
            'requires_specialist_reviewer' => true,
            'requires_human_approval' => true,
            'max_source_age_months' => 12,
        ],
        IndustryProfileRegistry::INDUSTRY_BEAUTY => [
            'risk_level' => self::RISK_MEDIUM,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_EDITOR_PER_ARTICLE,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => true,
            'max_source_age_months' => 24,
        ],
        IndustryProfileRegistry::INDUSTRY_REAL_ESTATE => [
            'risk_level' => self::RISK_MEDIUM,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_EDITOR_PER_ARTICLE,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => true,
            'max_source_age_months' => 24,
        ],
        IndustryProfileRegistry::INDUSTRY_EDUCATION => [
            'risk_level' => self::RISK_MEDIUM,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_EDITOR_PER_ARTICLE,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => true,
            'max_source_age_months' => 36,
        ],
        IndustryProfileRegistry::INDUSTRY_FOOD_BEVERAGE => [
            'risk_level' => self::RISK_MEDIUM,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_EDITOR_PER_ARTICLE,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => true,
            'max_source_age_months' => 36,
        ],
        IndustryProfileRegistry::INDUSTRY_OTHER => [
            'risk_level' => self::RISK_MEDIUM,
            'allow_auto_publish' => false,
            'approval_mode' => self::APPROVAL_EDITOR_PER_ARTICLE,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => true,
            'max_source_age_months' => 36,
        ],
        IndustryProfileRegistry::INDUSTRY_TECHNOLOGY => [
            'risk_level' => self::RISK_LOW,
            'allow_auto_publish' => true,
            'approval_mode' => self::APPROVAL_AUTO_OR_EDITOR,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => false,
            'max_source_age_months' => 18,
        ],
        IndustryProfileRegistry::INDUSTRY_ECOMMERCE => [
            'risk_level' => self::RISK_LOW,
            'allow_auto_publish' => true,
            'approval_mode' => self::APPROVAL_AUTO_OR_EDITOR,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => false,
            'max_source_age_months' => 36,
        ],
        IndustryProfileRegistry::INDUSTRY_TRAVEL => [
            'risk_level' => self::RISK_LOW,
            'allow_auto_publish' => true,
            'approval_mode' => self::APPROVAL_AUTO_OR_EDITOR,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => false,
            'max_source_age_months' => 36,
        ],
        IndustryProfileRegistry::INDUSTRY_MANUFACTURING => [
            'risk_level' => self::RISK_LOW,
            'allow_auto_publish' => true,
            'approval_mode' => self::APPROVAL_AUTO_OR_EDITOR,
            'requires_specialist_reviewer' => false,
            'requires_human_approval' => false,
            'max_source_age_months' => 36,
        ],
    ];

    public function __construct(
        protected ?IndustryProfileRegistry $industryRegistry = null
    ) {
        $this->industryRegistry = $this->industryRegistry ?? app(IndustryProfileRegistry::class);
    }

    /**
     * Lấy chính sách sàn theo mã ngành (chưa rõ ngành -> mặc định 'other' = medium).
     *
     * @return array{
     *     industry_key: string,
     *     risk_level: string,
     *     allow_auto_publish: bool,
     *     approval_mode: string,
     *     requires_specialist_reviewer: bool,
     *     requires_human_approval: bool,
     *     max_source_age_months: int
     * }
     */
    public function getBasePolicy(?string $industryKey): array
    {
        $normalized = strtolower(trim((string) $industryKey));
        if ($normalized === '' || ! isset(self::INDUSTRY_POLICIES[$normalized])) {
            $normalized = IndustryProfileRegistry::INDUSTRY_OTHER;
        }

        return array_merge(['industry_key' => $normalized], self::INDUSTRY_POLICIES[$normalized]);
    }

    /**
     * Tính chính sách hiệu lực cho Website/Brand: Website chỉ được SIẾT CHẶT HƠN, không được nới lỏng.
     *
     * @return array{
     *     industry_key: string,
     *     risk_level: string,
     *     allow_auto_publish: bool,
     *     approval_mode: string,
     *     requires_specialist_reviewer: bool,
     *     requires_human_approval: bool,
     *     max_source_age_months: int
     * }
     */
    public function resolveForWebsite(?Website $website, ?BrandKnowledgeBase $brand = null): array
    {
        if (! $brand && $website) {
            $brand = BrandKnowledgeBase::query()
                ->where('website_id', $website->id)
                ->orderByDesc('is_default')
                ->first();
        }

        $industryKey = $this->detectIndustryKey($website, $brand);
        $base = $this->getBasePolicy($industryKey);

        // Đọc override từ website.settings['risk_policy'] và brand.industry_profile['risk_policy'] (chỉ cho phép siết chặt hơn)
        $overrides = [];
        if ($website && is_array($website->settings ?? null)) {
            $webOverride = $website->settings['risk_policy'] ?? null;
            if (is_array($webOverride)) {
                $overrides[] = $webOverride;
            }
        }
        if ($brand && is_array($brand->industry_profile) && is_array($brand->industry_profile['risk_policy'] ?? null)) {
            $overrides[] = $brand->industry_profile['risk_policy'];
        }

        $effective = $base;
        foreach ($overrides as $override) {
            $effective = $this->tightenPolicy($effective, $override);
        }

        return $effective;
    }

    /**
     * Tính chính sách hiệu lực cho một bài viết cụ thể.
     *
     * @return array{
     *     industry_key: string,
     *     risk_level: string,
     *     allow_auto_publish: bool,
     *     approval_mode: string,
     *     requires_specialist_reviewer: bool,
     *     requires_human_approval: bool,
     *     max_source_age_months: int
     * }
     */
    public function resolveForArticle(Article $article): array
    {
        $brand = null;
        if ($article->brand_knowledge_id) {
            $brand = BrandKnowledgeBase::find($article->brand_knowledge_id);
        }

        $website = $article->relationLoaded('website')
            ? $article->website
            : ($article->website_id ? Website::find($article->website_id) : null);

        return $this->resolveForWebsite($website, $brand);
    }

    /**
     * Kiểm tra bài viết có được phép tự duyệt / tự đăng hay không.
     */
    public function canAutoPublishArticle(Article $article): bool
    {
        if ((bool) data_get($article->pipeline_status, 'qa_degraded', false)) {
            return false;
        }

        $policy = $this->resolveForArticle($article);

        return $policy['allow_auto_publish'] === true;
    }

    /**
     * Kiểm tra website có được phép bật full_auto publish hay không.
     */
    public function canAutoPublishWebsite(?Website $website, ?BrandKnowledgeBase $brand = null): bool
    {
        $policy = $this->resolveForWebsite($website, $brand);

        return $policy['allow_auto_publish'] === true;
    }

    protected function detectIndustryKey(?Website $website, ?BrandKnowledgeBase $brand): string
    {
        if ($brand && filled($brand->industry_key)) {
            $key = strtolower(trim((string) $brand->industry_key));
            if (isset(self::INDUSTRY_POLICIES[$key])) {
                return $key;
            }
        }

        if ($website) {
            $detected = $this->industryRegistry->detectIndustry([
                'primary_industry' => (string) ($website->niche ?? ''),
                'brand_name' => (string) ($website->name ?? ''),
                'company_intro' => (string) ($website->domain ?? ''),
            ]);

            if (isset(self::INDUSTRY_POLICIES[$detected])) {
                return $detected;
            }
        }

        return IndustryProfileRegistry::INDUSTRY_OTHER;
    }

    /**
     * Chỉ cho phép SIẾT CHẶT HƠN (monotonic tightening), tuyệt đối không nới lỏng.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    protected function tightenPolicy(array $current, array $override): array
    {
        // 1. risk_level: chỉ được nâng (low -> medium -> high), không được hạ
        $overrideRisk = strtolower(trim((string) ($override['risk_level'] ?? $override['ymyl_level'] ?? '')));
        if (isset(self::RISK_RANK[$overrideRisk]) && self::RISK_RANK[$overrideRisk] > self::RISK_RANK[$current['risk_level']]) {
            $current['risk_level'] = $overrideRisk;
        }

        // 2. allow_auto_publish: chỉ được chuyển từ true -> false, không được bật true nếu ngành đã cấm
        if (array_key_exists('allow_auto_publish', $override) && $override['allow_auto_publish'] === false) {
            $current['allow_auto_publish'] = false;
        }
        if ($current['risk_level'] !== self::RISK_LOW) {
            $current['allow_auto_publish'] = false;
        }

        // 3. approval_mode: chỉ được nâng mức duyệt (auto_or_editor -> editor_per_article -> specialist_per_article)
        $overrideMode = strtolower(trim((string) ($override['approval_mode'] ?? '')));
        if (isset(self::APPROVAL_RANK[$overrideMode]) && self::APPROVAL_RANK[$overrideMode] > self::APPROVAL_RANK[$current['approval_mode']]) {
            $current['approval_mode'] = $overrideMode;
        }
        if ($current['risk_level'] === self::RISK_HIGH) {
            $current['approval_mode'] = self::APPROVAL_SPECIALIST_PER_ARTICLE;
            $current['requires_specialist_reviewer'] = true;
            $current['requires_human_approval'] = true;
        } elseif ($current['risk_level'] === self::RISK_MEDIUM) {
            if (self::APPROVAL_RANK[$current['approval_mode']] < self::APPROVAL_RANK[self::APPROVAL_EDITOR_PER_ARTICLE]) {
                $current['approval_mode'] = self::APPROVAL_EDITOR_PER_ARTICLE;
            }
            $current['requires_human_approval'] = true;
        }

        // 4. requires_specialist_reviewer / requires_human_approval: chỉ bật true, không tắt
        if (! empty($override['requires_specialist_reviewer'])) {
            $current['requires_specialist_reviewer'] = true;
            $current['requires_human_approval'] = true;
            $current['approval_mode'] = self::APPROVAL_SPECIALIST_PER_ARTICLE;
        }
        if (! empty($override['requires_human_approval'])) {
            $current['requires_human_approval'] = true;
            $current['allow_auto_publish'] = false;
        }

        // 5. max_source_age_months: chỉ được rút ngắn tuổi nguồn tối đa, không được kéo dài hơn
        if (isset($override['max_source_age_months']) && is_numeric($override['max_source_age_months'])) {
            $overrideMonths = max(1, (int) $override['max_source_age_months']);
            $current['max_source_age_months'] = min((int) $current['max_source_age_months'], $overrideMonths);
        }

        return $current;
    }
}
