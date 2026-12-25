import React from 'react';

interface JobProgressBarProps {
  label: string;
  pending: number;
  processing: number;
  failed: number;
  total: number;
}

export default function JobProgressBar({ label, pending, processing, failed, total }: JobProgressBarProps) {
  const done = total - pending - processing - failed;
  const pct = (n: number) => total > 0 ? Math.round((n / total) * 100) : 0;

  return (
    <div className="space-y-2.5">
      <div className="flex justify-between items-center text-sm">
        <span className="font-semibold text-[#172B4D]">{label}</span>
        <span className="text-[#98A2B3] font-mono text-xs">{total} jobs</span>
      </div>
      <div className="h-2.5 bg-[#F8FAFC] border border-[#E8EDF3] rounded-full overflow-hidden flex gap-px">
        {done > 0 && (
          <div className="bg-[#16A36A] h-full rounded-l-full transition-all duration-500" style={{ width: `${pct(done)}%` }} title={`Done: ${done}`} />
        )}
        {processing > 0 && (
          <div className="bg-[#2583E9] h-full animate-pulse transition-all duration-500" style={{ width: `${pct(processing)}%` }} title={`Processing: ${processing}`} />
        )}
        {pending > 0 && (
          <div className="bg-[#E9A23B] h-full transition-all duration-500" style={{ width: `${pct(pending)}%` }} title={`Pending: ${pending}`} />
        )}
        {failed > 0 && (
          <div className="bg-[#E35D5B] h-full rounded-r-full transition-all duration-500" style={{ width: `${pct(failed)}%` }} title={`Failed: ${failed}`} />
        )}
      </div>
      <div className="flex flex-wrap gap-4 text-xs font-medium text-[#667085]">
        <span className="flex items-center gap-1.5"><span className="w-2 h-2 rounded-full bg-[#16A36A] inline-block"></span>Xong: {done}</span>
        <span className="flex items-center gap-1.5"><span className="w-2 h-2 rounded-full bg-[#2583E9] inline-block"></span>Đang: {processing}</span>
        <span className="flex items-center gap-1.5"><span className="w-2 h-2 rounded-full bg-[#E9A23B] inline-block"></span>Chờ: {pending}</span>
        <span className="flex items-center gap-1.5"><span className="w-2 h-2 rounded-full bg-[#E35D5B] inline-block"></span>Lỗi: {failed}</span>
      </div>
    </div>
  );
}
