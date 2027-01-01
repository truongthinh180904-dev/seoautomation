<?php

namespace App\Services\Media;

use App\Services\AI\WorkspaceAIConfigService;
use App\Services\Article\ArticleMutationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StockImageSearchService
{
    /**
     * Danh sách giấy phép thương mại hợp lệ cho ảnh CC (Openverse / Wikimedia).
     *
     * @var array<int, string>
     */
    protected const ALLOWED_OPENVERSE_LICENSES = ['cc0', 'pdm', 'by', 'by-sa'];

    /**
     * Từ khóa nhận diện ảnh tư liệu lịch sử, kho lưu trữ, tranh vẽ, icon, bản đồ... phải loại bỏ.
     */
    protected const ARCHIVAL_OR_OFFTOPIC_PATTERN = '/\b(?:archives?|state\s+archives|national\s+archives|library\s+of\s+congress|museum|historical|historic|vintage|antique|retro|archival|black\s+and\s+white|monochrome|sepia|newspaper|manuscript|postcard|engraving|lithograph|woodcut|illustration|cartoon|clipart|vector|logo|icon|diagram|infographic|blueprint|map|screenshot|rail\s+dental|wartime|world\s+war|coast\s+guard|pentagon|capitol|white\s+house|memorial|monument|statue|cemetery|battlefield|navy|air\s+force|marines|army\s+base|headquarters\s+building|shrine|meiji|temple|pagoda|torii|gesetz|vermanlg|geprüft|bundesgesetz|car\s+dealership|auto\s+dealership|luxury\s+hotel|hotel\s+lobby|chandelier)\b|\b(?:18\d{2}|19\d{2}|200\d)\b/iu';

    /**
     * Chủ thể lạc đề phổ biến trên kho ảnh Stock (chỉ chấp nhận nếu chính truy vấn có nhắc tới).
     *
     * @var array<int, string>
     */
    protected const UNRELATED_SUBJECT_TERMS = [
        'dog', 'dogs', 'puppy', 'cat', 'cats', 'kitten', 'pet', 'pets',
        'parked', 'sports car', 'race car', 'motorcycle', 'bicycle', 'skateboard', 'car keys', 'dealership',
        'wedding', 'bride', 'groom', 'party', 'concert', 'cocktail', 'wine', 'beer',
        'beach', 'bikini', 'vacation', 'pizza', 'burger', 'dessert', 'selfie',
        'graffiti', 'tattoo', 'baby', 'toddler', 'rolling chair', 'rolling chairs', 'rolling chars',
        'shrine', 'temple', 'pagoda', 'sales value', 'sales chart', 'hotel lobby', 'german law',
        'rubber stamp', 'card reader', 'concrete wall', 'bearded', 'baseball cap', 'home office',
    ];

    /**
     * Từ quá chung chung (không đủ để một mình kết luận ảnh khớp chủ đề nếu truy vấn có từ chuyên biệt hơn).
     *
     * @var array<int, string>
     */
    protected const GENERIC_LOW_SIGNAL_TOKENS = [
        'building', 'buildings', 'office', 'room', 'person', 'people', 'man', 'woman',
        'city', 'street', 'business', 'work', 'interior', 'exterior', 'table', 'desk',
        'chair', 'chairs', 'hand', 'hands', 'team', 'group', 'service', 'services',
        'company', 'corporate', 'commercial', 'enterprise', 'vietnam', 'asian',
    ];

    /**
     * Từ dừng khi đánh giá độ liên quan giữa truy vấn và metadata ảnh.
     *
     * @var array<int, string>
     */
    protected const QUERY_STOPWORDS = [
        'the', 'and', 'for', 'with', 'from', 'that', 'this', 'into', 'over', 'after', 'before',
        'photo', 'image', 'picture', 'stock', 'modern', 'clean', 'professional', 'high', 'quality',
        'va', 'cua', 'cho', 'khi', 'sau', 'truoc', 'tai', 've', 'cach', 'huong', 'dan', 'la', 'gi',
        'tot', 'nhat', 'uy', 'tin', 'gia', 'bao', 'nhieu', 'chuan', 'khoa', 'hoc', 'moi', 'nam',
        'và', 'của', 'cho', 'khi', 'sau', 'trước', 'tại', 'về', 'cách', 'hướng', 'dẫn', 'là', 'gì',
        'tốt', 'nhất', 'uy', 'tín', 'giá', 'bao', 'nhiêu', 'chuẩn', 'khoa', 'học', 'mới', 'năm',
    ];

    public function search(string $query, int $limit, ?int $workspaceId = null): array
    {
        if (! config('ai.image_generation.stock.enabled', true) || $limit <= 0) {
            return [];
        }

        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $images = [];
        $images = array_merge($images, $this->searchPexels($query, $limit, $workspaceId));

        if (count($images) < $limit) {
            $images = array_merge($images, $this->searchUnsplash($query, $limit - count($images), $workspaceId));
        }

        // Free no-key Creative Commons API (Openverse by WordPress.org) — lọc chặt giấy phép thương mại + độ liên quan + loại ảnh tư liệu lịch sử
        if (count($images) < $limit) {
            $images = array_merge($images, $this->searchOpenverse($query, $limit - count($images)));
        }

        // Secondary free no-key fallback (Wikimedia Commons) — chỉ dùng khi Unsplash/Pexels/Openverse trả 0 ảnh
        if (empty($images)) {
            $images = array_merge($images, $this->searchWikimediaCommons($query, $limit));
        }

        $final = array_slice($this->uniqueByUrl($images), 0, $limit);

        Log::info('[StockImageSearch] Completed', [
            'query' => $query,
            'limit' => $limit,
            'returned_count' => count($final),
            'providers' => array_values(array_unique(array_column($final, 'provider'))),
        ]);

        return $final;
    }

    /**
     * Đánh giá ảnh ứng viên có đạt cả 3 tiêu chí:
     * 1. Không phải ảnh tư liệu lịch sử/lưu trữ/minh họa lạc đề.
     * 2. Giấy phép thương mại hợp lệ.
     * 3. Metadata (title/alt/description/tags) liên quan thực sự tới truy vấn.
     *
     * @param  array<string, mixed>  $candidate
     */
    public function isRelevantAndLicensed(array $candidate, string $query): bool
    {
        $url = trim((string) ($candidate['url'] ?? ''));
        if ($url === '' || ! str_starts_with($url, 'http')) {
            return false;
        }

        $license = strtolower(trim((string) ($candidate['license'] ?? '')));
        $provider = strtolower(trim((string) ($candidate['provider'] ?? '')));

        if (! $this->hasCommercialLicense($provider, $license)) {
            return false;
        }

        $title = trim((string) ($candidate['title'] ?? ''));
        $alt = trim((string) ($candidate['alt'] ?? ''));
        $description = trim((string) ($candidate['description'] ?? ''));
        $creator = trim((string) ($candidate['creator'] ?? ''));
        $tags = is_array($candidate['tags'] ?? null)
            ? implode(' ', array_map(fn ($t) => is_array($t) ? (string) ($t['name'] ?? $t['title'] ?? '') : (string) $t, $candidate['tags']))
            : (string) ($candidate['tags'] ?? '');

        $metaText = trim(implode(' ', array_filter([$title, $alt, $description, $creator, $tags])));

        // Chặn tuyệt đối ảnh tư liệu lịch sử, kho lưu trữ (ví dụ Queensland State Archives, 1946...), tranh vẽ, logo...
        if ($metaText !== '' && preg_match(self::ARCHIVAL_OR_OFFTOPIC_PATTERN, $metaText)) {
            return false;
        }

        if (preg_match(self::ARCHIVAL_OR_OFFTOPIC_PATTERN, $url)) {
            return false;
        }

        // Kiểm tra độ liên quan thực sự giữa truy vấn và metadata ảnh
        $queryTokens = $this->extractMeaningfulTokens($query);
        if (empty($queryTokens)) {
            return false;
        }

        $searchableMeta = mb_strtolower(trim(implode(' ', array_filter([$title, $alt, $description, $tags]))), 'UTF-8');
        if ($searchableMeta === '') {
            return false;
        }

        // Chặn chủ thể lạc đề (chó, mèo, xe đậu, tiệc tùng, ghế trống...) trừ khi chính truy vấn có nhắc tới
        $queryLower = mb_strtolower($query, 'UTF-8');
        foreach (self::UNRELATED_SUBJECT_TERMS as $term) {
            if (! str_contains($queryLower, $term) && preg_match('/\b'.preg_quote($term, '/').'\b/iu', $searchableMeta)) {
                return false;
            }
        }

        $matchedTokens = 0;
        $specificQueryTokens = [];
        $matchedSpecificTokens = 0;

        foreach ($queryTokens as $token) {
            $isSpecific = ! in_array($token, self::GENERIC_LOW_SIGNAL_TOKENS, true);
            if ($isSpecific) {
                $specificQueryTokens[] = $token;
            }

            if ($this->tokenMatchesText($token, $searchableMeta)) {
                $matchedTokens++;
                if ($isSpecific) {
                    $matchedSpecificTokens++;
                }
            }
        }

        // Nếu truy vấn có từ chuyên biệt (vd: security, guard, contract, training, cctv...) thì BẮT BUỘC phải khớp ít nhất 1 từ chuyên biệt
        // (không chấp nhận ảnh chỉ trúng 1 chữ chung chung như "building" hay "desk")
        if (! empty($specificQueryTokens) && $matchedSpecificTokens < 1) {
            return false;
        }

        // Nếu truy vấn dài (>= 3 từ có nghĩa), yêu cầu khớp tối thiểu 2 từ để tránh ảnh lạc ngữ cảnh
        if (count($queryTokens) >= 3) {
            return $matchedTokens >= 2;
        }

        return $matchedTokens >= 1;
    }

    /**
     * Làm sạch alt/caption để tuyệt đối không hiển thị tên file ảnh kỹ thuật trong bài viết.
     */
    public function sanitizeCaptionOrAlt(string $text, string $fallback = ''): string
    {
        $clean = ArticleMutationService::sanitizeMediaText($text);
        if ($clean !== '') {
            return $clean;
        }

        return ArticleMutationService::sanitizeMediaText($fallback);
    }

    protected function hasCommercialLicense(string $provider, string $license): bool
    {
        if (in_array($provider, ['pexels', 'unsplash'], true)) {
            return true;
        }

        if ($provider === 'openverse') {
            return in_array($license, self::ALLOWED_OPENVERSE_LICENSES, true);
        }

        if ($provider === 'wikimedia') {
            if ($license === '') {
                return false;
            }
            if (preg_match('/\b(nc|nd|non-commercial|noderivs|fair\s*use|copyrighted|all\s*rights\s*reserved)\b/i', $license)) {
                return false;
            }

            return (bool) preg_match('/\b(cc0|public\s*domain|pd|cc[\s\-]by(?:[\s\-]sa)?)\b/i', $license);
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    protected function extractMeaningfulTokens(string $text): array
    {
        $lower = mb_strtolower($text, 'UTF-8');
        preg_match_all('/[\p{L}\p{N}]{2,}/u', $lower, $matches);
        $tokens = [];

        foreach ($matches[0] ?? [] as $token) {
            if (in_array($token, self::QUERY_STOPWORDS, true)) {
                continue;
            }
            if (is_numeric($token)) {
                continue;
            }
            $tokens[] = $token;
        }

        return array_values(array_unique($tokens));
    }

    protected function tokenMatchesText(string $token, string $text): bool
    {
        if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($token, '/').'(?:s|es|ed|ing)?(?![\p{L}\p{N}])/iu', $text)) {
            return true;
        }

        // Hỗ trợ stem cơ bản cho các từ tiếng Anh thường gặp (dental/dentist, orthodontic/orthodontics...)
        if (mb_strlen($token, 'UTF-8') >= 5 && preg_match('/^[a-z]+$/', $token)) {
            $stem = substr($token, 0, min(6, strlen($token) - 1));
            if (strlen($stem) >= 4 && preg_match('/\b'.preg_quote($stem, '/').'[a-z]*\b/i', $text)) {
                return true;
            }
        }

        return false;
    }

    protected function searchPexels(string $query, int $limit, ?int $workspaceId = null): array
    {
        $key = app(WorkspaceAIConfigService::class)->resolveApiKey('pexels', $workspaceId)
            ?: (string) config('ai.image_generation.stock.pexels_api_key');
        if (! $key) {
            return [];
        }

        $response = Http::withOptions([
            'verify' => (bool) config('ai.http.verify_ssl', true),
        ])->timeout(30)
            ->withHeaders(['Authorization' => $key])
            ->get('https://api.pexels.com/v1/search', [
                'query' => $query,
                'per_page' => min(30, max(5, $limit * 3)),
                'orientation' => 'landscape',
            ]);

        if (! $response->successful()) {
            return [];
        }

        $results = [];
        foreach ((array) ($response->json('photos') ?? []) as $photo) {
            $url = data_get($photo, 'src.landscape') ?: data_get($photo, 'src.large') ?: data_get($photo, 'src.large2x');
            $rawAlt = trim((string) data_get($photo, 'alt', ''));
            $photographer = trim((string) data_get($photo, 'photographer', ''));

            $candidate = [
                'url' => $url,
                'title' => $rawAlt,
                'alt' => $rawAlt,
                'description' => $rawAlt,
                'creator' => $photographer,
                'license' => 'pexels',
                'provider' => 'pexels',
            ];

            if (! $this->isRelevantAndLicensed($candidate, $query)) {
                continue;
            }

            $cleanAlt = $this->sanitizeCaptionOrAlt($rawAlt, $query);
            $results[] = [
                'url' => $url,
                'alt' => $cleanAlt,
                'caption' => $photographer !== '' ? trim('Ảnh minh họa — '.$photographer.' (Pexels)') : '',
                'provider' => 'pexels',
                'license' => 'pexels',
                'credit' => data_get($photo, 'photographer_url'),
            ];

            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    protected function searchUnsplash(string $query, int $limit, ?int $workspaceId = null): array
    {
        $key = app(WorkspaceAIConfigService::class)->resolveApiKey('unsplash', $workspaceId)
            ?: (string) config('ai.image_generation.stock.unsplash_access_key');
        if (! $key) {
            return [];
        }

        $response = Http::withOptions([
            'verify' => (bool) config('ai.http.verify_ssl', true),
        ])->timeout(30)
            ->get('https://api.unsplash.com/search/photos', [
                'query' => $query,
                'per_page' => min(30, max(5, $limit * 3)),
                'orientation' => 'landscape',
                'content_filter' => 'high',
                'client_id' => $key,
            ]);

        if (! $response->successful()) {
            return [];
        }

        $results = [];
        foreach ((array) ($response->json('results') ?? []) as $photo) {
            $url = $this->optimizedUnsplashUrl(data_get($photo, 'urls.regular') ?: data_get($photo, 'urls.full'));
            $altDesc = trim((string) data_get($photo, 'alt_description', ''));
            $desc = trim((string) data_get($photo, 'description', ''));
            $creator = trim((string) data_get($photo, 'user.name', ''));
            $tags = (array) data_get($photo, 'tags', []);

            $candidate = [
                'url' => $url,
                'title' => $altDesc ?: $desc,
                'alt' => $altDesc,
                'description' => $desc,
                'creator' => $creator,
                'tags' => $tags,
                'license' => 'unsplash',
                'provider' => 'unsplash',
            ];

            if (! $this->isRelevantAndLicensed($candidate, $query)) {
                continue;
            }

            $cleanAlt = $this->sanitizeCaptionOrAlt($altDesc ?: $desc, $query);
            $results[] = [
                'url' => $url,
                'alt' => $cleanAlt,
                'caption' => $cleanAlt,
                'provider' => 'unsplash',
                'license' => 'unsplash',
                'credit' => data_get($photo, 'links.html'),
            ];

            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    protected function optimizedUnsplashUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $query = array_merge($query, [
            'fm' => 'jpg',
            'w' => (int) config('media.optimization.max_width', 1200),
            'q' => (int) config('media.optimization.jpeg_quality', 82),
            'fit' => 'max',
        ]);

        return ($parts['scheme'] ?? 'https').'://'
            .($parts['host'] ?? 'images.unsplash.com')
            .($parts['path'] ?? '')
            .'?'.http_build_query($query);
    }

    protected function uniqueByUrl(array $images): array
    {
        $seen = [];

        return array_values(array_filter($images, function (array $image) use (&$seen) {
            $url = $image['url'] ?? null;
            if (! $url || isset($seen[$url])) {
                return false;
            }

            $seen[$url] = true;

            return true;
        }));
    }

    protected function searchOpenverse(string $query, int $limit): array
    {
        try {
            $response = Http::withOptions([
                'verify' => (bool) config('ai.http.verify_ssl', true),
            ])->timeout(15)
                ->withHeaders(['User-Agent' => 'AuraSEO/1.0 (https://auraseo.vn)'])
                ->get('https://api.openverse.org/v1/images/', [
                    'q' => $query,
                    'page_size' => min(20, max(8, $limit * 4)),
                    'aspect_ratio' => 'wide',
                    'license_type' => 'commercial',
                    'category' => 'photograph',
                    'mature' => 'false',
                ]);

            if (! $response->successful()) {
                return [];
            }

            $results = [];
            foreach ((array) $response->json('results', []) as $item) {
                $url = trim((string) ($item['url'] ?? ''));
                if ($url === '' || ! str_starts_with($url, 'http')) {
                    continue;
                }

                // Bỏ qua SVG/GIF hoặc ảnh quá nhỏ
                $ext = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
                if (in_array($ext, ['svg', 'gif', 'bmp', 'tif', 'tiff'], true)) {
                    continue;
                }
                $width = (int) ($item['width'] ?? 0);
                if ($width > 0 && $width < 500) {
                    continue;
                }

                $rawTitle = trim((string) ($item['title'] ?? ''));
                $creator = trim((string) ($item['creator'] ?? ''));
                $license = strtolower(trim((string) ($item['license'] ?? '')));
                $tags = (array) ($item['tags'] ?? []);

                $candidate = [
                    'url' => $url,
                    'title' => $rawTitle,
                    'alt' => $rawTitle,
                    'description' => trim((string) ($item['source'] ?? '')),
                    'creator' => $creator,
                    'tags' => $tags,
                    'license' => $license,
                    'provider' => 'openverse',
                ];

                if (! $this->isRelevantAndLicensed($candidate, $query)) {
                    continue;
                }

                $cleanAlt = $this->sanitizeCaptionOrAlt($rawTitle, $query);

                $results[] = [
                    'url' => $url,
                    'alt' => $cleanAlt,
                    'caption' => $cleanAlt,
                    'provider' => 'openverse',
                    'license' => $license,
                    'credit' => (string) ($item['foreign_landing_url'] ?? 'https://openverse.org'),
                ];

                if (count($results) >= $limit) {
                    break;
                }
            }

            return $results;
        } catch (\Throwable) {
            return [];
        }
    }

    protected function searchWikimediaCommons(string $query, int $limit): array
    {
        try {
            $response = Http::withOptions([
                'verify' => (bool) config('ai.http.verify_ssl', true),
            ])->timeout(15)
                ->withHeaders(['User-Agent' => 'AuraSEO/1.0 (https://auraseo.local)'])
                ->get('https://commons.wikimedia.org/w/api.php', [
                    'action' => 'query',
                    'format' => 'json',
                    'generator' => 'search',
                    'gsrsearch' => $query.' filetype:bitmap',
                    'gsrnamespace' => 6,
                    'gsrlimit' => min(10, max(5, $limit * 3)),
                    'prop' => 'imageinfo',
                    'iiprop' => 'url|mime|extmetadata',
                    'iiurlwidth' => 1200,
                ]);

            if (! $response->successful()) {
                return [];
            }

            $pages = data_get($response->json(), 'query.pages', []);
            if (! is_array($pages)) {
                return [];
            }

            $results = [];
            foreach ($pages as $page) {
                $info = data_get($page, 'imageinfo.0', []);
                $mime = (string) ($info['mime'] ?? '');
                if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    continue;
                }
                $url = (string) ($info['thumburl'] ?? $info['url'] ?? '');
                if ($url === '') {
                    continue;
                }

                $rawTitle = preg_replace('/^File:/i', '', (string) ($page['title'] ?? '')) ?? '';
                $description = strip_tags((string) data_get($info, 'extmetadata.ImageDescription.value', ''));
                $license = strip_tags((string) data_get($info, 'extmetadata.LicenseShortName.value', ''));
                $artist = strip_tags((string) data_get($info, 'extmetadata.Artist.value', ''));

                $candidate = [
                    'url' => $url,
                    'title' => $rawTitle,
                    'alt' => $description ?: $rawTitle,
                    'description' => $description,
                    'creator' => $artist,
                    'license' => $license,
                    'provider' => 'wikimedia',
                ];

                if (! $this->isRelevantAndLicensed($candidate, $query)) {
                    continue;
                }

                $cleanAlt = $this->sanitizeCaptionOrAlt($description ?: $rawTitle, $query);

                $results[] = [
                    'url' => $url,
                    'alt' => $cleanAlt,
                    'caption' => $cleanAlt,
                    'provider' => 'wikimedia',
                    'license' => strtolower($license),
                    'credit' => (string) ($info['descriptionurl'] ?? 'https://commons.wikimedia.org'),
                ];

                if (count($results) >= $limit) {
                    break;
                }
            }

            return $results;
        } catch (\Throwable) {
            return [];
        }
    }
}
