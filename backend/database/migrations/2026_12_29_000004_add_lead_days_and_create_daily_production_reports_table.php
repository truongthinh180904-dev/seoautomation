<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('website_automation_rules') && ! Schema::hasColumn('website_automation_rules', 'production_lead_days')) {
            Schema::table('website_automation_rules', function (Blueprint $table) {
                $table->unsignedTinyInteger('production_lead_days')->default(4)->after('articles_per_day_limit');
            });
        }

        if (! Schema::hasTable('daily_production_reports')) {
            Schema::create('daily_production_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('workspace_id')->index();
                $table->unsignedBigInteger('website_id')->nullable()->index();
                $table->date('report_date')->index();
                $table->json('summary')->nullable();
                $table->json('completed_items')->nullable();
                $table->json('rewritten_items')->nullable();
                $table->json('skipped_items')->nullable();
                $table->json('pending_review_items')->nullable();
                $table->json('rescheduled_items')->nullable();
                $table->json('missing_business_data')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->unique(['workspace_id', 'website_id', 'report_date'], 'daily_prod_reports_ws_site_date_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_production_reports');

        if (Schema::hasTable('website_automation_rules') && Schema::hasColumn('website_automation_rules', 'production_lead_days')) {
            Schema::table('website_automation_rules', function (Blueprint $table) {
                $table->dropColumn('production_lead_days');
            });
        }
    }
};
