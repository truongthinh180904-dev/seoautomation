import React from 'react';
import type { QueueStat } from '@/hooks/useQueueStatus';

interface QueueStatsProps {
  stats: QueueStat[];
  isLoading: boolean;
}

function StatCard({ stat }: { stat: QueueStat }) {
  const total = stat.pending + stat.processing + stat.failed;

  return (
    <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5 hover:border-[#2583E9]/30 transition-colors">
      <div className="flex items-center justify-between mb-4">
        <h3 className="text-sm font-semibold text-[#172B4D]">{stat.label}</h3>
        <span className="text-[11px] font-mono bg-[#F8FAFC] border border-[#E8EDF3] text-[#667085] px-2.5 py-0.5 rounded-full">{stat.name}</span>
      </div>

      <div className="grid grid-cols-3 gap-2.5">
        <div className="text-center p-3 bg-[#FEF6E7] rounded-[10px] border border-[#E9A23B]/20">
          <div className="text-xl font-bold text-[#E9A23B]">{stat.pending}</div>
          <div className="text-[11px] font-semibold text-[#667085] mt-1 uppercase tracking-wide">Chờ</div>
        </div>
        <div className="text-center p-3 bg-[#EAF3FF] rounded-[10px] border border-[#2583E9]/20">
          <div className={`text-xl font-bold text-[#2583E9] ${stat.processing > 0 ? 'animate-pulse' : ''}`}>
            {stat.processing}
          </div>
          <div className="text-[11px] font-semibold text-[#667085] mt-1 uppercase tracking-wide">Đang chạy</div>
        </div>
        <div className="text-center p-3 bg-[#FEF2F2] rounded-[10px] border border-[#E35D5B]/20">
          <div className="text-xl font-bold text-[#E35D5B]">{stat.failed}</div>
          <div className="text-[11px] font-semibold text-[#667085] mt-1 uppercase tracking-wide">Lỗi</div>
        </div>
      </div>

      {total > 0 && (
        <div className="mt-4 h-1.5 bg-[#F8FAFC] rounded-full overflow-hidden flex">
          {stat.pending > 0 && (
            <div className="bg-[#E9A23B] h-full transition-all" style={{ width: `${(stat.pending / total) * 100}%` }} />
          )}
          {stat.processing > 0 && (
            <div className="bg-[#2583E9] h-full transition-all" style={{ width: `${(stat.processing / total) * 100}%` }} />
          )}
          {stat.failed > 0 && (
            <div className="bg-[#E35D5B] h-full transition-all" style={{ width: `${(stat.failed / total) * 100}%` }} />
          )}
        </div>
      )}
    </div>
  );
}

export default function QueueStats({ stats, isLoading }: QueueStatsProps) {
  if (isLoading) {
    return (
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
        {[...Array(4)].map((_, i) => (
          <div key={i} className="bg-white rounded-[14px] border border-[#E8EDF3] h-44 animate-pulse" />
        ))}
      </div>
    );
  }

  return (
    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
      {stats.map((stat) => (
        <StatCard key={stat.name} stat={stat} />
      ))}
    </div>
  );
}
