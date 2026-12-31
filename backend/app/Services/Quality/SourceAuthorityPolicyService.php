<?php

namespace App\Services\Quality;

/**
 * Chính sách xếp hạng độ uy tín nguồn và loại bỏ mạng xã hội / video không đủ chuẩn kiểm chứng y khoa & SEO.
 *
 * Nguyên tắc:
 * - Loại tuyệt đối Facebook, YouTube, TikTok, Instagram, X/Twitter, Pinterest, Reddit, Threads.
 * - Ưu tiên Tier 1: cơ quan nhà nước (.gov/.gov.vn), tổ chức y tế/chuyên ngành (.org/.edu), bệnh viện chính thống.
 * - Tier 2: cổng thông tin y tế/nhà thuốc/chuyên môn uy tín.
 * - Tier 3: các nguồn web độc lập hợp lệ khác.
 */
class SourceAuthorityPolicyService
{
    /**
     * Các tên miền mạng xã hội / video bị loại khỏi nguồn thu thập `article_facts` và mục "Nguồn tham khảo".
     *
     * @var array<int, string>
     */
    protected const EXCLUDED_DOMAINS = [
        'facebook.com',
        'fb.com',
        'fb.watch',
        'youtube.com',
        'youtu.be',
        'tiktok.com',
        'instagram.com',
        'twitter.com',
        'x.com',
        'pinterest.com',
        'reddit.com',
        'threads.net',
    ];

    /**
     * Các cổng thông tin y tế / chuyên môn uy tín (Tier 2).
     *
     * @var array<int, string>
     */
    protected const TIER_2_DOMAINS = [
        'youmed.vn',
        'medlatec.vn',
        'nhathuoclongchau.com.vn',
        'hellobacsi.com',
        'suckhoedoisong.vn',
        'healthline.com',
        'webmd.com',
        'clevelandclinic.org',
        'nhs.uk',
    ];

    public function extractDomain(string $urlOrDomain): string
    {
        $raw = trim($urlOrDomain);
        if ($raw === '') {
            return '';
        }

        $host = str_contains($raw, '://') ? (string) parse_url($raw, PHP_URL_HOST) : $raw;
        $host = strtolower(trim($host));

        return (string) preg_replace('/^(?:www|m|mobile)\./i', '', $host);
    }

    public function isExcludedDomain(string $urlOrDomain): bool
    {
        $domain = $this->extractDomain($urlOrDomain);
        if ($domain === '') {
            return true;
        }

        foreach (self::EXCLUDED_DOMAINS as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Xếp hạng độ tin cậy nguồn: 1 = cao nhất (bệnh viện, cơ quan nhà nước, đại học, hiệp hội), 2 = cổng y tế uy tín, 3 = web thường.
     */
    public function authorityTier(string $urlOrDomain): int
    {
        $domain = $this->extractDomain($urlOrDomain);
        if ($domain === '' || $this->isExcludedDomain($domain)) {
            return 99;
        }

        // Tier 1: Cơ quan nhà nước, tổ chức quốc tế/chuyên ngành, trường đại học, bệnh viện chính thống
        if (
            str_ends_with($domain, '.gov.vn')
            || str_ends_with($domain, '.gov')
            || str_ends_with($domain, '.edu.vn')
            || str_ends_with($domain, '.edu')
            || str_ends_with($domain, '.org.vn')
            || str_ends_with($domain, '.org')
            || in_array($domain, ['who.int', 'moh.gov.vn', 'cdc.gov', 'nih.gov', 'mayoclinic.org', 'ada.org', 'vinmec.com', 'tamanhhospital.vn', 'bachmai.gov.vn', 'bvdaihoc.com.vn'], true)
            || preg_match('/(?:^|\.)(?:benhvien[a-z0-9\-]*|bv[a-z0-9\-]+|[a-z0-9\-]*hospital[a-z0-9\-]*|ranghammat[a-z0-9\-]*)\./i', $domain.'.')
        ) {
            return 1;
        }

        // Tier 2: Cổng thông tin y tế, nhà thuốc lớn, báo sức khỏe chính thống
        foreach (self::TIER_2_DOMAINS as $t2) {
            if ($domain === $t2 || str_ends_with($domain, '.'.$t2)) {
                return 2;
            }
        }

        return 3;
    }

    public function authorityLabel(string $urlOrDomain): string
    {
        return match ($this->authorityTier($urlOrDomain)) {
            1 => 'Cơ quan chính thức / Bệnh viện',
            2 => 'Cổng y tế chuyên môn',
            default => 'Nguồn tham khảo độc lập',
        };
    }

    /**
     * Kiểm tra nguồn có phải cổng thông tin pháp luật / cơ quan nhà nước CHÍNH THỨC hay không.
     * Dữ kiện pháp luật CHỈ được chấp nhận từ các cổng chính thức này (KHÔNG nhận blog, báo tư nhân, web thương mại).
     */
    public function isOfficialLegalSource(string $urlOrDomain): bool
    {
        $domain = $this->extractDomain($urlOrDomain);
        if ($domain === '' || $this->isExcludedDomain($domain)) {
            return false;
        }

        if (str_ends_with($domain, '.gov.vn') || str_ends_with($domain, '.gov')) {
            return true;
        }

        $officialLegalHosts = [
            'chinhphu.vn',
            'quochoi.vn',
            'vbpl.vn',
            'toaan.gov.vn',
            'vksndtc.gov.vn',
            'mps.gov.vn',
            'moj.gov.vn',
            'moh.gov.vn',
            'molisa.gov.vn',
            'mof.gov.vn',
            'moit.gov.vn',
            'mic.gov.vn',
            'dichvucong.gov.vn',
        ];

        foreach ($officialLegalHosts as $host) {
            if ($domain === $host || str_ends_with($domain, '.'.$host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lọc bỏ domain bị cấm (Facebook, YouTube...) và sắp xếp nguồn theo thứ tự ưu tiên độ uy tín (Tier 1 -> Tier 2 -> Tier 3).
     *
     * @param  array<int, array<string, mixed>>  $sources
     * @return array<int, array<string, mixed>>
     */
    public function filterAndPrioritize(array $sources): array
    {
        $filtered = [];
        foreach (array_values($sources) as $idx => $src) {
            $url = trim((string) ($src['url'] ?? ''));
            if ($url === '' || $this->isExcludedDomain($url)) {
                continue;
            }

            $src['authority_tier'] = $this->authorityTier($url);
            $filtered[] = ['idx' => $idx, 'tier' => $src['authority_tier'], 'item' => $src];
        }

        usort($filtered, static function (array $a, array $b): int {
            if ($a['tier'] !== $b['tier']) {
                return $a['tier'] <=> $b['tier'];
            }

            return $a['idx'] <=> $b['idx'];
        });

        return array_map(static fn (array $row) => $row['item'], $filtered);
    }

    /**
     * Nhận diện website đối thủ theo NGÀNH NGHỀ của website/doanh nghiệp (không phụ thuộc danh sách SERP).
     *
     * Nguyên tắc:
     * - KHÔNG bao giờ đánh dấu nguồn Tier 1 chính thức (.gov, .gov.vn, .edu, .org, chinhphu.vn, bệnh viện công) là đối thủ.
     * - KHÔNG đánh dấu chính domain của doanh nghiệp.
     * - Kiểm tra tín hiệu ngành nghề từ website.niche, brand.primary_industry, product_catalog so với domain/URL/title nguồn.
     */
    public function isIndustryCompetitor(
        string $url,
        string $title = '',
        ?string $ownDomainOrUrl = null,
        ?string $websiteNiche = null,
        ?string $primaryIndustry = null,
        array $productCatalog = []
    ): bool {
        $domain = $this->extractDomain($url);
        if ($domain === '') {
            return false;
        }

        // Không đánh dấu chính website của doanh nghiệp
        $ownDomain = $ownDomainOrUrl ? $this->extractDomain($ownDomainOrUrl) : '';
        if ($ownDomain !== '' && $domain === $ownDomain) {
            return false;
        }

        // Cơ quan nhà nước, cổng pháp luật chính thức, trường học, tổ chức quốc tế (Tier 1) không phải đối thủ
        if ($this->authorityTier($url) === 1 || in_array($domain, ['chinhphu.vn', 'tphcm.chinhphu.vn', 'luatvietnam.vn', 'thuvienphapluat.vn'], true)) {
            return false;
        }

        $industryCorpus = mb_strtolower(trim(implode(' ', array_filter([
            (string) $websiteNiche,
            (string) $primaryIndustry,
            ...array_map(static fn ($p) => is_array($p) ? (string) ($p['name'] ?? '') : (string) $p, $productCatalog),
        ]))), 'UTF-8');

        if ($industryCorpus === '') {
            return false;
        }

        $targetText = mb_strtolower(trim($domain.' '.(string) parse_url($url, PHP_URL_PATH).' '.$title), 'UTF-8');

        // Bộ nhận diện đối thủ theo từng nhóm ngành phổ biến
        $industryRules = [
            'security' => [
                'niche_pattern' => '/bảo\s+vệ|an\s+ninh|vệ\s+sĩ|security/u',
                'competitor_domain_or_path' => '/baove|bao-ve|vesi|ve-si|security|securitas|anninh|an-ninh|canhve|canh-ve/i',
                'competitor_title' => '/(?:công\s+ty|dịch\s+vụ|bảng\s+giá|báo\s+giá|cho\s+thuê)\s+(?:dịch\s+vụ\s+)?(?:bảo\s+vệ|vệ\s+sĩ)/u',
            ],
            'dental' => [
                'niche_pattern' => '/nha\s+khoa|răng\s+hàm\s+mặt|niềng\s+răng|implant|dental/u',
                'competitor_domain_or_path' => '/nhakhoa|nha-khoa|dental|rangsu|rang-su|niengrang|nieng-rang|implant/i',
                'competitor_title' => '/(?:nha\s+khoa|phòng\s+khám\s+răng|bảng\s+giá\s+(?:niềng\s+răng|bọc\s+răng\s+sứ|implant))/u',
            ],
            'beauty_spa' => [
                'niche_pattern' => '/thẩm\s+mỹ|spa|làm\s+đẹp|da\s+liễu/u',
                'competitor_domain_or_path' => '/thammy|tham-my|spa|beauty|skincare|dalieu/i',
                'competitor_title' => '/(?:thẩm\s+mỹ\s+viện|bệnh\s+viện\s+thẩm\s+mỹ|bảng\s+giá\s+spa)/u',
            ],
            'logistics_moving' => [
                'niche_pattern' => '/vận\s+tải|logistics|chuyển\s+nhà|giao\s+nhận/u',
                'competitor_domain_or_path' => '/vantai|van-tai|logistics|chuyennha|chuyen-nha|vanchuyen/i',
                'competitor_title' => '/(?:công\s+ty|dịch\s+vụ|báo\s+giá)\s+(?:vận\s+tải|chuyển\s+nhà|logistics)/u',
            ],
            'construction_interior' => [
                'niche_pattern' => '/xây\s+dựng|nội\s+thất|kiến\s+trúc|sửa\s+nhà/u',
                'competitor_domain_or_path' => '/xaydung|xay-dung|noithat|noi-that|kientruc|suanha/i',
                'competitor_title' => '/(?:công\s+ty|dịch\s+vụ|báo\s+giá)\s+(?:xây\s+dựng|thiết\s+kế\s+nội\s+thất|sửa\s+nhà)/u',
            ],
            'cleaning_pest' => [
                'niche_pattern' => '/vệ\s+sinh\s+công\s+nghiệp|giúp\s+việc|diệt\s+côn\s+trùng|diệt\s+mối/u',
                'competitor_domain_or_path' => '/vesinh|ve-sinh|dietmoi|diet-moi|pestcontrol|giupviec/i',
                'competitor_title' => '/(?:dịch\s+vụ|bảng\s+giá)\s+(?:vệ\s+sinh\s+công\s+nghiệp|diệt\s+mối|diệt\s+côn\s+trùng)/u',
            ],
        ];

        foreach ($industryRules as $rule) {
            if (! preg_match($rule['niche_pattern'], $industryCorpus)) {
                continue;
            }
            if (
                preg_match($rule['competitor_domain_or_path'], $domain.' '.(string) parse_url($url, PHP_URL_PATH))
                || ($title !== '' && preg_match($rule['competitor_title'], mb_strtolower($title, 'UTF-8')))
            ) {
                return true;
            }
        }

        // Fallback động cho mọi ngành khác: nếu domain thương mại (Tier 3) có trang báo giá/dịch vụ trùng cụm từ ngành của trang
        if ($this->authorityTier($url) >= 3) {
            $isCommercialServicePage = (bool) preg_match('/bao-gia|bang-gia|dich-vu|cong-ty|cho-thue|pricing|service/i', $targetText);
            if ($isCommercialServicePage) {
                $nichePhrases = array_values(array_filter(
                    preg_split('/[&,|\/\-]+/u', $industryCorpus) ?: [],
                    static fn (string $p): bool => mb_strlen(trim($p), 'UTF-8') >= 6
                ));
                foreach ($nichePhrases as $phrase) {
                    $p = trim($phrase);
                    if ($p !== '' && str_contains($targetText, $p)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
