<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Models\WebsiteAutomationRule;
use App\Services\SEO\Intelligence\AuraActionEngineService;
use Illuminate\Console\Command;

class SendWeeklySeoDigestCommand extends Command
{
    protected $signature = 'seo:send-weekly-digest {--website= : Specific website ID}';

    protected $description = 'Tổng hợp và gửi Báo cáo Điều hành SEO Tuần (Claude Analyst + GA4/GSC) cho các website đã bật.';

    public function handle(AuraActionEngineService $actionEngine): int
    {
        $query = WebsiteAutomationRule::query()
            ->where('weekly_digest_enabled', true)
            ->with('website');

        if ($this->option('website')) {
            $query->where('website_id', (int) $this->option('website'));
        }

        $sent = 0;
        foreach ($query->get() as $rule) {
            if ($rule->website instanceof Website) {
                $actionEngine->sendWeeklyDigest($rule->website);
                $sent++;
            }
        }

        $this->info("Sent {$sent} weekly SEO digest(s).");

        return self::SUCCESS;
    }
}
