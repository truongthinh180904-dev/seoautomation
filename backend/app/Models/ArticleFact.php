<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleFact extends Model
{
    public const STATUS_VERIFIED = 'verified';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_REJECTED = 'rejected';

    public const ORIGIN_SERP = 'serp';

    public const ORIGIN_GEMINI_SEARCH = 'gemini_search';

    public const ORIGIN_BRAND_VERIFIED = 'brand_verified';

    protected $table = 'article_facts';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'article_id',
        'claim_text',
        'quote_text',
        'source_url',
        'source_domain',
        'source_title',
        'source_origin',
        'verification_status',
        'rejection_reason',
        'numbers_extracted',
        'units_extracted',
        'has_negation',
        'http_status',
        'fetched_at',
        'verified_at',
        'meta',
    ];

    protected $casts = [
        'numbers_extracted' => 'array',
        'units_extracted' => 'array',
        'has_negation' => 'boolean',
        'http_status' => 'integer',
        'fetched_at' => 'datetime',
        'verified_at' => 'datetime',
        'meta' => 'array',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function isVerified(): bool
    {
        return $this->verification_status === self::STATUS_VERIFIED;
    }

    public function isPendingReview(): bool
    {
        return $this->verification_status === self::STATUS_PENDING_REVIEW;
    }
}
