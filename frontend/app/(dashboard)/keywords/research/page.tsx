"use client";

import { Suspense, useMemo, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import {
  Search,
  Sparkles,
  Layers,
  FolderPlus,
  ArrowUpDown,
  CheckCircle2,
  AlertCircle,
  Loader2,
  Coins,
  Filter,
  Check,
  Target,
  Network,
  CalendarClock,
  BarChart3,
  TrendingUp,
  FileText,
  Calendar,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter, DialogDescription } from '@/components/ui/dialog';
import { toast } from 'sonner';
import {
  useKeywordResearch,
  useKeywordCluster,
  useSaveKeywordsToCampaign,
  type ResearchedKeyword,
  type KeywordCluster,
  type SearchIntent,
} from '@/hooks/useKeywordResearch';
import { useCampaigns } from '@/hooks/useCampaigns';
import { useWebsites } from '@/hooks/useWebsites';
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

const INTENT_MAP: Record<SearchIntent, { label: string; bg: string; text: string }> = {
  informational: { label: 'Thông tin', bg: 'bg-blue-50', text: 'text-blue-700' },
  commercial: { label: 'Thương mại', bg: 'bg-purple-50', text: 'text-purple-700' },
  transactional: { label: 'Giao dịch', bg: 'bg-emerald-50', text: 'text-emerald-700' },
  navigational: { label: 'Điều hướng', bg: 'bg-amber-50', text: 'text-amber-700' },
};

function KeywordResearchContent() {
  const searchParams = useSearchParams();
  const initialQuery = searchParams.get('q') || '';
  const initialCampaignId = Number(searchParams.get('campaign_id')) || undefined;

  // Search parameters state
  const [query, setQuery] = useState(initialQuery);
  const [language, setLanguage] = useState<'vi' | 'en'>('vi');
  const [limit, setLimit] = useState<number>(50);

  // Results state
  const [keywords, setKeywords] = useState<ResearchedKeyword[]>([]);
  const [clusters, setClusters] = useState<KeywordCluster[]>([]);
  const [activeTab, setActiveTab] = useState<'table' | 'clusters'>('table');
  const [selectedKeywords, setSelectedKeywords] = useState<Set<string>>(new Set());

  // Filter & Sort state
  const [intentFilter, setIntentFilter] = useState<string>('all');
  const [difficultyFilter, setDifficultyFilter] = useState<string>('all');
  const [filterSearch, setFilterSearch] = useState<string>('');
  const [sortBy, setSortBy] = useState<'volume_desc' | 'volume_asc' | 'diff_asc' | 'diff_desc'>('volume_desc');

  // Save Dialog state
  const [isSaveOpen, setIsSaveOpen] = useState(false);
  const [campaignMode, setCampaignMode] = useState<'existing' | 'new'>('existing');
  const [targetCampaignId, setTargetCampaignId] = useState<number | undefined>(initialCampaignId);
  const [newCampaignName, setNewCampaignName] = useState('');
  const [autoCreateClusters, setAutoCreateClusters] = useState(true);
  const [distributeSchedule, setDistributeSchedule] = useState(true);
  const [scheduleArticlesPerDay, setScheduleArticlesPerDay] = useState(2);
  const [scheduleStartDate, setScheduleStartDate] = useState(new Date().toISOString().slice(0, 10));

  // React Query Hooks
  const researchMutation = useKeywordResearch();
  const clusterMutation = useKeywordCluster();
  const saveMutation = useSaveKeywordsToCampaign();
  const { data: campaignsData } = useCampaigns({ page: 1 });
  const { data: websitesList } = useWebsites();

  const campaignsList = campaignsData?.data || [];

  // Handle Search Execution
  const handleResearch = async (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = query.trim();
    if (!trimmed) {
      toast.error('Vui lòng nhập từ khóa hạt giống (Seed Keyword)');
      return;
    }

    try {
      const result = await researchMutation.mutateAsync({
        query: trimmed,
        language,
        country: language === 'vi' ? 'vn' : 'us',
        limit,
        campaign_id: targetCampaignId,
      });

      setKeywords(result.keywords);
      setSelectedKeywords(new Set(result.keywords.map((k) => k.keyword)));
      setClusters([]);
      setActiveTab('table');
      toast.success(`Đã tìm thấy ${result.total_keywords} từ khóa liên quan (-${result.credits_deducted} credits)`);
    } catch (err: unknown) {
      const errMsg = err instanceof Error ? err.message : 'Có lỗi xảy ra khi nghiên cứu từ khóa';
      toast.error(errMsg);
    }
  };

  // Handle Clustering Execution
  const handleCluster = async () => {
    if (keywords.length < 2) {
      toast.error('Cần ít nhất 2 từ khóa để thực hiện gom cụm semantic');
      return;
    }

    try {
      const result = await clusterMutation.mutateAsync({
        keywords,
        language,
      });

      setClusters(result.clusters);
      setActiveTab('clusters');
      toast.success(`Đã gom thành công ${result.total_clusters} cụm chủ đề semantic`);
    } catch (err: unknown) {
      const errMsg = err instanceof Error ? err.message : 'Có lỗi xảy ra khi gom cụm từ khóa';
      toast.error(errMsg);
    }
  };

  // Selection helpers
  const handleToggleSelectAll = (filteredList: ResearchedKeyword[]) => {
    if (selectedKeywords.size === filteredList.length && filteredList.length > 0) {
      setSelectedKeywords(new Set());
    } else {
      setSelectedKeywords(new Set(filteredList.map((k) => k.keyword)));
    }
  };

  const handleToggleSelectOne = (keywordName: string) => {
    const next = new Set(selectedKeywords);
    if (next.has(keywordName)) {
      next.delete(keywordName);
    } else {
      next.add(keywordName);
    }
    setSelectedKeywords(next);
  };

  // Handle Save to Campaign & Topic Cluster
  const handleSaveToCampaign = async () => {
    const selectedList = keywords.filter((k) => selectedKeywords.has(k.keyword));
    if (selectedList.length === 0) {
      toast.error('Vui lòng chọn ít nhất 1 từ khóa để lưu');
      return;
    }

    if (campaignMode === 'new' && !newCampaignName.trim()) {
      toast.error('Vui lòng nhập tên Chiến dịch mới');
      return;
    }

    try {
      const payload = {
        keywords: selectedList,
        campaign_id: campaignMode === 'existing' ? targetCampaignId : undefined,
        new_campaign_name: campaignMode === 'new' ? newCampaignName.trim() : undefined,
        auto_create_clusters: autoCreateClusters,
        distribute_schedule: distributeSchedule,
        articles_per_day: scheduleArticlesPerDay,
        start_date: scheduleStartDate,
      };

      const result = await saveMutation.mutateAsync(payload);

      setIsSaveOpen(false);
      toast.success(`Đã lưu thành công ${result.saved_count} từ khóa vào Chiến dịch và Cụm chủ đề!`);
    } catch (err: unknown) {
      const errMsg = err instanceof Error ? err.message : 'Không thể lưu từ khóa vào chiến dịch';
      toast.error(errMsg);
    }
  };

  // Filtered and Sorted Keywords
  const filteredKeywords = useMemo(() => {
    return keywords
      .filter((kw) => {
        if (intentFilter !== 'all' && kw.search_intent !== intentFilter) return false;
        if (difficultyFilter === 'easy' && kw.difficulty > 30) return false;
        if (difficultyFilter === 'medium' && (kw.difficulty <= 30 || kw.difficulty > 60)) return false;
        if (difficultyFilter === 'hard' && kw.difficulty <= 60) return false;
        if (filterSearch.trim() && !kw.keyword.toLowerCase().includes(filterSearch.toLowerCase())) {
          return false;
        }
        return true;
      })
      .sort((a, b) => {
        if (sortBy === 'volume_desc') return b.search_volume - a.search_volume;
        if (sortBy === 'volume_asc') return a.search_volume - b.search_volume;
        if (sortBy === 'diff_asc') return a.difficulty - b.difficulty;
        if (sortBy === 'diff_desc') return b.difficulty - a.difficulty;
        return 0;
      });
  }, [keywords, intentFilter, difficultyFilter, filterSearch, sortBy]);

  // Aggregate stats
  const totalVolume = useMemo(() => keywords.reduce((sum, k) => sum + (k.search_volume || 0), 0), [keywords]);
  const avgDifficulty = useMemo(() => {
    if (keywords.length === 0) return 0;
    const sum = keywords.reduce((s, k) => s + (k.difficulty || 0), 0);
    return Math.round(sum / keywords.length);
  }, [keywords]);

  return (
    <div className="space-y-6">
      {/* Page Header */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 flex items-center gap-2">
            <Sparkles className="w-5 h-5 text-blue-600" />
            Khám phá & Gom cụm Từ khóa AI
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Khai phá từ khóa liên quan, phân loại Intent, kiến tạo cụm chủ đề Silo và đẩy thẳng vào Chiến dịch xuất bản.
          </p>
        </div>

        <div className="flex items-center gap-2">
          <Badge variant="secondary" className="bg-amber-50 text-amber-800 border-amber-200 text-xs px-3 py-1 font-semibold">
            <Coins className="w-3.5 h-3.5 text-amber-600 mr-1.5" />
            Phí nghiên cứu: 2 Credits / đợt
          </Badge>
        </div>
      </div>

      {/* Hero Search Box Card */}
      <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
        <form onSubmit={handleResearch} className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative flex-1">
            <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
            <Input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Nhập từ khóa hạt giống (VD: bọc răng sứ, niềng răng trong suốt, dán sứ veneer...)"
              className="pl-10 h-10 rounded-2xl text-xs font-medium border-slate-200 bg-slate-50/60 focus:bg-white"
              disabled={researchMutation.isPending}
            />
          </div>

          <div className="flex items-center gap-2">
            <select
              value={language}
              onChange={(e) => setLanguage(e.target.value as 'vi' | 'en')}
              className="h-10 rounded-2xl border border-slate-200 bg-slate-50/60 px-3 text-xs font-medium focus:bg-white outline-none"
              disabled={researchMutation.isPending}
            >
              <option value="vi">Tiếng Việt (VN)</option>
              <option value="en">English (US)</option>
            </select>

            <select
              value={limit}
              onChange={(e) => setLimit(Number(e.target.value))}
              className="h-10 rounded-2xl border border-slate-200 bg-slate-50/60 px-3 text-xs font-medium focus:bg-white outline-none"
              disabled={researchMutation.isPending}
            >
              <option value={25}>25 từ khóa</option>
              <option value={50}>50 từ khóa</option>
              <option value={100}>100 từ khóa</option>
            </select>

            <Button
              type="submit"
              disabled={researchMutation.isPending || !query.trim()}
              className="h-10 px-5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
            >
              {researchMutation.isPending ? (
                <>
                  <Loader2 className="w-3.5 h-3.5 mr-1.5 animate-spin" />
                  Đang phân tích...
                </>
              ) : (
                <>
                  <Search className="w-3.5 h-3.5 mr-1.5" />
                  Khám phá
                </>
              )}
            </Button>
          </div>
        </form>
      </div>

      {/* Aggregate Overview Stat Cards if results exist */}
      {keywords.length > 0 && (
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <StatCard
            title="Từ khóa tìm thấy"
            value={keywords.length}
            subtext="Gợi ý liên quan từ Google"
            icon={Search}
            iconBg="bg-blue-50 text-blue-600"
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
            subtext={avgDifficulty <= 30 ? 'Dễ cạnh tranh' : avgDifficulty <= 60 ? 'Mức độ vừa' : 'Cạnh tranh cao'}
            icon={BarChart3}
            iconBg="bg-amber-50 text-amber-600"
          />
          <StatCard
            title="Cụm chủ đề Silo"
            value={clusters.length > 0 ? clusters.length : 'Chưa gom cụm'}
            subtext="Phân nhóm semantic"
            icon={Layers}
            iconBg="bg-purple-50 text-purple-600"
          />
        </div>
      )}

      {/* Results Workspace */}
      {keywords.length > 0 && (
        <div className="space-y-4">
          {/* Action Toolbar & Switcher */}
          <div className="rounded-3xl border border-slate-100 bg-white p-3.5 shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
            {/* View switcher */}
            <div className="flex items-center gap-1.5 bg-slate-100 p-1 rounded-2xl">
              <button
                type="button"
                onClick={() => setActiveTab('table')}
                className={cn(
                  'px-3.5 py-1.5 text-xs font-semibold rounded-xl transition-all',
                  activeTab === 'table' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                )}
              >
                Danh sách từ khóa ({filteredKeywords.length})
              </button>
              <button
                type="button"
                onClick={() => {
                  if (clusters.length === 0) {
                    handleCluster();
                  } else {
                    setActiveTab('clusters');
                  }
                }}
                className={cn(
                  'px-3.5 py-1.5 text-xs font-semibold rounded-xl transition-all flex items-center gap-1.5',
                  activeTab === 'clusters' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                )}
              >
                <Layers className="w-3.5 h-3.5 text-purple-600" />
                Cụm chủ đề Silo {clusters.length > 0 ? `(${clusters.length})` : ''}
              </button>
            </div>

            {/* Strategy Actions */}
            <div className="flex items-center gap-2 w-full sm:w-auto justify-end">
              <Button
                variant="outline"
                size="sm"
                onClick={handleCluster}
                disabled={clusterMutation.isPending || keywords.length < 2}
                className="rounded-xl border-slate-200 text-xs font-semibold hover:bg-slate-50"
              >
                {clusterMutation.isPending ? (
                  <>
                    <Loader2 className="w-3.5 h-3.5 mr-1.5 animate-spin" />
                    Đang gom cụm...
                  </>
                ) : (
                  <>
                    <Sparkles className="w-3.5 h-3.5 mr-1.5 text-purple-600" />
                    Gom cụm Semantic Silo
                  </>
                )}
              </Button>

              <Button
                size="sm"
                onClick={() => setIsSaveOpen(true)}
                disabled={selectedKeywords.size === 0 || saveMutation.isPending}
                className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
              >
                <FolderPlus className="w-3.5 h-3.5 mr-1.5" />
                Lưu vào Chiến dịch ({selectedKeywords.size})
              </Button>
            </div>
          </div>

          {/* Table View Tab */}
          {activeTab === 'table' && (
            <div className="space-y-4">
              {/* Filter controls */}
              <div className="grid grid-cols-1 sm:grid-cols-4 gap-3 rounded-2xl border border-slate-100 bg-white p-3 shadow-xs">
                <div className="relative">
                  <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400" />
                  <input
                    value={filterSearch}
                    onChange={(e) => setFilterSearch(e.target.value)}
                    placeholder="Lọc từ khóa trong kết quả..."
                    className="w-full pl-9 pr-3 py-1.5 text-xs font-medium rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white outline-none"
                  />
                </div>

                <div>
                  <select
                    value={intentFilter}
                    onChange={(e) => setIntentFilter(e.target.value)}
                    className="w-full px-3 py-1.5 text-xs font-medium rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white outline-none text-slate-700"
                  >
                    <option value="all">Tất cả Ý định (Intent)</option>
                    <option value="informational">Thông tin</option>
                    <option value="commercial">Thương mại / So sánh</option>
                    <option value="transactional">Giao dịch / Mua sắm</option>
                    <option value="navigational">Điều hướng</option>
                  </select>
                </div>

                <div>
                  <select
                    value={difficultyFilter}
                    onChange={(e) => setDifficultyFilter(e.target.value)}
                    className="w-full px-3 py-1.5 text-xs font-medium rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white outline-none text-slate-700"
                  >
                    <option value="all">Độ khó: Tất cả</option>
                    <option value="easy">Dễ (KD 0 - 30)</option>
                    <option value="medium">Vừa (KD 31 - 60)</option>
                    <option value="hard">Khó (KD 61 - 100)</option>
                  </select>
                </div>

                <div>
                  <select
                    value={sortBy}
                    onChange={(e) => setSortBy(e.target.value as typeof sortBy)}
                    className="w-full px-3 py-1.5 text-xs font-medium rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white outline-none text-slate-700"
                  >
                    <option value="volume_desc">Volume cao nhất</option>
                    <option value="volume_asc">Volume thấp nhất</option>
                    <option value="diff_asc">Độ khó thấp nhất (Dễ SEO)</option>
                    <option value="diff_desc">Độ khó cao nhất</option>
                  </select>
                </div>
              </div>

              {/* Research Table */}
              <div className="rounded-3xl border border-slate-100 bg-white shadow-xs overflow-hidden">
                <div className="overflow-x-auto">
                  <table className="min-w-full divide-y divide-slate-100">
                    <thead className="bg-slate-50/70">
                      <tr>
                        <th className="px-5 py-3.5 text-left w-10">
                          <input
                            type="checkbox"
                            checked={selectedKeywords.size === filteredKeywords.length && filteredKeywords.length > 0}
                            onChange={() => handleToggleSelectAll(filteredKeywords)}
                            className="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                          />
                        </th>
                        <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500">Từ khóa & LSI</th>
                        <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500">Ý định (Intent)</th>
                        <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500">Search Volume</th>
                        <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500">Độ khó (KD)</th>
                        <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500">Giá CPC</th>
                        <th className="px-4 py-3.5 text-left text-xs font-semibold text-slate-500">Gợi ý Silo</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 bg-white">
                      {filteredKeywords.map((kw, idx) => {
                        const isChecked = selectedKeywords.has(kw.keyword);
                        const intentConfig = INTENT_MAP[kw.search_intent] || INTENT_MAP.informational;

                        return (
                          <tr
                            key={idx}
                            onClick={() => handleToggleSelectOne(kw.keyword)}
                            className={cn(
                              'cursor-pointer transition-colors duration-150',
                              isChecked ? 'bg-blue-50/40' : 'hover:bg-slate-50/70'
                            )}
                          >
                            <td className="px-5 py-4 whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                              <input
                                type="checkbox"
                                checked={isChecked}
                                onChange={() => handleToggleSelectOne(kw.keyword)}
                                className="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                              />
                            </td>

                            <td className="px-4 py-4">
                              <div className="flex flex-col gap-1">
                                <span className="text-sm font-semibold text-slate-900">{kw.keyword}</span>
                                {kw.lsi_keywords && kw.lsi_keywords.length > 0 && (
                                  <div className="flex flex-wrap gap-1">
                                    {kw.lsi_keywords.slice(0, 3).map((lsi, lsiIdx) => (
                                      <span key={lsiIdx} className="text-[10px] font-medium px-1.5 py-0.2 rounded bg-slate-100 text-slate-500">
                                        {lsi}
                                      </span>
                                    ))}
                                    {kw.lsi_keywords.length > 3 && (
                                      <span className="text-[10px] text-slate-400">+{kw.lsi_keywords.length - 3}</span>
                                    )}
                                  </div>
                                )}
                              </div>
                            </td>

                            <td className="px-4 py-4 whitespace-nowrap">
                              <span className={cn('px-2.5 py-0.5 rounded-full text-[11px] font-semibold', intentConfig.bg, intentConfig.text)}>
                                {intentConfig.label}
                              </span>
                            </td>

                            <td className="px-4 py-4 whitespace-nowrap text-sm font-semibold text-slate-800">
                              {kw.search_volume.toLocaleString()}
                            </td>

                            <td className="px-4 py-4 whitespace-nowrap">
                              <span
                                className={cn(
                                  'px-2 py-0.5 rounded-full text-[11px] font-semibold border',
                                  kw.difficulty <= 30
                                    ? 'text-emerald-700 bg-emerald-50 border-emerald-200'
                                    : kw.difficulty <= 60
                                    ? 'text-amber-700 bg-amber-50 border-amber-200'
                                    : 'text-rose-700 bg-rose-50 border-rose-200'
                                )}
                              >
                                {kw.difficulty}/100
                              </span>
                            </td>

                            <td className="px-4 py-4 whitespace-nowrap text-xs font-medium text-slate-600">
                              ${kw.cpc ? Number(kw.cpc).toFixed(2) : '0.35'}
                            </td>

                            <td className="px-4 py-4 whitespace-nowrap text-xs text-slate-500">
                              {kw.pillar_topic ? (
                                <span className="inline-flex items-center gap-1 font-medium text-purple-700 bg-purple-50 px-2 py-0.5 rounded-md">
                                  <Network className="w-3 h-3" />
                                  {kw.pillar_topic}
                                </span>
                              ) : (
                                <span className="text-slate-400">-</span>
                              )}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}

          {/* Cluster Silo View Tab */}
          {activeTab === 'clusters' && (
            <div className="space-y-4">
              {clusters.length === 0 ? (
                <div className="rounded-3xl border border-dashed border-slate-200 bg-white p-12 text-center shadow-xs">
                  <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-purple-50 text-purple-600">
                    <Sparkles className="h-6 w-6" />
                  </div>
                  <h3 className="mt-4 text-base font-bold text-slate-800">Chưa gom cụm chủ đề Semantic</h3>
                  <p className="mt-1 text-sm text-slate-500">
                    Bấm &quot;Gom cụm Semantic bằng AI&quot; để nhóm từ khóa theo kiến trúc Pillar & Cluster Silo.
                  </p>
                  <Button
                    onClick={handleCluster}
                    disabled={clusterMutation.isPending}
                    className="mt-4 rounded-xl bg-purple-600 hover:bg-purple-700 text-xs font-semibold text-white shadow-xs"
                  >
                    <Sparkles className="w-3.5 h-3.5 mr-1.5" />
                    Bắt đầu gom cụm AI
                  </Button>
                </div>
              ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                  {clusters.map((cluster, cIdx) => (
                    <div
                      key={cIdx}
                      className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all hover:shadow-sm flex flex-col justify-between"
                    >
                      <div>
                        <div className="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
                          <div>
                            <span className="text-[10px] font-bold text-purple-600 uppercase tracking-wider">Cụm Silo #{cIdx + 1}</span>
                            <h3 className="text-base font-bold text-slate-900 mt-0.5">{cluster.cluster_name}</h3>
                          </div>
                          <div className="text-right">
                            <span className="text-xs font-bold text-slate-800">{cluster.total_search_volume.toLocaleString()} vol</span>
                            <p className="text-[10px] text-slate-400">KD TB: {Math.round(cluster.avg_difficulty)}</p>
                          </div>
                        </div>

                        {/* Pillar keyword box */}
                        <div className="mt-3.5 p-3 rounded-2xl bg-blue-50/70 border border-blue-100/80">
                          <p className="text-[10px] font-bold text-blue-600 uppercase tracking-wide">Trang trụ cột (Pillar Page)</p>
                          <p className="text-xs font-bold text-slate-900 mt-1 flex items-center gap-1.5">
                            <Check className="w-3.5 h-3.5 text-blue-600 shrink-0" />
                            {cluster.primary_keyword}
                          </p>
                        </div>

                        {/* Supporting keywords */}
                        <div className="mt-3">
                          <p className="text-xs font-semibold text-slate-600 mb-2">
                            Bài viết vệ tinh ({cluster.keywords.length}):
                          </p>
                          <div className="space-y-1.5 max-h-48 overflow-y-auto pr-1">
                            {cluster.keywords.map((kw, kwIdx) => (
                              <div
                                key={kwIdx}
                                className="flex items-center justify-between text-xs p-1.5 rounded-xl hover:bg-slate-50 transition-colors"
                              >
                                <span className="text-slate-800 font-medium">{kw.keyword}</span>
                                <span className="text-[11px] text-slate-400 font-mono">
                                  {kw.search_volume.toLocaleString()} vol
                                </span>
                              </div>
                            ))}
                          </div>
                        </div>
                      </div>

                      <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                        <span className="text-xs text-slate-400 font-medium">{cluster.keywords.length + 1} bài viết</span>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => {
                            // Chọn tất cả từ khóa trong cụm này
                            const clusterKws = [cluster.primary_keyword, ...cluster.keywords.map((k) => k.keyword)];
                            setSelectedKeywords(new Set(clusterKws));
                            setIsSaveOpen(true);
                          }}
                          className="h-7 text-xs font-semibold text-blue-600 hover:text-blue-700 hover:bg-blue-50 rounded-lg"
                        >
                          Lưu cụm này vào Chiến dịch
                        </Button>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}
        </div>
      )}

      {/* Save to Campaign & Silo Clusters Dialog */}
      <Dialog open={isSaveOpen} onOpenChange={setIsSaveOpen}>
        <DialogContent className="sm:max-w-lg rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-base font-bold flex items-center gap-2">
              <FolderPlus className="w-5 h-5 text-blue-600" />
              Lưu vào Chiến dịch & Cụm chủ đề Silo
            </DialogTitle>
            <DialogDescription className="text-xs text-slate-500">
              Lưu <strong>{selectedKeywords.size}</strong> từ khóa đã chọn vào chiến dịch SEO để sẵn sàng cho module sản xuất bài viết hàng loạt.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            {/* Mode: Existing Campaign vs New Campaign */}
            <div className="flex rounded-2xl bg-slate-100 p-1">
              <button
                type="button"
                onClick={() => setCampaignMode('existing')}
                className={cn(
                  'flex-1 py-1.5 text-xs font-semibold rounded-xl transition-all',
                  campaignMode === 'existing' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                )}
              >
                Gán vào Chiến dịch có sẵn
              </button>
              <button
                type="button"
                onClick={() => setCampaignMode('new')}
                className={cn(
                  'flex-1 py-1.5 text-xs font-semibold rounded-xl transition-all',
                  campaignMode === 'new' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'
                )}
              >
                + Tạo Chiến dịch mới
              </button>
            </div>

            {campaignMode === 'existing' ? (
              <div>
                <label className="text-xs font-semibold text-slate-700">Chọn Chiến dịch đích</label>
                <select
                  value={targetCampaignId || ''}
                  onChange={(e) => setTargetCampaignId(e.target.value ? Number(e.target.value) : undefined)}
                  className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-xs font-medium bg-white outline-none focus:border-blue-500"
                >
                  <option value="">-- Không gắn chiến dịch (Lưu kho chung) --</option>
                  {campaignsList.map((camp) => (
                    <option key={camp.id} value={camp.id}>
                      {camp.name} ({camp.status})
                    </option>
                  ))}
                </select>
              </div>
            ) : (
              <div>
                <label className="text-xs font-semibold text-slate-700">Tên Chiến dịch mới</label>
                <Input
                  value={newCampaignName}
                  onChange={(e) => setNewCampaignName(e.target.value)}
                  placeholder="VD: Chiến dịch SEO Dịch vụ Nha khoa Q1"
                  className="mt-1 rounded-xl text-xs"
                />
              </div>
            )}

            {/* Silo Options */}
            <div className="space-y-2.5 pt-2 border-t border-slate-100">
              <label className="flex items-start gap-2.5 cursor-pointer">
                <input
                  type="checkbox"
                  checked={autoCreateClusters}
                  onChange={(e) => setAutoCreateClusters(e.target.checked)}
                  className="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                />
                <div className="text-xs">
                  <span className="font-semibold text-slate-800">Tự động tạo Cụm chủ đề (Topic Clusters) tương ứng</span>
                  <p className="text-[11px] text-slate-400">
                    Hệ thống sẽ tự động cấu trúc các bài viết theo chuẩn Silo: 1 Pillar Page kết nối các Supporting Articles.
                  </p>
                </div>
              </label>

              <label className="flex items-start gap-2.5 cursor-pointer">
                <input
                  type="checkbox"
                  checked={distributeSchedule}
                  onChange={(e) => setDistributeSchedule(e.target.checked)}
                  className="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                />
                <div className="text-xs">
                  <span className="font-semibold text-slate-800">Tự động phân bổ lịch xuất bản đều đặn (Cadence)</span>
                  <p className="text-[11px] text-slate-400">
                    Tránh đăng hàng loạt trong 1 ngày làm Google nghi ngờ; chia đều các bài viết theo ngày.
                  </p>
                </div>
              </label>
            </div>

            {/* Cadence Settings if distributeSchedule is true */}
            {distributeSchedule && (
              <div className="p-3.5 bg-slate-50 rounded-2xl border border-slate-100 grid grid-cols-2 gap-3 animate-in fade-in">
                <div>
                  <label className="text-[11px] font-semibold text-slate-600">Ngày bắt đầu đăng</label>
                  <Input
                    type="date"
                    value={scheduleStartDate}
                    onChange={(e) => setScheduleStartDate(e.target.value)}
                    className="mt-1 rounded-xl text-xs bg-white"
                  />
                </div>
                <div>
                  <label className="text-[11px] font-semibold text-slate-600">Số bài đăng / ngày</label>
                  <select
                    value={scheduleArticlesPerDay}
                    onChange={(e) => setScheduleArticlesPerDay(Number(e.target.value))}
                    className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs font-medium outline-none"
                  >
                    <option value={1}>1 bài / ngày</option>
                    <option value={2}>2 bài / ngày (Khuyên dùng)</option>
                    <option value={3}>3 bài / ngày</option>
                    <option value={5}>5 bài / ngày</option>
                  </select>
                </div>
              </div>
            )}
          </div>

          <DialogFooter className="gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setIsSaveOpen(false)}
              disabled={saveMutation.isPending}
              className="rounded-xl text-xs"
            >
              Hủy
            </Button>
            <Button
              size="sm"
              onClick={handleSaveToCampaign}
              disabled={saveMutation.isPending || selectedKeywords.size === 0}
              className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs"
            >
              {saveMutation.isPending ? (
                <>
                  <Loader2 className="w-3.5 h-3.5 mr-1.5 animate-spin" />
                  Đang lưu...
                </>
              ) : (
                'Xác nhận Lưu vào Chiến dịch'
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

export default function KeywordResearchPage() {
  return (
    <Suspense
      fallback={
        <div className="flex h-60 items-center justify-center">
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" />
        </div>
      }
    >
      <KeywordResearchContent />
    </Suspense>
  );
}
