<?php

namespace App\Agents;

use App\DTOs\AgentResultDTO;
use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Services\AI\JsonResponseParser;
use App\Services\SEO\GoogleSeoPolicyService;
use App\Services\SEO\SeoMetadataAlignmentService;

class SEOOptimizationAgent extends BaseAgent
{
    public function getType(): AgentType
    {
        return AgentType::SEO_OPTIMIZATION;
    }

    protected function run(array $context): AgentResultDTO
    {
        $keyword = $context['keyword'] ?? null;
        $articleContent = $context['article_content'] ?? null;
        $tenantId = $context['tenant_id'] ?? null;

        if (! $keyword || ! $articleContent || ! $tenantId) {
            throw new \InvalidArgumentException('Missing required context fields.');
        }

        // Strip HTML markup to reduce input tokens by ~40-50% while preserving full semantic text
        $cleanArticleText = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $articleContent)));

        $promptData = $this->promptBuilderService->build($this->getType(), [
            'keyword' => $keyword,
            'article_content' => mb_substr($cleanArticleText, 0, 10000),
        ], $tenantId);

        $systemPrompt = $promptData['system_prompt']
            ."\n\n".app(GoogleSeoPolicyService::class)->seoMetadataPolicyBlock()
            ."\n\nYou MUST return the response ONLY as a JSON object with this exact structure: {\"seo_title\": \"string (MUST be 48-60 characters, never under 45 chars)\", \"seo_description\": \"string (MUST be 130-158 characters)\", \"faqs\": [{\"question\": \"string\", \"answer\": \"string\"}]}. Do not include markdown formatting or other text.";

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: $promptData['user_prompt'],
            model: '',
            agentType: $this->getType(),
            tenantId: $tenantId,
            maxTokens: 1200,
            temperature: 0.3,
            articleId: $context['article_id'] ?? null,
            keywordId: $context['keyword_id'] ?? null,
            promptVersion: $promptData['version'],
            workspaceId: $context['workspace_id'] ?? null,
        );

        $response = $this->callAI($request);
        $parsed = app(JsonResponseParser::class)->parse($response->content);

        if (! $parsed) {
            return AgentResultDTO::failure($this->getType(), 'Failed to parse JSON SEO data from AI response.');
        }

        $seoTitle = $parsed['seo_title'] ?? '';
        $seoDescription = $parsed['seo_description'] ?? '';
        $faqs = $parsed['faqs'] ?? [];

        if (empty($seoTitle) || empty($seoDescription)) {
            return AgentResultDTO::failure($this->getType(), 'SEO validation failed: Missing seo_title or seo_description');
        }

        $alignment = app(SeoMetadataAlignmentService::class)->align(
            seoTitle: (string) $seoTitle,
            seoDescription: (string) $seoDescription,
            articleContent: (string) $articleContent,
            keyword: (string) $keyword
        );

        return AgentResultDTO::success(
            agent: $this->getType(),
            data: [
                'seo_title' => $alignment['seo_title'],
                'seo_description' => $alignment['seo_description'],
                'faqs' => is_array($faqs) ? $faqs : [],
                'alignment_warnings' => $alignment['violations'],
            ],
            tokens: $response->totalTokens,
            latency: $response->latencyMs
        );
    }
}
