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
 * Tự động sửa các mục bị PublishContentGateService chặn (tối đa 2 vòng) — 100% ĐA NGÀNH:
 * 1. KHÔNG dùng câu/chữ chèn sẵn cứng theo ngành (không bao giờ chèn "Theo hướng dẫn của bác sĩ", "Chăm sóc răng miệng"...).
 * 2. KHÔNG sửa câu bịa bằng cách đổi từ cơ học ("nhiều vụ" -> "một số sự cố").
 * 3. Ưu tiên viết lại CẢ MỤC mạch lạc theo `article_facts` đã xác minh; mục không còn dữ kiện thì BỎ CẢ TIÊU ĐỀ.
 * 4. Sau khi sửa BẮT BUỘC chạy `ContentCoherenceValidator` (đủ số thứ tự danh sách, bảng không có ô vô nghĩa, không có câu trỏ tới ý đã xóa, không có tiêu đề rỗng).
 *    Không đạt thì GIỮ BẢN CŨ và CHẶN ĐĂNG — TUYỆT ĐỐI không nới gate và không lưu bản sửa cụt nghĩa.
 */
class ArticleGateAutoRepairService
{
    public const MAX_REPAIR_ROUNDS = 2;

    /**
     * Danh sách các gate có thể tự động sửa (viết lại cả mục hoặc làm sạch cấu trúc an toàn).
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
        'brand_policy_properly_attributed',
        'content_coherence_integrity',
        'word_count_within_target',
        'internal_links_published_only',
    ];

    public function __construct(
        protected ?PublishContentGateService $gateService = null,
        protected ?ArticleFactVerificationService $factVerifier = null,
        protected ?ArticleMutationService $mutationService = null,
        protected ?ArticleCostGuardService $costGuard = null,
        protected ?ArticleContentFormatter $formatter = null,
        protected ?ContentCoherenceValidator $coherenceValidator = null
    ) {
        $this->gateService = $this->gateService ?? app(PublishContentGateService::class);
        $this->factVerifier = $this->factVerifier ?? app(ArticleFactVerificationService::class);
        $this->mutationService = $this->mutationService ?? app(ArticleMutationService::class);
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
        $this->formatter = $this->formatter ?? app(ArticleContentFormatter::class);
        $this->coherenceValidator = $this->coherenceValidator ?? app(ContentCoherenceValidator::class);
    }

    /**
     * Chạy vòng lặp tự sửa tối đa 2 vòng rồi kiểm tra toàn vẹn ngữ nghĩa + chạy lại toàn bộ gate.
     *
     * @return array{
     *     rounds_run: int,
     *     initial_failed_gates: array<int, string>,
     *     final_failed_gates: array<int, string>,
     *     auto_repairable_passed: bool,
     *     rewrite_rejected_reason?: ?string,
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
        $industryKey = $this->resolveIndustryKey($current, $brand);

        // Bảo đảm mục "Nguồn tham khảo" sạch từ article_facts đã xác minh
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
                'rewrite_rejected_reason' => null,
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
            $aiAppliedThisRound = false;

            // 1. Fast-path cắt gọn từng mục (tiết kiệm 85% token & 4x tốc độ) khi lỗi DUY NHẤT là vượt trần độ dài `word_count_within_target`
            if ($allowAiRewrite
                && count($repairableFailures) === 1
                && isset($repairableFailures['word_count_within_target'])
                && ! $this->costGuard->isOverBudget($current)
            ) {
                $surgicalHtml = $this->attemptSurgicalWordCountTrim($current, $repairableFailures['word_count_within_target'], $round, $industryKey);
                if (is_string($surgicalHtml) && $surgicalHtml !== $html) {
                    $updatedHtml = $this->formatter->normalize($surgicalHtml, $current->title);
                    $aiAppliedThisRound = true;
                }
            }

            // 2. Ưu tiên AI viết lại TRỌN VẸN CẢ MỤC lỗi dựa trên article_facts đã xác minh (tối đa MAX_REPAIR_ROUNDS vòng, tôn trọng trần ngân sách)
            // Đầu ra bắt buộc theo JSON schema + kiểm tra toàn vẹn ngữ nghĩa; sai thì GIỮ BẢN CŨ và chặn đăng.
            if (! $aiAppliedThisRound && $allowAiRewrite && ! $this->costGuard->isOverBudget($current)) {
                $aiOutcome = $this->attemptAiTargetedRewrite($current, $brand, $repairableFailures, $round, $industryKey);
                if ($aiOutcome['valid'] && $aiOutcome['status'] === 'repaired' && is_string($aiOutcome['html'])) {
                    $updatedHtml = $this->formatter->normalize($aiOutcome['html'], $current->title);
                    $aiAppliedThisRound = true;
                } elseif (! $aiOutcome['valid'] && $aiOutcome['reason'] !== null) {
                    $rewriteRejectedReason = $aiOutcome['reason'];
                    Log::warning('[ArticleGateAutoRepair] Rejected invalid AI rewrite output, keeping original content', [
                        'article_id' => $current->id,
                        'round' => $round,
                        'reason' => $rewriteRejectedReason,
                    ]);
                }
            }

            // 2. Làm sạch cấu trúc an toàn (chỉ chạy khi AI không bị từ chối ở bước 1)
            if ($rewriteRejectedReason === null) {
                $updatedHtml = $this->applyDeterministicRepairs($updatedHtml, $current, $repairableFailures);

                // 3. Khử lặp ảnh và làm mới mục Nguồn tham khảo sạch
                $updatedHtml = ArticleMutationService::deduplicateImagesInHtml($updatedHtml);
                $updatedHtml = $this->factVerifier->appendOrRefreshReferenceSection($updatedHtml, $current);
            }

            // 4. KIỂM TRA TOÀN VẸN NGỮ NGHĨA SAU KHI SỬA:
            // Danh sách đủ số thứ tự, bảng không có ô vô nghĩa, không có câu trỏ tới ý đã xóa, không có tiêu đề rỗng.
            // Không đạt -> TỪ CHỐI bản sửa, GIỮ BẢN CŨ và đánh dấu CHẶN ĐĂNG!
            if ($updatedHtml !== $html) {
                $coherence = $this->coherenceValidator->analyze($updatedHtml, $industryKey);
                if (! $coherence['passed']) {
                    $rewriteRejectedReason = 'Bản tự sửa không đạt kiểm tra toàn vẹn ngữ nghĩa (đã giữ bản cũ và chặn đăng): '
                        .implode(' | ', array_slice($coherence['issues'], 0, 3));
                    Log::warning('[ArticleGateAutoRepair] Rejected incoherent repaired HTML, keeping original', [
                        'article_id' => $current->id,
                        'round' => $round,
                        'issues' => $coherence['issues'],
                    ]);
                    $updatedHtml = $html;
                }
            }

            if ($updatedHtml !== $html) {
                $current = $this->saveRepairedContent($current, $updatedHtml);
            }

            // 5. Nếu bản sửa bị từ chối -> ghi cờ chặn đăng ngay và DỪNG (giữ nguyên bản cũ)
            if ($rewriteRejectedReason !== null) {
                $this->recordRewriteRejection($current, $rewriteRejectedReason);
                $current = $current->fresh(['keyword', 'website', 'brandKnowledge']) ?? $current;
                $latestGate = $this->gateService->evaluate($current, requireSystemApproval: false);
                break;
            }

            // 6. Chạy lại đối chiếu article_facts + TOÀN BỘ gate (KHÔNG nới gate)
            $this->factVerifier->verifyArticleGroundedAgainstFacts($current, $brand);
            $current = $current->fresh(['keyword', 'website', 'brandKnowledge']) ?? $current;
            $latestGate = $this->gateService->evaluate($current, requireSystemApproval: false);

            if (empty($this->extractRepairableChecks($latestGate))) {
                break;
            }

            // Nếu vòng này không thay đổi được gì (cần AI hoặc người biên tập xử lý) -> dừng sớm, không lặp vô ích
            if (! $aiAppliedThisRound && $updatedHtml === $html) {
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
     * Cắt gọn nhanh chỉ 2–3 mục H2 dài nhất khi lỗi duy nhất là vượt trần độ dài (`word_count_within_target`),
     * thay vì gửi nguyên bài 2.200 từ cho Writing model viết lại toàn bộ (giảm ~85% token và 4x thời gian).
     *
     * @param  array<string, mixed>  $wordCheck
     */
    protected function attemptSurgicalWordCountTrim(
        Article $article,
        array $wordCheck,
        int $round,
        string $industryKey = 'other'
    ): ?string {
        if (! app()->bound(AIProviderService::class)) {
            return null;
        }

        $detailText = implode(' ', array_merge([(string) ($wordCheck['message'] ?? '')], array_map('strval', (array) ($wordCheck['details'] ?? []))));
        $actualW = 0;
        $maxW = 0;
        if (preg_match('/Thực tế:\s*(\d+)\s*từ.*Giới hạn cho phép:\s*(\d+)[–\-](\d+)\s*từ/iu', $detailText, $wm)) {
            $actualW = (int) $wm[1];
            $maxW = (int) $wm[3];
        } elseif (preg_match('/\((\d+)\s*từ\).*tối đa\s*(\d+)\s*từ/iu', $detailText, $wm)) {
            $actualW = (int) $wm[1];
            $maxW = (int) $wm[2];
        }

        if ($actualW <= 0 || $maxW <= 0 || $actualW <= $maxW) {
            return null;
        }

        $html = (string) $article->content;
        // Tách theo các khối <h2> để chỉ rút gọn 2–3 mục dài nhất (giữ nguyên mở bài, bảng, ảnh, FAQ, Nguồn tham khảo)
        $parts = preg_split('/(?=<h2\b[^>]*>)/iu', $html, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($parts) || count($parts) < 3) {
            return null;
        }

        $candidates = [];
        foreach ($parts as $idx => $part) {
            if ($idx === 0) {
                continue; // giữ mở bài chứa từ khóa đầu bài
            }
            if (preg_match('/<h2\b[^>]*>[^<]*(?:câu\s+hỏi\s+thường\s+gặp|faq|nguồn\s+tham\s+khảo)/iu', $part)) {
                continue;
            }
            $secWords = $this->formatter->wordCount($part);
            if ($secWords >= 220) {
                $candidates[] = ['idx' => $idx, 'words' => $secWords];
            }
        }

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, static fn (array $a, array $b): int => $b['words'] <=> $a['words']);
        $picked = array_slice($candidates, 0, min(3, count($candidates)));
        $excess = $actualW - $maxW;
        // Rút dư thêm ~110 từ để rơi gọn trong trần ngay từ vòng 1 (tránh tiếng Việt bị dư âm tiết)
        $totalCutNeeded = $excess + 110;
        $pickedWordSum = array_sum(array_column($picked, 'words'));
        $targetPickedTotal = max(350, $pickedWordSum - $totalCutNeeded);

        $sectionsPayload = [];
        foreach ($picked as $p) {
            $sectionsPayload[(string) $p['idx']] = $parts[$p['idx']];
        }

        $systemPrompt = <<<'TXT'
Bạn là biên tập viên rút gọn bài SEO tiếng Việt. Nhiệm vụ: làm ngắn gọn, sắc nét hơn ĐÚNG các mục HTML được giao mà KHÔNG làm mất ý chính hay hỏng định dạng.

QUY TẮC BẮT BUỘC:
1. Giữ nguyên 100% thẻ <h2>, <h3>, <figure>...</figure>, <table>...</table>, <a href="...">...</a>, số liệu đã xác minh và tên doanh nghiệp.
2. Chỉ rút gọn câu văn dài dòng, bỏ từ đệm thừa và gộp ý trùng trong các thẻ <p> và <li> để giảm đúng số từ mục tiêu.
3. Không thêm thông tin mới, không cắt cụt câu, không làm hỏng danh sách đánh số.
4. Trả về DUY NHẤT 1 JSON object có dạng {"sections": {"<index>": "<HTML đã rút gọn>", ...}} (không bọc ```json).
TXT;

        $userPrompt = "Từ khóa chính cần giữ nguyên: {$article->focus_keyword}\n"
            ."Tổng số từ hiện tại của ".count($picked)." mục bên dưới: {$pickedWordSum} từ.\n"
            ."MỤC TIÊU BẮT BUỘC: Rút gọn tổng ".count($picked)." mục này xuống còn khoảng {$targetPickedTotal} từ (giảm tối thiểu {$totalCutNeeded} từ).\n\n"
            .json_encode($sectionsPayload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        try {
            $response = app(AIProviderService::class)->complete(new AIRequestDTO(
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                model: '',
                agentType: AgentType::UTILITY,
                tenantId: $article->tenant_id,
                maxTokens: 6000,
                temperature: 0.2,
                articleId: $article->id,
                keywordId: $article->keyword_id,
                workspaceId: $article->workspace_id,
            ));

            $costUsd = method_exists($response, 'totalCostUsd') ? (float) $response->totalCostUsd() : 0.0;
            $this->costGuard->recordStepCost(
                articleId: $article->id,
                step: 'gate_surgical_trim_round_'.$round,
                tokens: (int) ($response->totalTokens ?? 0),
                costUsd: $costUsd,
                provider: is_object($response->provider ?? null) ? ($response->provider->value ?? null) : null,
                model: isset($response->model) ? (string) $response->model : null
            );

            $parsed = app(JsonResponseParser::class)->parse((string) ($response->content ?? ''));
            $trimmedMap = is_array($parsed['sections'] ?? null) ? $parsed['sections'] : null;
            if (! $trimmedMap) {
                return null;
            }

            $newParts = $parts;
            foreach ($picked as $p) {
                $key = (string) $p['idx'];
                if (empty($trimmedMap[$key]) || ! is_string($trimmedMap[$key])) {
                    return null;
                }
                $candidateSection = trim($trimmedMap[$key]);
                // Bảo toàn ảnh & link có sẵn trong mục gốc
                $origImgs = preg_match_all('/<img\b/i', $parts[$p['idx']]);
                $newImgs = preg_match_all('/<img\b/i', $candidateSection);
                if ($origImgs > 0 && $newImgs < $origImgs) {
                    return null;
                }
                $newParts[$p['idx']] = $candidateSection;
            }

            $rebuilt = implode("\n", $newParts);
            $newWords = $this->formatter->wordCount($rebuilt);
            if ($newWords >= $actualW) {
                return null;
            }

            $coherence = $this->coherenceValidator->analyze($rebuilt, $industryKey);
            if (! $coherence['passed']) {
                return null;
            }

            return $rebuilt;
        } catch (Throwable $e) {
            Log::warning('[ArticleGateAutoRepair] Surgical word count trim failed, falling back', [
                'article_id' => $article->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Gọi AI viết lại TRỌN VẸN CẢ MỤC bị gate chặn dựa trên `article_facts` đã xác minh.
     * BẮT BUỘC trả về JSON đúng schema + qua kiểm tra toàn vẹn ngữ nghĩa; sai thì giữ bản cũ và chặn đăng.
     *
     * @param  array<string, array<string, mixed>>  $repairableFailures
     * @return array{valid: bool, status: string, html: ?string, reason: ?string}
     */
    protected function attemptAiTargetedRewrite(
        Article $article,
        ?BrandKnowledgeBase $brand,
        array $repairableFailures,
        int $round,
        string $industryKey = 'other'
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
            if ($key === 'word_count_within_target' && preg_match('/Thực tế:\s*(\d+)\s*từ.*Giới hạn cho phép:\s*(\d+)[–\-](\d+)\s*từ/iu', implode(' ', (array) ($check['details'] ?? [])), $wm)) {
                $actualW = (int) $wm[1];
                $minW = (int) $wm[2];
                $maxW = (int) $wm[3];
                if ($actualW > $maxW) {
                    $cutTarget = max(120, ($actualW - $maxW) + 120);
                    $idealW = max($minW + 80, $maxW - 120);
                    $issuesLines[] = "  * BẮT BUỘC CẮT GIẢM TỐI THIỂU {$cutTarget} từ (đưa tổng bài về khoảng {$idealW} từ, tuyệt đối <= {$maxW} từ) bằng cách rút gọn câu dài, bỏ ý lặp ở thân bài/giới thiệu công ty/FAQ (giữ nguyên cấu trúc bảng, ảnh, link và từ khóa chính).";
                }
            }
        }

        $systemPrompt = <<<'TXT'
Bạn là biên tập viên kiểm chứng sự thật chuẩn SEO cho hệ thống đa ngành. Nhiệm vụ của bạn là SỬA CHỮA HTML bài viết để khắc phục ĐÚNG các lỗi bị Publish Gate chặn dưới đây.

NGUYÊN TẮC BẮT BUỘC (VI PHẠM BẤT KỲ MỤC NÀO = BỊ TỪ CHỐI VÀ GIỮ BẢN CŨ):
1. VIẾT LẠI TRỌN VẸN CẢ MỤC (<h2> hoặc <h3>) BỊ LỖI — TUYỆT ĐỐI KHÔNG xóa/cắt lẻ từng câu làm đoạn văn cụt nghĩa, mất câu tiền đề ("Quy định này...", "Đây là căn cứ...") hoặc đứt số thứ tự ("ba bước" nhưng mất "Thứ nhất", nhảy thẳng "Thứ hai").
2. MỤC KHÔNG CÒN DỮ KIỆN HỢP LỆ THÌ BỎ TRỌN CẢ TIÊU ĐỀ (<h2>/<h3>) LẪN NỘI DUNG BÊN DƯỚI (ví dụ: mục về quy định pháp luật đã bãi bỏ như vốn pháp định 2 tỷ cho dịch vụ bảo vệ -> xóa toàn bộ <h3> và đoạn dưới).
3. KHÔNG ĐƯỢC SỬA CÂU BỊA CHỈ BẰNG CÁCH ĐỔI TỪ: TUYỆT ĐỐI KHÔNG đổi "nhiều vụ" thành "một số vụ" / "một số sự cố" hay đổi "nhiều nhất" thành "thường gặp" để lách gate. Hãy viết lại cả đoạn sang phân tích rủi ro theo cơ chế vận hành/nguyên tắc (không khẳng định tần suất xảy ra khi không có nguồn) HOẶC bỏ hẳn nhận định không có căn cứ.
4. CHỈ dùng số liệu/quy định pháp luật còn hiệu lực từ `article_facts` đã xác minh hoặc dữ liệu doanh nghiệp đã xác minh; KHÔNG ghép 2 nguồn vào 1 câu; KHÔNG chèn chữ mẫu viết sẵn (như "Theo hướng dẫn của bác sĩ", "N/A", "Đang cập nhật").
5. BẢNG BIỂU: nếu một dòng bảng chứa dữ kiện bị loại/không xác minh thì xóa trọn cả dòng <tr> đó hoặc viết lại dòng có căn cứ rõ ràng — KHÔNG bao giờ để ô trống, ô vô nghĩa hay nhồi đoạn văn dài vào ô nhãn cột 1.
6. CHÍNH SÁCH DOANH NGHIỆP: mọi bảng giá, thời gian thay thế/triển khai, quy trình giao ca/bồi thường thuộc Brand Knowledge PHẢI ghi rõ tên doanh nghiệp, KHÔNG viết thành "tiêu chuẩn ngành" hay "nguyên tắc chung trong ngành".
7. ĐỘ DÀI & KHÔNG KỂ LẠI THÂN BÀI: giữ gọn đúng giới hạn độ dài mục tiêu; phần giới thiệu công ty (≤ 180 từ) và mỗi câu trả lời FAQ (súc tích 2–3 câu) KHÔNG kể lại chi tiết đã nói ở thân bài.
8. KHÔNG để lại mã tham chiếu nội bộ ([@Fact1], [Fact #1], [Source #1]), KHÔNG dùng link dạng Markdown [text](url), KHÔNG giữ liên kết nội bộ trỏ bài chưa đăng/HTTP != 200, KHÔNG lặp ý giữa các H2, giữ nguyên hình ảnh hợp lệ và đầy đủ câu hỏi + câu trả lời FAQ.
9. CHÍNH SÁCH TRẢ VỀ `status`:
   - Với MỌI lỗi biên tập HTML (sửa ô bảng bị nhồi đoạn văn, ghi rõ tên doanh nghiệp cho chính sách thay vì "tiêu chuẩn ngành", bỏ câu/mục lặp ý, rút gọn phần giới thiệu công ty & FAQ để đúng giới hạn độ dài, gỡ thẻ <a> liên kết chưa đăng): BẮT BUỘC thực hiện chỉnh sửa đầy đủ và trả về `"status": "repaired"` kèm toàn bộ HTML hoàn chỉnh.
   - CHỈ được dùng `"status": "cannot_repair"` khi thiếu hoàn toàn dữ kiện xác minh từ hệ thống mà không thể tự tạo (ví dụ: không có nguồn chính thức cho một quy định bắt buộc mà bỏ đi sẽ mất chủ đề bài).
10. ĐỊNH DẠNG ĐẦU RA BẮT BUỘC (DUY NHẤT 1 JSON OBJECT, KHÔNG giải thích ngoài JSON, KHÔNG bọc markdown ```):
{
  "status": "repaired" | "unchanged" | "cannot_repair",
  "html": "Toàn bộ HTML bài viết sạch, mạch lạc khi status=repaired (để chuỗi rỗng nếu status!=repaired)",
  "changes": ["Mô tả ngắn từng mục đã viết lại hoặc bỏ trọn mục"],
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
                maxTokens: 16000,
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

            return $this->validateAiRewriteResponse($raw, $originalHtml, $repairableFailures, $industryKey);
        } catch (Throwable $e) {
            Log::warning('[ArticleGateAutoRepair] AI targeted rewrite failed', [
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
     * Kiểm tra chặt đầu ra JSON schema, độ toàn vẹn HTML, mạch lạc ngữ nghĩa và cấm đổi từ cơ học.
     * Nếu sai -> từ chối, giữ bản cũ và chặn đăng.
     *
     * @param  array<string, array<string, mixed>>  $repairableFailures
     * @return array{valid: bool, status: string, html: ?string, reason: ?string}
     */
    public function validateAiRewriteResponse(
        string $rawResponse,
        string $originalHtml,
        array $repairableFailures = [],
        string $industryKey = 'other'
    ): array {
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
                'reason' => $reason !== '' ? 'AI xác nhận không thể tự sửa theo dữ kiện hiện có: '.$reason : 'AI xác nhận không thể tự sửa theo dữ kiện hiện có.',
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

        $repairedHtml = trim((string) ($parsed['html'] ?? ''));
        $repairedHtml = trim((string) (preg_replace('/^```(?:html)?\s*|\s*```$/iu', '', $repairedHtml) ?? $repairedHtml));

        if ($repairedHtml === '' || ! str_contains($repairedHtml, '<')) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'Trường html trong đầu ra AI tự viết lại rỗng hoặc không phải HTML.',
            ];
        }

        // 1. Chặn văn hội thoại / lời phản hồi của AI
        $conversationalMatches = $this->gateService->detectAiConversationalText($repairedHtml);
        if (! empty($conversationalMatches)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại chứa văn hội thoại của AI: '.implode('; ', array_slice($conversationalMatches, 0, 2)),
            ];
        }

        // 2. Chặn thẻ HTML bị cắt cụt
        if (preg_match('/<[a-zA-Z][^>]*$/u', $repairedHtml)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại bị cắt cụt giữa thẻ HTML.',
            ];
        }

        // 3. Chặn bị cắt cụt mất > 40% nội dung gốc (vẫn cho phép bỏ trọn mục sai dữ kiện)
        $originalWords = $this->formatter->wordCount($originalHtml);
        $repairedWords = $this->formatter->wordCount($repairedHtml);
        if ($originalWords >= 300 && $repairedWords < (int) floor($originalWords * 0.60)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => "HTML đầu ra AI tự viết lại bị thiếu hụt nghiêm trọng ({$repairedWords}/{$originalWords} từ).",
            ];
        }

        // 4. Kiểm tra không làm mất câu trả lời FAQ
        $faqIssues = $this->gateService->findIncompleteHtmlFaqQuestions($repairedHtml);
        if (! empty($faqIssues)) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại có câu hỏi FAQ bị thiếu câu trả lời: '.implode('; ', $faqIssues),
            ];
        }

        // 5. Cấm sửa câu khẳng định tần suất bịa chỉ bằng cách đổi từ cơ học ("nhiều vụ" -> "một số vụ"/"một số sự cố")
        if (isset($repairableFailures['no_unsourced_frequency_claims'])) {
            $lazySwap = $this->detectMechanicalFrequencyWordSwap($originalHtml, $repairedHtml);
            if ($lazySwap !== null) {
                return [
                    'valid' => false,
                    'status' => 'invalid',
                    'html' => null,
                    'reason' => 'Đầu ra AI tự viết lại chỉ đổi từ cơ học cho câu tần suất không nguồn ('.$lazySwap.'); cần viết lại cả mục theo cơ chế rủi ro hoặc bỏ nhận định bịa.',
                ];
            }
        }

        // 6. Kiểm tra toàn vẹn ngữ nghĩa & cấu trúc (đủ thứ tự danh sách, bảng sạch, không trỏ lơ lửng, không tiêu đề rỗng)
        $coherence = $this->coherenceValidator->analyze($repairedHtml, $industryKey);
        if (! $coherence['passed']) {
            return [
                'valid' => false,
                'status' => 'invalid',
                'html' => null,
                'reason' => 'HTML đầu ra AI tự viết lại không đạt kiểm tra toàn vẹn ngữ nghĩa: '.implode(' | ', array_slice($coherence['issues'], 0, 3)),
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
     * Phát hiện AI sửa câu bịa tần suất chỉ bằng cách đổi từ ("nhiều vụ" -> "một số vụ"/"một số sự cố"/"vài vụ").
     */
    public function detectMechanicalFrequencyWordSwap(string $originalHtml, string $repairedHtml): ?string
    {
        $origPlain = $this->plainText($originalHtml);
        $repPlain = $this->plainText($repairedHtml);

        $origHadFrequencyClaim = (bool) preg_match('/(?:rất\s+)?nhiều\s+vụ|(?:hàng\s+loạt|hàng\s+trăm|đa\s+số|phần\s+lớn(?:\s+các)?)\s+vụ/iu', $origPlain);
        if (! $origHadFrequencyClaim) {
            return null;
        }

        // Nếu bản gốc có "nhiều vụ <X>" mà bản sửa đổi thành "một số vụ <X>" / "một số sự cố <X>" / "vài vụ <X>" / "một vài sự cố <X>"
        if (preg_match('/\b(?:một\s+số|một\s+vài|vài|không\s+ít)\s+(?:vụ|sự\s+cố|trường\s+hợp)\s+(?:mất|trộm|cháy|tai\s+nạn|vi\s+phạm|khiếu\s+nại|hư\s+hỏng|thất\s+thoát|sai\s+sót|bị)[\p{L}\p{N}\s]{0,40}xảy\s+ra\b/iu', $repPlain, $m)) {
            return 'đổi "nhiều vụ" thành "'.trim($m[0]).'"';
        }

        // Kiểm tra tương đồng trực tiếp: câu gốc chứa "nhiều vụ" -> câu sửa giữ nguyên đuôi câu chỉ thay "nhiều vụ" bằng "một số..."
        if (preg_match_all('/(?:rất\s+)?nhiều\s+vụ\s+([\p{L}\p{N}\s]{8,40})/iu', $origPlain, $origMatches)) {
            foreach ($origMatches[1] as $tail) {
                $tailClean = trim($tail);
                if (mb_strlen($tailClean, 'UTF-8') < 8) {
                    continue;
                }
                $pattern = '/\b(?:một\s+số|một\s+vài|vài|những|không\s+ít)\s+(?:vụ|sự\s+cố|trường\s+hợp)\s+'.preg_quote($tailClean, '/').'/iu';
                if (preg_match($pattern, $repPlain, $rm)) {
                    return 'chỉ thay từ thành "'.trim($rm[0]).'"';
                }
            }
        }

        return null;
    }

    /**
     * Làm sạch cấu trúc an toàn bằng code deterministic (100% ĐA NGÀNH):
     * - KHÔNG dùng bất kỳ chuỗi chèn sẵn nào theo ngành (không "Theo hướng dẫn của bác sĩ", không CTA viết sẵn).
     * - KHÔNG đổi từ cơ học cho câu tần suất bịa ("nhiều" -> "một số").
     * - KHÔNG cắt lẻ 1 câu trong đoạn văn danh sách/đánh số làm đứt mạch; chỉ xóa trọn khối độc lập (dòng <tr>, đoạn <p> đơn câu bịa, hoặc trọn mục <h3> không còn dữ kiện).
     *
     * @param  array<string, array<string, mixed>>  $repairableFailures
     */
    protected function applyDeterministicRepairs(string $html, Article $article, array $repairableFailures): string
    {
        $updated = ArticleContentFormatter::stripInternalMarkers($html);
        $updated = $this->formatter->convertMarkdownLinksToHtml($updated);

        // A. Xóa ảnh bị lặp lại (no_duplicate_images)
        if (isset($repairableFailures['no_duplicate_images'])) {
            $updated = ArticleMutationService::deduplicateImagesInHtml($updated);
        }

        // B. Gỡ thẻ <a> cho liên kết nội bộ trỏ bài chưa đăng (giữ nguyên anchor text sạch)
        if (isset($repairableFailures['internal_links_published_only'])) {
            $updated = $this->unwrapUnpublishedInternalLinks($updated, (array) ($repairableFailures['internal_links_published_only']['details'] ?? []));
        }

        // C. Bỏ trọn mục <h3> hoặc dòng bảng <tr> vi phạm pháp luật đã bãi bỏ (không để lại tiêu đề mồ côi hay câu "Quy định này...")
        if (isset($repairableFailures['legal_facts_official_and_in_force'])) {
            $updated = $this->removeRepealedLegalSubsectionsAndRows($updated, (array) ($repairableFailures['legal_facts_official_and_in_force']['details'] ?? []));
        }

        // D. Xóa đoạn <p> đơn câu chứa claim chưa xác minh / kinh nghiệm lâm sàng bịa (unverified_claims_blocked)
        if (isset($repairableFailures['unverified_claims_blocked'])) {
            $updated = $this->stripStandaloneBlockedParagraphs($updated, (array) ($repairableFailures['unverified_claims_blocked']['details'] ?? []));
        }

        // E. Sửa tiêu đề mục có mốc thời gian mâu thuẫn bằng chính chữ gốc của tiêu đề (không chèn chuỗi cứng)
        if (isset($repairableFailures['timeline_consistency_checked'])) {
            $updated = $this->repairTimelineConflictsInHtml($updated, (array) ($repairableFailures['timeline_consistency_checked']['details'] ?? []));
        }

        // F. Xử lý câu/dòng bảng chứa số liệu chưa có căn cứ trong article_facts:
        //    - Dòng bảng <tr> có ô chưa có căn cứ -> XÓA TRỌN DÒNG <tr> (KHÔNG bao giờ điền chữ viết sẵn vào <td>).
        //    - Đoạn <p> đơn câu chưa có căn cứ -> viết lại theo đúng 1 fact xác minh hoặc xóa trọn <p> đó.
        if (isset($repairableFailures['article_facts_grounded'])) {
            $verifiedFacts = ArticleFact::query()
                ->where('article_id', $article->id)
                ->where('verification_status', ArticleFact::STATUS_VERIFIED)
                ->orderBy('id')
                ->get();
            $updated = $this->repairUngroundedBlocksInHtml(
                $updated,
                (array) ($repairableFailures['article_facts_grounded']['details'] ?? []),
                $verifiedFacts
            );
        }

        // G. Xóa riêng đoạn <p> quảng cáo dịch vụ lạc chủ đề trong phần Kết luận/CTA (KHÔNG chèn đoạn CTA viết sẵn)
        if (isset($repairableFailures['cta_topic_aligned'])) {
            $updated = $this->removeOffTopicCtaParagraphs($updated);
        }

        // H. Dọn sạch thẻ rỗng & tự động bỏ trọn mọi tiêu đề <h3> mồ côi không còn nội dung bên dưới
        $updated = (string) preg_replace('/<(p|li|h3)\b[^>]*>\s*(?:&nbsp;|\.)*\s*<\/\1>/iu', '', $updated);
        $updated = (string) preg_replace('/<tr\b[^>]*>\s*(?:<td[^>]*>\s*<\/td>\s*)+<\/tr>/iu', '', $updated);
        $updated = $this->pruneEmptySubsections($updated);

        return trim($updated);
    }

    /**
     * Bỏ trọn mục <h3> (gồm cả tiêu đề lẫn toàn bộ nội dung bên dưới) khi mục đó xoay quanh quy định pháp luật đã bãi bỏ,
     * đồng thời xóa trọn dòng bảng <tr> vi phạm pháp luật đã bãi bỏ.
     *
     * @param  array<int, string>  $violationDetails
     */
    protected function removeRepealedLegalSubsectionsAndRows(string $html, array $violationDetails): string
    {
        $legalPolicy = app(LegalFactPolicyService::class);
        $updated = $html;

        // 1. Xóa trọn mục <h3> nếu tiêu đề hoặc nội dung chứa quy định pháp luật đã bãi bỏ (vd: <h3>Vốn pháp định...</h3>)
        $updated = (string) preg_replace_callback(
            '/<h3\b[^>]*>([\s\S]*?)<\/h3>([\s\S]*?)(?=<h[23]\b|<blockquote\b|$)/iu',
            static function (array $m) use ($legalPolicy): string {
                $headingPlain = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $bodyPlain = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if (
                    $legalPolicy->detectRepealedLegalRule($headingPlain.' '.$bodyPlain) !== null
                    || preg_match('/\bvốn\s+pháp\s+định\b/iu', $headingPlain)
                ) {
                    return '';
                }

                return $m[0];
            },
            $updated
        );

        // 2. Xóa trọn dòng bảng <tr> chứa quy định pháp luật đã bãi bỏ hoặc thiếu văn bản còn hiệu lực
        $quotedNeedles = $this->extractQuotedNeedles($violationDetails);
        $updated = (string) preg_replace_callback('/<tr\b[^>]*>[\s\S]*?<\/tr>/iu', static function (array $m) use ($legalPolicy, $quotedNeedles): string {
            if (stripos($m[0], '<th') !== false) {
                return $m[0];
            }
            $rowPlain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/u', ' ', $m[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($rowPlain === '') {
                return $m[0];
            }
            if ($legalPolicy->detectRepealedLegalRule($rowPlain) !== null) {
                return '';
            }
            foreach ($quotedNeedles as $needle) {
                $short = mb_substr(rtrim($needle, '.'), 0, 45, 'UTF-8');
                if ($short !== '' && mb_stripos($rowPlain, $short, 0, 'UTF-8') !== false) {
                    return '';
                }
            }

            return $m[0];
        }, $updated);

        return $updated;
    }

    /**
     * Chỉ xóa trọn đoạn <p>/<li> độc lập chứa claim chưa xác minh (hoặc kinh nghiệm lâm sàng bịa);
     * không cắt lẻ câu trong đoạn danh sách đánh số để tránh làm đứt mạch.
     *
     * @param  array<int, string>  $violationMessages
     */
    protected function stripStandaloneBlockedParagraphs(string $html, array $violationMessages): string
    {
        $quotedNeedles = $this->extractQuotedNeedles($violationMessages);

        return (string) preg_replace_callback('/<(p|li)\b([^>]*)>([\s\S]*?)<\/\1>/iu', static function (array $m) use ($quotedNeedles): string {
            $inner = $m[3];
            $plain = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plain === '') {
                return $m[0];
            }

            // Không cắt đoạn chứa danh sách đánh số "Thứ nhất / Thứ hai / Thứ ba" (phải do AI viết lại cả mục)
            if (preg_match('/\bthứ\s+(?:nhất|hai|ba|tư)\b/iu', $plain)) {
                return $m[0];
            }

            $sentenceCount = count(array_filter(preg_split('/(?<=[\.\!\?])\s+/u', $plain) ?: [$plain], static fn ($s) => trim($s) !== ''));

            // Nếu là đoạn đơn câu (1 câu độc lập) khớp claim bị chặn -> xóa trọn đoạn <p>/<li>
            if ($sentenceCount <= 1) {
                if (preg_match('/(?:trong|qua|từ|theo)\s+thực\s+tế\s+(?:lâm\s+sàng|điều\s+trị)|(?:tôi|chúng\s+tôi)\s+(?:từng|đã)\s+(?:gặp|tiếp\s+nhận)\s+nhiều\s+bệnh\s+nhân/iu', $plain)) {
                    return '';
                }
                foreach ($quotedNeedles as $needle) {
                    $shortNeedle = mb_substr($needle, 0, 50, 'UTF-8');
                    if ($shortNeedle !== '' && mb_stripos($plain, $shortNeedle, 0, 'UTF-8') !== false) {
                        return '';
                    }
                }
            }

            return $m[0];
        }, $html);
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
     * Sửa tiêu đề mục có mốc thời gian mâu thuẫn bằng cách bỏ phần mốc thời gian mâu thuẫn,
     * chỉ giữ lại phần nội dung gốc của chính tiêu đề (KHÔNG dùng chuỗi cứng theo ngành).
     *
     * @param  array<int, string>  $conflicts
     */
    protected function repairTimelineConflictsInHtml(string $html, array $conflicts): string
    {
        $updated = $html;

        foreach ($conflicts as $conflict) {
            if (preg_match('/tiêu đề mục "([^"]+)"/u', $conflict, $m)) {
                $badHeading = $m[1];
                $cleanedHeading = trim((string) preg_replace(
                    '/(?:giai\s+đoạn\s+)?(?:từ|sau)\s+ngày(?:\s+thứ)?\s*\d+(?:\s*(?:đến|tới|\-|–)\s*(?:ngày(?:\s+thứ)?\s*)?\d+)?\s*:?\s*/iu',
                    '',
                    $badHeading
                ));
                $cleanedHeading = trim($cleanedHeading, " \t\n\r\0\x0B:-");
                if ($cleanedHeading !== '' && mb_strlen($cleanedHeading, 'UTF-8') >= 4) {
                    $cleanedHeading = mb_strtoupper(mb_substr($cleanedHeading, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($cleanedHeading, 1, null, 'UTF-8');
                    $updated = str_replace($badHeading, $cleanedHeading, $updated);
                }
            }
        }

        return $updated;
    }

    /**
     * Xử lý khối bị gate `article_facts_grounded` chặn (100% đa ngành, KHÔNG chèn chữ mẫu):
     * - Dòng bảng `<tr>` có ô chứa số liệu không xác minh -> XÓA TRỌN DÒNG `<tr>` (tuyệt đối không thay `<td>` bằng chữ viết sẵn).
     * - Đoạn `<p>` đơn câu không có căn cứ -> thay bằng đúng 1 fact xác minh tương đồng hoặc xóa trọn `<p>`.
     * - Đoạn nhiều câu -> KHÔNG tự ý cắt 1 câu làm cụt nghĩa/để lại đại từ hồi chỉ lơ lửng (để AI viết lại cả mục hoặc chặn đăng).
     *
     * @param  array<int, string>  $ungroundedSentences
     * @param  \Illuminate\Support\Collection<int, ArticleFact>  $verifiedFacts
     */
    protected function repairUngroundedBlocksInHtml(string $html, array $ungroundedSentences, $verifiedFacts): string
    {
        if (empty($ungroundedSentences)) {
            return $html;
        }

        $authority = app(SourceAuthorityPolicyService::class);
        $cleanFacts = $verifiedFacts
            ->filter(fn (ArticleFact $f) => $f->source_origin === ArticleFact::ORIGIN_BRAND_VERIFIED || ! $authority->isExcludedDomain((string) $f->source_url))
            ->sortBy(fn (ArticleFact $f) => $f->source_origin === ArticleFact::ORIGIN_BRAND_VERIFIED ? 0 : $authority->authorityTier((string) $f->source_url))
            ->values();

        $blockedPrefixes = [];
        foreach ($ungroundedSentences as $s) {
            $clean = trim(rtrim(trim($s), '.'));
            if (mb_strlen($clean, 'UTF-8') >= 12) {
                $blockedPrefixes[] = $clean;
            }
        }

        // 1. Tiêu đề H3 chứa mốc thời gian chưa xác minh -> chỉ bỏ mốc số, giữ nguyên chữ gốc của tiêu đề (không chèn chữ cứng)
        $updated = (string) preg_replace_callback('/<(h3)\b([^>]*)>([\s\S]*?)<\/\1>/iu', static function (array $m) use ($blockedPrefixes): string {
            $plain = trim(rtrim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '.'));
            foreach ($blockedPrefixes as $blocked) {
                if ($plain === $blocked || mb_stripos($blocked, $plain, 0, 'UTF-8') !== false || mb_stripos($plain, $blocked, 0, 'UTF-8') !== false) {
                    $neutral = trim((string) preg_replace('/\b\d+(?:\s*(?:\-|–|đến)\s*\d+)?\s*(?:phút|giờ|h|ngày|tuần|tháng|năm)\s*(?:đầu)?\b/iu', '', $plain));
                    $neutral = trim((string) preg_replace('/^giai\s+đoạn\s*:?\s*/iu', '', $neutral), " \t\n\r\0\x0B:-");
                    if ($neutral !== '' && mb_strlen($neutral, 'UTF-8') >= 6) {
                        return '<h3'.$m[2].'>'.e(mb_strtoupper(mb_substr($neutral, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($neutral, 1, null, 'UTF-8')).'</h3>';
                    }
                }
            }

            return $m[0];
        }, $html);

        // 2. Dòng bảng <tr> có ô chứa số liệu chưa có căn cứ -> XÓA TRỌN DÒNG <tr> (tuyệt đối không điền chữ viết sẵn vào <td>)
        $updated = (string) preg_replace_callback('/<tr\b[^>]*>[\s\S]*?<\/tr>/iu', static function (array $m) use ($blockedPrefixes): string {
            if (stripos($m[0], '<th') !== false) {
                return $m[0];
            }
            if (! preg_match_all('/<td\b[^>]*>([\s\S]*?)<\/td>/iu', $m[0], $tdMatches)) {
                return $m[0];
            }
            foreach ($tdMatches[1] as $tdInner) {
                $tdPlain = trim(rtrim(html_entity_decode(strip_tags($tdInner), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '.'));
                if ($tdPlain === '') {
                    continue;
                }
                foreach ($blockedPrefixes as $blocked) {
                    if ($tdPlain === $blocked || mb_stripos($blocked, $tdPlain, 0, 'UTF-8') !== false || mb_stripos($tdPlain, $blocked, 0, 'UTF-8') !== false) {
                        return '';
                    }
                }
            }

            return $m[0];
        }, $updated);

        // 3. Đoạn <p>/<li> đơn câu bị chặn -> thay bằng 1 fact xác minh hoặc xóa trọn đoạn <p> đơn câu đó
        $updated = (string) preg_replace_callback('/<(p|li)\b([^>]*)>([\s\S]*?)<\/\1>/iu', function (array $m) use ($blockedPrefixes, $cleanFacts, $authority): string {
            $tag = $m[1];
            $attrs = $m[2];
            $inner = $m[3];
            $plain = trim(rtrim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '.'));
            if ($plain === '') {
                return $m[0];
            }

            $sentences = array_values(array_filter(preg_split('/(?<=[\.\!\?])\s+/u', $plain) ?: [$plain], static fn ($s) => trim($s) !== ''));
            if (count($sentences) > 1) {
                // Đoạn nhiều câu: không cắt lẻ từng câu để tránh để lại câu nối cụt nghĩa ("Đây là căn cứ...")
                return $m[0];
            }

            $isBlocked = false;
            $cmpA = mb_strtolower((string) preg_replace('/\s+/u', ' ', $plain), 'UTF-8');
            foreach ($blockedPrefixes as $blocked) {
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
                return $m[0];
            }

            $rewritten = $this->findBestSingleFactRewrite($plain, $cleanFacts, $authority);
            if ($rewritten !== null) {
                return "<{$tag}{$attrs}>".e($rewritten)."</{$tag}>";
            }

            return '';
        }, $updated);

        return $updated;
    }

    /**
     * Xóa các tiêu đề <h3> mồ côi (không còn đoạn văn/danh sách/bảng nào bên dưới sau khi bỏ dữ kiện sai).
     */
    protected function pruneEmptySubsections(string $html): string
    {
        return (string) preg_replace_callback(
            '/<h3\b[^>]*>[\s\S]*?<\/h3>([\s\S]*?)(?=<h[23]\b|<blockquote\b|$)/iu',
            static function (array $m): string {
                $bodyNoMedia = (string) preg_replace('/<figure\b[^>]*>[\s\S]*?<\/figure>/iu', '', $m[1]);
                $bodyPlain = trim(html_entity_decode(strip_tags($bodyNoMedia), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (mb_strlen($bodyPlain, 'UTF-8') < 10) {
                    return '';
                }

                return $m[0];
            },
            $html
        );
    }

    /**
     * Tìm đúng 1 article_fact phù hợp nhất để thay thế đoạn đơn câu bị chặn (tuyệt đối không gộp 2 nguồn).
     *
     * @param  \Illuminate\Support\Collection<int, ArticleFact>  $facts
     */
    protected function findBestSingleFactRewrite(
        string $sentence,
        $facts,
        SourceAuthorityPolicyService $authority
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

        $sourceName = trim((string) ($bestFact->source_title ?: $authority->extractDomain((string) $bestFact->source_url)));
        $domain = $authority->extractDomain((string) $bestFact->source_url);
        $citation = $domain !== '' ? " (Nguồn: {$domain})" : ($sourceName !== '' ? " (Nguồn: {$sourceName})" : '');

        return $quote.$citation.'.';
    }

    /**
     * Xóa đoạn <p> quảng cáo dịch vụ lạc chủ đề trong phần Kết luận/CTA — KHÔNG chèn đoạn CTA viết sẵn.
     */
    protected function removeOffTopicCtaParagraphs(string $html): string
    {
        return (string) preg_replace_callback(
            '/(<h2[^>]*>[^<]*(?:kết\s+luận|tổng\s+kết|liên\s+hệ|đặt\s+lịch)[^<]*<\/h2>)([\s\S]*?)(?=<h2\b|<blockquote\b|$)/iu',
            static function (array $m): string {
                $heading = $m[1];
                $body = $m[2];

                $cleanedBody = (string) preg_replace_callback('/<p\b[^>]*>[\s\S]*?<\/p>/iu', static function (array $pm): string {
                    $pPlain = mb_strtolower(strip_tags($pm[0]), 'UTF-8');
                    if (preg_match('/bọc\s+răng\s+sứ|dán\s+sứ|veneer|invisalign|niềng\s+răng|cấy\s+ghép\s+implant|tẩy\s+trắng\s+răng/u', $pPlain)) {
                        return '';
                    }

                    return $pm[0];
                }, $body);

                return $heading.$cleanedBody;
            },
            $html
        );
    }

    /**
     * @param  array<int, string>  $messages
     * @return array<int, string>
     */
    protected function extractQuotedNeedles(array $messages): array
    {
        $quoted = [];
        foreach ($messages as $msg) {
            if (preg_match('/"([^"]{6,})"/u', $msg, $m)) {
                $quoted[] = trim($m[1]);
            }
        }

        return array_values(array_unique($quoted));
    }

    protected function plainText(string $html): string
    {
        $spaced = (string) preg_replace('/<[^>]+>/u', ' ', $html);
        $decoded = html_entity_decode($spaced, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $decoded));
    }

    protected function resolveIndustryKey(Article $article, ?BrandKnowledgeBase $brand): string
    {
        $website = $article->relationLoaded('website') ? $article->website : $article->website()->first();
        $policy = app(IndustryRiskPolicyService::class)->resolveForWebsite($website, $brand);

        return (string) ($policy['industry_key'] ?? 'other');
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
        $htmlFaqs = ArticleContentFormatter::extractFaqsFromHtml($newHtml);
        $updated = $this->mutationService->mutate($article->id, function (Article $locked) use ($newHtml, $wordCount, $htmlFaqs) {
            $locked->content = $newHtml;
            if ($wordCount > 0) {
                $locked->word_count = $wordCount;
            }
            if (! empty($htmlFaqs)) {
                $locked->faqs = $htmlFaqs;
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
        $stop = ['là', 'của', 'và', 'các', 'cho', 'trong', 'với', 'được', 'có', 'từ', 'tại', 'theo', 'về', 'khi', 'để', 'này', 'đó', 'những', 'một', 'như', 'bạn', 'nên'];

        return array_values(array_unique(array_filter(
            $words,
            static fn (string $w) => mb_strlen($w, 'UTF-8') >= 2 && ! in_array($w, $stop, true)
        )));
    }
}
