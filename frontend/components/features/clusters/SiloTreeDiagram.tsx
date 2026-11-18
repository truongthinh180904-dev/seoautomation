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
  informational: { label: 'Thông tin', bg: 'bg-blue-50', text: 'text-blue-700', border: 'border-blue-200' },
  commercial: { label: 'Thương mại', bg: 'bg-purple-50', text: 'text-purple-700', border: 'border-purple-200' },
  transactional: { label: 'Giao dịch', bg: 'bg-emerald-50', text: 'text-emerald-700', border: 'border-emerald-200' },
  navigational: { label: 'Điều hướng', bg: 'bg-amber-50', text: 'text-amber-700', border: 'border-amber-200' },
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
      <div className="rounded-3xl border border-slate-100 bg-white p-4 shadow-xs">
        <div className="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
          {/* Left: Cluster Picker & Search */}
          <div className="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
            {/* Cluster Selector Dropdown */}
            <div className="flex items-center gap-2">
              <Network className="w-4 h-4 text-purple-600 shrink-0" />
              <select
                value={selectedClusterId}
                onChange={(e) =>
                  setSelectedClusterId(e.target.value === 'all' ? 'all' : Number(e.target.value))
                }
                className="h-9 max-w-[220px] sm:max-w-[280px] truncate rounded-xl border border-slate-200 bg-slate-50/80 px-3 text-xs font-semibold text-slate-800 outline-none focus:bg-white"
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
              <Search className="absolute left-3 top-2.5 h-3.5 w-3.5 text-slate-400" />
              <input
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Tìm từ khóa trong cây Silo..."
                className="h-9 w-full rounded-xl border border-slate-200 bg-slate-50/70 pl-8 pr-3 text-xs outline-none focus:bg-white"
              />
            </div>

            {/* Intent Filter */}
            <select
              value={intentFilter}
              onChange={(e) => setIntentFilter(e.target.value)}
              className="h-9 rounded-xl border border-slate-200 bg-slate-50/80 px-3 text-xs font-semibold text-slate-700 outline-none focus:bg-white"
            >
              <option value="all">Tất cả Intent</option>
              <option value="informational">Thông tin (Informational)</option>
              <option value="commercial">Thương mại (Commercial)</option>
              <option value="transactional">Giao dịch (Transactional)</option>
            </select>
          </div>

          {/* Right: Expand/Collapse & Silo Summary Badges */}
          <div className="flex flex-wrap items-center gap-2">
            <Button
              size="sm"
              variant="outline"
              onClick={expandAll}
              className="h-8 rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50"
            >
              Mở rộng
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
      </div>

      {/* Mindmap / Tree Canvas with Dot Grid Background */}
      <div className="space-y-8">
        {displayedClusters.length === 0 ? (
          <div className="rounded-3xl border border-dashed border-slate-200 bg-white p-14 text-center">
            <Network className="mx-auto h-8 w-8 text-slate-400" />
            <h4 className="mt-3 text-sm font-bold text-slate-800">Không tìm thấy cụm Silo nào</h4>
            <p className="mt-1 text-xs text-slate-400">Vui lòng điều chỉnh lại bộ lọc tìm kiếm.</p>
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
                className="rounded-3xl border border-slate-200/90 bg-white shadow-xs overflow-hidden transition-all duration-200"
              >
                {/* 1. SILO CLUSTER HEADER (VÙNG ĐIỀU KHIỂN CỤM) */}
                <div className="bg-linear-to-r from-slate-900 via-indigo-950 to-purple-950 p-5 sm:p-6 text-white">
                  <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div
                      className="flex items-center gap-3.5 cursor-pointer select-none"
                      onClick={() => toggleClusterExpand(cluster.id)}
                    >
                      <button
                        type="button"
                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 text-white backdrop-blur-md transition-colors"
                      >
                        {isExpanded ? (
                          <ChevronDown className="h-4 w-4" />
                        ) : (
                          <ChevronRight className="h-4 w-4" />
                        )}
                      </button>

                      <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-purple-500/20 border border-purple-400/30 text-purple-300 backdrop-blur-md shadow-2xs">
                        <Network className="h-5 w-5" />
                      </div>

                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="text-[10px] font-bold uppercase tracking-wider text-purple-300">
                            Cụm Chủ Đề Silo #{cluster.id}
                          </span>
                          <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 px-2.5 py-0.5 text-[10px] font-semibold text-emerald-200">
                            <ShieldCheck className="w-3 h-3 text-emerald-300" />
                            Topical Authority Silo
                          </span>
                        </div>
                        <h3 className="text-xl font-bold tracking-tight text-white mt-0.5">
                          {cluster.name}
                        </h3>
                      </div>
                    </div>

                    {/* Cluster Quick Metrics & Action Buttons */}
                    <div className="flex flex-wrap items-center gap-2.5 sm:gap-3">
                      <div className="rounded-xl bg-white/10 border border-white/10 px-3 py-1.5 backdrop-blur-md text-xs">
                        <span className="text-slate-300">Search Volume: </span>
                        <strong className="text-white">{cluster.total_search_volume.toLocaleString()} vol</strong>
                      </div>

                      <div className="rounded-xl bg-white/10 border border-white/10 px-3 py-1.5 backdrop-blur-md text-xs">
                        <span className="text-slate-300">Độ khó TB: </span>
                        <strong className="text-white">{cluster.avg_difficulty}/100</strong>
                      </div>

                      <div className="rounded-xl bg-white/10 border border-white/10 px-3 py-1.5 backdrop-blur-md text-xs flex items-center gap-2">
                        <span className="text-slate-300">Hoàn thành: </span>
                        <strong className="text-emerald-300">{completedCount}/{totalInCluster} ({progress}%)</strong>
                      </div>

                      {onScheduleCluster && (
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => onScheduleCluster(cluster)}
                          className="h-8 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-semibold backdrop-blur-md"
                        >
                          <CalendarClock className="w-3.5 h-3.5 mr-1 text-emerald-300" />
                          Lập lịch Silo
                        </Button>
                      )}

                      {onSendToBulk && (
                        <Button
                          size="sm"
                          onClick={() => onSendToBulk(cluster)}
                          className="h-8 rounded-xl bg-purple-600 hover:bg-purple-500 text-white text-xs font-semibold shadow-xs"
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
                  <div className="p-6 sm:p-8 bg-slate-50/50 bg-[radial-gradient(#cbd5e1_1px,transparent_1px)] [background-size:20px_20px] relative">
                    <div className="max-w-5xl mx-auto flex flex-col items-center">
                      
                      {/* LEVEL 1: PILLAR CONTENT NODE (TRANG TRỤ CỘT TRUNG TÂM) */}
                      <div className="w-full max-w-xl relative group">
                        {/* Glow effect behind Pillar card */}
                        <div className="absolute -inset-1 rounded-3xl bg-linear-to-r from-blue-600 to-indigo-600 opacity-20 blur-md group-hover:opacity-35 transition duration-300" />

                        <div className="relative rounded-3xl border-2 border-blue-400/80 bg-linear-to-b from-white to-blue-50/50 p-5 sm:p-6 shadow-md">
                          <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3.5">
                              {/* VIP Golden Crown Badge */}
                              <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-linear-to-br from-amber-400 to-amber-600 text-white shadow-md shadow-amber-500/20">
                                <Crown className="h-6 w-6 drop-shadow-xs" />
                              </div>

                              <div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                  <span className="inline-flex items-center gap-1 rounded-md bg-amber-50 border border-amber-300 px-2 py-0.5 text-[10px] font-bold text-amber-800 uppercase tracking-wider">
                                    <Crown className="w-3 h-3 text-amber-600" />
                                    Tier 1: Bài viết Trụ Cột (Pillar Page)
                                  </span>
                                  {pillarKw?.search_intent && INTENT_BADGES[pillarKw.search_intent] && (
                                    <span
                                      className={cn(
                                        'rounded-md px-2 py-0.5 text-[10px] font-semibold border',
                                        INTENT_BADGES[pillarKw.search_intent].bg,
                                        INTENT_BADGES[pillarKw.search_intent].text,
                                        INTENT_BADGES[pillarKw.search_intent].border
                                      )}
                                    >
                                      {INTENT_BADGES[pillarKw.search_intent].label}
                                    </span>
                                  )}
                                </div>

                                <h4 className="text-base sm:text-lg font-bold text-slate-900 mt-1">
                                  {pillarKw?.keyword || cluster.name}
                                </h4>

                                <div className="flex flex-wrap items-center gap-3 mt-1.5 text-xs text-slate-500">
                                  <span className="flex items-center gap-1 font-medium">
                                    <TrendingUp className="w-3.5 h-3.5 text-blue-600" />
                                    {(pillarKw?.search_volume || cluster.total_search_volume).toLocaleString()} Lượt tìm/tháng
                                  </span>
                                  <span>•</span>
                                  <span className="flex items-center gap-1 font-medium">
                                    <BarChart3 className="w-3.5 h-3.5 text-amber-600" />
                                    KD: {pillarKw?.difficulty ?? cluster.avg_difficulty}/100
                                  </span>
                                  {pillarKw?.scheduled_at && (
                                    <span className="inline-flex items-center gap-1 text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md font-medium text-[11px]">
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
                                    className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-emerald-700 transition-colors"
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
                                      className="inline-flex items-center gap-1 rounded-xl border border-amber-200 bg-amber-50 px-2.5 py-2 text-xs font-semibold text-amber-700 hover:bg-amber-100 disabled:opacity-50 transition-colors"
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
                                  className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
                                >
                                  <Sparkles className="w-3.5 h-3.5 mr-1" />
                                  Tạo bài Trụ cột
                                </Button>
                              ) : null}
                            </div>
                          </div>
                        </div>
                      </div>

                      {/* SILO LINK FLOW CONNECTOR (DÒNG CHẢY LIÊN KẾT NỘI BỘ VỀ TRỤ CỘT) */}
                      <div className="flex flex-col items-center my-3 relative">
                        {/* Connecting Line */}
                        <div className="w-0.5 h-10 bg-linear-to-b from-blue-500 to-indigo-500" />
                        
                        {/* Link Juice Badge */}
                        <div className="px-3 py-1 rounded-full bg-linear-to-r from-blue-600 to-purple-600 text-white text-[10px] font-bold shadow-xs flex items-center gap-1.5 tracking-wider uppercase z-10">
                          <Link2 className="w-3 h-3" />
                          <span>Dòng Chảy Sức Mạnh SEO (Internal Link Juice ➔ Pillar)</span>
                          <ArrowDown className="w-3 h-3 animate-bounce" />
                        </div>

                        <div className="w-0.5 h-8 bg-linear-to-b from-purple-500 to-slate-300" />
                      </div>

                      {/* LEVEL 2: SUPPORTING ARTICLES GRID (CÁC BÀI VIẾT VỆ TINH PHỤ TRỢ) */}
                      <div className="w-full">
                        <div className="flex items-center justify-between mb-3 px-1">
                          <div className="flex items-center gap-2">
                            <span className="text-xs font-bold uppercase tracking-wider text-slate-700">
                              Tier 2: Bài viết Vệ Tinh (Supporting Cluster Content)
                            </span>
                            <span className="rounded-full bg-slate-200 px-2 py-0.2 text-[10px] font-bold text-slate-700">
                              {subKeywords.length} bài
                            </span>
                          </div>
                          <span className="text-[11px] text-slate-400 italic">
                            Tất cả bài viết vệ tinh đều đặt Internal link trỏ về bài Trụ cột
                          </span>
                        </div>

                        {subKeywords.length === 0 ? (
                          <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-xs text-slate-400">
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
                                    'rounded-2xl border bg-white p-4 shadow-2xs transition-all duration-200 hover:shadow-md flex flex-col justify-between group',
                                    isCompleted
                                      ? 'border-emerald-200/90 hover:border-emerald-400'
                                      : 'border-slate-200/80 hover:border-blue-400'
                                  )}
                                >
                                  <div>
                                    {/* Top Leaf Badges */}
                                    <div className="flex items-center justify-between gap-1.5">
                                      <div className="flex items-center gap-1.5">
                                        <span className="inline-flex items-center justify-center h-5 w-5 rounded-lg bg-purple-50 text-purple-700 text-[10px] font-bold">
                                          #{idx + 1}
                                        </span>
                                        {intentInfo && (
                                          <span className={cn('px-2 py-0.5 rounded-md text-[10px] font-semibold border', intentInfo.bg, intentInfo.text, intentInfo.border)}>
                                            {intentInfo.label}
                                          </span>
                                        )}
                                      </div>

                                      <span
                                        className={cn(
                                          'text-[10px] font-bold px-2 py-0.5 rounded-full capitalize',
                                          isCompleted
                                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                            : subKw.status === 'processing'
                                            ? 'bg-blue-50 text-blue-700 animate-pulse'
                                            : 'bg-slate-100 text-slate-500'
                                        )}
                                      >
                                        {isCompleted ? 'Đã có bài' : subKw.status === 'processing' ? 'Đang viết' : 'Chưa viết'}
                                      </span>
                                    </div>

                                    {/* Keyword Title */}
                                    <h5 className="text-sm font-bold text-slate-900 mt-2 line-clamp-2 group-hover:text-blue-600 transition-colors">
                                      {subKw.keyword}
                                    </h5>

                                    {/* Internal Link Indicator */}
                                    <div className="mt-2 flex items-center gap-1 text-[10px] font-semibold text-blue-600 bg-blue-50/80 border border-blue-200/60 px-2 py-1 rounded-lg">
                                      <Link2 className="w-3 h-3 shrink-0" />
                                      <span className="truncate">Trỏ link về: {pillarKw?.keyword || cluster.name}</span>
                                    </div>

                                    {/* Volume & KD Metrics */}
                                    <div className="flex items-center gap-3 mt-2 text-[11px] text-slate-500">
                                      {subKw.search_volume ? (
                                        <span className="font-medium text-slate-700">
                                          {subKw.search_volume.toLocaleString()} vol
                                        </span>
                                      ) : null}
                                      {subKw.difficulty ? (
                                        <span className="font-medium text-slate-700">
                                          KD: {subKw.difficulty}
                                        </span>
                                      ) : null}
                                      {subKw.scheduled_at && (
                                        <span className="text-emerald-700 font-medium ml-auto flex items-center gap-0.5">
                                          <Calendar className="w-2.5 h-2.5" />
                                          {new Date(subKw.scheduled_at).toLocaleDateString('vi-VN')}
                                        </span>
                                      )}
                                    </div>
                                  </div>

                                  {/* Bottom Actions */}
                                  <div className="mt-3.5 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                                    <Link
                                      href={`/keywords/${subKw.id}`}
                                      className="text-xs font-semibold text-slate-500 hover:text-slate-900 flex items-center gap-1"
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
                                          'inline-flex items-center gap-1 rounded-xl px-2.5 py-1 text-xs font-semibold shadow-2xs transition-all disabled:opacity-50',
                                          isCompleted
                                            ? 'bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200'
                                            : 'bg-blue-600 hover:bg-blue-700 text-white'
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
