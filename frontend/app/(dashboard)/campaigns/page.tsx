"use client";

import { useState } from 'react';
import Link from 'next/link';
import {
  BarChart3,
  CalendarClock,
  Loader2,
  Plus,
  Search,
  Target,
  Layers,
  Sparkles,
  CheckCircle2,
  Clock,
  Send,
  Calendar,
  Globe,
} from 'lucide-react';
import { useCampaigns } from '@/hooks/useCampaigns';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/shared/PageHeader';
import { StatCard } from '@/components/shared/StatCard';
import { cn } from '@/lib/utils';

const statusLabels: Record<string, { label: string; cls: string }> = {
  draft: { label: 'Bản nháp', cls: 'bg-[#F1F5F9] text-[#667085]' },
  imported: { label: 'Đã import', cls: 'bg-[#EAF3FF] text-[#2583E9]' },
  planning: { label: 'Đang lập kế hoạch', cls: 'bg-[#F1F5F9] text-[#172B4D]' },
  ready: { label: 'Sẵn sàng', cls: 'bg-[#EAF3FF] text-[#2583E9]' },
  processing: { label: 'Đang chạy', cls: 'bg-[#EAF3FF] text-[#2583E9] animate-pulse' },
  reviewing: { label: 'Chờ duyệt', cls: 'bg-[#FEF6E7] text-[#E9A23B]' },
  publishing: { label: 'Đang đăng', cls: 'bg-[#ECFDF5] text-[#16A36A]' },
  completed: { label: 'Hoàn thành', cls: 'bg-[#ECFDF5] text-[#16A36A]' },
  paused: { label: 'Tạm dừng', cls: 'bg-[#FEF6E7] text-[#E9A23B]' },
  failed: { label: 'Lỗi', cls: 'bg-[#FEF2F2] text-[#E35D5B]' },
};

export default function CampaignsPage() {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');

  const { data, isLoading } = useCampaigns({
    page,
    search: debouncedSearch,
    status: statusFilter !== 'all' ? statusFilter : undefined,
  });

  const campaigns = data?.data ?? [];

  // Aggregates
  const totalCampaigns = data?.meta?.total ?? campaigns.length;
  const processingCount = campaigns.filter((c) => c.status === 'processing').length;
  const totalKeywords = campaigns.reduce((acc, c) => acc + (c.keywords_count || 0), 0);
  const totalArticles = campaigns.reduce((acc, c) => acc + (c.articles_count || 0), 0);

  return (
    <div className="space-y-6">
      {/* Header */}
      <PageHeader
        title="Chiến dịch SEO (Campaigns)"
        description="Quản trị mục tiêu SEO theo cụm Silo, điều phối xuất bản đều đặn theo ngày và giám sát chất lượng bài viết."
        actions={
          <>
            <Link href="/keywords/research">
              <Button variant="outline">
                <Sparkles className="w-3.5 h-3.5 text-[#2583E9]" />
                Nghiên cứu từ khóa
              </Button>
            </Link>
            <Link href="/campaigns/create">
              <Button>
                <Plus className="h-3.5 w-3.5" />
                Tạo chiến dịch mới
              </Button>
            </Link>
          </>
        }
      />

      {/* Top 4 Stat Metric Cards */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <StatCard
          title="Tổng Chiến dịch"
          value={totalCampaigns}
          description="Chiến dịch đang quản lý"
          icon={Target}
          tone="primary"
        />
        <StatCard
          title="Đang triển khai"
          value={processingCount}
          description="Chiến dịch đang chạy"
          icon={Clock}
          tone="warning"
        />
        <StatCard
          title="Từ khóa trong Campaign"
          value={totalKeywords.toLocaleString()}
          description="Tổng từ khóa đã nạp"
          icon={Layers}
          tone="neutral"
        />
        <StatCard
          title="Bài viết đã tạo"
          value={totalArticles.toLocaleString()}
          description="Bài viết AI đã hoàn thành"
          icon={CheckCircle2}
          tone="success"
        />
      </div>

      {/* Search & Status Filter Controls */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex flex-col sm:flex-row items-center justify-between gap-3">
          <div className="relative flex-1 w-full sm:w-auto">
            <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#98A2B3]" />
            <input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  setDebouncedSearch(search);
                  setPage(1);
                }
              }}
              placeholder="Tìm kiếm chiến dịch theo tên..."
              className="w-full h-9 rounded-[9px] border border-[#E8EDF3] bg-white pl-10 pr-4 text-xs font-medium text-[#172B4D] placeholder:text-[#98A2B3] outline-none focus:border-[#2583E9]"
            />
          </div>

          <div className="w-full sm:w-auto">
            <select
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
              className="w-full sm:w-48 h-9 rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
            >
              <option value="all">Tất cả trạng thái</option>
              <option value="draft">Bản nháp</option>
              <option value="planning">Đang lập kế hoạch</option>
              <option value="ready">Sẵn sàng</option>
              <option value="processing">Đang chạy</option>
              <option value="completed">Đã hoàn thành</option>
              <option value="paused">Tạm dừng</option>
            </select>
          </div>
        </div>
      </div>

      {/* Campaign Grid */}
      {isLoading ? (
        <div className="flex h-60 items-center justify-center">
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-[#2583E9] border-t-transparent" />
        </div>
      ) : campaigns.length === 0 ? (
        <div className="rounded-[14px] border border-dashed border-[#D5E0EC] bg-white p-14 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-[12px] bg-[#EAF3FF] text-[#2583E9]">
            <Target className="h-6 w-6" />
          </div>
          <h2 className="mt-4 text-base font-semibold text-[#172B4D]">Chưa có chiến dịch SEO nào</h2>
          <p className="mt-1 text-sm text-[#667085] max-w-md mx-auto">
            Chiến dịch SEO giúp nhóm toàn bộ từ khóa, cụm chủ đề Silo và lịch xuất bản thành một luồng sản xuất bài viết tự động.
          </p>
          <Link href="/campaigns/create" className="mt-5 inline-block">
            <Button>
              <Plus className="mr-1.5 h-3.5 w-3.5" />
              Tạo chiến dịch đầu tiên
            </Button>
          </Link>
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {campaigns.map((campaign) => {
            const statusConfig = statusLabels[campaign.status] || statusLabels.draft;
            const cadence = campaign.settings?.cadence;

            return (
              <Link
                key={campaign.id}
                href={`/campaigns/${campaign.id}`}
                className="group rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] transition-colors hover:border-[#2583E9]/50 flex flex-col justify-between"
              >
                <div>
                  <div className="flex items-start justify-between gap-3">
                    <div>
                      <div className="flex items-center gap-2">
                        <span className={cn('rounded-full px-2.5 py-0.5 text-[11px] font-medium', statusConfig.cls)}>
                          {statusConfig.label}
                        </span>
                        {campaign.wordpress_site && (
                          <span className="text-xs font-medium text-[#98A2B3] flex items-center gap-1">
                            <Globe className="w-3 h-3" />
                            {campaign.wordpress_site.name}
                          </span>
                        )}
                      </div>
                      <h2 className="mt-2.5 text-lg font-semibold text-[#172B4D] group-hover:text-[#2583E9] transition-colors">
                        {campaign.name}
                      </h2>
                      <p className="mt-1 line-clamp-2 text-xs text-[#667085]">
                        {campaign.description || campaign.content_goal || 'Campaign quản lý kế hoạch content SEO và bài viết AI.'}
                      </p>
                    </div>
                    <Target className="h-5 w-5 shrink-0 text-[#98A2B3] group-hover:text-[#2583E9] transition-colors" />
                  </div>

                  {/* Metrics Row */}
                  <div className="mt-4 grid grid-cols-3 gap-2.5 text-center">
                    <div className="rounded-[10px] bg-[#F8FAFC] p-2.5 border border-[#E8EDF3]">
                      <div className="text-[10px] font-medium text-[#98A2B3] uppercase tracking-wide">Từ khóa</div>
                      <div className="mt-0.5 text-lg font-semibold text-[#172B4D]">{campaign.keywords_count ?? 0}</div>
                    </div>
                    <div className="rounded-[10px] bg-[#F8FAFC] p-2.5 border border-[#E8EDF3]">
                      <div className="text-[10px] font-medium text-[#98A2B3] uppercase tracking-wide">Bài viết</div>
                      <div className="mt-0.5 text-lg font-semibold text-[#172B4D]">{campaign.articles_count ?? 0}</div>
                    </div>
                    <div className="rounded-[10px] bg-[#F8FAFC] p-2.5 border border-[#E8EDF3]">
                      <div className="text-[10px] font-medium text-[#98A2B3] uppercase tracking-wide">Số từ chuẩn</div>
                      <div className="mt-0.5 text-lg font-semibold text-[#172B4D]">{campaign.default_word_count}</div>
                    </div>
                  </div>
                </div>

                {/* Footer with cadence and status */}
                <div className="mt-4 pt-3 border-t border-[#E8EDF3] flex items-center justify-between text-xs text-[#667085]">
                  <div className="flex items-center gap-2">
                    <CalendarClock className="h-3.5 w-3.5 text-[#16A36A]" />
                    {cadence ? (
                      <span className="font-medium text-[#16A36A] bg-[#ECFDF5] px-2.5 py-0.5 rounded-full">
                        {cadence.articles_per_day} bài/ngày ({cadence.total_days} ngày)
                      </span>
                    ) : (
                      <span className="text-[#98A2B3]">Chưa đặt lịch xuất bản</span>
                    )}
                  </div>

                  <span className="font-medium text-[#2583E9] group-hover:translate-x-0.5 transition-transform">
                    Chi tiết &rarr;
                  </span>
                </div>
              </Link>
            );
          })}
        </div>
      )}

      {/* Pagination Bar */}
      {data?.meta && data.meta.last_page > 1 && (
        <div className="flex items-center justify-between rounded-[14px] border border-[#E8EDF3] bg-white px-5 py-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="text-xs font-medium text-[#667085]">
            Trang <span className="rounded-[8px] bg-[#F8FAFC] border border-[#E8EDF3] px-2 py-0.5 font-semibold text-[#172B4D]">{data.meta.current_page}</span> / {data.meta.last_page}
          </div>
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={page === 1}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
            >
              Trước
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page === data.meta.last_page}
              onClick={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
            >
              Sau
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
