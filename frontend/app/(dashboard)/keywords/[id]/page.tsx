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
        <Loader2 className="w-8 h-8 animate-spin text-blue-600" />
      </div>
    );
  }

  if (error || !keyword) {
    return (
      <div className="rounded-3xl border border-dashed border-slate-200 bg-white p-12 text-center">
        <h3 className="text-base font-bold text-slate-800">Không tìm thấy từ khóa</h3>
        <p className="mt-1 text-sm text-slate-500">Từ khóa không tồn tại hoặc bạn không có quyền truy cập.</p>
        <Button onClick={() => router.push('/keywords')} className="mt-4 rounded-xl text-xs font-semibold">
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
          className="rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50"
        >
          <ArrowLeft className="w-3.5 h-3.5 mr-1" />
          Quay lại
        </Button>
        <span className="text-xs text-slate-400">/</span>
        <span className="text-xs font-semibold text-slate-600">Chi tiết Từ khóa</span>
      </div>

      {/* Main Info Card */}
      <div className="rounded-3xl border border-slate-100 bg-white p-6 shadow-xs space-y-6">
        <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-6 border-b border-slate-100">
          <div>
            <div className="flex items-center gap-2">
              <span className="text-[10px] font-bold uppercase tracking-wider text-blue-600 bg-blue-50 px-2.5 py-0.5 rounded-full">
                Từ khóa SEO #{keyword.id}
              </span>
              {keyword.search_intent && (
                <span className="text-[10px] font-bold uppercase tracking-wider text-purple-700 bg-purple-50 px-2.5 py-0.5 rounded-full">
                  {keyword.search_intent}
                </span>
              )}
            </div>
            <h1 className="text-2xl font-bold tracking-tight text-slate-900 mt-1">
              {keyword.keyword}
            </h1>
          </div>

          <div className="flex items-center gap-2">
            <Button
              onClick={() => generateArticle.mutate(keyword.id)}
              disabled={generateArticle.isPending || keyword.status === 'processing'}
              className={cn(
                "rounded-xl px-4 py-2 text-xs font-semibold text-white shadow-xs transition-all",
                keyword.article_id || keyword.article?.id
                  ? "bg-amber-500 hover:bg-amber-600"
                  : "bg-blue-600 hover:bg-blue-700"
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
          <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4">
            <span className="text-xs text-slate-400">Search Volume</span>
            <p className="text-xl font-bold text-slate-800 mt-1">
              {keyword.search_volume ? keyword.search_volume.toLocaleString() : '-'}
            </p>
          </div>
          <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4">
            <span className="text-xs text-slate-400">Độ khó (KD)</span>
            <p className="text-xl font-bold text-slate-800 mt-1">
              {keyword.difficulty ? `${keyword.difficulty}/100` : '-'}
            </p>
          </div>
          <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4">
            <span className="text-xs text-slate-400">CPC ước tính</span>
            <p className="text-xl font-bold text-slate-800 mt-1">
              {keyword.cpc ? `$${keyword.cpc}` : '$0.35'}
            </p>
          </div>
          <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4">
            <span className="text-xs text-slate-400">Trạng thái</span>
            <p className="text-sm font-bold text-slate-800 mt-1 capitalize">
              {keyword.status}
            </p>
          </div>
        </div>

        {/* Campaign & Topic Cluster info */}
        <div className="rounded-2xl border border-slate-100 bg-slate-50/50 p-4 space-y-3 text-xs">
          <div className="flex items-center justify-between">
            <span className="text-slate-500 font-medium">Chiến dịch SEO:</span>
            {keyword.campaign ? (
              <Link
                href={`/campaigns/${keyword.campaign.id}`}
                className="font-bold text-blue-600 hover:underline flex items-center gap-1"
              >
                {keyword.campaign.name}
                <ArrowUpRight className="w-3 h-3" />
              </Link>
            ) : (
              <span className="text-slate-400 italic">Chưa gán chiến dịch</span>
            )}
          </div>

          <div className="flex items-center justify-between">
            <span className="text-slate-500 font-medium">Cụm chủ đề Silo:</span>
            {keyword.topic_cluster ? (
              <span className="font-bold text-purple-700 bg-purple-50 px-2.5 py-0.5 rounded-md">
                {keyword.topic_cluster.name}
              </span>
            ) : keyword.content_cluster ? (
              <span className="font-bold text-slate-700 bg-slate-100 px-2.5 py-0.5 rounded-md">
                {keyword.content_cluster}
              </span>
            ) : (
              <span className="text-slate-400 italic">Chưa vào Cụm</span>
            )}
          </div>

          {keyword.scheduled_at && (
            <div className="flex items-center justify-between">
              <span className="text-slate-500 font-medium">Lịch đăng bài (Cadence):</span>
              <span className="font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-md">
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
        <div className="rounded-3xl border border-slate-200/90 p-5 space-y-3">
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
              <FileText className="w-4 h-4 text-blue-600" />
              Bài viết đã tạo cho từ khóa
            </h3>
            {Boolean(keyword.article_id || keyword.article?.id) && (
              <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                Đã có bài viết
              </span>
            )}
          </div>

          {Boolean(keyword.article_id || keyword.article?.id) ? (
            <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h4 className="text-base font-bold text-slate-900">
                    {keyword.article?.title || `Bài viết: ${keyword.keyword}`}
                  </h4>
                  <p className="text-xs text-slate-500 mt-1">
                    ID: #{keyword.article?.id || keyword.article_id}
                    {keyword.article?.word_count ? ` • ${keyword.article.word_count} từ` : ''}
                    {keyword.article?.published_at ? ` • Xuất bản: ${new Date(keyword.article.published_at).toLocaleDateString('vi-VN')}` : ''}
                  </p>
                </div>
                <span className="px-2.5 py-1 text-xs font-bold uppercase rounded-lg bg-white border border-slate-200 text-slate-700">
                  {keyword.article?.status || 'draft'}
                </span>
              </div>

              <div className="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-200">
                <Link
                  href={`/articles/${keyword.article?.id || keyword.article_id}`}
                  className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-blue-700 transition-colors"
                >
                  <FileText className="w-3.5 h-3.5" />
                  Xem chi tiết bài viết
                </Link>

                <Link
                  href={`/articles/${keyword.article?.id || keyword.article_id}/edit`}
                  className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition-colors"
                >
                  <ExternalLink className="w-3.5 h-3.5" />
                  Chỉnh sửa bài viết
                </Link>

                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => generateArticle.mutate(keyword.id)}
                  disabled={generateArticle.isPending}
                  className="rounded-xl border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 text-xs font-semibold ml-auto"
                >
                  <RotateCcw className="w-3.5 h-3.5 mr-1" />
                  Viết lại bài mới
                </Button>
              </div>
            </div>
          ) : (
            <div className="py-8 text-center rounded-2xl bg-slate-50 border border-dashed border-slate-200 space-y-3">
              <p className="text-xs text-slate-500">Chưa có bài viết nào được tạo cho từ khóa này.</p>
              <Button
                size="sm"
                onClick={() => generateArticle.mutate(keyword.id)}
                disabled={generateArticle.isPending}
                className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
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
            <span className="text-xs font-bold text-slate-600">Từ khóa liên quan (LSI Keywords):</span>
            <div className="flex flex-wrap gap-2">
              {keyword.lsi_keywords.map((lsi, idx) => (
                <span key={idx} className="text-xs px-3 py-1 rounded-xl bg-slate-100 text-slate-700 font-medium">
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
