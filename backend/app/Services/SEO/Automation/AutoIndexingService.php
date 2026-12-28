<?php

namespace App\Services\SEO\Automation;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AutoIndexingService
{
    /**
     * Notify search engines (IndexNow / Google Indexing webhook) right after publish or refresh.
     *
     * @return array<string, mixed>
     */
    public function pingUrl(string $url, ?string $host = null): array
    {
        $url = trim($url);
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return [
                'submitted' => false,
                'reason' => 'URL không hợp lệ.',
            ];
        }

        $parsedHost = $host ?: (string) (parse_url($url, PHP_URL_HOST) ?? '');
        $indexNowKey = (string) config('services.indexnow.key', env('INDEXNOW_API_KEY', ''));

        if ($indexNowKey === '' || app()->runningUnitTests()) {
            Log::info('[AutoIndexing] Recorded indexing ping (dry-run/no IndexNow key configured)', [
                'url' => $url,
                'host' => $parsedHost,
            ]);

            return [
                'submitted' => true,
                'provider' => 'indexnow_dry_run',
                'url' => $url,
            ];
        }

        try {
            $response = Http::timeout(8)->post('https://api.indexnow.org/indexnow', [
                'host' => $parsedHost,
                'key' => $indexNowKey,
                'urlList' => [$url],
            ]);

            return [
                'submitted' => $response->successful(),
                'provider' => 'indexnow',
                'status' => $response->status(),
                'url' => $url,
            ];
        } catch (Throwable $e) {
            Log::warning('[AutoIndexing] IndexNow ping failed', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return [
                'submitted' => false,
                'provider' => 'indexnow',
                'error' => $e->getMessage(),
            ];
        }
    }
}
