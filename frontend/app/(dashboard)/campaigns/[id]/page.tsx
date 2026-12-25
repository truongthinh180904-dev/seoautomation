"use client";

import { useParams, useRouter } from 'next/navigation';
import Link from 'next/link';
import { useState } from 'react';
import {
  ArrowLeft,
  FileText,
  Image as ImageIcon,
  Loader2,
  Pause,
  Play,
  RotateCcw,
  Search,
  Send,
  Target,
  RefreshCw,
  CalendarClock,
  Layers,
  Sparkles,
  CheckCircle2,
  Clock,
  ExternalLink,
  Plus,
  FolderTree,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter } from '@/components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { PageHeader } from '@/components/shared/PageHeader';
import { StatCard } from '@/components/shared/StatCard';
import { useCampaign, useCampaignActions, useCampaignStats } from '@/hooks/useCampaigns';
import { useKeywords } from '@/hooks/useKeywords';
import { useTopicClusters } from '@/hooks/useTopicClusters';
import { useArticleActions } from '@/hooks/useArticles';
import KeywordTable from '@/components/features/keywords/KeywordTable';
import CampaignSiloTree from '@/components/features/campaigns/CampaignSiloTree';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';

export default function CampaignDetailPage() {
  const router = useRouter();
  const { id } = useParams();
  const campaignId = Number(id);

  const { data: campaignResponse, isLoading, refetch } = useCampaign(campaignId);
  const { data: stats } = useCampaignStats(campaignId);
  const actions = useCampaignActions(campaignId);
  const { generateArticle } = useArticleActions();
  const campaign = campaignResponse?.data;

  // Keywords in this campaign
  const { data: keywordsData, isLoading: isLoadingKeywords } = useKeywords({
    campaign_id: campaignId,
    page: 1,
    per_page: 50,
  });
  const campaignKeywords: Keyword[] = keywordsData?.data || [];

  // Clusters for website
  const { data: clusters = [] } = useTopicClusters({
    website_id: campaign?.website_id,
  });

  // Schedule Cadence Modal State
  const [isScheduleOpen, setIsScheduleOpen] = useState(false);
  const [startDate, setStartDate] = useState(new Date().toISOString().slice(0, 10));
  const [articlesPerDay, setArticlesPerDay] = useState(2);
  const [prioritizePillars, setPrioritizePillars] = useState(true);

  const handleStart = () => {
    actions.start.mutate(undefined, {
      onSuccess: () => toast.success('Đã khởi chạy chiến dịch SEO!'),
      onError: (err) => toast.error(err instanceof Error ? err.message : 'Không thể khởi chạy chiến dịch'),
    });
  };

  const handlePause = () => {
    actions.pause.mutate(undefined, {
      onSuccess: () => toast.info('Đã tạm dừng chiến dịch SEO.'),
      onError: (err) => toast.error(err instanceof Error ? err.message : 'Không thể tạm dừng chiến dịch'),
    });
  };

  const handleResume = () => {
    actions.resume.mutate(undefined, {
      onSuccess: () => toast.success('Đã tiếp tục chiến dịch SEO.'),
      onError: (err) => toast.error(err instanceof Error ? err.message : 'Không thể tiếp tục chiến dịch'),
    });
  };

  const handleApplySchedule = async () => {
    if (!startDate) {
      toast.error('Vui lòng chọn ngày bắt đầu.');
      return;
    }

    try {
      await actions.scheduleKeywords.mutateAsync({
        start_date: startDate,
        articles_per_day: articlesPerDay,
        prioritize_pillars: prioritizePillars,
      });
      toast.success('Đã phân chia lịch đăng bài hàng ngày thành công!');
      setIsScheduleOpen(false);
      refetch();
    } catch (err: unknown) {
      toast.error(err instanceof Error ? err.message : 'Không thể phân chia lịch đăng');
    }
  };

  const handleSendToBulk = () => {
    if (campaignKeywords.length === 0) {
      toast.error('Chiến dịch chưa có từ khóa nào để sản xuất.');
      return;
    }

    const kwTexts = campaignKeywords.map((k) => k.keyword);
    sessionStorage.setItem('bulk_generator_prefill', JSON.stringify(kwTexts));
    sessionStorage.setItem('bulk_generator_campaign_id', String(campaignId));
    toast.success(`Đã chuyển ${kwTexts.length} từ khóa sang module Sản xuất hàng loạt!`);
    router.push('/bulk-generator');
  };

  if (isLoading) {
    return (
      <div className="flex h-[60vh] items-center justify-center">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-[#2583E9] border-t-transparent" />
      </div>
    );
  }

  if (!campaign) {
    return (
      <div className="flex h-[60vh] flex-col items-center justify-center gap-4">
        <div className="text-xl font-semibold text-[#E35D5B]">Không tìm thấy chiến dịch SEO</div>
        <Link href="/campaigns">
          <Button variant="outline">Quay lại danh sách</Button>
        </Link>
      </div>
    );
  }

  const cadence = campaign.settings?.cadence;

  return (
    <div className="space-y-6">
      {/* Campaign Detail Top Bar */}
      <PageHeader
        title={campaign.name}
        description={campaign.description || campaign.content_goal || 'Chiến dịch quản lý kế hoạch sản xuất bài viết SEO theo ngày.'}
        badge={
          <div className="flex items-center gap-2">
            <span className="rounded-full bg-[#EAF3FF] px-2.5 py-0.5 text-[11px] font-medium text-[#2583E9] capitalize">
              {campaign.status}
            </span>
            {campaign.wordpress_site && (
              <span className="text-xs font-medium text-[#98A2B3]">{campaign.wordpress_site.name}</span>
            )}
          </div>
        }
        actions={
          <>
            <Link href="/campaigns">
              <Button variant="outline" size="sm">
                <ArrowLeft className="h-3.5 w-3.5 mr-1" />
                Danh sách
              </Button>
            </Link>

            <Button
              variant="outline"
              size="sm"
              onClick={handleStart}
              disabled={actions.start.isPending || campaign.status === 'processing'}
            >
              {actions.start.isPending ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <Play className="mr-1.5 h-3.5 w-3.5 text-[#16A36A]" />}
              Bắt đầu
            </Button>

            <Button
              variant="outline"
              size="sm"
              onClick={handlePause}
              disabled={actions.pause.isPending || campaign.status === 'paused'}
            >
              {actions.pause.isPending ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <Pause className="mr-1.5 h-3.5 w-3.5 text-[#E9A23B]" />}
              Tạm dừng
            </Button>

            <Button
              variant="outline"
              size="sm"
              onClick={handleResume}
              disabled={actions.resume.isPending || campaign.status !== 'paused'}
            >
              {actions.resume.isPending ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <RotateCcw className="mr-1.5 h-3.5 w-3.5 text-[#2583E9]" />}
              Tiếp tục
            </Button>

            <Button size="sm" onClick={handleSendToBulk}>
              <Layers className="mr-1.5 h-3.5 w-3.5" />
              Sản xuất Hàng loạt
            </Button>

            <Button
              variant="outline"
              size="icon-sm"
              onClick={() => refetch()}
              title="Làm mới"
            >
              <RefreshCw className="h-3.5 w-3.5" />
            </Button>
          </>
        }
      />

      {/* 4 Stat Cards */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <StatCard
          title="Từ khóa trong Campaign"
          value={stats?.keywords.total ?? campaign.keywords_count ?? 0}
          description="Từ khóa hạt giống"
          icon={Search}
          tone="primary"
        />
        <StatCard
          title="Bài viết AI đã tạo"
          value={stats?.articles.total ?? campaign.articles_count ?? 0}
          description="Bài viết được sinh"
          icon={FileText}
          tone="neutral"
        />
        <StatCard
          title="Đã đăng WordPress"
          value={stats?.articles.published ?? 0}
          description="Bài viết online"
          icon={Send}
          tone="success"
        />
        <StatCard
          title="Chi phí AI API"
          value={`$${(stats?.cost.ai_cost_usd ?? 0).toFixed(4)}`}
          description="Ngân sách API đã tiêu thụ"
          icon={Target}
          tone="warning"
        />
      </div>

      {/* Cadence / Daily Publishing Schedule Card */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div className="flex items-center gap-3.5">
          <div className="p-2.5 rounded-[10px] bg-[#ECFDF5] text-[#16A36A]">
            <CalendarClock className="w-5 h-5" />
          </div>
          <div>
            <h3 className="text-sm font-semibold text-[#172B4D]">Tiến độ Xuất bản theo Ngày (Silo Cadence)</h3>
            {cadence ? (
              <p className="text-xs text-[#667085] mt-0.5">
                Đang xuất bản <strong className="text-[#16A36A]">{cadence.articles_per_day} bài/ngày</strong>, bắt đầu từ{' '}
                <strong className="text-[#172B4D]">{cadence.start_date}</strong> (kéo dài trong <strong className="text-[#172B4D]">{cadence.total_days} ngày</strong>).
              </p>
            ) : (
              <p className="text-xs text-[#98A2B3] mt-0.5">
                Chưa phân chia lịch đăng theo ngày. Bấm nút bên cạnh để tự động chia đều từ khóa.
              </p>
            )}
          </div>
        </div>

        <div className="flex items-center gap-2.5">
          <Button
            size="sm"
            variant="secondary"
            onClick={() => setIsScheduleOpen(true)}
          >
            <CalendarClock className="w-3.5 h-3.5 mr-1.5" />
            {cadence ? 'Cập nhật Lịch đăng' : 'Phân chia lịch theo ngày'}
          </Button>
        </div>
      </div>

      {/* Interactive Tabs */}
      <Tabs defaultValue="tree" className="space-y-4">
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-2 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <TabsList className="bg-transparent p-0 flex flex-wrap gap-1.5">
            <TabsTrigger
              value="tree"
              className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
            >
              <FolderTree className="w-3.5 h-3.5 mr-1.5" />
              Sơ đồ Cây Silo Chiến dịch
            </TabsTrigger>
            <TabsTrigger
              value="keywords"
              className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
            >
              <Search className="w-3.5 h-3.5 mr-1.5" />
              Từ khóa trong Chiến dịch ({campaignKeywords.length})
            </TabsTrigger>
            <TabsTrigger
              value="clusters"
              className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
            >
              <Layers className="w-3.5 h-3.5 mr-1.5" />
              Cụm chủ đề Silo ({clusters.length})
            </TabsTrigger>
            <TabsTrigger
              value="progress"
              className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
            >
              <CheckCircle2 className="w-3.5 h-3.5 mr-1.5" />
              Tiến độ bài viết & SEO
            </TabsTrigger>
          </TabsList>
        </div>

        {/* Tab 0: Campaign Silo Tree */}
        <TabsContent value="tree" className="space-y-3">
          <CampaignSiloTree
            campaign={{
              id: campaign.id,
              name: campaign.name,
              status: campaign.status,
              settings: campaign.settings,
            }}
            keywords={campaignKeywords}
            clusters={clusters}
            onGenerateArticle={(kwId) => generateArticle.mutate(kwId)}
            onSendToBulk={(kwList) => {
              sessionStorage.setItem('bulk_generator_prefill', JSON.stringify(kwList));
              sessionStorage.setItem('bulk_generator_campaign_id', String(campaign.id));
              toast.success(`Đã chuyển ${kwList.length} từ khóa sang Sản xuất hàng loạt!`);
              router.push('/bulk-generator');
            }}
            isGeneratingArticle={generateArticle.isPending}
          />
        </TabsContent>

        {/* Tab 1: Keywords Table */}
        <TabsContent value="keywords" className="space-y-3">
          <div className="flex items-center justify-between px-1">
            <span className="text-xs text-[#667085] font-medium">
              Danh sách từ khóa được gán vào chiến dịch này:
            </span>
            <Link href={`/keywords/research?campaign_id=${campaign.id}`}>
              <Button size="sm" variant="outline">
                <Plus className="w-3.5 h-3.5 mr-1" />
                Khám phá thêm từ khóa
              </Button>
            </Link>
          </div>

          <KeywordTable
            keywords={campaignKeywords}
            isLoading={isLoadingKeywords}
            selectedIds={[]}
            onToggleSelectAll={() => {}}
            onToggleSelect={() => {}}
            onGenerateArticle={(id) => generateArticle.mutate(id)}
            isGeneratingArticle={generateArticle.isPending}
          />
        </TabsContent>

        {/* Tab 2: Clusters */}
        <TabsContent value="clusters" className="space-y-4">
          <div className="flex items-center justify-between px-1">
            <span className="text-xs text-[#667085] font-medium">
              Các cụm chủ đề Silo có liên kết với website của chiến dịch:
            </span>
            <Link href="/keywords/clusters">
              <Button size="sm" variant="outline">
                <Plus className="w-3.5 h-3.5 mr-1" />
                Quản lý Cụm chủ đề
              </Button>
            </Link>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {clusters.map((cluster) => (
              <div key={cluster.id} className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
                <div className="flex items-center justify-between">
                  <span className="text-[10px] font-semibold text-[#2583E9] uppercase tracking-wide">Cụm chủ đề Silo</span>
                  <span className="text-xs font-semibold text-[#172B4D]">{cluster.total_search_volume.toLocaleString()} vol</span>
                </div>
                <h4 className="text-sm font-semibold text-[#172B4D] mt-1">{cluster.name}</h4>
                <p className="text-xs text-[#667085] mt-1 line-clamp-2">{cluster.description || 'Cụm nội dung bao phủ intent.'}</p>

                <div className="mt-3 p-2.5 rounded-[10px] bg-[#EAF3FF]/60 border border-[#2583E9]/20 text-xs font-semibold text-[#172B4D]">
                  Pillar: {cluster.pillar_keyword?.keyword || cluster.name}
                </div>

                <div className="mt-3 text-xs text-[#667085]">
                  {cluster.keywords?.length || 0} bài viết vệ tinh
                </div>
              </div>
            ))}

            {clusters.length === 0 && (
              <div className="p-8 text-center bg-white rounded-[14px] border border-dashed border-[#D5E0EC] col-span-3">
                <p className="text-xs text-[#98A2B3]">Chưa có Cụm chủ đề nào cho website này.</p>
              </div>
            )}
          </div>
        </TabsContent>

        {/* Tab 3: Progress & Coverage */}
        <TabsContent value="progress" className="space-y-4">
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] lg:col-span-2">
              <h3 className="text-sm font-semibold text-[#172B4D]">Tiến độ bài viết theo trạng thái</h3>
              <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                  ['Review (Chờ duyệt)', stats?.articles.in_review ?? 0, 'text-[#2583E9]', 'bg-[#EAF3FF]/60 border-[#2583E9]/15'],
                  ['Approved (Đã duyệt)', stats?.articles.approved ?? 0, 'text-[#16A36A]', 'bg-[#ECFDF5] border-[#A7F3D0]'],
                  ['Published (Đã đăng)', stats?.articles.published ?? 0, 'text-[#16A36A]', 'bg-[#F8FAFC] border-[#E8EDF3]'],
                  ['Failed (Lỗi)', stats?.articles.failed ?? 0, 'text-[#E35D5B]', 'bg-[#FEF2F2] border-[#FECACA]/60'],
                ].map(([label, value, color, bg]) => (
                  <div key={label as string} className={cn('rounded-[12px] p-4 border', bg as string)}>
                    <div className="text-[11px] font-medium text-[#667085]">{label as string}</div>
                    <div className={cn('mt-1 text-2xl font-semibold', color as string)}>{value as number}</div>
                  </div>
                ))}
              </div>
            </div>

            <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
              <h3 className="text-sm font-semibold text-[#172B4D]">Độ phủ SEO Chiến dịch</h3>
              <div className="mt-4 space-y-4">
                <div>
                  <div className="mb-1.5 flex justify-between text-xs font-medium text-[#667085]">
                    <span className="flex items-center gap-1.5"><ImageIcon className="h-3.5 w-3.5 text-[#2583E9]" /> Media Images</span>
                    <span className="font-semibold text-[#172B4D]">{stats?.coverage.media_percent ?? 0}%</span>
                  </div>
                  <div className="h-2 rounded-full bg-[#F1F5F9]">
                    <div className="h-2 rounded-full bg-[#2583E9] transition-all duration-500" style={{ width: `${stats?.coverage.media_percent ?? 0}%` }} />
                  </div>
                </div>

                <div>
                  <div className="mb-1.5 flex justify-between text-xs font-medium text-[#667085]">
                    <span>Internal Links (SILO)</span>
                    <span className="font-semibold text-[#172B4D]">{stats?.coverage.internal_links_percent ?? 0}%</span>
                  </div>
                  <div className="h-2 rounded-full bg-[#F1F5F9]">
                    <div className="h-2 rounded-full bg-[#16A36A] transition-all duration-500" style={{ width: `${stats?.coverage.internal_links_percent ?? 0}%` }} />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </TabsContent>
      </Tabs>

      {/* Schedule Cadence Modal */}
      <Dialog open={isScheduleOpen} onOpenChange={setIsScheduleOpen}>
        <DialogContent className="sm:max-w-md rounded-[16px] border-[#E8EDF3]">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
              <CalendarClock className="w-4 h-4 text-[#16A36A]" />
              Lập lịch Đăng bài Hàng ngày cho Campaign
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Tự động phân bổ lịch đăng đều đặn cho {campaignKeywords.length} từ khóa trong chiến dịch.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div>
              <label className="text-xs font-medium text-[#172B4D]">Ngày bắt đầu đăng bài</label>
              <Input
                type="date"
                value={startDate}
                onChange={(e) => setStartDate(e.target.value)}
                className="mt-1 text-xs"
              />
            </div>

            <div>
              <label className="text-xs font-medium text-[#172B4D]">Mục tiêu số bài / ngày</label>
              <select
                value={articlesPerDay}
                onChange={(e) => setArticlesPerDay(Number(e.target.value))}
                className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
              >
                <option value={1}>1 bài / ngày</option>
                <option value={2}>2 bài / ngày (Khuyên dùng)</option>
                <option value={3}>3 bài / ngày</option>
                <option value={5}>5 bài / ngày</option>
              </select>
            </div>

            <label className="flex items-start gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={prioritizePillars}
                onChange={(e) => setPrioritizePillars(e.target.checked)}
                className="mt-0.5 w-4 h-4 rounded border-[#D0D9E4] text-[#2583E9] focus:ring-[#2583E9]"
              />
              <div className="text-xs">
                <span className="font-medium text-[#172B4D]">Ưu tiên xuất bản bài Trụ cột (Pillar) trước</span>
                <p className="text-[11px] text-[#98A2B3]">
                  Xếp lịch các bài viết Pillar lên đầu để tạo cấu trúc nền móng trước khi đăng các bài vệ tinh.
                </p>
              </div>
            </label>

            <div className="p-3.5 bg-[#F8FAFC] rounded-[12px] border border-[#E8EDF3] text-xs text-[#667085] space-y-1">
              <div className="flex justify-between font-medium">
                <span>Tổng từ khóa sẽ xếp lịch:</span>
                <span className="font-semibold text-[#172B4D]">{campaignKeywords.length} bài</span>
              </div>
              <div className="flex justify-between font-medium">
                <span>Thời gian hoàn tất dự kiến:</span>
                <span className="font-semibold text-[#16A36A]">
                  {Math.ceil(campaignKeywords.length / articlesPerDay)} ngày
                </span>
              </div>
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsScheduleOpen(false)}>
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleApplySchedule}
              disabled={actions.scheduleKeywords.isPending || !startDate}
            >
              {actions.scheduleKeywords.isPending ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : null}
              Bắt đầu phân bổ lịch
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
