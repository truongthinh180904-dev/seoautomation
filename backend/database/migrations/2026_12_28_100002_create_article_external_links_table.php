<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('article_external_links')) {
            return;
        }

        Schema::create('article_external_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('url_hash', 64);
            $table->string('domain', 255)->index();
            $table->string('anchor_text', 255)->nullable();
            $table->string('rel_attribute', 64)->default('dofollow');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->boolean('is_broken')->default(false)->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['article_id', 'url_hash'], 'art_ext_links_article_url_unique');
            $table->index(['website_id', 'is_broken']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_external_links');
    }
};
