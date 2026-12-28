<?php

namespace App\Services\SEO;

use App\Models\Article;
use App\Models\ArticleExternalLink;
use App\Models\Website;
use App\Services\Security\UrlSafetyValidator;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Throwable;

class ExternalLinkAuditService
{
    /**
     * Extract all external links from every article belonging to a website and sync to DB.
     *
     * @return array<string, mixed>
     */
    public function scanWebsite(Website $website, bool $checkHealth = false, int $healthLimit = 20): array
    {
        $siteHost = strtolower((string) (parse_url($website->url ?: 'https://'.$website->domain, PHP_URL_HOST) ?: $website->domain));
        $siteHost = preg_replace('/^www\./i', '', $siteHost) ?: $siteHost;

        $articles = Article::query()
            ->where('website_id', $website->id)
            ->whereNotNull('content')
            ->get(['id', 'workspace_id', 'website_id', 'title', 'content']);

        $totalExtracted = 0;
        $seenKeysByArticle = [];

        foreach ($articles as $article) {
            $links = $this->extractExternalLinksFromHtml((string) $article->content, $siteHost);
            $articleHashes = [];

            foreach ($links as $lnk) {
                $urlHash = hash('sha256', $lnk['url']);
                $articleHashes[] = $urlHash;

                ArticleExternalLink::updateOrCreate(
                    [
                        'article_id' => $article->id,
                        'url_hash' => $urlHash,
                    ],
                    [
                        'workspace_id' => $article->workspace_id ?: $website->workspace_id,
                        'website_id' => $website->id,
                        'url' => mb_substr($lnk['url'], 0, 2000),
                        'domain' => mb_substr($lnk['domain'], 0, 255),
                        'anchor_text' => mb_substr($lnk['anchor_text'], 0, 255),
                        'rel_attribute' => $lnk['rel_attribute'],
                    ]
                );
                $totalExtracted++;
            }

            $seenKeysByArticle[$article->id] = $articleHashes;

            // Clean up links removed from edited article
            $deleteQuery = ArticleExternalLink::query()->where('article_id', $article->id);
            if (! empty($articleHashes)) {
                $deleteQuery->whereNotIn('url_hash', $articleHashes);
            }
            $deleteQuery->delete();
        }

        $checkedCount = 0;
        if ($checkHealth && ! app()->runningUnitTests()) {
            $checkedCount = $this->checkHealthForWebsite($website->id, $healthLimit);
        }

        return array_merge($this->getSummary($website->id), [
            'articles_scanned' => $articles->count(),
            'links_synced' => $totalExtracted,
            'links_health_checked' => $checkedCount,
        ]);
    }

    /**
     * Check HTTP status codes for unchecked or stale external links.
     */
    public function checkHealthForWebsite(int $websiteId, int $limit = 20): int
    {
        $links = ArticleExternalLink::query()
            ->where('website_id', $websiteId)
            ->orderByRaw('last_checked_at IS NOT NULL, last_checked_at ASC')
            ->limit($limit)
            ->get();

        $checked = 0;
        foreach ($links as $link) {
            if (! UrlSafetyValidator::isSafeUrl($link->url)) {
                $link->update([
                    'http_status' => 0,
                    'is_broken' => true,
                    'last_checked_at' => now(),
                ]);
                $checked++;

                continue;
            }

            try {
                $response = Http::timeout(6)
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AuraSEOBot/1.0)'])
                    ->head($link->url);

                $status = $response->status();
                if ($status === 405 || $status === 403) {
                    $status = Http::timeout(6)
                        ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AuraSEOBot/1.0)'])
                        ->get($link->url)
                        ->status();
                }

                $link->update([
                    'http_status' => $status,
                    'is_broken' => $status >= 400 || $status === 0,
                    'last_checked_at' => now(),
                ]);
            } catch (Throwable) {
                $link->update([
                    'http_status' => 0,
                    'is_broken' => true,
                    'last_checked_at' => now(),
                ]);
            }
            $checked++;
        }

        return $checked;
    }

    /**
     * Get summary, top external domains, and full list of external links for a website.
     *
     * @return array<string, mixed>
     */
    public function getSummary(int $websiteId): array
    {
        $links = ArticleExternalLink::query()
            ->where('website_id', $websiteId)
            ->with(['article:id,title,slug,status'])
            ->latest('id')
            ->get();

        $total = $links->count();
        $broken = $links->where('is_broken', true)->count();
        $dofollow = $links->where('rel_attribute', 'dofollow')->count();
        $nofollow = $total - $dofollow;

        $domains = $links->groupBy('domain')->map(function ($group, $domain) {
            return [
                'domain' => $domain,
                'count' => $group->count(),
                'broken_count' => $group->where('is_broken', true)->count(),
                'dofollow_count' => $group->where('rel_attribute', 'dofollow')->count(),
            ];
        })->sortByDesc('count')->values()->all();

        return [
            'stats' => [
                'total_external_links' => $total,
                'unique_domains' => count($domains),
                'broken_links' => $broken,
                'dofollow_count' => $dofollow,
                'nofollow_count' => $nofollow,
            ],
            'domains' => $domains,
            'links' => $links->values()->all(),
        ];
    }

    /**
     * Build external domain nodes & edges to merge into the unified link graph.
     *
     * @return array{external_nodes: array<int, array<string, mixed>>, external_edges: array<int, array<string, mixed>>}
     */
    public function getGraphExtension(int $websiteId): array
    {
        $links = ArticleExternalLink::query()
            ->where('website_id', $websiteId)
            ->get(['id', 'article_id', 'domain', 'url', 'anchor_text', 'rel_attribute', 'is_broken']);

        $externalNodes = $links->groupBy('domain')->map(function ($group, $domain) {
            return [
                'domain' => $domain,
                'inbound_count' => $group->count(),
                'broken_count' => $group->where('is_broken', true)->count(),
                'dofollow_count' => $group->where('rel_attribute', 'dofollow')->count(),
            ];
        })->sortByDesc('inbound_count')->values()->all();

        $externalEdges = $links->map(fn ($l) => [
            'id' => $l->id,
            'source_article_id' => $l->article_id,
            'target_domain' => $l->domain,
            'url' => $l->url,
            'anchor_text' => $l->anchor_text,
            'rel' => $l->rel_attribute,
            'is_broken' => (bool) $l->is_broken,
        ])->values()->all();

        return [
            'external_nodes' => $externalNodes,
            'external_edges' => $externalEdges,
        ];
    }

    /**
     * Parse external links out of HTML content safely.
     *
     * @return array<int, array{url: string, domain: string, anchor_text: string, rel_attribute: string}>
     */
    public function extractExternalLinksFromHtml(string $html, string $siteHost): array
    {
        if (trim($html) === '' || ! str_contains($html, '<a')) {
            return [];
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOBLANKS | LIBXML_NOERROR);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $results = [];

        foreach ($xpath->query('//a[@href]') as $node) {
            $href = trim((string) $node->getAttribute('href'));
            if (! preg_match('#^https?://#i', $href)) {
                continue;
            }

            $host = strtolower((string) (parse_url($href, PHP_URL_HOST) ?? ''));
            $host = preg_replace('/^www\./i', '', $host) ?: $host;
            if ($host === '' || $host === $siteHost || str_ends_with($host, '.'.$siteHost)) {
                continue;
            }

            $relRaw = strtolower(trim((string) $node->getAttribute('rel')));
            $relAttr = 'dofollow';
            if (str_contains($relRaw, 'sponsored')) {
                $relAttr = 'sponsored';
            } elseif (str_contains($relRaw, 'ugc')) {
                $relAttr = 'ugc';
            } elseif (str_contains($relRaw, 'nofollow')) {
                $relAttr = 'nofollow';
            }

            $results[$href] = [
                'url' => $href,
                'domain' => $host,
                'anchor_text' => trim(preg_replace('/\s+/', ' ', (string) $node->textContent) ?? ''),
                'rel_attribute' => $relAttr,
            ];
        }

        return array_values($results);
    }
}
