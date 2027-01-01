<?php

namespace App\Agents;

use App\DTOs\AgentResultDTO;
use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Services\AI\JsonResponseParser;
use App\Services\SEO\GoogleSeoPolicyService;
use Illuminate\Support\Facades\Log;

class OutlineAgent extends BaseAgent
{
    public function getType(): AgentType
    {
        return AgentType::OUTLINE;
    }

    protected function run(array $context): AgentResultDTO
    {
        $keyword = $context['keyword'] ?? null;
        $searchIntent = $context['search_intent'] ?? '';
        $targetWordCount = (int) ($context['target_word_count'] ?? 1800);
        $competitorData = $context['competitor_data'] ?? [];
        $tenantId = $context['tenant_id'] ?? null;
        $brandContext = (string) ($context['brand_context'] ?? '');
        $strategyBlock = (string) ($context['strategy_block'] ?? '');
        $verifiedFactsBlock = (string) ($context['verified_facts_block'] ?? '');
        $memoryBlock = (string) ($context['memory_block'] ?? '');
        $strategyAnalysis = is_array($context['strategy_analysis'] ?? null) ? $context['strategy_analysis'] : [];

        if (! $keyword || ! $tenantId) {
            throw new \InvalidArgumentException('Missing required context fields.');
        }

        $competitorsSummary = '';
        foreach ($competitorData as $comp) {
            if (is_array($comp)) {
                $competitorsSummary .= 'URL: '.($comp['url'] ?? '')."\n";
                $competitorsSummary .= 'Headings: '.json_encode($comp['heading_structure'] ?? [], JSON_UNESCAPED_UNICODE)."\n\n";
            } elseif (is_object($comp) && method_exists($comp, 'toSummary')) {
                $competitorsSummary .= $comp->toSummary()."\n\n";
            }
        }

        $promptData = $this->promptBuilderService->build($this->getType(), [
            'keyword' => $keyword,
            'search_intent' => $searchIntent,
            'word_count_target' => max(800, min(5000, $targetWordCount)),
            'competitors_summary' => $competitorsSummary,
        ], $tenantId);

        $systemPrompt = $promptData['system_prompt'];
        if ($brandContext !== '') {
            $systemPrompt .= "\n\n".$brandContext;
        }
        $systemPrompt .= "\n\n".app(GoogleSeoPolicyService::class)->outlinePolicyBlock();

        $userPrompt = $promptData['user_prompt'];

        // Khóa ngân sách số mục H2/H3 theo đúng target_word_count để bài rơi gọn trong trần độ dài (tránh sinh 8 H2 + 14 H3 khiến bài luôn vượt 2.100 từ)
        $budgetHint = $targetWordCount <= 1500
            ? 'NGÂN SÁCH CẤU TRÚC BẮT BUỘC: tối đa 4 mục H2 nội dung chính + 1 H2 CTA + 1 H2 FAQ (tổng <= 6 H2), tối đa 6 tiểu mục H3 nội dung.'
            : ($targetWordCount <= 2200
                ? 'NGÂN SÁCH CẤU TRÚC BẮT BUỘC (cho mục tiêu ~'.$targetWordCount.' từ): ĐÚNG 4–5 mục H2 nội dung chính (không kể H2 CTA kết bài và H2 FAQ), tổng cộng tối đa 6–9 tiểu mục H3 trong thân bài (mỗi H2 trọng tâm tối đa 2 H3) và 3–4 câu hỏi FAQ. BẮT BUỘC ít nhất 1 tiêu đề H2 trọng tâm chứa NGUYÊN CỤM từ khóa chính "'.$keyword.'".'
                : 'NGÂN SÁCH CẤU TRÚC BẮT BUỘC: 5–7 mục H2 nội dung chính, 8–12 tiểu mục H3, và bắt buộc ít nhất 1 H2 trọng tâm chứa NGUYÊN CỤM từ khóa chính "'.$keyword.'".');
        $userPrompt .= "\n\n".$budgetHint;

        if ($strategyBlock !== '') {
            $userPrompt .= "\n\n".$strategyBlock;
        }
        if ($verifiedFactsBlock !== '') {
            $userPrompt .= "\n\n".$verifiedFactsBlock;
        }
        if ($memoryBlock !== '') {
            $userPrompt .= "\n\n".$memoryBlock;
        }

        $preferredModel = config('ai.task_routing.enabled', true)
            ? ''
            : (string) config('ai.providers.gemini.content_model', 'gemini-2.5-flash');

        $request = new AIRequestDTO(
            systemPrompt: $systemPrompt,
            userPrompt: $userPrompt,
            model: $preferredModel,
            agentType: $this->getType(),
            tenantId: $tenantId,
            maxTokens: 2500,
            temperature: 0.4,
            articleId: $context['article_id'] ?? null,
            keywordId: $context['keyword_id'] ?? null,
            promptVersion: $promptData['version'],
            workspaceId: $context['workspace_id'] ?? null,
        );

        $response = $this->callAI($request);
        $parser = app(JsonResponseParser::class);
        $parsed = $parser->parse($response->content);

        if (! $parsed) {
            $retryRequest = new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt."\n\nReturn ONLY one valid JSON object. Do not include markdown, comments, prose, or trailing commas.",
                model: $preferredModel,
                agentType: $this->getType(),
                tenantId: $tenantId,
                articleId: $context['article_id'] ?? null,
                keywordId: $context['keyword_id'] ?? null,
                promptVersion: $promptData['version'],
                workspaceId: $context['workspace_id'] ?? null,
            );
            $response = $this->callAI($retryRequest);
            $parsed = $parser->parse($response->content);

            if (! $parsed) {
                Log::warning('OutlineAgent JSON parse failed', [
                    'keyword_id' => $context['keyword_id'] ?? null,
                    'article_id' => $context['article_id'] ?? null,
                    'model' => $response->model,
                    'response_preview' => $parser->preview($response->content),
                ]);

                $fallbackOutline = $this->buildFallbackOutline($keyword, $strategyAnalysis);

                return AgentResultDTO::success(
                    agent: $this->getType(),
                    data: ['outline' => $fallbackOutline],
                    tokens: $response->totalTokens,
                    latency: $response->latencyMs
                );
            }
        }

        $parsed = $this->normalizeOutline($parsed, $keyword, $strategyAnalysis, $targetWordCount);

        if (empty($parsed['h1'])) {
            return AgentResultDTO::failure($this->getType(), 'Outline validation failed: Missing h1');
        }
        if (empty($parsed['sections']) || count($parsed['sections']) < 4) {
            return AgentResultDTO::failure($this->getType(), 'Outline validation failed: Minimum 4 sections required');
        }

        return AgentResultDTO::success(
            agent: $this->getType(),
            data: ['outline' => $parsed],
            tokens: $response->totalTokens,
            latency: $response->latencyMs
        );
    }

    /**
     * @param  array<string, mixed>  $strategyAnalysis
     */
    protected function normalizeOutline(array $outline, string $keyword, array $strategyAnalysis = [], int $targetWordCount = 1800): array
    {
        if (array_is_list($outline)) {
            $outline = ['sections' => $outline];
        }

        $sections = $outline['sections'] ?? [];

        if (is_array($sections)) {
            $outline['sections'] = array_values(array_map(function ($section) use ($targetWordCount) {
                if (is_string($section)) {
                    return ['heading' => $section, 'points' => []];
                }

                if (is_array($section)) {
                    $points = array_values((array) ($section['points'] ?? $section['bullets'] ?? $section['subheadings'] ?? []));
                    // Giới hạn tối đa 2–3 ý con/mục cho bài <= 2.200 từ để tránh phình độ dài vượt trần
                    if ($targetWordCount <= 2200 && count($points) > 3) {
                        $points = array_slice($points, 0, 3);
                    }

                    return [
                        'heading' => (string) ($section['heading'] ?? $section['title'] ?? $section['h2'] ?? 'Mục nội dung'),
                        'points' => $points,
                    ];
                }

                return ['heading' => 'Mục nội dung', 'points' => []];
            }, $sections));

            // Đảm bảo chắc chắn có ít nhất 1 thẻ H2 trọng tâm chứa NGUYÊN CỤM từ khóa chính (100% đa ngành, chuẩn hóa địa danh)
            $cleanKw = trim($keyword);
            if ($cleanKw !== '' && ! empty($outline['sections'])) {
                $hasKwInH2 = false;
                foreach ($outline['sections'] as $sec) {
                    if (\App\Services\SEO\KeywordNormalizer::containsKeyword((string) ($sec['heading'] ?? ''), $cleanKw)) {
                        $hasKwInH2 = true;
                        break;
                    }
                }

                if (! $hasKwInH2) {
                    // Chọn H2 nội dung trọng tâm (ưu tiên H2 thứ 2, tránh FAQ / Kết luận) để lồng từ khóa tự nhiên
                    $targetIdx = null;
                    foreach ($outline['sections'] as $idx => $sec) {
                        $h = mb_strtolower((string) ($sec['heading'] ?? ''), 'UTF-8');
                        if (preg_match('/câu\s+hỏi|faq|kết\s+luận|nguồn\s+tham\s+khảo/u', $h)) {
                            continue;
                        }
                        if ($idx === 1) {
                            $targetIdx = $idx;
                            break;
                        }
                        if ($targetIdx === null) {
                            $targetIdx = $idx;
                        }
                    }

                    if ($targetIdx !== null) {
                        $formattedKw = (string) preg_replace('/\btphcm\b/iu', 'TPHCM', $cleanKw);
                        $formattedKw = (string) preg_replace('/\btp\.?\s*hcm\b/iu', 'TP.HCM', $formattedKw);
                        $existingHeading = trim((string) ($outline['sections'][$targetIdx]['heading'] ?? ''));
                        $firstChar = mb_strtoupper(mb_substr($formattedKw, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($formattedKw, 1, null, 'UTF-8');
                        $outline['sections'][$targetIdx]['heading'] = mb_strlen($existingHeading, 'UTF-8') <= 48
                            ? $existingHeading.': '.$firstChar
                            : $firstChar.' — Tiêu chí đánh giá cốt lõi';
                    }
                }
            }
        }

        $h1 = trim((string) ($outline['h1'] ?? $outline['title'] ?? $keyword));
        // Nếu từ khóa gốc không phải dạng "Top" và không có danh sách verified_listicle_entities -> tuyệt đối không để H1 hứa hẹn "Top công ty/đơn vị"
        $isTopKeyword = (bool) preg_match('/\btop\s*\d*/iu', $keyword);
        $verifiedEntities = (array) data_get($strategyAnalysis, 'step_4_content_strategy.verified_listicle_entities', []);
        if (! $isTopKeyword && empty($verifiedEntities) && preg_match('/\btop\b/iu', $h1)) {
            $cleanedH1 = trim((string) preg_replace('/\s*(?:và|&|,|:|\-|–)?\s*top\s+\d*\s*[^:|–\-]*$/iu', '', $h1), " \t\n\r\0\x0B:-–,");
            $h1 = mb_strlen($cleanedH1, 'UTF-8') >= 12 ? $cleanedH1 : ($keyword.': Tiêu chí đánh giá và hướng dẫn lựa chọn');
        }
        $outline['h1'] = $h1;
        $outline['faqs'] = is_array($outline['faqs'] ?? null) ? $outline['faqs'] : [];

        if (! empty($strategyAnalysis)) {
            $outline['content_type'] = $strategyAnalysis['step_4_content_strategy']['content_type'] ?? ($outline['content_type'] ?? 'informational_article');
            $outline['primary_search_intent'] = $strategyAnalysis['step_2_keyword_analysis']['primary_search_intent'] ?? ($outline['primary_search_intent'] ?? 'informational');
            $outline['secondary_search_intents'] = $strategyAnalysis['step_2_keyword_analysis']['secondary_search_intents'] ?? ($outline['secondary_search_intents'] ?? []);
            $outline['strategy_analysis'] = $strategyAnalysis;
        }

        return $outline;
    }

    /**
     * @param  array<string, mixed>  $strategyAnalysis
     */
    protected function buildFallbackOutline(string $keyword, array $strategyAnalysis = []): array
    {
        $blueprint = $strategyAnalysis['step_4_content_strategy']['structure_blueprint'] ?? [];
        $sections = [];

        if (! empty($blueprint) && is_array($blueprint)) {
            foreach ($blueprint as $headingTemplate) {
                $sections[] = [
                    'heading' => $headingTemplate.': '.$keyword,
                    'points' => [
                        'Phân tích chuyên môn và các tiêu chí cốt lõi',
                        'Dữ liệu thực tế, ưu nhược điểm và điều kiện áp dụng',
                        'Lưu ý quan trọng giúp tối ưu hiệu quả và phòng tránh rủi ro',
                    ],
                ];
            }
        } else {
            $sections = [
                [
                    'heading' => "Tổng quan và bản chất cốt lõi của {$keyword}",
                    'points' => ['Nhu cầu thực tế', 'Giá trị mang lại', 'Khi nào nên áp dụng'],
                ],
                [
                    'heading' => "Các tiêu chí đánh giá và chuẩn bị cho {$keyword}",
                    'points' => ['Tiêu chuẩn chất lượng', 'Các yếu tố ảnh hưởng', 'Lưu ý quan trọng'],
                ],
                [
                    'heading' => "Quy trình thực hiện và triển khai {$keyword} hiệu quả",
                    'points' => ['Các bước tiêu chuẩn', 'Cách tối ưu kết quả', 'Sai lầm thường gặp cần tránh'],
                ],
                [
                    'heading' => 'Kinh nghiệm thực tế và giải đáp thắc mắc thường gặp',
                    'points' => ['Lời khuyên từ góc nhìn chuyên môn', 'Cách kiểm tra chất lượng', 'Tổng hợp FAQ'],
                ],
            ];
        }

        return [
            'h1' => $keyword,
            'content_type' => $strategyAnalysis['step_4_content_strategy']['content_type'] ?? 'informational_article',
            'primary_search_intent' => $strategyAnalysis['step_2_keyword_analysis']['primary_search_intent'] ?? 'informational',
            'secondary_search_intents' => $strategyAnalysis['step_2_keyword_analysis']['secondary_search_intents'] ?? [],
            'sections' => array_slice($sections, 0, 6),
            'faqs' => [
                [
                    'question' => "Cần lưu ý điều gì quan trọng nhất khi tìm hiểu về {$keyword}?",
                    'answer' => 'Cần xác định rõ nhu cầu thực tế, kiểm tra các tiêu chuẩn chuyên môn và tham khảo thông tin minh bạch trước khi quyết định.',
                ],
                [
                    'question' => "Làm thế nào để đánh giá chất lượng và chi phí của {$keyword}?",
                    'answer' => 'Nên so sánh dựa trên phạm vi hạng mục bao gồm, năng lực chuyên môn của đơn vị cung cấp và chính sách bảo hành đi kèm.',
                ],
            ],
            'strategy_analysis' => $strategyAnalysis,
        ];
    }
}
