<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BulkBatchItem extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'bulk_batch_items';

    protected $fillable = [
        'bulk_batch_id',
        'workspace_id',
        'website_id',
        'keyword_id',
        'article_id',
        'slot_index',
        'replacement_attempt',
        'original_keyword',
        'effective_keyword',
        'original_title',
        'rewritten_title',
        'original_intent',
        'rewritten_intent',
        'rewrite_reason',
        'skip_reason',
        'error_message',
        'status',
        'planned_publish_at',
        'reserved_cost_usd',
        'actual_cost_usd',
        'credits_reserved',
        'credits_settled',
        'credit_settled_at',
        'credit_released_at',
        'meta',
    ];

    protected $casts = [
        'slot_index' => 'integer',
        'replacement_attempt' => 'integer',
        'planned_publish_at' => 'datetime',
        'reserved_cost_usd' => 'float',
        'actual_cost_usd' => 'float',
        'credits_reserved' => 'integer',
        'credits_settled' => 'integer',
        'credit_settled_at' => 'datetime',
        'credit_released_at' => 'datetime',
        'meta' => 'array',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BulkBatch::class, 'bulk_batch_id');
    }

    public function keyword(): BelongsTo
    {
        return $this->belongsTo(Keyword::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_SKIPPED,
            self::STATUS_CANCELLED,
        ], true);
    }
}
