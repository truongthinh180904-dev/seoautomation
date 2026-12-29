<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceStatus;
use App\Models\Workspace;
use App\Services\Bulk\DailyProductionReportService;
use Illuminate\Console\Command;

class SendDailyProductionReportCommand extends Command
{
    protected $signature = 'seo:send-daily-production-report {--workspace= : Specific workspace ID} {--date= : YYYY-MM-DD report date}';

    protected $description = 'Tổng hợp và lưu Báo cáo Sản xuất Cuối ngày lúc 21:00 (đã xong, đổi tiêu đề, bỏ qua, chờ duyệt, dữ liệu doanh nghiệp cần bổ sung).';

    public function handle(DailyProductionReportService $reportService): int
    {
        $query = Workspace::query()->where('status', WorkspaceStatus::ACTIVE);
        if ($this->option('workspace')) {
            $query->where('id', (int) $this->option('workspace'));
        }

        $date = $this->option('date') ? (string) $this->option('date') : null;
        $count = 0;

        foreach ($query->get() as $workspace) {
            $reportService->generateForWorkspace($workspace->id, null, $date);
            $count++;
        }

        $this->info("Generated {$count} daily production report(s).");

        return self::SUCCESS;
    }
}
