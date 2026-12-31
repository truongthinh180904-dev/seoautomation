<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Xác minh URL đích THỰC SỰ trả về HTTP 200 trước khi cho phép chèn hoặc xuất bản Internal Link.
 * - Bảo vệ SSRF ở mọi hop redirect qua UrlSafetyValidator.
 * - Cache ngắn hạn (10 phút) để tránh gọi lặp cùng URL nhiều lần trong 1 pipeline.
 */
class LiveUrlVerifierService
{
    public const CACHE_TTL_SECONDS = 600;

    public function shouldVerifyLive(): bool
    {
        $configured = config('ai.internal_links.verify_live_http_200');
        if ($configured !== null) {
            return (bool) $configured;
        }

        // Mặc định BẬT ở môi trường chạy thật (local/production), chỉ tắt mặc định ở PHPUnit nếu test không bật tường minh
        return ! app()->environment('testing');
    }

    /**
     * Kiểm tra URL có trả về đúng HTTP 200 thật hay không (theo dõi tối đa 4 redirect an toàn).
     *
     * @return array{ok: bool, status: int|null, final_url: string, error: ?string}
     */
    public function verify(string $url, bool $bypassCache = false): array
    {
        $cleanUrl = trim($url);
        if ($cleanUrl === '' || ! filter_var($cleanUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'status' => null, 'final_url' => $cleanUrl, 'error' => 'invalid_url'];
        }

        $cacheKey = 'live_url_200:'.hash('sha256', strtolower($cleanUrl));
        if (! $bypassCache && ! app()->environment('testing')) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $result = $this->probeUrl($cleanUrl);

        if (! app()->environment('testing')) {
            Cache::put($cacheKey, $result, self::CACHE_TTL_SECONDS);
        }

        return $result;
    }

    public function isLive200(string $url, bool $bypassCache = false): bool
    {
        if (! $this->shouldVerifyLive()) {
            return true;
        }

        return $this->verify($url, $bypassCache)['ok'];
    }

    /**
     * @return array{ok: bool, status: int|null, final_url: string, error: ?string}
     */
    protected function probeUrl(string $url, int $maxRedirects = 4): array
    {
        $currentUrl = $url;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            if (! UrlSafetyValidator::isSafeUrl($currentUrl)) {
                return ['ok' => false, 'status' => null, 'final_url' => $currentUrl, 'error' => 'ssrf_blocked'];
            }

            try {
                $client = Http::timeout(8)
                    ->withHeaders([
                        'User-Agent' => 'AuraSEO-LinkVerifier/1.0',
                        'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                    ])
                    ->withOptions([
                        'allow_redirects' => false,
                        'verify' => (bool) config('ai.http.verify_ssl', true),
                    ]);

                $response = $client->head($currentUrl);
                $status = $response->status();

                // Một số máy chủ chặn HEAD (405/403/501) -> thử lại bằng GET nhẹ
                if (in_array($status, [403, 405, 501], true)) {
                    $response = $client->get($currentUrl);
                    $status = $response->status();
                }

                if (in_array($status, [301, 302, 303, 307, 308], true)) {
                    $location = trim((string) $response->header('Location'));
                    if ($location === '') {
                        return ['ok' => false, 'status' => $status, 'final_url' => $currentUrl, 'error' => 'empty_redirect'];
                    }
                    $currentUrl = $this->resolveRedirect($currentUrl, $location);

                    continue;
                }

                return [
                    'ok' => $status === 200,
                    'status' => $status,
                    'final_url' => $currentUrl,
                    'error' => $status === 200 ? null : 'http_status_'.$status,
                ];
            } catch (Throwable $e) {
                return [
                    'ok' => false,
                    'status' => null,
                    'final_url' => $currentUrl,
                    'error' => 'request_failed: '.$e->getMessage(),
                ];
            }
        }

        return ['ok' => false, 'status' => null, 'final_url' => $currentUrl, 'error' => 'too_many_redirects'];
    }

    protected function resolveRedirect(string $baseUrl, string $location): string
    {
        if (preg_match('/^https?:\/\//i', $location)) {
            return $location;
        }
        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }

        return "{$scheme}://{$host}{$port}/".ltrim($location, '/');
    }
}
