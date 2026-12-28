<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('aura_action_proposals')) {
            return;
        }

        Schema::create('aura_action_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('seo_insight_id')->nullable()->index();
            $table->string('action_type', 50)->index();
            $table->string('priority', 20)->default('medium');
            $table->string('title', 255);
            $table->text('rationale');
            $table->string('expected_impact', 255)->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->json('baseline_metrics')->nullable();
            $table->json('impact_metrics')->nullable();
            $table->json('previous_snapshot')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();

            $table->index(['website_id', 'status']);
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aura_action_proposals');
    }
};
