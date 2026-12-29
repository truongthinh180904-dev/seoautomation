<?php

namespace App\Services\Bulk;

use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Jobs\Bulk\ProcessBulkBatchJob;
use App\Jobs\SERP\SerpResearchJob;
use App\Models\Article;
use App\Models\BulkBatch;
use App\Models\BulkBatchItem;
use App\Models\Keyword;
use App\Models\User;
use App\Models\Website;
use App\Models\Workspace;
use App\Services\Billing\CreditLedgerService;
use App\Services\Cost\ArticleCostGuardService;
use App\Services\Quality\IndustryRiskPolicyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class BulkGenerationService
{
    public const DEFAULT_LEAD_DAYS = 4;

    public const MAX_REPLACEMENTS_PER_SLOT = 2;

    public function __construct(
        protected ?CreditLedgerService $creditLedger = null,
        protected ?ArticleCostGuardService $costGuard = null,
        protected ?KeywordIntentDeduplicationService $deduplicator = null,
        protected ?IndustryRiskPolicyService $riskPolicy = null
    ) {
        $this->creditLedger = $this->creditLedger ?? app(CreditLedgerService::class);
        $this->costGuard = $this->costGuard ?? app(ArticleCostGuardService::class);
        $this->deduplicator = $this->deduplicator ?? app(KeywordIntentDeduplicationService::class);
        $this->riskPolicy = $this->riskPolicy ?? app(IndustryRiskPolicyService::class);
    }

    /**
     * Xác định đơn giá credit cho 1 bài viết trong lô.
     * Áp dụng chính sách ưu đãi 18 credit/bài khi số lượng >= 10 bài.
     */
    public function getUnitCreditCost(int $totalItems): int
    {
        if ($totalItems >= 10) {
            return (int) config('ai_costs.credits.bulk_article_unit', 18);
        }

        return (int) config('ai_costs.credits.standard_article', 20);
    }

    /**
     * Tính tổng số credit cần giữ trước cho toàn bộ lô.
     */
    public function calculateTotalCredits(int $totalItems): int
    {
        return $totalItems * $this->getUnitCreditCost($totalItems);
    }

    /**
     * Tạo đợt sản xuất bài viết hàng loạt, tính trần chi phí lô = số bài x trần mỗi bài,
     * tạo bulk_batch_items và giữ trước credit theo lô.
     *
     * @throws InsufficientCreditsException
     * @throws InvalidArgumentException
     */
    public function createBatch(
        Workspace $workspace,
        Website $website,
        array $data,
        ?User $actor = null
    ): BulkBatch {
        $keywordModels = $this->resolveKeywords($workspace, $website, $data, $actor);

        if (empty($keywordModels)) {
            throw new InvalidArgumentException('Danh sách từ khóa không hợp lệ hoặc để trống.');
        }

        $totalItems = count($keywordModels);
        $unitCost = $this->getUnitCreditCost($totalItems);
        $totalCredits = $this->calculateTotalCredits($totalItems);
        $maxBatchCostUsd = isset($data['max_cost_usd']) && is_numeric($data['max_cost_usd'])
            ? round(max(0.01, (float) $data['max_cost_usd']), 4)
            : $this->costGuard->calculateBatchMaxCostUsd($totalItems);

        $leadDays = max(3, min(5, (int) ($data['lead_days'] ?? self::DEFAULT_LEAD_DAYS)));

        // Kiểm tra số dư khả dụng trước khi ghi nhận
        $this->creditLedger->checkCredits($workspace, $totalCredits);

        // Chính sách ngành: ngành cấm tự đăng (healthcare, legal, finance, beauty, real_estate, other) KHÔNG được auto_publish
        $canAutoPublish = $this->riskPolicy->canAutoPublishWebsite($website);
        $autoPublish = $canAutoPublish ? (bool) ($data['auto_publish'] ?? false) : false;
        $publishMode = $canAutoPublish
            ? (string) ($data['publish_mode'] ?? ($autoPublish ? 'publish' : 'draft'))
            : 'draft';

        $itemsPayload = [];
        foreach ($keywordModels as $idx => $kw) {
            $simulateFail = str_starts_with($kw->keyword, 'FAIL:')
                || (! empty($data['simulate_failure_indexes']) && in_array($idx, $data['simulate_failure_indexes'], true));

            $itemsPayload[] = [
                'index' => $idx,
                'keyword_id' => $kw->id,
                'keyword' => $kw->keyword,
                'status' => BulkBatchItem::STATUS_PENDING,
                'article_id' => null,
                'article_title' => null,
                'error' => null,
                'skip_reason' => null,
                'simulate_failure' => $simulateFail,
            ];
        }

        $batchUuid = (string) Str::uuid();

        /** @var BulkBatch $batch */
        $batch = DB::transaction(function () use (
            $workspace,
            $website,
            $data,
            $actor,
            $batchUuid,
            $totalItems,
            $unitCost,
            $totalCredits,
            $maxBatchCostUsd,
            $leadDays,
            $itemsPayload,
            $keywordModels,
            $autoPublish,
            $publishMode
        ) {
            $createdBatch = BulkBatch::create([
                'uuid' => $batchUuid,
                'workspace_id' => $workspace->id,
                'website_id' => $website->id,
                'campaign_id' => $data['campaign_id'] ?? null,
                'name' => $data['name'] ?? ('Lô bài viết SEO - '.now()->format('Y-m-d H:i')),
                'total_items' => $totalItems,
                'completed_items' => 0,
                'failed_items' => 0,
                'skipped_items' => 0,
                'credits_reserved' => $totalCredits,
                'credits_settled' => 0,
                'max_cost_usd' => $maxBatchCostUsd,
                'actual_cost_usd' => 0,
                'reserved_cost_usd' => 0,
                'lead_days' => $leadDays,
                'status' => 'pending',
                'generation_settings' => [
                    'tone' => $data['tone'] ?? 'professional',
                    'target_word_count' => (int) ($data['target_word_count'] ?? 1400),
                    'length_tier' => $data['length_tier'] ?? 'auto',
                    'include_images' => (bool) ($data['include_images'] ?? true),
                    'auto_publish' => $autoPublish,
                    'auto_internal_links' => (bool) ($data['auto_internal_links'] ?? true),
                    'publish_mode' => $publishMode,
                    'unit_cost' => $unitCost,
                    'lead_days' => $leadDays,
                    'delay_seconds' => (int) ($data['delay_seconds'] ?? 2),
                    'items' => $itemsPayload,
                ],
            ]);

            foreach ($keywordModels as $idx => $kw) {
                // Viết trước lịch đăng mặc định 4 ngày (lead_days)
                $dayOffset = $leadDays + (int) floor($idx / 2);
                $hour = ($idx % 2 === 0) ? 8 : 14;
                $plannedPublishAt = now()->addDays($dayOffset)->setTime($hour, 30, 0);

                BulkBatchItem::create([
                    'bulk_batch_id' => $createdBatch->id,
                    'workspace_id' => $workspace->id,
                    'website_id' => $website->id,
                    'keyword_id' => $kw->id,
                    'slot_index' => $idx,
                    'replacement_attempt' => 0,
                    'original_keyword' => $kw->keyword,
                    'effective_keyword' => $kw->keyword,
                    'original_intent' => $this->deduplicator->normalizeIntent($kw->search_intent, $kw->keyword),
                    'status' => BulkBatchItem::STATUS_PENDING,
                    'planned_publish_at' => $plannedPublishAt,
                    'credits_reserved' => $unitCost,
                    'credits_settled' => 0,
                    'meta' => [
                        'simulate_failure' => $itemsPayload[$idx]['simulate_failure'],
                    ],
                ]);
            }

            // Giữ trước toàn bộ credit theo lô (concurrency-safe lockForUpdate)
            $this->creditLedger->reserveCredits(
                workspace: $workspace,
                amount: $totalCredits,
                referenceType: 'bulk_batch',
                referenceId: $createdBatch->id,
                idempotencyKey: 'reserve:bulk_batch:'.$createdBatch->uuid,
                metadata: [
                    'batch_uuid' => $createdBatch->uuid,
                    'total_items' => $totalItems,
                    'unit_cost' => $unitCost,
                    'max_cost_usd' => $maxBatchCostUsd,
                ],
                actor: $actor
            );

            return $createdBatch;
        });

        ProcessBulkBatchJob::dispatch($batch->id, $actor?->id)->onQueue('bulk-generation');

        return $batch->fresh(['website', 'campaign', 'items']);
    }

    /**
     * Điều phối các item trong lô đi qua ĐÚNG pipeline tạo bài đơn (SerpResearchJob -> ... -> QAValidationJob):
     * - Idempotent: chạy lại job không tạo 2 bài hay trừ tiền 2 lần.
     * - Chống trùng từ khóa/intent trước khi dispatch (tối đa 2 lần thay thế cho mỗi slot).
     * - Trần chi phí cả lô tính cả các job đang chạy song song (actual_cost_usd + reserved_cost_usd).
     * - Cô lập lỗi: một bài lỗi chỉ hoàn credit bài đó, không làm dừng lô.
     */
    public function processBatch(BulkBatch $batch): BulkBatch
    {
        if ($batch->isCompleted()) {
            return $batch;
        }

        $batch->update([
            'status' => 'processing',
            'started_at' => $batch->started_at ?? now(),
        ]);

        $settings = $batch->generation_settings ?? [];
        $workspace = $batch->workspace;
        $website = $batch->website;
        $tenantId = $workspace->legacy_tenant_id ?: $workspace->id;

        $batchItems = BulkBatchItem::query()
            ->where('bulk_batch_id', $batch->id)
            ->orderBy('slot_index')
            ->orderBy('id')
            ->get();

        // Đếm số lần thay thế trên từng slot để giới hạn tối đa 2 từ khóa thay thế/slot
        $slotReplacements = [];

        foreach ($batchItems as $item) {
            $slotIdx = (int) $item->slot_index;
            $slotReplacements[$slotIdx] = $slotReplacements[$slotIdx] ?? 0;

            try {
                // 1. Khóa item để đảm bảo idempotency khi job chạy lại hoặc chạy song song
                $claimState = DB::transaction(function () use ($item) {
                    /** @var BulkBatchItem|null $locked */
                    $locked = BulkBatchItem::query()->whereKey($item->id)->lockForUpdate()->first();
                    if (! $locked) {
                        return ['proceed' => false, 'item' => null];
                    }

                    // Đã xử lý / đang chạy / đã có bài -> tuyệt đối không tạo bài thứ 2 hay trừ tiền lần 2
                    if ($locked->status !== BulkBatchItem::STATUS_PENDING || $locked->article_id !== null) {
                        return ['proceed' => false, 'item' => $locked];
                    }

                    return ['proceed' => true, 'item' => $locked];
                });

                if (! $claimState['proceed'] || ! $claimState['item']) {
                    continue;
                }

                /** @var BulkBatchItem $lockedItem */
                $lockedItem = $claimState['item'];

                // 2. Tình huống giả lập lỗi vĩnh viễn -> hoàn credit bài này, không làm dừng lô
                if (! empty($lockedItem->meta['simulate_failure']) || str_starts_with((string) $lockedItem->original_keyword, 'FAIL:')) {
                    $this->markItemFailedByItem($lockedItem, 'Lỗi sinh nội dung AI vĩnh viễn cho từ khóa: '.$lockedItem->original_keyword);

                    continue;
                }

                // 3. Giới hạn tối đa 2 từ khóa thay thế cho mỗi slot
                if ((int) $lockedItem->replacement_attempt > self::MAX_REPLACEMENTS_PER_SLOT) {
                    $this->markItemSkippedByItem($lockedItem, 'max_slot_replacements_exceeded');

                    continue;
                }

                // 4. Kiểm tra trùng từ khóa / search intent với kho bài và các item đang hoạt động
                $dup = $this->deduplicator->findDuplicate(
                    websiteId: (int) $website->id,
                    keywordOrTitle: (string) $lockedItem->original_keyword,
                    searchIntent: $lockedItem->original_intent,
                    excludeBatchItemId: $lockedItem->id
                );

                if ($dup !== null) {
                    $this->markItemSkippedByItem($lockedItem, 'duplicate_keyword_or_intent: '.$dup['reason']);
                    $slotReplacements[$slotIdx]++;

                    continue;
                }

                // 5. Kiểm tra & giữ chỗ trần chi phí cả lô (tính cả các job đang chạy song song)
                if (! $this->costGuard->tryReserveBatchItemBudget($batch->id, $lockedItem->id)) {
                    $this->markItemSkippedByItem($lockedItem, 'batch_cost_cap_exceeded');

                    continue;
                }

                // 6. Tạo Article DRAFT (không placeholder giả!) và dispatch vào đúng pipeline bài đơn
                $article = DB::transaction(function () use ($batch, $lockedItem, $workspace, $website, $tenantId, $settings) {
                    /** @var BulkBatchItem $freshItem */
                    $freshItem = BulkBatchItem::query()->whereKey($lockedItem->id)->lockForUpdate()->firstOrFail();
                    if ($freshItem->article_id !== null) {
                        return Article::find($freshItem->article_id);
                    }

                    $keywordModel = $freshItem->keyword_id ? Keyword::find($freshItem->keyword_id) : null;
                    if (! $keywordModel) {
                        $keywordModel = Keyword::create([
                            'tenant_id' => $tenantId,
                            'workspace_id' => $workspace->id,
                            'website_id' => $website->id,
                            'campaign_id' => $batch->campaign_id,
                            'user_id' => $workspace->owner_id ?: 1,
                            'keyword' => $freshItem->original_keyword,
                            'status' => KeywordStatus::PROCESSING,
                        ]);
                        $freshItem->keyword_id = $keywordModel->id;
                    } else {
                        $keywordModel->update(['status' => KeywordStatus::PROCESSING]);
                    }

                    $canAutoPublish = $this->riskPolicy->canAutoPublishWebsite($website);
                    $requestedPublishMode = $canAutoPublish
                        ? (string) ($settings['publish_mode'] ?? ($settings['auto_publish'] ?? false ? 'publish' : 'draft'))
                        : 'draft';

                    $created = Article::create([
                        'tenant_id' => $tenantId,
                        'workspace_id' => $workspace->id,
                        'website_id' => $website->id,
                        'campaign_id' => $batch->campaign_id,
                        'wordpress_site_id' => $website->wordpress_site_id,
                        'keyword_id' => $keywordModel->id,
                        'user_id' => $workspace->owner_id ?: 1,
                        'title' => trim((string) $freshItem->original_keyword),
                        'slug' => Str::slug($freshItem->original_keyword).'-'.Str::random(5),
                        'focus_keyword' => $freshItem->original_keyword,
                        'search_intent' => $freshItem->original_intent,
                        'word_count' => 0,
                        'status' => ArticleStatus::DRAFT,
                        'wp_status' => 'draft',
                        'scheduled_publish_at' => null,
                        'content' => '',
                        'media_plan' => [
                            'length_tier' => $settings['length_tier'] ?? 'auto',
                            'auto_internal_links' => (bool) ($settings['auto_internal_links'] ?? true),
                            'include_images' => (bool) ($settings['include_images'] ?? true),
                            'tone' => $settings['tone'] ?? 'professional',
                            'requested_publish_mode' => $requestedPublishMode,
                            'requested_scheduled_publish_at' => $freshItem->planned_publish_at?->toIso8601String(),
                        ],
                        'pipeline_status' => [
                            'current' => 'queued',
                            'content_brief' => [
                                'execution_mode' => 'batch',
                                'bulk_batch_id' => $batch->id,
                                'bulk_batch_item_id' => $freshItem->id,
                                'target_word_count' => (int) ($settings['target_word_count'] ?? 1400),
                                'planned_publish_at' => $freshItem->planned_publish_at?->toIso8601String(),
                            ],
                        ],
                    ]);

                    $freshItem->forceFill([
                        'article_id' => $created->id,
                        'status' => BulkBatchItem::STATUS_DISPATCHED,
                    ])->save();

                    return $created;
                });

                if ($article && $article->keyword) {
                    SerpResearchJob::dispatch($article->keyword, $article->id)->onQueue('ai-research');
                }
            } catch (Throwable $e) {
                Log::warning('BulkBatch item dispatch failed, issuing auto-refund', [
                    'batch_id' => $batch->id,
                    'item_id' => $item->id,
                    'error' => $e->getMessage(),
                ]);
                $this->markItemFailedByItem($item->fresh() ?? $item, $e->getMessage());
            }
        }

        return $this->syncBatchStatus($batch->fresh());
    }

    /**
     * Đánh dấu item trong lô hoàn tất khi pipeline bài đơn (QAValidationJob) chạy xong.
     * Idempotent: chỉ quyết toán credit và chốt ngân sách đúng 1 lần.
     */
    public function markItemCompleted(Article $article): void
    {
        $item = $this->findItemForArticle($article);
        if (! $item) {
            return;
        }

        $settled = DB::transaction(function () use ($item, $article) {
            /** @var BulkBatchItem|null $locked */
            $locked = BulkBatchItem::query()->whereKey($item->id)->lockForUpdate()->first();
            if (! $locked || $locked->credit_settled_at !== null || $locked->credit_released_at !== null) {
                return null;
            }

            $batch = BulkBatch::query()->whereKey($locked->bulk_batch_id)->lockForUpdate()->first();
            if (! $batch) {
                return null;
            }

            $unitCost = (int) $locked->credits_reserved;
            if ($unitCost > 0) {
                $this->creditLedger->deductCredits(
                    workspace: $batch->workspace_id,
                    amount: $unitCost,
                    referenceType: 'bulk_batch_article',
                    referenceId: $article->id,
                    idempotencyKey: "settle:batch:{$batch->id}:item:{$locked->id}",
                    metadata: [
                        'batch_id' => $batch->id,
                        'batch_uuid' => $batch->uuid,
                        'article_id' => $article->id,
                    ],
                    fromReserved: true
                );
            }

            $locked->forceFill([
                'status' => BulkBatchItem::STATUS_COMPLETED,
                'credits_settled' => $unitCost,
                'credits_reserved' => 0,
                'credit_settled_at' => now(),
            ])->save();

            $batch->forceFill([
                'completed_items' => (int) $batch->completed_items + 1,
                'credits_settled' => (int) $batch->credits_settled + $unitCost,
                'credits_reserved' => max(0, (int) $batch->credits_reserved - $unitCost),
            ])->save();

            return ['batch_id' => $batch->id, 'item_id' => $locked->id, 'planned_publish_at' => $locked->planned_publish_at];
        });

        if ($settled) {
            $this->costGuard->settleBatchItemBudget(
                $settled['batch_id'],
                $settled['item_id'],
                $this->costGuard->currentTotalCostUsd($article->fresh() ?? $article)
            );

            // Gán lịch đăng dự kiến (viết trước 4 ngày) sau khi bài đã chạy xong pipeline thật
            if ($settled['planned_publish_at'] && $article->scheduled_publish_at === null) {
                $article->forceFill(['scheduled_publish_at' => $settled['planned_publish_at']])->save();
            }

            if ($article->keyword_id) {
                Keyword::whereKey($article->keyword_id)->update(['status' => KeywordStatus::COMPLETED]);
            }

            if ($batch = BulkBatch::find($settled['batch_id'])) {
                $this->syncBatchStatus($batch);
            }
        }
    }

    /**
     * Đánh dấu item thất bại khi 1 job trong pipeline bài đơn lỗi vĩnh viễn:
     * hoàn credit 1 lần duy nhất, giải phóng ngân sách, không làm dừng lô.
     */
    public function markItemFailed(Article $article, string $error): void
    {
        $item = $this->findItemForArticle($article);
        if (! $item) {
            return;
        }

        $this->markItemFailedByItem($item, $error, $this->costGuard->currentTotalCostUsd($article));
    }

    public function markItemFailedByItem(BulkBatchItem $item, string $error, float $actualCostUsd = 0.0): void
    {
        $released = DB::transaction(function () use ($item, $error) {
            /** @var BulkBatchItem|null $locked */
            $locked = BulkBatchItem::query()->whereKey($item->id)->lockForUpdate()->first();
            if (! $locked || $locked->credit_settled_at !== null || $locked->credit_released_at !== null) {
                return null;
            }

            $batch = BulkBatch::query()->whereKey($locked->bulk_batch_id)->lockForUpdate()->first();
            if (! $batch) {
                return null;
            }

            $unitCost = (int) $locked->credits_reserved;
            if ($unitCost > 0) {
                try {
                    $this->creditLedger->releaseCredits(
                        workspace: $batch->workspace_id,
                        amount: $unitCost,
                        referenceType: 'bulk_batch_failed_item',
                        referenceId: $batch->id,
                        idempotencyKey: "release:batch:{$batch->id}:item:{$locked->id}",
                        reason: 'Tự động hoàn credit do bài viết trong lô bị lỗi: '.$error
                    );
                } catch (Throwable $e) {
                    Log::error('BulkBatch failed to refund reserved credits', [
                        'batch_id' => $batch->id,
                        'item_id' => $locked->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $locked->forceFill([
                'status' => BulkBatchItem::STATUS_FAILED,
                'error_message' => $error,
                'credits_reserved' => 0,
                'credit_released_at' => now(),
            ])->save();

            $batch->forceFill([
                'failed_items' => (int) $batch->failed_items + 1,
                'credits_reserved' => max(0, (int) $batch->credits_reserved - $unitCost),
            ])->save();

            return ['batch_id' => $batch->id, 'item_id' => $locked->id, 'keyword_id' => $locked->keyword_id];
        });

        if ($released) {
            $this->costGuard->settleBatchItemBudget($released['batch_id'], $released['item_id'], $actualCostUsd);

            if ($released['keyword_id']) {
                Keyword::whereKey($released['keyword_id'])->update(['status' => KeywordStatus::FAILED]);
            }

            if ($batch = BulkBatch::find($released['batch_id'])) {
                $this->syncBatchStatus($batch);
            }
        }
    }

    /**
     * Đánh dấu item bị bỏ qua (trùng từ khóa/intent, thiếu dữ liệu sau 2 vòng, vượt trần chi phí):
     * hoàn credit 1 lần duy nhất, giải phóng ngân sách, chuyển sang từ khóa kế tiếp.
     */
    public function markItemSkipped(Article $article, string $reason): void
    {
        $item = $this->findItemForArticle($article);
        if (! $item) {
            return;
        }

        $article->forceFill([
            'status' => ArticleStatus::FAILED,
            'review_notes' => '[Bỏ qua tự động] '.$reason,
        ])->save();

        $this->markItemSkippedByItem($item, $reason, $this->costGuard->currentTotalCostUsd($article));
    }

    public function markItemSkippedByItem(BulkBatchItem $item, string $reason, float $actualCostUsd = 0.0): void
    {
        $released = DB::transaction(function () use ($item, $reason) {
            /** @var BulkBatchItem|null $locked */
            $locked = BulkBatchItem::query()->whereKey($item->id)->lockForUpdate()->first();
            if (! $locked || $locked->credit_settled_at !== null || $locked->credit_released_at !== null) {
                return null;
            }

            $batch = BulkBatch::query()->whereKey($locked->bulk_batch_id)->lockForUpdate()->first();
            if (! $batch) {
                return null;
            }

            $unitCost = (int) $locked->credits_reserved;
            if ($unitCost > 0) {
                try {
                    $this->creditLedger->releaseCredits(
                        workspace: $batch->workspace_id,
                        amount: $unitCost,
                        referenceType: 'bulk_batch_skipped_item',
                        referenceId: $batch->id,
                        idempotencyKey: "release:skip:batch:{$batch->id}:item:{$locked->id}",
                        reason: 'Hoàn credit do bỏ qua từ khóa trong lô: '.$reason
                    );
                } catch (Throwable $e) {
                    Log::error('BulkBatch failed to refund skipped item credits', [
                        'batch_id' => $batch->id,
                        'item_id' => $locked->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $locked->forceFill([
                'status' => BulkBatchItem::STATUS_SKIPPED,
                'skip_reason' => $reason,
                'credits_reserved' => 0,
                'credit_released_at' => now(),
            ])->save();

            $batch->forceFill([
                'skipped_items' => (int) ($batch->skipped_items ?? 0) + 1,
                'credits_reserved' => max(0, (int) $batch->credits_reserved - $unitCost),
            ])->save();

            return ['batch_id' => $batch->id, 'item_id' => $locked->id, 'keyword_id' => $locked->keyword_id];
        });

        if ($released) {
            $this->costGuard->settleBatchItemBudget($released['batch_id'], $released['item_id'], $actualCostUsd);

            if ($batch = BulkBatch::find($released['batch_id'])) {
                $this->syncBatchStatus($batch);
            }
        }
    }

    /**
     * Đồng bộ trạng thái tổng thể của lô và bảng items JSON từ `bulk_batch_items`.
     */
    public function syncBatchStatus(BulkBatch $batch): BulkBatch
    {
        $items = BulkBatchItem::query()
            ->where('bulk_batch_id', $batch->id)
            ->orderBy('slot_index')
            ->orderBy('id')
            ->get();

        $activeCount = $items->whereIn('status', [
            BulkBatchItem::STATUS_PENDING,
            BulkBatchItem::STATUS_DISPATCHED,
        ])->count();

        $completedCount = $items->where('status', BulkBatchItem::STATUS_COMPLETED)->count();
        $failedCount = $items->where('status', BulkBatchItem::STATUS_FAILED)->count();
        $skippedCount = $items->where('status', BulkBatchItem::STATUS_SKIPPED)->count();

        $settings = (array) ($batch->generation_settings ?? []);
        $settings['items'] = $items->map(fn (BulkBatchItem $it) => [
            'id' => $it->id,
            'index' => $it->slot_index,
            'keyword_id' => $it->keyword_id,
            'keyword' => $it->original_keyword,
            'rewritten_title' => $it->rewritten_title,
            'rewrite_reason' => $it->rewrite_reason,
            'status' => $it->status,
            'article_id' => $it->article_id,
            'error' => $it->error_message,
            'skip_reason' => $it->skip_reason,
            'planned_publish_at' => $it->planned_publish_at?->toIso8601String(),
        ])->all();

        $update = [
            'completed_items' => $completedCount,
            'failed_items' => $failedCount,
            'skipped_items' => $skippedCount,
            'generation_settings' => $settings,
        ];

        if ($activeCount === 0 && ! $batch->isCompleted()) {
            $update['status'] = match (true) {
                $failedCount === 0 && ($completedCount > 0 || $skippedCount > 0) => 'completed',
                $completedCount > 0 || $skippedCount > 0 => 'partially_failed',
                default => 'failed',
            };
            $update['finished_at'] = now();
        }

        $batch->forceFill($update)->save();

        return $batch->fresh();
    }

    /**
     * Hủy lô bài viết và hoàn trả toàn bộ credit còn đang tạm giữ.
     */
    public function cancelBatch(BulkBatch $batch, ?string $reason = null): BulkBatch
    {
        if ($batch->isCompleted()) {
            return $batch;
        }

        $remainingReserved = (int) $batch->credits_reserved;

        if ($remainingReserved > 0) {
            $this->creditLedger->releaseCredits(
                workspace: $batch->workspace,
                amount: $remainingReserved,
                referenceType: 'bulk_batch_cancelled',
                referenceId: $batch->id,
                idempotencyKey: 'release:cancel:batch:'.$batch->id,
                reason: $reason ?: 'Hủy lô bài viết hàng loạt bởi người dùng.'
            );
        }

        BulkBatchItem::query()
            ->where('bulk_batch_id', $batch->id)
            ->whereIn('status', [BulkBatchItem::STATUS_PENDING, BulkBatchItem::STATUS_DISPATCHED])
            ->update([
                'status' => BulkBatchItem::STATUS_CANCELLED,
                'credits_reserved' => 0,
                'reserved_cost_usd' => 0,
                'credit_released_at' => now(),
            ]);

        $batch->update([
            'status' => 'cancelled',
            'credits_reserved' => 0,
            'reserved_cost_usd' => 0,
            'finished_at' => now(),
        ]);

        return $this->syncBatchStatus($batch->fresh());
    }

    /**
     * Lấy dữ liệu tiến độ thời gian thực của lô bài viết.
     */
    public function getProgress(BulkBatch|string $batchOrUuid): array
    {
        /** @var BulkBatch $batch */
        $batch = is_string($batchOrUuid)
            ? BulkBatch::where('uuid', $batchOrUuid)->firstOrFail()
            : $batchOrUuid;

        $total = max((int) $batch->total_items, 1);
        $processed = (int) ($batch->completed_items + $batch->failed_items + (int) ($batch->skipped_items ?? 0));
        $progressPercent = min(100.0, round(($processed / $total) * 100, 1));
        $settings = $batch->generation_settings ?? [];

        return [
            'id' => $batch->id,
            'uuid' => $batch->uuid,
            'name' => $batch->name,
            'status' => $batch->status,
            'total_items' => (int) $batch->total_items,
            'completed_items' => (int) $batch->completed_items,
            'failed_items' => (int) $batch->failed_items,
            'skipped_items' => (int) ($batch->skipped_items ?? 0),
            'progress_percent' => $progressPercent,
            'credits_reserved' => (int) $batch->credits_reserved,
            'credits_settled' => (int) $batch->credits_settled,
            'max_cost_usd' => (float) ($batch->max_cost_usd ?? 0),
            'actual_cost_usd' => (float) ($batch->actual_cost_usd ?? 0),
            'reserved_cost_usd' => (float) ($batch->reserved_cost_usd ?? 0),
            'lead_days' => (int) ($batch->lead_days ?? self::DEFAULT_LEAD_DAYS),
            'started_at' => $batch->started_at?->toIso8601String(),
            'finished_at' => $batch->finished_at?->toIso8601String(),
            'created_at' => $batch->created_at?->toIso8601String(),
            'generation_settings' => [
                'tone' => $settings['tone'] ?? 'professional',
                'target_word_count' => $settings['target_word_count'] ?? 1500,
                'include_images' => $settings['include_images'] ?? true,
                'auto_publish' => $settings['auto_publish'] ?? false,
                'unit_cost' => $settings['unit_cost'] ?? 18,
                'lead_days' => (int) ($batch->lead_days ?? self::DEFAULT_LEAD_DAYS),
            ],
            'items' => $settings['items'] ?? [],
        ];
    }

    protected function findItemForArticle(Article $article): ?BulkBatchItem
    {
        $itemId = data_get($article->pipeline_status, 'content_brief.bulk_batch_item_id');
        if ($itemId) {
            return BulkBatchItem::find((int) $itemId);
        }

        return BulkBatchItem::query()->where('article_id', $article->id)->first();
    }

    /**
     * Trích xuất danh sách Model Keyword từ request data.
     *
     * @return Keyword[]
     */
    protected function resolveKeywords(
        Workspace $workspace,
        Website $website,
        array $data,
        ?User $actor = null
    ): array {
        $results = [];
        $tenantId = $workspace->legacy_tenant_id ?: $workspace->id;

        if (! empty($data['keyword_ids']) && is_array($data['keyword_ids'])) {
            $existing = Keyword::where('workspace_id', $workspace->id)
                ->whereIn('id', $data['keyword_ids'])
                ->get();

            foreach ($existing as $kw) {
                $results[] = $kw;
            }

            return $results;
        }

        $rawKeywords = $data['keywords'] ?? [];
        if (is_string($rawKeywords)) {
            $rawKeywords = preg_split('/[\r\n,]+/', $rawKeywords);
        }

        if (is_array($rawKeywords)) {
            $cleanList = [];
            foreach ($rawKeywords as $k) {
                $text = is_array($k) ? ($k['keyword'] ?? '') : (string) $k;
                $text = trim($text);
                if ($text !== '' && ! in_array(mb_strtolower($text), $cleanList, true)) {
                    $cleanList[] = mb_strtolower($text);

                    /** @var Keyword $kwModel */
                    $kwModel = Keyword::firstOrCreate(
                        [
                            'workspace_id' => $workspace->id,
                            'keyword' => $text,
                        ],
                        [
                            'tenant_id' => $tenantId,
                            'workspace_id' => $workspace->id,
                            'website_id' => $website->id,
                            'campaign_id' => $data['campaign_id'] ?? null,
                            'user_id' => $actor?->id ?: ($workspace->owner_id ?: 1),
                            'language' => $website->default_language ?? 'vi',
                            'status' => KeywordStatus::PENDING,
                        ]
                    );

                    $results[] = $kwModel;
                }
            }
        }

        return $results;
    }
}
