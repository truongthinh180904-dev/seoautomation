"use client";

import React, { useState } from 'react';
import {
  TrendingDown,
  Sparkles,
  AlertTriangle,
  Layers,
  MousePointerClick,
  Activity,
  ArrowUpRight,
  CheckCircle2,
  X,
  Loader2,
  ChevronRight
} from 'lucide-react';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  SeoInsightItem,
  InsightType,
  InsightSeverity,
  useDismissInsight,
  useActionInsight
} from '@/hooks/useSeoInsights';
import Link from 'next/link';

interface InsightCardProps {
  insight: SeoInsightItem;
  onOptimized?: (insight: SeoInsightItem) => void;
}

const TYPE_CONFIG: Record<
  InsightType,
  { label: string; icon: React.ComponentType<{ className?: string }>; colorClass: string; bgClass: string }
> = {
  ranking_drop: {
    label: 'Tụt Hạng SERP',
    icon: TrendingDown,
    colorClass: 'text-[#E35D5B]',
    bgClass: 'bg-[#FEF2F2] border-[#FECACA]',
  },
  clicks_drop: {
    label: 'Sụt Giảm Clicks',
    icon: AlertTriangle,
    colorClass: 'text-[#B87A14]',
    bgClass: 'bg-[#FEF6E7] border-[#E9A23B]/30',
  },
  high_imp_low_ctr: {
    label: 'Cơ Hội Tăng CTR',
    icon: MousePointerClick,
    colorClass: 'text-[#2583E9]',
    bgClass: 'bg-[#EAF3FF] border-[#2583E9]/20',
  },
  traffic_decay: {
    label: 'Suy Giảm Traffic',
    icon: Activity,
    colorClass: 'text-[#B87A14]',
    bgClass: 'bg-[#FEF6E7] border-[#E9A23B]/30',
  },
  striking_distance: {
    label: 'Cơ Hội Bứt Phá Top 3',
    icon: Sparkles,
    colorClass: 'text-[#16A36A]',
    bgClass: 'bg-[#ECFDF5] border-[#16A36A]/20',
  },
  cannibalization: {
    label: 'Xung Đột Từ Khóa',
    icon: Layers,
    colorClass: 'text-[#2583E9]',
    bgClass: 'bg-[#EAF3FF] border-[#2583E9]/20',
  },
  high_traffic_low_engagement: {
    label: 'Tương Tác Thấp',
    icon: AlertTriangle,
    colorClass: 'text-[#B87A14]',
    bgClass: 'bg-[#FEF6E7] border-[#E9A23B]/30',
  },
  stale_content: {
    label: 'Nội Dung Cũ',
    icon: Activity,
    colorClass: 'text-[#667085]',
    bgClass: 'bg-[#F1F5F9] border-[#E8EDF3]',
  },
};

const SEVERITY_CONFIG: Record<InsightSeverity, { label: string; badgeClass: string }> = {
  critical: {
    label: 'Khẩn Cấp',
    badgeClass: 'bg-[#FEF2F2] text-[#E35D5B] border-[#FECACA]',
  },
  warning: {
    label: 'Cảnh Báo',
    badgeClass: 'bg-[#FEF6E7] text-[#B87A14] border-[#E9A23B]/30',
  },
  info: {
    label: 'Cơ Hội Vàng',
    badgeClass: 'bg-[#EAF3FF] text-[#2583E9] border-[#2583E9]/20',
  },
};

export function InsightCard({ insight, onOptimized }: InsightCardProps) {
  const [isDismissing, setIsDismissing] = useState(false);
  const [isActioning, setIsActioning] = useState(false);

  const dismissMutation = useDismissInsight();
  const actionMutation = useActionInsight();

  const typeConfig = TYPE_CONFIG[insight.type] ?? {
    label: 'Phân Tích SEO',
    icon: Sparkles,
    colorClass: 'text-blue-600',
    bgClass: 'bg-blue-50 border-blue-200',
  };

  const severityConfig = SEVERITY_CONFIG[insight.severity] ?? {
    label: 'Thông Báo',
    badgeClass: 'bg-slate-100 text-slate-700 border-slate-200',
  };

  const Icon = typeConfig.icon;
  const snapshot = insight.metrics_snapshot;
  const score = insight.opportunity_score;

  // Determine score color
  const scoreColor =
    score >= 85
      ? 'text-[#16A36A] bg-[#ECFDF5] border-[#16A36A]/20'
      : score >= 70
        ? 'text-[#2583E9] bg-[#EAF3FF] border-[#2583E9]/20'
        : 'text-[#B87A14] bg-[#FEF6E7] border-[#E9A23B]/30';

  const handleDismiss = async () => {
    try {
      setIsDismissing(true);
      await dismissMutation.mutateAsync(insight.id);
    } finally {
      setIsDismissing(false);
    }
  };

  const handleAction = async () => {
    try {
      setIsActioning(true);
      await actionMutation.mutateAsync({
        insightId: insight.id,
        action: 'in_progress',
      });
      if (onOptimized) {
        onOptimized(insight);
      }
    } finally {
      setIsActioning(false);
    }
  };

  return (
    <Card className="group relative overflow-hidden rounded-[14px] border border-[#E8EDF3] bg-white py-0 transition-colors hover:border-[#D5E0EC]">
      <CardContent className="p-5">
        {/* Header Badges & Type */}
        <div className="flex items-start justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <span
              className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-medium ${typeConfig.bgClass} ${typeConfig.colorClass}`}
            >
              <Icon className="h-3.5 w-3.5" />
              {typeConfig.label}
            </span>

            <Badge variant="outline" className={`text-[11px] font-medium ${severityConfig.badgeClass}`}>
              {severityConfig.label}
            </Badge>

            {insight.status === 'in_progress' && (
              <Badge variant="secondary" className="text-[11px] font-medium">
                Đang xử lý
              </Badge>
            )}
          </div>

          {/* Opportunity Score Indicator */}
          <div className="flex items-center gap-1.5 text-right">
            <div
              className={`flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${scoreColor}`}
              title="Điểm tiềm năng tăng trưởng SEO (0 - 100)"
            >
              <ArrowUpRight className="h-3.5 w-3.5" />
              <span>Tiềm năng {score}/100</span>
            </div>
          </div>
        </div>

        {/* Title & Description */}
        <div className="mt-3">
          <h4 className="text-[15px] font-semibold text-[#172B4D] group-hover:text-[#2583E9] transition-colors line-clamp-1">
            {insight.title}
          </h4>
          <p className="mt-1.5 text-xs text-[#667085] leading-relaxed line-clamp-2">
            {insight.description}
          </p>
        </div>

        {/* Metrics Highlights Bar */}
        <div className="mt-3.5 flex flex-wrap items-center gap-2 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3] p-2.5 text-xs text-[#172B4D]">
          {snapshot.current_position !== undefined && snapshot.previous_position !== undefined && (
            <div className="flex items-center gap-1">
              <span className="font-medium text-[#667085]">Thứ hạng:</span>
              <span className="font-semibold text-[#E35D5B]">#{snapshot.current_position}</span>
              <span className="text-[#98A2B3]">←</span>
              <span className="font-medium text-[#667085]">#{snapshot.previous_position}</span>
              <span className="text-[#E35D5B] text-[11px] font-medium">(-{snapshot.drop_amount} bậc)</span>
            </div>
          )}

          {snapshot.impressions !== undefined && (
            <div className="flex items-center gap-1 border-l border-[#E8EDF3] pl-2">
              <span className="font-medium text-[#667085]">Hiển thị:</span>
              <span className="font-semibold text-[#172B4D]">
                {Number(snapshot.impressions).toLocaleString()}
              </span>
            </div>
          )}

          {snapshot.ctr_percent !== undefined && (
            <div className="flex items-center gap-1 border-l border-[#E8EDF3] pl-2">
              <span className="font-medium text-[#667085]">CTR:</span>
              <span className="font-semibold text-[#2583E9]">{snapshot.ctr_percent}%</span>
            </div>
          )}

          {snapshot.avg_position !== undefined && snapshot.current_position === undefined && (
            <div className="flex items-center gap-1 border-l border-[#E8EDF3] pl-2">
              <span className="font-medium text-[#667085]">Hạng TB:</span>
              <span className="font-semibold text-[#16A36A]">#{snapshot.avg_position}</span>
            </div>
          )}

          {snapshot.decay_percent !== undefined && (
            <div className="flex items-center gap-1 border-l border-[#E8EDF3] pl-2">
              <span className="font-medium text-[#667085]">Giảm 4 tuần:</span>
              <span className="font-semibold text-[#E9A23B]">-{snapshot.decay_percent}%</span>
            </div>
          )}

          {snapshot.competing_urls_count !== undefined && (
            <div className="flex items-center gap-1 border-l border-[#E8EDF3] pl-2">
              <span className="font-medium text-[#667085]">Trang xung đột:</span>
              <span className="font-semibold text-[#2583E9]">{snapshot.competing_urls_count} trang</span>
            </div>
          )}

          {snapshot.engagement_rate_percent !== undefined && (
            <div className="flex items-center gap-1 border-l border-[#E8EDF3] pl-2">
              <span className="font-medium text-[#667085]">Tương tác:</span>
              <span className="font-semibold text-[#E9A23B]">{snapshot.engagement_rate_percent}%</span>
            </div>
          )}
        </div>

        {/* Action Buttons Footer */}
        <div className="mt-4 flex items-center justify-between gap-2 border-t border-[#E8EDF3] pt-3">
          <div className="text-[11px] font-medium text-[#98A2B3]">
            {insight.suggested_action === 'optimize_title_meta' && 'Gợi ý: Tối ưu Title & Meta Description'}
            {insight.suggested_action === 'refresh_content' && 'Gợi ý: Làm mới bài viết với AI Copilot'}
            {insight.suggested_action === 'add_internal_links' && 'Gợi ý: Thêm 2-3 liên kết nội bộ để đẩy Top 3'}
            {insight.suggested_action === 'canonicalize_or_merge' && 'Gợi ý: Hợp nhất nội dung hoặc đặt thẻ Canonical'}
            {insight.suggested_action === 'investigate_drop' && 'Gợi ý: Kiểm tra đối thủ và từ khóa phụ'}
            {insight.suggested_action === 'improve_content_engagement' && 'Gợi ý: Thêm mục lục và lời kêu gọi hành động'}
          </div>

          <div className="flex items-center gap-2">
            <Button
              variant="ghost"
              size="sm"
              disabled={isDismissing || isActioning}
              onClick={handleDismiss}
              className="h-8 px-2.5 text-xs text-[#667085] hover:text-[#172B4D]"
            >
              {isDismissing ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <X className="mr-1 h-3.5 w-3.5" />}
              Bỏ qua
            </Button>

            {insight.article_id ? (
              <Button asChild size="sm" className="h-8 px-3 text-xs">
                <Link href={`/content-studio/${insight.article_id}`}>
                  Tối ưu ngay
                  <ChevronRight className="ml-1 h-3.5 w-3.5" />
                </Link>
              </Button>
            ) : (
              <Button
                size="sm"
                disabled={isActioning}
                onClick={handleAction}
                className="h-8 px-3 text-xs"
              >
                {isActioning ? (
                  <Loader2 className="mr-1 h-3.5 w-3.5 animate-spin" />
                ) : (
                  <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                )}
                Xử lý
              </Button>
            )}
          </div>
        </div>
      </CardContent>
    </Card>
  );
}
