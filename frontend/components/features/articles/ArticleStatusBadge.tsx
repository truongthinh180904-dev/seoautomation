import React from 'react';

type ArticleStatus = 'draft' | 'review' | 'approved' | 'rejected' | 'publishing' | 'published' | 'failed';

const statusConfig: Record<ArticleStatus, { label: string, classes: string }> = {
  draft: { label: 'Bản nháp', classes: 'bg-[#F8FAFC] text-[#667085] border-[#E8EDF3]' },
  review: { label: 'Chờ duyệt', classes: 'bg-[#EAF3FF] text-[#2583E9] border-[#2583E9]/20' },
  approved: { label: 'Đã duyệt', classes: 'bg-[#ECFDF5] text-[#16A36A] border-[#16A36A]/20' },
  rejected: { label: 'Từ chối', classes: 'bg-[#FEF6E7] text-[#E9A23B] border-[#E9A23B]/25' },
  publishing: { label: 'Đang đăng', classes: 'bg-[#EAF3FF] text-[#3895E8] border-[#3895E8]/25 animate-pulse' },
  published: { label: 'Đã đăng', classes: 'bg-[#ECFDF5] text-[#16A36A] border-[#16A36A]/25' },
  failed: { label: 'Thất bại', classes: 'bg-[#FEF2F2] text-[#E35D5B] border-[#E35D5B]/25' },
};

export default function ArticleStatusBadge({ status }: { status: ArticleStatus | string }) {
  const config = statusConfig[status as ArticleStatus] || { label: status, classes: 'bg-[#F8FAFC] text-[#667085] border-[#E8EDF3]' };
  
  return (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium border ${config.classes}`}>
      {config.label}
    </span>
  );
}
