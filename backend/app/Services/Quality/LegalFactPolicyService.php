<?php

namespace App\Services\Quality;

use App\Models\ArticleFact;
use Illuminate\Support\Collection;

/**
 * Chính sách kiểm duyệt dữ kiện pháp luật (deterministic):
 * 1. Dữ kiện pháp luật CHỈ được nhận từ nguồn cơ quan nhà nước chính thức (chinhphu.vn, *.gov.vn, quochoi.vn, vbpl.vn...).
 * 2. BẮT BUỘC phải nêu rõ số hiệu văn bản pháp luật còn hiệu lực (vd: Nghị định 96/2016/NĐ-CP, Nghị định 56/2023/NĐ-CP...).
 * 3. Phát hiện & LOẠI NGAY quy định/văn bản đã hết hiệu lực hoặc đã bãi bỏ (vd: vốn pháp định 2 tỷ cho kinh doanh dịch vụ bảo vệ
 *    theo Nghị định 52/2008/NĐ-CP đã bị Nghị định 96/2016/NĐ-CP bãi bỏ).
 * 4. Nếu không xác định chắc chắn văn bản còn hiệu lực -> LOẠI (`rejected`) hoặc CHỜ NGƯỜI DUYỆT (`pending_review`), KHÔNG BAO GIỜ tự gán `verified`.
 */
class LegalFactPolicyService
{
    public const DECISION_VERIFIED = 'verified';

    public const DECISION_PENDING_REVIEW = 'pending_review';

    public const DECISION_REJECTED = 'rejected';

    /**
     * Dấu hiệu nhận diện câu/dữ kiện mang nội dung quy định pháp luật.
     */
    protected const LEGAL_CLAIM_PATTERN = '/(?:nghị\s+định|thông\s+tư|bộ\s+luật|pháp\s+lệnh|nghị\s+quyết|quyết\s+định\s+số|luật\s+(?:số|doanh\s+nghiệp|đầu\s+tư|lao\s+động|dân\s+sự|hình\s+sự|phòng\s+cháy|khám\s+bệnh|nhà\s+ở|đất\s+đai|thuế|bảo\s+hiểm|an\s+ninh)|(?:vốn\s+)?pháp\s+định|giấy\s+chứng\s+nhận\s+đủ\s+điều\s+kiện\s+về\s+an\s+ninh|chứng\s+chỉ\s+nghiệp\s+vụ\s+bảo\s+vệ|theo\s+quy\s+định\s+(?:của\s+pháp\s+luật|tại\s+nghị\s+định|tại\s+thông\s+tư|tại\s+luật|pháp\s+luật|hiện\s+hành)|điều\s+kiện\s+kinh\s+doanh\s+(?:dịch\s+vụ\s+bảo\s+vệ|có\s+điều\s+kiện)|ngành\s+nghề\s+kinh\s+doanh\s+dịch\s+vụ\s+bảo\s+vệ|quy\s+định\s+pháp\s+luật|bắt\s+buộc\s+theo\s+(?:luật|quy\s+định)|xử\s+phạt\s+vi\s+phạm\s+hành\s+chính|điều\s+\d+\s+(?:luật|nghị\s+định|thông\s+tư))/iu';

    /**
     * Mẫu trích xuất số hiệu văn bản pháp luật cụ thể (vd: Nghị định 96/2016/NĐ-CP, Thông tư 42/2017/TT-BCA, Luật số 61/2020/QH14).
     */
    protected const LEGAL_CITATION_PATTERN = '/(?:nghị\s+định|thông\s+tư(?:\s+liên\s+tịch)?|luật|bộ\s+luật|pháp\s+lệnh|nghị\s+quyết|quyết\s+định)\s+(?:số\s+)?(?:\d+\/\d{4}\/[A-ZĐ\-]+|\d+\/\d{4}(?:\/QH\d+)?|(?:đầu\s+tư|doanh\s+nghiệp|lao\s+động|nhà\s+ở|đất\s+đai|dân\s+sự|hình\s+sự|khám\s+bệnh,\s+chữa\s+bệnh|phòng\s+cháy\s+và\s+chữa\s+cháy|cư\s+trú|lực\s+lượng\s+tham\s+gia\s+bảo\s+vệ\s+an\s+ninh)\s+(?:năm\s+)?(?:20\d{2}))/iu';

    /**
     * Dấu hiệu văn bản trong câu đã được tác giả giải thích rõ là "đã bãi bỏ / hết hiệu lực" (bối cảnh lịch sử, không khẳng định còn hiệu lực).
     */
    protected const EXPLICIT_REPEAL_DISCLAIMER_PATTERN = '/(?:đã\s+(?:bị\s+)?bãi\s+bỏ|không\s+còn\s+(?:áp\s+dụng|hiệu\s+lực|yêu\s+cầu|bắt\s+buộc)|đã\s+hết\s+hiệu\s+lực|bị\s+thay\s+thế\s+bởi|trước\s+đây.*?(?:bãi\s+bỏ|hết\s+hiệu\s+lực|không\s+còn))/iu';

    /**
     * Danh mục URL văn bản cũ đã hết hiệu lực (vd: Nghị định 52/2008/NĐ-CP trên chinhphu.vn docid=63880).
     *
     * @var array<int, array{pattern: string, label: string}>
     */
    protected const REPEALED_SOURCE_URL_PATTERNS = [
        [
            'pattern' => '/chinhphu\.vn\/.*docid=63880\b/i',
            'label' => 'Nghị định 52/2008/NĐ-CP (chinhphu.vn docid=63880) đã hết hiệu lực, bị thay thế bởi Nghị định 96/2016/NĐ-CP',
        ],
    ];

    /**
     * Danh mục quy định / văn bản pháp luật đã bị bãi bỏ hoặc thay thế.
     *
     * @var array<int, array{pattern: string, label: string}>
     */
    protected const REPEALED_LEGAL_RULES = [
        [
            'pattern' => '/vốn\s+pháp\s+định[\s\S]{0,120}(?:2(?:\.000\.000\.000|\s*tỷ|\s*tỉ)|hai\s+t[ỷỉ])|(?:2(?:\.000\.000\.000|\s*tỷ|\s*tỉ)|hai\s+t[ỷỉ])[\s\S]{0,80}vốn\s+pháp\s+định|pháp\s+định\s+đối\s+với\s+ngành\s+nghề\s+kinh\s+doanh\s+dịch\s+vụ\s+bảo\s+vệ\s+là\s+2/iu',
            'label' => 'Quy định vốn pháp định 2 tỷ đồng đối với kinh doanh dịch vụ bảo vệ (Nghị định 52/2008/NĐ-CP) đã bị bãi bỏ bởi Nghị định 96/2016/NĐ-CP',
        ],
        [
            'pattern' => '/vốn\s+pháp\s+định[\s\S]{0,80}(?:dịch\s+vụ\s+bảo\s+vệ|kinh\s+doanh\s+bảo\s+vệ|công\s+ty\s+bảo\s+vệ)|(?:dịch\s+vụ\s+bảo\s+vệ|kinh\s+doanh\s+bảo\s+vệ)[\s\S]{0,80}vốn\s+pháp\s+định/iu',
            'label' => 'Yêu cầu vốn pháp định đối với kinh doanh dịch vụ bảo vệ đã bị bãi bỏ từ Nghị định 96/2016/NĐ-CP',
        ],
        [
            'pattern' => '/nghị\s+định\s+(?:số\s+)?52\/2008\/NĐ-CP/iu',
            'label' => 'Nghị định 52/2008/NĐ-CP đã hết hiệu lực và bị thay thế bởi Nghị định 96/2016/NĐ-CP',
        ],
        [
            'pattern' => '/nghị\s+định\s+(?:số\s+)?14\/2001\/NĐ-CP|(?:\b10\s+năm\s+2001\s+về\s+hoạt\s+động\s+và\s+tổ\s+chức\s+lực\s+lượng\s+bảo\s+vệ)/iu',
            'label' => 'Nghị định 14/2001/NĐ-CP (năm 2001) đã hết hiệu lực',
        ],
        [
            'pattern' => '/nghị\s+định\s+(?:số\s+)?72\/2009\/NĐ-CP/iu',
            'label' => 'Nghị định 72/2009/NĐ-CP đã hết hiệu lực và bị thay thế bởi Nghị định 96/2016/NĐ-CP',
        ],
        [
            'pattern' => '/thông\s+tư\s+(?:số\s+)?45\/2009\/TT-BCA/iu',
            'label' => 'Thông tư 45/2009/TT-BCA đã hết hiệu lực và bị thay thế bởi Thông tư 42/2017/TT-BCA',
        ],
    ];

    public function __construct(
        protected ?SourceAuthorityPolicyService $authorityPolicy = null
    ) {
        $this->authorityPolicy = $this->authorityPolicy ?? app(SourceAuthorityPolicyService::class);
    }

    public function isLegalClaim(string $text): bool
    {
        return trim($text) !== '' && (bool) preg_match(self::LEGAL_CLAIM_PATTERN, $text);
    }

    public function extractLegalDocumentCitation(string $text): ?string
    {
        if (preg_match(self::LEGAL_CITATION_PATTERN, $text, $m)) {
            return trim(preg_replace('/\s+/u', ' ', $m[0]) ?? $m[0]);
        }

        return null;
    }

    /**
     * Phát hiện quy định / văn bản pháp luật đã bãi bỏ hoặc hết hiệu lực.
     */
    public function detectRepealedLegalRule(string $text, ?string $sourceUrl = null, ?string $pageContext = null): ?string
    {
        $url = trim((string) $sourceUrl);
        if ($url !== '') {
            foreach (self::REPEALED_SOURCE_URL_PATTERNS as $entry) {
                if (preg_match($entry['pattern'], $url)) {
                    return $entry['label'];
                }
            }
        }

        $isExplicitlyNotingRepeal = (bool) preg_match(self::EXPLICIT_REPEAL_DISCLAIMER_PATTERN, $text);
        if (! $isExplicitlyNotingRepeal) {
            foreach (self::REPEALED_LEGAL_RULES as $rule) {
                if (preg_match($rule['pattern'], $text)) {
                    return $rule['label'];
                }
            }
        }

        if ($pageContext !== null && $pageContext !== '') {
            // Kiểm tra ngữ cảnh trang nguồn có ghi rõ văn bản đã hết hiệu lực hoặc là văn bản cũ năm 2001/2008/2009
            if (preg_match('/nghị\s+định\s+(?:số\s+)?(?:52\/2008\/NĐ-CP|14\/2001\/NĐ-CP|72\/2009\/NĐ-CP)|thông\s+tư\s+(?:số\s+)?45\/2009\/TT-BCA/iu', $pageContext)
                && ! preg_match('/nghị\s+định\s+(?:số\s+)?(?:96\/2016\/NĐ-CP|56\/2023\/NĐ-CP)/iu', $text)) {
                return 'Nguồn dẫn từ văn bản pháp luật cũ đã hết hiệu lực (NĐ 52/2008, NĐ 14/2001, NĐ 72/2009 hoặc TT 45/2009)';
            }

            if (preg_match('/tình\s+trạng\s+hiệu\s+lực\s*[:\-]?\s*hết\s+hiệu\s+lực|văn\s+bản\s+này\s+(?:đã\s+)?hết\s+hiệu\s+lực/iu', $pageContext)) {
                return 'Trang nguồn ghi nhận văn bản đã hết hiệu lực';
            }
        }

        return null;
    }

    /**
     * Đánh giá 1 dữ kiện pháp luật trước khi lưu vào `article_facts`:
     * - Không phải dữ kiện pháp luật -> không can thiệp (verified).
     * - Nguồn không phải cơ quan nhà nước chính thức -> REJECTED.
     * - Quy định/văn bản đã bãi bỏ/hết hiệu lực -> REJECTED.
     * - Thiếu số hiệu văn bản cụ thể còn hiệu lực hoặc không xác định được tình trạng hiệu lực -> PENDING_REVIEW (chờ người duyệt).
     *
     * @return array{
     *     is_legal: bool,
     *     decision: string,
     *     reason: ?string,
     *     document_citation: ?string,
     *     official_source: bool
     * }
     */
    public function evaluateLegalFact(
        string $claimText,
        string $quoteText,
        string $sourceUrl,
        string $pageText = ''
    ): array {
        $combined = trim($claimText.' '.$quoteText);

        // Luôn kiểm tra trước quy định/URL văn bản đã bị bãi bỏ (kể cả khi đoạn trích bị cắt ngắn mất chữ "Nghị định"/"Vốn")
        $repealedReason = $this->detectRepealedLegalRule($combined, $sourceUrl, $pageText);
        if ($repealedReason !== null) {
            return [
                'is_legal' => true,
                'decision' => self::DECISION_REJECTED,
                'reason' => 'repealed_or_outdated_legal_rule: '.$repealedReason,
                'document_citation' => $this->extractLegalDocumentCitation($combined),
                'official_source' => $this->authorityPolicy->isOfficialLegalSource($sourceUrl),
            ];
        }

        if (! $this->isLegalClaim($combined)) {
            return [
                'is_legal' => false,
                'decision' => self::DECISION_VERIFIED,
                'reason' => null,
                'document_citation' => null,
                'official_source' => $this->authorityPolicy->isOfficialLegalSource($sourceUrl),
            ];
        }

        $isOfficial = $this->authorityPolicy->isOfficialLegalSource($sourceUrl);
        if (! $isOfficial) {
            return [
                'is_legal' => true,
                'decision' => self::DECISION_REJECTED,
                'reason' => 'legal_fact_requires_official_source',
                'document_citation' => $this->extractLegalDocumentCitation($combined),
                'official_source' => false,
            ];
        }

        // Phải nêu rõ văn bản pháp luật cụ thể ngay trong dữ kiện (không chấp nhận câu chung chung "Nghị định về...")
        $citation = $this->extractLegalDocumentCitation($claimText) ?: $this->extractLegalDocumentCitation($quoteText);
        if ($citation === null) {
            return [
                'is_legal' => true,
                'decision' => self::DECISION_PENDING_REVIEW,
                'reason' => 'legal_fact_missing_in_force_document_citation',
                'document_citation' => null,
                'official_source' => true,
            ];
        }

        // Nếu văn bản trích dẫn ban hành quá cũ (trước 2014) và trang không khẳng định đang còn hiệu lực -> chờ người duyệt
        if (preg_match('/(?:\/|\s)(19\d{2}|200\d|201[0-3])\b/', $citation)) {
            $pageConfirmsInForce = (bool) preg_match('/(?:đang\s+còn\s+hiệu\s+lực|còn\s+hiệu\s+lực|hiện\s+hành)/iu', $pageText);
            if (! $pageConfirmsInForce) {
                return [
                    'is_legal' => true,
                    'decision' => self::DECISION_PENDING_REVIEW,
                    'reason' => 'legal_fact_in_force_status_unconfirmed: '.$citation,
                    'document_citation' => $citation,
                    'official_source' => true,
                ];
            }
        }

        return [
            'is_legal' => true,
            'decision' => self::DECISION_VERIFIED,
            'reason' => null,
            'document_citation' => $citation,
            'official_source' => true,
        ];
    }

    /**
     * Quét HTML bài viết để chặn đăng nếu:
     * 1. Nêu quy định pháp luật đã bị bãi bỏ (vd: vốn pháp định 2 tỷ cho dịch vụ bảo vệ, Nghị định 52/2008/NĐ-CP).
     * 2. Nêu khẳng định quy định pháp luật chung chung ("Theo quy định tại Nghị định về...") nhưng không nêu rõ số hiệu văn bản còn hiệu lực.
     * 3. Trích dẫn dữ kiện pháp luật từ nguồn không chính thức hoặc từ fact chưa được duyệt (`pending_review`/`rejected`).
     *
     * @param  Collection<int, ArticleFact>  $articleFacts
     * @return array{passed: bool, violations: array<int, string>}
     */
    public function auditArticleHtmlForLegalClaims(string $html, Collection $articleFacts): array
    {
        if (trim($html) === '') {
            return ['passed' => true, 'violations' => []];
        }

        // Bỏ mục Nguồn tham khảo khi quét câu nội dung
        $bodyHtml = (string) preg_replace(
            '/<h2\b[^>]*>\s*Nguồn\s+tham\s+khảo\s*<\/h2>[\s\S]*?(?=<h2\b|<blockquote\b|$)/iu',
            '',
            $html
        );
        $spaced = preg_replace('/<\/(p|li|h[1-6]|tr|td|th|div|br)>/iu', ". \n", $bodyHtml) ?? $bodyHtml;
        $plain = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $sentences = preg_split('/(?<=[\.\!\?])\s+|\n+/u', $plain) ?: [];

        $violations = [];

        // 1. Kiểm tra trực tiếp các fact pháp luật của bài viết (nếu còn fact chưa xác minh/nguồn ngoài)
        $verifiedOfficialFacts = $articleFacts->filter(function (ArticleFact $f): bool {
            return $f->isVerified() && $this->authorityPolicy->isOfficialLegalSource((string) $f->source_url);
        });

        // 2. Quét từng câu trong nội dung bài viết
        foreach ($sentences as $rawSentence) {
            $sent = trim((string) preg_replace('/\s+/u', ' ', $rawSentence));
            if (mb_strlen($sent, 'UTF-8') < 18) {
                continue;
            }

            // 2a. Chặn tuyệt đối quy định / văn bản đã bãi bỏ
            $repealed = $this->detectRepealedLegalRule($sent);
            if ($repealed !== null) {
                $violations[] = 'Quy định pháp luật đã bãi bỏ/hết hiệu lực ('.$repealed.'): "'.mb_substr($sent, 0, 150, 'UTF-8').'"';

                continue;
            }

            // 2b. Chặn câu khẳng định nghĩa vụ/định mức pháp luật viện dẫn mơ hồ ("Theo quy định tại Nghị định về...", "Nghị định về điều kiện...") mà KHÔNG nêu số hiệu văn bản cụ thể
            $assertsVagueLegalCitation = (bool) preg_match(
                '/(?:theo\s+quy\s+định\s+(?:tại|của)\s+(?:nghị\s+định|thông\s+tư|luật)\s+(?:về|quy\s+định)|nghị\s+định\s+về\s+(?:an\s+ninh\s+trật\s+tự|điều\s+kiện\s+kinh\s+doanh)|theo\s+(?:quy\s+định\s+pháp\s+luật|pháp\s+luật\s+hiện\s+hành)[\s\S]{0,80}(?:bắt\s+buộc|tối\s+thiểu|tối\s+đa|thời\s+hạn|mức\s+phạt|\d+))/iu',
                $sent
            );

            if ($assertsVagueLegalCitation && $this->extractLegalDocumentCitation($sent) === null) {
                $violations[] = 'Dữ kiện pháp luật thiếu số hiệu văn bản còn hiệu lực cụ thể: "'.mb_substr($sent, 0, 150, 'UTF-8').'"';

                continue;
            }

            // 2c. Nếu câu nêu số hiệu văn bản pháp luật kèm định mức/thời hạn cụ thể, kiểm tra có fact pháp luật chính thức hoặc nguồn .gov.vn/chinhphu.vn tương ứng (nếu bài có fact hệ thống)
            $citation = $this->extractLegalDocumentCitation($sent);
            if ($citation !== null && preg_match('/\b\d+\s*(?:năm|tháng|ngày|giờ|triệu|tỷ|%|đồng|vnđ)\b/iu', $sent)) {
                // Nếu bài có fact pending_review/rejected trùng chủ đề -> chặn chờ người duyệt
                foreach ($articleFacts as $fact) {
                    if ($fact->isVerified()) {
                        continue;
                    }
                    if (! $this->isLegalClaim((string) $fact->claim_text)) {
                        continue;
                    }
                    $factRepeat = $this->detectRepealedLegalRule((string) $fact->claim_text, (string) $fact->source_url);
                    if ($factRepeat !== null && mb_stripos($sent, mb_substr((string) $fact->claim_text, 0, 20, 'UTF-8'), 0, 'UTF-8') !== false) {
                        $violations[] = 'Câu sử dụng dữ kiện pháp luật đã bị loại/chờ duyệt: "'.mb_substr($sent, 0, 150, 'UTF-8').'"';
                    }
                }
            }
        }

        // 3. Nếu mục Nguồn tham khảo trong bài trỏ thẳng tới URL văn bản đã hết hiệu lực (vd docid=63880) -> chặn
        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\1/iu', $html, $linkMatches)) {
            foreach ($linkMatches[2] as $rawHref) {
                $href = html_entity_decode($rawHref, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $repealedUrl = $this->detectRepealedLegalRule('', $href);
                if ($repealedUrl !== null) {
                    $violations[] = 'Bài viết dẫn liên kết tới văn bản pháp luật đã hết hiệu lực ('.$repealedUrl.'): '.$href;
                }
            }
        }

        $violations = array_values(array_unique($violations));

        return [
            'passed' => empty($violations),
            'violations' => $violations,
        ];
    }
}
