"use client";

import React from 'react';
import { useParams, useRouter } from 'next/navigation';
import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowLeft,
  FileText,
  Sparkles,
  RotateCcw,
  ExternalLink,
  Target,
  Network,
  Calendar,
  TrendingUp,
  BarChart3,
  Loader2,
  CheckCircle2,
  ArrowUpRight,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import apiClient from '@/lib/api/client';
import { useArticleActions } from '@/hooks/useArticles';
import { cn } from '@/lib/utils';

export default function KeywordDetailPage() {
  const params = useParams();
  const router = useRouter();
  const keywordId = Number(params.id);
  const { generateArticle } = useArticleActions();

  const { data: keyword, isLoading, error } = useQuery<Keyword>({
    queryKey: ['keyword', keywordId],
    queryFn: async () => {
      const res = await apiClient.get<{ data: Keyword }>(`/keywords/${keywordId}`);
      return res.data.data;
    },
    enabled: !isNaN(keywordId),
  });

  if (isLoading) {
    return (
      <div className="flex h-60 items-center justify-center">
        <Loader2 className="w-8 h-8 animate-spin text-[#2583E9]" />
      </div>
    );
  }

  if (error || !keyword) {
    return (
      <div className="rounded-[14px] border border-dashed border-[#D5E0EC] bg-white p-12 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <h3 className="text-base font-semibold text-[#172B4D]">Không tìm thấy từ khóa</h3>
        <p className="mt-1 text-sm text-[#667085]">Từ khóa không tồn tại hoặc bạn không có quyền truy cập.</p>
        <Button onClick={() => router.push('/keywords')} className="mt-4">
          Quay lại danh sách từ khóa
        </Button>
      </div>
    );
  }

  return (
    <div className="space-y-6 max-w-4xl mx-auto">
      {/* Top Header */}
      <div className="flex items-center gap-3">
        <Button
          variant="outline"
          size="sm"
          onClick={() => router.push('/keywords')}
        >
          <ArrowLeft className="w-3.5 h-3.5 mr-1" />
          Quay lại
        </Button>
        <span className="text-xs text-[#98A2B3]">/</span>
        <span className="text-xs font-medium text-[#667085]">Chi tiết Từ khóa</span>
      </div>

      {/* Main Info Card */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-6">
        <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-6 border-b border-[#E8EDF3]">
          <div>
            <div className="flex items-center gap-2">
              <span className="text-[11px] font-semibold uppercase tracking-wider text-[#2583E9] bg-[#EAF3FF] px-2.5 py-0.5 rounded-full">
                Từ khóa SEO #{keyword.id}
              </span>
              {keyword.search_intent && (
                <span className="text-[11px] font-semibold uppercase tracking-wider text-[#667085] bg-[#F1F5F9] px-2.5 py-0.5 rounded-full">
                  {keyword.search_intent}
                </span>
              )}
            </div>
            <h1 className="text-2xl font-semibold tracking-tight text-[#172B4D] mt-1.5">
              {keyword.keyword}
            </h1>
          </div>

          <div className="flex items-center gap-2">
            <Button
              onClick={() => generateArticle.mutate(keyword.id)}
              disabled={generateArticle.isPending || keyword.status === 'processing'}
              className={cn(
                keyword.article_id || keyword.article?.id
                  ? "bg-[#FEF6E7] hover:bg-[#FDE68A]/80 text-[#E9A23B] border border-[#FDE68A] shadow-none"
                  : ""
              )}
            >
              {keyword.article_id || keyword.article?.id ? (
                <>
                  <RotateCcw className="w-3.5 h-3.5 mr-1.5" />
                  Viết lại bài mới
                </>
              ) : (
                <>
                  <Sparkles className="w-3.5 h-3.5 mr-1.5" />
                  Tạo bài viết AI
                </>
              )}
            </Button>
          </div>
        </div>

        {/* 4 Stats Grid */}
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
            <span className="text-xs font-medium text-[#667085]">Search Volume</span>
            <p className="text-xl font-semibold text-[#172B4D] mt-1">
              {keyword.search_volume ? keyword.search_volume.toLocaleString() : '-'}
            </p>
          </div>
          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
            <span className="text-xs font-medium text-[#667085]">Độ khó (KD)</span>
            <p className="text-xl font-semibold text-[#172B4D] mt-1">
              {keyword.difficulty ? `${keyword.difficulty}/100` : '-'}
            </p>
          </div>
          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
            <span className="text-xs font-medium text-[#667085]">CPC ước tính</span>
            <p className="text-xl font-semibold text-[#172B4D] mt-1">
              {keyword.cpc ? `$${keyword.cpc}` : '$0.35'}
            </p>
          </div>
          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4">
            <span className="text-xs font-medium text-[#667085]">Trạng thái</span>
            <p className="text-sm font-semibold text-[#172B4D] mt-1 capitalize">
              {keyword.status}
            </p>
          </div>
        </div>

        {/* Campaign & Topic Cluster info */}
        <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-4 space-y-3 text-xs">
          <div className="flex items-center justify-between">
            <span className="text-[#667085] font-medium">Chiến dịch SEO:</span>
            {keyword.campaign ? (
              <Link
                href={`/campaigns/${keyword.campaign.id}`}
                className="font-semibold text-[#2583E9] hover:text-[#1474D4] hover:underline flex items-center gap-1"
              >
                {keyword.campaign.name}
                <ArrowUpRight className="w-3 h-3" />
              </Link>
            ) : (
              <span className="text-[#98A2B3] italic">Chưa gán chiến dịch</span>
            )}
          </div>

          <div className="flex items-center justify-between">
            <span className="text-[#667085] font-medium">Cụm chủ đề Silo:</span>
            {keyword.topic_cluster ? (
              <span className="font-medium text-[#172B4D] bg-white border border-[#E8EDF3] px-2.5 py-0.5 rounded-full">
                {keyword.topic_cluster.name}
              </span>
            ) : keyword.content_cluster ? (
              <span className="font-medium text-[#667085] bg-white border border-[#E8EDF3] px-2.5 py-0.5 rounded-full">
                {keyword.content_cluster}
              </span>
            ) : (
              <span className="text-[#98A2B3] italic">Chưa vào Cụm</span>
            )}
          </div>

          {keyword.scheduled_at && (
            <div className="flex items-center justify-between">
              <span className="text-[#667085] font-medium">Lịch đăng bài (Cadence):</span>
              <span className="font-medium text-[#16A36A] bg-[#ECFDF5] px-2.5 py-0.5 rounded-full">
                {new Date(keyword.scheduled_at).toLocaleDateString('vi-VN', {
                  day: '2-digit',
                  month: '2-digit',
                  year: 'numeric',
                  hour: '2-digit',
                  minute: '2-digit',
                })}
              </span>
            </div>
          )}
        </div>

        {/* LINKED ARTICLE SECTION */}
        <div className="rounded-[14px] border border-[#E8EDF3] p-5 space-y-3">
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-semibold text-[#172B4D] flex items-center gap-2">
              <FileText className="w-4 h-4 text-[#2583E9]" />
              Bài viết đã tạo cho từ khóa
            </h3>
            {Boolean(keyword.article_id || keyword.article?.id) && (
              <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#ECFDF5] text-[#16A36A]">
                Đã có bài viết
              </span>
            )}
          </div>

          {Boolean(keyword.article_id || keyword.article?.id) ? (
            <div className="p-4 rounded-[12px] bg-[#F8FAFC] border border-[#E8EDF3] space-y-3">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h4 className="text-base font-semibold text-[#172B4D]">
                    {keyword.article?.title || `Bài viết: ${keyword.keyword}`}
                  </h4>
                  <p className="text-xs text-[#667085] mt-1">
                    ID: #{keyword.article?.id || keyword.article_id}
                    {keyword.article?.word_count ? ` • ${keyword.article.word_count} từ` : ''}
                    {keyword.article?.published_at ? ` • Xuất bản: ${new Date(keyword.article.published_at).toLocaleDateString('vi-VN')}` : ''}
                  </p>
                </div>
                <span className="px-2.5 py-0.5 text-[11px] font-medium uppercase rounded-full bg-white border border-[#E8EDF3] text-[#667085]">
                  {keyword.article?.status || 'draft'}
                </span>
              </div>

              <div className="flex flex-wrap items-center gap-2 pt-3 border-t border-[#E8EDF3]">
                <Link
                  href={`/articles/${keyword.article?.id || keyword.article_id}`}
                  className="inline-flex items-center gap-1.5 rounded-[9px] bg-[#2583E9] px-3.5 py-2 text-xs font-medium text-white hover:bg-[#1474D4] transition-colors"
                >
                  <FileText className="w-3.5 h-3.5" />
                  Xem chi tiết bài viết
                </Link>

                <Link
                  href={`/articles/${keyword.article?.id || keyword.article_id}/edit`}
                  className="inline-flex items-center gap-1.5 rounded-[9px] border border-[#E8EDF3] bg-white px-3.5 py-2 text-xs font-medium text-[#172B4D] hover:bg-[#F8FAFC] transition-colors"
                >
                  <ExternalLink className="w-3.5 h-3.5" />
                  Chỉnh sửa bài viết
                </Link>

                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => generateArticle.mutate(keyword.id)}
                  disabled={generateArticle.isPending}
                  className="border-[#FDE68A] bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FDE68A]/60 hover:text-[#B45309] ml-auto"
                >
                  <RotateCcw className="w-3.5 h-3.5 mr-1" />
                  Viết lại bài mới
                </Button>
              </div>
            </div>
          ) : (
            <div className="py-8 text-center rounded-[12px] bg-[#F8FAFC] border border-dashed border-[#D5E0EC] space-y-3">
              <p className="text-xs text-[#667085]">Chưa có bài viết nào được tạo cho từ khóa này.</p>
              <Button
                size="sm"
                onClick={() => generateArticle.mutate(keyword.id)}
                disabled={generateArticle.isPending}
              >
                <Sparkles className="w-3.5 h-3.5 mr-1.5" />
                Khởi chạy tạo bài viết AI ngay
              </Button>
            </div>
          )}
        </div>

        {/* LSI Keywords */}
        {keyword.lsi_keywords && keyword.lsi_keywords.length > 0 && (
          <div className="space-y-2">
            <span className="text-xs font-semibold text-[#667085]">Từ khóa liên quan (LSI Keywords):</span>
            <div className="flex flex-wrap gap-2">
              {keyword.lsi_keywords.map((lsi, idx) => (
                <span key={idx} className="text-xs px-3 py-1 rounded-full bg-[#F1F5F9] text-[#172B4D] font-medium">
                  {lsi}
                </span>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
