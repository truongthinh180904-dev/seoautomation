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
}
