<?php

use App\Enums\AgentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_prompt_versions')) {
            return;
        }

        $now = now();

        // 1. Writing prompt v1.1.0: truyền đầy đủ target_word_count, brief_notes, must_include_points, avoid_topics
        $writingExists = DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::WRITING->value)
            ->whereNull('tenant_id')
            ->where('version', '1.1.0')
            ->exists();

        if (! $writingExists) {
            DB::table('ai_prompt_versions')
                ->where('agent_type', AgentType::WRITING->value)
                ->whereNull('tenant_id')
                ->where('version', '!=', '1.1.0')
                ->update(['is_default' => false]);

            DB::table('ai_prompt_versions')->insert([
                'tenant_id' => null,
                'agent_type' => AgentType::WRITING->value,
                'version' => '1.1.0',
                'name' => 'Article Writing Default v1.1',
                'system_prompt' => 'You are a top-tier SEO copywriter writing in Vietnamese.',
                'user_prompt_template' => "Write a human, helpful Vietnamese SEO article for keyword: {{keyword}}\n"
                    ."Target word count: {{target_word_count}} words\n"
                    ."Outline JSON:\n{{outline_json}}\n"
                    ."Semantic keywords: {{semantic_keywords}}\n"
                    ."Entities: {{entities}}\n"
                    ."FAQs to answer: {{faqs_to_answer}}\n"
                    ."Brief notes & special requirements:\n{{brief_notes}}\n"
                    ."Must-include points:\n{{must_include_points}}\n"
                    ."Topics/claims to avoid:\n{{avoid_topics}}\n\n"
                    .'Return ONLY valid JSON with this exact structure: {"title":"string containing the keyword","content":"HTML article content matching target word count","excerpt":"short summary"}.',
                'variables' => json_encode([
                    'keyword',
                    'target_word_count',
                    'outline_json',
                    'semantic_keywords',
                    'entities',
                    'faqs_to_answer',
                    'brief_notes',
                    'must_include_points',
                    'avoid_topics',
                ]),
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'created_at' => $now,
            ]);
        }

        // 2. Internal Linking prompt v1.1.0: sửa biến {{urls}} thành {{related_posts}} khớp InternalLinkingAgent
        $linkingExists = DB::table('ai_prompt_versions')
            ->where('agent_type', AgentType::INTERNAL_LINKING->value)
            ->whereNull('tenant_id')
            ->where('version', '1.1.0')
            ->exists();

        if (! $linkingExists) {
            DB::table('ai_prompt_versions')
                ->where('agent_type', AgentType::INTERNAL_LINKING->value)
                ->whereNull('tenant_id')
                ->where('version', '!=', '1.1.0')
                ->update(['is_default' => false]);

            DB::table('ai_prompt_versions')->insert([
                'tenant_id' => null,
                'agent_type' => AgentType::INTERNAL_LINKING->value,
                'version' => '1.1.0',
                'name' => 'Internal Linking Default v1.1',
                'system_prompt' => 'You are an SEO internal linking expert.',
                'user_prompt_template' => "Insert natural internal links into this article using ONLY the provided related posts list.\n"
                    ."Article:\n{{article_content}}\n\n"
                    ."Related posts (JSON array with title & url):\n{{related_posts}}",
                'variables' => json_encode(['article_content', 'related_posts']),
                'is_active' => true,
                'is_default' => true,
                'created_by' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ai_prompt_versions')) {
            return;
        }

        DB::table('ai_prompt_versions')
            ->whereIn('agent_type', [AgentType::WRITING->value, AgentType::INTERNAL_LINKING->value])
            ->whereNull('tenant_id')
            ->where('version', '1.1.0')
            ->delete();

        DB::table('ai_prompt_versions')
            ->whereIn('agent_type', [AgentType::WRITING->value, AgentType::INTERNAL_LINKING->value])
            ->whereNull('tenant_id')
            ->where('version', '1.0.0')
            ->update(['is_default' => true, 'is_active' => true]);
    }
};
