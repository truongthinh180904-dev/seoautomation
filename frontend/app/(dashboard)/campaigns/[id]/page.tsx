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
import { useCampaign, useCampaignActions, useCampaignStats } from '@/hooks/useCampaigns';
import { useKeywords } from '@/hooks/useKeywords';
import { useTopicClusters } from '@/hooks/useTopicClusters';
import { useArticleActions } from '@/hooks/useArticles';
import KeywordTable from '@/components/features/keywords/KeywordTable';
import CampaignSiloTree from '@/components/features/campaigns/CampaignSiloTree';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';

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
    <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all duration-200 hover:shadow-sm">
      <div className="flex items-center justify-between">
        <p className="text-xs font-medium text-slate-500">{title}</p>
        <div className={cn('p-2 rounded-xl', iconBg)}>
          <Icon className="w-4 h-4" />
        </div>
      </div>
      <p className="mt-2 text-2xl font-bold text-slate-800">{value}</p>
      <p className="mt-1 text-xs text-slate-400">{subtext}</p>
    </div>
  );
}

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
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" />
      </div>
    );
  }

  if (!campaign) {
    return (
      <div className="flex h-[60vh] flex-col items-center justify-center gap-4">
        <div className="text-xl font-bold text-rose-500">Không tìm thấy chiến dịch SEO</div>
        <Link href="/campaigns">
          <Button variant="outline" className="rounded-xl">Quay lại danh sách</Button>
        </Link>
      </div>
    );
  }

  const cadence = campaign.settings?.cadence;

  return (
    <div className="space-y-6">
      {/* Campaign Detail Top Bar */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-start gap-3">
          <Link href="/campaigns">
            <Button variant="ghost" size="icon" className="rounded-2xl hover:bg-slate-100">
              <ArrowLeft className="h-5 w-5 text-slate-600" />
            </Button>
          </Link>
          <div>
            <div className="flex items-center gap-2">
              <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-bold text-blue-700 capitalize">
                {campaign.status}
              </span>
              {campaign.wordpress_site && (
                <span className="text-xs font-medium text-slate-400">{campaign.wordpress_site.name}</span>
              )}
            </div>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900">{campaign.name}</h1>
            <p className="mt-0.5 text-xs text-slate-500">
              {campaign.description || campaign.content_goal || 'Chiến dịch quản lý kế hoạch sản xuất bài viết SEO theo ngày.'}
            </p>
          </div>
        </div>

        {/* Action Controls */}
        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="outline"
            size="sm"
            onClick={handleStart}
            disabled={actions.start.isPending || campaign.status === 'processing'}
            className="rounded-xl text-xs font-semibold hover:bg-slate-50"
          >
            {actions.start.isPending ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <Play className="mr-1.5 h-3.5 w-3.5 text-emerald-600" />}
            Bắt đầu
          </Button>

          <Button
            variant="outline"
            size="sm"
            onClick={handlePause}
            disabled={actions.pause.isPending || campaign.status === 'paused'}
            className="rounded-xl text-xs font-semibold hover:bg-slate-50"
          >
            {actions.pause.isPending ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <Pause className="mr-1.5 h-3.5 w-3.5 text-amber-600" />}
            Tạm dừng
          </Button>

          <Button
            variant="outline"
            size="sm"
            onClick={handleResume}
            disabled={actions.resume.isPending || campaign.status !== 'paused'}
            className="rounded-xl text-xs font-semibold hover:bg-slate-50"
          >
            {actions.resume.isPending ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <RotateCcw className="mr-1.5 h-3.5 w-3.5 text-blue-600" />}
            Tiếp tục
          </Button>

          <Button
            size="sm"
            onClick={handleSendToBulk}
            className="rounded-xl bg-purple-600 hover:bg-purple-700 text-xs font-semibold text-white shadow-xs"
          >
            <Layers className="mr-1.5 h-3.5 w-3.5" />
            Sản xuất Hàng loạt
          </Button>

          <Button
            variant="ghost"
            size="icon"
            onClick={() => refetch()}
            className="rounded-xl border border-slate-200 text-slate-500 hover:text-slate-900"
            title="Làm mới"
          >
            <RefreshCw className="h-4 w-4" />
          </Button>
        </div>
      </div>

      {/* 4 Stat Cards */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <StatCard
          title="Từ khóa trong Campaign"
          value={stats?.keywords.total ?? campaign.keywords_count ?? 0}
          subtext="Từ khóa hạt giống"
          icon={Search}
          iconBg="bg-blue-50 text-blue-600"
        />
        <StatCard
          title="Bài viết AI đã tạo"
          value={stats?.articles.total ?? campaign.articles_count ?? 0}
          subtext="Bài viết được sinh"
          icon={FileText}
          iconBg="bg-purple-50 text-purple-600"
        />
        <StatCard
          title="Đã đăng WordPress"
          value={stats?.articles.published ?? 0}
          subtext="Bài viết online"
          icon={Send}
          iconBg="bg-emerald-50 text-emerald-600"
        />
        <StatCard
          title="Chi phí AI API"
          value={`$${(stats?.cost.ai_cost_usd ?? 0).toFixed(4)}`}
          subtext="Ngân sách API đã tiêu thụ"
          icon={Target}
          iconBg="bg-amber-50 text-amber-600"
        />
      </div>

      {/* Cadence / Daily Publishing Schedule Card */}
      <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div className="flex items-center gap-3.5">
          <div className="p-3 rounded-2xl bg-emerald-50 text-emerald-600">
            <CalendarClock className="w-6 h-6" />
          </div>
          <div>
            <h3 className="text-sm font-bold text-slate-900">Tiến độ Xuất bản theo Ngày (Silo Cadence)</h3>
            {cadence ? (
              <p className="text-xs text-slate-500 mt-0.5">
                Đang xuất bản <strong className="text-emerald-700">{cadence.articles_per_day} bài/ngày</strong>, bắt đầu từ{' '}
                <strong>{cadence.start_date}</strong> (kéo dài trong <strong>{cadence.total_days} ngày</strong>).
              </p>
            ) : (
              <p className="text-xs text-slate-400 mt-0.5">
                Chưa phân chia lịch đăng theo ngày. Bấm nút bên cạnh để tự động chia đều từ khóa.
              </p>
            )}
          </div>
        </div>

        <div className="flex items-center gap-2.5">
          <Button
            size="sm"
            onClick={() => setIsScheduleOpen(true)}
            className="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-semibold text-white shadow-xs"
          >
            <CalendarClock className="w-3.5 h-3.5 mr-1.5" />
            {cadence ? 'Cập nhật Lịch đăng' : 'Phân chia lịch theo ngày'}
          </Button>
        </div>
      </div>

      {/* Interactive Tabs */}
      <Tabs defaultValue="tree" className="space-y-4">
        <div className="rounded-3xl border border-slate-100 bg-white p-2 shadow-xs">
          <TabsList className="bg-transparent p-0 flex flex-wrap gap-2">
            <TabsTrigger
              value="tree"
              className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-blue-600 data-[state=active]:text-white shadow-2xs"
            >
              <FolderTree className="w-3.5 h-3.5 mr-1.5" />
              Sơ đồ Cây Silo Chiến dịch
            </TabsTrigger>
            <TabsTrigger
              value="keywords"
              className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-slate-100 data-[state=active]:text-slate-900"
            >
              <Search className="w-3.5 h-3.5 mr-1.5" />
              Từ khóa trong Chiến dịch ({campaignKeywords.length})
            </TabsTrigger>
            <TabsTrigger
              value="clusters"
              className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-slate-100 data-[state=active]:text-slate-900"
            >
              <Layers className="w-3.5 h-3.5 mr-1.5" />
              Cụm chủ đề Silo ({clusters.length})
            </TabsTrigger>
            <TabsTrigger
              value="progress"
              className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-slate-100 data-[state=active]:text-slate-900"
            >
              <CheckCircle2 className="w-3.5 h-3.5 mr-1.5" />
              Tiến độ bài viết & SEO
            </TabsTrigger>
          </TabsList>
        </div>

        {/* Tab 0: Campaign Silo Tree (Biểu đồ cây Silo trực quan) */}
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
            <span className="text-xs text-slate-500 font-medium">
              Danh sách từ khóa được gán vào chiến dịch này:
            </span>
            <Link href={`/keywords/research?campaign_id=${campaign.id}`}>
              <Button size="sm" variant="outline" className="rounded-xl text-xs font-semibold hover:bg-slate-50">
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
            <span className="text-xs text-slate-500 font-medium">
              Các cụm chủ đề Silo có liên kết với website của chiến dịch:
            </span>
            <Link href="/keywords/clusters">
              <Button size="sm" variant="outline" className="rounded-xl text-xs font-semibold hover:bg-slate-50">
                <Plus className="w-3.5 h-3.5 mr-1" />
                Quản lý Cụm chủ đề
              </Button>
            </Link>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {clusters.map((cluster) => (
              <div key={cluster.id} className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
                <div className="flex items-center justify-between">
                  <span className="text-[10px] font-bold text-purple-600 uppercase tracking-wide">Cụm chủ đề Silo</span>
                  <span className="text-xs font-semibold text-slate-800">{cluster.total_search_volume.toLocaleString()} vol</span>
                </div>
                <h4 className="text-sm font-bold text-slate-900 mt-1">{cluster.name}</h4>
                <p className="text-xs text-slate-500 mt-1 line-clamp-2">{cluster.description || 'Cụm nội dung bao phủ intent.'}</p>

                <div className="mt-3 p-2.5 rounded-xl bg-blue-50/70 border border-blue-100 text-xs font-bold text-blue-900">
                  Pillar: {cluster.pillar_keyword?.keyword || cluster.name}
                </div>

                <div className="mt-3 text-xs text-slate-500">
                  {cluster.keywords?.length || 0} bài viết vệ tinh
                </div>
              </div>
            ))}

            {clusters.length === 0 && (
              <div className="p-8 text-center bg-white rounded-3xl border border-dashed border-slate-200 col-span-3">
                <p className="text-xs text-slate-400">Chưa có Cụm chủ đề nào cho website này.</p>
              </div>
            )}
          </div>
        </TabsContent>

        {/* Tab 3: Progress & Coverage */}
        <TabsContent value="progress" className="space-y-4">
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs lg:col-span-2">
              <h3 className="text-sm font-bold text-slate-900">Tiến độ bài viết theo trạng thái</h3>
              <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                  ['Review (Chờ duyệt)', stats?.articles.in_review ?? 0, 'text-blue-600', 'bg-blue-50'],
                  ['Approved (Đã duyệt)', stats?.articles.approved ?? 0, 'text-emerald-600', 'bg-emerald-50'],
                  ['Published (Đã đăng)', stats?.articles.published ?? 0, 'text-teal-600', 'bg-teal-50'],
                  ['Failed (Lỗi)', stats?.articles.failed ?? 0, 'text-rose-600', 'bg-rose-50'],
                ].map(([label, value, color, bg]) => (
                  <div key={label as string} className={cn('rounded-2xl p-4 border border-slate-100', bg as string)}>
                    <div className="text-[11px] font-semibold text-slate-500">{label as string}</div>
                    <div className={cn('mt-1 text-2xl font-black', color as string)}>{value as number}</div>
                  </div>
                ))}
              </div>
            </div>

            <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
              <h3 className="text-sm font-bold text-slate-900">Độ phủ SEO Chiến dịch</h3>
              <div className="mt-4 space-y-4">
                <div>
                  <div className="mb-1.5 flex justify-between text-xs font-semibold text-slate-600">
                    <span className="flex items-center gap-1.5"><ImageIcon className="h-3.5 w-3.5 text-blue-600" /> Media Images</span>
                    <span>{stats?.coverage.media_percent ?? 0}%</span>
                  </div>
                  <div className="h-2 rounded-full bg-slate-100">
                    <div className="h-2 rounded-full bg-blue-600 transition-all duration-500" style={{ width: `${stats?.coverage.media_percent ?? 0}%` }} />
                  </div>
                </div>

                <div>
                  <div className="mb-1.5 flex justify-between text-xs font-semibold text-slate-600">
                    <span>Internal Links (SILO)</span>
                    <span>{stats?.coverage.internal_links_percent ?? 0}%</span>
                  </div>
                  <div className="h-2 rounded-full bg-slate-100">
                    <div className="h-2 rounded-full bg-emerald-500 transition-all duration-500" style={{ width: `${stats?.coverage.internal_links_percent ?? 0}%` }} />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </TabsContent>
      </Tabs>

      {/* Schedule Cadence Modal */}
      <Dialog open={isScheduleOpen} onOpenChange={setIsScheduleOpen}>
        <DialogContent className="sm:max-w-md rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-base font-bold flex items-center gap-2">
              <CalendarClock className="w-4 h-4 text-emerald-600" />
              Lập lịch Đăng bài Hàng ngày cho Campaign
            </DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Tự động phân bổ lịch đăng đều đặn cho {campaignKeywords.length} từ khóa trong chiến dịch.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div>
              <label className="text-xs font-semibold text-slate-700">Ngày bắt đầu đăng bài</label>
              <Input
                type="date"
                value={startDate}
                onChange={(e) => setStartDate(e.target.value)}
                className="mt-1 rounded-xl text-xs"
              />
            </div>

            <div>
              <label className="text-xs font-semibold text-slate-700">Mục tiêu số bài / ngày</label>
              <select
                value={articlesPerDay}
                onChange={(e) => setArticlesPerDay(Number(e.target.value))}
                className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium outline-none"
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
                className="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
              />
              <div className="text-xs">
                <span className="font-semibold text-slate-800">Ưu tiên xuất bản bài Trụ cột (Pillar) trước</span>
                <p className="text-[11px] text-slate-400">
                  Xếp lịch các bài viết Pillar lên đầu để tạo cấu trúc nền móng trước khi đăng các bài vệ tinh.
                </p>
              </div>
            </label>

            <div className="p-3 bg-slate-50 rounded-2xl border border-slate-100 text-xs text-slate-600 space-y-1">
              <div className="flex justify-between font-medium">
                <span>Tổng từ khóa sẽ xếp lịch:</span>
                <span className="font-bold text-slate-900">{campaignKeywords.length} bài</span>
              </div>
              <div className="flex justify-between font-medium">
                <span>Thời gian hoàn tất dự kiến:</span>
                <span className="font-bold text-emerald-600">
                  {Math.ceil(campaignKeywords.length / articlesPerDay)} ngày
                </span>
              </div>
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" size="sm" onClick={() => setIsScheduleOpen(false)} className="rounded-xl text-xs">
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleApplySchedule}
              disabled={actions.scheduleKeywords.isPending || !startDate}
              className="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs text-white font-semibold"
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
