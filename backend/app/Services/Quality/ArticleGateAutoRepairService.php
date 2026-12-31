<?php

namespace App\Services\Quality;

use App\DTOs\AIRequestDTO;
use App\Enums\AgentType;
use App\Models\Article;
use App\Models\ArticleFact;
use App\Models\BrandKnowledgeBase;
use App\Services\AI\AIProviderService;
use App\Services\AI\JsonResponseParser;
use App\Services\Article\ArticleContentFormatter;
use App\Services\Article\ArticleMutationService;
use App\Services\Cost\ArticleCostGuardService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tự động sửa các câu/mục bị PublishContentGateService chặn (tối đa 2 vòng),
 * dựa duy nhất vào `article_facts` đã xác minh và dữ liệu doanh nghiệp đã xác minh,
 * sau đó chạy lại toàn bộ gate. TUYỆT ĐỐI KHÔNG nới bất kỳ gate nào.
 */
class ArticleGateAutoRepairService
{
    public const MAX_REPAIR_ROUNDS = 2;

    /**
     * Danh sách các gate có thể tự động viết lại / dọn sạch câu vi phạm.
     * Lưu ý: `medical_reviewer_required` là duyệt của con người -> KHÔNG bao giờ tự vượt qua.
     *
     * @var array<int, string>
     */
    protected const AUTO_REPAIRABLE_GATES = [
        'no_internal_markers',
        'article_facts_grounded',
        'legal_facts_official_and_in_force',
        'no_unsourced_frequency_claims',
        'unverified_claims_blocked',
        'timeline_consistency_checked',
        'no_duplicate_images',
        'cta_topic_aligned',
        'price_promise_verified',
        'no_redundant_repetition',
        'internal_links_published_only',
    ];

    public function __construct(
        protected ?PublishContentGateService $gateService = null,
        protected ?ArticleFactVerificationService $factVerifier = null,
        protected ?ArticleMutationService $mutationService = null,
        protected ?ArticleCostGuardService $costGuard = null,
        protected ?ArticleContentFormatter $formatter = null
    ) {
        $this->gateService = $this->gateService ?? app(PublishContentGateService::class);
        $this->factVerifier = $this->factVerifier ?? app(ArticleFactVerificationService::class);
        $this->mutationService = $this->mutationService ?? app(ArticleMutationService::class);
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
        $this->formatter = $this->formatter ?? app(ArticleContentFormatter::class);
    }

    /**
     * Chạy vòng lặp tự sửa tối đa 2 vòng rồi chạy lại toàn bộ gate.
     *
     * @return array{
     *     rounds_run: int,
     *     initial_failed_gates: array<int, string>,
     *     final_failed_gates: array<int, string>,
     *     auto_repairable_passed: bool,
     *     gate_result: array<string, mixed>
     * }
     */
    public function repair(
        Article $article,
        ?BrandKnowledgeBase $brand = null,
        bool $allowAiRewrite = true
    ): array {
        $current = $article->fresh(['keyword', 'website', 'brandKnowledge']) ?? $article;
        $brand = $brand ?? $this->resolveBrand($current);

        // Trước tiên bảo đảm luôn có mục "Nguồn tham khảo" sạch từ article_facts đã xác minh (loại Facebook/YouTube)
        $withRefs = $this->factVerifier->appendOrRefreshReferenceSection((string) $current->content, $current);
        if ($withRefs !== (string) $current->content) {
            $current = $this->saveRepairedContent($current, $withRefs);
        }

        $initialGate = $this->gateService->evaluate($current, requireSystemApproval: false);
        $initialFailed = $this->extractFailedGateKeys($initialGate);
        $repairableFailures = $this->extractRepairableChecks($initialGate);

        if (empty($repairableFailures)) {
            $this->recordRepairSummary($current, 0, $initialFailed, $initialFailed, true);

            return [
                'rounds_run' => 0,
                'initial_failed_gates' => $initialFailed,
                'final_failed_gates' => $initialFailed,
                'auto_repairable_passed' => true,
                'gate_result' => $initialGate,
            ];
        }

        $roundsRun = 0;
        $latestGate = $initialGate;
        $rewriteRejectedReason = null;

        for ($round = 1; $round <= self::MAX_REPAIR_ROUNDS; $round++) {
            $repairableFailures = $this->extractRepairableChecks($latestGate);
            if (empty($repairableFailures)) {
                break;
            }

            $roundsRun = $round;
            $html = (string) $current->content;
            $updatedHtml = $html;

            // 1. Vòng 1 ưu tiên AI viết lại có mục tiêu từ article_facts (nếu cho phép và còn ngân sách)
            // Đầu ra bắt buộc theo JSON schema và qua kiểm tra hợp lệ; sai thì GIỮ BẢN CŨ và đánh dấu chặn đăng.
            if ($round === 1 && $allowAiRewrite && ! $this->costGuard->isOverBudget($current)) {
                $aiOutcome = $this->attemptAiTargetedRewrite($current, $brand, $repairableFailures, $round);
                if ($aiOutcome['valid'] && $aiOutcome['status'] === 'repaired' && is_string($aiOutcome['html'])) {
                    $updatedHtml = $this->formatter->normalize($aiOutcome['html'], $current->title);
                } elseif (! $aiOutcome['valid'] && $aiOutcome['reason'] !== null) {
                    $rewriteRejectedReason = $aiOutcome['reason'];
                    Log::warning('[ArticleGateAutoRepair] Rejected invalid AI rewrite output, keeping original content', [
                        'article_id' => $current->id,
                        'round' => $round,
                        'reason' => $rewriteRejectedReason,
                    ]);
                }
            }

            // 2. Luôn chạy bước làm sạch deterministic theo đúng danh sách lỗi gate (cả khi AI tắt/hết ngân sách hoặc vòng 2 xử lý triệt để câu còn sót)
            $updatedHtml = $this->applyDeterministicRepairs($updatedHtml, $current, $repairableFailures);

            // 3. Khử lặp ảnh và làm mới mục Nguồn tham khảo sạch
            $updatedHtml = ArticleMutationService::deduplicateImagesInHtml($updatedHtml);
            $updatedHtml = $this->factVerifier->appendOrRefreshReferenceSection($updatedHtml, $current);

            if ($updatedHtml !== $html) {
                $current = $this->saveRepairedContent($current, $updatedHtml);
            }

            // 4. Lưu trạng thái nếu AI rewrite trả về sai schema để Publish Gate chặn đăng ngay
            if ($rewriteRejectedReason !== null) {
                $this->recordRewriteRejection($current, $rewriteRejectedReason);
                $current = $current->fresh(['keyword', 'website', 'brandKnowledge']) ?? $current;
            }

            // 5. Chạy lại đối chiếu article_facts + TOÀN BỘ gate (KHÔNG nới gate)
            $this->factVerifier->verifyArticleGroundedAgainstFacts($current, $brand);
            $current = $current->fresh(['keyword', 'website', 'brandKnowledge']) ?? $current;
            $latestGate = $this->gateService->evaluate($current, requireSystemApproval: false);

            if (empty($this->extractRepairableChecks($latestGate))) {
                break;
            }
        }

        $finalFailed = $this->extractFailedGateKeys($latestGate);
        $autoRepairablePassed = empty($this->extractRepairableChecks($latestGate)) && $rewriteRejectedReason === null;

        $this->recordRepairSummary($current, $roundsRun, $initialFailed, $finalFailed, $autoRepairablePassed, $rewriteRejectedReason);

        return [
            'rounds_run' => $roundsRun,
            'initial_failed_gates' => $initialFailed,
            'final_failed_gates' => $finalFailed,
            'auto_repairable_passed' => $autoRepairablePassed,
            'rewrite_rejected_reason' => $rewriteRejectedReason,
            'gate_result' => $latestGate,
        ];
    }

    /**
     * Gọi AI viết lại CHỈ những câu/mục bị gate chặn dựa trên article_facts đã xác minh.
     * BẮT BUỘC trả về JSON đúng schema; kiểm tra chặt trước khi chấp nhận, sai thì giữ bản cũ và chặn đăng.
     *
     * @param  array<string, array<string, mixed>>  $repairableFailures
     * @return array{valid: bool, status: string, html: ?string, reason: ?string}
     */
    protected function attemptAiTargetedRewrite(
        Article $article,
        ?BrandKnowledgeBase $brand,
        array $repairableFailures,
        int $round
    ): array {
        if (! app()->bound(AIProviderService::class)) {
            return ['valid' => true, 'status' => 'skipped', 'html' => null, 'reason' => null];
        }

        $factsBlock = $this->factVerifier->buildVerifiedFactsPromptBlock($article, $brand);
        $issuesLines = [];
        foreach ($repairableFailures as $key => $check) {
            $issuesLines[] = "- [{$key}] ".($check['message'] ?? '');
            foreach ((array) ($check['details'] ?? []) as $detail) {
                $issuesLines[] = '  * '.(is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE));
            }
        }

        $systemPrompt = <<<'TXT'
Bạn là biên tập viên kiểm chứng sự thật chuẩn SEO. Nhiệm vụ của bạn là SỬA CHỮA HTML bài viết để khắc phục ĐÚNG các lỗi bị Publish Gate chặn dưới đây.
NGUYÊN TẮC BẮT BUỘC:
1. Chỉ dùng số liệu/mốc thời gian xuất hiện trong danh sách `article_facts` đã xác minh hoặc dữ liệu doanh nghiệp đã xác minh. Câu nào chứa số liệu/claim không có căn cứ thì VIẾT LẠI cho khớp đúng 1 fact HOẶC XÓA HẲN câu đó.
2. KHÔNG ghép 2 nguồn khác nhau vào cùng một câu.
3. XÓA mọi câu kinh nghiệm lâm sàng bịa đặt (ví dụ "Trong thực tế lâm sàng, nhiều bệnh nhân...").
4. Sửa tiêu đề/nội dung có mốc thời gian mâu thuẫn để thống nhất hoàn toàn theo `article_facts`.
5. Xóa quảng cáo dịch vụ lạc chủ đề trong phần Kết luận/CTA, chỉ giữ CTA đúng chủ đề bài viết.
6. TUYỆT ĐỐI KHÔNG để lại mã tham chiếu nội bộ ([@Fact1], [Fact #1], [Source #1]), KHÔNG dùng khẳng định tần suất không có nguồn ("nhiều vụ", "nhiều nhất", "phổ biến nhất"), KHÔNG viện dẫn quy định pháp luật đã bãi bỏ (như vốn pháp định 2 tỷ cho dịch vụ bảo vệ), KHÔNG lặp lại cùng một ý giữa các mục H2 và KHÔNG giữ liên kết nội bộ trỏ tới bài viết chưa đăng.
7. Giữ nguyên thẻ HTML, hình ảnh hợp lệ (không lặp lại cùng 1 ảnh), bảng biểu, đầy đủ câu trả lời FAQ và các đoạn đã đạt chuẩn.
8. ĐỊNH DẠNG ĐẦU RA BẮT BUỘC (DUY NHẤT 1 JSON OBJECT, KHÔNG giải thích ngoài JSON, KHÔNG bọc markdown ```):
{
  "status": "repaired" | "unchanged" | "cannot_repair",
  "html": "Toàn bộ HTML bài viết sạch khi status=repaired (TUYỆT ĐỐI KHÔNG chứa lời giải thích, lời chào hay bình luận của AI; để chuỗi rỗng nếu status!=repaired)",
  "changes": ["Mô tả ngắn từng chỗ đã sửa"],
  "reason": "Lý do ngắn gọn nếu status=unchanged hoặc cannot_repair"
}
TXT;

        $originalHtml = (string) $article->content;
        $userPrompt = "Chủ đề bài viết: {$article->title} (Từ khóa: {$article->focus_keyword})\n\n"
            ."=== DANH SÁCH LỖI GATE CẦN SỬA ===\n".implode("\n", $issuesLines)."\n\n"
            .$factsBlock."\n\n"
            ."=== HTML BÀI VIẾT HIỆN TẠI ===\n".$originalHtml;

        try {
            $response = app(AIProviderService::class)->complete(new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                model: '',
                agentType: AgentType::WRITING,
                tenantId: $article->tenant_id,
                maxTokens: 12000,
                temperature: 0.2,
                articleId: $article->id,
                keywordId: $article->keyword_id,
                workspaceId: $article->workspace_id,
            ));

            $costUsd = method_exists($response, 'totalCostUsd') ? (float) $response->totalCostUsd() : 0.0;
            $this->costGuard->recordStepCost(
                articleId: $article->id,
                step: 'gate_auto_repair_round_'.$round,
                tokens: (int) ($response->totalTokens ?? 0),
                costUsd: $costUsd,
                provider: is_object($response->provider ?? null) ? ($response->provider->value ?? null) : null,
                model: isset($response->model) ? (string) $response->model : null
            );

            $raw = trim((string) ($response->content ?? ''));

            return $this->validateAiRewriteResponse($raw, $originalHtml);
        } catch (Throwable $e) {
            Log::warning('[ArticleGateAutoRepair] AI targeted rewrite failed, using deterministic repair', [
                'article_id' => $article->id,
                'round' => $round,
                'error' => $e->getMessage(),
            ]);

            return [
                'valid' => false,
                'status' => 'error',
                'html' => null,
                'reason' => 'AI rewrite gặp lỗi ngoại lệ: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Kiểm tra chặt đầu ra JSON schema và độ toàn vẹn HTML của bước AI tự viết lại.
     * Nếu sai schema, dính văn hội thoại AI, hoặc HTML bị cắt cụt -> từ chối, giữ bản cũ và chặn đăng.
     *
     * @return array{valid: bool, status: string, html: ?string, reason: ?string}
     */
    public function validateAiRewriteResponse(string $rawResponse, string $originalHtml): array
    {
        if (trim($rawResponse) === '') {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'Đầu ra AI tự viết lại rỗng, không đúng JSON schema.',
            ];
        }

        $parsed = app(JsonResponseParser::class)->parse($rawResponse);
        if (! is_array($parsed)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'Đầu ra AI tự viết lại không phải JSON hợp lệ theo schema (có thể là văn hội thoại hoặc bị cắt cụt).',
            ];
        }

        $status = strtolower(trim((string) ($parsed['status'] ?? '')));
        if (! in_array($status, ['repaired', 'unchanged', 'cannot_repair'], true)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'Thiếu hoặc sai trường status trong schema đầu ra AI tự viết lại.',
            ];
        }

        if ($status === 'cannot_repair') {
            $reason = trim((string) ($parsed['reason'] ?? ''));

            return [
                'valid' => false,
                'status' => 'cannot_repair',
                'html' => null,
                'reason' => 'AI báo không thể tự sửa lỗi gate (giữ bản cũ, chặn đăng)'.($reason !== '' ? ': '.$reason : '.'),
            ];
        }

        if ($status === 'unchanged') {
            return [
                'valid' => true,
                'status' => 'unchanged',
                'html' => null,
                'reason' => null,
            ];
        }

        if (! isset($parsed['html']) || ! is_string($parsed['html'])) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'Schema đầu ra AI tự viết lại thiếu trường html dạng chuỗi.',
            ];
        }

        $repairedHtml = trim($parsed['html']);
        $repairedHtml = (string) (preg_replace('/^```(?:html)?\s*|\s*```$/iu', '', $repairedHtml) ?? $repairedHtml);
        $repairedHtml = trim($repairedHtml);

        $repairedPlainLen = mb_strlen(trim(strip_tags($repairedHtml)), 'UTF-8');
        if ($repairedPlainLen < 150) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại quá ngắn hoặc rỗng.',
            ];
        }

        // Chặn tuyệt đối văn hội thoại / lời phản hồi của AI lọt vào trường html
        $conversationalMatches = $this->gateService->detectAiConversationalText($repairedHtml);
        if (! empty($conversationalMatches)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại chứa văn hội thoại của AI: '.implode('; ', array_slice($conversationalMatches, 0, 2)),
            ];
        }

        // Kiểm tra HTML không bị cắt cụt giữa thẻ (vd "<p" hoặc "<td" ở cuối chuỗi)
        if (preg_match('/<[a-zA-Z][^>]*$/u', $repairedHtml)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại bị cắt cụt giữa thẻ HTML.',
            ];
        }

        // Kiểm tra không bị cắt cụt mất > 35% nội dung gốc (chống hit max_tokens)
        $originalWords = $this->formatter->wordCount($originalHtml);
        $repairedWords = $this->formatter->wordCount($repairedHtml);
        if ($originalWords >= 300 && $repairedWords < (int) floor($originalWords * 0.65)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => "HTML đầu ra AI tự viết lại bị thiếu hụt nghiêm trọng ({$repairedWords}/{$originalWords} từ).",
            ];
        }

        // Kiểm tra không làm mất câu trả lời FAQ so với bản gốc
        $faqIssues = $this->gateService->findIncompleteHtmlFaqQuestions($repairedHtml);
        if (! empty($faqIssues)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại có câu hỏi FAQ bị thiếu câu trả lời: '.implode('; ', $faqIssues),
            ];
        }

        return [
            'valid' => true,
            'status' => 'repaired',
            'html' => $repairedHtml,
            'reason' => null,
        ];
    }

    /**
     * Sửa hoặc xóa trực tiếp các câu/mục bị gate chặn bằng code deterministic.
     *
     * @param  array<string, array<string, mixed>>  $repairableFailures
     */
    protected function applyDeterministicRepairs(string $html, Article $article, array $repairableFailures): string
    {
        $updated = ArticleContentFormatter::stripInternalMarkers($html);

        // A. Xóa ảnh bị lặp lại (no_duplicate_images)
        if (isset($repairableFailures['no_duplicate_images'])) {
            $updated = ArticleMutationService::deduplicateImagesInHtml($updated);
        }

        // A2. Gỡ thẻ <a> cho các liên kết nội bộ trỏ bài viết chưa đăng (giữ nguyên anchor text)
        if (isset($repairableFailures['internal_links_published_only'])) {
            $updated = $this->unwrapUnpublishedInternalLinks($updated, (array) ($repairableFailures['internal_links_published_only']['details'] ?? []));
        }

        // A3. Xóa các câu chứa quy định pháp luật đã bãi bỏ / thiếu văn bản còn hiệu lực
        if (isset($repairableFailures['legal_facts_official_and_in_force'])) {
            $updated = $this->stripBlockedClaimsFromHtml($updated, (array) ($repairableFailures['legal_facts_official_and_in_force']['details'] ?? []));
        }

        // A4. Trung hòa hoặc xóa các câu khẳng định tần suất không có nguồn ("nhiều vụ", "nhiều nhất")
        if (isset($repairableFailures['no_unsourced_frequency_claims'])) {
            $updated = $this->neutralizeUnsourcedFrequencyClaims($updated);
        }

        // A5. Loại bỏ đoạn/câu lặp ý giữa các mục H2 (no_redundant_repetition)
        if (isset($repairableFailures['no_redundant_repetition'])) {
            $updated = $this->repairRedundantRepetitionInHtml($updated, (array) ($repairableFailures['no_redundant_repetition']['details'] ?? []));
        }

        // B. Xóa/viết lại các claim chưa xác minh & kinh nghiệm lâm sàng bịa (unverified_claims_blocked)
        if (isset($repairableFailures['unverified_claims_blocked'])) {
            $updated = $this->stripBlockedClaimsFromHtml($updated, (array) ($repairableFailures['unverified_claims_blocked']['details'] ?? []));
        }

        // C. Sửa câu/mục có mốc thời gian mâu thuẫn (timeline_consistency_checked)
        if (isset($repairableFailures['timeline_consistency_checked'])) {
            $updated = $this->repairTimelineConflictsInHtml($updated, (array) ($repairableFailures['timeline_consistency_checked']['details'] ?? []));
        }

        // D. Xóa hoặc thay thế các câu số liệu chưa có căn cứ trong article_facts (article_facts_grounded)
        if (isset($repairableFailures['article_facts_grounded'])) {
            $verifiedFacts = ArticleFact::query()
                ->where('article_id', $article->id)
                ->where('verification_status', ArticleFact::STATUS_VERIFIED)
                ->orderBy('id')
                ->get();
            $updated = $this->repairUngroundedSentencesInHtml(
                $updated,
                (array) ($repairableFailures['article_facts_grounded']['details'] ?? []),
                $verifiedFacts
            );
        }

        // E. Sửa CTA lạc chủ đề trong phần Kết luận (cta_topic_aligned)
        if (isset($repairableFailures['cta_topic_aligned'])) {
            $updated = $this->repairOffTopicCtaInHtml($updated, $article);
        }

        // Dọn sạch thẻ rỗng sau khi xóa câu
        $updated = (string) preg_replace('/<(p|li|h3)\b[^>]*>\s*(?:&nbsp;|\.)*\s*<\/\1>/iu', '', $updated);
        $updated = (string) preg_replace('/<tr>\s*(?:<td[^>]*>\s*<\/td>\s*)+<\/tr>/iu', '', $updated);

        return trim($updated);
    }

    /**
     * Xóa các câu chứa claim bị gate chặn (ví dụ kinh nghiệm lâm sàng bịa, chuẩn Châu Âu, tu nghiệp...).
     *
     * @param  array<int, string>  $violationMessages
     */
    protected function stripBlockedClaimsFromHtml(string $html, array $violationMessages): string
    {
        $quotedNeedles = [];
        foreach ($violationMessages as $msg) {
            if (preg_match('/"([^"]{6,})"/u', $msg, $m)) {
                $quotedNeedles[] = trim($m[1]);
            }
        }

        // Xóa hẳn dòng bảng <tr> nếu cả dòng chứa quy định/claim bị chặn (vd dòng bảng vốn pháp định 2 tỷ đã bãi bỏ)
        $updated = preg_replace_callback('/<tr\b[^>]*>[\s\S]*?<\/tr>/iu', static function (array $m) use ($quotedNeedles): string {
            if (stripos($m[0], '<th') !== false) {
                return $m[0];
            }
            $rowPlain = trim(html_entity_decode((string) preg_replace('/<[^>]+>/u', ' ', $m[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $rowPlain = trim((string) preg_replace('/\s+/u', ' ', $rowPlain));
            if ($rowPlain === '') {
                return $m[0];
            }
            foreach ($quotedNeedles as $needle) {
                $cleanNeedle = rtrim(trim($needle), '.');
                $shortNeedle = mb_substr($cleanNeedle, 0, 45, 'UTF-8');
                if ($shortNeedle !== '' && mb_stripos($rowPlain, $shortNeedle, 0, 'UTF-8') !== false) {
                    return '';
                }
            }

            return $m[0];
        }, $html) ?? $html;

        // Bổ sung nhận diện câu kinh nghiệm lâm sàng bịa
        $updated = preg_replace_callback('/<(p|li)\b([^>]*)>([\s\S]*?)<\/\1>/iu', function (array $m) use ($quotedNeedles): string {
            $tag = $m[1];
            $attrs = $m[2];
            $inner = $m[3];
            $plain = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plain === '') {
                return $m[0];
            }

            $sentences = preg_split('/(?<=[\.\!\?])\s+/u', $inner) ?: [$inner];
            $kept = [];
            foreach ($sentences as $sent) {
                $sentPlain = trim(html_entity_decode(strip_tags($sent), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $shouldDrop = false;

                if (preg_match('/(?:trong|qua|từ|theo)\s+thực\s+tế\s+(?:lâm\s+sàng|điều\s+trị)|(?:tôi|chúng\s+tôi)\s+(?:từng|đã)\s+(?:gặp|tiếp\s+nhận)\s+nhiều\s+bệnh\s+nhân/iu', $sentPlain)) {
                    $shouldDrop = true;
                }

                if (! $shouldDrop) {
                    foreach ($quotedNeedles as $needle) {
                        $shortNeedle = mb_substr($needle, 0, 50, 'UTF-8');
                        if ($shortNeedle !== '' && mb_stripos($sentPlain, $shortNeedle, 0, 'UTF-8') !== false) {
                            $shouldDrop = true;
                            break;
                        }
                    }
                }

                if (! $shouldDrop && trim($sentPlain) !== '') {
                    $kept[] = $sent;
                }
            }

            if (empty($kept)) {
                return '';
            }

            return "<{$tag}{$attrs}>".implode(' ', $kept)."</{$tag}>";
        }, $updated) ?? $updated;

        return $updated;
    }

    /**
     * Gỡ thẻ <a href="..."> cho các liên kết nội bộ trỏ bài chưa đăng, giữ lại anchor text sạch.
     *
     * @param  array<int, string>  $violationDetails
     */
    protected function unwrapUnpublishedInternalLinks(string $html, array $violationDetails): string
    {
        $badUrls = [];
        foreach ($violationDetails as $detail) {
            if (preg_match('/:\s*((?:https?:\/\/|\/)\S+)$/iu', trim($detail), $m)) {
                $badUrls[] = rtrim(strtolower(trim($m[1])), '/');
            }
        }
        if (empty($badUrls)) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/<a\b[^>]*\bhref\s*=\s*(["\'])([^"\']+)\1[^>]*>([\s\S]*?)<\/a>/iu',
            static function (array $m) use ($badUrls): string {
                $href = rtrim(strtolower(trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'))), '/');
                if (in_array($href, $badUrls, true)) {
                    return $m[3];
                }

                return $m[0];
            },
            $html
        );
    }

    /**
     * Trung hòa các cụm khẳng định tần suất không có nguồn ("nhiều vụ", "nhiều nhất", "phổ biến nhất") sang diễn đạt thận trọng có căn cứ.
     */
    protected function neutralizeUnsourcedFrequencyClaims(string $html): string
    {
        $replacements = [
            '/(?<![\p{L}\p{N}])(?:rất\s+)?nhiều\s+vụ(?![\p{L}\p{N}])/iu' => 'một số sự cố',
            '/(?<![\p{L}\p{N}])(?:hàng\s+loạt|hàng\s+trăm|hàng\s+nghìn|hàng\s+ngàn)\s+vụ(?![\p{L}\p{N}])/iu' => 'những sự cố đáng lưu ý',
            '/(?<![\p{L}\p{N}])(?:đa\s+số|phần\s+lớn(?:\s+các)?)\s+vụ(?![\p{L}\p{N}])/iu' => 'không ít trường hợp',
            '/(?<![\p{L}\p{N}])lặp\s+lại\s+nhiều\s+nhất(?![\p{L}\p{N}])/iu' => 'thường được các ban quản lý lưu ý',
            '/(?<![\p{L}\p{N}])(xảy\s+ra|gặp|mắc\s+phải|phát\s+sinh|thường\s+gặp)\s+nhiều\s+nhất(?![\p{L}\p{N}])/iu' => '$1 đáng lưu ý',
            '/(?<![\p{L}\p{N}])(nguyên\s+nhân|lý\s+do|sai\s+lầm|lỗ\s+hổng|tình\s+huống|sự\s+cố)\s+(?:phổ\s+biến|thường\s+gặp|xảy\s+ra)\s+nhất(?![\p{L}\p{N}])/iu' => '$1 thường gặp trong vận hành',
            '/(?<![\p{L}\p{N}])chiếm\s+(?:đa\s+số|tỷ\s+lệ\s+cao\s+nhất|tỷ\s+lệ\s+lớn\s+nhất)(?![\p{L}\p{N}])/iu' => 'xuất hiện thường xuyên trong quá trình rà soát',
        ];

        $parts = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts)) {
            return $html;
        }

        foreach ($parts as &$part) {
            if ($part === '' || str_starts_with($part, '<')) {
                continue;
            }
            foreach ($replacements as $pattern => $replacement) {
                $part = (string) preg_replace($pattern, $replacement, $part);
            }
        }
        unset($part);

        return implode('', $parts);
    }

    /**
     * Xóa các câu lặp ý xuất hiện ở mục H2 phía sau (dựa trên details từ gate `no_redundant_repetition`).
     *
     * @param  array<int, string>  $violationDetails
     */
    protected function repairRedundantRepetitionInHtml(string $html, array $violationDetails): string
    {
        $needles = [];
        foreach ($violationDetails as $detail) {
            if (preg_match('/:\s*"([^"]{15,})"\s*$/u', trim($detail), $m)) {
                $needles[] = trim($m[1]);
            }
        }
        if (empty($needles)) {
            return $html;
        }

        return (string) preg_replace_callback('/<(p|li)\b([^>]*)>([\s\S]*?)<\/\1>/iu', static function (array $m) use ($needles): string {
            $tag = $m[1];
            $attrs = $m[2];
            $inner = $m[3];
            $sentences = preg_split('/(?<=[\.\!\?])\s+/u', $inner) ?: [$inner];
            $kept = [];

            foreach ($sentences as $sent) {
                $plain = trim(html_entity_decode(strip_tags($sent), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $isDup = false;
                foreach ($needles as $needle) {
                    $prefix = mb_substr($needle, 0, 55, 'UTF-8');
                    if ($prefix !== '' && mb_stripos($plain, $prefix, 0, 'UTF-8') !== false) {
                        $isDup = true;
                        break;
                    }
                }
                if (! $isDup && $plain !== '') {
                    $kept[] = $sent;
                }
            }

            if (empty($kept)) {
                return '';
            }

            return "<{$tag}{$attrs}>".implode(' ', $kept)."</{$tag}>";
        }, $html);
    }

    /**
     * Sửa mâu thuẫn tiêu đề giai đoạn (vd "Giai đoạn từ ngày thứ 3 đến ngày thứ 10" chứa "Sau 24 giờ") hoặc xóa câu mâu thuẫn.
     *
     * @param  array<int, string>  $conflicts
     */
    protected function repairTimelineConflictsInHtml(string $html, array $conflicts): string
    {
        $updated = $html;

        foreach ($conflicts as $conflict) {
            // Nếu là mâu thuẫn giữa tiêu đề mục H3 (vd "Giai đoạn từ ngày thứ 3 đến ngày thứ 10: ...") và câu bên trong -> đổi tiêu đề thành mô tả không gán mốc mâu thuẫn
            if (preg_match('/tiêu đề mục "([^"]+)"/u', $conflict, $m)) {
                $badHeading = $m[1];
                $cleanedHeading = trim((string) preg_replace(
                    '/(?:giai\s+đoạn\s+)?(?:từ|sau)\s+ngày(?:\s+thứ)?\s*\d+(?:\s*(?:đến|tới|\-|–)\s*(?:ngày(?:\s+thứ)?\s*)?\d+)?\s*:?\s*/iu',
                    '',
                    $badHeading
                ));
                if ($cleanedHeading === '') {
                    $cleanedHeading = 'Vệ sinh răng miệng sau 24 giờ và các ngày tiếp theo';
                } else {
                    $cleanedHeading = mb_strtoupper(mb_substr($cleanedHeading, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($cleanedHeading, 1, null, 'UTF-8');
                }

                $updated = str_replace($badHeading, $cleanedHeading, $updated);
            }
        }

        return $updated;
    }

    /**
     * Với mỗi câu định lượng bị gate `article_facts_grounded` chặn:
     * - Nếu có 1 article_fact duy nhất tương đồng (cùng chủ đề & 1 nguồn, không ghép 2 nguồn) -> viết lại theo đúng fact đó kèm nguồn.
     * - Nếu không có nguồn nào chống lưng -> XÓA câu đó (không bịa).
     *
     * @param  array<int, string>  $ungroundedSentences
     * @param  \Illuminate\Support\Collection<int, ArticleFact>  $verifiedFacts
     */
    protected function repairUngroundedSentencesInHtml(string $html, array $ungroundedSentences, $verifiedFacts): string
    {
        if (empty($ungroundedSentences)) {
            return $html;
        }

        $authority = app(SourceAuthorityPolicyService::class);
        $cleanFacts = $verifiedFacts
            ->filter(fn (ArticleFact $f) => $f->source_origin === ArticleFact::ORIGIN_BRAND_VERIFIED || ! $authority->isExcludedDomain((string) $f->source_url))
            ->sortBy(fn (ArticleFact $f) => $f->source_origin === ArticleFact::ORIGIN_BRAND_VERIFIED ? 0 : $authority->authorityTier((string) $f->source_url))
            ->values();

        // Chuẩn hóa danh sách câu bị chặn (bỏ dấu chấm dư ở cuối)
        $blockedPrefixes = [];
        foreach ($ungroundedSentences as $s) {
            $clean = trim(rtrim(trim($s), '.'));
            if (mb_strlen($clean, 'UTF-8') >= 12) {
                $blockedPrefixes[] = $clean;
            }
        }

        // 1. Xử lý tiêu đề H3 bị chặn vì chứa mốc chưa có nguồn (vd "Giai đoạn 2 ngày đầu: ...")
        $updated = preg_replace_callback('/<(h3)\b([^>]*)>([\s\S]*?)<\/\1>/iu', function (array $m) use ($blockedPrefixes): string {
            $plain = trim(rtrim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '.'));
            foreach ($blockedPrefixes as $blocked) {
                if ($plain === $blocked || mb_stripos($blocked, $plain, 0, 'UTF-8') !== false || mb_stripos($plain, $blocked, 0, 'UTF-8') !== false) {
                    $neutral = trim((string) preg_replace('/\b\d+(?:\s*(?:\-|–|đến)\s*\d+)?\s*(?:phút|giờ|h|ngày|tuần|tháng|năm)\s*(?:đầu)?\b/iu', '', $plain));
                    $neutral = trim((string) preg_replace('/^giai\s+đoạn\s*:?\s*/iu', '', $neutral), " \t\n\r\0\x0B:-");
                    if ($neutral === '' || mb_strlen($neutral, 'UTF-8') < 6) {
                        $neutral = 'Chăm sóc răng miệng giai đoạn đầu';
                    }

                    return '<h3'.$m[2].'>'.e(mb_strtoupper(mb_substr($neutral, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($neutral, 1, null, 'UTF-8')).'</h3>';
                }
            }

            return $m[0];
        }, $html) ?? $html;

        // 2. Xử lý từng câu trong <p>, <li>, <td>
        $updated = preg_replace_callback('/<(p|li|td)\b([^>]*)>([\s\S]*?)<\/\1>/iu', function (array $m) use ($blockedPrefixes, $cleanFacts, $authority): string {
            $tag = $m[1];
            $attrs = $m[2];
            $inner = $m[3];

            if ($tag === 'td') {
                $tdPlain = trim(rtrim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '.'));
                foreach ($blockedPrefixes as $blocked) {
                    if ($tdPlain !== '' && ($tdPlain === $blocked || mb_stripos($blocked, $tdPlain, 0, 'UTF-8') !== false)) {
                        $replacement = $this->findBestSingleFactRewrite($tdPlain, $cleanFacts, $authority, concise: true);

                        return $replacement !== null ? "<td{$attrs}>".e($replacement).'</td>' : "<td{$attrs}>Theo hướng dẫn của bác sĩ</td>";
                    }
                }

                return $m[0];
            }

            $sentences = preg_split('/(?<=[\.\!\?])\s+/u', $inner) ?: [$inner];
            $kept = [];

            foreach ($sentences as $sent) {
                $sentPlain = trim(rtrim(html_entity_decode(strip_tags($sent), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '.'));
                if ($sentPlain === '') {
                    continue;
                }

                $isBlocked = false;
                foreach ($blockedPrefixes as $blocked) {
                    $cmpA = mb_strtolower((string) preg_replace('/\s+/u', ' ', $sentPlain), 'UTF-8');
                    $cmpB = mb_strtolower((string) preg_replace('/\s+/u', ' ', $blocked), 'UTF-8');
                    if (
                        $cmpA === $cmpB
                        || str_contains($cmpA, mb_substr($cmpB, 0, min(45, mb_strlen($cmpB, 'UTF-8')), 'UTF-8'))
                        || str_contains($cmpB, mb_substr($cmpA, 0, min(45, mb_strlen($cmpA, 'UTF-8')), 'UTF-8'))
                    ) {
                        $isBlocked = true;
                        break;
                    }
                }

                if (! $isBlocked) {
                    $kept[] = $sent;

                    continue;
                }

                // Tìm 1 fact duy nhất (ưu tiên Tier 1) khớp chủ đề câu bị chặn để viết lại (không ghép 2 nguồn)
                $rewritten = $this->findBestSingleFactRewrite($sentPlain, $cleanFacts, $authority, concise: false);
                if ($rewritten !== null) {
                    $kept[] = e($rewritten);
                }
                // Nếu không có fact nào chống lưng -> XÓA hẳn câu đó
            }

            if (empty($kept)) {
                return '';
            }

            return "<{$tag}{$attrs}>".implode(' ', $kept)."</{$tag}>";
        }, $updated) ?? $updated;

        return $updated;
    }

    /**
     * Tìm đúng 1 article_fact phù hợp nhất để thay thế câu bị chặn (tuyệt đối không gộp 2 nguồn).
     *
     * @param  \Illuminate\Support\Collection<int, ArticleFact>  $facts
     */
    protected function findBestSingleFactRewrite(
        string $sentence,
        $facts,
        SourceAuthorityPolicyService $authority,
        bool $concise = false
    ): ?string {
        $sentTokens = $this->tokenize($sentence);
        if (empty($sentTokens)) {
            return null;
        }

        $bestFact = null;
        $bestScore = 0.0;

        foreach ($facts as $fact) {
            $factTokens = $this->tokenize((string) $fact->quote_text);
            if (empty($factTokens)) {
                continue;
            }
            $shared = count(array_intersect($sentTokens, $factTokens));
            $score = $shared / max(1, min(count($sentTokens), count($factTokens)));
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestFact = $fact;
            }
        }

        if (! $bestFact || $bestScore < 0.35) {
            return null;
        }

        $quote = trim((string) $bestFact->quote_text);
        $quote = ltrim($quote, "•–-* \t");
        $quote = rtrim($quote, '.: ');

        if ($concise) {
            return $quote;
        }

        $sourceName = trim((string) ($bestFact->source_title ?: $authority->extractDomain((string) $bestFact->source_url)));
        $domain = $authority->extractDomain((string) $bestFact->source_url);
        $citation = $domain !== '' ? " (Nguồn: {$domain})" : ($sourceName !== '' ? " (Nguồn: {$sourceName})" : '');

        return $quote.$citation.'.';
    }

    /**
     * Sửa phần Kết luận/CTA đang quảng cáo dịch vụ lạc chủ đề thành CTA đúng chủ đề bài viết.
     */
    protected function repairOffTopicCtaInHtml(string $html, Article $article): string
    {
        $brandName = trim((string) ($article->brandKnowledge?->brand_name ?: $article->website?->name ?: 'phòng khám chuyên khoa'));
        $topic = trim((string) ($article->focus_keyword ?: $article->title));

        $cleanCtaParagraph = '<p>Nếu gặp dấu hiệu bất thường trong quá trình hồi phục hoặc cần hướng dẫn trực tiếp về '
            .e($topic)
            .', bạn nên đặt lịch tái khám và tư vấn cùng bác sĩ chuyên khoa tại '
            .e($brandName)
            .' để được kiểm tra phù hợp với tình trạng cụ thể.</p>';

        return (string) preg_replace_callback(
            '/(<h2[^>]*>[^<]*(?:kết\s+luận|tổng\s+kết|liên\s+hệ|đặt\s+lịch)[^<]*<\/h2>)([\s\S]*?)(?=<h2\b|<blockquote\b|$)/iu',
            static function (array $m) use ($cleanCtaParagraph): string {
                $heading = $m[1];
                $body = $m[2];

                // Xóa riêng đoạn <p> chứa quảng cáo dịch vụ lạc chủ đề (bọc răng sứ, Veneer, Invisalign, niềng răng, Implant)
                $cleanedBody = (string) preg_replace_callback('/<p\b[^>]*>[\s\S]*?<\/p>/iu', static function (array $pm): string {
                    $pPlain = mb_strtolower(strip_tags($pm[0]), 'UTF-8');
                    if (preg_match('/bọc\s+răng\s+sứ|dán\s+sứ|veneer|invisalign|niềng\s+răng|cấy\s+ghép\s+implant|tẩy\s+trắng\s+răng/u', $pPlain)) {
                        return '';
                    }

                    return $pm[0];
                }, $body);

                return $heading.$cleanedBody."\n".$cleanCtaParagraph."\n";
            },
            $html
        );
    }

    /**
     * @param  array<string, mixed>  $gateResult
     * @return array<int, string>
     */
    protected function extractFailedGateKeys(array $gateResult): array
    {
        $failed = [];
        foreach ((array) ($gateResult['checks'] ?? []) as $check) {
            if (! ($check['passed'] ?? true)) {
                $failed[] = (string) ($check['key'] ?? 'unknown');
            }
        }

        return $failed;
    }

    /**
     * @param  array<string, mixed>  $gateResult
     * @return array<string, array<string, mixed>>
     */
    protected function extractRepairableChecks(array $gateResult): array
    {
        $repairable = [];
        foreach ((array) ($gateResult['checks'] ?? []) as $check) {
            $key = (string) ($check['key'] ?? '');
            if (! ($check['passed'] ?? true) && in_array($key, self::AUTO_REPAIRABLE_GATES, true)) {
                $repairable[$key] = $check;
            }
        }

        return $repairable;
    }

    protected function saveRepairedContent(Article $article, string $newHtml): Article
    {
        $wordCount = $this->formatter->wordCount($newHtml);
        $updated = $this->mutationService->mutate($article->id, function (Article $locked) use ($newHtml, $wordCount) {
            $locked->content = $newHtml;
            if ($wordCount > 0) {
                $locked->word_count = $wordCount;
            }
            $locked->save();

            return $locked->fresh(['keyword', 'website', 'brandKnowledge']);
        });

        return $updated ?? $article->fresh(['keyword', 'website', 'brandKnowledge']) ?? $article;
    }

    protected function recordRewriteRejection(Article $article, string $reason): void
    {
        $this->mutationService->mutate($article->id, function (Article $locked) use ($reason) {
            $status = (array) ($locked->pipeline_status ?? []);
            $repair = (array) ($status['gate_auto_repair'] ?? []);
            $repair['rewrite_output_invalid'] = true;
            $repair['rewrite_rejected_reason'] = $reason;
            $repair['rewrite_rejected_at'] = now()->toIso8601String();
            $status['gate_auto_repair'] = $repair;
            $locked->forceFill(['pipeline_status' => $status])->save();
        });
    }

    /**
     * @param  array<int, string>  $initialFailed
     * @param  array<int, string>  $finalFailed
     */
    protected function recordRepairSummary(
        Article $article,
        int $roundsRun,
        array $initialFailed,
        array $finalFailed,
        bool $autoRepairablePassed,
        ?string $rewriteRejectedReason = null
    ): void {
        $this->mutationService->mutate($article->id, function (Article $locked) use ($roundsRun, $initialFailed, $finalFailed, $autoRepairablePassed, $rewriteRejectedReason) {
            $status = (array) ($locked->pipeline_status ?? []);
            $status['gate_auto_repair'] = [
                'rounds_run' => $roundsRun,
                'max_rounds' => self::MAX_REPAIR_ROUNDS,
                'initial_failed_gates' => $initialFailed,
                'final_failed_gates' => $finalFailed,
                'auto_repairable_passed' => $autoRepairablePassed,
                'rewrite_output_invalid' => $rewriteRejectedReason !== null,
                'rewrite_rejected_reason' => $rewriteRejectedReason,
                'repaired_at' => now()->toIso8601String(),
            ];
            $locked->forceFill(['pipeline_status' => $status])->save();
        });
    }

    protected function resolveBrand(Article $article): ?BrandKnowledgeBase
    {
        if ($article->brandKnowledge) {
            return $article->brandKnowledge;
        }
        if ($article->website_id) {
            return BrandKnowledgeBase::query()
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    protected function tokenize(string $text): array
    {
        $cleaned = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text, 'UTF-8'));
        $words = preg_split('/\s+/u', trim((string) $cleaned), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = ['là', 'của', 'và', 'các', 'cho', 'trong', 'với', 'được', 'có', 'từ', 'tại', 'theo', 'về', 'khi', 'để', 'bạn', 'nên', 'cần', 'thì', 'một', 'những', 'này', 'đó', 'sau'];

        return array_values(array_unique(array_filter(
            $words,
            static fn (string $w): bool => mb_strlen($w, 'UTF-8') >= 2 && ! in_array($w, $stop, true)
        )));
    }
}
