<?php

namespace App\Agents;

use App\DTOs\AgentResultDTO;
use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Services\AI\JsonResponseParser;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Article\DuplicateDetectionService;
use App\Services\SEO\GoogleSeoPolicyService;
use Illuminate\Support\Facades\Log;

class WritingAgent extends BaseAgent
{
    public function getType(): AgentType
    {
        return AgentType::WRITING;
    }

    protected function run(array $context): AgentResultDTO
    {
        $keyword = $context['keyword'] ?? null;
        $outline = $context['outline'] ?? [];
        $tenantId = $context['tenant_id'] ?? null;
        $brandContext = (string) ($context['brand_context'] ?? '');
        $strategyBlock = (string) ($context['strategy_block'] ?? '');
        $factSheetBlock = (string) ($context['fact_sheet_block'] ?? '');
        $styleBlueprintBlock = (string) ($context['style_blueprint_block'] ?? '');
        $editorialPlaybookBlock = (string) ($context['editorial_playbook_block'] ?? '');
        $memoryBlock = (string) ($context['memory_block'] ?? '');
        $qualityTier = isset($context['quality_tier']) ? (string) $context['quality_tier'] : null;
        $contentType = isset($context['content_type']) ? (string) $context['content_type'] : null;

        if (! $keyword || empty($outline) || ! $tenantId) {
            throw new \InvalidArgumentException('Missing required context fields.');
        }

        $semanticKeywords = implode(', ', $context['semantic_keywords'] ?? []);
        $entities = implode(', ', $context['entities'] ?? []);
        $targetWordCount = max(800, min(5000, (int) ($context['target_word_count'] ?? 1800)));
        $minRatio = (float) config('ai.content_length.min_ratio', 0.85);
        $maxRatio = (float) config('ai.content_length.max_ratio', 1.05);
        $minWordCount = max(650, (int) round($targetWordCount * $minRatio));
        $maxWordCount = (int) round($targetWordCount * $maxRatio);
        $hasVerifiedAuthor = (bool) ($context['has_verified_author'] ?? false);

        $faqsToAnswer = '';
        if (! empty($context['faqs']) && is_array($context['faqs'])) {
            $faqsToAnswer = json_encode($context['faqs'], JSON_UNESCAPED_UNICODE);
        }

        // Bỏ trường strategy_analysis quá lớn khỏi outline_json trước khi truyền vào prompt để tiết kiệm token
        $cleanOutlineForPrompt = is_array($outline) ? $outline : [];
        unset($cleanOutlineForPrompt['strategy_analysis']);

        $promptData = $this->promptBuilderService->build($this->getType(), [
            'keyword' => $keyword,
            'outline_json' => json_encode($cleanOutlineForPrompt, JSON_UNESCAPED_UNICODE),
            'semantic_keywords' => $semanticKeywords,
            'entities' => $entities,
            'faqs_to_answer' => $faqsToAnswer,
            'target_word_count' => $targetWordCount,
            'brief_notes' => $context['brief_notes'] ?? '',
            'must_include_points' => implode("\n", $context['must_include_points'] ?? []),
            'avoid_topics' => implode("\n", $context['avoid_topics'] ?? []),
        ], $tenantId);

        $systemPrompt = $promptData['system_prompt'];
        if ($brandContext !== '') {
            $systemPrompt .= "\n\n".$brandContext;
        }
        if ($editorialPlaybookBlock !== '') {
            $systemPrompt .= "\n\n".$editorialPlaybookBlock;
        }
        if ($styleBlueprintBlock !== '') {
            $systemPrompt .= "\n\n".$styleBlueprintBlock;
        }
        // Keep static editorial policy & playbooks in system prompt to maximize Anthropic Prompt Cache hits
        $systemPrompt .= "\n\n".app(GoogleSeoPolicyService::class)->writingPolicyBlock(
            $targetWordCount,
            $minWordCount,
            $maxWordCount,
            $hasVerifiedAuthor
        );

        $userPrompt = $promptData['user_prompt'];
        if ($strategyBlock !== '') {
            $userPrompt .= "\n\n".$strategyBlock;
        }
        if ($factSheetBlock !== '') {
            $userPrompt .= "\n\n".$factSheetBlock;
        }
        if ($memoryBlock !== '') {
            $userPrompt .= "\n\n".$memoryBlock;
        }

        $preferredModel = config('ai.task_routing.enabled', true)
            ? ''
            : (string) config('ai.providers.gemini.content_model', 'gemini-2.5-flash');

        // Scale output token budget to target word count (Vietnamese HTML + JSON ~3.5-4.0 tokens/word)
        $dynamicMaxTokens = max(4096, min(14000, (int) round($targetWordCount * 3.8) + 1200));

        // Bật Extended Thinking cho bài Pillar / Money Page khi được bật cấu hình
        $isPillarTier = in_array(strtolower((string) $qualityTier), ['pillar', 'premium', 'advanced'], true)
            || $contentType === 'pillar_page';
        $thinkingBudget = ($isPillarTier && (bool) config('ai.providers.anthropic.extended_thinking_enabled', true))
            ? (int) config('ai.providers.anthropic.thinking_budget_tokens', 2048)
            : null;

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: $userPrompt,
            model: $preferredModel,
            agentType: $this->getType(),
            tenantId: $tenantId,
            maxTokens: $dynamicMaxTokens,
            temperature: 0.65,
            articleId: $context['article_id'] ?? null,
            keywordId: $context['keyword_id'] ?? null,
            promptVersion: $promptData['version'],
            workspaceId: $context['workspace_id'] ?? null,
            qualityTier: $qualityTier,
            thinkingBudgetTokens: $thinkingBudget,
        );

        $response = $this->callAI($request);
        $parser = app(JsonResponseParser::class);
        $parsed = $parser->parse($response->content);

        if (! $parsed) {
            if ($this->isAiRefusalResponse($response->content)) {
                Log::warning('WritingAgent received explicit AI refusal instead of article JSON', [
                    'keyword_id' => $context['keyword_id'] ?? null,
                    'article_id' => $context['article_id'] ?? null,
                    'model' => $response->model,
                    'response_preview' => $parser->preview($response->content),
                ]);

                return AgentResultDTO::failure(
                    $this->getType(),
                    'Article validation failed: AI refused to write article due to missing/mismatched context or facts'
                );
            }

            Log::warning('WritingAgent JSON parse failed, falling back to raw content', [
                'keyword_id' => $context['keyword_id'] ?? null,
                'article_id' => $context['article_id'] ?? null,
                'model' => $response->model,
                'response_preview' => $parser->preview($response->content),
            ]);

            $parsed = $this->buildArticleFromRawResponse($response->content, $keyword);
        }

        $title = trim((string) ($parsed['title'] ?? ''));
        $htmlContent = app(ArticleContentFormatter::class)->normalize((string) ($parsed['content'] ?? ''), $title);
        $excerpt = trim((string) ($parsed['excerpt'] ?? ''));

        if (empty($title) || empty($htmlContent)) {
            return AgentResultDTO::failure($this->getType(), 'Article validation failed: Missing title or content');
        }

        // Preserve natural People-First titles if they already cover the core keyword semantically
        if (! $this->titleCoversKeyword($title, $keyword) && mb_strlen("{$keyword}: {$title}") <= 85) {
            $title = "{$keyword}: {$title}";
        }

        $formatter = app(ArticleContentFormatter::class);
        $wordCount = $formatter->wordCount($htmlContent);
        if ($wordCount <= 500) {
            return AgentResultDTO::failure($this->getType(), "Article validation failed: Word count too low ({$wordCount})");
        }

        // Duplicate detection — compute hash and check against existing articles
        $detector = app(DuplicateDetectionService::class);
        $tenantId = $context['tenant_id'] ?? null;
        $workspaceId = $context['workspace_id'] ?? null;
        $contentHash = $detector->validateAndHash($htmlContent, $context['article_id'] ?? null, $tenantId, $workspaceId);

        return AgentResultDTO::success(
            agent: $this->getType(),
            data: [
                'title' => $title,
                'content' => $htmlContent,
                'excerpt' => $excerpt,
                'word_count' => $wordCount,
                'ai_provider' => $response->provider->value,
                'ai_model' => $response->model,
                'ai_cost_usd' => $response->totalCostUsd(),
                'duplicate_check_hash' => $contentHash,
            ],
            tokens: $response->totalTokens,
            latency: $response->latencyMs
        );
    }

    protected function buildArticleFromRawResponse(string $content, string $keyword): array
    {
        $raw = app(JsonResponseParser::class)->clean($content);
        $raw = trim($raw);

        $extractedTitle = null;
        $extractedExcerpt = null;
        $htmlContent = $raw;

        // Nếu AI trả chuỗi JSON bị lỗi cú pháp (newline chưa escape hoặc cắt cụt token):
        // bóc tách riêng title, content, excerpt thay vì giữ nguyên vỏ {"title":...,"content":"...
        if (preg_match('/^\s*\{[\s\S]*?"content"\s*:\s*"/u', $raw, $prefixMatch)) {
            if (preg_match('/"title"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $raw, $tm)) {
                $decodedTitle = json_decode('"'.$tm[1].'"');
                $extractedTitle = is_string($decodedTitle) ? trim($decodedTitle) : trim(stripcslashes($tm[1]));
            }

            if (preg_match('/"excerpt"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $raw, $em)) {
                $decodedExcerpt = json_decode('"'.$em[1].'"');
                $extractedExcerpt = is_string($decodedExcerpt) ? trim($decodedExcerpt) : trim(stripcslashes($em[1]));
            }

            $bodyPart = substr($raw, strlen($prefixMatch[0]));
            // Cắt phần ,"excerpt":...} hoặc "} ở cuối nếu có
            $bodyPart = (string) preg_replace('/"\s*,\s*"(?:excerpt|meta_description|seo_title|seo_description|faqs|keywords)"\s*:[\s\S]*$/u', '', $bodyPart);
            $bodyPart = (string) preg_replace('/"\s*\}\s*$/u', '', $bodyPart);

            // Giải mã các ký tự escape JSON (\n, \", \/)
            if (str_contains($bodyPart, '\\"') || str_contains($bodyPart, '\\n') || str_contains($bodyPart, '\\/')) {
                $decodedBody = json_decode('"'.str_replace(["\r", "\n"], ['', '\\n'], $bodyPart).'"');
                $bodyPart = is_string($decodedBody) ? $decodedBody : stripcslashes($bodyPart);
            }

            $htmlContent = trim($bodyPart);
        }

        if (! str_contains($htmlContent, '<')) {
            $paragraphs = array_filter(array_map('trim', preg_split('/\R{2,}/', $htmlContent) ?: []));
            $htmlContent = '<h1>'.e($extractedTitle ?: $keyword).'</h1>'.implode('', array_map(
                fn (string $paragraph) => '<p>'.nl2br(e($paragraph)).'</p>',
                $paragraphs
            ));
        }

        $title = $extractedTitle ?: ($this->extractTitle($htmlContent) ?: $keyword);
        $excerpt = $extractedExcerpt ?: mb_substr(trim(strip_tags($htmlContent)), 0, 220);

        return [
            'title' => $title,
            'content' => $htmlContent,
            'excerpt' => $excerpt,
        ];
    }

    protected function isAiRefusalResponse(string $rawContent): bool
    {
        $head = mb_substr(trim($rawContent), 0, 450, 'UTF-8');

        return (bool) preg_match(
            '/^\s*(?:I\s+(?:can\'t|cannot|am\s+unable\s+to)\s+write\s+this\s+article|Tôi\s+không\s+thể\s+viết\s+bài|Sorry,\s+I\s+cannot\s+write)/iu',
            $head
        );
    }

    protected function extractTitle(string $html): ?string
    {
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $matches)) {
            return trim(strip_tags($matches[1]));
        }

        return null;
    }

    /**
     * Check whether the generated title already covers the keyword naturally
     * (exact match OR at least 75% of meaningful keyword tokens present).
     */
    protected function titleCoversKeyword(string $title, string $keyword): bool
    {
        $titleLower = mb_strtolower($title, 'UTF-8');
        $keywordLower = mb_strtolower(trim($keyword), 'UTF-8');

        if ($keywordLower === '' || mb_stripos($titleLower, $keywordLower, 0, 'UTF-8') !== false) {
            return true;
        }

        $tokens = array_values(array_filter(
            preg_split('/[\s\-_,.:;!?]+/u', $keywordLower) ?: [],
            fn (string $t) => mb_strlen($t, 'UTF-8') >= 2
        ));

        if (empty($tokens)) {
            return true;
        }

        $matched = 0;
        foreach ($tokens as $token) {
            if (mb_stripos($titleLower, $token, 0, 'UTF-8') !== false) {
                $matched++;
            }
        }

        return ($matched / count($tokens)) >= 0.75;
    }
}
