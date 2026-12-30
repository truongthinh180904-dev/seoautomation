'use client';

import React from 'react';
import {
  Sparkles,
  CheckCircle2,
  Loader2,
  Circle,
  AlertCircle,
  FileText,
  Image as ImageIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';

interface ArticleGeneratingStateProps {
  title?: string | null;
  keyword?: string | null;
  status?: string | null;
  pipeline?: ArticlePipelineStatus | null;
}

const DEFAULT_PIPELINE_LABELS: Array<{ key: string; label: string }> = [
  { key: 'serp_research', label: 'Phân tích SERP' },
  { key: 'competitor_crawl', label: 'Đối chiếu nguồn' },
  { key: 'outline', label: 'Tạo dàn ý' },
  { key: 'writing', label: 'Viết bài AI' },
  { key: 'media_download', label: 'Ảnh minh họa' },
  { key: 'seo_metadata', label: 'Tối ưu SEO' },
  { key: 'quality_check', label: 'Kiểm định QA' },
];

export default function ArticleGeneratingState({
  title,
  keyword,
  status,
  pipeline,
}: ArticleGeneratingStateProps) {
  const steps = Object.values(pipeline?.steps ?? {});
  const isFailed = status === 'failed' || steps.some((s) => s.status === 'failed');
  const isCancelled = pipeline?.current === 'cancelled';

  const activeStep =
    steps.find((s) => s.status === 'running') ||
    steps.find((s) => s.key === pipeline?.current) ||
    null;

  const coreSteps = steps.filter(
    (s) => !['queued', 'done', 'media_upload', 'publishing'].includes(s.key)
  );
  const completedCount = coreSteps.filter((s) => s.status === 'completed').length;
  const totalCount = coreSteps.length || DEFAULT_PIPELINE_LABELS.length;
  const rawProgress =
    totalCount > 0 ? Math.round(((completedCount + (activeStep ? 0.45 : 0.15)) / totalCount) * 100) : 12;
  const progressPercent = Math.min(95, Math.max(8, rawProgress));

  if (isFailed || isCancelled) {
    const failedStep = steps.find((s) => s.status === 'failed');
    return (
      <div className="p-8">
        <div className="rounded-2xl border border-red-200 bg-red-50/60 p-6 text-center space-y-3">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-red-600">
            <AlertCircle className="h-6 w-6" />
          </div>
          <h3 className="text-base font-semibold text-[#172B4D]">
            {isCancelled ? 'Quá trình tạo bài viết đã bị hủy' : 'Quá trình tạo bài viết gặp lỗi'}
          </h3>
          <p className="mx-auto max-w-lg text-sm text-[#667085]">
            {failedStep?.error ||
              pipeline?.last_error ||
              'Chưa thể tạo nội dung cho bài viết này. Vui lòng thử tạo lại hoặc kiểm tra nhật ký tiến trình bên phải.'}
          </p>
        </div>
      </div>
    );
  }

  const displaySteps =
    coreSteps.length > 0
      ? coreSteps.map((s) => ({ key: s.key, label: s.label, status: s.status }))
      : DEFAULT_PIPELINE_LABELS.map((s, idx) => ({
          key: s.key,
          label: s.label,
          status: (idx === 0 ? 'running' : 'pending') as ArticlePipelineStep['status'],
        }));

  const currentHeading = activeStep?.label || 'Đang khởi tạo tiến trình viết bài AI';
  const currentMessage =
    activeStep?.message ||
    `Aura AI đang nghiên cứu chủ đề "${keyword || title || 'bài viết'}" và biên soạn nội dung chuẩn SEO...`;

  return (
    <div className="p-6 sm:p-8 space-y-7">
      {/* Live AI Generation Banner */}
      <div className="relative overflow-hidden rounded-2xl border border-[#2583E9]/20 bg-gradient-to-br from-[#F0F7FF] via-white to-[#EEF4FF] p-5 sm:p-6 shadow-[0_2px_12px_rgba(37,131,233,0.06)]">
        <div
          className="pointer-events-none absolute inset-0 -translate-x-full animate-[shimmer_2.4s_infinite] bg-gradient-to-r from-transparent via-white/60 to-transparent"
          style={{
            animationName: 'pulse',
            animationDuration: '2.6s',
          }}
        />

        <div className="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-3.5">
            <div className="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#2583E9] text-white shadow-md shadow-[#2583E9]/25">
              <Sparkles className="h-5 w-5 animate-pulse" />
              <span className="absolute -right-1 -top-1 flex h-3 w-3">
                <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-sky-400 opacity-75" />
                <span className="relative inline-flex h-3 w-3 rounded-full bg-emerald-400 ring-2 ring-white" />
              </span>
            </div>

            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-[#2583E9]/10 px-2.5 py-0.5 text-[11px] font-semibold text-[#2583E9]">
                  <Loader2 className="h-3 w-3 animate-spin" />
                  Đang tạo nội dung
                </span>
                <span className="text-xs font-semibold text-[#475467]">{progressPercent}%</span>
              </div>
              <h3 className="text-base font-semibold text-[#172B4D]">{currentHeading}</h3>
              <p className="text-xs sm:text-sm text-[#667085] leading-relaxed">{currentMessage}</p>
            </div>
          </div>
        </div>

        {/* Progress Bar */}
        <div className="relative mt-5 h-2 w-full overflow-hidden rounded-full bg-[#DCEBFE]">
          <div
            className="h-full rounded-full bg-gradient-to-r from-[#2583E9] via-[#4EA3FF] to-[#2583E9] transition-all duration-700 ease-out"
            style={{ width: `${progressPercent}%` }}
          />
        </div>

        {/* Mini Pipeline Step Pills */}
        <div className="relative mt-4 flex flex-wrap gap-2">
          {displaySteps.map((step) => {
            const isRunning = step.status === 'running';
            const isDone = step.status === 'completed';
            return (
              <span
                key={step.key}
                className={cn(
                  'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium transition-all',
                  isDone && 'border-emerald-200 bg-emerald-50 text-emerald-700',
                  isRunning && 'border-[#2583E9]/40 bg-[#EAF3FF] text-[#2583E9] shadow-xs',
                  !isDone && !isRunning && 'border-[#E2E8F0] bg-white/80 text-[#98A2B3]'
                )}
              >
                {isDone ? (
                  <CheckCircle2 className="h-3 w-3 text-emerald-600" />
                ) : isRunning ? (
                  <Loader2 className="h-3 w-3 animate-spin text-[#2583E9]" />
                ) : (
                  <Circle className="h-2.5 w-2.5 text-[#CBD5E1]" />
                )}
                {step.label}
              </span>
            );
          })}
        </div>
      </div>

      {/* Article Render Skeleton */}
      <div className="space-y-6 rounded-2xl border border-[#EEF2F6] bg-[#FCFDFE] p-6">
        {/* Intro paragraph skeleton with typing cursor */}
        <div className="space-y-3">
          <div className="flex items-center gap-2 text-xs font-medium text-[#98A2B3]">
            <FileText className="h-3.5 w-3.5 text-[#2583E9]" />
            <span>Đang dựng cấu trúc &amp; biên soạn đoạn mở đầu...</span>
            <span className="inline-block h-3.5 w-1.5 animate-pulse rounded-xs bg-[#2583E9]" />
          </div>
          <div className="h-3.5 w-full animate-pulse rounded-full bg-[#E8EFF7]" />
          <div className="h-3.5 w-[94%] animate-pulse rounded-full bg-[#EDF3FA] [animation-delay:120ms]" />
          <div className="h-3.5 w-[78%] animate-pulse rounded-full bg-[#EDF3FA] [animation-delay:240ms]" />
        </div>

        {/* Hero image placeholder skeleton */}
        <div className="flex h-48 w-full flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-[#D5E2F1] bg-gradient-to-br from-[#F4F8FD] to-[#EEF4FB] animate-pulse">
          <ImageIcon className="h-7 w-7 text-[#93B8E8]" />
          <span className="text-xs font-medium text-[#7A9AC4]">Đang chuẩn bị hình ảnh minh họa</span>
        </div>

        {/* Section H2 + paragraphs skeleton */}
        <div className="space-y-3 pt-1">
          <div className="h-5 w-2/5 animate-pulse rounded-lg bg-[#DCE7F5]" />
          <div className="h-3.5 w-full animate-pulse rounded-full bg-[#EDF3FA]" />
          <div className="h-3.5 w-[91%] animate-pulse rounded-full bg-[#EDF3FA] [animation-delay:150ms]" />
          <div className="h-3.5 w-[84%] animate-pulse rounded-full bg-[#EDF3FA] [animation-delay:300ms]" />
        </div>

        {/* Table / Key points skeleton */}
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3 pt-1">
          {[0, 1, 2].map((idx) => (
            <div
              key={idx}
              className="space-y-2 rounded-xl border border-[#E8EDF3] bg-white p-4 animate-pulse"
              style={{ animationDelay: `${idx * 140}ms` }}
            >
              <div className="h-3.5 w-1/2 rounded-full bg-[#DCE7F5]" />
              <div className="h-3 w-full rounded-full bg-[#EDF3FA]" />
              <div className="h-3 w-4/5 rounded-full bg-[#EDF3FA]" />
            </div>
          ))}
        </div>

        <p className="pt-2 text-center text-xs text-[#98A2B3]">
          Nội dung bài viết sẽ tự động hiển thị ngay khi AI hoàn tất — trang đang tự cập nhật theo thời gian thực.
        </p>
      </div>
    </div>
  );
}
