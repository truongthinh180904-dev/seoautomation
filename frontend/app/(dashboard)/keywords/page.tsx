"use client";

import { Suspense, useState, useMemo } from 'react';
import { useSearchParams, useRouter } from 'next/navigation';
import KeywordTable from '@/components/features/keywords/KeywordTable';
import KeywordBulkActions from '@/components/features/keywords/KeywordBulkActions';
import { KeywordSectionTabs } from '@/components/features/keywords/KeywordSectionTabs';
import { useKeywords, useKeywordActions, useKeywordStats } from '@/hooks/useKeywords';
import { useCampaigns } from '@/hooks/useCampaigns';
import { useTopicClusters } from '@/hooks/useTopicClusters';
import { useArticleActions } from '@/hooks/useArticles';
import {
  Search,
  Plus,
  FileSpreadsheet,
  Layers,
  CalendarClock,
  Target,
  Network,
  Filter,
  CheckCircle2,
  Clock,
  Sparkles,
  BarChart3,
  Loader2,
  Calendar,
  FileText,
  RotateCcw,
  ArrowUpRight,
  ExternalLink,
} from 'lucide-react';
import Link from 'next/link';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter, DialogDescription } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/shared/PageHeader';
import { StatCard } from '@/components/shared/StatCard';
import { toast } from 'sonner';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { cn } from '@/lib/utils';

const createKeywordSchema = z.object({
  keyword: z.string().min(1, 'Vui lòng nhập từ khóa').max(255, 'Từ khóa quá dài'),
  search_volume: z.string().optional().refine((val) => !val || (!isNaN(Number(val)) && Number(val) >= 0), {
    message: 'Search volume phải là số không âm',
  }),
  difficulty: z.string().optional().refine((val) => !val || (!isNaN(Number(val)) && Number(val) >= 0 && Number(val) <= 100), {
    message: 'Độ khó từ 0 đến 100',
  }),
  search_intent: z.enum(['informational', 'commercial', 'transactional', 'navigational']).optional(),
  campaign_id: z.string().optional(),
  topic_cluster_id: z.string().optional(),
  scheduled_at: z.string().optional(),
});

type CreateKeywordFormValues = z.infer<typeof createKeywordSchema>;

function KeywordsPageContent() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const urlCampaignId = searchParams.get('campaign_id') ? Number(searchParams.get('campaign_id')) : undefined;

  // Filter States
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [selectedCampaignId, setSelectedCampaignId] = useState<number | undefined>(urlCampaignId);
  const [selectedClusterId, setSelectedClusterId] = useState<number | undefined>(undefined);
  const [selectedIntent, setSelectedIntent] = useState<string>('all');
  const [selectedStatus, setSelectedStatus] = useState<string>('all');

  // Multi-selection state
  const [selectedIds, setSelectedIds] = useState<number[]>([]);

  // Dialog States
  const [isCreateOpen, setIsCreateOpen] = useState(false);
  const [isBulkCampaignOpen, setIsBulkCampaignOpen] = useState(false);
  const [isBulkClusterOpen, setIsBulkClusterOpen] = useState(false);
  const [isBulkScheduleOpen, setIsBulkScheduleOpen] = useState(false);
  const [detailKeyword, setDetailKeyword] = useState<Keyword | null>(null);

  // Bulk operation form states
  const [targetCampaignId, setTargetCampaignId] = useState<number | ''>('');
  const [targetClusterId, setTargetClusterId] = useState<number | ''>('');
  const [scheduleStartDate, setScheduleStartDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [scheduleArticlesPerDay, setScheduleArticlesPerDay] = useState<number>(2);

  // Queries & Mutations
  const { data: statsData } = useKeywordStats();
  const { data: campaignsData } = useCampaigns({ page: 1 });
  const { data: clustersData } = useTopicClusters();
  const { generateArticle } = useArticleActions();

  const { data, isLoading } = useKeywords({
    page,
    search: debouncedSearch,
    campaign_id: selectedCampaignId,
    topic_cluster_id: selectedClusterId,
    search_intent: selectedIntent !== 'all' ? selectedIntent : undefined,
    status: selectedStatus !== 'all' ? selectedStatus : undefined,
  });

  const { createKeyword, bulkDelete, bulkAssign } = useKeywordActions();

  const keywordsList: Keyword[] = data?.data || [];
  const campaignsList: Campaign[] = campaignsData?.data || [];
  const clustersList = clustersData || [];

  const form = useForm<CreateKeywordFormValues>({
    resolver: zodResolver(createKeywordSchema),
    defaultValues: {
      keyword: '',
      search_volume: '',
      difficulty: '',
      search_intent: 'informational',
      campaign_id: selectedCampaignId ? String(selectedCampaignId) : '',
      topic_cluster_id: '',
      scheduled_at: '',
    },
  });

  // Handle single keyword creation
  const onSubmit = async (values: CreateKeywordFormValues) => {
    try {
      await createKeyword.mutateAsync({
        keyword: values.keyword.trim(),
        campaign_id: values.campaign_id ? Number(values.campaign_id) : undefined,
        search_volume: values.search_volume ? Number(values.search_volume) : undefined,
      });
      toast.success('Thêm từ khóa thành công!');
      form.reset();
      setIsCreateOpen(false);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : 'Không thể thêm từ khóa');
    }
  };

  // Selection handlers
  const handleToggleSelectAll = () => {
    if (selectedIds.length === keywordsList.length && keywordsList.length > 0) {
      setSelectedIds([]);
    } else {
      setSelectedIds(keywordsList.map((k) => k.id));
    }
  };

  const handleToggleSelect = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]));
  };

  // Bulk actions handlers
  const handleBulkDelete = async () => {
    if (confirm(`Bạn có chắc muốn xóa ${selectedIds.length} từ khóa đã chọn?`)) {
      try {
        await bulkDelete.mutateAsync(selectedIds);
        toast.success(`Đã xóa ${selectedIds.length} từ khóa`);
        setSelectedIds([]);
      } catch {
        toast.error('Không thể xóa từ khóa');
      }
    }
  };

  const handleApplyBulkCampaign = async () => {
    if (targetCampaignId === '') {
      toast.error('Vui lòng chọn Chiến dịch');
      return;
    }
    try {
      await bulkAssign.mutateAsync({
        ids: selectedIds,
        campaign_id: Number(targetCampaignId),
      });
      toast.success(`Đã gán ${selectedIds.length} từ khóa vào chiến dịch`);
      setIsBulkCampaignOpen(false);
      setSelectedIds([]);
    } catch {
      toast.error('Không thể gán chiến dịch');
    }
  };

  const handleApplyBulkCluster = async () => {
    if (targetClusterId === '') {
      toast.error('Vui lòng chọn Cụm chủ đề');
      return;
    }
    try {
      await bulkAssign.mutateAsync({
        ids: selectedIds,
        topic_cluster_id: Number(targetClusterId),
      });
      toast.success(`Đã gán ${selectedIds.length} từ khóa vào cụm chủ đề`);
      setIsBulkClusterOpen(false);
      setSelectedIds([]);
    } catch {
      toast.error('Không thể gán cụm chủ đề');
    }
  };

  const handleApplyBulkSchedule = async () => {
    if (!scheduleStartDate) {
      toast.error('Vui lòng chọn ngày bắt đầu');
      return;
    }
    try {
      await bulkAssign.mutateAsync({
        ids: selectedIds,
        distribute_schedule: true,
        articles_per_day: scheduleArticlesPerDay,
        start_date: scheduleStartDate,
      });
      const daysCount = Math.ceil(selectedIds.length / scheduleArticlesPerDay);
      toast.success(`Đã phân bổ lịch đăng cho ${selectedIds.length} bài (${scheduleArticlesPerDay} bài/ngày trong ${daysCount} ngày)`);
      setIsBulkScheduleOpen(false);
      setSelectedIds([]);
    } catch {
      toast.error('Không thể phân bổ lịch đăng bài');
    }
  };

  const handleBulkGenerate = () => {
    const selectedKeywords = keywordsList.filter((k) => selectedIds.includes(k.id)).map((k) => k.keyword);
    sessionStorage.setItem('bulk_generator_prefill', JSON.stringify(selectedKeywords));
    router.push('/bulk-generator');
  };

  return (
    <div className="space-y-6">
      <KeywordSectionTabs />
      {/* Workspace Header */}
      <PageHeader
        title="Quản lý Từ khóa & Cụm Silo"
        description="Trung tâm dữ liệu từ khóa, phân bổ Intent, liên kết cụm chủ đề và lập lịch đăng bài."
        actions={
          <>
            <Link href="/keywords/research">
              <Button variant="outline">
                <Sparkles className="w-3.5 h-3.5 text-[#2583E9]" />
                Khám phá từ khóa mới
              </Button>
            </Link>

            <Link href="/keywords/import">
              <Button variant="outline">
                <FileSpreadsheet className="w-3.5 h-3.5 text-[#16A36A]" />
                Import Excel
              </Button>
            </Link>

            <Button onClick={() => setIsCreateOpen(true)}>
              <Plus className="w-3.5 h-3.5" />
              Thêm từ khóa
            </Button>
          </>
        }
      />

      {/* 6 Top Stat Metric Cards */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
        <StatCard
          title="Tổng từ khóa"
          value={statsData?.total?.toLocaleString() ?? '...'}
          icon={Search}
          tone="primary"
          description="Từ khóa trong hệ thống"
        />
        <StatCard
          title="Đã vào Chiến dịch"
          value={statsData?.in_campaigns?.toLocaleString() ?? '...'}
          icon={Target}
          tone="primary"
          description="Thuộc Campaign SEO"
        />
        <StatCard
          title="Đã vào Cụm Silo"
          value={statsData?.in_clusters?.toLocaleString() ?? '...'}
          icon={Network}
          tone="neutral"
          description="Thuộc Topic Cluster"
        />
        <StatCard
          title="Đã xếp lịch đăng"
          value={statsData?.scheduled?.toLocaleString() ?? '...'}
          icon={CalendarClock}
          tone="success"
          description="Có ngày xuất bản"
        />
        <StatCard
          title="Bài viết hoàn thành"
          value={statsData?.completed?.toLocaleString() ?? '...'}
          icon={CheckCircle2}
          tone="warning"
          description="Đã sinh bài AI"
        />
        <StatCard
          title="Volume TB"
          value={statsData?.avg_volume?.toLocaleString() ?? '...'}
          icon={BarChart3}
          tone="primary"
          description="Lượt tìm kiếm/tháng"
        />
      </div>

      {/* Search & Comprehensive Multi-Filter Bar */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
          {/* Keyword Search */}
          <div className="relative">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[#98A2B3]" />
            <input
              type="text"
              placeholder="Tìm kiếm từ khóa..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  setDebouncedSearch(search);
                  setPage(1);
                }
              }}
              className="w-full h-9 pl-9 pr-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] placeholder:text-[#98A2B3] focus:border-[#2583E9] focus:ring-3 focus:ring-[#2583E9]/15 outline-none transition-colors"
            />
          </div>

          {/* Campaign Filter */}
          <div>
            <select
              value={selectedCampaignId !== undefined ? String(selectedCampaignId) : 'all'}
              onChange={(e) => {
                setSelectedCampaignId(e.target.value !== 'all' ? Number(e.target.value) : undefined);
                setPage(1);
              }}
              className="w-full h-9 px-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white focus:border-[#2583E9] focus:ring-3 focus:ring-[#2583E9]/15 outline-none transition-colors text-[#172B4D]"
            >
              <option value="all">Tất cả Chiến dịch</option>
              {campaignsList.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          </div>

          {/* Cluster Filter */}
          <div>
            <select
              value={selectedClusterId !== undefined ? String(selectedClusterId) : 'all'}
              onChange={(e) => {
                setSelectedClusterId(e.target.value !== 'all' ? Number(e.target.value) : undefined);
                setPage(1);
              }}
              className="w-full h-9 px-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white focus:border-[#2583E9] focus:ring-3 focus:ring-[#2583E9]/15 outline-none transition-colors text-[#172B4D]"
            >
              <option value="all">Tất cả Cụm chủ đề</option>
              {clustersList.map((cl) => (
                <option key={cl.id} value={cl.id}>
                  {cl.name}
                </option>
              ))}
            </select>
          </div>

          {/* Search Intent Filter */}
          <div>
            <select
              value={selectedIntent}
              onChange={(e) => {
                setSelectedIntent(e.target.value);
                setPage(1);
              }}
              className="w-full h-9 px-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white focus:border-[#2583E9] focus:ring-3 focus:ring-[#2583E9]/15 outline-none transition-colors text-[#172B4D]"
            >
              <option value="all">Tất cả Ý định (Intent)</option>
              <option value="informational">Thông tin (Informational)</option>
              <option value="commercial">Thương mại (Commercial)</option>
              <option value="transactional">Giao dịch (Transactional)</option>
              <option value="navigational">Điều hướng (Navigational)</option>
            </select>
          </div>

          {/* Status Filter */}
          <div>
            <select
              value={selectedStatus}
              onChange={(e) => {
                setSelectedStatus(e.target.value);
                setPage(1);
              }}
              className="w-full h-9 px-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white focus:border-[#2583E9] focus:ring-3 focus:ring-[#2583E9]/15 outline-none transition-colors text-[#172B4D]"
            >
              <option value="all">Tất cả trạng thái</option>
              <option value="pending">Mới</option>
              <option value="processing">Đang AI xử lý</option>
              <option value="completed">Đã hoàn thành</option>
              <option value="failed">Lỗi</option>
            </select>
          </div>
        </div>
      </div>

      {/* Keywords Table with Multi-Selection */}
      <KeywordTable
        keywords={keywordsList}
        isLoading={isLoading}
        selectedIds={selectedIds}
        onToggleSelectAll={handleToggleSelectAll}
        onToggleSelect={handleToggleSelect}
        onGenerateArticle={(id) => generateArticle.mutate(id)}
        onViewDetail={(kw) => setDetailKeyword(kw)}
        isGeneratingArticle={generateArticle.isPending}
      />

      {/* Pagination Bar */}
      {data?.meta && data.meta.last_page > 1 && (
        <div className="flex items-center justify-between rounded-[14px] border border-[#E8EDF3] bg-white px-5 py-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="text-xs font-medium text-[#667085]">
            Trang <span className="rounded-[8px] bg-[#F8FAFC] border border-[#E8EDF3] px-2 py-0.5 font-semibold text-[#172B4D]">{data.meta.current_page}</span> / {data.meta.last_page} ({data.meta.total} từ khóa)
          </div>
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={page === 1}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
            >
              Trước
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page === data.meta.last_page}
              onClick={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
            >
              Sau
            </Button>
          </div>
        </div>
      )}

      {/* Floating Action Bar for Selected Keywords */}
      <KeywordBulkActions
        selectedIds={selectedIds}
        onClearSelection={() => setSelectedIds([])}
        onBulkDelete={handleBulkDelete}
        onAssignCampaign={() => setIsBulkCampaignOpen(true)}
        onAssignCluster={() => setIsBulkClusterOpen(true)}
        onSchedule={() => setIsBulkScheduleOpen(true)}
        onBulkGenerate={handleBulkGenerate}
        isDeleting={bulkDelete.isPending}
      />

      {/* Dialog: Thêm từ khóa thủ công */}
      <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
        <DialogContent className="sm:max-w-md rounded-[16px] border-[#E8EDF3]">
          <DialogHeader>
            <DialogTitle className="text-lg font-semibold text-[#172B4D]">Thêm từ khóa mới</DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Nhập từ khóa hạt giống và phân bổ Chiến dịch, Cụm chủ đề tương ứng.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-3.5 mt-2">
            <div>
              <label className="text-xs font-medium text-[#172B4D]">
                Từ khóa chính <span className="text-[#E35D5B]">*</span>
              </label>
              <Input
                {...form.register('keyword')}
                placeholder="VD: bọc răng sứ thẩm mỹ"
                className="mt-1 text-xs"
              />
              {form.formState.errors.keyword && (
                <p className="mt-1 text-[11px] text-[#E35D5B]">{form.formState.errors.keyword.message}</p>
              )}
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="text-xs font-medium text-[#172B4D]">Volume tìm kiếm</label>
                <Input
                  {...form.register('search_volume')}
                  type="number"
                  placeholder="VD: 2400"
                  className="mt-1 text-xs"
                />
              </div>

              <div>
                <label className="text-xs font-medium text-[#172B4D]">Độ khó (KD 0-100)</label>
                <Input
                  {...form.register('difficulty')}
                  type="number"
                  placeholder="VD: 35"
                  className="mt-1 text-xs"
                />
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="text-xs font-medium text-[#172B4D]">Chiến dịch SEO</label>
                <select
                  {...form.register('campaign_id')}
                  className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] px-3 text-xs font-medium bg-white text-[#172B4D] outline-none focus:border-[#2583E9]"
                >
                  <option value="">Không gán</option>
                  {campaignsList.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="text-xs font-medium text-[#172B4D]">Cụm chủ đề (Cluster)</label>
                <select
                  {...form.register('topic_cluster_id')}
                  className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] px-3 text-xs font-medium bg-white text-[#172B4D] outline-none focus:border-[#2583E9]"
                >
                  <option value="">Không gán</option>
                  {clustersList.map((cl) => (
                    <option key={cl.id} value={cl.id}>
                      {cl.name}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <DialogFooter className="mt-4 pt-2">
              <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>
                Hủy
              </Button>
              <Button type="submit" disabled={createKeyword.isPending}>
                {createKeyword.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
                Lưu từ khóa
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Modal: Gán Chiến dịch hàng loạt */}
      <Dialog open={isBulkCampaignOpen} onOpenChange={setIsBulkCampaignOpen}>
        <DialogContent className="sm:max-w-md rounded-[16px] border-[#E8EDF3]">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
              <Target className="w-4 h-4 text-[#2583E9]" />
              Gán vào Chiến dịch SEO
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Chọn chiến dịch cần gán cho {selectedIds.length} từ khóa đã chọn.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div>
              <label className="text-xs font-medium text-[#172B4D]">Chiến dịch đích</label>
              <select
                value={targetCampaignId}
                onChange={(e) => setTargetCampaignId(e.target.value !== '' ? Number(e.target.value) : '')}
                className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] px-3 text-xs font-medium bg-white text-[#172B4D] outline-none focus:border-[#2583E9]"
              >
                <option value="">-- Chọn chiến dịch SEO --</option>
                {campaignsList.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name} ({c.status})
                  </option>
                ))}
              </select>
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsBulkCampaignOpen(false)}>
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleApplyBulkCampaign}
              disabled={bulkAssign.isPending || targetCampaignId === ''}
            >
              {bulkAssign.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
              Xác nhận gán
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Modal: Gán Cụm chủ đề hàng loạt */}
      <Dialog open={isBulkClusterOpen} onOpenChange={setIsBulkClusterOpen}>
        <DialogContent className="sm:max-w-md rounded-[16px] border-[#E8EDF3]">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
              <Network className="w-4 h-4 text-[#2583E9]" />
              Gán vào Cụm chủ đề (Topic Cluster)
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Chọn cụm chủ đề Silo cho {selectedIds.length} từ khóa đã chọn.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div>
              <label className="text-xs font-medium text-[#172B4D]">Cụm chủ đề đích</label>
              <select
                value={targetClusterId}
                onChange={(e) => setTargetClusterId(e.target.value !== '' ? Number(e.target.value) : '')}
                className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] px-3 text-xs font-medium bg-white text-[#172B4D] outline-none focus:border-[#2583E9]"
              >
                <option value="">-- Chọn Cụm chủ đề --</option>
                {clustersList.map((cl) => (
                  <option key={cl.id} value={cl.id}>
                    {cl.name} ({cl.total_search_volume.toLocaleString()} vol)
                  </option>
                ))}
              </select>
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsBulkClusterOpen(false)}>
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleApplyBulkCluster}
              disabled={bulkAssign.isPending || targetClusterId === ''}
            >
              {bulkAssign.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
              Xác nhận gán cụm
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Modal: Lập lịch đăng bài hàng ngày (Auto-schedule Cadence) */}
      <Dialog open={isBulkScheduleOpen} onOpenChange={setIsBulkScheduleOpen}>
        <DialogContent className="sm:max-w-md rounded-[16px] border-[#E8EDF3]">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
              <CalendarClock className="w-4 h-4 text-[#16A36A]" />
              Lập lịch đăng bài hàng ngày (Silo Cadence)
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Tự động phân chia {selectedIds.length} từ khóa thành lịch xuất bản đều đặn theo ngày.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div>
              <label className="text-xs font-medium text-[#172B4D]">Ngày bắt đầu đăng bài</label>
              <Input
                type="date"
                value={scheduleStartDate}
                onChange={(e) => setScheduleStartDate(e.target.value)}
                className="mt-1 text-xs"
              />
            </div>

            <div>
              <label className="text-xs font-medium text-[#172B4D]">Số bài đăng mỗi ngày</label>
              <div className="grid grid-cols-4 gap-2 mt-1">
                {[1, 2, 3, 5].map((count) => (
                  <button
                    key={count}
                    type="button"
                    onClick={() => setScheduleArticlesPerDay(count)}
                    className={cn(
                      'py-2 text-xs font-medium rounded-[9px] border transition-colors',
                      scheduleArticlesPerDay === count
                        ? 'bg-[#EAF3FF] border-[#2583E9] text-[#2583E9]'
                        : 'border-[#E8EDF3] text-[#667085] hover:bg-[#F8FAFC]'
                    )}
                  >
                    {count} bài/ngày
                  </button>
                ))}
              </div>
            </div>

            {selectedIds.length > 0 && (
              <div className="p-3.5 bg-[#F8FAFC] rounded-[12px] border border-[#E8EDF3] text-xs text-[#667085] space-y-1">
                <div className="flex justify-between font-medium">
                  <span>Tổng số từ khóa lập lịch:</span>
                  <span className="font-semibold text-[#172B4D]">{selectedIds.length} bài</span>
                </div>
                <div className="flex justify-between font-medium">
                  <span>Thời gian hoàn tất dự kiến:</span>
                  <span className="font-semibold text-[#16A36A]">
                    {Math.ceil(selectedIds.length / scheduleArticlesPerDay)} ngày
                  </span>
                </div>
              </div>
            )}
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsBulkScheduleOpen(false)}>
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleApplyBulkSchedule}
              disabled={bulkAssign.isPending || !scheduleStartDate}
            >
              {bulkAssign.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
              Bắt đầu phân bổ lịch
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Keyword & Article Detail Modal */}
      <Dialog open={detailKeyword !== null} onOpenChange={(open) => !open && setDetailKeyword(null)}>
        <DialogContent className="max-w-xl rounded-[16px] border-[#E8EDF3] p-6">
          <DialogHeader>
            <div className="flex items-center gap-2">
              <span className="text-[11px] font-medium uppercase tracking-wider text-[#2583E9] bg-[#EAF3FF] px-2.5 py-0.5 rounded-full">
                Chi tiết Từ khóa
              </span>
              {detailKeyword?.search_intent && (
                <span className="text-[11px] font-medium uppercase tracking-wider text-[#667085] bg-[#F1F5F9] px-2.5 py-0.5 rounded-full">
                  {detailKeyword.search_intent}
                </span>
              )}
            </div>
            <DialogTitle className="text-xl font-semibold text-[#172B4D] mt-1">
              {detailKeyword?.keyword}
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Thông số SEO, chiến dịch liên kết, phân bổ Silo và bài viết đã xuất bản.
            </DialogDescription>
          </DialogHeader>

          {detailKeyword && (
            <div className="space-y-4 pt-2">
              {/* Quick metrics grid */}
              <div className="grid grid-cols-3 gap-3">
                <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 text-center">
                  <span className="text-[11px] text-[#667085]">Search Volume</span>
                  <p className="text-base font-semibold text-[#172B4D] mt-0.5">
                    {detailKeyword.search_volume ? detailKeyword.search_volume.toLocaleString() : '-'}
                  </p>
                </div>
                <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 text-center">
                  <span className="text-[11px] text-[#667085]">Độ khó (KD)</span>
                  <p className="text-base font-semibold text-[#172B4D] mt-0.5">
                    {detailKeyword.difficulty ? `${detailKeyword.difficulty}/100` : '-'}
                  </p>
                </div>
                <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 text-center">
                  <span className="text-[11px] text-[#667085]">CPC ước tính</span>
                  <p className="text-base font-semibold text-[#172B4D] mt-0.5">
                    {detailKeyword.cpc ? `$${detailKeyword.cpc}` : '$0.35'}
                  </p>
                </div>
              </div>

              {/* Campaign & Cluster Badges */}
              <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5 space-y-2 text-xs">
                <div className="flex items-center justify-between">
                  <span className="text-[#667085] font-medium">Chiến dịch SEO:</span>
                  {detailKeyword.campaign ? (
                    <Link
                      href={`/campaigns/${detailKeyword.campaign.id}`}
                      className="font-semibold text-[#2583E9] hover:text-[#1474D4] hover:underline flex items-center gap-1"
                    >
                      {detailKeyword.campaign.name}
                      <ArrowUpRight className="w-3 h-3" />
                    </Link>
                  ) : (
                    <span className="text-[#98A2B3] italic">Chưa gán chiến dịch</span>
                  )}
                </div>

                <div className="flex items-center justify-between">
                  <span className="text-[#667085] font-medium">Cụm chủ đề Silo:</span>
                  {detailKeyword.topic_cluster ? (
                    <span className="font-medium text-[#172B4D] bg-white border border-[#E8EDF3] px-2.5 py-0.5 rounded-full">
                      {detailKeyword.topic_cluster.name}
                    </span>
                  ) : detailKeyword.content_cluster ? (
                    <span className="font-medium text-[#667085] bg-white border border-[#E8EDF3] px-2.5 py-0.5 rounded-full">
                      {detailKeyword.content_cluster}
                    </span>
                  ) : (
                    <span className="text-[#98A2B3] italic">Chưa vào Cụm</span>
                  )}
                </div>

                {detailKeyword.scheduled_at && (
                  <div className="flex items-center justify-between">
                    <span className="text-[#667085] font-medium">Lịch xuất bản:</span>
                    <span className="font-medium text-[#16A36A] bg-[#ECFDF5] px-2.5 py-0.5 rounded-full">
                      {new Date(detailKeyword.scheduled_at).toLocaleDateString('vi-VN', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                      })}
                    </span>
                  </div>
                )}
              </div>

              {/* LINKED ARTICLE SECTION */}
              <div className="rounded-[12px] border border-[#E8EDF3] p-4 space-y-3">
                <div className="flex items-center justify-between">
                  <h4 className="text-xs font-semibold uppercase tracking-wider text-[#667085] flex items-center gap-1.5">
                    <FileText className="w-4 h-4 text-[#2583E9]" />
                    Bài viết đã tạo cho từ khóa
                  </h4>
                  {Boolean(detailKeyword.article_id || detailKeyword.article?.id) && (
                    <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-[#ECFDF5] text-[#16A36A]">
                      Đã có bài viết
                    </span>
                  )}
                </div>

                {Boolean(detailKeyword.article_id || detailKeyword.article?.id) ? (
                  <div className="p-3.5 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3] space-y-2.5">
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <h5 className="text-sm font-semibold text-[#172B4D]">
                          {detailKeyword.article?.title || `Bài viết: ${detailKeyword.keyword}`}
                        </h5>
                        <p className="text-xs text-[#667085] mt-0.5">
                          ID: #{detailKeyword.article?.id || detailKeyword.article_id}
                          {detailKeyword.article?.word_count ? ` • ${detailKeyword.article.word_count} từ` : ''}
                          {detailKeyword.article?.published_at ? ` • Xuất bản: ${new Date(detailKeyword.article.published_at).toLocaleDateString('vi-VN')}` : ''}
                        </p>
                      </div>
                      <span className="px-2.5 py-0.5 text-[10px] font-medium uppercase rounded-full bg-white border border-[#E8EDF3] text-[#667085]">
                        {detailKeyword.article?.status || 'draft'}
                      </span>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-[#E8EDF3]">
                      <Link
                        href={`/articles/${detailKeyword.article?.id || detailKeyword.article_id}`}
                        className="inline-flex items-center gap-1 rounded-[9px] bg-[#2583E9] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#1474D4] transition-colors"
                      >
                        <FileText className="w-3.5 h-3.5" />
                        Xem chi tiết bài viết
                      </Link>

                      <Link
                        href={`/articles/${detailKeyword.article?.id || detailKeyword.article_id}/edit`}
                        className="inline-flex items-center gap-1 rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1.5 text-xs font-medium text-[#172B4D] hover:bg-[#F8FAFC] transition-colors"
                      >
                        <ExternalLink className="w-3.5 h-3.5" />
                        Chỉnh sửa bài viết
                      </Link>

                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          generateArticle.mutate(detailKeyword.id);
                          setDetailKeyword(null);
                        }}
                        disabled={generateArticle.isPending}
                        className="border-[#FDE68A] bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FDE68A]/60 hover:text-[#B45309] ml-auto"
                      >
                        <RotateCcw className="w-3.5 h-3.5 mr-1" />
                        Viết lại bài mới
                      </Button>
                    </div>
                  </div>
                ) : (
                  <div className="py-4 text-center rounded-[10px] bg-[#F8FAFC] border border-dashed border-[#D5E0EC] space-y-2">
                    <p className="text-xs text-[#667085]">Chưa có bài viết nào được tạo cho từ khóa này.</p>
                    <Button
                      size="sm"
                      onClick={() => {
                        generateArticle.mutate(detailKeyword.id);
                        setDetailKeyword(null);
                      }}
                      disabled={generateArticle.isPending}
                    >
                      <Sparkles className="w-3.5 h-3.5 mr-1.5" />
                      Khởi chạy tạo bài viết AI ngay
                    </Button>
                  </div>
                )}
              </div>

              {/* LSI Keywords list */}
              {detailKeyword.lsi_keywords && detailKeyword.lsi_keywords.length > 0 && (
                <div>
                  <span className="text-xs font-medium text-[#667085]">Từ khóa liên quan (LSI Keywords):</span>
                  <div className="flex flex-wrap gap-1.5 mt-1.5">
                    {detailKeyword.lsi_keywords.map((lsi, idx) => (
                      <span key={idx} className="text-xs px-2.5 py-0.5 rounded-full bg-[#F1F5F9] text-[#172B4D] font-medium">
                        {lsi}
                      </span>
                    ))}
                  </div>
                </div>
              )}
            </div>
          )}

          <DialogFooter className="mt-4">
            <Button variant="outline" size="sm" onClick={() => setDetailKeyword(null)}>
              Đóng
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

export default function KeywordsPage() {
  return (
    <Suspense
      fallback={
        <div className="flex h-60 items-center justify-center">
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-[#2583E9] border-t-transparent" />
        </div>
      }
    >
      <KeywordsPageContent />
    </Suspense>
  );
}
