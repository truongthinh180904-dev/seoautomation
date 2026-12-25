"use client";

import React from 'react';
import { Sparkles, Calendar, Target, Network, ExternalLink, AlertCircle, ArrowUpRight, FileText, RotateCcw } from 'lucide-react';
import ArticlePipelineStatus from '@/components/features/articles/ArticlePipelineStatus';
import Link from 'next/link';
import { cn } from '@/lib/utils';
import { Badge } from '@/components/ui/badge';

interface KeywordTableProps {
  keywords: Keyword[];
  isLoading: boolean;
  selectedIds: number[];
  onToggleSelectAll: () => void;
  onToggleSelect: (id: number) => void;
  onGenerateArticle: (id: number) => void;
  onViewDetail?: (kw: Keyword) => void;
  isGeneratingArticle?: boolean;
}

const INTENT_CONFIG: Record<string, { label: string; bg: string; text: string }> = {
  informational: { label: 'Thông tin', bg: 'bg-[#EAF3FF]', text: 'text-[#2583E9]' },
  commercial: { label: 'Thương mại', bg: 'bg-[#F1F5F9]', text: 'text-[#172B4D]' },
  transactional: { label: 'Giao dịch', bg: 'bg-[#ECFDF5]', text: 'text-[#16A36A]' },
  navigational: { label: 'Điều hướng', bg: 'bg-[#FEF6E7]', text: 'text-[#E9A23B]' },
};

function DifficultyBadge({ difficulty }: { difficulty: number | null }) {
  if (difficulty === null || difficulty === undefined) {
    return <span className="text-[#98A2B3] text-xs">-</span>;
  }

  let color = 'text-[#16A36A] bg-[#ECFDF5] border-[#A7F3D0]';
  let label = 'Dễ';
  if (difficulty > 60) {
    color = 'text-[#E35D5B] bg-[#FEF2F2] border-[#FECACA]';
    label = 'Khó';
  } else if (difficulty > 35) {
    color = 'text-[#E9A23B] bg-[#FEF6E7] border-[#FDE68A]';
    label = 'Vừa';
  }

  return (
    <div className="flex items-center gap-1.5">
      <span className={cn('px-2.5 py-0.5 rounded-full text-[11px] font-semibold border', color)}>
        {difficulty}
      </span>
      <span className="text-[11px] text-[#98A2B3] font-medium">{label}</span>
    </div>
  );
}

export default function KeywordTable({
  keywords,
  isLoading,
  selectedIds,
  onToggleSelectAll,
  onToggleSelect,
  onGenerateArticle,
  onViewDetail,
  isGeneratingArticle = false,
}: KeywordTableProps) {
  if (isLoading) {
    return (
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-12 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-[#2583E9] border-t-transparent" />
        <p className="mt-3 text-sm font-medium text-[#667085]">Đang tải danh sách từ khóa...</p>
      </div>
    );
  }

  if (!keywords?.length) {
    return (
      <div className="rounded-[14px] border border-dashed border-[#D5E0EC] bg-white p-12 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-[12px] bg-[#F8FAFC] text-[#98A2B3]">
          <Target className="h-6 w-6" />
        </div>
        <h3 className="mt-4 text-base font-semibold text-[#172B4D]">Chưa có từ khóa nào</h3>
        <p className="mt-1 text-sm text-[#667085]">
          Hãy khám phá từ khóa hạt giống mới, import từ Excel hoặc tạo chiến dịch SEO.
        </p>
      </div>
    );
  }

  const getStatusBadge = (status: string) => {
    const config: Record<string, { label: string; cls: string }> = {
      pending: { label: 'Mới', cls: 'bg-[#F1F5F9] text-[#667085]' },
      processing: { label: 'AI đang viết', cls: 'bg-[#EAF3FF] text-[#2583E9] animate-pulse' },
      completed: { label: 'Đã hoàn thành', cls: 'bg-[#ECFDF5] text-[#16A36A]' },
      failed: { label: 'Lỗi', cls: 'bg-[#FEF2F2] text-[#E35D5B]' },
      skipped: { label: 'Đã bỏ qua', cls: 'bg-[#F1F5F9] text-[#98A2B3]' },
    };
    const s = config[status] || config.pending;

    return (
      <span className={cn('px-2.5 py-0.5 rounded-full text-[11px] font-medium tracking-wide', s.cls)}>
        {s.label}
      </span>
    );
  };

  const getPipelineError = (kw: Keyword) => {
    const steps = Object.values(kw.article?.pipeline_status?.steps ?? {});
    const failedStep = steps.find((step) => step.status === 'failed');
    return failedStep?.error || kw.article?.review_notes || kw.article?.pipeline_status?.last_error;
  };

  return (
    <div className="rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden transition-all duration-200">
      <div className="overflow-x-auto">
        <table className="min-w-full divide-y divide-[#E8EDF3]">
          <thead className="bg-[#F8FAFC]">
            <tr>
              <th className="px-5 py-3.5 text-left w-10">
                <input
                  type="checkbox"
                  className="w-4 h-4 rounded border-[#D0D9E4] text-[#2583E9] focus:ring-[#2583E9] cursor-pointer"
                  onChange={onToggleSelectAll}
                  checked={selectedIds.length === keywords.length && keywords.length > 0}
                />
              </th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-[#667085] tracking-normal">Từ khóa & Ý định</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-[#667085] tracking-normal whitespace-nowrap">Volume</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-[#667085] tracking-normal whitespace-nowrap">Độ khó (KD)</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-[#667085] tracking-normal whitespace-nowrap">Cụm chủ đề / Chiến dịch</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-[#667085] tracking-normal whitespace-nowrap">Lịch đăng bài</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-[#667085] tracking-normal whitespace-nowrap">Trạng thái</th>
              <th className="px-5 py-3.5 text-right text-xs font-semibold text-[#667085] tracking-normal whitespace-nowrap">Thao tác</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#E8EDF3] bg-white">
            {keywords.map((kw) => {
              const isSelected = selectedIds.includes(kw.id);
              const intentInfo = kw.search_intent ? INTENT_CONFIG[kw.search_intent] : null;

              return (
                <tr
                  key={kw.id}
                  onClick={() => onToggleSelect(kw.id)}
                  className={cn(
                    'transition-colors duration-150 cursor-pointer group',
                    isSelected ? 'bg-[#EAF3FF]/50' : 'hover:bg-[#F8FAFC]'
                  )}
                >
                  <td className="px-5 py-3.5 whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                    <input
                      type="checkbox"
                      className="w-4 h-4 rounded border-[#D0D9E4] text-[#2583E9] focus:ring-[#2583E9] cursor-pointer"
                      checked={isSelected}
                      onChange={() => onToggleSelect(kw.id)}
                    />
                  </td>

                  <td className="px-4 py-3.5">
                    <div className="flex flex-col gap-1 max-w-sm">
                      <div className="flex items-center gap-2">
                        <span className="text-sm font-semibold text-[#172B4D] group-hover:text-[#2583E9] transition-colors">
                          {kw.keyword}
                        </span>
                        {kw.lsi_keywords && kw.lsi_keywords.length > 0 && (
                          <span className="text-[10px] font-medium px-2 py-0.5 rounded-full bg-[#F1F5F9] text-[#667085]" title={`LSI: ${kw.lsi_keywords.join(', ')}`}>
                            +{kw.lsi_keywords.length} LSI
                          </span>
                        )}
                      </div>
                      {intentInfo && (
                        <span className={cn('inline-flex items-center w-fit px-2 py-0.5 rounded-full text-[10px] font-medium', intentInfo.bg, intentInfo.text)}>
                          {intentInfo.label}
                        </span>
                      )}
                    </div>
                  </td>

                  <td className="px-4 py-3.5 whitespace-nowrap text-sm font-semibold text-[#172B4D]">
                    {kw.search_volume ? kw.search_volume.toLocaleString() : (
                      <span className="text-[#98A2B3] font-normal">-</span>
                    )}
                  </td>

                  <td className="px-4 py-3.5 whitespace-nowrap">
                    <DifficultyBadge difficulty={kw.difficulty} />
                  </td>

                  <td className="px-4 py-3.5 whitespace-nowrap">
                    <div className="flex flex-col gap-1">
                      {kw.topic_cluster ? (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-[#172B4D] bg-[#F1F5F9] px-2.5 py-0.5 rounded-full w-fit">
                          <Network className="w-3 h-3 shrink-0 text-[#2583E9]" />
                          <span className="max-w-[140px] truncate">{kw.topic_cluster.name}</span>
                        </span>
                      ) : kw.content_cluster ? (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-[#667085] bg-[#F1F5F9] px-2.5 py-0.5 rounded-full w-fit">
                          <Network className="w-3 h-3 shrink-0" />
                          <span className="max-w-[140px] truncate">{kw.content_cluster}</span>
                        </span>
                      ) : (
                        <span className="text-xs text-[#98A2B3]">Chưa vào cụm</span>
                      )}

                      {kw.campaign ? (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-[#2583E9] bg-[#EAF3FF] px-2.5 py-0.5 rounded-full w-fit">
                          <Target className="w-3 h-3 shrink-0" />
                          <span className="max-w-[140px] truncate">{kw.campaign.name}</span>
                        </span>
                      ) : null}
                    </div>
                  </td>

                  <td className="px-4 py-3.5 whitespace-nowrap">
                    {kw.scheduled_at ? (
                      <div className="flex items-center gap-1.5 text-xs font-medium text-[#16A36A] bg-[#ECFDF5] px-2.5 py-1 rounded-full w-fit">
                        <Calendar className="w-3.5 h-3.5 text-[#16A36A]" />
                        <span>{new Date(kw.scheduled_at).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })}</span>
                      </div>
                    ) : (
                      <span className="text-xs text-[#98A2B3]">Chưa xếp lịch</span>
                    )}
                  </td>

                  <td className="px-4 py-3.5 whitespace-nowrap">
                    <div>
                      {getStatusBadge(kw.status)}
                      {kw.article?.pipeline_status && (
                        <div className="mt-1">
                          <ArticlePipelineStatus pipeline={kw.article.pipeline_status} compact />
                        </div>
                      )}
                      {kw.status === 'failed' && getPipelineError(kw) && (
                        <div className="mt-1 max-w-[220px] truncate text-[11px] font-medium text-[#E35D5B] flex items-center gap-1" title={getPipelineError(kw) || undefined}>
                          <AlertCircle className="w-3 h-3 shrink-0" />
                          <span>{getPipelineError(kw)}</span>
                        </div>
                      )}
                    </div>
                  </td>

                  <td className="px-5 py-3.5 text-right whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                    <div className="flex items-center justify-end gap-2">
                      {(kw.article?.id || kw.article_id) ? (
                        <Link
                          href={`/articles/${kw.article?.id || kw.article_id}`}
                          className="inline-flex items-center gap-1 rounded-[9px] border border-[#A7F3D0] bg-[#ECFDF5] px-2.5 py-1.5 text-xs font-medium text-[#16A36A] transition-colors hover:bg-[#D1FAE5]"
                          title={kw.article?.title ? `Xem bài: ${kw.article.title}` : 'Xem bài viết đã tạo'}
                        >
                          <FileText className="h-3.5 w-3.5" />
                          <span>Xem bài</span>
                        </Link>
                      ) : null}

                      <button
                        type="button"
                        onClick={() => onViewDetail ? onViewDetail(kw) : null}
                        className="rounded-[9px] border border-[#E8EDF3] bg-white px-2.5 py-1.5 text-xs font-medium text-[#667085] transition-colors hover:bg-[#F8FAFC] hover:text-[#172B4D]"
                        title="Chi tiết từ khóa & cấu hình"
                      >
                        Chi tiết
                      </button>

                      <button
                        type="button"
                        onClick={() => onGenerateArticle(kw.id)}
                        disabled={isGeneratingArticle || kw.status === 'processing'}
                        className={cn(
                          "inline-flex items-center gap-1.5 rounded-[9px] px-3 py-1.5 text-xs font-medium transition-colors disabled:opacity-50",
                          (kw.article_id || kw.article?.id)
                            ? "bg-[#FEF6E7] hover:bg-[#FDE68A]/70 text-[#E9A23B] border border-[#FDE68A]"
                            : "bg-[#2583E9] hover:bg-[#1474D4] text-white"
                        )}
                        title={(kw.article_id || kw.article?.id) ? 'Khởi chạy lại quy trình viết bài mới cho từ khóa này' : 'Bắt đầu viết bài bằng AI'}
                      >
                        {(kw.article_id || kw.article?.id) ? (
                          <>
                            <RotateCcw className="h-3 w-3" />
                            <span>Viết lại</span>
                          </>
                        ) : (
                          <>
                            <Sparkles className="h-3 w-3" />
                            <span>Tạo bài</span>
                          </>
                        )}
                      </button>
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}
