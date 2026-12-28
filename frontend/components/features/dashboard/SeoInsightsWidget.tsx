"use client";

import React, { useState } from 'react';
import {
  Sparkles,
  RefreshCw,
  AlertTriangle,
  Flame,
  TrendingUp,
  ShieldCheck
} from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
  useSeoInsights,
  useSeoInsightsSummary,
  useTriggerSeoScan,
  SeoInsightItem
} from '@/hooks/useSeoInsights';
import { InsightCard } from './InsightCard';

interface SeoInsightsWidgetProps {
  websiteId?: number;
  maxDisplay?: number;
}

export function SeoInsightsWidget({ websiteId, maxDisplay = 6 }: SeoInsightsWidgetProps) {
  const [activeTab, setActiveTab] = useState<'all' | 'urgent' | 'opportunities' | 'in_progress'>('all');

  const { data: insightsData, isLoading, refetch } = useSeoInsights({
    website_id: websiteId,
    status: activeTab === 'in_progress' ? 'in_progress' : 'active',
    per_page: 30,
  });

  const { data: summaryData } = useSeoInsightsSummary(websiteId);
  const scanMutation = useTriggerSeoScan();

  const summary = summaryData?.data ?? {
    total_active: 0,
    critical_count: 0,
    warning_count: 0,
    info_count: 0,
    opportunity_count: 0,
    resolved_count: 0,
    dismissed_count: 0,
    avg_opportunity_score: 0,
    by_type: {},
  };

  const allItems: SeoInsightItem[] = insightsData?.data ?? [];

  // Filter items according to active tab
  const filteredItems = allItems.filter((item) => {
    if (activeTab === 'urgent') {
      return item.severity === 'critical' || item.severity === 'warning';
    }
    if (activeTab === 'opportunities') {
      return item.type === 'striking_distance' || item.type === 'high_imp_low_ctr' || item.opportunity_score >= 80;
    }
    if (activeTab === 'in_progress') {
      return item.status === 'in_progress';
    }
    return true;
  });

  const displayedItems = filteredItems.slice(0, maxDisplay);

  const handleScanNow = async () => {
    if (!websiteId) return;
    await scanMutation.mutateAsync(websiteId);
    refetch();
  };

  return (
    <div className="space-y-4">
      {/* Widget Header & Metrics Bar */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <div className="flex h-10 w-10 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <Sparkles className="h-5 w-5" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <h3 className="text-base font-semibold tracking-tight text-[#172B4D]">
                  Cơ Hội & Cảnh Báo SEO Thông Minh
                </h3>
                <span className="rounded-full bg-[#ECFDF5] px-2.5 py-0.5 text-[11px] font-medium text-[#16A36A]">
                  0 Credit
                </span>
              </div>
              <p className="text-xs text-[#667085]">
                Tự động quét quy luật Heuristics từ dữ liệu GSC, GA4 và SERP Ranking
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={scanMutation.isPending || !websiteId}
              onClick={handleScanNow}
              className="text-xs"
            >
              <RefreshCw
                className={`mr-1.5 h-3.5 w-3.5 ${scanMutation.isPending ? 'animate-spin text-[#2583E9]' : ''}`}
              />
              {scanMutation.isPending ? 'Đang phân tích...' : 'Quét phân tích ngay'}
            </Button>
          </div>
        </div>

        {/* Quick Summary Counter Cards */}
        <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-medium text-[#667085]">Khẩn cấp</span>
              <AlertTriangle className="h-4 w-4 text-[#E35D5B]" />
            </div>
            <p className="mt-1.5 text-2xl font-semibold text-[#172B4D]">{summary.critical_count}</p>
            <p className="text-[11px] text-[#98A2B3]">Tụt hạng & sụt giảm clicks</p>
          </div>

          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-medium text-[#667085]">Cần lưu ý</span>
              <Flame className="h-4 w-4 text-[#E9A23B]" />
            </div>
            <p className="mt-1.5 text-2xl font-semibold text-[#172B4D]">{summary.warning_count}</p>
            <p className="text-[11px] text-[#98A2B3]">Decay, CTR thấp, cannibal</p>
          </div>

          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-medium text-[#667085]">Cơ hội vàng</span>
              <TrendingUp className="h-4 w-4 text-[#16A36A]" />
            </div>
            <p className="mt-1.5 text-2xl font-semibold text-[#172B4D]">{summary.opportunity_count}</p>
            <p className="text-[11px] text-[#98A2B3]">Bứt phá Top 3 & bùng nổ CTR</p>
          </div>

          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-medium text-[#667085]">Điểm tiềm năng</span>
              <Sparkles className="h-4 w-4 text-[#2583E9]" />
            </div>
            <p className="mt-1.5 text-2xl font-semibold text-[#172B4D]">
              {summary.avg_opportunity_score}
              <span className="text-xs font-normal text-[#98A2B3]">/100</span>
            </p>
            <p className="text-[11px] text-[#98A2B3]">Độ chênh lệch tăng trưởng</p>
          </div>
        </div>

        {/* Tab Filters */}
        <div className="mt-5 flex items-center gap-1.5 overflow-x-auto border-t border-[#E8EDF3] pt-3">
          <Button
            variant="ghost"
            size="sm"
            onClick={() => setActiveTab('all')}
            className={`h-8 rounded-[8px] px-3 text-xs font-medium ${
              activeTab === 'all'
                ? 'bg-[#EAF3FF] text-[#2583E9]'
                : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
            }`}
          >
            Tất cả ({summary.total_active})
          </Button>

          <Button
            variant="ghost"
            size="sm"
            onClick={() => setActiveTab('urgent')}
            className={`h-8 rounded-[8px] px-3 text-xs font-medium ${
              activeTab === 'urgent'
                ? 'bg-[#FEF2F2] text-[#E35D5B]'
                : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
            }`}
          >
            Cần xử lý gấp ({summary.critical_count + summary.warning_count})
          </Button>

          <Button
            variant="ghost"
            size="sm"
            onClick={() => setActiveTab('opportunities')}
            className={`h-8 rounded-[8px] px-3 text-xs font-medium ${
              activeTab === 'opportunities'
                ? 'bg-[#ECFDF5] text-[#16A36A]'
                : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
            }`}
          >
            Cơ hội tăng trưởng ({summary.opportunity_count})
          </Button>

          <Button
            variant="ghost"
            size="sm"
            onClick={() => setActiveTab('in_progress')}
            className={`h-8 rounded-[8px] px-3 text-xs font-medium ${
              activeTab === 'in_progress'
                ? 'bg-[#EAF3FF] text-[#2583E9]'
                : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
            }`}
          >
            Đang xử lý
          </Button>
        </div>
      </div>

      {/* Insights Cards List */}
      <div className="space-y-3">
        {isLoading ? (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {[1, 2, 3, 4].map((i) => (
              <Card key={i} className="rounded-[14px] p-5 border border-[#E8EDF3]">
                <div className="flex justify-between">
                  <Skeleton className="h-5 w-28 rounded-md" />
                  <Skeleton className="h-5 w-20 rounded-md" />
                </div>
                <Skeleton className="mt-3 h-5 w-3/4 rounded-md" />
                <Skeleton className="mt-2 h-4 w-full rounded-md" />
                <Skeleton className="mt-4 h-8 w-full rounded-[10px]" />
              </Card>
            ))}
          </div>
        ) : displayedItems.length > 0 ? (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {displayedItems.map((insight) => (
              <InsightCard key={insight.id} insight={insight} />
            ))}
          </div>
        ) : (
          <Card className="rounded-[14px] border border-[#E8EDF3] bg-white p-8 text-center">
            <CardContent className="flex flex-col items-center justify-center p-0">
              <div className="flex h-12 w-12 items-center justify-center rounded-[12px] bg-[#ECFDF5] text-[#16A36A] mb-3">
                <ShieldCheck className="h-6 w-6" />
              </div>
              <h4 className="text-[15px] font-semibold text-[#172B4D]">Website đang hoạt động tối ưu!</h4>
              <p className="mt-1 text-xs text-[#667085] max-w-md">
                Không phát hiện từ khóa tụt hạng, traffic decay hay xung đột nội dung trong chu kỳ theo dõi gần nhất.
              </p>
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  );
}
