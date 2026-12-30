<?php

namespace App\Services\Media;

use App\Enums\MediaSourceType;
use App\Jobs\Media\DownloadImageJob;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Services\AI\WorkspaceAIConfigService;
use App\Services\Article\ArticleMutationService;
use App\Services\Billing\CreditLedgerService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Cost\CostTrackingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class GeminiImageGenerationService
{
    public function __construct(
        protected StockImageSearchService $stockSearch,
        protected ImageOptimizationService $optimizer,
        protected ?CostTrackingService $costTracking = null,
        protected ?CreditLedgerService $creditLedger = null
    ) {
        $this->costTracking = $this->costTracking ?? app(CostTrackingService::class);
        $this->creditLedger = $this->creditLedger ?? app(CreditLedgerService::class);
    }

    public function ensureInlineImages(Article $article, bool $attachToContent = true): int
    {
        $target = $this->targetImageCount($article);
        if ($target <= 0) {
            return 0;
        }

        // Lập kế hoạch hình ảnh (Featured + Inline) theo ngành nghề và cấu trúc H2/H3 (Section 8)
        if (app()->bound(ImagePlannerService::class)) {
            app(ImagePlannerService::class)->buildAndAttachPlan($article, $target);
            $article->refresh();
        }

        $existing = MediaAsset::query()
            ->where('article_id', $article->id)
            ->where('metadata->role', 'inline')
            ->whereIn('status', ['pending', 'downloaded', 'uploaded'])
            ->count();

        $missing = max(0, $target - $existing);
        if ($missing <= 0) {
            return 0;
        }

        $created = 0;
        $strategy = $this->sourceStrategy($article);

        // Ưu tiên số 1: Thư viện ảnh thật của chính doanh nghiệp (Brand Knowledge brand_media_library)
        $created += $this->createBrandLibraryAssets($article, $missing, $attachToContent);
        $missing = max(0, $target - ($existing + $created));

        if ($missing > 0 && in_array($strategy, ['stock', 'hybrid'], true)) {
            $created += $this->createStockAssets($article, $missing, $attachToContent);
            $missing = max(0, $target - ($existing + $created));
        }

        if ($missing > 0 && in_array($strategy, ['ai', 'hybrid'], true) && config('ai.image_generation.enabled', true)) {
            foreach ($this->imagePrompts($article, $missing) as $prompt) {
                $created += $this->generateAndStore($article, $prompt, $attachToContent);
            }
        }

        return $created;
    }

    /**
     * Ưu tiên sử dụng kho ảnh thật của doanh nghiệp (đã nén WebP lưu trong business_profile.brand_media_library).
     */
    protected function createBrandLibraryAssets(Article $article, int $missing, bool $attachToContent = true): int
    {
        if ($missing <= 0) {
            return 0;
        }

        $brand = $article->brandKnowledge;
        if (! $brand && $article->website_id) {
            $brand = \App\Models\BrandKnowledgeBase::query()
                ->where('website_id', $article->website_id)
                ->orderByDesc('is_default')
                ->first();
        }

        $library = (array) data_get($brand?->business_profile, 'brand_media_library', []);
        if (empty($library)) {
            return 0;
        }

        $topicText = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title)), 'UTF-8');
        $topicTokens = array_values(array_unique(array_filter(
            preg_split('/\s+/u', $topicText) ?: [],
            static fn (string $t): bool => mb_strlen($t, 'UTF-8') >= 2
        )));

        // Nhận diện cụm loại dịch vụ để TRỪ ĐIỂM ảnh lệch ngữ cảnh (vd: bài chung cư không lấy ảnh khu công nghiệp khi còn ảnh tòa nhà/kiểm soát cổng)
        $serviceClusters = [
            'chung_cu' => '/chung\s+cư|khu\s+dân\s+cư|căn\s+hộ|tòa\s+nhà|toa-nha/u',
            'nha_may_kcn' => '/nhà\s+máy|khu\s+công\s+nghiệp|khu-cong-nghiep|\bkcn\b|nhà\s+xưởng/u',
            'kho_bai' => '/kho\s+bãi|kho-bai|bến\s+cảng/u',
            'cong_truong' => '/công\s+trường|cong-truong/u',
            'su_kien' => '/sự\s+kiện|su-kien/u',
            'ngan_hang' => '/ngân\s+hàng|ngan-hang/u',
        ];
        $articleClusters = [];
        foreach ($serviceClusters as $cKey => $cPattern) {
            if (preg_match($cPattern, $topicText)) {
                $articleClusters[] = $cKey;
            }
        }

        // Xếp hạng ảnh theo độ khớp từ khóa chủ đề bài viết + độ khớp loại dịch vụ với alt/caption/slug của ảnh
        $scored = [];
        foreach ($library as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
            $sourceUrl = trim((string) ($item['source_url'] ?? ''));
            if ($localPath === '' && $sourceUrl === '') {
                continue;
            }
            if ($localPath !== '' && ! Storage::disk('public')->exists($localPath)) {
                continue;
            }

            $searchable = mb_strtolower(trim(implode(' ', [
                (string) ($item['alt'] ?? ''),
                (string) ($item['caption'] ?? ''),
                $localPath,
            ])), 'UTF-8');

            $score = 0;
            foreach ($topicTokens as $tok) {
                if (str_contains($searchable, $tok)) {
                    $score++;
                }
            }

            if (! empty($articleClusters)) {
                $imageClusters = [];
                foreach ($serviceClusters as $cKey => $cPattern) {
                    if (preg_match($cPattern, $searchable)) {
                        $imageClusters[] = $cKey;
                    }
                }
                if (! empty($imageClusters)) {
                    if (! empty(array_intersect($articleClusters, $imageClusters))) {
                        $score += 6;
                    } else {
                        // Ảnh gắn đích danh 1 loại dịch vụ khác (vd: khu công nghiệp cho bài chung cư) -> trừ điểm mạnh
                        $score -= 10;
                    }
                }
            }

            $scored[] = ['idx' => $idx, 'score' => $score, 'item' => $item];
        }

        if (empty($scored)) {
            return 0;
        }

        // Nếu kho ảnh có ít nhất 1 ảnh hợp ngữ cảnh (score >= 0), loại bỏ hẳn ảnh thuộc dịch vụ xung đột (score < 0)
        $nonConflicting = array_values(array_filter($scored, static fn (array $row): bool => $row['score'] >= 0));
        if (! empty($nonConflicting)) {
            $scored = $nonConflicting;
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $a['idx'] <=> $b['idx'];
        });

        $created = 0;
        foreach (array_slice($scored, 0, $missing) as $entry) {
            $item = $entry['item'];
            $localPath = ltrim((string) ($item['local_path'] ?? ''), '/');
            $publicUrl = $localPath !== '' ? '/storage/'.$localPath : trim((string) ($item['public_url'] ?? $item['source_url'] ?? ''));
            $sourceUrl = trim((string) ($item['source_url'] ?? $publicUrl));

            $asset = MediaAsset::firstOrCreate(
                [
                    'tenant_id' => $article->tenant_id,
                    'article_id' => $article->id,
                    'source_url' => $sourceUrl,
                ],
                [
                    'workspace_id' => $article->workspace_id,
                    'campaign_id' => $article->campaign_id,
                    'source_type' => $localPath !== '' ? MediaSourceType::UPLOADED->value : MediaSourceType::EXTERNAL_URL->value,
                    'local_path' => $localPath !== '' ? $localPath : null,
                    'alt_text' => trim((string) ($item['alt'] ?? '')) ?: ($article->focus_keyword ?: $article->title),
                    'caption' => trim((string) ($item['caption'] ?? '')) ?: null,
                    'credit' => $sourceUrl,
                    'status' => $localPath !== '' ? 'downloaded' : 'pending',
                    'metadata' => [
                        'role' => 'inline',
                        'keyword' => $article->focus_keyword,
                        'provider' => 'brand_library',
                        'public_url' => $publicUrl,
                        'mime_type' => $item['mime_type'] ?? 'image/webp',
                        'size_bytes' => $item['size_bytes'] ?? ($localPath !== '' ? Storage::disk('public')->size($localPath) : null),
                        'width' => $item['width'] ?? null,
                        'height' => $item['height'] ?? null,
                        'optimized' => true,
                    ],
                ]
            );

            if ($asset->wasRecentlyCreated) {
                if ($localPath === '') {
                    DownloadImageJob::dispatch($asset->id)->onQueue('imports');
                }
                if ($attachToContent) {
                    $this->attachImageToArticleHtml(
                        $article,
                        $publicUrl,
                        (string) $asset->alt_text,
                        (string) ($asset->caption ?? '')
                    );
                }
                $created++;
            }
        }

        return $created;
    }

    protected function createStockAssets(Article $article, int $missing, bool $attachToContent = true): int
    {
        $query = $this->stockQuery($article);
        $results = $this->stockSearch->search($query, $missing, $article->workspace_id);

        // Nếu query tiếng Việt dài không ra ảnh trên Pexels/Unsplash -> thử fallback query tiếng Anh theo chủ đề
        if (empty($results)) {
            $fallbackQuery = $this->englishFallbackStockQuery($article);
            if ($fallbackQuery !== '' && mb_strtolower($fallbackQuery) !== mb_strtolower($query)) {
                $results = $this->stockSearch->search($fallbackQuery, $missing, $article->workspace_id);
            }
        }

        $created = 0;

        foreach ($results as $image) {
            $asset = MediaAsset::firstOrCreate(
                [
                    'tenant_id' => $article->tenant_id,
                    'article_id' => $article->id,
                    'source_url' => $image['url'],
                ],
                [
                    'workspace_id' => $article->workspace_id,
                    'campaign_id' => $article->campaign_id,
                    'source_type' => 'external_url',
                    'alt_text' => $image['alt'] ?: ($article->focus_keyword ?: $article->title),
                    'caption' => $image['caption'] ?? null,
                    'credit' => $image['credit'] ?? null,
                    'status' => 'pending',
                    'metadata' => [
                        'role' => 'inline',
                        'keyword' => $article->focus_keyword,
                        'provider' => $image['provider'] ?? 'stock',
                        'search_query' => $query,
                    ],
                ]
            );

            if ($asset->wasRecentlyCreated) {
                DownloadImageJob::dispatch($asset->id)->onQueue('imports');
                if ($attachToContent) {
                    $this->attachImageToArticleHtml(
                        $article,
                        (string) $image['url'],
                        (string) ($image['alt'] ?: ($article->focus_keyword ?: $article->title)),
                        (string) ($image['caption'] ?? ($article->focus_keyword ?: $article->title))
                    );
                }
                $created++;
            }
        }

        return $created;
    }

    protected function generateAndStore(Article $article, string $prompt, bool $attachToContent = true): int
    {
        $apiKey = config('ai.providers.gemini.api_key');
        if (! $apiKey) {
            throw new RuntimeException('GEMINI_API_KEY is missing for image generation.');
        }

        $imageCredits = (int) config('ai_costs.credits.image_generation', 5);

        if ($this->creditLedger && $article->workspace_id) {
            $this->creditLedger->checkCredits($article->workspace_id, $imageCredits);
        }

        $model = config('ai.image_generation.model', 'imagen-4.0-generate-001');
        $usedProvider = 'gemini';
        $usedModel = $model;
        $base64 = null;

        // 1. Try configured Gemini Imagen (:predict)
        $response = Http::withOptions([
            'verify' => (bool) config('ai.http.verify_ssl', true),
        ])->timeout(120)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict", [
                'instances' => [['prompt' => $prompt]],
                'parameters' => array_filter([
                    'sampleCount' => 1,
                    'aspectRatio' => config('ai.image_generation.aspect_ratio', '16:9'),
                    'imageSize' => config('ai.image_generation.image_size', '1K'),
                    'personGeneration' => 'allow_adult',
                ]),
            ]);

        if ($response->successful()) {
            $base64 = $this->extractImageBytes($response->json());
        }

        // 2. Fallback to Gemini native image generation (:generateContent)
        if (! $base64) {
            foreach (['gemini-2.5-flash-image', 'gemini-2.0-flash-exp-image-generation'] as $geminiImgModel) {
                $genRes = Http::withOptions([
                    'verify' => (bool) config('ai.http.verify_ssl', true),
                ])->timeout(120)
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$geminiImgModel}:generateContent?key={$apiKey}", [
                        'contents' => [
                            ['parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => [
                            'responseModalities' => ['IMAGE'],
                        ],
                    ]);

                if ($genRes->successful()) {
                    $base64 = $this->extractImageBytes($genRes->json());
                    if ($base64) {
                        $usedProvider = 'gemini';
                        $usedModel = $geminiImgModel;
                        break;
                    }
                }
            }
        }

        // 3. Fallback to OpenAI Images API (gpt-image-1 / dall-e-3) if OpenAI key is configured
        if (! $base64) {
            $openAiKey = app(WorkspaceAIConfigService::class)->resolveApiKey('openai', $article->workspace_id);
            if ($openAiKey !== '') {
                foreach (['gpt-image-1', 'dall-e-3'] as $openAiImgModel) {
                    $payload = [
                        'model' => $openAiImgModel,
                        'prompt' => Str::limit($prompt, 950, ''),
                        'n' => 1,
                        'size' => $openAiImgModel === 'gpt-image-1' ? '1536x1024' : '1792x1024',
                    ];
                    if ($openAiImgModel === 'dall-e-3') {
                        $payload['response_format'] = 'b64_json';
                    }

                    $oaiRes = Http::withOptions([
                        'verify' => (bool) config('ai.http.verify_ssl', true),
                    ])->withToken($openAiKey)->timeout(120)
                        ->post('https://api.openai.com/v1/images/generations', $payload);

                    if ($oaiRes->successful()) {
                        $b64 = data_get($oaiRes->json(), 'data.0.b64_json');
                        if (is_string($b64) && $b64 !== '') {
                            $base64 = $b64;
                            $usedProvider = 'openai';
                            $usedModel = $openAiImgModel;
                            break;
                        }
                    }
                }
            }
        }

        if (! $base64) {
            throw new RuntimeException('Image generation failed across Gemini & OpenAI fallbacks: '.$response->body());
        }

        $model = $usedModel;

        $bytes = base64_decode($base64, true);
        if ($bytes === false) {
            throw new RuntimeException('Gemini image generation returned invalid base64 image bytes.');
        }

        $image = $this->optimizer->optimize($bytes, 'image/png');
        $plannedItem = $this->findPlannedItemByPrompt($article, $prompt);
        $seoSlug = ! empty($plannedItem['seo_filename'])
            ? pathinfo((string) $plannedItem['seo_filename'], PATHINFO_FILENAME)
            : Str::uuid()->toString();
        $path = sprintf(
            'media/%d/ai-generated/%s-%s.%s',
            $article->tenant_id,
            $seoSlug,
            substr(Str::uuid()->toString(), 0, 8),
            $image['extension']
        );
        Storage::put($path, $image['contents']);
        Storage::disk('public')->put($path, $image['contents']);
        $publicUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/').'/storage/'.$path;

        $altText = $plannedItem['alt_text'] ?? ($article->focus_keyword ?: $article->title);
        $captionText = $plannedItem['caption'] ?? $this->captionFromPrompt($prompt);

        MediaAsset::create([
            'tenant_id' => $article->tenant_id,
            'workspace_id' => $article->workspace_id,
            'campaign_id' => $article->campaign_id,
            'article_id' => $article->id,
            'source_type' => 'ai_generated',
            'source_url' => $publicUrl,
            'local_path' => $path,
            'alt_text' => $altText,
            'caption' => $captionText,
            'description' => $prompt,
            'status' => 'downloaded',
            'metadata' => [
                'role' => 'inline',
                'keyword' => $article->focus_keyword,
                'provider' => $usedProvider,
                'model' => $usedModel,
                'prompt' => $prompt,
                'seo_filename' => $plannedItem['seo_filename'] ?? basename($path),
                'image_title' => $plannedItem['image_title'] ?? ($article->focus_keyword ?: $article->title),
                'target_heading' => $plannedItem['target_heading'] ?? null,
                'target_h2_index' => $plannedItem['target_h2_index'] ?? null,
                'mime_type' => $image['mime_type'],
                'size_bytes' => $image['size_bytes'],
                'original_size_bytes' => $image['original_size_bytes'],
                'width' => $image['width'],
                'height' => $image['height'],
                'optimized' => $image['optimized'],
            ],
        ]);

        // Khi chạy trong pipeline, việc chèn ảnh vào HTML được gom về bước assemble tuần tự để tránh race condition
        if ($attachToContent) {
            $this->attachImageToArticleHtml($article, $publicUrl, (string) $altText, (string) $captionText, $plannedItem['target_h2_index'] ?? null);
        }

        app(ArticleCostGuardService::class)->recordStepCost(
            articleId: $article->id,
            step: 'image_generation',
            tokens: 0,
            costUsd: 0.03,
            provider: $usedProvider,
            model: $usedModel
        );

        $imageCredits = (int) config('ai_costs.credits.image_generation', 5);

        if ($this->costTracking) {
            $this->costTracking->logUsage([
                'tenant_id' => $article->tenant_id,
                'workspace_id' => $article->workspace_id,
                'campaign_id' => $article->campaign_id,
                'article_id' => $article->id,
                'job_type' => 'image_generation',
                'provider' => 'gemini',
                'model' => $model,
                'cost_usd' => 0.03,
                'credits_charged' => $imageCredits,
                'status' => 'success',
            ]);
        }

        if ($this->creditLedger && $article->workspace_id) {
            $this->creditLedger->deductCredits(
                $article->workspace_id,
                $imageCredits,
                'article_image',
                $article->id,
                sprintf('deduct:%d:article_image:%d:%s', $article->workspace_id, $article->id, Str::slug(Str::limit($prompt, 30))),
                ['job' => 'image_generation', 'model' => $model]
            );
        }

        return 1;
    }

    protected function attachImageToArticleHtml(
        Article $article,
        string $imageUrl,
        string $alt,
        string $caption,
        ?int $targetH2Index = null
    ): void {
        app(ArticleMutationService::class)->mutate($article->id, function (Article $locked) use ($imageUrl, $alt, $caption, $targetH2Index) {
            $updates = [];

            if (empty($locked->featured_image_url)) {
                $updates['featured_image_url'] = $imageUrl;
            }

            $content = (string) $locked->content;
            if ($content !== '' && ! str_contains($content, $imageUrl)) {
                $safeUrl = e($imageUrl);
                $cleanAlt = ArticleMutationService::sanitizeMediaText($alt);
                if ($cleanAlt === '') {
                    $cleanAlt = trim((string) ($locked->focus_keyword ?: $locked->title));
                }
                $cleanCaption = ArticleMutationService::sanitizeMediaText($caption);
                $safeAlt = e($cleanAlt);
                $safeCaption = e($cleanCaption);
                $figure = "\n<figure class=\"wp-block-image size-large\"><img src=\"{$safeUrl}\" alt=\"{$safeAlt}\" loading=\"lazy\" />";
                if ($safeCaption !== '') {
                    $figure .= "<figcaption>{$safeCaption}</figcaption>";
                }
                $figure .= "</figure>\n";

                if (preg_match_all('/<\/h2>/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
                    $existingImgs = substr_count($content, '<img');
                    $idx = $targetH2Index !== null ? min($targetH2Index, count($matches[0]) - 1) : min($existingImgs, count($matches[0]) - 1);
                    $pos = $matches[0][$idx][1] + strlen($matches[0][$idx][0]);
                    $updates['content'] = substr($content, 0, $pos).$figure.substr($content, $pos);
                } else {
                    $updates['content'] = $figure.$content;
                }
            }

            if (! empty($updates)) {
                $locked->forceFill($updates)->save();
            }
        });
    }

    protected function targetImageCount(Article $article): int
    {
        $plan = $article->media_plan ?? [];
        $keywordMeta = $article->keyword?->meta ?? [];
        $max = (int) config('ai.image_generation.max_inline_count', 10);

        if (isset($plan['inline_image_count']) && is_numeric($plan['inline_image_count'])) {
            return max(0, min($max, (int) $plan['inline_image_count']));
        }

        if (isset($keywordMeta['inline_image_count']) && is_numeric($keywordMeta['inline_image_count'])) {
            return max(0, min($max, (int) $keywordMeta['inline_image_count']));
        }

        if (app()->bound(ImagePlannerService::class)) {
            $wordCount = (int) ($article->word_count ?: str_word_count(strip_tags((string) $article->content)));
            preg_match_all('/<h2[^>]*>/i', (string) $article->content, $h2Matches);
            $h2Count = count($h2Matches[0] ?? []);
            $lengthTier = (string) (
                data_get($article->pipeline_status, 'content_brief.desired_length')
                ?: data_get($article->outline, 'content_brief.desired_length')
                ?: ''
            );

            return max(0, min($max, app(ImagePlannerService::class)->calculateOptimalInlineImageCount($wordCount, $h2Count, $lengthTier)));
        }

        $default = (int) config('ai.image_generation.default_inline_count', 3);

        return max(0, min($max, $default));
    }

    protected function sourceStrategy(Article $article): string
    {
        $plan = $article->media_plan ?? [];
        $keywordMeta = $article->keyword?->meta ?? [];
        $explicit = $plan['image_source'] ?? $plan['image_source_strategy'] ?? $keywordMeta['image_source'] ?? null;

        if (is_string($explicit) && in_array($explicit, ['stock', 'ai', 'hybrid'], true)) {
            return $explicit;
        }

        return app(WorkspaceAIConfigService::class)->resolveImageSourceStrategy($article->workspace_id);
    }

    protected function stockQuery(Article $article): string
    {
        $plan = $article->media_plan ?? [];
        $keyword = $article->focus_keyword ?: $article->keyword?->keyword ?: $article->title;
        $prompt = trim((string) ($plan['image_search_query'] ?? $plan['image_generation_prompt'] ?? ''));

        return $prompt !== '' ? $prompt : $keyword;
    }

    protected function englishFallbackStockQuery(Article $article): string
    {
        $text = mb_strtolower(trim((string) ($article->focus_keyword.' '.$article->title.' '.$article->website?->niche)), 'UTF-8');

        return match (true) {
            (bool) preg_match('/niềng\s+răng|chỉnh\s+nha|hàm\s+duy\s+trì|mắc\s+cài/u', $text) => 'orthodontic dental care',
            (bool) preg_match('/nha\s+khoa|răng|implant|veneer|tẩy\s+trắng/u', $text) => 'dental clinic dentist',
            (bool) preg_match('/y\s+tế|bệnh\s+viện|phòng\s+khám|bác\s+sĩ|sức\s+khỏe/u', $text) => 'medical doctor clinic',
            (bool) preg_match('/spa|thẩm\s+mỹ|làm\s+đẹp|da\s+liễu/u', $text) => 'skincare dermatology clinic',
            (bool) preg_match('/bất\s+động\s+sản|căn\s+hộ|chung\s+cư|nhà\s+đất/u', $text) => 'modern apartment architecture',
            (bool) preg_match('/luật|pháp\s+lý|doanh\s+nghiệp/u', $text) => 'law office consultation',
            (bool) preg_match('/tài\s+chính|ngân\s+hàng|đầu\s+tư|chứng\s+khoán/u', $text) => 'financial planning office',
            (bool) preg_match('/bảo\s+vệ|an\s+ninh|vệ\s+sĩ|tuần\s+tra|camera\s+giám\s+sát/u', $text) => 'security guard officer building',
            (bool) preg_match('/công\s+nghệ|phần\s+mềm|cloud|seo|marketing/u', $text) => 'software engineering office',
            default => '',
        };
    }

    protected function imagePrompts(Article $article, int $count): array
    {
        $plan = $article->media_plan ?? [];
        $keyword = $article->focus_keyword ?: $article->keyword?->keyword ?: $article->title;
        $basePrompt = trim((string) ($plan['image_generation_prompt'] ?? $article->keyword?->meta['image_generation_prompt'] ?? ''));

        if ($basePrompt === '' && ! empty($plan['image_plan']['inline_image_plans']) && is_array($plan['image_plan']['inline_image_plans'])) {
            $plannedPrompts = [];
            foreach (array_slice($plan['image_plan']['inline_image_plans'], 0, $count) as $item) {
                if (! empty($item['prompt'])) {
                    $plannedPrompts[] = (string) $item['prompt'];
                }
            }
            if (count($plannedPrompts) === $count) {
                return $plannedPrompts;
            }
        }

        $headings = $this->extractHeadings((string) $article->content);
        $prompts = [];

        for ($i = 0; $i < $count; $i++) {
            $section = $headings[$i] ?? $article->title;
            $prompts[] = trim(implode(' ', array_filter([
                $basePrompt ?: "A clean premium editorial website image for a Vietnamese SEO article about {$keyword}.",
                "Section concept: {$section}.",
                'Photorealistic, modern, elegant composition, natural light, no watermark, no text overlay, suitable for a WordPress article.',
            ])));
        }

        return $prompts;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findPlannedItemByPrompt(Article $article, string $prompt): ?array
    {
        $inlinePlans = data_get($article->media_plan, 'image_plan.inline_image_plans', []);
        if (! is_array($inlinePlans)) {
            return null;
        }
        foreach ($inlinePlans as $item) {
            if (is_array($item) && ($item['prompt'] ?? '') === $prompt) {
                return $item;
            }
        }

        return $inlinePlans[0] ?? null;
    }

    protected function extractHeadings(string $html): array
    {
        preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/is', $html, $matches);

        return array_values(array_filter(array_map(
            fn (string $heading) => trim(strip_tags($heading)),
            $matches[1] ?? []
        )));
    }

    protected function extractImageBytes(array $payload): ?string
    {
        $direct = data_get($payload, 'predictions.0.bytesBase64Encoded')
            ?: data_get($payload, 'predictions.0.image.bytesBase64Encoded')
            ?: data_get($payload, 'predictions.0.image.imageBytes')
            ?: data_get($payload, 'generatedImages.0.image.imageBytes');

        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        // Gemini native image generation (:generateContent -> inlineData.data)
        $parts = data_get($payload, 'candidates.0.content.parts', []);
        if (is_array($parts)) {
            foreach ($parts as $part) {
                $inline = data_get($part, 'inlineData.data') ?: data_get($part, 'inline_data.data');
                if (is_string($inline) && $inline !== '') {
                    return $inline;
                }
            }
        }

        return null;
    }

    protected function captionFromPrompt(string $prompt): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $prompt) ?? $prompt), 0, 180);
    }
}
