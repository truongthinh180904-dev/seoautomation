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
  informational: { label: 'Thông tin', bg: 'bg-blue-50', text: 'text-blue-700' },
  commercial: { label: 'Thương mại', bg: 'bg-purple-50', text: 'text-purple-700' },
  transactional: { label: 'Giao dịch', bg: 'bg-emerald-50', text: 'text-emerald-700' },
  navigational: { label: 'Điều hướng', bg: 'bg-amber-50', text: 'text-amber-700' },
};

function DifficultyBadge({ difficulty }: { difficulty: number | null }) {
  if (difficulty === null || difficulty === undefined) {
    return <span className="text-slate-400 text-xs">-</span>;
  }

  let color = 'text-emerald-600 bg-emerald-50 border-emerald-200';
  let label = 'Dễ';
  if (difficulty > 60) {
    color = 'text-rose-600 bg-rose-50 border-rose-200';
    label = 'Khó';
  } else if (difficulty > 35) {
    color = 'text-amber-600 bg-amber-50 border-amber-200';
    label = 'Vừa';
  }

  return (
    <div className="flex items-center gap-1.5">
      <span className={cn('px-2 py-0.5 rounded-full text-[11px] font-semibold border', color)}>
        {difficulty}
      </span>
      <span className="text-[11px] text-slate-400 font-medium">{label}</span>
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
      <div className="rounded-2xl border border-slate-100 bg-white p-12 text-center shadow-xs">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" />
        <p className="mt-3 text-sm font-medium text-slate-500">Đang tải danh sách từ khóa...</p>
      </div>
    );
  }

  if (!keywords?.length) {
    return (
      <div className="rounded-3xl border border-dashed border-slate-200 bg-white p-12 text-center shadow-xs">
        <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-50 text-slate-400">
          <Target className="h-6 w-6" />
        </div>
        <h3 className="mt-4 text-base font-bold text-slate-800">Chưa có từ khóa nào</h3>
        <p className="mt-1 text-sm text-slate-500">
          Hãy khám phá từ khóa hạt giống mới, import từ Excel hoặc tạo chiến dịch SEO.
        </p>
      </div>
    );
  }

  const getStatusBadge = (status: string) => {
    const config: Record<string, { label: string; cls: string }> = {
      pending: { label: 'Mới', cls: 'bg-slate-100 text-slate-600' },
      processing: { label: 'AI đang viết', cls: 'bg-blue-100 text-blue-700 animate-pulse' },
      completed: { label: 'Đã hoàn thành', cls: 'bg-emerald-100 text-emerald-700' },
      failed: { label: 'Lỗi', cls: 'bg-rose-100 text-rose-700' },
      skipped: { label: 'Đã bỏ qua', cls: 'bg-slate-100 text-slate-400' },
    };
    const s = config[status] || config.pending;

    return (
      <span className={cn('px-2.5 py-0.5 rounded-full text-[11px] font-semibold tracking-wide', s.cls)}>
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
    <div className="rounded-3xl border border-slate-100 bg-white shadow-xs overflow-hidden transition-all duration-200">
      <div className="overflow-x-auto">
        <table className="min-w-full divide-y divide-slate-100">
          <thead className="bg-slate-50/70">
            <tr>
              <th className="px-5 py-3.5 text-left w-10">
                <input
                  type="checkbox"
                  className="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                  onChange={onToggleSelectAll}
                  checked={selectedIds.length === keywords.length && keywords.length > 0}
                />
              </th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500 tracking-normal">Từ khóa & Ý định</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500 tracking-normal whitespace-nowrap">Volume</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500 tracking-normal whitespace-nowrap">Độ khó (KD)</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500 tracking-normal whitespace-nowrap">Cụm chủ đề / Chiến dịch</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500 tracking-normal whitespace-nowrap">Lịch đăng bài</th>
              <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500 tracking-normal whitespace-nowrap">Trạng thái</th>
              <th className="px-5 py-3.5 text-right text-xs font-semibold text-slate-500 tracking-normal whitespace-nowrap">Thao tác</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100 bg-white">
            {keywords.map((kw) => {
              const isSelected = selectedIds.includes(kw.id);
              const intentInfo = kw.search_intent ? INTENT_CONFIG[kw.search_intent] : null;

              return (
                <tr
                  key={kw.id}
                  onClick={() => onToggleSelect(kw.id)}
                  className={cn(
                    'transition-colors duration-150 cursor-pointer group',
                    isSelected ? 'bg-blue-50/50' : 'hover:bg-slate-50/80'
                  )}
                >
                  <td className="px-5 py-4 whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                    <input
                      type="checkbox"
                      className="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                      checked={isSelected}
                      onChange={() => onToggleSelect(kw.id)}
                    />
                  </td>

                  <td className="px-4 py-4">
                    <div className="flex flex-col gap-1 max-w-sm">
                      <div className="flex items-center gap-2">
                        <span className="text-sm font-semibold text-slate-900 group-hover:text-blue-600 transition-colors">
                          {kw.keyword}
                        </span>
                        {kw.lsi_keywords && kw.lsi_keywords.length > 0 && (
                          <span className="text-[10px] font-medium px-1.5 py-0.2 rounded bg-slate-100 text-slate-500" title={`LSI: ${kw.lsi_keywords.join(', ')}`}>
                            +{kw.lsi_keywords.length} LSI
                          </span>
                        )}
                      </div>
                      {intentInfo && (
                        <span className={cn('inline-flex items-center w-fit px-2 py-0.5 rounded-full text-[10px] font-semibold', intentInfo.bg, intentInfo.text)}>
                          {intentInfo.label}
                        </span>
                      )}
                    </div>
                  </td>

                  <td className="px-4 py-4 whitespace-nowrap text-sm font-semibold text-slate-700">
                    {kw.search_volume ? kw.search_volume.toLocaleString() : (
                      <span className="text-slate-400 font-normal">-</span>
                    )}
                  </td>

                  <td className="px-4 py-4 whitespace-nowrap">
                    <DifficultyBadge difficulty={kw.difficulty} />
                  </td>

                  <td className="px-4 py-4 whitespace-nowrap">
                    <div className="flex flex-col gap-1">
                      {kw.topic_cluster ? (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-purple-700 bg-purple-50 px-2 py-0.5 rounded-md w-fit">
                          <Network className="w-3 h-3 shrink-0" />
                          <span className="max-w-[140px] truncate">{kw.topic_cluster.name}</span>
                        </span>
                      ) : kw.content_cluster ? (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md w-fit">
                          <Network className="w-3 h-3 shrink-0" />
                          <span className="max-w-[140px] truncate">{kw.content_cluster}</span>
                        </span>
                      ) : (
                        <span className="text-xs text-slate-400">Chưa vào cụm</span>
                      )}

                      {kw.campaign ? (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md w-fit">
                          <Target className="w-3 h-3 shrink-0" />
                          <span className="max-w-[140px] truncate">{kw.campaign.name}</span>
                        </span>
                      ) : null}
                    </div>
                  </td>

                  <td className="px-4 py-4 whitespace-nowrap">
                    {kw.scheduled_at ? (
                      <div className="flex items-center gap-1.5 text-xs font-medium text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg w-fit">
                        <Calendar className="w-3.5 h-3.5 text-emerald-600" />
                        <span>{new Date(kw.scheduled_at).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })}</span>
                      </div>
                    ) : (
                      <span className="text-xs text-slate-400">Chưa xếp lịch</span>
                    )}
                  </td>

                  <td className="px-4 py-4 whitespace-nowrap">
                    <div>
                      {getStatusBadge(kw.status)}
                      {kw.article?.pipeline_status && (
                        <div className="mt-1">
                          <ArticlePipelineStatus pipeline={kw.article.pipeline_status} compact />
                        </div>
                      )}
                      {kw.status === 'failed' && getPipelineError(kw) && (
                        <div className="mt-1 max-w-[220px] truncate text-[11px] font-medium text-rose-600 flex items-center gap-1" title={getPipelineError(kw) || undefined}>
                          <AlertCircle className="w-3 h-3 shrink-0" />
                          <span>{getPipelineError(kw)}</span>
                        </div>
                      )}
                    </div>
                  </td>

                  <td className="px-5 py-4 text-right whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                    <div className="flex items-center justify-end gap-2">
                      {(kw.article?.id || kw.article_id) ? (
                        <Link
                          href={`/articles/${kw.article?.id || kw.article_id}`}
                          className="inline-flex items-center gap-1 rounded-xl border border-emerald-200 bg-emerald-50/70 px-2.5 py-1.5 text-xs font-semibold text-emerald-700 transition-colors hover:bg-emerald-100 hover:text-emerald-800"
                          title={kw.article?.title ? `Xem bài: ${kw.article.title}` : 'Xem bài viết đã tạo'}
                        >
                          <FileText className="h-3.5 w-3.5" />
                          <span>Xem bài</span>
                        </Link>
                      ) : null}

                      <button
                        type="button"
                        onClick={() => onViewDetail ? onViewDetail(kw) : null}
                        className="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900"
                        title="Chi tiết từ khóa & cấu hình"
                      >
                        Chi tiết
                      </button>

                      <button
                        type="button"
                        onClick={() => onGenerateArticle(kw.id)}
                        disabled={isGeneratingArticle || kw.status === 'processing'}
                        className={cn(
                          "inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold shadow-xs transition-all disabled:opacity-50",
                          (kw.article_id || kw.article?.id)
                            ? "bg-amber-500 hover:bg-amber-600 text-white"
                            : "bg-blue-600 hover:bg-blue-700 text-white"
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
