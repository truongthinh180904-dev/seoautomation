<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('article_facts')) {
            return;
        }

        Schema::create('article_facts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->text('claim_text');
            $table->text('quote_text');
            $table->string('source_url', 1000);
            $table->string('source_domain', 255)->nullable()->index();
            $table->string('source_title', 500)->nullable();
            $table->string('source_origin', 32)->default('serp'); // serp | gemini_search | brand_verified
            $table->string('verification_status', 32)->default('verified'); // verified | rejected
            $table->string('rejection_reason', 500)->nullable();
            $table->json('numbers_extracted')->nullable();
            $table->json('units_extracted')->nullable();
            $table->boolean('has_negation')->default(false);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['article_id', 'verification_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_facts');
    }
};
