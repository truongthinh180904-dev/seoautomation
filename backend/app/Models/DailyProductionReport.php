<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyProductionReport extends Model
{
    use BelongsToWorkspace;

    protected $table = 'daily_production_reports';

    protected $fillable = [
        'workspace_id',
        'website_id',
        'report_date',
        'summary',
        'completed_items',
        'rewritten_items',
        'skipped_items',
        'pending_review_items',
        'rescheduled_items',
        'missing_business_data',
        'sent_at',
    ];

    protected $casts = [
        'report_date' => 'date',
        'summary' => 'array',
        'completed_items' => 'array',
        'rewritten_items' => 'array',
        'skipped_items' => 'array',
        'pending_review_items' => 'array',
        'rescheduled_items' => 'array',
        'missing_business_data' => 'array',
        'sent_at' => 'datetime',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
