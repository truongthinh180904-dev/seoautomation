<?php

namespace App\Services\Quality;

use App\Enums\AgentType;
use App\Models\Article;
use App\Models\BrandKnowledgeBase;
use App\Services\AI\AIProviderManager;
use Throwable;

/**
 * Trích xuất các tuyên bố cần kiểm chứng (claims) từ nội dung bài viết.
 *
 * Nguyên tắc: AI chỉ làm nhiệm vụ trích claim (không tự chấm đậu/rớt);
 * phần đối chiếu với bằng chứng & người xác nhận do code (PublishContentGateService) thực hiện.
 */
class ClaimExtractionService
{
    public function __construct(
        protected ?AIProviderManager $aiManager = null
    ) {}

    /**
     * Trích danh sách claim cần đối chiếu từ bài viết.
     *
     * @return array<int, array{text: string, category: string, source: string}>
     */
    public function extract(Article $article, ?BrandKnowledgeBase $brand = null, bool $allowAiExtraction = false): array
    {
        $plainContent = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $article->content)));
        $claims = [];

        // 1. Nhận danh sách claim đã được AI trích sẵn (nếu có trong ai_qa_report hoặc pipeline_status)
        $storedAiClaims = data_get($article->ai_qa_report, 'extracted_claims')
            ?? data_get($article->pipeline_status, 'extracted_claims')
            ?? [];

        foreach ((array) $storedAiClaims as $item) {
            $parsed = $this->normalizeClaimItem($item, 'ai');
            if ($parsed !== null) {
                $claims[] = $parsed;
            }
        }

        // 2. Nếu được phép gọi AI trực tiếp và chưa có claim AI trích sẵn, gọi AI để trích claim
        if ($allowAiExtraction && empty($storedAiClaims) && $plainContent !== '' && $this->aiManager) {
            foreach ($this->extractWithAi($article, $plainContent) as $item) {
                $claims[] = $item;
            }
        }

        // 3. Luôn bổ sung bộ trích claim deterministic bằng regex/từ khóa để đảm bảo không bỏ sót
        foreach ($this->extractDeterministic($plainContent, $brand) as $item) {
            $claims[] = $item;
        }

        return $this->deduplicate($claims);
    }

    /**
     * Gọi AI chỉ để trích xuất danh sách tuyên bố cần kiểm chứng dưới dạng JSON.
     *
     * @return array<int, array{text: string, category: string, source: string}>
     */
    protected function extractWithAi(Article $article, string $plainContent): array
    {
        $costGuard = app(\App\Services\Cost\ArticleCostGuardService::class);
        if ($costGuard->isOverBudget($article)) {
            return [];
        }

        try {
            $prompt = "Bạn là bộ trích xuất tuyên bố (Claim Extractor). Đọc nội dung bài viết sau và trích ra TỐI ĐA 15 tuyên bố cần kiểm chứng (bảo hành, bằng cấp/tu nghiệp bác sĩ, số giấy phép, chứng nhận/giải thưởng, cam kết hiệu quả/không đau, số ca điều trị, USP quảng cáo của phòng khám).\n"
                ."KHÔNG chấm điểm, KHÔNG đánh giá đúng/sai. Chỉ trả về JSON hợp lệ dạng: {\"claims\": [{\"text\": \"nguyên văn cụm tuyên bố trong bài\", \"category\": \"medical|warranty|qualification|license|certification|usp|statistic\"}]}.\n\n"
                ."Nội dung:\n".mb_substr($plainContent, 0, 8000);

            $response = $this->aiManager->chat(
                messages: [['role' => 'user', 'content' => $prompt]],
                options: [
                    'agent_type' => AgentType::QA_VALIDATION,
                    'tenant_id' => $article->tenant_id,
                    'workspace_id' => $article->workspace_id,
                    'temperature' => 0.0,
                    'response_format' => ['type' => 'json_object'],
                ]
            );

            $tokensUsed = (int) ($response->totalTokens ?? $response->tokensUsed ?? 0);
            $costUsd = (float) ($response->costUsd ?? 0.0);
            if ($costUsd <= 0.0 && $tokensUsed > 0) {
                $modelKey = (string) ($response->model ?? 'gpt-4.1-mini');
                $rates = config("ai_costs.models.{$modelKey}", config('ai_costs.fallback_model_rate', ['input' => 0.4, 'output' => 1.6]));
                $costUsd = round(($tokensUsed / 1_000_000) * (((float) ($rates['input'] ?? 0.4) + (float) ($rates['output'] ?? 1.6)) / 2), 6);
            }

            $costGuard->recordStepCost(
                articleId: $article->id,
                step: 'claim_extraction',
                tokens: $tokensUsed,
                costUsd: $costUsd,
                provider: isset($response->provider) ? (is_object($response->provider) ? ($response->provider->value ?? null) : (string) $response->provider) : null,
                model: isset($response->model) ? (string) $response->model : null
            );

            $decoded = json_decode((string) ($response->content ?? ''), true);
            $rawClaims = is_array($decoded) ? ($decoded['claims'] ?? []) : [];

            $results = [];
            foreach ((array) $rawClaims as $item) {
                $parsed = $this->normalizeClaimItem($item, 'ai');
                if ($parsed !== null) {
                    $results[] = $parsed;
                }
            }

            return $results;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Trích claim deterministic bằng luật cố định + phát hiện USP xuất hiện trong bài.
     *
     * @return array<int, array{text: string, category: string, source: string}>
     */
    protected function extractDeterministic(string $plainContent, ?BrandKnowledgeBase $brand): array
    {
        if ($plainContent === '') {
            return [];
        }

        $claims = [];

        $patterns = [
            'medical_absolute' => '/cấy\s+ghép\s+implant\s+không\s+đau|không\s+đau\s+100%|cam\s+kết\s+(?:chữa\s+)?khỏi\s+100%|chữa\s+khỏi\s+(?:hoàn\s+toàn|vĩnh\s+viễn)\s+100%|an\s+toàn\s+tuyệt\s+đối\s+100%/iu',
            'clinical_experience' => '/(?:trong|qua|từ|theo)\s+thực\s+tế\s+(?:lâm\s+sàng|điều\s+trị|thăm\s+khám)[^.;\n]{0,140}|(?:tôi|chúng\s+tôi|đội\s+ngũ\s+bác\s+sĩ)\s+(?:từng|đã)\s+(?:gặp|tiếp\s+nhận|điều\s+trị)\s+(?:nhiều|rất\s+nhiều|hàng\s+\w+)\s+(?:bệnh\s+nhân|khách\s+hàng|ca)[^.;\n]{0,100}|(?:qua|từ|dựa\s+trên)\s+kinh\s+nghiệm\s+(?:lâm\s+sàng|điều\s+trị|hành\s+nghề)[^.;\n]{0,120}/iu',
            'warranty' => '/bảo\s+hành[^.,;\n]{0,50}(?:\d+\s*năm|trọn\s+đời)/iu',
            'qualification' => '/tu\s+nghiệp[^.;\n]{0,60}(?:đức|thụy\s+sĩ|mỹ|nhật|châu\s+âu|pháp|hàn\s+quốc|anh|úc|singapore|nước\s+ngoài)|hơn\s+\d+\s+năm\s+kinh\s+nghiệm/iu',
            'license' => '/giấy\s+phép[^.,;\n]{0,35}số\s*[:#]?\s*[A-Z0-9\/\-]{3,}/iu',
            'certification' => '/(?:đạt\s+chuẩn|chứng\s+nhận|chứng\s+chỉ)\s+(?:ISO\s*\d+|FDA|CE|Bộ\s+Y\s+tế|Sở\s+Y\s+tế)[^.,;\n]{0,40}|(?:(?:đạt|theo|định\s+hướng|tiêu|công\s+nghệ|chất\s+lượng)\s+)?chuẩn\s+(?:châu\s+âu|âu\s+mỹ|mỹ|đức|thụy\s+sĩ|nhật\s+bản|hàn\s+quốc|quốc\s+tế|5\s*sao)/iu',
            'achievement' => '/(?:hơn|trên)\s+\d[\d.,]*\s+(?:ca\s+(?:điều\s+trị|thành\s+công|implant|niềng\s+răng)|khách\s+hàng\s+hài\s+lòng)|(?:đứng\s+)?số\s+1\s+(?:tại|ở)\s+[^.,;\n]{2,40}/iu',
            'business_promise' => '/không\s+(?:phát\s+sinh(?:\s+thêm)?|có)\s+(?:bất\s+kỳ\s+)?(?:chi\s+phí\s+ẩn|phụ\s+phí\s+ẩn|chi\s+phí\s+ngoài\s+hợp\s+đồng)|cam\s+kết\s+không\s+phát\s+sinh\s+(?:chi\s+phí|phụ\s+phí)|(?:bồi\s+thường|hoàn\s+tiền)\s+100%|(?:giá\s+rẻ\s+nhất|cạnh\s+tranh\s+nhất)\s+(?:thị\s+trường|hiện\s+nay)|cam\s+kết\s+an\s+toàn\s+tuyệt\s+đối|phản\s+ứng\s+nhanh\s+trong\s+\d+\s+phút|báo\s+giá\s+(?:chi\s+tiết\s+)?trong\s+\d+\s+phút/iu',
        ];

        foreach ($patterns as $category => $regex) {
            if (preg_match_all($regex, $plainContent, $matches)) {
                foreach ($matches[0] as $match) {
                    $text = trim($match);
                    if ($text !== '') {
                        $claims[] = [
                            'text' => $text,
                            'category' => $category,
                            'source' => 'deterministic',
                        ];
                    }
                }
            }
        }

        // Kiểm tra các USP khai báo ở Brand Knowledge xuất hiện trong bài viết:
        // USP KHÔNG mặc nhiên là đã xác minh -> trích ra thành claim để code đối chiếu verified_claims.
        if ($brand && is_array($brand->unique_selling_points)) {
            foreach ($brand->unique_selling_points as $usp) {
                $uspText = trim((string) $usp);
                if (mb_strlen($uspText, 'UTF-8') < 6) {
                    continue;
                }
                if (mb_stripos($plainContent, $uspText, 0, 'UTF-8') !== false) {
                    $claims[] = [
                        'text' => $uspText,
                        'category' => 'usp',
                        'source' => 'deterministic_usp',
                    ];
                }
            }
        }

        return $claims;
    }

    /**
     * @return array{text: string, category: string, source: string}|null
     */
    protected function normalizeClaimItem(mixed $item, string $defaultSource): ?array
    {
        if (is_string($item) && trim($item) !== '') {
            return [
                'text' => trim($item),
                'category' => 'general',
                'source' => $defaultSource,
            ];
        }

        if (is_array($item)) {
            $text = trim((string) ($item['text'] ?? $item['claim'] ?? $item['quote'] ?? ''));
            if ($text === '') {
                return null;
            }

            return [
                'text' => $text,
                'category' => trim((string) ($item['category'] ?? 'general')) ?: 'general',
                'source' => trim((string) ($item['source'] ?? $defaultSource)) ?: $defaultSource,
            ];
        }

        return null;
    }

    /**
     * @param  array<int, array{text: string, category: string, source: string}>  $claims
     * @return array<int, array{text: string, category: string, source: string}>
     */
    protected function deduplicate(array $claims): array
    {
        $seen = [];
        $unique = [];

        foreach ($claims as $claim) {
            $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $claim['text'])), 'UTF-8');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $claim;
        }

        return $unique;
    }
}
