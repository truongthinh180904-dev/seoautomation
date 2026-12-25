"use client";

import React, { useState, useMemo } from 'react';
import Link from 'next/link';
import {
  Crown,
  Network,
  Sparkles,
  RotateCcw,
  FileText,
  Calendar,
  Search,
  CheckCircle2,
  Clock,
  Layers,
  ArrowUpRight,
  TrendingUp,
  BarChart3,
  Link2,
  ArrowDown,
  ArrowRight,
  Filter,
  Maximize2,
  ChevronDown,
  ChevronRight,
  Zap,
  ShieldCheck,
  Send,
  CalendarClock,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { TopicClusterItem } from '@/hooks/useTopicClusters';

interface SiloTreeDiagramProps {
  clusters: TopicClusterItem[];
  onGenerateArticle?: (keywordId: number) => void;
  onSendToBulk?: (cluster: TopicClusterItem) => void;
  onScheduleCluster?: (cluster: TopicClusterItem) => void;
  isGeneratingArticle?: boolean;
}

const INTENT_BADGES: Record<string, { label: string; bg: string; text: string; border: string }> = {
  informational: { label: 'Thông tin', bg: 'bg-[#EAF3FF]', text: 'text-[#2583E9]', border: 'border-[#2583E9]/20' },
  commercial: { label: 'Thương mại', bg: 'bg-[#F1F5F9]', text: 'text-[#172B4D]', border: 'border-[#E8EDF3]' },
  transactional: { label: 'Giao dịch', bg: 'bg-[#ECFDF5]', text: 'text-[#16A36A]', border: 'border-[#A7F3D0]' },
  navigational: { label: 'Điều hướng', bg: 'bg-[#FEF6E7]', text: 'text-[#E9A23B]', border: 'border-[#FDE68A]' },
};

export default function SiloTreeDiagram({
  clusters,
  onGenerateArticle,
  onSendToBulk,
  onScheduleCluster,
  isGeneratingArticle = false,
}: SiloTreeDiagramProps) {
  const [selectedClusterId, setSelectedClusterId] = useState<number | 'all'>('all');
  const [searchTerm, setSearchTerm] = useState('');
  const [intentFilter, setIntentFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<'all' | 'completed' | 'pending'>('all');
  const [expandedClusterIds, setExpandedClusterIds] = useState<number[]>(() =>
    clusters.map((c) => c.id)
  );

  // Filter clusters based on active cluster selection and search
  const displayedClusters = useMemo(() => {
    return clusters.filter((c) => {
      if (selectedClusterId !== 'all' && c.id !== selectedClusterId) {
        return false;
      }
      if (searchTerm) {
        const matchCluster = c.name.toLowerCase().includes(searchTerm.toLowerCase());
        const matchKeywords = (c.keywords || []).some((k) =>
          k.keyword.toLowerCase().includes(searchTerm.toLowerCase())
        );
        const matchPillar = c.pillar_keyword?.keyword.toLowerCase().includes(searchTerm.toLowerCase());
        if (!matchCluster && !matchKeywords && !matchPillar) {
          return false;
        }
      }
      return true;
    });
  }, [clusters, selectedClusterId, searchTerm]);

  const toggleClusterExpand = (id: number) => {
    setExpandedClusterIds((prev) =>
      prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]
    );
  };

  const expandAll = () => setExpandedClusterIds(clusters.map((c) => c.id));
  const collapseAll = () => setExpandedClusterIds([]);

  return (
    <div className="space-y-6">
      {/* Top Interactive Toolbar */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
          {/* Left: Cluster Picker & Search */}
          <div className="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
            {/* Cluster Selector Dropdown */}
            <div className="flex items-center gap-2">
              <Network className="w-4 h-4 text-[#2583E9] shrink-0" />
              <select
                value={selectedClusterId}
                onChange={(e) =>
                  setSelectedClusterId(e.target.value === 'all' ? 'all' : Number(e.target.value))
                }
                className="h-9 max-w-[220px] sm:max-w-[280px] truncate rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
              >
                <option value="all">Tất cả Cụm Silo ({clusters.length} cụm)</option>
                {clusters.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name} ({c.keywords?.length || 0} bài)
                  </option>
                ))}
              </select>
            </div>

            {/* Keyword Search in Diagram */}
            <div className="relative w-full sm:w-56">
              <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-[#98A2B3]" />
              <input
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Tìm từ khóa trong cây Silo..."
                className="h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white pl-8 pr-3 text-xs text-[#172B4D] placeholder:text-[#98A2B3] outline-none focus:border-[#2583E9]"
              />
            </div>

            {/* Intent Filter */}
            <select
              value={intentFilter}
              onChange={(e) => setIntentFilter(e.target.value)}
              className="h-9 rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
            >
              <option value="all">Tất cả Intent</option>
              <option value="informational">Thông tin (Informational)</option>
              <option value="commercial">Thương mại (Commercial)</option>
              <option value="transactional">Giao dịch (Transactional)</option>
            </select>
          </div>

          {/* Right: Expand/Collapse & Silo Summary Badges */}
          <div className="flex flex-wrap items-center gap-2">
            <Button size="sm" variant="outline" onClick={expandAll}>
              Mở rộng
            </Button>
            <Button size="sm" variant="outline" onClick={collapseAll}>
              Thu gọn
            </Button>
          </div>
        </div>
      </div>

      {/* Mindmap / Tree Canvas */}
      <div className="space-y-6">
        {displayedClusters.length === 0 ? (
          <div className="rounded-[14px] border border-dashed border-[#D5E0EC] bg-white p-14 text-center">
            <Network className="mx-auto h-8 w-8 text-[#98A2B3]" />
            <h4 className="mt-3 text-sm font-semibold text-[#172B4D]">Không tìm thấy cụm Silo nào</h4>
            <p className="mt-1 text-xs text-[#667085]">Vui lòng điều chỉnh lại bộ lọc tìm kiếm.</p>
          </div>
        ) : (
          displayedClusters.map((cluster) => {
            const isExpanded = expandedClusterIds.includes(cluster.id);
            const pillarKw = cluster.pillar_keyword;
            const subKeywords = (cluster.keywords || []).filter((sk) => {
              if (intentFilter !== 'all' && sk.search_intent !== intentFilter) return false;
              if (statusFilter === 'completed' && sk.status !== 'completed') return false;
              if (statusFilter === 'pending' && sk.status === 'completed') return false;
              if (searchTerm && !sk.keyword.toLowerCase().includes(searchTerm.toLowerCase())) return false;
              return true;
            });

            const totalInCluster = (pillarKw ? 1 : 0) + (cluster.keywords?.length || 0);
            const completedCount = [
              pillarKw?.status === 'completed' || cluster.pillar_article ? 1 : 0,
              ...(cluster.keywords || []).map((k) => (k.status === 'completed' ? 1 : 0)),
            ].reduce((a, b) => a + b, 0);

            const progress = totalInCluster > 0 ? Math.round((completedCount / totalInCluster) * 100) : 0;

            return (
              <div
                key={cluster.id}
                className="rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden transition-colors"
              >
                {/* 1. SILO CLUSTER HEADER */}
                <div className="bg-[#F8FAFC] border-b border-[#E8EDF3] p-5 text-[#172B4D]">
                  <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div
                      className="flex items-center gap-3 cursor-pointer select-none"
                      onClick={() => toggleClusterExpand(cluster.id)}
                    >
                      <button
                        type="button"
                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-[9px] bg-white border border-[#E8EDF3] hover:bg-[#F1F5F9] text-[#667085] transition-colors"
                      >
                        {isExpanded ? (
                          <ChevronDown className="h-4 w-4" />
                        ) : (
                          <ChevronRight className="h-4 w-4" />
                        )}
                      </button>

                      <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
                        <Network className="h-5 w-5" />
                      </div>

                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="text-[10px] font-semibold uppercase tracking-wider text-[#2583E9]">
                            Cụm Chủ Đề Silo #{cluster.id}
                          </span>
                          <span className="inline-flex items-center gap-1 rounded-full bg-[#ECFDF5] px-2.5 py-0.5 text-[10px] font-medium text-[#16A36A]">
                            <ShieldCheck className="w-3 h-3" />
                            Topical Authority Silo
                          </span>
                        </div>
                        <h3 className="text-lg font-semibold tracking-tight text-[#172B4D] mt-0.5">
                          {cluster.name}
                        </h3>
                      </div>
                    </div>

                    {/* Cluster Quick Metrics & Action Buttons */}
                    <div className="flex flex-wrap items-center gap-2">
                      <div className="rounded-[9px] bg-white border border-[#E8EDF3] px-3 py-1.5 text-xs">
                        <span className="text-[#667085]">Search Volume: </span>
                        <strong className="text-[#172B4D]">{cluster.total_search_volume.toLocaleString()} vol</strong>
                      </div>

                      <div className="rounded-[9px] bg-white border border-[#E8EDF3] px-3 py-1.5 text-xs">
                        <span className="text-[#667085]">Độ khó TB: </span>
                        <strong className="text-[#172B4D]">{cluster.avg_difficulty}/100</strong>
                      </div>

                      <div className="rounded-[9px] bg-white border border-[#E8EDF3] px-3 py-1.5 text-xs flex items-center gap-1.5">
                        <span className="text-[#667085]">Hoàn thành: </span>
                        <strong className="text-[#16A36A]">{completedCount}/{totalInCluster} ({progress}%)</strong>
                      </div>

                      {onScheduleCluster && (
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => onScheduleCluster(cluster)}
                        >
                          <CalendarClock className="w-3.5 h-3.5 mr-1 text-[#16A36A]" />
                          Lập lịch Silo
                        </Button>
                      )}

                      {onSendToBulk && (
                        <Button
                          size="sm"
                          onClick={() => onSendToBulk(cluster)}
                        >
                          <Sparkles className="w-3.5 h-3.5 mr-1" />
                          Sản xuất Silo này
                        </Button>
                      )}
                    </div>
                  </div>
                </div>

                {/* 2. SILO TREE VISUAL CANVAS */}
                {isExpanded && (
                  <div className="p-6 sm:p-8 bg-[#F8FAFC]/60 relative">
                    <div className="max-w-5xl mx-auto flex flex-col items-center">
                      
                      {/* LEVEL 1: PILLAR CONTENT NODE */}
                      <div className="w-full max-w-xl relative">
                        <div className="rounded-[14px] border-2 border-[#2583E9]/40 bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
                          <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3.5">
                              {/* Pillar Crown Badge */}
                              <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-[10px] bg-[#FEF6E7] text-[#E9A23B]">
                                <Crown className="h-5 w-5" />
                              </div>

                              <div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                  <span className="inline-flex items-center gap-1 rounded-full bg-[#FEF6E7] border border-[#FDE68A] px-2.5 py-0.5 text-[10px] font-semibold text-[#E9A23B] uppercase tracking-wider">
                                    <Crown className="w-3 h-3" />
                                    Tier 1: Bài viết Trụ Cột (Pillar Page)
                                  </span>
                                  {pillarKw?.search_intent && INTENT_BADGES[pillarKw.search_intent] && (
                                    <span
                                      className={cn(
                                        'rounded-full px-2.5 py-0.5 text-[10px] font-medium border',
                                        INTENT_BADGES[pillarKw.search_intent].bg,
                                        INTENT_BADGES[pillarKw.search_intent].text,
                                        INTENT_BADGES[pillarKw.search_intent].border
                                      )}
                                    >
                                      {INTENT_BADGES[pillarKw.search_intent].label}
                                    </span>
                                  )}
                                </div>

                                <h4 className="text-base sm:text-lg font-semibold text-[#172B4D] mt-1">
                                  {pillarKw?.keyword || cluster.name}
                                </h4>

                                <div className="flex flex-wrap items-center gap-3 mt-1.5 text-xs text-[#667085]">
                                  <span className="flex items-center gap-1 font-medium">
                                    <TrendingUp className="w-3.5 h-3.5 text-[#2583E9]" />
                                    {(pillarKw?.search_volume || cluster.total_search_volume).toLocaleString()} Lượt tìm/tháng
                                  </span>
                                  <span>•</span>
                                  <span className="flex items-center gap-1 font-medium">
                                    <BarChart3 className="w-3.5 h-3.5 text-[#E9A23B]" />
                                    KD: {pillarKw?.difficulty ?? cluster.avg_difficulty}/100
                                  </span>
                                  {pillarKw?.scheduled_at && (
                                    <span className="inline-flex items-center gap-1 text-[#16A36A] bg-[#ECFDF5] px-2.5 py-0.5 rounded-full font-medium text-[11px]">
                                      <Calendar className="w-3 h-3" />
                                      Đăng: {new Date(pillarKw.scheduled_at).toLocaleDateString('vi-VN')}
                                    </span>
                                  )}
                                </div>
                              </div>
                            </div>

                            {/* Actions for Pillar Page */}
                            <div className="flex items-center gap-2 shrink-0 self-end sm:self-center">
                              {cluster.pillar_article ? (
                                <>
                                  <Link
                                    href={`/articles/${cluster.pillar_article.id}`}
                                    className="inline-flex items-center gap-1.5 rounded-[9px] bg-[#ECFDF5] border border-[#A7F3D0] px-3 py-2 text-xs font-medium text-[#16A36A] hover:bg-[#D1FAE5] transition-colors"
                                  >
                                    <FileText className="h-3.5 w-3.5" />
                                    <span>Xem bài Trụ cột</span>
                                    <ArrowUpRight className="h-3 w-3" />
                                  </Link>
                                  {onGenerateArticle && pillarKw && (
                                    <button
                                      type="button"
                                      onClick={() => onGenerateArticle(pillarKw.id)}
                                      disabled={isGeneratingArticle}
                                      className="inline-flex items-center gap-1 rounded-[9px] border border-[#FDE68A] bg-[#FEF6E7] px-2.5 py-2 text-xs font-medium text-[#E9A23B] hover:bg-[#FDE68A]/60 disabled:opacity-50 transition-colors"
                                      title="Viết lại bài Trụ cột"
                                    >
                                      <RotateCcw className="h-3.5 w-3.5" />
                                    </button>
                                  )}
                                </>
                              ) : onGenerateArticle && pillarKw ? (
                                <Button
                                  size="sm"
                                  onClick={() => onGenerateArticle(pillarKw.id)}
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

                      {/* SILO LINK FLOW CONNECTOR */}
                      <div className="flex flex-col items-center my-3 relative">
                        <div className="w-0.5 h-8 bg-[#2583E9]/30" />
                        
                        <div className="px-3.5 py-1 rounded-full bg-[#EAF3FF] border border-[#2583E9]/25 text-[#2583E9] text-[10px] font-semibold flex items-center gap-1.5 tracking-wider uppercase z-10">
                          <Link2 className="w-3 h-3" />
                          <span>Dòng Chảy Sức Mạnh SEO (Internal Link Juice ➔ Pillar)</span>
                          <ArrowDown className="w-3 h-3" />
                        </div>

                        <div className="w-0.5 h-6 bg-[#E8EDF3]" />
                      </div>

                      {/* LEVEL 2: SUPPORTING ARTICLES GRID */}
                      <div className="w-full">
                        <div className="flex items-center justify-between mb-3 px-1">
                          <div className="flex items-center gap-2">
                            <span className="text-xs font-semibold uppercase tracking-wider text-[#172B4D]">
                              Tier 2: Bài viết Vệ Tinh (Supporting Cluster Content)
                            </span>
                            <span className="rounded-full bg-[#F1F5F9] px-2.5 py-0.5 text-[10px] font-semibold text-[#667085]">
                              {subKeywords.length} bài
                            </span>
                          </div>
                          <span className="text-[11px] text-[#98A2B3] italic">
                            Tất cả bài viết vệ tinh đều đặt Internal link trỏ về bài Trụ cột
                          </span>
                        </div>

                        {subKeywords.length === 0 ? (
                          <div className="rounded-[12px] border border-dashed border-[#D5E0EC] bg-white p-6 text-center text-xs text-[#98A2B3]">
                            Chưa có bài viết vệ tinh nào phù hợp với bộ lọc trong cụm này.
                          </div>
                        ) : (
                          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
                            {subKeywords.map((subKw, idx) => {
                              const intentInfo = subKw.search_intent ? INTENT_BADGES[subKw.search_intent] : null;
                              const isCompleted = subKw.status === 'completed';

                              return (
                                <div
                                  key={subKw.id}
                                  className={cn(
                                    'rounded-[14px] border bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] transition-colors flex flex-col justify-between group',
                                    isCompleted
                                      ? 'border-[#A7F3D0] hover:border-[#16A36A]'
                                      : 'border-[#E8EDF3] hover:border-[#2583E9]'
                                  )}
                                >
                                  <div>
                                    {/* Top Leaf Badges */}
                                    <div className="flex items-center justify-between gap-1.5">
                                      <div className="flex items-center gap-1.5">
                                        <span className="inline-flex items-center justify-center h-5 px-2 rounded-full bg-[#EAF3FF] text-[#2583E9] text-[10px] font-semibold">
                                          #{idx + 1}
                                        </span>
                                        {intentInfo && (
                                          <span className={cn('px-2 py-0.5 rounded-full text-[10px] font-medium border', intentInfo.bg, intentInfo.text, intentInfo.border)}>
                                            {intentInfo.label}
                                          </span>
                                        )}
                                      </div>

                                      <span
                                        className={cn(
                                          'text-[10px] font-medium px-2.5 py-0.5 rounded-full capitalize',
                                          isCompleted
                                            ? 'bg-[#ECFDF5] text-[#16A36A]'
                                            : subKw.status === 'processing'
                                            ? 'bg-[#EAF3FF] text-[#2583E9] animate-pulse'
                                            : 'bg-[#F1F5F9] text-[#667085]'
                                        )}
                                      >
                                        {isCompleted ? 'Đã có bài' : subKw.status === 'processing' ? 'Đang viết' : 'Chưa viết'}
                                      </span>
                                    </div>

                                    {/* Keyword Title */}
                                    <h5 className="text-sm font-semibold text-[#172B4D] mt-2 line-clamp-2 group-hover:text-[#2583E9] transition-colors">
                                      {subKw.keyword}
                                    </h5>

                                    {/* Internal Link Indicator */}
                                    <div className="mt-2 flex items-center gap-1 text-[10px] font-medium text-[#2583E9] bg-[#EAF3FF]/60 border border-[#2583E9]/15 px-2.5 py-1 rounded-[8px]">
                                      <Link2 className="w-3 h-3 shrink-0" />
                                      <span className="truncate">Trỏ link về: {pillarKw?.keyword || cluster.name}</span>
                                    </div>

                                    {/* Volume & KD Metrics */}
                                    <div className="flex items-center gap-3 mt-2 text-[11px] text-[#667085]">
                                      {subKw.search_volume ? (
                                        <span className="font-medium text-[#172B4D]">
                                          {subKw.search_volume.toLocaleString()} vol
                                        </span>
                                      ) : null}
                                      {subKw.difficulty ? (
                                        <span className="font-medium text-[#172B4D]">
                                          KD: {subKw.difficulty}
                                        </span>
                                      ) : null}
                                      {subKw.scheduled_at && (
                                        <span className="text-[#16A36A] font-medium ml-auto flex items-center gap-0.5">
                                          <Calendar className="w-2.5 h-2.5" />
                                          {new Date(subKw.scheduled_at).toLocaleDateString('vi-VN')}
                                        </span>
                                      )}
                                    </div>
                                  </div>

                                  {/* Bottom Actions */}
                                  <div className="mt-3.5 pt-2.5 border-t border-[#E8EDF3] flex items-center justify-between gap-2">
                                    <Link
                                      href={`/keywords/${subKw.id}`}
                                      className="text-xs font-medium text-[#667085] hover:text-[#172B4D] flex items-center gap-1"
                                    >
                                      Chi tiết
                                      <ArrowUpRight className="w-3 h-3" />
                                    </Link>

                                    {onGenerateArticle && (
                                      <button
                                        type="button"
                                        onClick={() => onGenerateArticle(subKw.id)}
                                        disabled={isGeneratingArticle}
                                        className={cn(
                                          'inline-flex items-center gap-1 rounded-[9px] px-2.5 py-1 text-xs font-medium transition-colors disabled:opacity-50',
                                          isCompleted
                                            ? 'bg-[#FEF6E7] hover:bg-[#FDE68A]/60 text-[#E9A23B] border border-[#FDE68A]'
                                            : 'bg-[#2583E9] hover:bg-[#1474D4] text-white'
                                        )}
                                      >
                                        {isCompleted ? (
                                          <>
                                            <RotateCcw className="h-3 w-3" />
                                            <span>Viết lại</span>
                                          </>
                                        ) : (
                                          <>
                                            <Sparkles className="h-3 w-3" />
                                            <span>Tạo bài</span>
                                          </>
                                        )}
                                      </button>
                                    )}
                                  </div>
                                </div>
                              );
                            })}
                          </div>
                        )}
                      </div>

                    </div>
                  </div>
                )}
              </div>
            );
          })
        )}
      </div>
    </div>
  );
}
