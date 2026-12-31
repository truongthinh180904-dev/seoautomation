<?php

namespace App\Agents;

use App\DTOs\AgentResultDTO;
use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Services\AI\JsonResponseParser;
use App\Services\SEO\GoogleSeoPolicyService;

class QAValidationAgent extends BaseAgent
{
    public function getType(): AgentType
    {
        return AgentType::QA_VALIDATION;
    }

    protected function run(array $context): AgentResultDTO
    {
        $articleData = $context['article_data'] ?? [];
        $tenantId = $context['tenant_id'] ?? null;

        if (empty($articleData) || ! $tenantId) {
            throw new \InvalidArgumentException('Missing required context fields.');
        }

        // Separate compact metadata from full body text to prevent duplicating 14k+ chars in the prompt
        $fullContent = (string) ($articleData['full_content'] ?? $articleData['content_excerpt'] ?? '');
        $metadataOnly = $articleData;
        unset($metadataOnly['full_content'], $metadataOnly['content_excerpt']);
        $metadataJson = json_encode($metadataOnly, JSON_UNESCAPED_UNICODE) ?: '{}';

        $promptData = $this->promptBuilderService->build($this->getType(), [
            'article_data' => $metadataJson,
            'article_content' => $fullContent,
        ], $tenantId);

        $systemPrompt = $promptData['system_prompt']
            ."\n\n".app(GoogleSeoPolicyService::class)->qaAuditPolicyBlock()
            ."\n\nYou MUST return the response ONLY as a JSON object with this exact structure: {\"passed\": boolean, \"score\": number, \"checks\": [{\"name\": \"string\", \"passed\": boolean, \"message\": \"string\", \"evidence_quote\": \"exact quote from article/title/description or MISSING_IN_CONTENT / UNVERIFIED_IN_BRAND_FACTS\"}]}. Do not include markdown formatting.";

        $userPrompt = $promptData['user_prompt'];
        // Append metadata/content only if the active prompt template did not already substitute them
        if (! str_contains($userPrompt, '"structure"')) {
            $userPrompt .= "\n\nChỉ số cấu trúc & On-Page SEO (JSON):\n".$metadataJson;
        }
        $contentSample = mb_substr($fullContent, 0, 120);
        if ($contentSample !== '' && ! str_contains($userPrompt, $contentSample)) {
            $userPrompt .= "\n\nNội dung bài viết cần kiểm duyệt:\n".$fullContent;
        }

        $preferredModel = config('ai.task_routing.enabled', true)
            ? ''
            : (string) config('ai.task_routing.utility.model', 'gemini-2.5-flash');

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: $userPrompt,
            model: $preferredModel,
            agentType: $this->getType(),
            tenantId: $tenantId,
            maxTokens: 4096,
            temperature: 0.2,
            articleId: $context['article_id'] ?? null,
            keywordId: $context['keyword_id'] ?? null,
            promptVersion: $promptData['version'],
            workspaceId: $context['workspace_id'] ?? null,
        );

        $response = $this->callAI($request);
        $parsed = app(JsonResponseParser::class)->parse($response->content);

        if (! $parsed) {
            return AgentResultDTO::failure($this->getType(), 'Failed to parse JSON QA report from AI response.');
        }

        return AgentResultDTO::success(
            agent: $this->getType(),
            data: [
                'qa_report' => $parsed,
                'score' => $parsed['score'] ?? null,
            ],
            tokens: $response->totalTokens,
            latency: $response->latencyMs
        );
    }
}
