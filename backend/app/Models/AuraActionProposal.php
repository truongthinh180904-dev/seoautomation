<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuraActionProposal extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $table = 'aura_action_proposals';

    protected $fillable = [
        'workspace_id',
        'website_id',
        'article_id',
        'seo_insight_id',
        'action_type',
        'priority',
        'title',
        'rationale',
        'expected_impact',
        'payload',
        'status',
        'baseline_metrics',
        'impact_metrics',
        'previous_snapshot',
        'executed_at',
        'rolled_back_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'baseline_metrics' => 'array',
        'impact_metrics' => 'array',
        'previous_snapshot' => 'array',
        'executed_at' => 'datetime',
        'rolled_back_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function insight(): BelongsTo
    {
        return $this->belongsTo(SeoIntelligenceInsight::class, 'seo_insight_id');
    }
}
