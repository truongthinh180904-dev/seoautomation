<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('articles', 'ai_qa_report')) {
            Schema::table('articles', function (Blueprint $table) {
                $table->json('ai_qa_report')->nullable()->after('quality_report');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('articles', 'ai_qa_report')) {
            Schema::table('articles', function (Blueprint $table) {
                $table->dropColumn('ai_qa_report');
            });
        }
    }
};
