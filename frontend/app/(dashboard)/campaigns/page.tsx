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
import { cn } from '@/lib/utils';

const statusLabels: Record<string, { label: string; cls: string }> = {
  draft: { label: 'Bản nháp', cls: 'bg-slate-100 text-slate-700' },
  imported: { label: 'Đã import', cls: 'bg-blue-50 text-blue-700' },
  planning: { label: 'Đang lập kế hoạch', cls: 'bg-purple-50 text-purple-700' },
  ready: { label: 'Sẵn sàng', cls: 'bg-indigo-50 text-indigo-700' },
  processing: { label: 'Đang chạy', cls: 'bg-blue-100 text-blue-700 animate-pulse' },
  reviewing: { label: 'Chờ duyệt', cls: 'bg-amber-50 text-amber-700' },
  publishing: { label: 'Đang đăng', cls: 'bg-teal-50 text-teal-700' },
  completed: { label: 'Hoàn thành', cls: 'bg-emerald-50 text-emerald-700' },
  paused: { label: 'Tạm dừng', cls: 'bg-orange-50 text-orange-700' },
  failed: { label: 'Lỗi', cls: 'bg-rose-50 text-rose-700' },
};

function StatCard({
  title,
  value,
  subtext,
  icon: Icon,
  iconBg,
}: {
  title: string;
  value: string | number;
  subtext: string;
  icon: React.ComponentType<{ className?: string }>;
  iconBg: string;
}) {
  return (
    <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all duration-200 hover:shadow-sm">
      <div className="flex items-center justify-between">
        <p className="text-xs font-medium text-slate-500">{title}</p>
        <div className={cn('p-2 rounded-xl', iconBg)}>
          <Icon className="w-4 h-4" />
        </div>
      </div>
      <p className="mt-2 text-2xl font-bold text-slate-800">{value}</p>
      <p className="mt-1 text-xs text-slate-400">{subtext}</p>
    </div>
  );
}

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
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 flex items-center gap-2">
            <Target className="w-5 h-5 text-blue-600" />
            Chiến dịch SEO (Campaigns)
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Quản trị mục tiêu SEO theo cụm Silo, điều phối xuất bản đều đặn theo ngày và giám sát chất lượng bài viết.
          </p>
        </div>

        <div className="flex items-center gap-2.5">
          <Link href="/keywords/research">
            <Button variant="outline" className="rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50">
              <Sparkles className="w-3.5 h-3.5 mr-1.5 text-blue-600" />
              Nghiên cứu từ khóa
            </Button>
          </Link>
          <Link href="/campaigns/create">
            <Button className="rounded-xl bg-blue-600 px-5 text-xs font-semibold text-white shadow-xs hover:bg-blue-700">
              <Plus className="mr-1.5 h-3.5 w-3.5" />
              Tạo chiến dịch mới
            </Button>
          </Link>
        </div>
      </div>

      {/* Top 4 Stat Metric Cards */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <StatCard
          title="Tổng Chiến dịch"
          value={totalCampaigns}
          subtext="Chiến dịch đang quản lý"
          icon={Target}
          iconBg="bg-blue-50 text-blue-600"
        />
        <StatCard
          title="Đang triển khai"
          value={processingCount}
          subtext="Chiến dịch đang chạy"
          icon={Clock}
          iconBg="bg-indigo-50 text-indigo-600"
        />
        <StatCard
          title="Từ khóa trong Campaign"
          value={totalKeywords.toLocaleString()}
          subtext="Tổng từ khóa đã nạp"
          icon={Layers}
          iconBg="bg-purple-50 text-purple-600"
        />
        <StatCard
          title="Bài viết đã tạo"
          value={totalArticles.toLocaleString()}
          subtext="Bài viết AI đã hoàn thành"
          icon={CheckCircle2}
          iconBg="bg-emerald-50 text-emerald-600"
        />
      </div>

      {/* Search & Status Filter Controls */}
      <div className="rounded-3xl border border-slate-100 bg-white p-4 shadow-xs">
        <div className="flex flex-col sm:flex-row items-center justify-between gap-3">
          <div className="relative flex-1 w-full sm:w-auto">
            <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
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
              className="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-2 pl-10 pr-4 text-xs font-medium outline-none focus:bg-white focus:border-blue-500"
            />
          </div>

          <div className="w-full sm:w-auto">
            <select
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
              className="w-full sm:w-48 rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-700 outline-none focus:bg-white"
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
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" />
        </div>
      ) : campaigns.length === 0 ? (
        <div className="rounded-3xl border border-dashed border-slate-200 bg-white p-14 text-center shadow-xs">
          <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
            <Target className="h-7 w-7" />
          </div>
          <h2 className="mt-4 text-base font-bold text-slate-900">Chưa có chiến dịch SEO nào</h2>
          <p className="mt-1 text-sm text-slate-500 max-w-md mx-auto">
            Chiến dịch SEO giúp nhóm toàn bộ từ khóa, cụm chủ đề Silo và lịch xuất bản thành một luồng sản xuất bài viết tự động.
          </p>
          <Link href="/campaigns/create" className="mt-5 inline-block">
            <Button className="rounded-xl bg-blue-600 px-5 text-xs font-semibold text-white shadow-xs hover:bg-blue-700">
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
                className="group rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all hover:border-blue-200 hover:shadow-sm flex flex-col justify-between"
              >
                <div>
                  <div className="flex items-start justify-between gap-3">
                    <div>
                      <div className="flex items-center gap-2">
                        <span className={cn('rounded-full px-2.5 py-0.5 text-[11px] font-semibold', statusConfig.cls)}>
                          {statusConfig.label}
                        </span>
                        {campaign.wordpress_site && (
                          <span className="text-xs font-medium text-slate-400 flex items-center gap-1">
                            <Globe className="w-3 h-3" />
                            {campaign.wordpress_site.name}
                          </span>
                        )}
                      </div>
                      <h2 className="mt-2.5 text-lg font-bold text-slate-900 group-hover:text-blue-600 transition-colors">
                        {campaign.name}
                      </h2>
                      <p className="mt-1 line-clamp-2 text-xs text-slate-500">
                        {campaign.description || campaign.content_goal || 'Campaign quản lý kế hoạch content SEO và bài viết AI.'}
                      </p>
                    </div>
                    <Target className="h-5 w-5 shrink-0 text-slate-300 group-hover:text-blue-500 transition-colors" />
                  </div>

                  {/* Metrics Row */}
                  <div className="mt-4 grid grid-cols-3 gap-2.5 text-center">
                    <div className="rounded-2xl bg-slate-50 p-2.5 border border-slate-100">
                      <div className="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Từ khóa</div>
                      <div className="mt-0.5 text-lg font-bold text-slate-900">{campaign.keywords_count ?? 0}</div>
                    </div>
                    <div className="rounded-2xl bg-slate-50 p-2.5 border border-slate-100">
                      <div className="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Bài viết</div>
                      <div className="mt-0.5 text-lg font-bold text-slate-900">{campaign.articles_count ?? 0}</div>
                    </div>
                    <div className="rounded-2xl bg-slate-50 p-2.5 border border-slate-100">
                      <div className="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Số từ chuẩn</div>
                      <div className="mt-0.5 text-lg font-bold text-slate-900">{campaign.default_word_count}</div>
                    </div>
                  </div>
                </div>

                {/* Footer with cadence and status */}
                <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                  <div className="flex items-center gap-2">
                    <CalendarClock className="h-3.5 w-3.5 text-emerald-600" />
                    {cadence ? (
                      <span className="font-medium text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md">
                        {cadence.articles_per_day} bài/ngày ({cadence.total_days} ngày)
                      </span>
                    ) : (
                      <span className="text-slate-400">Chưa đặt lịch xuất bản</span>
                    )}
                  </div>

                  <span className="font-semibold text-blue-600 group-hover:translate-x-0.5 transition-transform">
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
        <div className="flex items-center justify-between rounded-3xl border border-slate-100 bg-white px-6 py-4 shadow-xs">
          <div className="text-xs font-medium text-slate-500">
            Trang <span className="rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-slate-800">{data.meta.current_page}</span> / {data.meta.last_page}
          </div>
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={page === 1}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
              className="rounded-xl text-xs font-semibold border-slate-200 hover:bg-slate-50"
            >
              Trước
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page === data.meta.last_page}
              onClick={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
              className="rounded-xl text-xs font-semibold border-slate-200 hover:bg-slate-50"
            >
              Sau
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
