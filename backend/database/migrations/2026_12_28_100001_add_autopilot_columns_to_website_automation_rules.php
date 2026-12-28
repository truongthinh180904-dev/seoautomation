<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_automation_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('website_automation_rules', 'autopilot_mode')) {
                $table->string('autopilot_mode', 20)->default('semi_auto')->after('email_notifications_enabled');
            }
            if (! Schema::hasColumn('website_automation_rules', 'publish_schedule_hours')) {
                $table->json('publish_schedule_hours')->nullable()->after('autopilot_mode');
            }
            if (! Schema::hasColumn('website_automation_rules', 'publish_days_of_week')) {
                $table->json('publish_days_of_week')->nullable()->after('publish_schedule_hours');
            }
            if (! Schema::hasColumn('website_automation_rules', 'articles_per_day_limit')) {
                $table->unsignedTinyInteger('articles_per_day_limit')->default(2)->after('publish_days_of_week');
            }
            if (! Schema::hasColumn('website_automation_rules', 'min_qa_score_for_auto_publish')) {
                $table->unsignedTinyInteger('min_qa_score_for_auto_publish')->default(90)->after('articles_per_day_limit');
            }
            if (! Schema::hasColumn('website_automation_rules', 'auto_ping_index_enabled')) {
                $table->boolean('auto_ping_index_enabled')->default(true)->after('min_qa_score_for_auto_publish');
            }
            if (! Schema::hasColumn('website_automation_rules', 'auto_refresh_enabled')) {
                $table->boolean('auto_refresh_enabled')->default(false)->after('auto_ping_index_enabled');
            }
            if (! Schema::hasColumn('website_automation_rules', 'weekly_digest_enabled')) {
                $table->boolean('weekly_digest_enabled')->default(true)->after('auto_refresh_enabled');
            }
            if (! Schema::hasColumn('website_automation_rules', 'timezone')) {
                $table->string('timezone', 64)->default('Asia/Ho_Chi_Minh')->after('weekly_digest_enabled');
            }
        });
    }

    public function down(): void
    {
        Schema::table('website_automation_rules', function (Blueprint $table) {
            $columns = [
                'autopilot_mode',
                'publish_schedule_hours',
                'publish_days_of_week',
                'articles_per_day_limit',
                'min_qa_score_for_auto_publish',
                'auto_ping_index_enabled',
                'auto_refresh_enabled',
                'weekly_digest_enabled',
                'timezone',
            ];
            foreach ($columns as $col) {
                if (Schema::hasColumn('website_automation_rules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
