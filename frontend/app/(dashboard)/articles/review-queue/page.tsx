'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import {
  CheckSquare,
  ExternalLink,
  ShieldAlert,
  AlertTriangle,
  Clock,
  RefreshCw,
  FileCheck2,
  Loader2,
} from 'lucide-react';
import apiClient from '@/lib/api/client';
import { Button } from '@/components/ui/button';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';

interface ReviewQueueItem {
  id: number;
  title: string;
  focus_keyword?: string | null;
  website_id?: number | null;
  website_name?: string | null;
  seo_score?: number | null;
  word_count?: number | null;
  scheduled_publish_at?: string | null;
  risk_policy?: {
    industry_key: string;
    risk_level: 'low' | 'medium' | 'high' | string;
    allow_auto_publish: boolean;
  };
  can_bulk_approve: boolean;
  verified_facts_count: number;
  missing_data_notices: string[];
  autonomous_rewrite?: {
    original_title?: string;
    rewritten_title?: string;
    rewrite_reason?: string;
  } | null;
  rescheduled_unapproved?: {
    count?: number;
    next_scheduled_at?: string;
    reason?: string;
  } | null;
}

interface DailyReportData {
  report_date: string;
  summary: {
    completed_count: number;
    rewritten_count: number;
    skipped_count: number;
    pending_review_count: number;
    rescheduled_unapproved_count: number;
    missing_business_data_count: number;
    total_cost_usd: number;
    total_credits_settled: number;
  };
  missing_business_data: Array<{ notice: string; affected_articles: number }>;
  skipped_items: Array<{ keyword: string; skip_reason: string }>;
  rewritten_items: Array<{ original_title: string; rewritten_title: string; reason?: string }>;
}

export default function BatchReviewQueuePage() {
  const queryClient = useQueryClient();
  const [selectedIds, setSelectedIds] = useState<number[]>([]);

  const { data: queueRes, isLoading: loadingQueue } = useQuery<{ data: ReviewQueueItem[]; total: number }>({
    queryKey: ['articles-review-queue'],
    queryFn: async () => {
      const { data } = await apiClient.get('/articles/review-queue');
      return data;
    },
  });

  const { data: reportRes, isLoading: loadingReport } = useQuery<{ data: DailyReportData }>({
    queryKey: ['daily-production-report'],
    queryFn: async () => {
      const { data } = await apiClient.get('/articles/daily-production-report');
      return data;
    },
  });

  const bulkApproveMutation = useMutation({
    mutationFn: async (articleIds: number[]) => {
      const { data } = await apiClient.post('/articles/bulk-approve', { article_ids: articleIds });
      return data;
    },
    onSuccess: (res) => {
      toast.success(res.message || 'Đã phê duyệt hàng loạt thành công.');
      setSelectedIds([]);
      queryClient.invalidateQueries({ queryKey: ['articles-review-queue'] });
      queryClient.invalidateQueries({ queryKey: ['daily-production-report'] });
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
    onError: (err: unknown) => {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        'Không thể duyệt hàng loạt.';
      toast.error(msg);
    },
  });

  const items = queueRes?.data ?? [];
  const report = reportRes?.data;

  const toggleSelect = (item: ReviewQueueItem) => {
    if (!item.can_bulk_approve) {
      toast.warning('Ngành rủi ro cao không được duyệt hàng loạt — vui lòng mở từng bài để rà soát.');
      return;
    }
    setSelectedIds((prev) =>
      prev.includes(item.id) ? prev.filter((id) => id !== item.id) : [...prev, item.id]
    );
  };

  const selectAllEligible = () => {
    const eligible = items.filter((i) => i.can_bulk_approve).map((i) => i.id);
    setSelectedIds((prev) => (prev.length === eligible.length ? [] : eligible));
  };

  return (
    <div className="space-y-6 p-6 max-w-6xl mx-auto">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-xl font-bold text-[#172B4D]">Hàng chờ duyệt gộp & Báo cáo cuối ngày</h1>
          <p className="text-xs text-[#667085] mt-1">
            Bài viết được sản xuất trước lịch đăng 4 ngày. Ngành rủi ro cao (y tế, pháp lý, tài chính) bắt buộc mở từng bài để duyệt.
          </p>
        </div>

        <div className="flex items-center gap-2">
          <Button type="button" variant="outline" size="sm" onClick={selectAllEligible}>
            <CheckSquare className="h-4 w-4 mr-1.5" />
            Chọn tất cả bài hợp lệ
          </Button>
          <Button
            type="button"
            size="sm"
            disabled={selectedIds.length === 0 || bulkApproveMutation.isPending}
            onClick={() => bulkApproveMutation.mutate(selectedIds)}
            className="bg-[#16A36A] hover:bg-[#15803D] text-white"
          >
            {bulkApproveMutation.isPending ? (
              <Loader2 className="h-4 w-4 mr-1.5 animate-spin" />
            ) : (
              <FileCheck2 className="h-4 w-4 mr-1.5" />
            )}
            Duyệt {selectedIds.length > 0 ? `(${selectedIds.length})` : ''} bài đã chọn
          </Button>
        </div>
      </div>

      {/* Review Queue List */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden">
        <div className="border-b border-[#E8EDF3] px-5 py-3.5 flex items-center justify-between">
          <h2 className="text-sm font-semibold text-[#172B4D]">
            Bài đang chờ duyệt ({items.length})
          </h2>
        </div>

        {loadingQueue ? (
          <div className="p-8 text-center text-xs text-[#667085]">Đang tải hàng chờ duyệt...</div>
        ) : items.length === 0 ? (
          <div className="p-8 text-center text-xs text-[#667085]">
            Hiện không có bài viết nào đang chờ duyệt.
          </div>
        ) : (
          <div className="divide-y divide-[#E8EDF3]">
            {items.map((item) => {
              const isHighRisk = !item.can_bulk_approve;
              const isChecked = selectedIds.includes(item.id);
              return (
                <div
                  key={item.id}
                  className={cn(
                    'flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between',
                    isHighRisk && 'bg-red-50/20'
                  )}
                >
                  <div className="flex items-start gap-3 min-w-0">
                    <input
                      type="checkbox"
                      checked={isChecked}
                      disabled={isHighRisk}
                      onChange={() => toggleSelect(item)}
                      className="mt-1 h-4 w-4 rounded border-slate-300 disabled:opacity-40 disabled:cursor-not-allowed"
                      title={isHighRisk ? 'Ngành rủi ro cao — phải mở từng bài để duyệt' : 'Chọn duyệt gộp'}
                    />
                    <div className="space-y-1 min-w-0">
                      <div className="flex flex-wrap items-center gap-2">
                        <Link
                          href={`/articles/${item.id}`}
                          className="text-sm font-semibold text-[#172B4D] hover:text-[#2583E9] hover:underline"
                        >
                          {item.title}
                        </Link>
                        {item.risk_policy && (
                          <span
                            className={cn(
                              'rounded-full px-2 py-0.5 text-[10px] font-semibold border',
                              item.risk_policy.risk_level === 'high'
                                ? 'bg-red-50 text-red-700 border-red-200'
                                : item.risk_policy.risk_level === 'medium'
                                ? 'bg-amber-50 text-amber-700 border-amber-200'
                                : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                            )}
                          >
                            {item.risk_policy.risk_level.toUpperCase()} · {item.risk_policy.industry_key}
                          </span>
                        )}
                        {isHighRisk && (
                          <span className="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold text-red-700">
                            <ShieldAlert className="h-3 w-3" />
                            Phải mở từng bài để duyệt
                          </span>
                        )}
                      </div>

                      <div className="flex flex-wrap items-center gap-3 text-[11px] text-[#667085]">
                        <span>{item.website_name || `Website #${item.website_id}`}</span>
                        <span>· {item.verified_facts_count} dữ kiện xác minh</span>
                        {item.scheduled_publish_at && (
                          <span className="inline-flex items-center gap-1 text-[#172B4D] font-medium">
                            <Clock className="h-3 w-3 text-[#2583E9]" />
                            Lịch đăng: {new Date(item.scheduled_publish_at).toLocaleString('vi-VN')}
                          </span>
                        )}
                      </div>

                      {item.autonomous_rewrite?.rewritten_title && (
                        <p className="text-[11px] text-blue-700 bg-blue-50 rounded-md px-2.5 py-1">
                          Đã tự đổi tiêu đề từ &ldquo;{item.autonomous_rewrite.original_title}&rdquo; — Lý do:{' '}
                          {item.autonomous_rewrite.rewrite_reason}
                        </p>
                      )}

                      {item.rescheduled_unapproved && (item.rescheduled_unapproved.count ?? 0) > 0 && (
                        <p className="text-[11px] text-amber-800 bg-amber-50 rounded-md px-2.5 py-1 inline-flex items-center gap-1">
                          <RefreshCw className="h-3 w-3 shrink-0" />
                          Đã dời lịch {item.rescheduled_unapproved.count} lần do đến giờ đăng vẫn chưa duyệt.
                        </p>
                      )}

                      {item.missing_data_notices.length > 0 && (
                        <p className="text-[11px] text-amber-700 inline-flex items-center gap-1">
                          <AlertTriangle className="h-3 w-3 shrink-0" />
                          Thiếu dữ liệu: {item.missing_data_notices[0]}
                        </p>
                      )}
                    </div>
                  </div>

                  <Link
                    href={`/articles/${item.id}`}
                    className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-[#E8EDF3] bg-[#F8FAFC] px-3 py-1.5 text-xs font-medium text-[#172B4D] hover:bg-slate-100"
                  >
                    Mở bài
                    <ExternalLink className="h-3.5 w-3.5" />
                  </Link>
                </div>
              );
            })}
          </div>
        )}
      </div>

      {/* Daily Production Report (21:00) */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-4">
        <div className="flex items-center justify-between">
          <h2 className="text-sm font-semibold text-[#172B4D]">
            Báo cáo sản xuất cuối ngày (21:00)
          </h2>
          {report?.report_date && (
            <span className="text-xs text-[#667085]">Ngày {report.report_date.slice(0, 10)}</span>
          )}
        </div>

        {loadingReport || !report ? (
          <div className="text-xs text-[#667085]">Đang tổng hợp báo cáo...</div>
        ) : (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
              <div className="rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3">
                <p className="text-[11px] text-[#667085]">Đã xong</p>
                <p className="text-lg font-bold text-emerald-700">{report.summary.completed_count}</p>
              </div>
              <div className="rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3">
                <p className="text-[11px] text-[#667085]">Đổi tiêu đề</p>
                <p className="text-lg font-bold text-blue-700">{report.summary.rewritten_count}</p>
              </div>
              <div className="rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3">
                <p className="text-[11px] text-[#667085]">Bỏ qua</p>
                <p className="text-lg font-bold text-slate-700">{report.summary.skipped_count}</p>
              </div>
              <div className="rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3">
                <p className="text-[11px] text-[#667085]">Chờ duyệt</p>
                <p className="text-lg font-bold text-amber-700">{report.summary.pending_review_count}</p>
              </div>
              <div className="rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3">
                <p className="text-[11px] text-[#667085]">Chi phí AI</p>
                <p className="text-lg font-bold text-[#172B4D]">${report.summary.total_cost_usd.toFixed(3)}</p>
              </div>
            </div>

            {report.missing_business_data.length > 0 && (
              <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 text-xs space-y-1.5">
                <p className="font-semibold text-amber-900">Dữ liệu doanh nghiệp cần bổ sung:</p>
                <ul className="list-disc pl-5 space-y-1 text-amber-900">
                  {report.missing_business_data.map((m, idx) => (
                    <li key={idx}>
                      {m.notice} <span className="font-semibold">({m.affected_articles} bài ảnh hưởng)</span>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
