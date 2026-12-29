<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bulk_batches')) {
            Schema::table('bulk_batches', function (Blueprint $table) {
                if (! Schema::hasColumn('bulk_batches', 'skipped_items')) {
                    $table->unsignedInteger('skipped_items')->default(0)->after('failed_items');
                }
                if (! Schema::hasColumn('bulk_batches', 'max_cost_usd')) {
                    $table->decimal('max_cost_usd', 10, 4)->nullable()->after('credits_settled');
                }
                if (! Schema::hasColumn('bulk_batches', 'actual_cost_usd')) {
                    $table->decimal('actual_cost_usd', 10, 4)->default(0)->after('max_cost_usd');
                }
                if (! Schema::hasColumn('bulk_batches', 'reserved_cost_usd')) {
                    $table->decimal('reserved_cost_usd', 10, 4)->default(0)->after('actual_cost_usd');
                }
                if (! Schema::hasColumn('bulk_batches', 'lead_days')) {
                    $table->unsignedTinyInteger('lead_days')->default(4)->after('reserved_cost_usd');
                }
            });
        }

        if (! Schema::hasTable('bulk_batch_items')) {
            Schema::create('bulk_batch_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bulk_batch_id')->constrained('bulk_batches')->cascadeOnDelete();
                $table->unsignedBigInteger('workspace_id')->index();
                $table->unsignedBigInteger('website_id')->index();
                $table->unsignedBigInteger('keyword_id')->nullable()->index();
                $table->unsignedBigInteger('article_id')->nullable()->index();
                $table->unsignedInteger('slot_index')->default(0);
                $table->unsignedTinyInteger('replacement_attempt')->default(0);
                $table->string('original_keyword', 500);
                $table->string('effective_keyword', 500)->nullable();
                $table->string('original_title', 500)->nullable();
                $table->string('rewritten_title', 500)->nullable();
                $table->string('original_intent', 64)->nullable();
                $table->string('rewritten_intent', 64)->nullable();
                $table->text('rewrite_reason')->nullable();
                $table->string('skip_reason', 255)->nullable();
                $table->text('error_message')->nullable();
                $table->string('status', 32)->default('pending'); // pending|dispatched|completed|failed|skipped|cancelled
                $table->timestamp('planned_publish_at')->nullable();
                $table->decimal('reserved_cost_usd', 10, 4)->default(0);
                $table->decimal('actual_cost_usd', 10, 4)->default(0);
                $table->unsignedInteger('credits_reserved')->default(0);
                $table->unsignedInteger('credits_settled')->default(0);
                $table->timestamp('credit_settled_at')->nullable();
                $table->timestamp('credit_released_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['bulk_batch_id', 'status']);
                $table->unique(['bulk_batch_id', 'keyword_id'], 'bulk_batch_items_batch_keyword_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_batch_items');

        if (Schema::hasTable('bulk_batches')) {
            Schema::table('bulk_batches', function (Blueprint $table) {
                foreach (['lead_days', 'reserved_cost_usd', 'actual_cost_usd', 'max_cost_usd', 'skipped_items'] as $col) {
                    if (Schema::hasColumn('bulk_batches', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
