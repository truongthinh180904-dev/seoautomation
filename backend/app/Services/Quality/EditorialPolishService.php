<?php

namespace App\Services\Quality;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Services\AI\AIProviderService;
use App\Services\AI\JsonResponseParser;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Brand\EditorialStylePlaybookRegistry;
use App\Services\Cost\ArticleCostGuardService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Giai đoạn 2 — Editorial Polish Pass:
 * Trau chuốt câu chữ, cắt từ thừa, nâng nhịp điệu & sắc nét lập luận sau bước WritingAgent.
 *
 * KHÓA CỨNG AN TOÀN:
 * - Đầu ra bắt buộc JSON schema {"status": "polished"|"unchanged", "html": "...", "edits_summary": [...]}.
 * - Kiểm tra văn hội thoại AI, độ toàn vẹn HTML, độ dài, câu trả lời FAQ.
 * - KHÓA SỐ LIỆU & GIÁ: Cấm thêm/sửa bất kỳ con số + đơn vị hay mức giá nào so với bản gốc.
 * - Bất kỳ vi phạm nào -> TỪ CHỐI bản polish và GIỮ NGUYÊN bản gốc sạch.
 */
class EditorialPolishService
{
    public function __construct(
        protected ?PublishContentGateService $gateService = null,
        protected ?ArticleFactVerificationService $factVerifier = null,
        protected ?ArticleContentFormatter $formatter = null,
        protected ?ArticleCostGuardService $costGuard = null,
        protected ?EditorialStylePlaybookRegistry $playbookRegistry = null
    ) {
        $this->gateService = $this->gateService ?? app(PublishContentGateService::class);
        $this->factVerifier = $this->factVerifier ?? app(ArticleFactVerificationService::class);
        $this->formatter = $this->formatter ?? app(ArticleContentFormatter::class);
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
        $this->playbookRegistry = $this->playbookRegistry ?? app(EditorialStylePlaybookRegistry::class);
    }

    /**
     * Chỉ định bài viết nào nên chạy Editorial Polish Pass (tránh đội chi phí khi không cần).
     */
    public function shouldPolish(Article $article, ?string $qualityTier = null, ?string $contentType = null): bool
    {
        if (! (bool) config('ai.editorial_polish.enabled', true)) {
            return false;
        }

        if ($this->costGuard->isOverBudget($article)) {
            return false;
        }

        if ((bool) config('ai.editorial_polish.all_articles', false)) {
            return true;
        }

        return in_array(strtolower((string) $qualityTier), ['pillar', 'premium', 'advanced'], true)
            || in_array((string) $contentType, ['pillar_page', 'service_landing_page'], true)
            || ((string) $contentType === 'commercial_article' && (int) ($article->word_count ?? 0) >= 2200);
    }

    /**
     * Chạy bước biên tập câu chữ an toàn. Trả về bản đã trau chuốt hoặc giữ nguyên bản gốc nếu từ chối.
     *
     * @return array{applied: bool, html: string, reason: ?string, edits_summary: array<int, string>}
     */
    public function polish(
        Article $article,
        string $originalHtml,
        ?BrandKnowledgeBase $brand = null,
        ?string $contentType = null
    ): array {
        if (trim($originalHtml) === '' || ! app()->bound(AIProviderService::class)) {
            return ['applied' => false, 'html' => $originalHtml, 'reason' => 'skipped_unavailable', 'edits_summary' => []];
        }

        if ($this->costGuard->isOverBudget($article)) {
            return ['applied' => false, 'html' => $originalHtml, 'reason' => 'over_budget', 'edits_summary' => []];
        }

        $playbook = $this->playbookRegistry->resolveForBrand($brand, $contentType);
        $playbookBlock = $this->playbookRegistry->buildPromptBlock($playbook);

        $systemPrompt = <<<TXT
Bạn là Tổng biên tập chuyên môn tiếng Việt (Senior Editor). Nhiệm vụ của bạn là BIÊN TẬP CÂU CHỮ (Editorial Polish) cho bản nháp HTML bài viết dưới đây để đọc sắc sảo, tự nhiên và thuyết phục như người trong nghề.

{$playbookBlock}

NGUYÊN TẮC KHÓA CỨNG (VI PHẠM = BỊ HỆ THỐNG TỪ CHỐI):
1. TUYỆT ĐỐI KHÔNG thêm, sửa, làm tròn hay bịa bất kỳ con số, mức giá, mốc thời gian, tỷ lệ %, tên cơ quan, URL hay cam kết thương mại mới nào (ví dụ cấm thêm "không phát sinh chi phí ẩn", "bồi thường 100%").
2. CHỈ được thực hiện 4 việc:
   (a) Cắt từ đệm thừa ("thực sự", "vô cùng", "hết sức", "có thể nói rằng", "về cơ bản là").
   (b) Xóa sạch cụm từ AI ("Trong thế giới ngày nay", "Điều quan trọng là", "Không thể phủ nhận", "Tóm lại", "Kết luận lại"), xóa mã nội bộ ([@Fact1], [Fact #1]), loại khẳng định tần suất không có nguồn ("nhiều vụ", "nhiều nhất", "phổ biến nhất") và thay câu mở mục sáo rỗng bằng câu đi thẳng luận điểm.
   (c) Nâng nhịp điệu câu (xen kẽ câu ngắn dứt khoát với câu phân tích sâu), mượt hóa chuyển đoạn, gom bỏ ý lặp giữa các H2 để mỗi ý chỉ viết đúng 1 lần (giữ nguyên mở bài và FAQ) và giữ độ dài gọn sát mục tiêu.
   (d) Nếu tiêu đề cuối bài là "<h2>Kết luận</h2>" khô cứng, đổi thành tiêu đề hướng hành động tự nhiên phù hợp chủ đề.
3. Giữ nguyên đầy đủ cấu trúc thẻ HTML, bảng biểu, hình ảnh, liên kết và toàn bộ câu hỏi + câu trả lời FAQ.
4. TRẢ VỀ DUY NHẤT 1 JSON OBJECT HỢP LỆ (không bọc markdown ```):
{
  "status": "polished" | "unchanged",
  "html": "HTML sạch sau biên tập (rỗng nếu status=unchanged)",
  "edits_summary": ["Tóm tắt ngắn từng điểm đã trau chuốt"]
}
TXT;

        $userPrompt = "Tiêu đề: {$article->title}\nTừ khóa: {$article->focus_keyword}\n\n=== HTML BẢN NHÁP CẦN BIÊN TẬP ===\n".$originalHtml;

        try {
            $origWordCount = max(500, $this->formatter->wordCount($originalHtml));
            $polishMaxTokens = max(3500, min(11000, (int) round($origWordCount * 3.6) + 800));
            $polishTier = (bool) config('ai.editorial_polish.use_light_model', true) ? 'standard' : 'premium';

            $response = app(AIProviderService::class)->complete(new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                model: '',
                agentType: AgentType::WRITING,
                tenantId: $article->tenant_id,
                maxTokens: $polishMaxTokens,
                temperature: 0.35,
                articleId: $article->id,
                keywordId: $article->keyword_id,
                workspaceId: $article->workspace_id,
                qualityTier: $polishTier,
            ));

            $costUsd = method_exists($response, 'totalCostUsd') ? (float) $response->totalCostUsd() : 0.0;
            $this->costGuard->recordStepCost(
                articleId: $article->id,
                step: 'editorial_polish',
                tokens: (int) ($response->totalTokens ?? 0),
                costUsd: $costUsd,
                provider: is_object($response->provider ?? null) ? ($response->provider->value ?? null) : null,
                model: isset($response->model) ? (string) $response->model : null
            );

            $validation = $this->validatePolishedResponse((string) ($response->content ?? ''), $originalHtml);
            if (! $validation['valid'] || $validation['status'] !== 'polished' || ! is_string($validation['html'])) {
                return [
                    'applied' => false,
                    'html' => $originalHtml,
                    'reason' => $validation['reason'],
                    'edits_summary' => [],
                ];
            }

            $normalized = $this->formatter->normalize($validation['html'], $article->title);

            return [
                'applied' => true,
                'html' => $normalized,
                'reason' => null,
                'edits_summary' => $validation['edits_summary'],
            ];
        } catch (Throwable $e) {
            Log::warning('[EditorialPolish] Polish pass failed, keeping original content', [
                'article_id' => $article->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'applied' => false,
                'html' => $originalHtml,
                'reason' => 'exception: '.$e->getMessage(),
                'edits_summary' => [],
            ];
        }
    }

    /**
     * Kiểm tra chặt đầu ra JSON schema + khóa bảo toàn số liệu/giá/FAQ/HTML.
     *
     * @return array{valid: bool, status: string, html: ?string, reason: ?string, edits_summary: array<int, string>}
     */
    public function validatePolishedResponse(string $rawResponse, string $originalHtml): array
    {
        $parsed = app(JsonResponseParser::class)->parse(trim($rawResponse));
        if (! is_array($parsed)) {
            return ['valid' => false, 'status' => 'invalid', 'html' => null, 'reason' => 'invalid_json_schema', 'edits_summary' => []];
        }

        $status = strtolower(trim((string) ($parsed['status'] ?? '')));
        if (! in_array($status, ['polished', 'unchanged'], true)) {
            return ['valid' => false, 'status' => 'invalid', 'html' => null, 'reason' => 'invalid_status', 'edits_summary' => []];
        }

        if ($status === 'unchanged') {
            return ['valid' => true, 'status' => 'unchanged', 'html' => null, 'reason' => null, 'edits_summary' => []];
        }

        $polishedHtml = trim((string) ($parsed['html'] ?? ''));
        $polishedHtml = trim((string) (preg_replace('/^```(?:html)?\s*|\s*```$/iu', '', $polishedHtml) ?? $polishedHtml));

        if ($polishedHtml === '' || preg_match('/<[a-zA-Z][^>]*$/u', $polishedHtml)) {
            return ['valid' => false, 'status' => 'invalid', 'html' => null, 'reason' => 'empty_or_truncated_html', 'edits_summary' => []];
        }

        // 1. Không dính văn hội thoại AI
        if (! empty($this->gateService->detectAiConversationalText($polishedHtml))) {
            return ['valid' => false, 'status' => 'invalid', 'html' => null, 'reason' => 'ai_conversational_text_detected', 'edits_summary' => []];
        }

        // 2. Không tụt quá 25% số từ (tránh cắt mất ý)
        $origWords = $this->formatter->wordCount($originalHtml);
        $newWords = $this->formatter->wordCount($polishedHtml);
        if ($origWords >= 200 && $newWords < (int) floor($origWords * 0.75)) {
            return ['valid' => false, 'status' => 'invalid', 'html' => null, 'reason' => "excessive_word_drop:{$newWords}/{$origWords}", 'edits_summary' => []];
        }

        // 3. Không làm mất câu trả lời FAQ
        if (! empty($this->gateService->findIncompleteHtmlFaqQuestions($polishedHtml))) {
            return ['valid' => false, 'status' => 'invalid', 'html' => null, 'reason' => 'incomplete_faq_after_polish', 'edits_summary' => []];
        }

        // 4. KHÓA SỐ LIỆU & ĐƠN VỊ: không cho phép thêm mới cặp số+đơn vị chưa có trong bản gốc
        $origSpaced = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/u', ' ', $originalHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $newSpaced = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/u', ' ', $polishedHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        $origPairs = $this->factVerifier->extractNumberUnitPairs($origSpaced);
        $newPairs = $this->factVerifier->extractNumberUnitPairs($newSpaced);
        $addedPairs = array_values(array_diff($newPairs, $origPairs));

        if (! empty($addedPairs)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'introduced_unverified_numbers: '.implode(', ', $addedPairs),
                'edits_summary' => [],
            ];
        }

        // 5. KIỂM TRA CẤU TRÚC BẢNG & TOÀN VẸN NGỮ NGHĨA SAU POLISH: hỏng thì GIỮ BẢN CŨ
        $coherence = app(ContentCoherenceValidator::class)->analyze($polishedHtml);
        if (! $coherence['passed']) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'coherence_failed_after_polish: '.implode(' | ', array_slice($coherence['issues'], 0, 2)),
                'edits_summary' => [],
            ];
        }

        $editsSummary = array_values(array_filter(array_map('strval', (array) ($parsed['edits_summary'] ?? []))));

        return [
            'valid' => true,
            'status' => 'polished',
            'html' => $polishedHtml,
            'reason' => null,
            'edits_summary' => $editsSummary,
        ];
    }
}
