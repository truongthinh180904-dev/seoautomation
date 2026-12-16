<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('publishing_channels')) {
            return;
        }

        Schema::create('publishing_channels', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('website_id')->nullable()->constrained('websites')->nullOnDelete();
            $table->string('platform', 40)->index(); // wordpress, wordpress_com, ghost, webflow, webhook, shopify, haravan
            $table->string('name');
            $table->string('site_url')->nullable();
            $table->longText('credentials')->nullable(); // encrypted JSON
            $table->json('config')->nullable(); // blog_id, collection_id, default_status, headers, etc.
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->string('connection_status', 30)->default('disconnected'); // connected, disconnected, error
            $table->timestamp('last_connected_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_channels');
    }
};
