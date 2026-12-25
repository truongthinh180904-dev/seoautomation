'use client';

import React, { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { ensureRenderableHtml } from '@/lib/utils/html';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ContentDiffData } from '@/hooks/useContentOptimization';
import {
  ArrowRight,
  TrendingUp,
  FileText,
  Sparkles,
  Link2,
  CheckCircle2,
  Columns,
  List,
} from 'lucide-react';

interface ContentDiffViewerProps {
  data: ContentDiffData;
  className?: string;
}

export const ContentDiffViewer: React.FC<ContentDiffViewerProps> = ({
  data,
  className = '',
}) => {
  const [viewMode, setViewMode] = useState<'side-by-side' | 'inline'>('side-by-side');

  const {
    originalTitle,
    proposedTitle,
    originalSeoTitle,
    proposedSeoTitle,
    originalSeoDescription,
    proposedSeoDescription,
    scoreBefore,
    scoreAfter,
    scoreDelta,
    wordCountBefore,
    wordCountAfter,
    wordCountDelta,
    addedHeadings = [],
    missingIntentsAddressed = [],
    internalLinkSuggestions = [],
    diffSegments = [],
    originalContent,
    proposedContent,
  } = data;

  const isTitleChanged = originalTitle !== proposedTitle;

  return (
    <div className={`space-y-6 ${className}`}>
      {/* 1. Header Metrics Comparison Card */}
      <Card className="border border-[#E8EDF3] bg-[#F8FAFC] shadow-[0_1px_2px_rgba(16,24,40,0.03)] py-0">
        <CardContent className="p-4 sm:p-5">
          <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
            {/* Score Metric */}
            <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-4">
              <span className="text-[11px] font-semibold uppercase tracking-wider text-[#667085]">
                Điểm SEO Dự Kiến
              </span>
              <div className="mt-2 flex items-baseline gap-2">
                <span className="text-2xl font-semibold text-[#667085]">{scoreBefore}</span>
                <ArrowRight className="h-4 w-4 text-[#98A2B3]" />
                <span className="text-2xl font-bold text-[#16A36A]">{scoreAfter}</span>
                <Badge
                  variant="outline"
                  className="ml-auto border-[#16A36A]/25 bg-[#ECFDF5] text-[#16A36A]"
                >
                  <TrendingUp className="mr-1 h-3 w-3" />
                  +{scoreDelta} điểm
                </Badge>
              </div>
            </div>

            {/* Word Count Metric */}
            <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-4">
              <span className="text-[11px] font-semibold uppercase tracking-wider text-[#667085]">
                Độ Dài Nội Dung
              </span>
              <div className="mt-2 flex items-baseline gap-2">
                <span className="text-2xl font-semibold text-[#667085]">{wordCountBefore}</span>
                <ArrowRight className="h-4 w-4 text-[#98A2B3]" />
                <span className="text-2xl font-bold text-[#2583E9]">{wordCountAfter}</span>
                <Badge
                  variant="outline"
                  className="ml-auto border-[#2583E9]/25 bg-[#EAF3FF] text-[#2583E9]"
                >
                  <FileText className="mr-1 h-3 w-3" />
                  +{wordCountDelta} từ
                </Badge>
              </div>
            </div>

            {/* Headings Added Metric */}
            <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-4">
              <span className="text-[11px] font-semibold uppercase tracking-wider text-[#667085]">
                Đề Mục Bổ Sung
              </span>
              <div className="mt-2 flex items-baseline justify-between">
                <span className="text-2xl font-bold text-[#3895E8]">
                  +{addedHeadings.length}
                </span>
                <Badge
                  variant="outline"
                  className="border-[#3895E8]/25 bg-[#EAF3FF] text-[#3895E8]"
                >
                  <Sparkles className="mr-1 h-3 w-3" />
                  H2 & H3
                </Badge>
              </div>
            </div>

            {/* Internal Links Suggested Metric */}
            <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-4">
              <span className="text-[11px] font-semibold uppercase tracking-wider text-[#667085]">
                Liên Kết Nội Bộ
              </span>
              <div className="mt-2 flex items-baseline justify-between">
                <span className="text-2xl font-bold text-[#2583E9]">
                  +{internalLinkSuggestions.length}
                </span>
                <Badge
                  variant="outline"
                  className="border-[#2583E9]/25 bg-[#EAF3FF] text-[#2583E9]"
                >
                  <Link2 className="mr-1 h-3 w-3" />
                  Internal Link
                </Badge>
              </div>
            </div>
          </div>

          {/* Missing Intents Badges */}
          {missingIntentsAddressed.length > 0 && (
            <div className="mt-4 pt-4 border-t border-[#E8EDF3]">
              <span className="text-[11px] font-semibold uppercase tracking-wider text-[#667085] block mb-2">
                Ý Định Tìm Kiếm Mới Được Bổ Sung (Search Intents):
              </span>
              <div className="flex flex-wrap gap-2">
                {missingIntentsAddressed.map((intent, idx) => (
                  <Badge
                    key={idx}
                    variant="outline"
                    className="border-[#E8EDF3] bg-white text-[#172B4D]"
                  >
                    <CheckCircle2 className="mr-1 h-3 w-3 text-[#16A36A]" />
                    {intent}
                  </Badge>
                ))}
              </div>
            </div>
          )}
        </CardContent>
      </Card>

      {/* 2. Mode Selector Bar */}
      <div className="flex items-center justify-between">
        <h3 className="text-base font-semibold text-[#172B4D]">
          So Sánh Chi Tiết Trước & Sau Tối Ưu
        </h3>
        <Tabs
          value={viewMode}
          onValueChange={(val) => setViewMode(val as 'side-by-side' | 'inline')}
          className="w-auto"
        >
          <TabsList className="bg-[#F8FAFC] border border-[#E8EDF3] p-1">
            <TabsTrigger value="side-by-side" className="flex items-center gap-1.5 text-xs">
              <Columns className="h-3.5 w-3.5" />
              2 Cột Song Song
            </TabsTrigger>
            <TabsTrigger value="inline" className="flex items-center gap-1.5 text-xs">
              <List className="h-3.5 w-3.5" />
              Xem Hợp Nhất (Inline)
            </TabsTrigger>
          </TabsList>
        </Tabs>
      </div>

      {/* 3. Title & SEO Meta Diff */}
      <Card className="border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden py-0 gap-0">
        <CardHeader className="bg-[#F8FAFC] border-b border-[#E8EDF3] py-3 px-4 sm:px-6">
          <CardTitle className="text-sm font-semibold text-[#172B4D]">
            Tiêu Đề & Thẻ Meta SEO
          </CardTitle>
        </CardHeader>
        <CardContent className="p-4 sm:p-6 space-y-4">
          {/* Title comparison */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] p-3">
              <span className="text-[11px] font-semibold text-[#667085] uppercase tracking-wider block mb-1">
                Tiêu đề hiện tại:
              </span>
              <p className="text-sm text-[#172B4D] font-medium">{originalTitle}</p>
            </div>
            <div
              className={`rounded-[10px] border p-3 ${
                isTitleChanged
                  ? 'border-[#16A36A]/30 bg-[#ECFDF5] text-[#172B4D]'
                  : 'border-[#E8EDF3] bg-white text-[#172B4D]'
              }`}
            >
              <span className="text-[11px] font-semibold text-[#16A36A] uppercase tracking-wider block mb-1">
                Tiêu đề tối ưu mới:
              </span>
              <p className="text-sm font-medium">{proposedTitle}</p>
            </div>
          </div>

          {/* Meta Description comparison */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] p-3">
              <span className="text-[11px] font-semibold text-[#667085] uppercase tracking-wider block mb-1">
                Meta Description gốc:
              </span>
              <p className="text-xs text-[#667085] line-clamp-3">
                {originalSeoDescription || 'Chưa thiết lập'}
              </p>
            </div>
            <div className="rounded-[10px] border border-[#16A36A]/30 bg-[#ECFDF5] p-3 text-[#172B4D]">
              <span className="text-[11px] font-semibold text-[#16A36A] uppercase tracking-wider block mb-1">
                Meta Description mới ({proposedSeoDescription?.length || 0} ký tự):
              </span>
              <p className="text-xs text-[#172B4D] line-clamp-3 font-medium">
                {proposedSeoDescription}
              </p>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* 4. Main Content Comparison */}
      {viewMode === 'side-by-side' ? (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
          {/* Left Column: Original */}
          <Card className="border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col h-[520px] py-0 gap-0">
            <CardHeader className="bg-[#F8FAFC] border-b border-[#E8EDF3] py-3 px-4 flex flex-row items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="h-2.5 w-2.5 rounded-full bg-[#98A2B3]" />
                <span className="text-sm font-semibold text-[#172B4D]">
                  Bản Gốc (Trước Tối Ưu)
                </span>
              </div>
              <Badge variant="outline" className="text-xs">
                {wordCountBefore} từ
              </Badge>
            </CardHeader>
            <CardContent className="p-4 flex-1 overflow-y-auto">
              <div
                className="prose prose-sm max-w-none text-[#667085]"
                dangerouslySetInnerHTML={{ __html: ensureRenderableHtml(originalContent) }}
              />
            </CardContent>
          </Card>

          {/* Right Column: Proposed */}
          <Card className="border border-[#16A36A]/30 shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col h-[520px] bg-white py-0 gap-0">
            <CardHeader className="bg-[#ECFDF5] border-b border-[#16A36A]/20 py-3 px-4 flex flex-row items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="h-2.5 w-2.5 rounded-full bg-[#16A36A] animate-pulse" />
                <span className="text-sm font-semibold text-[#172B4D]">
                  Bản Đề Xuất Tối Ưu Mới
                </span>
              </div>
              <Badge className="bg-[#16A36A] text-white text-xs">
                +{wordCountDelta} từ
              </Badge>
            </CardHeader>
            <CardContent className="p-4 flex-1 overflow-y-auto">
              <div
                className="prose prose-sm max-w-none text-[#172B4D]"
                dangerouslySetInnerHTML={{ __html: ensureRenderableHtml(proposedContent) }}
              />
            </CardContent>
          </Card>
        </div>
      ) : (
        /* Inline Diff View */
        <Card className="border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] py-0 gap-0">
          <CardHeader className="bg-[#F8FAFC] border-b border-[#E8EDF3] py-3 px-4 flex flex-row items-center justify-between">
            <span className="text-sm font-semibold text-[#172B4D]">
              Lược Đồ Thay Đổi Dòng (Diff Log)
            </span>
            <div className="flex items-center gap-3 text-xs">
              <span className="inline-flex items-center gap-1.5 text-[#16A36A]">
                <span className="h-2 w-2 rounded-full bg-[#16A36A]" /> Bổ sung mới
              </span>
              <span className="inline-flex items-center gap-1.5 text-[#E35D5B]">
                <span className="h-2 w-2 rounded-full bg-[#E35D5B]" /> Nội dung cũ
              </span>
            </div>
          </CardHeader>
          <CardContent className="p-4 max-h-[500px] overflow-y-auto font-mono text-xs space-y-1">
            {diffSegments.map((segment, idx) => {
              if (segment.type === 'added') {
                return (
                  <div
                    key={idx}
                    className="flex items-start gap-2 bg-[#ECFDF5] border-l-4 border-[#16A36A] p-2 text-[#172B4D] rounded-r"
                  >
                    <span className="font-bold select-none text-[#16A36A]">+</span>
                    <span className="break-all">{segment.value}</span>
                  </div>
                );
              }
              if (segment.type === 'removed') {
                return (
                  <div
                    key={idx}
                    className="flex items-start gap-2 bg-[#FEF2F2] border-l-4 border-[#E35D5B] p-2 text-[#667085] rounded-r line-through opacity-80"
                  >
                    <span className="font-bold select-none text-[#E35D5B]">-</span>
                    <span className="break-all">{segment.value}</span>
                  </div>
                );
              }
              return (
                <div key={idx} className="flex items-start gap-2 p-1.5 text-[#667085]">
                  <span className="font-normal select-none text-[#98A2B3]"> </span>
                  <span className="break-all">{segment.value}</span>
                </div>
              );
            })}
          </CardContent>
        </Card>
      )}
    </div>
  );
};
