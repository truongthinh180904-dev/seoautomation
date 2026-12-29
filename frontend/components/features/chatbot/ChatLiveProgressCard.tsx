'use client';

import React from 'react';
import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import {
  Loader2,
  CheckCircle2,
  AlertCircle,
  ExternalLink,
  Clock,
  SkipForward,
  Sparkles,
  FileText,
} from 'lucide-react';
import apiClient from '@/lib/api/client';
import { cn } from '@/lib/utils';

interface ChatLiveProgressCardProps {
  articleId?: number;
  batchUuid?: string;
  initialTitle?: string;
}

interface LiveArticleData {
  id: number;
  title: string;
  status: string;
  seo_score?: number | null;
  word_count?: number | null;
  pipeline_status?: {
    current?: string;
    last_error?: string | null;
  } | null;
  autonomous_rewrite?: {
    original_title?: string;
    rewritten_title?: string;
    rewrite_reason?: string;
  } | null;
  missing_data_notices?: string[];
  last_error?: string | null;
}

interface LiveBatchItem {
  id?: number;
  keyword: string;
  status: string;
  article_id?: number | null;
  rewritten_title?: string | null;
  rewrite_reason?: string | null;
  skip_reason?: string | null;
  error?: string | null;
}

interface LiveBatchData {
  id: number;
  uuid: string;
  name: string;
  status: string;
  total_items: number;
  completed_items: number;
  failed_items: number;
  skipped_items?: number;
  progress_percent: number;
  actual_cost_usd?: number;
  max_cost_usd?: number;
  items: LiveBatchItem[];
}

const STEP_LABELS: Record<string, string> = {
  queued: 'Đang chờ trong hàng đợi',
  serp_research: 'Đang phân tích Top 10 SERP',
  competitor_crawl: 'Đang đối chiếu nguồn & dữ kiện',
  outline: 'Đang lập dàn ý từ dữ kiện xác minh',
  writing: 'Đang viết bài SEO',
  seo_metadata: 'Đang tối ưu SEO Metadata',
  quality_check: 'Đang kiểm định QA & Gate',
  done: 'Hoàn tất pipeline',
};

export function ChatLiveProgressCard({
  articleId,
  batchUuid,
  initialTitle,
}: ChatLiveProgressCardProps) {
  const { data: articleData } = useQuery<LiveArticleData>({
    queryKey: ['chat-live-article', articleId],
    queryFn: async () => {
      const { data } = await apiClient.get(`/articles/${articleId}`);
      return data?.data ?? data;
    },
    enabled: Boolean(articleId && !batchUuid),
    refetchInterval: (query) => {
      const a = query.state.data;
      if (!a) return 4000;
      const terminal = ['review', 'approved', 'published', 'failed'].includes(a.status);
      return terminal ? false : 4000;
    },
  });

  const { data: batchData } = useQuery<LiveBatchData>({
    queryKey: ['chat-live-batch', batchUuid],
    queryFn: async () => {
      const { data } = await apiClient.get(`/bulk-batches/${batchUuid}/progress`);
      return data?.data ?? data;
    },
    enabled: Boolean(batchUuid),
    refetchInterval: (query) => {
      const b = query.state.data;
      if (!b) return 4000;
      const terminal = ['completed', 'partially_failed', 'failed', 'cancelled'].includes(b.status);
      return terminal ? false : 4000;
    },
  });

  if (batchUuid && batchData) {
    const isRunning = ['pending', 'processing'].includes(batchData.status);
    return (
      <div className="mt-3 rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3.5 text-xs space-y-2.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2 font-semibold text-[#172B4D]">
            {isRunning ? (
              <Loader2 className="h-4 w-4 animate-spin text-[#2583E9]" />
            ) : (
              <CheckCircle2 className="h-4 w-4 text-emerald-600" />
            )}
            <span>
              {batchData.name} ({batchData.progress_percent}%)
            </span>
          </div>
          <div className="flex items-center gap-2 text-[11px] text-[#667085]">
            <span>Xong: {batchData.completed_items}</span>
            <span>· Bỏ qua: {batchData.skipped_items ?? 0}</span>
            <span>· Lỗi: {batchData.failed_items}</span>
            <Link
              href="/articles/review-queue"
              className="inline-flex items-center gap-1 font-medium text-[#2583E9] hover:underline"
            >
              Hàng chờ duyệt
              <ExternalLink className="h-3 w-3" />
            </Link>
          </div>
        </div>

        <div className="space-y-1.5">
          {(batchData.items || []).map((item, idx) => (
            <div
              key={item.id ?? idx}
              className="rounded-lg border border-[#E8EDF3] bg-white px-3 py-2 space-y-1"
            >
              <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-1.5 min-w-0">
                  {item.status === 'completed' ? (
                    <CheckCircle2 className="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                  ) : item.status === 'failed' ? (
                    <AlertCircle className="h-3.5 w-3.5 shrink-0 text-red-600" />
                  ) : item.status === 'skipped' ? (
                    <SkipForward className="h-3.5 w-3.5 shrink-0 text-amber-600" />
                  ) : (
                    <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin text-[#2583E9]" />
                  )}
                  <span className="font-medium text-[#172B4D] truncate">
                    {item.rewritten_title || item.keyword}
                  </span>
                </div>

                <div className="flex items-center gap-2 shrink-0">
                  <span
                    className={cn(
                      'rounded-full px-2 py-0.5 text-[10px] font-semibold',
                      item.status === 'completed'
                        ? 'bg-emerald-50 text-emerald-700'
                        : item.status === 'failed'
                        ? 'bg-red-50 text-red-700'
                        : item.status === 'skipped'
                        ? 'bg-amber-50 text-amber-700'
                        : 'bg-blue-50 text-blue-700'
                    )}
                  >
                    {item.status === 'completed'
                      ? 'Chờ duyệt / Xong'
                      : item.status === 'failed'
                      ? 'Lỗi'
                      : item.status === 'skipped'
                      ? 'Bỏ qua'
                      : 'Đang xử lý'}
                  </span>
                  {item.article_id && (
                    <Link
                      href={`/articles/${item.article_id}`}
                      className="inline-flex items-center gap-0.5 text-[11px] font-medium text-[#2583E9] hover:underline"
                    >
                      #{item.article_id}
                      <ExternalLink className="h-3 w-3" />
                    </Link>
                  )}
                </div>
              </div>

              {item.rewritten_title && (
                <p className="text-[11px] text-blue-700">
                  <Sparkles className="inline h-3 w-3 mr-1" />
                  Đổi tiêu đề từ &ldquo;{item.keyword}&rdquo; — {item.rewrite_reason}
                </p>
              )}
              {item.skip_reason && (
                <p className="text-[11px] text-amber-700">Lý do bỏ qua: {item.skip_reason}</p>
              )}
              {item.error && (
                <p className="text-[11px] text-red-600">Lỗi: {item.error}</p>
              )}
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (articleId) {
    const status = articleData?.status ?? 'draft';
    const step = articleData?.pipeline_status?.current ?? 'queued';
    const isFailed = status === 'failed';
    const isReview = status === 'review';
    const isApprovedOrPublished = status === 'approved' || status === 'published';
    const isRunning = !isFailed && !isReview && !isApprovedOrPublished;
    const errorMsg = articleData?.last_error || articleData?.pipeline_status?.last_error;

    return (
      <div className="mt-3 rounded-xl border border-[#E8EDF3] bg-[#F8FAFC] p-3.5 text-xs space-y-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2 min-w-0">
            {isRunning ? (
              <Loader2 className="h-4 w-4 shrink-0 animate-spin text-[#2583E9]" />
            ) : isFailed ? (
              <AlertCircle className="h-4 w-4 shrink-0 text-red-600" />
            ) : isReview ? (
              <Clock className="h-4 w-4 shrink-0 text-amber-600" />
            ) : (
              <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />
            )}
            <span className="font-semibold text-[#172B4D] truncate">
              {articleData?.title || initialTitle || `Bài viết #${articleId}`}
            </span>
          </div>

          <Link
            href={`/articles/${articleId}`}
            className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-[#E8EDF3] bg-white px-2.5 py-1 text-[11px] font-medium text-[#2583E9] hover:bg-slate-50"
          >
            <FileText className="h-3 w-3" />
            Mở bài #{articleId}
            <ExternalLink className="h-3 w-3" />
          </Link>
        </div>

        <div className="flex flex-wrap items-center gap-2 text-[11px] text-[#667085]">
          <span
            className={cn(
              'rounded-full px-2 py-0.5 font-semibold',
              isFailed
                ? 'bg-red-50 text-red-700'
                : isReview
                ? 'bg-amber-50 text-amber-700'
                : isApprovedOrPublished
                ? 'bg-emerald-50 text-emerald-700'
                : 'bg-blue-50 text-blue-700'
            )}
          >
            {isFailed
              ? 'Lỗi xử lý'
              : isReview
              ? 'Chờ duyệt'
              : isApprovedOrPublished
              ? status === 'published'
                ? 'Đã xuất bản'
                : 'Đã duyệt'
              : STEP_LABELS[step] || `Đang xử lý (${step})`}
          </span>
          {articleData?.word_count ? <span>· {articleData.word_count} từ</span> : null}
          {articleData?.seo_score != null ? <span>· SEO {articleData.seo_score}/100</span> : null}
        </div>

        {articleData?.autonomous_rewrite?.rewritten_title && (
          <p className="text-[11px] text-blue-700 bg-blue-50 rounded-md px-2.5 py-1">
            Đã đổi tiêu đề từ &ldquo;{articleData.autonomous_rewrite.original_title}&rdquo; — Lý do:{' '}
            {articleData.autonomous_rewrite.rewrite_reason}
          </p>
        )}

        {errorMsg && (
          <p className="text-[11px] text-red-700 bg-red-50 rounded-md px-2.5 py-1">
            Lỗi pipeline: {errorMsg}
          </p>
        )}

        {articleData?.missing_data_notices && articleData.missing_data_notices.length > 0 && (
          <p className="text-[11px] text-amber-800 bg-amber-50 rounded-md px-2.5 py-1">
            Cần bổ sung dữ liệu: {articleData.missing_data_notices[0]}
          </p>
        )}
      </div>
    );
  }

  return null;
}
