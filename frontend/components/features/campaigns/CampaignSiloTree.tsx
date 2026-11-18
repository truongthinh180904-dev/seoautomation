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
  informational: { label: 'Thông tin', bg: 'bg-blue-50', text: 'text-blue-700' },
  commercial: { label: 'Thương mại', bg: 'bg-purple-50', text: 'text-purple-700' },
  transactional: { label: 'Giao dịch', bg: 'bg-emerald-50', text: 'text-emerald-700' },
  navigational: { label: 'Điều hướng', bg: 'bg-amber-50', text: 'text-amber-700' },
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
      <div className="rounded-3xl border border-slate-100 bg-white p-4 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
          {/* Search in Tree */}
          <div className="relative flex-1 sm:w-64">
            <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
            <input
              type="text"
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              placeholder="Tìm từ khóa trong cây..."
              className="h-9 w-full rounded-xl border border-slate-200 bg-slate-50/70 pl-8 pr-3 text-xs outline-none focus:bg-white focus:ring-2 focus:ring-blue-500/20"
            />
          </div>

          {/* Status Filter */}
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value as any)}
            className="h-9 rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-xs font-semibold text-slate-700 outline-none focus:bg-white"
          >
            <option value="all">Tất cả từ khóa</option>
            <option value="has_article">Đã có bài viết</option>
            <option value="no_article">Chưa có bài viết</option>
          </select>
        </div>

        <div className="flex items-center gap-2">
          <Button
            size="sm"
            variant="outline"
            onClick={expandAll}
            className="h-8 rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50"
          >
            Mở rộng tất cả
          </Button>
          <Button
            size="sm"
            variant="outline"
            onClick={collapseAll}
            className="h-8 rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50"
          >
            Thu gọn
          </Button>
        </div>
      </div>

      {/* Interactive Visual Silo Tree Container */}
      <div className="rounded-3xl border border-slate-100 bg-white p-6 shadow-xs">
        {/* ROOT NODE: CHIẾN DỊCH */}
        <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 p-5 rounded-3xl bg-linear-to-r from-blue-900 via-indigo-900 to-slate-900 text-white shadow-md">
          <div className="flex items-center gap-3.5">
            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-white/10 backdrop-blur-md text-blue-300">
              <FolderTree className="h-6 w-6" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <span className="text-[10px] font-bold uppercase tracking-wider text-blue-300">
                  Gốc Cây Silo (Campaign Root)
                </span>
                <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-white/20 text-white">
                  {campaign.status || 'Đang chạy'}
                </span>
              </div>
              <h2 className="text-xl font-bold tracking-tight text-white mt-0.5">
                {campaign.name}
              </h2>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2 sm:gap-3">
            <div className="rounded-xl bg-white/10 px-3 py-1.5 backdrop-blur-md text-xs">
              <span className="text-blue-200">Tổng Cụm Silo: </span>
              <strong className="text-white">{groupedData.clustered.length} cụm</strong>
            </div>
            <div className="rounded-xl bg-white/10 px-3 py-1.5 backdrop-blur-md text-xs">
              <span className="text-blue-200">Từ khóa hiển thị: </span>
              <strong className="text-white">{totalFilteredKeywords} bài</strong>
            </div>
            {campaign.settings?.cadence && (
              <div className="rounded-xl bg-emerald-500/20 border border-emerald-400/30 px-3 py-1.5 backdrop-blur-md text-xs text-emerald-200">
                <span className="font-semibold">{campaign.settings.cadence.articles_per_day} bài/ngày</span>
              </div>
            )}
          </div>
        </div>

        {/* TREE CONNECTOR FROM ROOT */}
        <div className="ml-8 w-0.5 h-6 bg-slate-200" />

        {/* BRANCH NODES: CÁC CỤM CHỦ ĐỀ (TOPIC CLUSTERS) */}
        <div className="space-y-6 ml-4 sm:ml-8 border-l-2 border-dashed border-slate-200 pl-4 sm:pl-6">
          {groupedData.clustered.length === 0 && groupedData.unclustered.length === 0 ? (
            <div className="py-8 text-center text-sm text-slate-400">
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
                  <div className="absolute -left-4 sm:-left-6 top-6 w-4 sm:w-6 h-0.5 bg-slate-200" />

                  {/* CLUSTER HEADER NODE */}
                  <div className="rounded-3xl border border-slate-200/90 bg-slate-50/80 p-4 transition-all duration-200 hover:bg-slate-100/80">
                    <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                      <div
                        className="flex items-center gap-3 cursor-pointer select-none"
                        onClick={() => toggleExpand(cluster.id)}
                      >
                        <button
                          type="button"
                          className="flex h-7 w-7 items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-600 shadow-2xs hover:bg-slate-50"
                        >
                          {isExpanded ? (
                            <ChevronDown className="h-4 w-4" />
                          ) : (
                            <ChevronRight className="h-4 w-4" />
                          )}
                        </button>

                        <div className="p-2 rounded-xl bg-purple-100 text-purple-700">
                          <Network className="h-4 w-4" />
                        </div>

                        <div>
                          <div className="flex items-center gap-2">
                            <span className="text-[10px] font-bold uppercase tracking-wider text-purple-700">
                              Cụm Silo
                            </span>
                            <span className="text-xs text-slate-400 font-medium">
                              ({totalInCluster} bài viết)
                            </span>
                          </div>
                          <h3 className="text-base font-bold text-slate-900 mt-0.5">
                            {cluster.name}
                          </h3>
                        </div>
                      </div>

                      <div className="flex flex-wrap items-center gap-2 sm:gap-3">
                        {/* Progress Badge */}
                        <div className="flex items-center gap-2 bg-white px-3 py-1.5 rounded-xl border border-slate-200 text-xs">
                          <span className="text-slate-500 font-medium">Tiến độ bài:</span>
                          <span className="font-bold text-slate-800">{completedInCluster}/{totalInCluster}</span>
                          <div className="w-12 bg-slate-100 rounded-full h-1.5 overflow-hidden">
                            <div className="bg-emerald-500 h-1.5 rounded-full" style={{ width: `${percent}%` }} />
                          </div>
                          <span className="text-[10px] font-bold text-emerald-600">{percent}%</span>
                        </div>

                        {onSendToBulk && (
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              const kwList = [
                                group.pillarKeyword?.keyword,
                                ...group.supportingKeywords.map((k) => k.keyword),
                              ].filter(Boolean) as string[];
                              onSendToBulk(kwList);
                            }}
                            className="h-8 rounded-xl border-purple-200 text-purple-700 hover:bg-purple-50 text-xs font-semibold"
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
                    <div className="ml-6 sm:ml-10 space-y-3.5 border-l-2 border-slate-200 pl-4 sm:pl-6 pt-1">
                      {/* 1. PILLAR ARTICLE (BÀI TRỤ CỘT) */}
                      {group.pillarKeyword && (
                        <div className="relative">
                          {/* Sub branch line */}
                          <div className="absolute -left-4 sm:-left-6 top-7 w-4 sm:w-6 h-0.5 bg-blue-400" />

                          <div className="relative rounded-3xl border-2 border-blue-400/80 bg-linear-to-b from-white via-blue-50/30 to-blue-50/60 p-5 shadow-md">
                            <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                              <div className="flex items-start gap-3.5">
                                <div className="mt-0.5 flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-linear-to-br from-amber-400 to-amber-600 text-white shadow-md shadow-amber-500/20">
                                  <Crown className="h-6 w-6 drop-shadow-xs" />
                                </div>

                                <div>
                                  <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-300">
                                      <Crown className="w-3 h-3 text-amber-600" />
                                      Tier 1: Bài viết Trụ cột (Pillar Content)
                                    </span>
                                    {group.pillarKeyword.search_intent && INTENT_BADGES[group.pillarKeyword.search_intent] && (
                                      <span className={cn('px-2 py-0.5 rounded-md text-[10px] font-semibold', INTENT_BADGES[group.pillarKeyword.search_intent].bg, INTENT_BADGES[group.pillarKeyword.search_intent].text)}>
                                        {INTENT_BADGES[group.pillarKeyword.search_intent].label}
                                      </span>
                                    )}
                                  </div>

                                  <h4 className="text-base font-bold text-slate-900 mt-1">
                                    {group.pillarKeyword.keyword}
                                  </h4>

                                  <div className="flex flex-wrap items-center gap-3 mt-1.5 text-xs text-slate-500">
                                    {group.pillarKeyword.search_volume ? (
                                      <span className="flex items-center gap-1 font-medium">
                                        <TrendingUp className="w-3.5 h-3.5 text-blue-600" />
                                        {group.pillarKeyword.search_volume.toLocaleString()} vol
                                      </span>
                                    ) : null}
                                    {group.pillarKeyword.difficulty ? (
                                      <span className="flex items-center gap-1 font-medium">
                                        <BarChart3 className="w-3.5 h-3.5 text-amber-600" />
                                        KD: {group.pillarKeyword.difficulty}
                                      </span>
                                    ) : null}
                                    {group.pillarKeyword.scheduled_at && (
                                      <span className="flex items-center gap-1 text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md font-medium text-[11px]">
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
                                      className="inline-flex items-center gap-1 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 transition-colors hover:bg-emerald-100"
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
                                        className="inline-flex items-center gap-1 rounded-xl border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-amber-700 transition-colors hover:bg-amber-100 disabled:opacity-50"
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
                                    className="h-8 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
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
                        <div className="w-0.5 h-5 bg-linear-to-b from-blue-500 to-indigo-500" />
                        <div className="px-3 py-0.5 rounded-full bg-linear-to-r from-blue-600 to-purple-600 text-white text-[9px] font-bold shadow-xs flex items-center gap-1.5 uppercase tracking-wider">
                          <Link2 className="w-2.5 h-2.5" />
                          <span>Dòng Chảy Sức Mạnh SEO (Internal Link ➔ Pillar)</span>
                        </div>
                        <div className="w-0.5 h-5 bg-linear-to-b from-purple-500 to-slate-200" />
                      </div>

                      {/* 2. SUPPORTING ARTICLES (CÁC BÀI VỆ TINH) */}
                      {group.supportingKeywords.map((subKw) => {
                        const hasArticle = Boolean(subKw.article_id || subKw.article?.id);

                        return (
                          <div key={subKw.id} className="relative">
                            {/* Branch line */}
                            <div className="absolute -left-4 sm:-left-6 top-5 w-4 sm:w-6 h-0.5 bg-slate-200" />

                            <div className="rounded-2xl border border-slate-100 bg-white p-3.5 shadow-2xs transition-all hover:bg-slate-50/70">
                              <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                                <div>
                                  <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">
                                      Vệ tinh
                                    </span>
                                    {subKw.search_intent && INTENT_BADGES[subKw.search_intent] && (
                                      <span className={cn('px-2 py-0.5 rounded-md text-[10px] font-semibold', INTENT_BADGES[subKw.search_intent].bg, INTENT_BADGES[subKw.search_intent].text)}>
                                        {INTENT_BADGES[subKw.search_intent].label}
                                      </span>
                                    )}
                                    {/* Silo Link indication */}
                                    <span className="inline-flex items-center gap-1 text-[10px] font-medium text-blue-600 bg-blue-50 px-2 py-0.2 rounded">
                                      <Link2 className="w-2.5 h-2.5" />
                                      Internal link ➔ {group.pillarKeyword?.keyword || cluster.name}
                                    </span>
                                  </div>

                                  <h5 className="text-xs font-bold text-slate-800 mt-1">
                                    {subKw.keyword}
                                  </h5>

                                  <div className="flex flex-wrap items-center gap-3 mt-1 text-[11px] text-slate-400">
                                    {subKw.search_volume ? (
                                      <span>{subKw.search_volume.toLocaleString()} vol</span>
                                    ) : null}
                                    {subKw.difficulty ? (
                                      <span>KD: {subKw.difficulty}</span>
                                    ) : null}
                                    {subKw.scheduled_at && (
                                      <span className="text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded font-medium">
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
                                        className="inline-flex items-center gap-1 rounded-xl border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 transition-colors hover:bg-emerald-100"
                                      >
                                        <FileText className="h-3 w-3" />
                                        <span>Xem bài</span>
                                      </Link>
                                      {onGenerateArticle && (
                                        <button
                                          type="button"
                                          onClick={() => onGenerateArticle(subKw.id)}
                                          disabled={isGeneratingArticle}
                                          className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2 py-1 text-xs font-semibold text-slate-600 transition-colors hover:bg-slate-50 disabled:opacity-50"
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
                                      className="inline-flex items-center gap-1 rounded-xl bg-slate-100 hover:bg-blue-600 hover:text-white px-2.5 py-1 text-xs font-semibold text-slate-700 transition-all disabled:opacity-50"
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
                        <p className="text-xs text-slate-400 italic py-1 pl-2">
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
              <div className="absolute -left-4 sm:-left-6 top-9 w-4 sm:w-6 h-0.5 bg-slate-200" />

              <div className="rounded-3xl border border-dashed border-slate-300 bg-slate-50/50 p-4">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2.5">
                    <div className="p-2 rounded-xl bg-slate-200 text-slate-600">
                      <FolderTree className="w-4 h-4" />
                    </div>
                    <div>
                      <h4 className="text-sm font-bold text-slate-800">
                        Từ khóa chưa phân Cụm Silo ({groupedData.unclustered.length} từ)
                      </h4>
                      <p className="text-xs text-slate-400">
                        Các từ khóa tự do trong chiến dịch, có thể gán vào cụm Silo để tối ưu Topical Authority.
                      </p>
                    </div>
                  </div>
                </div>

                <div className="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                  {groupedData.unclustered.map((kw) => (
                    <div
                      key={kw.id}
                      className="flex items-center justify-between p-2.5 rounded-xl border border-slate-200 bg-white text-xs"
                    >
                      <div className="truncate max-w-[180px]">
                        <span className="font-semibold text-slate-800">{kw.keyword}</span>
                      </div>
                      {Boolean(kw.article_id || kw.article?.id) ? (
                        <Link
                          href={`/articles/${kw.article?.id || kw.article_id}`}
                          className="text-emerald-600 font-semibold text-[11px] hover:underline"
                        >
                          Xem bài
                        </Link>
                      ) : onGenerateArticle ? (
                        <button
                          type="button"
                          onClick={() => onGenerateArticle(kw.id)}
                          className="text-blue-600 font-semibold text-[11px] hover:underline"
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
