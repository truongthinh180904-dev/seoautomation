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
          <h1 className="text-xl sm:text-2xl font-bold text-[#0060AF] tracking-tight flex items-center gap-2.5">
            <span className="flex h-9 w-9 items-center justify-center bg-[#CFEBFC] rounded-[5px] text-[#0060AF]">
              <BarChart2 className="w-5 h-5" />
            </span>
            SEO Analytics & Hiệu suất
          </h1>
          <p className="text-xs sm:text-sm text-[#52718a] mt-1 font-normal">
            Trung tâm dữ liệu tìm kiếm Google Search Console, Google Analytics 4 và chi phí vận hành AI
          </p>
        </div>

        {/* Action Controls */}
        <div className="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
          {/* Website Selector */}
          <div className="flex items-center gap-2 bg-white border border-[#9FD7F9] rounded-[5px] px-3 py-1.5 shadow-2xs">
            <Globe className="w-3.5 h-3.5 text-[#0060AF]" />
            <select
              value={selectedWebsiteId ?? ''}
              onChange={(e) => {
                const val = e.target.value;
                setSelectedWebsiteId(val ? Number(val) : null);
              }}
              className="text-xs font-semibold text-[#0f2537] bg-transparent border-none focus:outline-hidden cursor-pointer"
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
          <div className="flex items-center gap-1 bg-white border border-[#9FD7F9] rounded-[5px] p-1 shadow-2xs">
            <Calendar className="w-3.5 h-3.5 text-[#0060AF] ml-1.5" />
            {DATE_RANGES.map((range) => (
              <button
                key={range.value}
                type="button"
                onClick={() => setDays(range.value)}
                className={`px-2.5 py-1 rounded-[5px] text-xs font-semibold transition-all cursor-pointer ${
                  days === range.value
                    ? 'bg-[#0060AF] text-white'
                    : 'text-[#52718a] hover:bg-[#CFEBFC]/40 hover:text-[#0060AF]'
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
            className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-[#0060AF] hover:bg-[#005299] disabled:opacity-50 text-white text-xs font-semibold rounded-[5px] shadow-2xs transition-all cursor-pointer disabled:cursor-not-allowed"
          >
            {syncMutation.isPending ? (
              <>
                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                Đang kích hoạt...
              </>
            ) : (
              <>
                <RefreshCw className="w-3.5 h-3.5 text-[#CFEBFC]" />
                Đồng bộ ngay
              </>
            )}
          </button>
        </div>
      </div>

      {/* Main Tab Navigation */}
      <div className="flex border-b border-[#CFEBFC]">
        <button
          type="button"
          onClick={() => setActiveTab('seo')}
          className={`flex items-center gap-2 pb-3 px-4 text-xs sm:text-sm font-semibold border-b-2 transition-all cursor-pointer ${
            activeTab === 'seo'
              ? 'border-[#0060AF] text-[#0060AF]'
              : 'border-transparent text-[#52718a] hover:text-[#0060AF]'
          }`}
        >
          <Search className="w-4 h-4" />
          Hiệu suất SEO & Traffic (GSC & GA4)
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('ai')}
          className={`flex items-center gap-2 pb-3 px-4 text-xs sm:text-sm font-semibold border-b-2 transition-all cursor-pointer ${
            activeTab === 'ai'
              ? 'border-[#0060AF] text-[#0060AF]'
              : 'border-transparent text-[#52718a] hover:text-[#0060AF]'
          }`}
        >
          <Sparkles className="w-4 h-4" />
          Chi phí AI & Xuất bản
        </button>
      </div>

      {/* Active Tab Content */}
      {activeTab === 'seo' ? (
        <div className="space-y-8">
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
        <div className="space-y-8">
          {/* Summary stats + charts */}
          <PublishingStats days={days} />

          {/* AI Cost Chart */}
          <div className="bg-white rounded-[5px] border border-[#CFEBFC] shadow-2xs p-5">
            <div className="flex items-center justify-between mb-5">
              <h2 className="text-base font-bold text-[#0060AF]">Chi phí AI theo ngày</h2>
              <span className="text-xs font-semibold text-[#0060AF] bg-[#CFEBFC]/60 px-2.5 py-1 rounded-[5px]">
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
