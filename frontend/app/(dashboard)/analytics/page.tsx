"use client";

import React, { useState } from 'react';
import AIUsageChart from '@/components/features/analytics/AIUsageChart';
import PublishingStats from '@/components/features/analytics/PublishingStats';
import SeoPerformanceOverview from '@/components/features/analytics/SeoPerformanceOverview';
import TopQueriesTable from '@/components/features/analytics/TopQueriesTable';
import TopPagesTable from '@/components/features/analytics/TopPagesTable';
import {
  BarChart2,
  Calendar,
  Globe,
  RefreshCw,
  Loader2,
  Search,
  Sparkles,
} from 'lucide-react';
import {
  useSeoPerformanceOverview,
  useTriggerSeoSync,
  useWebsitesList,
  SeoQueryParams,
} from '@/hooks/useSeoPerformance';
import { toast } from 'sonner';

const DATE_RANGES = [
  { label: '7 ngày', value: 7 },
  { label: '28 ngày', value: 28 },
  { label: '90 ngày', value: 90 },
];

export default function AnalyticsPage() {
  const [days, setDays] = useState<number>(28);
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [activeTab, setActiveTab] = useState<'seo' | 'ai'>('seo');

  const { data: websitesData } = useWebsitesList();
  const websites = websitesData?.data ?? [];

  // Compute date_from and date_to (YYYY-MM-DD)
  const dateTo = new Date().toISOString().split('T')[0];
  const dateFromObj = new Date();
  dateFromObj.setDate(dateFromObj.getDate() - (days - 1));
  const dateFrom = dateFromObj.toISOString().split('T')[0];

  const queryParams: SeoQueryParams = {
    website_id: selectedWebsiteId,
    date_from: dateFrom,
    date_to: dateTo,
    compare: true,
  };

  const { data: overviewData, isLoading: isLoadingOverview, refetch: refetchOverview } =
    useSeoPerformanceOverview(queryParams, activeTab === 'seo');

  const syncMutation = useTriggerSeoSync();

  const handleSyncNow = () => {
    if (!selectedWebsiteId) {
      if (websites.length > 0) {
        setSelectedWebsiteId(websites[0].id);
        triggerSync(websites[0].id);
      } else {
        toast.error('Vui lòng kết nối ít nhất một Website để đồng bộ dữ liệu.');
      }
      return;
    }
    triggerSync(selectedWebsiteId);
  };

  const triggerSync = (websiteId: number) => {
    syncMutation.mutate(
      {
        website_id: websiteId,
        days: Math.min(days, 28),
      },
      {
        onSuccess: (res) => {
          toast.success(res.message || 'Đã gửi yêu cầu đồng bộ GSC & GA4');
          setTimeout(() => {
            refetchOverview();
          }, 3000);
        },
        onError: (err) => {
          toast.error(`Đồng bộ thất bại: ${err.message}`);
        },
      }
    );
  };

  return (
    <div className="space-y-6 font-sans pb-12">
      {/* Top Header */}
      <div className="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-[#172B4D] tracking-tight flex items-center gap-2.5">
            <span className="flex h-9 w-9 items-center justify-center bg-[#EAF3FF] rounded-[10px] text-[#2583E9]">
              <BarChart2 className="w-5 h-5" />
            </span>
            SEO Analytics & Hiệu suất
          </h1>
          <p className="text-xs sm:text-sm text-[#667085] mt-1 font-normal">
            Trung tâm dữ liệu tìm kiếm Google Search Console, Google Analytics 4 và chi phí vận hành AI
          </p>
        </div>

        {/* Action Controls */}
        <div className="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
          {/* Website Selector */}
          <div className="flex items-center gap-2 bg-white border border-[#E8EDF3] rounded-[9px] px-3 py-2 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <Globe className="w-3.5 h-3.5 text-[#2583E9]" />
            <select
              value={selectedWebsiteId ?? ''}
              onChange={(e) => {
                const val = e.target.value;
                setSelectedWebsiteId(val ? Number(val) : null);
              }}
              className="text-xs font-medium text-[#172B4D] bg-transparent border-none focus:outline-hidden cursor-pointer"
            >
              <option value="">Tất cả Websites</option>
              {websites.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.name || w.domain}
                </option>
              ))}
            </select>
          </div>

          {/* Date range filter */}
          <div className="flex items-center gap-1 bg-white border border-[#E8EDF3] rounded-[9px] p-1 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <Calendar className="w-3.5 h-3.5 text-[#667085] ml-1.5" />
            {DATE_RANGES.map((range) => (
              <button
                key={range.value}
                type="button"
                onClick={() => setDays(range.value)}
                className={`px-2.5 py-1 rounded-[7px] text-xs font-medium transition-all cursor-pointer ${
                  days === range.value
                    ? 'bg-[#2583E9] text-white'
                    : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                }`}
              >
                {range.label}
              </button>
            ))}
          </div>

          {/* Sync Button (Double-submit protected) */}
          <button
            type="button"
            onClick={handleSyncNow}
            disabled={syncMutation.isPending}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-[#2583E9] hover:bg-[#1474D4] disabled:opacity-50 text-white text-xs font-medium rounded-[9px] shadow-[0_1px_2px_rgba(37,131,233,0.18)] transition-all cursor-pointer disabled:cursor-not-allowed"
          >
            {syncMutation.isPending ? (
              <>
                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                Đang kích hoạt...
              </>
            ) : (
              <>
                <RefreshCw className="w-3.5 h-3.5" />
                Đồng bộ ngay
              </>
            )}
          </button>
        </div>
      </div>

      {/* Main Tab Navigation */}
      <div className="flex border-b border-[#E8EDF3]">
        <button
          type="button"
          onClick={() => setActiveTab('seo')}
          className={`flex items-center gap-2 pb-3 px-4 text-xs sm:text-sm font-medium border-b-2 transition-all cursor-pointer ${
            activeTab === 'seo'
              ? 'border-[#2583E9] text-[#2583E9]'
              : 'border-transparent text-[#667085] hover:text-[#172B4D]'
          }`}
        >
          <Search className="w-4 h-4" />
          Hiệu suất SEO & Traffic (GSC & GA4)
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('ai')}
          className={`flex items-center gap-2 pb-3 px-4 text-xs sm:text-sm font-medium border-b-2 transition-all cursor-pointer ${
            activeTab === 'ai'
              ? 'border-[#2583E9] text-[#2583E9]'
              : 'border-transparent text-[#667085] hover:text-[#172B4D]'
          }`}
        >
          <Sparkles className="w-4 h-4" />
          Tiêu thụ Credit &amp; Xuất bản
        </button>
      </div>

      {/* Active Tab Content */}
      {activeTab === 'seo' ? (
        <div className="space-y-6">
          {/* SEO Performance Overview Cards + Area Chart */}
          <SeoPerformanceOverview
            data={overviewData?.data}
            isLoading={isLoadingOverview}
          />

          {/* Tables Grid: Top Queries & Top Pages */}
          <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <TopQueriesTable queryParams={queryParams} />
            <TopPagesTable queryParams={queryParams} />
          </div>
        </div>
      ) : (
        <div className="space-y-6">
          {/* Summary stats + charts */}
          <PublishingStats days={days} />

          {/* Credit Usage Chart */}
          <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5">
            <div className="flex items-center justify-between mb-5">
              <h2 className="text-[15px] font-semibold text-[#172B4D]">Tiêu thụ Credit theo ngày</h2>
              <span className="text-xs font-medium text-[#2583E9] bg-[#EAF3FF] px-2.5 py-1 rounded-full">
                {days} ngày gần nhất
              </span>
            </div>
            <AIUsageChart days={days} />
          </div>
        </div>
      )}
    </div>
  );
}
