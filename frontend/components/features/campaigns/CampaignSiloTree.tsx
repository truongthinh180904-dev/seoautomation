"use client";

import React, { useState, useMemo } from 'react';
import Link from 'next/link';
import {
  FolderTree,
  Network,
  Crown,
  Sparkles,
  RotateCcw,
  FileText,
  Calendar,
  ChevronDown,
  ChevronRight,
  Search,
  CheckCircle2,
  Clock,
  Layers,
  ArrowUpRight,
  TrendingUp,
  BarChart3,
  Link2,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { TopicClusterItem } from '@/hooks/useTopicClusters';

interface CampaignSiloTreeProps {
  campaign: {
    id: number;
    name: string;
    status?: string;
    settings?: Record<string, any> | null;
  };
  keywords: Keyword[];
  clusters: TopicClusterItem[];
  onGenerateArticle?: (keywordId: number) => void;
  onSendToBulk?: (keywords: string[]) => void;
  isGeneratingArticle?: boolean;
}

const INTENT_BADGES: Record<string, { label: string; bg: string; text: string }> = {
  informational: { label: 'Thông tin', bg: 'bg-[#EAF3FF]', text: 'text-[#2583E9]' },
  commercial: { label: 'Thương mại', bg: 'bg-[#F1F5F9]', text: 'text-[#172B4D]' },
  transactional: { label: 'Giao dịch', bg: 'bg-[#ECFDF5]', text: 'text-[#16A36A]' },
  navigational: { label: 'Điều hướng', bg: 'bg-[#FEF6E7]', text: 'text-[#E9A23B]' },
};

export default function CampaignSiloTree({
  campaign,
  keywords,
  clusters,
  onGenerateArticle,
  onSendToBulk,
  isGeneratingArticle = false,
}: CampaignSiloTreeProps) {
  const [searchTerm, setSearchTerm] = useState('');
  const [statusFilter, setStatusFilter] = useState<'all' | 'has_article' | 'no_article'>('all');
  const [expandedClusterIds, setExpandedClusterIds] = useState<number[]>(() =>
    clusters.map((c) => c.id)
  );

  // Group keywords by Topic Cluster
  const groupedData = useMemo(() => {
    const clusterMap: Record<
      number,
      {
        cluster: TopicClusterItem;
        pillarKeyword: Keyword | null;
        supportingKeywords: Keyword[];
      }
    > = {};

    clusters.forEach((c) => {
      clusterMap[c.id] = {
        cluster: c,
        pillarKeyword: null,
        supportingKeywords: [],
      };
    });

    const unclustered: Keyword[] = [];

    keywords.forEach((kw) => {
      // Filter by search
      if (
        searchTerm &&
        !kw.keyword.toLowerCase().includes(searchTerm.toLowerCase())
      ) {
        return;
      }

      // Filter by status
      const hasArticle = Boolean(kw.article_id || kw.article?.id);
      if (statusFilter === 'has_article' && !hasArticle) return;
      if (statusFilter === 'no_article' && hasArticle) return;

      const clusterId = kw.topic_cluster_id;
      if (clusterId && clusterMap[clusterId]) {
        const c = clusterMap[clusterId].cluster;
        // Check if this keyword is the pillar keyword
        const isPillar =
          (c.pillar_keyword_id && c.pillar_keyword_id === kw.id) ||
          (c.pillar_keyword && c.pillar_keyword.keyword.toLowerCase() === kw.keyword.toLowerCase()) ||
          kw.pillar_topic === kw.keyword;

        if (isPillar && !clusterMap[clusterId].pillarKeyword) {
          clusterMap[clusterId].pillarKeyword = kw;
        } else {
          clusterMap[clusterId].supportingKeywords.push(kw);
        }
      } else {
        unclustered.push(kw);
      }
    });

    // If cluster has no explicit pillar found from campaign keywords but has keywords, pick first or use cluster.pillar_keyword info
    Object.values(clusterMap).forEach((group) => {
      if (!group.pillarKeyword && group.supportingKeywords.length > 0) {
        group.pillarKeyword = group.supportingKeywords.shift() || null;
      }
    });

    return {
      clustered: Object.values(clusterMap).filter(
        (g) => g.pillarKeyword || g.supportingKeywords.length > 0
      ),
      unclustered,
    };
  }, [clusters, keywords, searchTerm, statusFilter]);

  const toggleExpand = (id: number) => {
    setExpandedClusterIds((prev) =>
      prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
    );
  };

  const expandAll = () => {
    setExpandedClusterIds(clusters.map((c) => c.id));
  };

  const collapseAll = () => {
    setExpandedClusterIds([]);
  };

  const totalFilteredKeywords =
    groupedData.clustered.reduce(
      (acc, g) => acc + (g.pillarKeyword ? 1 : 0) + g.supportingKeywords.length,
      0
    ) + groupedData.unclustered.length;

  return (
    <div className="space-y-6">
      {/* Tree Controls Toolbar */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col sm:flex-row items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
          {/* Search in Tree */}
          <div className="relative flex-1 sm:w-64">
            <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-[#98A2B3]" />
            <input
              type="text"
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              placeholder="Tìm từ khóa trong cây..."
              className="h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white pl-8 pr-3 text-xs text-[#172B4D] placeholder:text-[#98A2B3] outline-none focus:border-[#2583E9]"
            />
          </div>

          {/* Status Filter */}
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value as any)}
            className="h-9 rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
          >
            <option value="all">Tất cả từ khóa</option>
            <option value="has_article">Đã có bài viết</option>
            <option value="no_article">Chưa có bài viết</option>
          </select>
        </div>

        <div className="flex items-center gap-2">
          <Button size="sm" variant="outline" onClick={expandAll}>
            Mở rộng tất cả
          </Button>
          <Button size="sm" variant="outline" onClick={collapseAll}>
            Thu gọn
          </Button>
        </div>
      </div>

      {/* Interactive Visual Silo Tree Container */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        {/* ROOT NODE: CHIẾN DỊCH */}
        <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 p-5 rounded-[14px] bg-[#172B4D] text-white">
          <div className="flex items-center gap-3.5">
            <div className="flex h-11 w-11 items-center justify-center rounded-[10px] bg-white/10 text-[#3895E8]">
              <FolderTree className="h-5 w-5" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <span className="text-[10px] font-semibold uppercase tracking-wider text-white/70">
                  Gốc Cây Silo (Campaign Root)
                </span>
                <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-medium bg-white/15 text-white">
                  {campaign.status || 'Đang chạy'}
                </span>
              </div>
              <h2 className="text-lg font-semibold tracking-tight text-white mt-0.5">
                {campaign.name}
              </h2>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div className="rounded-[9px] bg-white/10 px-3 py-1.5 text-xs">
              <span className="text-white/70">Tổng Cụm Silo: </span>
              <strong className="text-white">{groupedData.clustered.length} cụm</strong>
            </div>
            <div className="rounded-[9px] bg-white/10 px-3 py-1.5 text-xs">
              <span className="text-white/70">Từ khóa hiển thị: </span>
              <strong className="text-white">{totalFilteredKeywords} bài</strong>
            </div>
            {campaign.settings?.cadence && (
              <div className="rounded-[9px] bg-[#16A36A]/20 border border-[#16A36A]/40 px-3 py-1.5 text-xs text-[#A7F3D0]">
                <span className="font-semibold">{campaign.settings.cadence.articles_per_day} bài/ngày</span>
              </div>
            )}
          </div>
        </div>

        {/* TREE CONNECTOR FROM ROOT */}
        <div className="ml-8 w-0.5 h-6 bg-[#E8EDF3]" />

        {/* BRANCH NODES: CÁC CỤM CHỦ ĐỀ (TOPIC CLUSTERS) */}
        <div className="space-y-6 ml-4 sm:ml-8 border-l-2 border-dashed border-[#E8EDF3] pl-4 sm:pl-6">
          {groupedData.clustered.length === 0 && groupedData.unclustered.length === 0 ? (
            <div className="py-8 text-center text-sm text-[#98A2B3]">
              Không tìm thấy từ khóa nào phù hợp với bộ lọc tìm kiếm.
            </div>
          ) : (
            groupedData.clustered.map((group) => {
              const cluster = group.cluster;
              const isExpanded = expandedClusterIds.includes(cluster.id);
              const totalInCluster = (group.pillarKeyword ? 1 : 0) + group.supportingKeywords.length;
              const completedInCluster = [
                group.pillarKeyword,
                ...group.supportingKeywords,
              ].filter((k) => k && (k.article_id || k.article?.id || k.status === 'completed')).length;

              const percent = totalInCluster > 0 ? Math.round((completedInCluster / totalInCluster) * 100) : 0;

              return (
                <div key={cluster.id} className="relative space-y-4">
                  {/* Branch Horizontal Connector Line */}
                  <div className="absolute -left-4 sm:-left-6 top-6 w-4 sm:w-6 h-0.5 bg-[#E8EDF3]" />

                  {/* CLUSTER HEADER NODE */}
                  <div className="rounded-[14px] border border-[#E8EDF3] bg-[#F8FAFC] p-4 transition-colors hover:border-[#D5E0EC]">
                    <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                      <div
                        className="flex items-center gap-3 cursor-pointer select-none"
                        onClick={() => toggleExpand(cluster.id)}
                      >
                        <button
                          type="button"
                          className="flex h-7 w-7 items-center justify-center rounded-[8px] bg-white border border-[#E8EDF3] text-[#667085] hover:bg-[#F1F5F9]"
                        >
                          {isExpanded ? (
                            <ChevronDown className="h-4 w-4" />
                          ) : (
                            <ChevronRight className="h-4 w-4" />
                          )}
                        </button>

                        <div className="p-2 rounded-[9px] bg-[#EAF3FF] text-[#2583E9]">
                          <Network className="h-4 w-4" />
                        </div>

                        <div>
                          <div className="flex items-center gap-2">
                            <span className="text-[10px] font-semibold uppercase tracking-wider text-[#2583E9]">
                              Cụm Silo
                            </span>
                            <span className="text-xs text-[#98A2B3] font-medium">
                              ({totalInCluster} bài viết)
                            </span>
                          </div>
                          <h3 className="text-base font-semibold text-[#172B4D] mt-0.5">
                            {cluster.name}
                          </h3>
                        </div>
                      </div>

                      <div className="flex flex-wrap items-center gap-2">
                        {/* Progress Badge */}
                        <div className="flex items-center gap-2 bg-white px-3 py-1.5 rounded-[9px] border border-[#E8EDF3] text-xs">
                          <span className="text-[#667085] font-medium">Tiến độ bài:</span>
                          <span className="font-semibold text-[#172B4D]">{completedInCluster}/{totalInCluster}</span>
                          <div className="w-12 bg-[#F1F5F9] rounded-full h-1.5 overflow-hidden">
                            <div className="bg-[#16A36A] h-1.5 rounded-full" style={{ width: `${percent}%` }} />
                          </div>
                          <span className="text-[10px] font-semibold text-[#16A36A]">{percent}%</span>
                        </div>

                        {onSendToBulk && (
                          <Button
                            size="sm"
                            variant="secondary"
                            onClick={() => {
                              const kwList = [
                                group.pillarKeyword?.keyword,
                                ...group.supportingKeywords.map((k) => k.keyword),
                              ].filter(Boolean) as string[];
                              onSendToBulk(kwList);
                            }}
                          >
                            <Sparkles className="w-3.5 h-3.5 mr-1" />
                            Sản xuất cụm này
                          </Button>
                        )}
                      </div>
                    </div>
                  </div>

                  {/* EXPANDED SILO TREE LEAVES */}
                  {isExpanded && (
                    <div className="ml-6 sm:ml-10 space-y-3.5 border-l-2 border-[#E8EDF3] pl-4 sm:pl-6 pt-1">
                      {/* 1. PILLAR ARTICLE (BÀI TRỤ CỘT) */}
                      {group.pillarKeyword && (
                        <div className="relative">
                          {/* Sub branch line */}
                          <div className="absolute -left-4 sm:-left-6 top-7 w-4 sm:w-6 h-0.5 bg-[#2583E9]/50" />

                          <div className="relative rounded-[14px] border-2 border-[#2583E9]/35 bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
                            <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                              <div className="flex items-start gap-3.5">
                                <div className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-[#FEF6E7] text-[#E9A23B]">
                                  <Crown className="h-5 w-5" />
                                </div>

                                <div>
                                  <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-[#FEF6E7] text-[#E9A23B] border border-[#FDE68A]">
                                      <Crown className="w-3 h-3" />
                                      Tier 1: Bài viết Trụ cột (Pillar Content)
                                    </span>
                                    {group.pillarKeyword.search_intent && INTENT_BADGES[group.pillarKeyword.search_intent] && (
                                      <span className={cn('px-2.5 py-0.5 rounded-full text-[10px] font-medium', INTENT_BADGES[group.pillarKeyword.search_intent].bg, INTENT_BADGES[group.pillarKeyword.search_intent].text)}>
                                        {INTENT_BADGES[group.pillarKeyword.search_intent].label}
                                      </span>
                                    )}
                                  </div>

                                  <h4 className="text-base font-semibold text-[#172B4D] mt-1">
                                    {group.pillarKeyword.keyword}
                                  </h4>

                                  <div className="flex flex-wrap items-center gap-3 mt-1.5 text-xs text-[#667085]">
                                    {group.pillarKeyword.search_volume ? (
                                      <span className="flex items-center gap-1 font-medium">
                                        <TrendingUp className="w-3.5 h-3.5 text-[#2583E9]" />
                                        {group.pillarKeyword.search_volume.toLocaleString()} vol
                                      </span>
                                    ) : null}
                                    {group.pillarKeyword.difficulty ? (
                                      <span className="flex items-center gap-1 font-medium">
                                        <BarChart3 className="w-3.5 h-3.5 text-[#E9A23B]" />
                                        KD: {group.pillarKeyword.difficulty}
                                      </span>
                                    ) : null}
                                    {group.pillarKeyword.scheduled_at && (
                                      <span className="flex items-center gap-1 text-[#16A36A] bg-[#ECFDF5] px-2.5 py-0.5 rounded-full font-medium text-[11px]">
                                        <Calendar className="w-3 h-3" />
                                        Lịch đăng: {new Date(group.pillarKeyword.scheduled_at).toLocaleDateString('vi-VN')}
                                      </span>
                                    )}
                                  </div>
                                </div>
                              </div>

                              {/* Action Buttons for Pillar Article */}
                              <div className="flex items-center gap-2 shrink-0">
                                {(group.pillarKeyword.article_id || group.pillarKeyword.article?.id) ? (
                                  <>
                                    <Link
                                      href={`/articles/${group.pillarKeyword.article?.id || group.pillarKeyword.article_id}`}
                                      className="inline-flex items-center gap-1 rounded-[9px] border border-[#A7F3D0] bg-[#ECFDF5] px-3 py-1.5 text-xs font-medium text-[#16A36A] transition-colors hover:bg-[#D1FAE5]"
                                    >
                                      <FileText className="h-3.5 w-3.5" />
                                      <span>Xem bài viết</span>
                                      <ArrowUpRight className="h-3 w-3 ml-0.5" />
                                    </Link>
                                    {onGenerateArticle && (
                                      <button
                                        type="button"
                                        onClick={() => onGenerateArticle(group.pillarKeyword!.id)}
                                        disabled={isGeneratingArticle}
                                        className="inline-flex items-center gap-1 rounded-[9px] border border-[#FDE68A] bg-[#FEF6E7] px-2.5 py-1.5 text-xs font-medium text-[#E9A23B] transition-colors hover:bg-[#FDE68A]/60 disabled:opacity-50"
                                        title="Khởi chạy lại quy trình viết bài mới cho từ khóa này"
                                      >
                                        <RotateCcw className="h-3 w-3" />
                                        <span>Viết lại</span>
                                      </button>
                                    )}
                                  </>
                                ) : onGenerateArticle ? (
                                  <Button
                                    size="sm"
                                    onClick={() => onGenerateArticle(group.pillarKeyword!.id)}
                                    disabled={isGeneratingArticle}
                                  >
                                    <Sparkles className="w-3.5 h-3.5 mr-1" />
                                    Tạo bài Trụ cột
                                  </Button>
                                ) : null}
                              </div>
                            </div>
                          </div>
                        </div>
                      )}

                      {/* SILO LINK FLOW CONNECTOR */}
                      <div className="flex flex-col items-center my-3 relative">
                        <div className="w-0.5 h-4 bg-[#2583E9]/30" />
                        <div className="px-3 py-0.5 rounded-full bg-[#EAF3FF] border border-[#2583E9]/20 text-[#2583E9] text-[10px] font-semibold flex items-center gap-1.5 uppercase tracking-wider">
                          <Link2 className="w-2.5 h-2.5" />
                          <span>Dòng Chảy Sức Mạnh SEO (Internal Link ➔ Pillar)</span>
                        </div>
                        <div className="w-0.5 h-4 bg-[#E8EDF3]" />
                      </div>

                      {/* 2. SUPPORTING ARTICLES (CÁC BÀI VỆ TINH) */}
                      {group.supportingKeywords.map((subKw) => {
                        const hasArticle = Boolean(subKw.article_id || subKw.article?.id);

                        return (
                          <div key={subKw.id} className="relative">
                            {/* Branch line */}
                            <div className="absolute -left-4 sm:-left-6 top-5 w-4 sm:w-6 h-0.5 bg-[#E8EDF3]" />

                            <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-3.5 transition-colors hover:bg-[#F8FAFC]">
                              <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                                <div>
                                  <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="text-[10px] font-semibold text-[#667085] uppercase tracking-wider">
                                      Vệ tinh
                                    </span>
                                    {subKw.search_intent && INTENT_BADGES[subKw.search_intent] && (
                                      <span className={cn('px-2 py-0.5 rounded-full text-[10px] font-medium', INTENT_BADGES[subKw.search_intent].bg, INTENT_BADGES[subKw.search_intent].text)}>
                                        {INTENT_BADGES[subKw.search_intent].label}
                                      </span>
                                    )}
                                    {/* Silo Link indication */}
                                    <span className="inline-flex items-center gap-1 text-[10px] font-medium text-[#2583E9] bg-[#EAF3FF] px-2 py-0.5 rounded-full">
                                      <Link2 className="w-2.5 h-2.5" />
                                      Internal link ➔ {group.pillarKeyword?.keyword || cluster.name}
                                    </span>
                                  </div>

                                  <h5 className="text-xs font-semibold text-[#172B4D] mt-1">
                                    {subKw.keyword}
                                  </h5>

                                  <div className="flex flex-wrap items-center gap-3 mt-1 text-[11px] text-[#98A2B3]">
                                    {subKw.search_volume ? (
                                      <span>{subKw.search_volume.toLocaleString()} vol</span>
                                    ) : null}
                                    {subKw.difficulty ? (
                                      <span>KD: {subKw.difficulty}</span>
                                    ) : null}
                                    {subKw.scheduled_at && (
                                      <span className="text-[#16A36A] bg-[#ECFDF5] px-2 py-0.5 rounded-full font-medium">
                                        Lịch đăng: {new Date(subKw.scheduled_at).toLocaleDateString('vi-VN')}
                                      </span>
                                    )}
                                  </div>
                                </div>

                                {/* Actions for Sub Keyword */}
                                <div className="flex items-center gap-2 shrink-0">
                                  {hasArticle ? (
                                    <>
                                      <Link
                                        href={`/articles/${subKw.article?.id || subKw.article_id}`}
                                        className="inline-flex items-center gap-1 rounded-[9px] border border-[#A7F3D0] bg-[#ECFDF5] px-2.5 py-1 text-xs font-medium text-[#16A36A] transition-colors hover:bg-[#D1FAE5]"
                                      >
                                        <FileText className="h-3 w-3" />
                                        <span>Xem bài</span>
                                      </Link>
                                      {onGenerateArticle && (
                                        <button
                                          type="button"
                                          onClick={() => onGenerateArticle(subKw.id)}
                                          disabled={isGeneratingArticle}
                                          className="inline-flex items-center gap-1 rounded-[9px] border border-[#E8EDF3] bg-white px-2 py-1 text-xs font-medium text-[#667085] transition-colors hover:bg-[#F8FAFC] disabled:opacity-50"
                                          title="Viết lại bài này"
                                        >
                                          <RotateCcw className="h-3 w-3" />
                                        </button>
                                      )}
                                    </>
                                  ) : onGenerateArticle ? (
                                    <button
                                      type="button"
                                      onClick={() => onGenerateArticle(subKw.id)}
                                      disabled={isGeneratingArticle}
                                      className="inline-flex items-center gap-1 rounded-[9px] bg-[#EAF3FF] hover:bg-[#2583E9] hover:text-white px-2.5 py-1 text-xs font-medium text-[#2583E9] transition-colors disabled:opacity-50"
                                    >
                                      <Sparkles className="h-3 w-3" />
                                      <span>Tạo bài</span>
                                    </button>
                                  ) : null}
                                </div>
                              </div>
                            </div>
                          </div>
                        );
                      })}

                      {group.supportingKeywords.length === 0 && (
                        <p className="text-xs text-[#98A2B3] italic py-1 pl-2">
                          Chưa có bài viết vệ tinh nào trong cụm này.
                        </p>
                      )}
                    </div>
                  )}
                </div>
              );
            })
          )}

          {/* UNCLUSTERED KEYWORDS SECTION */}
          {groupedData.unclustered.length > 0 && (
            <div className="relative pt-4">
              <div className="absolute -left-4 sm:-left-6 top-9 w-4 sm:w-6 h-0.5 bg-[#E8EDF3]" />

              <div className="rounded-[14px] border border-dashed border-[#D5E0EC] bg-[#F8FAFC] p-4">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2.5">
                    <div className="p-2 rounded-[9px] bg-white border border-[#E8EDF3] text-[#667085]">
                      <FolderTree className="w-4 h-4" />
                    </div>
                    <div>
                      <h4 className="text-sm font-semibold text-[#172B4D]">
                        Từ khóa chưa phân Cụm Silo ({groupedData.unclustered.length} từ)
                      </h4>
                      <p className="text-xs text-[#667085]">
                        Các từ khóa tự do trong chiến dịch, có thể gán vào cụm Silo để tối ưu Topical Authority.
                      </p>
                    </div>
                  </div>
                </div>

                <div className="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                  {groupedData.unclustered.map((kw) => (
                    <div
                      key={kw.id}
                      className="flex items-center justify-between p-2.5 rounded-[10px] border border-[#E8EDF3] bg-white text-xs"
                    >
                      <div className="truncate max-w-[180px]">
                        <span className="font-medium text-[#172B4D]">{kw.keyword}</span>
                      </div>
                      {Boolean(kw.article_id || kw.article?.id) ? (
                        <Link
                          href={`/articles/${kw.article?.id || kw.article_id}`}
                          className="text-[#16A36A] font-medium text-[11px] hover:underline"
                        >
                          Xem bài
                        </Link>
                      ) : onGenerateArticle ? (
                        <button
                          type="button"
                          onClick={() => onGenerateArticle(kw.id)}
                          className="text-[#2583E9] font-medium text-[11px] hover:underline"
                        >
                          Tạo bài
                        </button>
                      ) : null}
                    </div>
                  ))}
                </div>
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
