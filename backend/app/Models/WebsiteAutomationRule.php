<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteAutomationRule extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $table = 'website_automation_rules';

    protected $fillable = [
        'workspace_id',
        'website_id',
        'sync_gsc_enabled',
        'sync_ga4_enabled',
        'rank_tracking_enabled',
        'anomaly_scan_enabled',
        'alert_ranking_drop_threshold',
        'alert_traffic_drop_percentage',
        'email_notifications_enabled',
        'autopilot_mode',
        'publish_schedule_hours',
        'publish_days_of_week',
        'articles_per_day_limit',
        'production_lead_days',
        'min_qa_score_for_auto_publish',
        'auto_ping_index_enabled',
        'auto_refresh_enabled',
        'weekly_digest_enabled',
        'timezone',
    ];

    protected $casts = [
        'sync_gsc_enabled' => 'boolean',
        'sync_ga4_enabled' => 'boolean',
        'rank_tracking_enabled' => 'boolean',
        'anomaly_scan_enabled' => 'boolean',
        'alert_ranking_drop_threshold' => 'integer',
        'alert_traffic_drop_percentage' => 'integer',
        'email_notifications_enabled' => 'boolean',
        'publish_schedule_hours' => 'array',
        'publish_days_of_week' => 'array',
        'articles_per_day_limit' => 'integer',
        'production_lead_days' => 'integer',
        'min_qa_score_for_auto_publish' => 'integer',
        'auto_ping_index_enabled' => 'boolean',
        'auto_refresh_enabled' => 'boolean',
        'weekly_digest_enabled' => 'boolean',
    ];

    /**
     * Get the website associated with these automation rules.
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /**
     * Get the workspace that owns the automation rules.
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Helper to retrieve existing rules or initialize defaults for a website.
     */
    public static function getOrCreateForWebsite(int $workspaceId, int $websiteId): self
    {
        return static::firstOrCreate(
            [
                'workspace_id' => $workspaceId,
                'website_id' => $websiteId,
            ],
            [
                'sync_gsc_enabled' => true,
                'sync_ga4_enabled' => true,
                'rank_tracking_enabled' => true,
                'anomaly_scan_enabled' => true,
                'alert_ranking_drop_threshold' => 3,
                'alert_traffic_drop_percentage' => 20,
                'email_notifications_enabled' => true,
                'autopilot_mode' => 'semi_auto',
                'publish_schedule_hours' => ['08:30', '14:00', '20:00'],
                'publish_days_of_week' => [1, 2, 3, 4, 5, 6, 7],
                'articles_per_day_limit' => 2,
                'production_lead_days' => 4,
                'min_qa_score_for_auto_publish' => 90,
                'auto_ping_index_enabled' => true,
                'auto_refresh_enabled' => false,
                'weekly_digest_enabled' => true,
                'timezone' => 'Asia/Ho_Chi_Minh',
            ]
        );
    }
}
