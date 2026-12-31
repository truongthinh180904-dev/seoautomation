<?php

namespace App\Agents;

use App\DTOs\AgentResultDTO;
use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use Illuminate\Support\Facades\Log;

class InternalLinkingAgent extends BaseAgent
{
    public function getType(): AgentType
    {
        return AgentType::INTERNAL_LINKING;
    }

    protected function run(array $context): AgentResultDTO
    {
        $articleContent = $context['article_content'] ?? null;
        $relatedPosts = $context['related_posts'] ?? [];
        $tenantId = $context['tenant_id'] ?? null;

        if (! $articleContent || ! $tenantId || empty($relatedPosts)) {
            return AgentResultDTO::success($this->getType(), ['content' => $articleContent, 'links_added' => []]);
        }

        $postsSummary = json_encode($relatedPosts, JSON_UNESCAPED_UNICODE);
        $contentLength = mb_strlen($articleContent);
        $chunkLimit = 50000;
        $contentChunk = $contentLength > $chunkLimit ? mb_substr($articleContent, 0, $chunkLimit) : $articleContent;
        $tail = $contentLength > $chunkLimit ? mb_substr($articleContent, $chunkLimit) : '';

        $promptData = $this->promptBuilderService->build($this->getType(), [
            'article_content' => $contentChunk,
            'related_posts' => $postsSummary,
            'urls' => $postsSummary,
        ], $tenantId);

        $systemPrompt = $promptData['system_prompt']
            ."\n\nANCHOR TEXT & PLACEMENT RULES (MANDATORY):\n"
            ."- Use descriptive, natural contextual anchor text of 3–8 words that clearly describes the target page.\n"
            ."- NEVER use generic 1–2 word anchors like 'dịch vụ', 'giới thiệu', 'liên hệ', 'tại đây', 'xem thêm', 'click here'.\n"
            ."- Distribute 2–3 links across DIFFERENT body paragraphs (max 1 link per paragraph, never inside headings/tables/captions/FAQ).\n"
            ."- ONLY use URLs strictly from related_posts; never invent URLs or modify existing HTML structure/tables.\n\n"
            ."You MUST return the response ONLY as a JSON object with this exact structure: {\"modified_content\": \"HTML string with <a> tags inserted\", \"links_added\": [{\"url\": \"string\", \"anchor_text\": \"string\"}]}. Do not include markdown formatting.";

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: $promptData['user_prompt'],
            model: 'gpt-4o', // Need gpt-4o for complex HTML manipulation
            agentType: $this->getType(),
            tenantId: $tenantId,
            maxTokens: 12000,
            temperature: 0.2,
            articleId: $context['article_id'] ?? null,
            keywordId: $context['keyword_id'] ?? null,
            promptVersion: $promptData['version'],
            workspaceId: $context['workspace_id'] ?? null,
        );

        $response = $this->callAI($request);
        $parsed = app(\App\Services\AI\JsonResponseParser::class)->parse($response->content);

        if (! is_array($parsed)) {
            Log::warning('InternalLinkingAgent failed to parse JSON via JsonResponseParser.');

            return AgentResultDTO::success($this->getType(), ['content' => $articleContent, 'links_added' => []]);
        }

        $modifiedContent = $parsed['modified_content'] ?? $contentChunk;
        if ($tail !== '') {
            $modifiedContent .= $tail;
        }
        $linksAdded = $parsed['links_added'] ?? [];

        return AgentResultDTO::success(
            agent: $this->getType(),
            data: [
                'content' => $modifiedContent,
                'links_added' => is_array($linksAdded) ? $linksAdded : [],
            ],
            tokens: $response->totalTokens,
            latency: $response->latencyMs
        );
    }

    protected function cleanJsonResponse(string $content): string
    {
        $content = trim($content);
        if (str_starts_with($content, '```json')) {
            $content = substr($content, 7);
        } elseif (str_starts_with($content, '```')) {
            $content = substr($content, 3);
        }
        if (str_ends_with($content, '```')) {
            $content = substr($content, 0, -3);
        }

        return trim($content);
    }
}
