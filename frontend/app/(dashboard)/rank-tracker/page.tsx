'use client';

import React, { useState, useEffect } from 'react';
import {
  useRankWebsitesList,
  useTrackedKeywords,
  useKeywordHistory,
  TrackedKeywordItem,
} from '@/hooks/useRankTracker';
import AddTrackedKeywordModal from '@/components/features/rank-tracker/AddTrackedKeywordModal';
import RankHistoryChart from '@/components/features/rank-tracker/RankHistoryChart';
import RankKeywordList from '@/components/features/rank-tracker/RankKeywordList';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/shared/PageHeader';
import { StatCard } from '@/components/shared/StatCard';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import {
  Plus,
  TrendingUp,
  TrendingDown,
  Trophy,
  Target,
  BarChart3,
  Globe,
  Loader2,
} from 'lucide-react';

export default function RankTrackerPage() {
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [selectedKeyword, setSelectedKeyword] = useState<TrackedKeywordItem | null>(null);
  const [isAddModalOpen, setIsAddModalOpen] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');
  const [deviceFilter, setDeviceFilter] = useState('all');

  // Fetch websites list
  const { data: websitesData, isLoading: isLoadingWebsites } = useRankWebsitesList();
  const websites = websitesData?.data || [];

  // Automatically select first website if none selected
  useEffect(() => {
    if (!selectedWebsiteId && websites.length > 0) {
      setSelectedWebsiteId(websites[0].id);
    }
  }, [websites, selectedWebsiteId]);

  const activeWebsite = websites.find((w) => w.id === selectedWebsiteId);

  // Fetch tracked keywords for active website
  const { data: keywordsData, isLoading: isLoadingKeywords } = useTrackedKeywords(
    {
      website_id: selectedWebsiteId || undefined,
      search: searchQuery || undefined,
      device: deviceFilter !== 'all' ? deviceFilter : undefined,
    },
    Boolean(selectedWebsiteId)
  );

  const keywords = keywordsData?.data || [];
  const summary = keywordsData?.summary || {
    total_keywords: 0,
    top_3: 0,
    top_10: 0,
    top_30: 0,
    top_100: 0,
    out_of_100: 0,
    improved: 0,
    declined: 0,
    unchanged: 0,
  };

  // Sync selected keyword when keywords change
  useEffect(() => {
    if (keywords.length > 0) {
      if (!selectedKeyword || !keywords.find((k) => k.id === selectedKeyword.id)) {
        setSelectedKeyword(keywords[0]);
      } else {
        const updated = keywords.find((k) => k.id === selectedKeyword.id);
        if (updated) setSelectedKeyword(updated);
      }
    } else {
      setSelectedKeyword(null);
    }
  }, [keywords, selectedKeyword]);

  // Fetch history for selected keyword
  const { data: historyData, isLoading: isLoadingHistory } = useKeywordHistory(
    selectedKeyword?.id || null,
    30
  );

  return (
    <div className="space-y-6">
      {/* Top Header Bar */}
      <PageHeader
        title="Rank Tracking (Google SERP)"
        description="Theo dõi thứ hạng Top 100 từ khóa tự động qua Serper.dev, phân tích biến động theo ngày."
        actions={
          <>
            {/* Website Selector */}
            <div className="w-56">
              <Select
                value={selectedWebsiteId ? String(selectedWebsiteId) : ''}
                onValueChange={(val) => {
                  if (val) setSelectedWebsiteId(Number(val));
                }}
                disabled={isLoadingWebsites || websites.length === 0}
              >
                <SelectTrigger className="h-9 text-xs sm:text-sm bg-white border-[#E8EDF3] rounded-[9px]">
                  <SelectValue placeholder={isLoadingWebsites ? 'Đang tải...' : 'Chọn website'}>
                    {activeWebsite
                      ? `${activeWebsite.name} (${activeWebsite.domain})`
                      : isLoadingWebsites
                        ? 'Đang tải...'
                        : 'Chọn website'}
                  </SelectValue>
                </SelectTrigger>
                <SelectContent>
                  {websites.map((w) => (
                    <SelectItem key={w.id} value={String(w.id)}>
                      <span className="flex items-center gap-2">
                        <Globe className="w-3.5 h-3.5 text-[#667085]" />
                        {w.name} ({w.domain})
                      </span>
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <Button
              onClick={() => setIsAddModalOpen(true)}
              disabled={!selectedWebsiteId}
            >
              <Plus className="w-4 h-4" />
              Thêm từ khóa
            </Button>
          </>
        }
      />

      {/* Summary KPI Cards */}
      <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <StatCard
          title="Tổng từ khóa"
          value={summary.total_keywords}
          description="Đang theo dõi"
          icon={Target}
          tone="neutral"
        />

        <StatCard
          title="Top 3 Google"
          value={summary.top_3}
          description="Vị trí #1 - #3"
          icon={Trophy}
          tone="success"
        />

        <StatCard
          title="Top 10 Google"
          value={summary.top_10}
          description="Trang 1 tìm kiếm"
          icon={BarChart3}
          tone="primary"
        />

        <StatCard
          title="Top 30 Google"
          value={summary.top_30}
          description="Trang 2 - 3"
          icon={BarChart3}
          tone="primary"
        />

        <StatCard
          title="Tăng hạng"
          value={`+${summary.improved}`}
          description="So với kỳ trước"
          icon={TrendingUp}
          tone="success"
        />

        <StatCard
          title="Tụt hạng"
          value={`-${summary.declined}`}
          description="So với kỳ trước"
          icon={TrendingDown}
          tone="danger"
        />
      </div>

      {/* Selected Keyword History Chart */}
      {selectedKeyword && (
        <RankHistoryChart
          keyword={selectedKeyword}
          historyData={historyData?.data || []}
          isLoading={isLoadingHistory}
        />
      )}

      {/* Tracked Keywords List Table */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <h2 className="text-base font-semibold text-[#172B4D]">
            Danh sách từ khóa ({keywords.length})
          </h2>
          {isLoadingKeywords && (
            <span className="flex items-center gap-1.5 text-xs text-[#98A2B3]">
              <Loader2 className="w-3.5 h-3.5 animate-spin" />
              Đang tải dữ liệu...
            </span>
          )}
        </div>

        <RankKeywordList
          keywords={keywords}
          isLoading={isLoadingKeywords}
          selectedKeywordId={selectedKeyword?.id}
          onSelectKeyword={(kw) => setSelectedKeyword(kw)}
          searchQuery={searchQuery}
          onSearchChange={setSearchQuery}
          deviceFilter={deviceFilter}
          onDeviceFilterChange={setDeviceFilter}
        />
      </div>

      {/* Modal Add Tracked Keyword */}
      {activeWebsite && (
        <AddTrackedKeywordModal
          isOpen={isAddModalOpen}
          onClose={() => setIsAddModalOpen(false)}
          websiteId={activeWebsite.id}
          websiteDomain={activeWebsite.domain || activeWebsite.name}
        />
      )}
    </div>
  );
}
