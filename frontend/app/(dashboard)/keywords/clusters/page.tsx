"use client";

import React, { useState, useMemo } from 'react';
import { useRouter } from 'next/navigation';
import Link from 'next/link';
import {
  Layers,
  Sparkles,
  Plus,
  FolderPlus,
  Search,
  CheckCircle2,
  Clock,
  FileText,
  BarChart3,
  Target,
  ArrowRight,
  Trash2,
  Network,
  LayoutGrid,
  Loader2,
  ExternalLink,
  ShieldAlert,
  Coins,
  CalendarClock,
  TrendingUp,
  Globe,
  Check,
  PlusCircle,
  X,
  Crown,
  ArrowUpRight,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter } from '@/components/ui/dialog';
import { Progress } from '@/components/ui/progress';
import { toast } from 'sonner';
import {
  useTopicClusters,
  useTopicClusterActions,
  type TopicClusterItem,
} from '@/hooks/useTopicClusters';
import { useWebsites } from '@/hooks/useWebsites';
import { useKeywords, useKeywordActions } from '@/hooks/useKeywords';
import { useArticleActions } from '@/hooks/useArticles';
import SiloTreeDiagram from '@/components/features/clusters/SiloTreeDiagram';
import { cn } from '@/lib/utils';
import apiClient from '@/lib/api/client';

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
    <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all duration-200 hover:shadow-sm overflow-hidden">
      <div className="flex items-center justify-between">
        <p className="text-xs font-medium text-slate-500">{title}</p>
        <div className={cn('p-2 rounded-xl shrink-0', iconBg)}>
          <Icon className="w-4 h-4" />
        </div>
      </div>
      <p className="mt-2 text-lg sm:text-xl font-bold text-slate-800 truncate" title={String(value)}>
        {value}
      </p>
      <p className="mt-1 text-xs text-slate-400 truncate">{subtext}</p>
    </div>
  );
}

export default function TopicClustersPage() {
  const router = useRouter();

  // Queries
  const { data: websitesList = [], isLoading: isLoadingWebsites } = useWebsites();
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [viewMode, setViewMode] = useState<'cards' | 'silo'>('cards');

  // Set default website when loaded
  const currentWebsiteId = selectedWebsiteId || (websitesList.length > 0 ? websitesList[0].id : null);

  const { data: clusters = [], isLoading: isLoadingClusters, refetch: refetchClusters } = useTopicClusters({
    website_id: currentWebsiteId,
    status: statusFilter,
    search: searchQuery,
  });

  const { createCluster, deleteCluster, removeKeyword, generateAiClusters } = useTopicClusterActions();
  const { bulkAssign } = useKeywordActions();
  const { generateArticle } = useArticleActions();

  // Dialog States
  const [isCreateOpen, setIsCreateOpen] = useState(false);
  const [isAiOpen, setIsAiOpen] = useState(false);
  const [isScheduleOpen, setIsScheduleOpen] = useState(false);
  const [activeClusterForSchedule, setActiveClusterForSchedule] = useState<TopicClusterItem | null>(null);

  // Form States
  const [createForm, setCreateForm] = useState({
    name: '',
    description: '',
    target_audience: '',
    status: 'planning',
  });
  const [seedTopic, setSeedTopic] = useState('');
  const [aiSuggestions, setAiSuggestions] = useState<any[]>([]);
  const [isAdoptingIndex, setIsAdoptingIndex] = useState<number | null>(null);

  // Cadence Form States
  const [scheduleStartDate, setScheduleStartDate] = useState(new Date().toISOString().slice(0, 10));
  const [scheduleArticlesPerDay, setScheduleArticlesPerDay] = useState(2);

  // Aggregate stats
  const totalClusters = clusters.length;
  const totalPillars = clusters.filter((c) => c.pillar_keyword_id !== null).length;
  const totalKeywordsInClusters = clusters.reduce((acc, c) => acc + (c.keywords?.length || 0) + (c.pillar_keyword_id ? 1 : 0), 0);
  const totalVolume = clusters.reduce((acc, c) => acc + (c.total_search_volume || 0), 0);
  const avgDifficulty = totalClusters > 0
    ? Math.round(clusters.reduce((acc, c) => acc + (c.avg_difficulty || 0), 0) / totalClusters)
    : 0;

  // Handle Manual Cluster Creation
  const handleCreateCluster = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!createForm.name.trim()) {
      toast.error('Vui lòng nhập tên cụm chủ đề.');
      return;
    }
    if (!currentWebsiteId) {
      toast.error('Vui lòng chọn hoặc tạo Website trước.');
      return;
    }

    try {
      await createCluster.mutateAsync({
        website_id: currentWebsiteId,
        name: createForm.name.trim(),
        description: createForm.description.trim() || undefined,
        target_audience: createForm.target_audience.trim() || undefined,
        status: createForm.status,
      });
      toast.success('Tạo cụm chủ đề thành công!');
      setIsCreateOpen(false);
      setCreateForm({ name: '', description: '', target_audience: '', status: 'planning' });
    } catch (err: unknown) {
      toast.error(err instanceof Error ? err.message : 'Lỗi khi tạo cụm chủ đề.');
    }
  };

  // Handle AI Cluster Generation
  const handleGenerateAi = async () => {
    if (!seedTopic.trim()) {
      toast.error('Vui lòng nhập chủ đề gốc (Seed Topic).');
      return;
    }
    if (!currentWebsiteId) {
      toast.error('Vui lòng chọn Website.');
      return;
    }

    try {
      const res = await generateAiClusters.mutateAsync({
        website_id: currentWebsiteId,
        seed_topic: seedTopic.trim(),
      });

      if (res?.clusters) {
        setAiSuggestions(res.clusters);
        toast.success(`AI đã kiến tạo ${res.clusters.length} Cụm chủ đề Silo hoàn chỉnh!`);
      }
    } catch (err: unknown) {
      toast.error(err instanceof Error ? err.message : 'Lỗi khi sinh cụm chủ đề AI.');
    }
  };

  // Adopt AI Cluster (Save cluster, pillar, and supporting keywords completely)
  const handleAdoptAiCluster = async (sugg: any, index: number) => {
    if (!currentWebsiteId) return;
    setIsAdoptingIndex(index);

    try {
      // 1. Tạo Cluster
      const created = await createCluster.mutateAsync({
        website_id: currentWebsiteId,
        name: sugg.name,
        slug: sugg.slug,
        description: sugg.description,
        target_audience: sugg.target_audience,
        status: 'planning',
      });

      // 2. Tạo Pillar Keyword và Supporting Keywords vào backend và gán trực tiếp vào cluster
      const allKwsToSave = [];
      if (sugg.pillar_keyword) {
        allKwsToSave.push({
          keyword: sugg.pillar_keyword.keyword,
          search_volume: sugg.pillar_keyword.search_volume,
          difficulty: sugg.pillar_keyword.difficulty,
          search_intent: sugg.pillar_keyword.search_intent,
          pillar_topic: sugg.name,
          content_cluster: sugg.name,
          topic_cluster_id: created.id,
        });
      }
      if (Array.isArray(sugg.supporting_keywords)) {
        sugg.supporting_keywords.forEach((sk: any) => {
          allKwsToSave.push({
            keyword: sk.keyword,
            search_volume: sk.search_volume,
            difficulty: sk.difficulty,
            search_intent: sk.search_intent,
            pillar_topic: sugg.name,
            content_cluster: sugg.name,
            topic_cluster_id: created.id,
          });
        });
      }

      if (allKwsToSave.length > 0) {
        await apiClient.post('/keywords/research/save', {
          website_id: currentWebsiteId,
          keywords: allKwsToSave,
        });
      }

      toast.success(`Đã thêm cụm chủ đề "${sugg.name}" kèm ${allKwsToSave.length} từ khóa Silo!`);
      refetchClusters();
    } catch {
      toast.error('Không thể lưu cụm chủ đề từ AI.');
    } finally {
      setIsAdoptingIndex(null);
    }
  };

  // Handle Delete Cluster
  const handleDeleteCluster = async (clusterId: number, clusterName: string) => {
    if (!confirm(`Bạn có chắc muốn xóa cụm chủ đề "${clusterName}"? Các từ khóa sẽ được giữ lại.`)) {
      return;
    }
    try {
      await deleteCluster.mutateAsync(clusterId);
      toast.success('Đã xóa cụm chủ đề thành công.');
    } catch {
      toast.error('Không thể xóa cụm chủ đề.');
    }
  };

  // Handle Removing Keyword from Cluster
  const handleRemoveKeyword = async (clusterId: number, keywordId: number) => {
    try {
      await removeKeyword.mutateAsync({ clusterId, keywordId });
      toast.success('Đã gỡ từ khóa khỏi cụm.');
    } catch {
      toast.error('Không thể gỡ từ khóa.');
    }
  };

  // Schedule Cluster Cadence
  const handleApplyClusterSchedule = async () => {
    if (!activeClusterForSchedule) return;
    const kwIds = (activeClusterForSchedule.keywords || []).map((k) => k.id);
    if (activeClusterForSchedule.pillar_keyword_id) {
      kwIds.unshift(activeClusterForSchedule.pillar_keyword_id);
    }

    if (kwIds.length === 0) {
      toast.error('Cụm chủ đề chưa có từ khóa nào để lập lịch.');
      return;
    }

    try {
      await bulkAssign.mutateAsync({
        ids: kwIds,
        distribute_schedule: true,
        articles_per_day: scheduleArticlesPerDay,
        start_date: scheduleStartDate,
      });

      const totalDays = Math.ceil(kwIds.length / scheduleArticlesPerDay);
      toast.success(`Đã lập lịch đăng cho ${kwIds.length} bài viết của cụm (${scheduleArticlesPerDay} bài/ngày trong ${totalDays} ngày)!`);
      setIsScheduleOpen(false);
      refetchClusters();
    } catch {
      toast.error('Không thể lập lịch đăng cho cụm.');
    }
  };

  // Send entire cluster to Bulk Generator
  const handleSendClusterToBulk = (cluster: TopicClusterItem) => {
    const list: string[] = [];
    if (cluster.pillar_keyword?.keyword) {
      list.push(cluster.pillar_keyword.keyword);
    }
    if (cluster.keywords) {
      cluster.keywords.forEach((k) => {
        if (k.keyword && !list.includes(k.keyword)) {
          list.push(k.keyword);
        }
      });
    }

    if (list.length === 0) {
      toast.error('Cụm này chưa có từ khóa để sản xuất.');
      return;
    }

    sessionStorage.setItem('bulk_generator_prefill', JSON.stringify(list));
    toast.success(`Đã chuyển ${list.length} từ khóa sang module Sản xuất hàng loạt!`);
    router.push('/bulk-generator');
  };

  return (
    <div className="space-y-6">
      {/* Page Header */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 flex items-center gap-2">
            <Network className="w-5 h-5 text-purple-600" />
            Cụm chủ đề SEO (Topic Clusters & Silo)
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Mô hình hóa cấu trúc liên kết bài viết trụ cột (Pillar Page) và các bài viết vệ tinh (Supporting Articles).
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2.5">
          <Button
            variant="outline"
            onClick={() => setIsAiOpen(true)}
            className="rounded-xl border-purple-200 bg-purple-50 text-purple-700 hover:bg-purple-100 text-xs font-semibold"
          >
            <Sparkles className="w-3.5 h-3.5 mr-1.5" />
            Kiến tạo Cụm AI
          </Button>

          <Button
            onClick={() => setIsCreateOpen(true)}
            className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
          >
            <Plus className="w-3.5 h-3.5 mr-1.5" />
            Tạo cụm thủ công
          </Button>
        </div>
      </div>

      {/* Metric Stat Cards */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
        <StatCard
          title="Tổng Cụm chủ đề"
          value={totalClusters}
          subtext="Cụm nội dung Silo"
          icon={Layers}
          iconBg="bg-purple-50 text-purple-600"
        />
        <StatCard
          title="Trang Trụ cột (Pillars)"
          value={totalPillars}
          subtext="Bài viết trụ cột lõi"
          icon={Target}
          iconBg="bg-blue-50 text-blue-600"
        />
        <StatCard
          title="Bài viết Vệ tinh"
          value={totalKeywordsInClusters}
          subtext="Từ khóa trong các cụm"
          icon={Network}
          iconBg="bg-indigo-50 text-indigo-600"
        />
        <StatCard
          title="Tổng Search Volume"
          value={totalVolume.toLocaleString()}
          subtext="Lượt tìm kiếm/tháng"
          icon={TrendingUp}
          iconBg="bg-emerald-50 text-emerald-600"
        />
        <StatCard
          title="Độ khó TB (KD)"
          value={`${avgDifficulty}/100`}
          subtext="Mức độ cạnh tranh TB"
          icon={BarChart3}
          iconBg="bg-amber-50 text-amber-600"
        />
        <StatCard
          title="Website Đang chọn"
          value={websitesList.find((w) => w.id === currentWebsiteId)?.domain || 'Chưa chọn'}
          subtext="Tên miền mục tiêu"
          icon={Globe}
          iconBg="bg-cyan-50 text-cyan-600"
        />
      </div>

      {/* Website Selector & Controls Bar */}
      <div className="rounded-3xl border border-slate-100 bg-white p-4 shadow-xs">
        <div className="flex flex-col sm:flex-row items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-3 w-full sm:w-auto">
            {/* Website Picker */}
            <div className="flex items-center gap-2 max-w-xs">
              <Globe className="w-4 h-4 text-slate-400 shrink-0" />
              <select
                value={currentWebsiteId || ''}
                onChange={(e) => setSelectedWebsiteId(Number(e.target.value))}
                className="h-9 w-full max-w-[200px] sm:max-w-[260px] truncate rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-xs font-semibold text-slate-800 outline-none focus:bg-white"
              >
                {websitesList.map((w) => (
                  <option key={w.id} value={w.id}>
                    {w.name} ({w.domain})
                  </option>
                ))}
              </select>
            </div>

            {/* Status Filter */}
            <div>
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="h-9 rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-xs font-medium text-slate-700 outline-none focus:bg-white"
              >
                <option value="all">Tất cả trạng thái</option>
                <option value="planning">Đang lập kế hoạch</option>
                <option value="in_progress">Đang triển khai</option>
                <option value="completed">Đã hoàn thành</option>
              </select>
            </div>
          </div>

          <div className="flex items-center gap-2.5 w-full sm:w-auto justify-end">
            {/* Search */}
            <div className="relative flex-1 sm:w-60">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400" />
              <input
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Tìm cụm chủ đề..."
                className="w-full pl-9 pr-3 py-1.5 text-xs font-medium rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white outline-none"
              />
            </div>

            {/* View Mode Switcher */}
            <div className="flex items-center bg-slate-100 p-1 rounded-xl">
              <button
                type="button"
                onClick={() => setViewMode('cards')}
                className={cn(
                  'px-2.5 py-1 text-xs font-semibold rounded-lg transition-all',
                  viewMode === 'cards' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'
                )}
                title="Dạng thẻ"
              >
                <LayoutGrid className="w-3.5 h-3.5" />
              </button>
              <button
                type="button"
                onClick={() => setViewMode('silo')}
                className={cn(
                  'px-2.5 py-1 text-xs font-semibold rounded-lg transition-all',
                  viewMode === 'silo' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'
                )}
                title="Dạng Silo phân cấp"
              >
                <Network className="w-3.5 h-3.5" />
              </button>
            </div>
          </div>
        </div>
      </div>

      {/* Cluster List Container */}
      {isLoadingClusters ? (
        <div className="rounded-3xl border border-slate-100 bg-white p-16 text-center shadow-xs">
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-purple-600 border-t-transparent" />
          <p className="mt-3 text-sm font-medium text-slate-500">Đang tải các cụm chủ đề...</p>
        </div>
      ) : clusters.length === 0 ? (
        <div className="rounded-3xl border border-dashed border-slate-200 bg-white p-14 text-center shadow-xs">
          <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-50 text-purple-600">
            <Network className="h-7 w-7" />
          </div>
          <h3 className="mt-4 text-base font-bold text-slate-800">Chưa có Cụm chủ đề nào</h3>
          <p className="mt-1 text-sm text-slate-500 max-w-md mx-auto">
            Cụm chủ đề (Topic Cluster) là nền tảng SEO hiện đại giúp website thống trị thứ hạng bằng cấu trúc Silo nội bộ vững chắc.
          </p>
          <div className="mt-5 flex items-center justify-center gap-3">
            <Button
              onClick={() => setIsAiOpen(true)}
              className="rounded-xl bg-purple-600 hover:bg-purple-700 text-xs font-semibold text-white shadow-xs"
            >
              <Sparkles className="w-3.5 h-3.5 mr-1.5" />
              Kiến tạo Cụm chủ đề bằng AI
            </Button>
            <Button
              variant="outline"
              onClick={() => setIsCreateOpen(true)}
              className="rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50"
            >
              <Plus className="w-3.5 h-3.5 mr-1.5" />
              Tạo thủ công
            </Button>
          </div>
        </div>
      ) : viewMode === 'cards' ? (
        /* Cards View */
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
          {clusters.map((cluster) => {
            const completedCount = (cluster.keywords || []).filter(
              (k) => k.status === 'completed'
            ).length;
            const totalCount = (cluster.keywords?.length || 0) + (cluster.pillar_keyword_id ? 1 : 0);
            const progressPercent = totalCount > 0 ? Math.round((completedCount / totalCount) * 100) : 0;

            return (
              <div
                key={cluster.id}
                className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all hover:shadow-sm flex flex-col justify-between"
              >
                <div>
                  {/* Top Bar */}
                  <div className="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                    <div>
                      <div className="flex items-center gap-2">
                        <span className="text-[10px] font-bold uppercase tracking-wider text-purple-600 bg-purple-50 px-2 py-0.5 rounded-full">
                          Silo Cluster
                        </span>
                        <span className="text-[10px] font-semibold text-slate-400 capitalize">
                          {cluster.status}
                        </span>
                      </div>
                      <h3 className="text-base font-bold text-slate-900 mt-1">{cluster.name}</h3>
                      {cluster.description && (
                        <p className="text-xs text-slate-500 mt-1 line-clamp-2">{cluster.description}</p>
                      )}
                    </div>

                    <button
                      type="button"
                      onClick={() => handleDeleteCluster(cluster.id, cluster.name)}
                      className="text-slate-300 hover:text-rose-500 transition-colors p-1"
                      title="Xóa cụm"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>

                  {/* Progress & Metrics */}
                  <div className="mt-3.5 space-y-1.5">
                    <div className="flex items-center justify-between text-xs font-semibold">
                      <span className="text-slate-500">Tiến độ xuất bản bài</span>
                      <span className="text-purple-700">{progressPercent}% ({completedCount}/{totalCount})</span>
                    </div>
                    <Progress value={progressPercent} className="h-1.5 bg-slate-100" />
                  </div>

                  {/* Pillar Keyword Box */}
                  <div className="mt-4 p-3.5 rounded-2xl bg-blue-50/70 border border-blue-100">
                    <div className="flex items-center justify-between">
                      <span className="text-[10px] font-bold text-blue-700 uppercase tracking-wide flex items-center gap-1">
                        <Target className="w-3 h-3 text-blue-600" />
                        Trang Trụ Cột (Pillar Page)
                      </span>
                      {cluster.pillar_keyword?.search_volume && (
                        <span className="text-[11px] font-bold text-blue-800">
                          {cluster.pillar_keyword.search_volume.toLocaleString()} vol
                        </span>
                      )}
                    </div>
                    <p className="text-xs font-bold text-slate-900 mt-1">
                      {cluster.pillar_keyword?.keyword || 'Chưa gán từ khóa trụ cột'}
                    </p>
                  </div>

                  {/* Supporting Keywords */}
                  <div className="mt-4">
                    <div className="flex items-center justify-between text-xs font-semibold text-slate-600 mb-2">
                      <span>Bài viết vệ tinh ({cluster.keywords?.length || 0})</span>
                      <span className="text-[11px] text-slate-400 font-normal">
                        Tổng vol: {cluster.total_search_volume.toLocaleString()}
                      </span>
                    </div>

                    <div className="space-y-1.5 max-h-44 overflow-y-auto pr-1">
                      {(cluster.keywords || []).map((kw) => (
                        <div
                          key={kw.id}
                          className="flex items-center justify-between text-xs p-2 rounded-xl bg-slate-50/80 hover:bg-slate-100/80 transition-colors group"
                        >
                          <div className="flex items-center gap-2 truncate pr-2">
                            <span className="w-1.5 h-1.5 rounded-full bg-purple-500 shrink-0" />
                            <span className="font-medium text-slate-800 truncate">{kw.keyword}</span>
                          </div>
                          <div className="flex items-center gap-2 shrink-0">
                            <span className="text-[11px] font-mono text-slate-400">
                              {kw.search_volume ? `${kw.search_volume.toLocaleString()} vol` : '-'}
                            </span>
                            <button
                              type="button"
                              onClick={() => handleRemoveKeyword(cluster.id, kw.id)}
                              className="opacity-0 group-hover:opacity-100 text-slate-400 hover:text-rose-500 transition-opacity p-0.5"
                              title="Gỡ khỏi cụm"
                            >
                              <X className="w-3 h-3" />
                            </button>
                          </div>
                        </div>
                      ))}

                      {(!cluster.keywords || cluster.keywords.length === 0) && (
                        <p className="text-xs text-slate-400 italic py-2 text-center">Chưa có bài viết vệ tinh</p>
                      )}
                    </div>
                  </div>
                </div>

                {/* Card Actions */}
                <div className="mt-5 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => {
                      setActiveClusterForSchedule(cluster);
                      setIsScheduleOpen(true);
                    }}
                    className="h-8 text-xs font-semibold text-emerald-700 hover:text-emerald-800 hover:bg-emerald-50 rounded-xl"
                  >
                    <CalendarClock className="w-3.5 h-3.5 mr-1" />
                    Lập lịch đăng
                  </Button>

                  <Button
                    size="sm"
                    onClick={() => handleSendClusterToBulk(cluster)}
                    className="h-8 text-xs font-semibold bg-purple-600 hover:bg-purple-700 text-white rounded-xl shadow-xs"
                  >
                    <Sparkles className="w-3.5 h-3.5 mr-1" />
                    Sản xuất bài cụm
                  </Button>
                </div>
              </div>
            );
          })}
        </div>
      ) : (
        /* Visual Silo Architecture View (Sơ đồ Cây Phân Nhánh Tương Tác) */
        <SiloTreeDiagram
          clusters={clusters}
          onGenerateArticle={(id) => generateArticle.mutate(id)}
          onSendToBulk={(cluster) => handleSendClusterToBulk(cluster)}
          onScheduleCluster={(cluster) => {
            setActiveClusterForSchedule(cluster);
            setIsScheduleOpen(true);
          }}
          isGeneratingArticle={generateArticle.isPending}
        />
      )}

      {/* Dialog: Tạo Cụm thủ công */}
      <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
        <DialogContent className="sm:max-w-md rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-base font-bold">Tạo Cụm chủ đề mới</DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Khởi tạo cụm nội dung Silo cho website đã chọn.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleCreateCluster} className="space-y-3.5 mt-2">
            <div>
              <label className="text-xs font-semibold text-slate-700">
                Tên cụm chủ đề <span className="text-rose-500">*</span>
              </label>
              <Input
                value={createForm.name}
                onChange={(e) => setCreateForm({ ...createForm, name: e.target.value })}
                placeholder="VD: Cụm Bọc Răng Sứ Thẩm Mỹ"
                className="mt-1 rounded-xl text-xs"
              />
            </div>

            <div>
              <label className="text-xs font-semibold text-slate-700">Mô tả mục tiêu cụm</label>
              <Input
                value={createForm.description}
                onChange={(e) => setCreateForm({ ...createForm, description: e.target.value })}
                placeholder="VD: Bao phủ mọi tìm kiếm từ chi phí, quy trình đến địa chỉ uy tín"
                className="mt-1 rounded-xl text-xs"
              />
            </div>

            <div>
              <label className="text-xs font-semibold text-slate-700">Đối tượng mục tiêu</label>
              <Input
                value={createForm.target_audience}
                onChange={(e) => setCreateForm({ ...createForm, target_audience: e.target.value })}
                placeholder="VD: Khách hàng 25-45 tuổi tìm hiểu làm răng thẩm mỹ"
                className="mt-1 rounded-xl text-xs"
              />
            </div>

            <DialogFooter className="mt-4 pt-2">
              <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)} className="rounded-xl text-xs">
                Hủy
              </Button>
              <Button type="submit" disabled={createCluster.isPending} className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white">
                {createCluster.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
                Lưu Cụm chủ đề
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Dialog: Kiến tạo Cụm chủ đề bằng AI (AI Topic Cluster Architect) */}
      <Dialog open={isAiOpen} onOpenChange={setIsAiOpen}>
        <DialogContent className="sm:max-w-2xl rounded-3xl max-h-[85vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle className="text-base font-bold flex items-center gap-2">
              <Sparkles className="w-5 h-5 text-purple-600" />
              Kiến tạo Cụm chủ đề Silo bằng AI
            </DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Nhập chủ đề lõi (Seed Topic), AI sẽ tự động phân tích và kiến trúc 3-4 Cụm Silo hoàn chỉnh kèm Pillar & Supporting Keywords.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div className="flex gap-2">
              <Input
                value={seedTopic}
                onChange={(e) => setSeedTopic(e.target.value)}
                placeholder="VD: bọc răng sứ, nha khoa thẩm mỹ, niềng răng invisalign..."
                className="rounded-2xl text-xs"
                disabled={generateAiClusters.isPending}
              />
              <Button
                onClick={handleGenerateAi}
                disabled={generateAiClusters.isPending || !seedTopic.trim()}
                className="rounded-2xl bg-purple-600 hover:bg-purple-700 text-xs font-semibold text-white shadow-xs shrink-0"
              >
                {generateAiClusters.isPending ? (
                  <>
                    <Loader2 className="w-3.5 h-3.5 mr-1.5 animate-spin" />
                    AI Đang kiến trúc...
                  </>
                ) : (
                  <>
                    <Sparkles className="w-3.5 h-3.5 mr-1.5" />
                    Tạo cấu trúc Silo
                  </>
                )}
              </Button>
            </div>

            {/* AI Generated Suggestions */}
            {aiSuggestions.length > 0 && (
              <div className="space-y-3 pt-2">
                <p className="text-xs font-bold text-slate-800">
                  AI đã thiết kế {aiSuggestions.length} Cụm chủ đề Silo sẵn sàng nạp:
                </p>

                <div className="space-y-3">
                  {aiSuggestions.map((sugg, idx) => (
                    <div
                      key={idx}
                      className="p-4 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white hover:shadow-xs transition-all flex flex-col justify-between"
                    >
                      <div>
                        <div className="flex items-center justify-between">
                          <h4 className="text-sm font-bold text-slate-900">{sugg.name}</h4>
                          <span className="text-[10px] font-semibold text-purple-700 bg-purple-50 px-2 py-0.5 rounded-full">
                            Silo #{idx + 1}
                          </span>
                        </div>
                        <p className="text-xs text-slate-500 mt-1">{sugg.description}</p>

                        <div className="mt-2.5 p-2 rounded-xl bg-blue-50/80 border border-blue-100 flex items-center justify-between text-xs">
                          <span className="font-bold text-blue-900">Pillar: {sugg.pillar_keyword?.keyword}</span>
                          <span className="text-[11px] font-mono text-blue-700">
                            {sugg.pillar_keyword?.search_volume?.toLocaleString()} vol
                          </span>
                        </div>

                        <div className="mt-2">
                          <span className="text-[11px] font-semibold text-slate-600">Từ khóa vệ tinh:</span>
                          <div className="flex flex-wrap gap-1.5 mt-1">
                            {(sugg.supporting_keywords || []).map((sk: any, skIdx: number) => (
                              <span key={skIdx} className="text-[11px] bg-white border border-slate-200 px-2 py-0.5 rounded-lg text-slate-700">
                                {sk.keyword}
                              </span>
                            ))}
                          </div>
                        </div>
                      </div>

                      <div className="mt-3.5 pt-2 border-t border-slate-100 flex justify-end">
                        <Button
                          size="sm"
                          onClick={() => handleAdoptAiCluster(sugg, idx)}
                          disabled={isAdoptingIndex === idx}
                          className="rounded-xl bg-purple-600 hover:bg-purple-700 text-xs font-semibold text-white shadow-xs"
                        >
                          {isAdoptingIndex === idx ? (
                            <Loader2 className="w-3.5 h-3.5 mr-1.5 animate-spin" />
                          ) : (
                            <Check className="w-3.5 h-3.5 mr-1.5" />
                          )}
                          Lưu Cụm Silo này vào hệ thống
                        </Button>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsAiOpen(false)} className="rounded-xl text-xs">
              Đóng
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Dialog: Lập lịch đăng bài cho Cụm chủ đề */}
      <Dialog open={isScheduleOpen} onOpenChange={setIsScheduleOpen}>
        <DialogContent className="sm:max-w-md rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-base font-bold flex items-center gap-2">
              <CalendarClock className="w-4 h-4 text-emerald-600" />
              Lập lịch đăng bài cho Cụm chủ đề
            </DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Phân bổ thời gian đăng theo ngày cho cụm &quot;{activeClusterForSchedule?.name}&quot;.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div>
              <label className="text-xs font-semibold text-slate-700">Ngày bắt đầu đăng bài</label>
              <Input
                type="date"
                value={scheduleStartDate}
                onChange={(e) => setScheduleStartDate(e.target.value)}
                className="mt-1 rounded-xl text-xs"
              />
            </div>

            <div>
              <label className="text-xs font-semibold text-slate-700">Số bài đăng mỗi ngày</label>
              <select
                value={scheduleArticlesPerDay}
                onChange={(e) => setScheduleArticlesPerDay(Number(e.target.value))}
                className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium outline-none"
              >
                <option value={1}>1 bài / ngày</option>
                <option value={2}>2 bài / ngày (Khuyên dùng cho cụm vừa)</option>
                <option value={3}>3 bài / ngày</option>
                <option value={5}>5 bài / ngày</option>
              </select>
            </div>

            {activeClusterForSchedule && (
              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-100 text-xs text-slate-600 space-y-1">
                <div className="flex justify-between font-medium">
                  <span>Số bài trong cụm:</span>
                  <span className="font-bold text-slate-900">
                    {(activeClusterForSchedule.keywords?.length || 0) + (activeClusterForSchedule.pillar_keyword_id ? 1 : 0)} bài
                  </span>
                </div>
                <div className="flex justify-between font-medium">
                  <span>Thời gian hoàn tất dự kiến:</span>
                  <span className="font-bold text-emerald-600">
                    {Math.ceil(
                      ((activeClusterForSchedule.keywords?.length || 0) + (activeClusterForSchedule.pillar_keyword_id ? 1 : 0)) /
                        scheduleArticlesPerDay
                    )}{' '}
                    ngày
                  </span>
                </div>
              </div>
            )}
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsScheduleOpen(false)} className="rounded-xl text-xs">
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleApplyClusterSchedule}
              disabled={bulkAssign.isPending || !scheduleStartDate}
              className="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs text-white font-semibold"
            >
              {bulkAssign.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
              Xác nhận lập lịch
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
