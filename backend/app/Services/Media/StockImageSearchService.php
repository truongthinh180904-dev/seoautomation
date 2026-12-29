<?php

namespace App\Services\Media;

use App\Services\AI\WorkspaceAIConfigService;
use Illuminate\Support\Facades\Http;

class StockImageSearchService
{
    public function search(string $query, int $limit, ?int $workspaceId = null): array
    {
        if (! config('ai.image_generation.stock.enabled', true) || $limit <= 0) {
            return [];
        }

        $images = [];
        $images = array_merge($images, $this->searchPexels($query, $limit, $workspaceId));

        if (count($images) < $limit) {
            $images = array_merge($images, $this->searchUnsplash($query, $limit - count($images), $workspaceId));
        }

        // Free no-key Creative Commons API (Openverse by WordPress.org) — reliable real photos at $0 cost
        if (count($images) < $limit) {
            $images = array_merge($images, $this->searchOpenverse($query, $limit - count($images)));
        }

        // Secondary free no-key fallback (Wikimedia Commons)
        if (count($images) < $limit) {
            $images = array_merge($images, $this->searchWikimediaCommons($query, $limit - count($images)));
        }

        return array_slice($this->uniqueByUrl($images), 0, $limit);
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
                'per_page' => min(30, max(1, $limit)),
                'orientation' => 'landscape',
            ]);

        if (! $response->successful()) {
            return [];
        }

        return collect($response->json('photos') ?? [])
            ->map(fn (array $photo) => [
                'url' => data_get($photo, 'src.landscape') ?: data_get($photo, 'src.large') ?: data_get($photo, 'src.large2x'),
                'alt' => data_get($photo, 'alt') ?: $query,
                'caption' => trim('Photo by '.(data_get($photo, 'photographer') ?: 'Pexels')),
                'provider' => 'pexels',
                'credit' => data_get($photo, 'photographer_url'),
            ])
            ->filter(fn (array $image) => ! empty($image['url']))
            ->values()
            ->all();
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
                'per_page' => min(30, max(1, $limit)),
                'orientation' => 'landscape',
                'client_id' => $key,
            ]);

        if (! $response->successful()) {
            return [];
        }

        return collect($response->json('results') ?? [])
            ->map(fn (array $photo) => [
                'url' => $this->optimizedUnsplashUrl(data_get($photo, 'urls.regular') ?: data_get($photo, 'urls.full')),
                'alt' => data_get($photo, 'alt_description') ?: data_get($photo, 'description') ?: $query,
                'caption' => trim('Photo by '.(data_get($photo, 'user.name') ?: 'Unsplash')),
                'provider' => 'unsplash',
                'credit' => data_get($photo, 'links.html'),
            ])
            ->filter(fn (array $image) => ! empty($image['url']))
            ->values()
            ->all();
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
                    'page_size' => min(20, max(5, $limit * 3)),
                    'aspect_ratio' => 'wide',
                    'license_type' => 'commercial',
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

                $creator = trim((string) ($item['creator'] ?? 'Openverse'));
                $license = strtoupper(trim((string) ($item['license'] ?? 'CC')));

                $results[] = [
                    'url' => $url,
                    'alt' => trim((string) ($item['title'] ?? '')) ?: $query,
                    'caption' => trim("Photo by {$creator} ({$license})"),
                    'provider' => 'openverse',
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
                    'gsrlimit' => min(10, max(3, $limit * 2)),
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

                $results[] = [
                    'url' => $url,
                    'alt' => $query,
                    'caption' => "Hình minh họa {$query} (Nguồn: Wikimedia Commons)",
                    'provider' => 'wikimedia',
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
