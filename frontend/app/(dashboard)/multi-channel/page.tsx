'use client';

import React, { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import api from '@/lib/api/client';
import { toast } from 'sonner';
import {
  MultiPlatformPublishersGrid,
  type PublishingChannelItem,
} from '@/components/features/publishing/MultiPlatformPublishersGrid';
import { ProductionSectionTabs } from '@/components/features/articles/ProductionSectionTabs';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import {
  Send,
  Globe,
  Loader2,
  ExternalLink,
  CheckCircle2,
  FileText,
} from 'lucide-react';
import { cn } from '@/lib/utils';

interface ArticleOption {
  id: number;
  title: string;
  status: string;
  seo_score?: number;
}

export default function MultiChannelPage() {
  const [selectedArticleId, setSelectedArticleId] = useState<string>('');
  const [selectedChannelId, setSelectedChannelId] = useState<string>('');
  const [publishStatus, setPublishStatus] = useState<'draft' | 'publish'>('publish');
  const [lastPublishedUrl, setLastPublishedUrl] = useState<string | null>(null);

  const channelsQuery = useQuery({
    queryKey: ['publishing-channels', 'list'],
    queryFn: async () => {
      const res = await api.get<{ data?: PublishingChannelItem[] }>('/publishing-channels');
      return Array.isArray(res.data?.data) ? res.data.data : [];
    },
    retry: false,
  });

  const articlesQuery = useQuery({
    queryKey: ['multi-channel', 'articles'],
    queryFn: async () => {
      const res = await api.get<{ data?: ArticleOption[] }>('/articles?per_page=30');
      return Array.isArray(res.data?.data) ? res.data.data : [];
    },
    retry: false,
  });

  const publishMutation = useMutation({
    mutationFn: async () => {
      const res = await api.post<{
        success: boolean;
        message: string;
        data?: { external_url?: string | null; channel_name?: string };
      }>(`/articles/${selectedArticleId}/publish-channel`, {
        publishing_channel_id: Number(selectedChannelId),
        status: publishStatus,
      });
      return res.data;
    },
    onSuccess: (res) => {
      if (res.success) {
        toast.success(res.message || 'Xuất bản bài viết thành công!');
        setLastPublishedUrl(res.data?.external_url ?? null);
      } else {
        toast.error(res.message || 'Xuất bản thất bại.');
      }
    },
    onError: (err: unknown) => {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        'Không thể xuất bản bài viết lên kênh đã chọn.';
      toast.error(msg);
    },
  });

  const channels = channelsQuery.data ?? [];
  const articles = articlesQuery.data ?? [];

  return (
    <div className="space-y-6 font-sans">
      <ProductionSectionTabs />
      {/* Compact Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-6 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-center gap-3.5">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
            <Send className="h-5 w-5" />
          </div>
          <div>
            <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-[#172B4D]">
              Xuất bản đa kênh
            </h1>
            <p className="text-xs text-[#667085] mt-0.5">
              Kết nối &amp; đẩy bài viết SEO 1-click lên 7 nền tảng: WordPress, WordPress.com, Ghost, Webflow, Shopify, Haravan và Webhook tùy chỉnh.
            </p>
          </div>
        </div>
      </div>

      {/* Clean 2-Tab Hub */}
      <Tabs defaultValue="channels" className="w-full">
        <TabsList className="bg-[#F8FAFC] border border-[#E8EDF3] p-1 rounded-[10px] w-fit">
          <TabsTrigger
            value="channels"
            className="rounded-[8px] text-xs font-semibold text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white"
          >
            <Globe className="h-3.5 w-3.5 mr-1.5" />
            7 Nền tảng kết nối
          </TabsTrigger>
          <TabsTrigger
            value="quick-publish"
            className="rounded-[8px] text-xs font-semibold text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white"
          >
            <FileText className="h-3.5 w-3.5 mr-1.5" />
            Xuất bản bài viết ngay ({channels.length} kênh)
          </TabsTrigger>
        </TabsList>

        <TabsContent value="channels" className="mt-4">
          <MultiPlatformPublishersGrid />
        </TabsContent>

        <TabsContent value="quick-publish" className="mt-4">
          <div className="max-w-2xl rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-4">
            <div>
              <h2 className="text-sm font-semibold text-[#172B4D]">
                Đẩy bài viết lên kênh bất kỳ (1-Click)
              </h2>
              <p className="text-xs text-[#667085] mt-0.5">
                Chọn bài viết đã soạn và kênh đích đã kết nối để xuất bản trực tiếp qua API.
              </p>
            </div>

            {channels.length === 0 ? (
              <div className="rounded-[12px] border border-dashed border-[#E8EDF3] bg-[#F8FAFC] p-6 text-center text-xs text-[#667085]">
                Chưa có kênh nào được kết nối. Hãy sang tab <strong className="text-[#172B4D]">7 Nền tảng kết nối</strong> để thiết lập kênh đầu tiên.
              </div>
            ) : (
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  if (!selectedArticleId || !selectedChannelId) {
                    toast.error('Vui lòng chọn đầy đủ bài viết và kênh xuất bản.');
                    return;
                  }
                  publishMutation.mutate();
                }}
                className="space-y-4"
              >
                <div>
                  <label className="block text-xs font-semibold text-[#172B4D] mb-1.5">
                    Chọn bài viết *
                  </label>
                  <select
                    required
                    value={selectedArticleId}
                    onChange={(e) => setSelectedArticleId(e.target.value)}
                    className="h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs text-[#172B4D] outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/15"
                  >
                    <option value="">-- Chọn bài viết từ Kho nội dung --</option>
                    {articles.map((art) => (
                      <option key={art.id} value={art.id}>
                        #{art.id} · {art.title} ({art.seo_score ?? 0}/100đ)
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[#172B4D] mb-1.5">
                    Chọn kênh xuất bản đích *
                  </label>
                  <select
                    required
                    value={selectedChannelId}
                    onChange={(e) => setSelectedChannelId(e.target.value)}
                    className="h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs text-[#172B4D] outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/15"
                  >
                    <option value="">-- Chọn kênh đã kết nối --</option>
                    {channels.map((ch) => (
                      <option key={ch.id} value={ch.id}>
                        [{ch.platform.toUpperCase()}] {ch.name} — {ch.site_url || 'API'}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-[#172B4D] mb-1.5">
                    Trạng thái đăng
                  </label>
                  <div className="flex items-center gap-2">
                    {(['publish', 'draft'] as const).map((st) => (
                      <button
                        key={st}
                        type="button"
                        onClick={() => setPublishStatus(st)}
                        className={cn(
                          'rounded-[9px] border px-3.5 py-1.5 text-xs font-semibold cursor-pointer transition-colors',
                          publishStatus === st
                            ? 'border-[#2583E9] bg-[#2583E9] text-white'
                            : 'border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#EAF3FF] hover:text-[#2583E9]'
                        )}
                      >
                        {st === 'publish' ? 'Xuất bản công khai ngay' : 'Lưu bản nháp (Draft)'}
                      </button>
                    ))}
                  </div>
                </div>

                <Button
                  type="submit"
                  disabled={publishMutation.isPending}
                  className="bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs font-semibold"
                >
                  {publishMutation.isPending ? (
                    <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" />
                  ) : (
                    <Send className="h-3.5 w-3.5 mr-1.5" />
                  )}
                  Xuất bản ngay
                </Button>

                {lastPublishedUrl && (
                  <div className="flex items-center justify-between gap-2 rounded-[10px] border border-[#16A36A]/20 bg-[#ECFDF5] px-3.5 py-2.5 text-xs text-[#16A36A]">
                    <span className="flex items-center gap-1.5 font-semibold truncate">
                      <CheckCircle2 className="h-4 w-4 text-[#16A36A] shrink-0" />
                      Đã xuất bản thành công!
                    </span>
                    <a
                      href={lastPublishedUrl}
                      target="_blank"
                      rel="noreferrer"
                      className="inline-flex items-center gap-1 font-semibold text-[#2583E9] hover:underline shrink-0"
                    >
                      <span>Xem bài</span>
                      <ExternalLink className="h-3.5 w-3.5" />
                    </a>
                  </div>
                )}
              </form>
            )}
          </div>
        </TabsContent>
      </Tabs>
    </div>
  );
}
