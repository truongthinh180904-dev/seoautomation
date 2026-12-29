<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        Schema::table('articles', function (Blueprint $table) {
            if (! Schema::hasColumn('articles', 'medical_reviewed_by')) {
                $table->unsignedBigInteger('medical_reviewed_by')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('articles', 'medical_reviewer_name')) {
                $table->string('medical_reviewer_name', 255)->nullable()->after('medical_reviewed_by');
            }
            if (! Schema::hasColumn('articles', 'medical_approved_at')) {
                $table->timestamp('medical_approved_at')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('articles', 'approved_content_hash')) {
                $table->string('approved_content_hash', 64)->nullable()->after('medical_approved_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        Schema::table('articles', function (Blueprint $table) {
            $columns = array_filter(
                ['medical_reviewed_by', 'medical_reviewer_name', 'medical_approved_at', 'approved_content_hash'],
                fn (string $col) => Schema::hasColumn('articles', $col)
            );

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
