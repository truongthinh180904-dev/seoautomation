"use client";

import React, { useEffect, useState, useTransition } from 'react';
import {
  Compass,
  Sparkles,
  TrendingUp,
  Target,
  ShieldAlert,
  ArrowUpRight,
  CheckCircle2,
  AlertCircle,
  Search,
  Filter,
  EyeOff,
  Trash2,
  Loader2,
  ExternalLink,
  Coins,
  Globe,
  PlusCircle,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { PageHeader } from '@/components/shared/PageHeader';
import { StatCard } from '@/components/shared/StatCard';
import { KeywordSectionTabs } from '@/components/features/keywords/KeywordSectionTabs';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';

interface ContentGapItem {
  id: number;
  workspace_id: number;
  website_id: number;
  competitor_domain: string;
  target_keyword: string;
  search_volume: number;
  keyword_difficulty: number;
  competitor_rank: number;
  our_rank: number | null;
  opportunity_score: number;
  status: 'identified' | 'targeted' | 'written' | 'ignored';
  created_at: string;
  website?: {
    id: number;
    name: string;
    domain: string;
  };
}

interface WebsiteOption {
  id: number;
  name: string;
  domain: string;
}

export default function ContentGapPage() {
  const [gaps, setGaps] = useState<ContentGapItem[]>([]);
  const [websites, setWebsites] = useState<WebsiteOption[]>([]);
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [competitorInput, setCompetitorInput] = useState<string>('');
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [isAnalyzing, setIsAnalyzing] = useState<boolean>(false);

  // Filters state
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [minScoreFilter, setMinScoreFilter] = useState<number>(0);
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [actionInProgressId, setActionInProgressId] = useState<number | null>(null);

  useEffect(() => {
    fetchWebsites();
  }, []);

  useEffect(() => {
    if (selectedWebsiteId !== null) {
      fetchGaps();
    }
  }, [selectedWebsiteId, statusFilter]);

  const fetchWebsites = async () => {
    try {
      const res = await apiClient.get<{ success: boolean; data: WebsiteOption[] }>('/websites');
      if (res.data?.data && res.data.data.length > 0) {
        setWebsites(res.data.data);
        setSelectedWebsiteId(res.data.data[0].id);
      } else {
        setIsLoading(false);
      }
    } catch {
      const fallbackWebsites: WebsiteOption[] = [
        { id: 1, name: 'SEO Growth Site', domain: 'growthsite.vn' },
      ];
      setWebsites(fallbackWebsites);
      setSelectedWebsiteId(1);
    }
  };

  const fetchGaps = async () => {
    setIsLoading(true);
    try {
      const params: Record<string, string | number> = {};
      if (selectedWebsiteId) {
        params.website_id = selectedWebsiteId;
      }
      if (statusFilter !== 'all') {
        params.status = statusFilter;
      }

      const res = await apiClient.get<{ success: boolean; data: ContentGapItem[] }>(
        '/competitor/content-gaps',
        { params }
      );

      if (res.data?.success && Array.isArray(res.data.data)) {
        setGaps(res.data.data);
      }
    } catch {
      toast.error('Không thể tải dữ liệu khoảng trống nội dung.');
    } finally {
      setIsLoading(false);
    }
  };

  // Kích hoạt phân tích khoảng trống đối thủ
  const handleAnalyze = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!competitorInput.trim()) {
      toast.error('Vui lòng nhập tên miền đối thủ (VD: competitor.com)');
      return;
    }
    if (!selectedWebsiteId) {
      toast.error('Vui lòng chọn Website cần đối chiếu.');
      return;
    }

    setIsAnalyzing(true);
    try {
      const res = await apiClient.post<{
        success: boolean;
        message: string;
        data: {
          total_gaps: number;
          competitor_domain: string;
          average_opportunity_score: number;
          gaps: ContentGapItem[];
        };
      }>('/competitor/content-gaps/analyze', {
        website_id: selectedWebsiteId,
        competitor_domain: competitorInput.trim(),
      });

      if (res.data?.success) {
        toast.success(res.data.message || 'Phân tích khoảng trống thành công!');
        setCompetitorInput('');
        fetchGaps();
      }
    } catch (err: unknown) {
      const errorMsg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message || 'Lỗi khi phân tích khoảng trống đối thủ.';
      toast.error(errorMsg);
    } finally {
      setIsAnalyzing(false);
    }
  };

  // Chuyển khoảng trống thành từ khóa mục tiêu (Target)
  const handleTargetGap = async (gapId: number, keyword: string) => {
    setActionInProgressId(gapId);
    try {
      const res = await apiClient.post<{
        success: boolean;
        message: string;
        data: { gap: ContentGapItem };
      }>(`/competitor/content-gaps/${gapId}/target`);

      if (res.data?.success) {
        toast.success(`Đã thêm từ khóa "${keyword}" vào danh sách bài viết mục tiêu!`);
        setGaps((prev) =>
          prev.map((g) => (g.id === gapId ? { ...g, status: 'targeted' } : g))
        );
      }
    } catch {
      toast.error('Không thể chuyển đổi thành từ khóa mục tiêu.');
    } finally {
      setActionInProgressId(null);
    }
  };

  // Đánh dấu bỏ qua khoảng trống (Ignore)
  const handleIgnoreGap = async (gapId: number) => {
    setActionInProgressId(gapId);
    try {
      const res = await apiClient.post<{ success: boolean; data: ContentGapItem }>(
        `/competitor/content-gaps/${gapId}/ignore`
      );

      if (res.data?.success) {
        toast.success('Đã bỏ qua khoảng trống nội dung.');
        setGaps((prev) =>
          prev.map((g) => (g.id === gapId ? { ...g, status: 'ignored' } : g))
        );
      }
    } catch {
      toast.error('Không thể bỏ qua khoảng trống.');
    } finally {
      setActionInProgressId(null);
    }
  };

  // Xóa khoảng trống
  const handleDeleteGap = async (gapId: number) => {
    if (!confirm('Bạn có chắc muốn xóa bản ghi khoảng trống này?')) return;

    try {
      const res = await apiClient.delete<{ success: boolean }>(
        `/competitor/content-gaps/${gapId}`
      );

      if (res.data?.success) {
        toast.success('Đã xóa bản ghi.');
        setGaps((prev) => prev.filter((g) => g.id !== gapId));
      }
    } catch {
      toast.error('Không thể xóa bản ghi.');
    }
  };

  // Lọc phía client
  const filteredGaps = gaps.filter((g) => {
    if (minScoreFilter > 0 && g.opportunity_score < minScoreFilter) return false;
    if (!searchQuery.trim()) return true;
    const q = searchQuery.toLowerCase();
    return (
      g.target_keyword.toLowerCase().includes(q) ||
      g.competitor_domain.toLowerCase().includes(q)
    );
  });

  // Tính KPI
  const totalGapsCount = gaps.length;
  const highOpportunityGaps = gaps.filter((g) => g.opportunity_score >= 70).length;
  const avgScore = totalGapsCount > 0
    ? (gaps.reduce((acc, g) => acc + g.opportunity_score, 0) / totalGapsCount).toFixed(1)
    : '0.0';

  return (
    <div className="space-y-6">
      <KeywordSectionTabs />
      {/* Header */}
      <PageHeader
        title="Phân Tích Khoảng Trống Nội Dung (Content Gap)"
        description="Khám phá các từ khóa và chủ đề đối thủ đang đứng top mà website của bạn chưa có bài viết."
        actions={
          <Badge variant="outline" className="border-[#FDE68A] bg-[#FEF6E7] text-[#E9A23B] py-1 px-3 text-xs font-medium">
            <Coins className="mr-1.5 h-3.5 w-3.5" />
            3 Credits / lượt phân tích
          </Badge>
        }
      />

      {/* Analysis Control Card */}
      <Card>
        <CardContent className="p-0 px-5">
          <form onSubmit={handleAnalyze} className="flex flex-col gap-3 md:flex-row md:items-end">
            <div className="min-w-[220px]">
              <label className="text-xs font-medium text-[#172B4D] block mb-1.5">
                Website của bạn
              </label>
              <select
                value={selectedWebsiteId || ''}
                onChange={(e) => setSelectedWebsiteId(Number(e.target.value))}
                className="w-full h-9 rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-sm font-medium text-[#172B4D] focus:border-[#2583E9] focus:outline-hidden"
              >
                {websites.map((w) => (
                  <option key={w.id} value={w.id}>
                    {w.name} ({w.domain})
                  </option>
                ))}
              </select>
            </div>

            <div className="flex-1">
              <label className="text-xs font-medium text-[#172B4D] block mb-1.5">
                Tên miền đối thủ cạnh tranh <span className="text-[#E35D5B]">*</span>
              </label>
              <div className="relative">
                <Globe className="absolute left-3 top-2.5 h-4 w-4 text-[#98A2B3]" />
                <Input
                  placeholder="VD: vietnamsocial.com, seomaster.vn..."
                  value={competitorInput}
                  onChange={(e) => setCompetitorInput(e.target.value)}
                  className="pl-9 h-9 text-sm"
                  required
                />
              </div>
            </div>

            <Button
              type="submit"
              disabled={isAnalyzing || !competitorInput.trim()}
              className="h-9 px-5 whitespace-nowrap"
            >
              {isAnalyzing ? (
                <>
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                  Đang phân tích đối thủ...
                </>
              ) : (
                <>
                  <Sparkles className="mr-2 h-4 w-4" />
                  Phân Tích Khoảng Trống
                </>
              )}
            </Button>
          </form>
        </CardContent>
      </Card>

      {/* KPI Stats Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard
          title="Tổng khoảng trống phát hiện"
          value={totalGapsCount}
          description="Từ các đối thủ đã phân tích"
          icon={Target}
          tone="primary"
        />

        <StatCard
          title="Điểm cơ hội trung bình"
          value={
            <>
              {avgScore} <span className="text-sm font-normal text-[#667085]">/ 100</span>
            </>
          }
          description="Dựa trên Search Volume & KD"
          icon={TrendingUp}
          tone="success"
        />

        <StatCard
          title="Cơ hội rất cao (Score ≥ 70)"
          value={highOpportunityGaps}
          description="Nên ưu tiên viết bài ngay"
          icon={ArrowUpRight}
          tone="warning"
        />
      </div>

      {/* Filters & Search */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <div className="flex flex-1 flex-wrap items-center gap-3">
            <div className="relative flex-1 min-w-[200px]">
              <Search className="absolute left-3 top-2.5 h-4 w-4 text-[#98A2B3]" />
              <Input
                placeholder="Lọc từ khóa hoặc domain đối thủ..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                className="pl-9 text-xs h-9"
              />
            </div>

            <div className="min-w-[160px]">
              <select
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value)}
                className="w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs text-[#172B4D] focus:border-[#2583E9] focus:outline-hidden h-9"
              >
                <option value="all">Tất cả trạng thái</option>
                <option value="identified">Mới phát hiện (Identified)</option>
                <option value="targeted">Đã chọn viết (Targeted)</option>
                <option value="ignored">Đã bỏ qua (Ignored)</option>
              </select>
            </div>

            <div className="min-w-[170px]">
              <select
                value={minScoreFilter}
                onChange={(e) => setMinScoreFilter(Number(e.target.value))}
                className="w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs text-[#172B4D] focus:border-[#2583E9] focus:outline-hidden h-9"
              >
                <option value={0}>Tất cả điểm cơ hội</option>
                <option value={50}>Điểm cơ hội ≥ 50</option>
                <option value={70}>Điểm cơ hội ≥ 70 (Ưu tiên)</option>
                <option value={85}>Điểm cơ hội ≥ 85 (Cực cao)</option>
              </select>
            </div>
          </div>

          <span className="text-xs text-[#667085] whitespace-nowrap">
            Hiển thị: <strong className="text-[#172B4D]">{filteredGaps.length}</strong> / {totalGapsCount} kết quả
          </span>
        </div>
      </div>

      {/* Main Content Gap Matrix Table */}
      {isLoading ? (
        <Card className="p-6 space-y-3">
          {[1, 2, 3, 4, 5].map((i) => (
            <Skeleton key={i} className="h-10 w-full" />
          ))}
        </Card>
      ) : filteredGaps.length === 0 ? (
        <div className="rounded-[14px] border border-dashed border-[#D5E0EC] bg-white p-12 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-[12px] bg-[#EAF3FF] text-[#2583E9]">
            <Compass className="h-6 w-6" />
          </div>
          <h3 className="mt-4 text-base font-semibold text-[#172B4D]">Không tìm thấy khoảng trống nội dung</h3>
          <p className="mt-1 text-sm text-[#667085] max-w-sm mx-auto">
            Nhập tên miền đối thủ cạnh tranh ở form trên để hệ thống quét các từ khóa tiềm năng bị bỏ lỡ.
          </p>
        </div>
      ) : (
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white overflow-hidden shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          {/* Table Container with overflow-x-auto */}
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="border-b border-[#E8EDF3] bg-[#F8FAFC] text-[11px] font-semibold uppercase tracking-wider text-[#667085]">
                  <th className="py-3.5 px-4">Từ Khóa Tiềm Năng</th>
                  <th className="py-3.5 px-4 whitespace-nowrap">Đối Thủ Cạnh Tranh</th>
                  <th className="py-3.5 px-3 text-right whitespace-nowrap">Search Vol</th>
                  <th className="py-3.5 px-3 text-right whitespace-nowrap">Độ Khó (KD)</th>
                  <th className="py-3.5 px-3 text-center whitespace-nowrap">Rank Đối Thủ</th>
                  <th className="py-3.5 px-3 text-center whitespace-nowrap">Rank Web Mình</th>
                  <th className="py-3.5 px-3 text-center whitespace-nowrap">Điểm Cơ Hội</th>
                  <th className="py-3.5 px-3 text-center whitespace-nowrap">Trạng Thái</th>
                  <th className="py-3.5 px-4 text-right whitespace-nowrap">Hành Động</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E8EDF3] text-xs">
                {filteredGaps.map((gap) => {
                  const isHighOpportunity = gap.opportunity_score >= 70;
                  const isMediumOpportunity = gap.opportunity_score >= 50 && gap.opportunity_score < 70;

                  return (
                    <tr key={gap.id} className="hover:bg-[#F8FAFC] transition-colors">
                      <td className="py-3.5 px-4 font-semibold text-[#172B4D]">
                        {gap.target_keyword}
                      </td>

                      <td className="py-3.5 px-4 whitespace-nowrap text-[#667085] font-mono text-[11px]">
                        {gap.competitor_domain}
                      </td>

                      <td className="py-3.5 px-3 text-right font-medium text-[#172B4D] whitespace-nowrap">
                        {gap.search_volume.toLocaleString()}
                      </td>

                      <td className="py-3.5 px-3 text-right font-medium whitespace-nowrap">
                        <span
                          className={`font-semibold ${
                            gap.keyword_difficulty > 60
                              ? 'text-[#E35D5B]'
                              : gap.keyword_difficulty > 35
                              ? 'text-[#E9A23B]'
                              : 'text-[#16A36A]'
                          }`}
                        >
                          {gap.keyword_difficulty}%
                        </span>
                      </td>

                      <td className="py-3.5 px-3 text-center whitespace-nowrap">
                        <Badge variant="secondary" className="font-semibold">
                          #{gap.competitor_rank}
                        </Badge>
                      </td>

                      <td className="py-3.5 px-3 text-center whitespace-nowrap">
                        {gap.our_rank ? (
                          <span className="text-[#172B4D] font-medium">#{gap.our_rank}</span>
                        ) : (
                          <span className="text-[#98A2B3] italic">Chưa xếp hạng</span>
                        )}
                      </td>

                      <td className="py-3.5 px-3 text-center whitespace-nowrap">
                        <Badge
                          variant="outline"
                          className={`font-semibold px-2.5 py-0.5 ${
                            isHighOpportunity
                              ? 'border-[#A7F3D0] bg-[#ECFDF5] text-[#16A36A]'
                              : isMediumOpportunity
                              ? 'border-[#FDE68A] bg-[#FEF6E7] text-[#E9A23B]'
                              : 'border-[#E8EDF3] bg-[#F8FAFC] text-[#667085]'
                          }`}
                        >
                          {gap.opportunity_score.toFixed(1)} / 100
                        </Badge>
                      </td>

                      <td className="py-3.5 px-3 text-center whitespace-nowrap">
                        <Badge
                          variant="outline"
                          className={`text-[10px] font-medium uppercase ${
                            gap.status === 'targeted'
                              ? 'border-[#2583E9]/20 bg-[#EAF3FF] text-[#2583E9]'
                              : gap.status === 'ignored'
                              ? 'border-[#E8EDF3] bg-[#F1F5F9] text-[#667085]'
                              : 'border-[#A7F3D0] bg-[#ECFDF5] text-[#16A36A]'
                          }`}
                        >
                          {gap.status === 'targeted'
                            ? 'Đã Target'
                            : gap.status === 'ignored'
                            ? 'Bỏ qua'
                            : 'Mới'}
                        </Badge>
                      </td>

                      <td className="py-3.5 px-4 text-right whitespace-nowrap">
                        <div className="flex items-center justify-end gap-1.5">
                          {gap.status !== 'targeted' && (
                            <Button
                              size="xs"
                              onClick={() => handleTargetGap(gap.id, gap.target_keyword)}
                              disabled={actionInProgressId === gap.id}
                              title="Tạo từ khóa mục tiêu để viết bài"
                            >
                              {actionInProgressId === gap.id ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                              ) : (
                                <>
                                  <PlusCircle className="mr-1 h-3 w-3" />
                                  Target
                                </>
                              )}
                            </Button>
                          )}

                          {gap.status !== 'ignored' && (
                            <Button
                              size="icon-xs"
                              variant="ghost"
                              onClick={() => handleIgnoreGap(gap.id)}
                              disabled={actionInProgressId === gap.id}
                              title="Bỏ qua cơ hội này"
                            >
                              <EyeOff className="h-3.5 w-3.5" />
                            </Button>
                          )}

                          <Button
                            size="icon-xs"
                            variant="ghost"
                            onClick={() => handleDeleteGap(gap.id)}
                            className="hover:text-[#E35D5B] hover:bg-[#FEF2F2]"
                            title="Xóa"
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </Button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  );
}
