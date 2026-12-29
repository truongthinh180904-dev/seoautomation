<?php

namespace App\Models;

use App\Enums\ArticleStatus;
use App\Traits\BelongsToTenant;
use App\Traits\HasVersions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Article extends Model
{
    use BelongsToTenant, HasVersions;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'website_id',
        'brand_knowledge_id',
        'keyword_id',
        'campaign_id',
        'wordpress_site_id',
        'user_id',
        'reviewed_by',
        'medical_reviewed_by',
        'medical_reviewer_name',
        'published_by',
        'title',
        'slug',
        'content',
        'excerpt',
        'seo_title',
        'seo_description',
        'focus_keyword',
        'word_count',
        'seo_score',
        'readability_score',
        'outline',
        'faqs',
        'internal_links',
        'featured_image_url',
        'ai_provider',
        'ai_model',
        'ai_tokens_used',
        'ai_cost_usd',
        'status',
        'review_token',
        'review_notes',
        'rejection_reason',
        'scheduled_publish_at',
        'published_at',
        'wordpress_post_id',
        'wordpress_post_url',
        'wp_post_type',
        'wp_status',
        'wp_category_ids',
        'wp_tag_ids',
        'wp_tag_names',
        'wp_author_id',
        'wp_slug',
        'canonical_url',
        'primary_cta',
        'secondary_cta',
        'media_plan',
        'image_assets',
        'quality_report',
        'ai_qa_report',
        'pipeline_status',
        'approval_required',
        'approved_at',
        'medical_approved_at',
        'approved_content_hash',
        'duplicate_check_hash',
        'last_optimized_at',
        'optimization_notes',
        'pre_optimization_score',
    ];

    protected $hidden = [
        'review_token',
    ];

    protected $casts = [
        'status' => ArticleStatus::class,
        'outline' => 'array',
        'faqs' => 'array',
        'internal_links' => 'array',
        'wp_category_ids' => 'array',
        'wp_tag_ids' => 'array',
        'wp_tag_names' => 'array',
        'media_plan' => 'array',
        'image_assets' => 'array',
        'quality_report' => 'array',
        'ai_qa_report' => 'array',
        'pipeline_status' => 'array',
        'scheduled_publish_at' => 'datetime',
        'published_at' => 'datetime',
        'approved_at' => 'datetime',
        'medical_approved_at' => 'datetime',
        'approval_required' => 'boolean',
        'last_optimized_at' => 'datetime',
        'pre_optimization_score' => 'integer',
        'word_count' => 'integer',
        'seo_score' => 'integer',
        'readability_score' => 'integer',
        'ai_tokens_used' => 'integer',
        'ai_cost_usd' => 'float',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function brandKnowledge(): BelongsTo
    {
        return $this->belongsTo(BrandKnowledgeBase::class, 'brand_knowledge_id');
    }

    public function keyword(): BelongsTo
    {
        return $this->belongsTo(Keyword::class);
    }

    public function wordpressSite(): BelongsTo
    {
        return $this->belongsTo(WordPressSite::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function semanticEntities(): HasMany
    {
        return $this->hasMany(SemanticEntity::class);
    }

    public function internalLinks(): HasMany
    {
        return $this->hasMany(InternalLink::class, 'source_article_id');
    }

    public function publishingLogs(): HasMany
    {
        return $this->hasMany(PublishingLog::class);
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    public function qualityReports(): HasMany
    {
        return $this->hasMany(QualityReport::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Article $article) {
            $isApproved = (filled($article->medical_approved_at) && (filled($article->medical_reviewed_by) || filled($article->medical_reviewer_name)))
                || (filled($article->reviewed_by) && filled($article->approved_at));

            if ($isApproved && empty($article->approved_content_hash)) {
                $article->approved_content_hash = $article->computeContentApprovalHash();
            }
        });

        static::updating(function (Article $article) {
            $contentFieldsChanged = $article->isDirty(['title', 'content', 'seo_title', 'seo_description']);
            $reApprovingNow = $article->isDirty(['approved_at', 'medical_approved_at'])
                && (filled($article->approved_at) || filled($article->medical_approved_at));

            if ($reApprovingNow) {
                $article->approved_content_hash = $article->computeContentApprovalHash();

                return;
            }

            if ($contentFieldsChanged) {
                $hadApproval = filled($article->getOriginal('medical_approved_at'))
                    || filled($article->getOriginal('approved_at'))
                    || filled($article->getOriginal('approved_content_hash'));

                $previousHash = (string) ($article->getOriginal('approved_content_hash') ?? '');
                $newHash = $article->computeContentApprovalHash();

                if ($hadApproval && ($previousHash === '' || ! hash_equals($previousHash, $newHash))) {
                    $article->medical_reviewed_by = null;
                    $article->medical_reviewer_name = null;
                    $article->medical_approved_at = null;
                    $article->reviewed_by = null;
                    $article->approved_at = null;
                    $article->approved_content_hash = null;

                    if ($article->getOriginal('status') === ArticleStatus::APPROVED->value || $article->status === ArticleStatus::APPROVED) {
                        $article->status = ArticleStatus::REVIEW;
                    }
                }
            }
        });
    }

    /**
     * Tính hash nội dung tại thời điểm duyệt để phát hiện mọi thay đổi sau khi duyệt.
     */
    public function computeContentApprovalHash(): string
    {
        $payload = implode("\n|||\n", [
            trim((string) ($this->title ?? '')),
            trim((string) ($this->seo_title ?? '')),
            trim((string) ($this->seo_description ?? '')),
            trim((string) ($this->content ?? '')),
        ]);

        return hash('sha256', $payload);
    }

    /**
     * Ghi nhận duyệt y khoa cho riêng bài viết này kèm hash nội dung hiện tại.
     */
    public function approveMedicalReview(?int $reviewerUserId, ?string $reviewerName = null): void
    {
        $now = now();
        $this->forceFill([
            'medical_reviewed_by' => $reviewerUserId,
            'medical_reviewer_name' => $reviewerName ?: $this->medical_reviewer_name,
            'medical_approved_at' => $now,
            'reviewed_by' => $reviewerUserId ?: $this->reviewed_by,
            'approved_at' => $this->approved_at ?: $now,
            'approved_content_hash' => $this->computeContentApprovalHash(),
        ])->save();
    }

    /**
     * Kiểm tra bài viết có duyệt y khoa hợp lệ và nội dung chưa bị sửa kể từ lần duyệt gần nhất hay không.
     */
    public function hasValidMedicalApproval(): bool
    {
        $hasMedicalSignoff = filled($this->medical_approved_at)
            && (filled($this->medical_reviewed_by) || filled(trim((string) $this->medical_reviewer_name)));

        $hasGeneralSignoff = filled($this->reviewed_by) && filled($this->approved_at);

        if (! $hasMedicalSignoff && ! $hasGeneralSignoff) {
            return false;
        }

        if (! filled($this->approved_content_hash)) {
            return false;
        }

        return hash_equals((string) $this->approved_content_hash, $this->computeContentApprovalHash());
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ArticleFact::class);
    }

    public function verifiedFacts(): HasMany
    {
        return $this->hasMany(ArticleFact::class)->where('verification_status', ArticleFact::STATUS_VERIFIED);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function usageRecords(): HasMany
    {
        return $this->hasMany(UsageRecord::class);
    }

    public function seoInsights(): HasMany
    {
        return $this->hasMany(SeoIntelligenceInsight::class);
    }

    public function generateReviewToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->review_token = $token;
        $this->save();

        return $token;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [ArticleStatus::DRAFT, ArticleStatus::REVIEW]);
    }

    public function duplicateCheckHash(string $content): string
    {
        return hash('sha256', strip_tags($content));
    }
}
