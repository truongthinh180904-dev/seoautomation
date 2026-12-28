'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import {
  Sparkles,
  TrendingUp,
  TrendingDown,
  Target,
  MousePointerClick,
  Eye,
  Activity,
  CheckCircle2,
  RotateCcw,
  X,
  Loader2,
  Bot,
  ArrowUpRight,
  Zap,
  ShieldCheck,
  AlertTriangle,
  Globe,
  Clock,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import apiClient from '@/lib/api/client';
import { toast } from 'sonner';

interface PageBucketItem {
  article_id: number | null;
  title: string;
  url: string;
  keyword?: string | null;
  clicks: number;
  prev_clicks: number;
  clicks_delta_pct: number;
  impressions: number;
  ctr: number;
  position: number;
  position_delta: number;
  sessions: number;
  conversions: number;
}

interface AuraProposalItem {
  id: number;
  action_type: string;
  priority: 'critical' | 'high' | 'medium';
  title: string;
  rationale: string;
  expected_impact?: string;
  status: 'pending' | 'approved' | 'executed' | 'dismissed' | 'rolled_back';
  article_id?: number | null;
  previous_snapshot?: Record<string, unknown> | null;
  impact_metrics?: {
    days_elapsed?: number;
    clicks_lift_pct?: number;
    position_improvement?: number;
    execution_summary?: string;
    needs_rollback_review?: boolean;
  } | null;
  executed_at?: string | null;
}

interface CommandCenterResponse {
  websites: Array<{ id: number; name: string; domain: string; url?: string }>;
  active_website: { id: number; name: string; domain: string; url?: string } | null;
  analysis: {
    period: { days: number; date_from: string; date_to: string };
    performance_summary: {
      clicks?: { current: number; delta_percent: number };
      impressions?: { current: number; delta_percent: number };
      ctr?: { current: number; delta_percent: number };
      position?: { current: number; delta_value: number };
      sessions?: { current: number; delta_percent: number };
      conversions?: { current: number; delta_percent: number };
    };
    buckets: {
      winners: PageBucketItem[];
      declining: PageBucketItem[];
      striking_distance: PageBucketItem[];
      low_ctr: PageBucketItem[];
      cannibalization: Array<{ query: string; url_count: number; impressions: number }>;
    };
    diagnosis: {
      executive_summary: string;
      key_highlights: string[];
      critical_warnings: string[];
      strategic_focus: string;
      analyst_engine: string;
      analyst_model?: string | null;
      analyzed_at: string;
    };
  } | null;
  proposals: AuraProposalItem[];
  impact_summary: {
    executed_count: number;
    pending_count: number;
    avg_clicks_lift_pct: number;
  };
  autopilot_rule?: {
    autopilot_mode?: string;
    publish_schedule_hours?: string[];
  } | null;
}

const ACTION_TYPE_LABELS: Record<string, string> = {
  content_refresh: 'Làm mới bài viết',
  meta_ctr_optimization: 'Tối ưu Meta/CTR',
  internal_link_boost: 'Đẩy Internal Link',
  schedule_adjustment: 'Tác động Lịch chạy',
  new_cluster_keywords: 'Mở rộng Cụm từ khóa',
};

const MODE_LABELS: Record<string, string> = {
  manual: 'Thủ công (Manual)',
  semi_auto: 'Duyệt 1-Click',
  full_auto: 'Tự động toàn phần',
};

export function AuraCommandCenterWidget() {
  const queryClient = useQueryClient();
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | undefined>(undefined);
  const [days, setDays] = useState<number>(28);
  const [executingId, setExecutingId] = useState<number | null>(null);
  const [rollingBackId, setRollingBackId] = useState<number | null>(null);

  const commandCenterQuery = useQuery({
    queryKey: ['aura-autopilot', 'command-center', selectedWebsiteId ?? 'default', days],
    queryFn: async () => {
      const params = new URLSearchParams({ days: String(days) });
      if (selectedWebsiteId) params.set('website_id', String(selectedWebsiteId));
      const res = await apiClient.get<{ data: CommandCenterResponse }>(
        `/aura-autopilot/command-center?${params.toString()}`
      );
      return res.data.data;
    },
    staleTime: 60_000,
    retry: false,
  });

  const analyzeMutation = useMutation({
    mutationFn: async (websiteId: number) => {
      const res = await apiClient.post<{ data: CommandCenterResponse; message?: string }>(
        '/aura-autopilot/analyze',
        { website_id: websiteId, days, use_claude: true }
      );
      return res.data;
    },
    onSuccess: (res) => {
      queryClient.setQueryData(
        ['aura-autopilot', 'command-center', selectedWebsiteId ?? 'default', days],
        res.data
      );
      toast.success(res.message || 'Claude SEO Analyst đã cập nhật phân tích GA4 & GSC!');
    },
    onError: () => {
      toast.error('Không thể chạy phân tích Claude lúc này.');
    },
  });

  const handleExecute = async (proposalId: number) => {
    setExecutingId(proposalId);
    try {
      const res = await apiClient.post<{ message?: string }>(
        `/aura-autopilot/proposals/${proposalId}/execute`
      );
      toast.success(res.data?.message || 'Aura đã thực thi đề xuất SEO!');
      queryClient.invalidateQueries({ queryKey: ['aura-autopilot'] });
    } catch {
      toast.error('Không thể thực thi đề xuất này.');
    } finally {
      setExecutingId(null);
    }
  };

  const handleRollback = async (proposalId: number) => {
    setRollingBackId(proposalId);
    try {
      const res = await apiClient.post<{ message?: string }>(
        `/aura-autopilot/proposals/${proposalId}/rollback`
      );
      toast.success(res.data?.message || 'Đã hoàn tác bài viết về bản trước!');
      queryClient.invalidateQueries({ queryKey: ['aura-autopilot'] });
    } catch {
      toast.error('Không thể hoàn tác đề xuất này.');
    } finally {
      setRollingBackId(null);
    }
  };

  const handleDismiss = async (proposalId: number) => {
    try {
      await apiClient.post(`/aura-autopilot/proposals/${proposalId}/dismiss`);
      queryClient.invalidateQueries({ queryKey: ['aura-autopilot'] });
    } catch {
      toast.error('Không thể ẩn đề xuất.');
    }
  };

  const cc = commandCenterQuery.data;
  if (commandCenterQuery.isLoading) {
    return (
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-center gap-2 text-xs text-[#667085]">
          <Loader2 className="h-4 w-4 animate-spin text-[#2583E9]" />
          <span>Đang tải Trung tâm Chỉ huy SEO (GA4 + GSC + Claude Analyst)...</span>
        </div>
      </div>
    );
  }

  if (!cc?.active_website || !cc.analysis) {
    return null;
  }

  const { active_website: activeSite, analysis, proposals, impact_summary: impactSummary, autopilot_rule: rule } = cc;
  const perf = analysis.performance_summary;
  const { winners, declining, striking_distance: striking } = analysis.buckets;
  const diagnosis = analysis.diagnosis;

  const visibleProposals = proposals.filter((p) => p.status !== 'dismissed');

  return (
    <div className="space-y-5 rounded-[16px] border border-[#2583E9]/20 bg-white p-5 md:p-6 shadow-[0_2px_10px_rgba(37,131,233,0.05)]">
      {/* Header */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-4 border-b border-[#E8EDF3]">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-[11px] bg-gradient-to-br from-[#2583E9] to-[#1474D4] text-white">
            <Bot className="h-5 w-5" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="text-base sm:text-lg font-semibold text-[#172B4D]">
                Trung Tâm Chỉ Huy SEO Thực Tế (GA4 + GSC + Claude Analyst)
              </h2>
              <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5] text-[10px]">
                <ShieldCheck className="h-3 w-3 mr-1" />
                {MODE_LABELS[rule?.autopilot_mode || 'semi_auto'] || 'Duyệt 1-Click'}
              </Badge>
            </div>
            <p className="text-xs text-[#667085] mt-0.5 flex flex-wrap items-center gap-2">
              <span className="inline-flex items-center gap-1 font-medium text-[#172B4D]">
                <Globe className="h-3.5 w-3.5 text-[#2583E9]" />
                {activeSite.domain}
              </span>
              <span>•</span>
              <span className="inline-flex items-center gap-1">
                <Clock className="h-3 w-3" />
                Giờ đăng tự động: {(rule?.publish_schedule_hours || ['08:30', '14:00', '20:00']).join(', ')}
              </span>
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {cc.websites.length > 1 && (
            <select
              value={activeSite.id}
              onChange={(e) => setSelectedWebsiteId(Number(e.target.value))}
              className="h-8.5 rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] px-2.5 text-xs font-medium text-[#172B4D]"
            >
              {cc.websites.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.domain}
                </option>
              ))}
            </select>
          )}

          <div className="inline-flex rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] p-0.5">
            {[7, 28, 90].map((d) => (
              <button
                key={d}
                type="button"
                onClick={() => setDays(d)}
                className={`rounded-[7px] px-2.5 py-1 text-[11px] font-medium cursor-pointer transition-colors ${
                  days === d ? 'bg-white text-[#2583E9] font-semibold shadow-xs' : 'text-[#667085]'
                }`}
              >
                {d}N
              </button>
            ))}
          </div>

          <Button
            size="sm"
            onClick={() => analyzeMutation.mutate(activeSite.id)}
            disabled={analyzeMutation.isPending}
            className="h-8.5 rounded-[9px] bg-[#2583E9] hover:bg-[#1474D4] text-white text-xs font-semibold gap-1.5"
          >
            {analyzeMutation.isPending ? (
              <Loader2 className="h-3.5 w-3.5 animate-spin" />
            ) : (
              <Sparkles className="h-3.5 w-3.5" />
            )}
            <span>Phân tích bằng Claude API</span>
          </Button>
        </div>
      </div>

      {/* Real GA4 + GSC KPI Strip */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
          <div className="flex items-center justify-between text-xs text-[#667085]">
            <span>Organic Clicks (GSC)</span>
            <MousePointerClick className="h-4 w-4 text-[#2583E9]" />
          </div>
          <div className="mt-1.5 flex items-baseline gap-2">
            <span className="text-xl font-bold text-[#172B4D]">
              {(perf.clicks?.current ?? 0).toLocaleString()}
            </span>
            <span
              className={`text-xs font-semibold ${
                (perf.clicks?.delta_percent ?? 0) >= 0 ? 'text-[#16A36A]' : 'text-[#E35D5B]'
              }`}
            >
              {(perf.clicks?.delta_percent ?? 0) >= 0 ? '+' : ''}
              {perf.clicks?.delta_percent ?? 0}%
            </span>
          </div>
        </div>

        <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
          <div className="flex items-center justify-between text-xs text-[#667085]">
            <span>Impressions &amp; CTR</span>
            <Eye className="h-4 w-4 text-[#3895E8]" />
          </div>
          <div className="mt-1.5 flex items-baseline gap-2">
            <span className="text-xl font-bold text-[#172B4D]">
              {(perf.impressions?.current ?? 0).toLocaleString()}
            </span>
            <span className="text-xs font-medium text-[#2583E9]">
              CTR {((perf.ctr?.current ?? 0) * 100).toFixed(2)}%
            </span>
          </div>
        </div>

        <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
          <div className="flex items-center justify-between text-xs text-[#667085]">
            <span>Vị trí Google TB</span>
            <Target className="h-4 w-4 text-[#E9A23B]" />
          </div>
          <div className="mt-1.5 flex items-baseline gap-2">
            <span className="text-xl font-bold text-[#172B4D]">
              #{perf.position?.current ? perf.position.current.toFixed(1) : '—'}
            </span>
            <span className="text-xs text-[#667085]">
              {striking.length} bài cận Top 3
            </span>
          </div>
        </div>

        <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
          <div className="flex items-center justify-between text-xs text-[#667085]">
            <span>GA4 Sessions &amp; Chuyển đổi</span>
            <Activity className="h-4 w-4 text-[#16A36A]" />
          </div>
          <div className="mt-1.5 flex items-baseline gap-2">
            <span className="text-xl font-bold text-[#172B4D]">
              {(perf.sessions?.current ?? 0).toLocaleString()}
            </span>
            <span className="text-xs font-semibold text-[#16A36A]">
              {perf.conversions?.current ?? 0} chuyển đổi
            </span>
          </div>
        </div>
      </div>

      {/* Claude SEO Data Analyst Diagnosis */}
      <div className="rounded-[12px] border border-[#2583E9]/20 bg-[#F5F9FF] p-4 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2 text-xs font-semibold text-[#172B4D]">
            <Sparkles className="h-4 w-4 text-[#2583E9]" />
            <span>Nhận định từ Chuyên gia Dữ liệu SEO (Claude Analyst)</span>
          </div>
          <Badge variant="outline" className="bg-white text-[10px] text-[#667085]">
            Engine: {diagnosis.analyst_model || (diagnosis.analyst_engine === 'anthropic' ? 'Claude Sonnet' : 'GA4/GSC Real-Time Engine')}
          </Badge>
        </div>
        <p className="text-xs sm:text-[13px] leading-relaxed text-[#172B4D]">
          {diagnosis.executive_summary}
        </p>
        {diagnosis.strategic_focus && (
          <p className="text-xs font-semibold text-[#2583E9]">
            Ưu tiên số 1: {diagnosis.strategic_focus}
          </p>
        )}
      </div>

      {/* Winners vs Declining Articles */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {/* Winners */}
        <div className="rounded-[12px] border border-[#16A36A]/25 bg-[#ECFDF5]/40 p-4 space-y-2.5">
          <div className="flex items-center justify-between">
            <h3 className="text-xs font-semibold text-[#172B4D] flex items-center gap-1.5">
              <TrendingUp className="h-4 w-4 text-[#16A36A]" />
              Bài đang LÊN (Winners — {winners.length})
            </h3>
            <Link href="/analytics" className="text-[11px] font-medium text-[#16A36A] hover:underline flex items-center gap-0.5">
              Chi tiết <ArrowUpRight className="h-3 w-3" />
            </Link>
          </div>
          {winners.length === 0 ? (
            <p className="text-xs text-[#667085] py-2">Chưa có bài tăng trưởng nổi bật trong kỳ này.</p>
          ) : (
            <div className="space-y-2">
              {winners.slice(0, 3).map((item, idx) => (
                <div key={idx} className="flex items-center justify-between gap-2 rounded-[9px] bg-white border border-[#E8EDF3] px-3 py-2 text-xs">
                  <div className="min-w-0">
                    {item.article_id ? (
                      <Link href={`/articles/${item.article_id}`} className="font-semibold text-[#172B4D] hover:text-[#2583E9] truncate block">
                        {item.title}
                      </Link>
                    ) : (
                      <span className="font-semibold text-[#172B4D] truncate block">{item.title}</span>
                    )}
                    <span className="text-[11px] text-[#667085]">
                      Hạng #{item.position} · {item.clicks.toLocaleString()} clicks · {item.conversions} chuyển đổi
                    </span>
                  </div>
                  <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5] shrink-0">
                    +{Math.abs(item.clicks_delta_pct)}%
                  </Badge>
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Declining */}
        <div className="rounded-[12px] border border-[#E35D5B]/25 bg-[#FEF2F2]/40 p-4 space-y-2.5">
          <div className="flex items-center justify-between">
            <h3 className="text-xs font-semibold text-[#172B4D] flex items-center gap-1.5">
              <TrendingDown className="h-4 w-4 text-[#E35D5B]" />
              Bài đang XUỐNG / Cần Cứu ({declining.length})
            </h3>
            <Link href="/analytics" className="text-[11px] font-medium text-[#E35D5B] hover:underline flex items-center gap-0.5">
              Xem tất cả <ArrowUpRight className="h-3 w-3" />
            </Link>
          </div>
          {declining.length === 0 ? (
            <p className="text-xs text-[#667085] py-2">Tuyệt vời! Chưa phát hiện bài nào tụt traffic đáng kể.</p>
          ) : (
            <div className="space-y-2">
              {declining.slice(0, 3).map((item, idx) => (
                <div key={idx} className="flex items-center justify-between gap-2 rounded-[9px] bg-white border border-[#E8EDF3] px-3 py-2 text-xs">
                  <div className="min-w-0">
                    {item.article_id ? (
                      <Link href={`/articles/${item.article_id}`} className="font-semibold text-[#172B4D] hover:text-[#2583E9] truncate block">
                        {item.title}
                      </Link>
                    ) : (
                      <span className="font-semibold text-[#172B4D] truncate block">{item.title}</span>
                    )}
                    <span className="text-[11px] text-[#667085]">
                      Hạng #{item.position} · CTR {item.ctr}%
                    </span>
                  </div>
                  <Badge className="bg-[#FEF2F2] text-[#E35D5B] hover:bg-[#FEF2F2] shrink-0">
                    {item.clicks_delta_pct}%
                  </Badge>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>

      {/* Aura Action Engine Proposals (1-Click Apply + Impact Tracking + Rollback) */}
      <div className="space-y-3 pt-2 border-t border-[#E8EDF3]">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Zap className="h-4 w-4 text-[#2583E9]" />
            <h3 className="text-sm font-semibold text-[#172B4D]">
              Đề Xuất Hành Động Tự Động từ Trợ Lý Aura ({impactSummary.pending_count} chờ duyệt · {impactSummary.executed_count} đã chạy)
            </h3>
          </div>
          <Link href="/chatbot" className="text-xs font-medium text-[#2583E9] hover:underline">
            Trao đổi sâu với Trợ lý Aura →
          </Link>
        </div>

        {visibleProposals.length === 0 ? (
          <div className="rounded-[12px] border border-dashed border-[#E8EDF3] bg-[#F8FAFC] p-5 text-center text-xs text-[#667085]">
            Bấm <strong>Phân tích bằng Claude API</strong> để Aura quét lại dữ liệu GA4 &amp; GSC và sinh kế hoạch hành động mới.
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            {visibleProposals.slice(0, 6).map((prop) => {
              const isExecuted = prop.status === 'executed';
              const isRolledBack = prop.status === 'rolled_back';
              return (
                <div
                  key={prop.id}
                  className={`flex flex-col justify-between rounded-[12px] border p-4 space-y-3 ${
                    isExecuted
                      ? 'border-[#16A36A]/30 bg-[#ECFDF5]/40'
                      : isRolledBack
                        ? 'border-[#E8EDF3] bg-[#F8FAFC] opacity-75'
                        : 'border-[#E8EDF3] bg-white hover:border-[#2583E9]/40'
                  }`}
                >
                  <div className="space-y-2">
                    <div className="flex items-center justify-between gap-2">
                      <Badge
                        className={`text-[10px] ${
                          prop.priority === 'critical'
                            ? 'bg-[#FEF2F2] text-[#E35D5B] hover:bg-[#FEF2F2]'
                            : prop.priority === 'high'
                              ? 'bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FEF6E7]'
                              : 'bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF]'
                        }`}
                      >
                        {ACTION_TYPE_LABELS[prop.action_type] || prop.action_type}
                      </Badge>

                      {prop.status === 'pending' && (
                        <button
                          type="button"
                          onClick={() => handleDismiss(prop.id)}
                          className="text-[#98A2B3] hover:text-[#667085] cursor-pointer"
                          title="Bỏ qua đề xuất này"
                        >
                          <X className="h-3.5 w-3.5" />
                        </button>
                      )}
                    </div>

                    <p className="text-xs font-semibold text-[#172B4D] line-clamp-2">{prop.title}</p>
                    <p className="text-[11px] text-[#667085] leading-relaxed line-clamp-3">{prop.rationale}</p>

                    {prop.expected_impact && (
                      <p className="text-[11px] font-medium text-[#16A36A]">
                        Dự kiến: {prop.expected_impact}
                      </p>
                    )}

                    {isExecuted && prop.impact_metrics && (
                      <div className="rounded-[8px] bg-white border border-[#16A36A]/20 p-2 text-[11px] text-[#172B4D] space-y-0.5">
                        <p className="font-semibold text-[#16A36A] flex items-center gap-1">
                          <CheckCircle2 className="h-3.5 w-3.5" />
                          Đã thực thi ({prop.impact_metrics.days_elapsed ?? 0} ngày theo dõi)
                        </p>
                        {prop.impact_metrics.execution_summary && (
                          <p className="text-[#667085]">{prop.impact_metrics.execution_summary}</p>
                        )}
                        {prop.impact_metrics.needs_rollback_review && (
                          <p className="text-[#E35D5B] font-semibold flex items-center gap-1">
                            <AlertTriangle className="h-3 w-3" /> Cảnh báo: nên cân nhắc Rollback!
                          </p>
                        )}
                      </div>
                    )}
                  </div>

                  <div className="flex items-center gap-2 pt-2 border-t border-[#E8EDF3]">
                    {prop.status === 'pending' ? (
                      <Button
                        size="sm"
                        onClick={() => handleExecute(prop.id)}
                        disabled={executingId === prop.id}
                        className="w-full h-8 rounded-[8px] bg-[#2583E9] hover:bg-[#1474D4] text-white text-xs font-semibold gap-1.5"
                      >
                        {executingId === prop.id ? (
                          <Loader2 className="h-3.5 w-3.5 animate-spin" />
                        ) : (
                          <Zap className="h-3.5 w-3.5" />
                        )}
                        Áp dụng 1-Click
                      </Button>
                    ) : isExecuted && prop.previous_snapshot ? (
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => handleRollback(prop.id)}
                        disabled={rollingBackId === prop.id}
                        className="w-full h-8 rounded-[8px] text-xs gap-1.5 text-[#667085] hover:text-[#E35D5B]"
                      >
                        {rollingBackId === prop.id ? (
                          <Loader2 className="h-3.5 w-3.5 animate-spin" />
                        ) : (
                          <RotateCcw className="h-3.5 w-3.5" />
                        )}
                        Hoàn tác (Rollback 1-Click)
                      </Button>
                    ) : (
                      <span className="text-[11px] font-medium text-[#667085] w-full text-center">
                        {isRolledBack ? 'Đã hoàn tác về bản trước' : 'Đang theo dõi hiệu quả T+7/14/30'}
                      </span>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );
}
