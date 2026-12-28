"use client";

import { Loader2, WalletCards, FileText, AlertTriangle } from 'lucide-react';
import { useUsageAnalytics } from '@/hooks/useAnalytics';

function ProgressCard({
  title,
  used,
  limit,
  suffix,
}: {
  title: string;
  used: number;
  limit: number | null;
  suffix?: string;
}) {
  const percent = limit && limit > 0 ? Math.min(100, Math.round((used / limit) * 100)) : 0;
  const isWarning = percent >= 80;

  return (
    <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
      <div className="flex items-center justify-between">
        <div>
          <p className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">{title}</p>
          <p className="mt-2 text-2xl font-bold text-[#172B4D]">
            {suffix === '$' ? `$${used.toFixed(4)}` : used}
            <span className="text-sm font-medium text-[#98A2B3]">
              {' / '}
              {limit === null ? 'unlimited' : suffix === '$' ? `$${limit.toFixed(2)}` : limit}
            </span>
          </p>
        </div>
        <div className={`flex h-10 w-10 items-center justify-center rounded-[10px] ${isWarning ? 'bg-[#FEF6E7] text-[#E9A23B]' : 'bg-[#EAF3FF] text-[#2583E9]'}`}>
          {isWarning ? <AlertTriangle className="h-5 w-5" /> : <FileText className="h-5 w-5" />}
        </div>
      </div>
      <div className="mt-4 h-2.5 rounded-full bg-[#F1F5F9]">
        <div
          className={`h-2.5 rounded-full transition-all ${isWarning ? 'bg-[#E9A23B]' : 'bg-[#2583E9]'}`}
          style={{ width: `${limit === null ? 0 : percent}%` }}
        />
      </div>
      <p className="mt-2 text-xs font-medium text-[#667085]">{limit === null ? 'Không giới hạn trong plan hiện tại' : `${percent}% đã dùng tháng này`}</p>
    </div>
  );
}

export default function UsageAnalyticsPage() {
  const { data, isLoading } = useUsageAnalytics();
  const usage = data as UsageAnalytics | undefined;

  if (isLoading) {
    return (
      <div className="flex h-[60vh] items-center justify-center">
        <Loader2 className="h-8 w-8 animate-spin text-[#2583E9]" />
      </div>
    );
  }

  if (!usage) {
    return <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 text-sm text-[#667085] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">Không tải được usage analytics.</div>;
  }

  const jobCosts = Object.entries(usage.cost_by_job_type);

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#172B4D]">AI Cost & Quota</h1>
        <p className="mt-1 text-sm text-[#667085]">Theo dõi số bài và chi phí AI theo billing cycle hiện tại.</p>
      </div>

      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-center gap-3.5">
          <div className="flex h-10 w-10 items-center justify-center rounded-[10px] bg-[#ECFDF5] text-[#16A36A]">
            <WalletCards className="h-5 w-5" />
          </div>
          <div>
            <p className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Current plan</p>
            <p className="text-lg font-bold capitalize text-[#172B4D]">{usage.subscription.plan.name}</p>
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <ProgressCard
          title="Articles"
          used={usage.quota.articlesUsed}
          limit={usage.quota.articlesLimit}
        />
        <ProgressCard
          title="AI Cost"
          used={usage.quota.costUsedUsd}
          limit={usage.quota.costLimitUsd}
          suffix="$"
        />
      </div>

      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <h2 className="text-[15px] font-semibold text-[#172B4D]">Cost by job type</h2>
        <div className="mt-4 space-y-2.5">
          {jobCosts.length === 0 ? (
            <p className="text-sm text-[#667085]">Chưa có AI usage log trong tháng này.</p>
          ) : (
            jobCosts.map(([jobType, cost]) => (
              <div key={jobType} className="flex items-center justify-between rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] px-4 py-3">
                <span className="text-sm font-medium text-[#172B4D]">{jobType}</span>
                <span className="text-sm font-semibold text-[#2583E9] tabular-nums">${cost.toFixed(6)}</span>
              </div>
            ))
          )}
        </div>
      </div>
    </div>
  );
}
