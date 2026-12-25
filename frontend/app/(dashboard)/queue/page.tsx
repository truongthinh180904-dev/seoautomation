"use client";

import { useState } from 'react';
import QueueStats from '@/components/features/queue/QueueStats';
import JobProgressBar from '@/components/features/queue/JobProgressBar';
import AgentPipelineView from '@/components/features/queue/AgentPipelineView';
import { useQueueStatus, useRetryJob } from '@/hooks/useQueueStatus';
import { RefreshCcw, AlertTriangle, RotateCcw } from 'lucide-react';
import { toast } from 'sonner';

export default function QueueMonitorPage() {
  const { data, isLoading, refetch, isFetching, dataUpdatedAt } = useQueueStatus();
  const { retry } = useRetryJob();
  const [retryingId, setRetryingId] = useState<number | null>(null);

  const stats = data?.stats ?? [];
  const failedJobs = data?.failed_jobs ?? [];

  const totalPending    = stats.reduce((s, q) => s + q.pending, 0);
  const totalProcessing = stats.reduce((s, q) => s + q.processing, 0);
  const totalFailed     = stats.reduce((s, q) => s + q.failed, 0);
  const grandTotal      = totalPending + totalProcessing + totalFailed;

  const handleRetry = async (jobId: number) => {
    setRetryingId(jobId);
    try {
      await retry(jobId);
      toast.success('Job đã được đẩy vào queue để thử lại!');
      refetch();
    } catch {
      toast.error('Không thể retry job này.');
    } finally {
      setRetryingId(null);
    }
  };

  const lastUpdated = dataUpdatedAt
    ? new Date(dataUpdatedAt).toLocaleTimeString('vi-VN')
    : '—';

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div>
          <h1 className="text-xl md:text-2xl font-semibold text-[#172B4D] tracking-tight">Queue Monitor</h1>
          <p className="text-xs text-[#667085] mt-1">
            Theo dõi luồng xử lý AI — tự làm mới mỗi 15 giây
            <span className="ml-2 text-[#98A2B3]">· Cập nhật lần cuối: {lastUpdated}</span>
          </p>
        </div>
        <button
          onClick={() => refetch()}
          disabled={isFetching}
          className="flex items-center gap-2 px-4 py-2 bg-white border border-[#E8EDF3] text-[#172B4D] rounded-[9px] text-xs font-semibold hover:bg-[#F8FAFC] transition-colors shadow-[0_1px_2px_rgba(16,24,40,0.03)] disabled:opacity-50 cursor-pointer"
        >
          <RefreshCcw className={`w-3.5 h-3.5 text-[#2583E9] ${isFetching ? 'animate-spin' : ''}`} />
          {isFetching ? 'Đang làm mới...' : 'Làm mới ngay'}
        </button>
      </div>

      {/* Summary bar */}
      {grandTotal > 0 && (
        <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-6">
          <h2 className="text-xs font-semibold text-[#667085] uppercase tracking-wider mb-4">Tổng quan tất cả queues</h2>
          <JobProgressBar
            label="Toàn hệ thống"
            pending={totalPending}
            processing={totalProcessing}
            failed={totalFailed}
            total={grandTotal}
          />
        </div>
      )}

      {/* Per-queue stats */}
      <QueueStats stats={stats} isLoading={isLoading} />

      {/* Pipeline view */}
      <AgentPipelineView />

      {/* Failed Jobs */}
      <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden">
        <div className="flex items-center justify-between px-6 py-4 border-b border-[#E8EDF3] bg-[#F8FAFC]">
          <h2 className="text-sm font-semibold text-[#172B4D] flex items-center gap-2">
            <AlertTriangle className="w-4 h-4 text-[#E35D5B]" />
            Failed Jobs
            {failedJobs.length > 0 && (
              <span className="ml-1 bg-[#FEF2F2] text-[#E35D5B] text-xs font-semibold px-2.5 py-0.5 rounded-full">
                {failedJobs.length}
              </span>
            )}
          </h2>
        </div>

        {failedJobs.length === 0 ? (
          <div className="text-center py-12 text-[#667085] text-sm font-medium">
            <div className="text-3xl mb-2">🎉</div>
            Không có job lỗi nào. Hệ thống đang chạy tốt!
          </div>
        ) : (
          <div className="divide-y divide-[#E8EDF3]">
            {failedJobs.map((job) => (
              <div key={job.id} className="px-6 py-4 hover:bg-[#F8FAFC] transition-colors group">
                <div className="flex items-start justify-between gap-4">
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center gap-2 mb-1.5">
                      <span className="text-sm font-semibold text-[#172B4D] truncate">
                        {job.payload?.displayName || `Job #${job.id}`}
                      </span>
                      <span className="flex-shrink-0 text-xs bg-[#FEF2F2] text-[#E35D5B] px-2.5 py-0.5 rounded-full font-semibold">
                        {job.queue}
                      </span>
                    </div>
                    <p className="text-xs font-mono text-[#E35D5B] bg-[#FEF2F2] p-2.5 rounded-[9px] border border-[#E35D5B]/20 line-clamp-2">
                      {job.exception}
                    </p>
                    <p className="text-xs text-[#98A2B3] mt-2">
                      Thất bại lúc: {new Date(job.failed_at).toLocaleString('vi-VN')}
                    </p>
                  </div>
                  <button
                    onClick={() => handleRetry(job.id)}
                    disabled={retryingId === job.id}
                    className="flex-shrink-0 flex items-center gap-1.5 px-3.5 py-2 border border-[#2583E9]/20 bg-[#EAF3FF] text-[#2583E9] rounded-[9px] text-xs font-semibold hover:bg-[#2583E9] hover:text-white transition-colors disabled:opacity-50 cursor-pointer"
                  >
                    <RotateCcw className={`w-3.5 h-3.5 ${retryingId === job.id ? 'animate-spin' : ''}`} />
                    Retry
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
