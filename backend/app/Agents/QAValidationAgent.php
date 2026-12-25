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

        $promptData = $this->promptBuilderService->build($this->getType(), [
            'article_data' => json_encode($articleData, JSON_UNESCAPED_UNICODE),
            'article_content' => (string) ($articleData['full_content'] ?? $articleData['content_excerpt'] ?? ''),
        ], $tenantId);

        $systemPrompt = $promptData['system_prompt']
            ."\n\n".app(GoogleSeoPolicyService::class)->qaAuditPolicyBlock()
            ."\n\nYou MUST return the response ONLY as a JSON object with this exact structure: {\"passed\": boolean, \"score\": number, \"checks\": [{\"name\": \"string\", \"passed\": boolean, \"message\": \"string\"}]}. Do not include markdown formatting.";

        $userPrompt = $promptData['user_prompt']
            ."\n\nDữ liệu kiểm duyệt chi tiết (JSON):\n"
            .json_encode($articleData, JSON_UNESCAPED_UNICODE);

        $preferredModel = config('ai.task_routing.enabled', true)
            ? ''
            : (string) config('ai.task_routing.utility.model', 'gemini-2.5-flash');

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: $userPrompt,
            model: $preferredModel,
            agentType: $this->getType(),
            tenantId: $tenantId,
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
