<?php

namespace App\Console\Commands;

use App\Enums\ArticleStatus;
use App\Enums\KeywordStatus;
use App\Models\Article;
use App\Models\CreditTransaction;
use App\Models\Keyword;
use App\Services\Billing\CreditLedgerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverLegacyPlaceholderArticlesCommand extends Command
{
    public const PLACEHOLDER_MARKER = 'Nội dung đang được khởi tạo hàng loạt';

    protected $signature = 'seo:recover-legacy-placeholders
        {--dry-run : Chỉ xem trước thay đổi, tuyệt đối không ghi vào database}
        {--force-production : Cho phép chạy khi APP_ENV=production sau khi đã xác nhận thủ công}';

    protected $description = 'Chuyển bài placeholder cũ về draft, hoàn credit bằng giao dịch mới (idempotent), trả từ khóa về pending và gỡ lịch để không tự chạy lại.';

    public function handle(CreditLedgerService $creditLedger): int
    {
        $env = (string) config('app.env', 'unknown');
        $conn = (string) config('database.default', 'unknown');
        $dbHost = (string) config("database.connections.{$conn}.host", '');
        $dbName = (string) config("database.connections.{$conn}.database", '');
        $isDryRun = (bool) $this->option('dry-run');

        $this->info(sprintf(
            'Môi trường: APP_ENV=%s | DB=%s (%s/%s) | Chế độ: %s',
            $env,
            $conn,
            $dbHost ?: 'local',
            $dbName,
            $isDryRun ? 'DRY-RUN (chỉ xem trước)' : 'THỰC THI THẬT'
        ));

        if ($env === 'production' && ! $isDryRun && ! $this->option('force-production')) {
            $this->error('Đang ở môi trường PRODUCTION! Dừng lại để đảm bảo an toàn. Dùng --dry-run để kiểm tra trước hoặc truyền --force-production sau khi đã xác nhận.');

            return self::FAILURE;
        }

        $placeholders = Article::query()
            ->where('content', 'like', '%'.self::PLACEHOLDER_MARKER.'%')
            ->orderBy('id')
            ->get();

        if ($placeholders->isEmpty()) {
            $this->info('Không tìm thấy bài viết placeholder cũ nào.');

            return self::SUCCESS;
        }

        $articleIds = $placeholders->pluck('id')->all();
        $keywordIds = $placeholders->pluck('keyword_id')->filter()->unique()->values()->all();

        // Tìm giao dịch trừ credit gốc của từng bài placeholder
        $deductTxs = CreditTransaction::query()
            ->where('reference_type', 'bulk_batch_article')
            ->whereIn('reference_id', $articleIds)
            ->orderBy('id')
            ->get()
            ->keyBy('reference_id');

        // Kiểm tra bài viết khác đang link tới các bài placeholder này (chỉ báo cáo, không sửa)
        $inboundLinks = $this->findInboundLinks($placeholders);

        $this->line('');
        $this->info("Tìm thấy {$placeholders->count()} bài placeholder:");

        $totalRefundPlanned = 0;
        $alreadyRefundedCount = 0;

        $rows = [];
        foreach ($placeholders as $article) {
            $tx = $deductTxs->get($article->id);
            $refundAmount = $tx ? abs((int) $tx->amount) : 0;
            $idempotencyKey = $this->refundIdempotencyKey($article->id);
            $alreadyRefunded = CreditTransaction::where('idempotency_key', $idempotencyKey)->exists();

            if ($alreadyRefunded) {
                $alreadyRefundedCount++;
            } else {
                $totalRefundPlanned += $refundAmount;
            }

            $rows[] = [
                'article_id' => $article->id,
                'keyword_id' => $article->keyword_id ?? '-',
                'status' => is_object($article->status) ? $article->status->value : (string) $article->status,
                'wp_url' => $article->wordpress_post_url ?: 'NULL',
                'scheduled_publish_at' => $article->scheduled_publish_at?->toDateTimeString() ?: 'NULL',
                'deducted_credit' => $refundAmount,
                'refund_state' => $alreadyRefunded ? 'ĐÃ HOÀN TRƯỚC ĐÓ (bỏ qua)' : ($refundAmount > 0 ? "Sẽ hoàn +{$refundAmount}" : '0'),
            ];
        }

        $this->table(
            ['Article #', 'Keyword #', 'Status', 'WP URL', 'Scheduled Publish', 'Đã trừ', 'Hoàn credit'],
            $rows
        );

        $keywords = empty($keywordIds)
            ? collect()
            : Keyword::whereIn('id', $keywordIds)->orderBy('id')->get();

        $this->info("Từ khóa liên kết sẽ trả về pending & gỡ lịch (scheduled_at = NULL): {$keywords->count()} từ khóa.");
        $this->info("Tổng credit dự kiến hoàn mới: +{$totalRefundPlanned} credit (đã hoàn trước đó: {$alreadyRefundedCount} bài).");

        if (! empty($inboundLinks)) {
            $this->warn('Cảnh báo bài viết khác đang link/tham chiếu tới bài placeholder (CHỈ BÁO CÁO, KHÔNG TỰ GỠ):');
            foreach ($inboundLinks as $hit) {
                $this->line("  - Article #{$hit['source_id']} ({$hit['source_title']}) -> Article #{$hit['target_id']} ({$hit['matched']})");
            }
        } else {
            $this->info('Không có bài viết nào khác link tới các bài placeholder này.');
        }

        if ($isDryRun) {
            $this->warn('[DRY-RUN] Chưa thực hiện bất kỳ thay đổi nào trên database.');

            return self::SUCCESS;
        }

        // Thực thi thật trong transaction (idempotent: chạy nhiều lần không hoàn credit 2 lần)
        $articlesUpdated = 0;
        $creditsRefundedTotal = 0;
        $refundTxCreated = 0;

        DB::transaction(function () use (
            $placeholders,
            $deductTxs,
            $keywordIds,
            $creditLedger,
            &$articlesUpdated,
            &$creditsRefundedTotal,
            &$refundTxCreated
        ) {
            foreach ($placeholders as $article) {
                // 1. Chuyển bài về DRAFT và gỡ lịch đăng (không xóa bài, không gỡ trên web)
                $note = '[Khôi phục placeholder cũ] Chuyển về draft, gỡ lịch đăng và hoàn credit theo yêu cầu.';
                $existingNotes = trim((string) $article->review_notes);
                $newNotes = str_contains($existingNotes, '[Khôi phục placeholder cũ]')
                    ? $existingNotes
                    : trim(($existingNotes !== '' ? $existingNotes."\n" : '').$note);

                $article->forceFill([
                    'status' => ArticleStatus::DRAFT,
                    'wp_status' => 'draft',
                    'scheduled_publish_at' => null,
                    'review_notes' => $newNotes,
                ])->save();
                $articlesUpdated++;

                // 2. Hoàn credit bằng giao dịch MỚI (không xóa giao dịch cũ), idempotent theo idempotency_key
                $tx = $deductTxs->get($article->id);
                $refundAmount = $tx ? abs((int) $tx->amount) : 0;
                $idempotencyKey = $this->refundIdempotencyKey($article->id);

                if ($refundAmount > 0 && $article->workspace_id && ! CreditTransaction::where('idempotency_key', $idempotencyKey)->exists()) {
                    $creditLedger->refundCredits(
                        workspace: (int) $article->workspace_id,
                        amount: $refundAmount,
                        referenceType: 'legacy_placeholder_recovery',
                        referenceId: $article->id,
                        idempotencyKey: $idempotencyKey,
                        reason: "Hoàn credit bài placeholder cũ Article #{$article->id} (giao dịch gốc Tx #{$tx->id})"
                    );
                    $creditsRefundedTotal += $refundAmount;
                    $refundTxCreated++;
                }
            }

            // 3. Trả 10 từ khóa về PENDING và gỡ lịch (scheduled_at = null) để không tự chạy lại
            if (! empty($keywordIds)) {
                Keyword::whereIn('id', $keywordIds)->update([
                    'status' => KeywordStatus::PENDING,
                    'scheduled_at' => null,
                ]);
            }
        });

        $this->info("Hoàn tất: đã chuyển {$articlesUpdated} bài về draft (gỡ lịch đăng), tạo {$refundTxCreated} giao dịch hoàn mới (+{$creditsRefundedTotal} credit), trả ".count($keywordIds).' từ khóa về pending (scheduled_at = NULL).');

        return self::SUCCESS;
    }

    public function refundIdempotencyKey(int $articleId): string
    {
        return "refund:legacy_placeholder:article:{$articleId}";
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Article>  $placeholders
     * @return array<int, array{source_id: int, source_title: string, target_id: int, matched: string}>
     */
    protected function findInboundLinks($placeholders): array
    {
        $needlesByTarget = [];
        foreach ($placeholders as $a) {
            foreach ([$a->wordpress_post_url, $a->canonical_url, $a->slug, $a->wp_slug] as $needle) {
                if (is_string($needle) && trim($needle) !== '') {
                    $needlesByTarget[$a->id][] = trim($needle);
                }
            }
        }

        if (empty($needlesByTarget)) {
            return [];
        }

        $hits = [];
        $others = Article::query()
            ->whereNotIn('id', $placeholders->pluck('id')->all())
            ->get(['id', 'title', 'content', 'internal_links']);

        foreach ($others as $other) {
            $haystack = (string) $other->content.' '.json_encode($other->internal_links);
            foreach ($needlesByTarget as $targetId => $needles) {
                foreach ($needles as $needle) {
                    if ($needle !== '' && stripos($haystack, $needle) !== false) {
                        $hits[] = [
                            'source_id' => $other->id,
                            'source_title' => (string) $other->title,
                            'target_id' => $targetId,
                            'matched' => $needle,
                        ];
                    }
                }
            }
        }

        return $hits;
    }
}
