"use client";

import React, { useState } from 'react';
import {
  ComposedChart,
  Area,
  Line,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from 'recharts';
import {
  TrendingUp,
  TrendingDown,
  MousePointerClick,
  Eye,
  Percent,
  Search,
  Activity,
  Users,
  Target,
  Clock,
} from 'lucide-react';
import { SeoPerformanceOverviewData } from '@/hooks/useSeoPerformance';

interface SeoPerformanceOverviewProps {
  data?: SeoPerformanceOverviewData;
  isLoading?: boolean;
}

interface ChartTooltipPayloadItem {
  value?: number | string;
  name?: string;
  color?: string;
}

interface CustomChartTooltipProps {
  active?: boolean;
  payload?: ChartTooltipPayloadItem[];
  label?: string;
}

function CustomTooltip({ active, payload, label }: CustomChartTooltipProps) {
  if (!active || !payload?.length) return null;

  return (
    <div className="bg-white border border-[#E8EDF3] rounded-[12px] shadow-[0_4px_12px_rgba(16,24,40,0.08)] p-3 text-xs">
      <p className="font-semibold text-[#172B4D] mb-1.5 border-b border-[#E8EDF3] pb-1">{label}</p>
      <div className="space-y-1">
        {payload.map((item, idx) => (
          <div key={idx} className="flex items-center justify-between gap-4">
            <span className="flex items-center gap-1.5 text-[#667085]">
              <span className="w-2 h-2 rounded-full" style={{ backgroundColor: item.color }} />
              {item.name}:
            </span>
            <span className="font-semibold text-[#172B4D]">
              {typeof item.value === 'number' ? item.value.toLocaleString() : item.value}
            </span>
          </div>
        ))}
      </div>
    </div>
  );
}

export default function SeoPerformanceOverview({ data, isLoading }: SeoPerformanceOverviewProps) {
  const [metricTab, setMetricTab] = useState<'gsc' | 'ga4'>('gsc');
  const [mounted, setMounted] = useState(false);

  React.useEffect(() => {
    setMounted(true);
  }, []);

  if (isLoading) {
    return (
      <div className="space-y-6">
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
          {[...Array(4)].map((_, i) => (
            <div key={i} className="h-28 bg-[#F1F5F9] rounded-[14px] animate-pulse" />
          ))}
        </div>
        <div className="h-80 bg-[#F1F5F9] rounded-[14px] animate-pulse" />
      </div>
    );
  }

  const summary = data?.summary;
  const timeseries = data?.timeseries ?? [];

  const chartData = timeseries.map((pt) => ({
    date: pt.date.slice(5), // MM-DD
    clicks: pt.clicks,
    impressions: pt.impressions,
    ctr: Number((pt.ctr * 100).toFixed(2)),
    position: pt.position,
    sessions: pt.sessions,
    active_users: pt.active_users,
    conversions: pt.conversions,
  }));

  const renderDelta = (delta?: number, isPositiveGood = true) => {
    if (delta === undefined || isNaN(delta)) return null;

    const isPositive = delta > 0;
    const isZero = delta === 0;

    let isFavorable = isPositive;
    if (!isPositiveGood) {
      isFavorable = !isPositive;
    }

    const colorClass = isZero
      ? 'text-[#667085] bg-[#F1F5F9]'
      : isFavorable
      ? 'text-[#16A36A] bg-[#ECFDF5]'
      : 'text-[#E35D5B] bg-[#FEF2F2]';

    return (
      <span className={`inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-xs font-semibold ${colorClass}`}>
        {!isZero && (isPositive ? <TrendingUp className="w-3 h-3" /> : <TrendingDown className="w-3 h-3" />)}
        {isPositive ? `+${delta}%` : `${delta}%`}
      </span>
    );
  };

  interface KpiCardItem {
    label: string;
    value: string;
    delta?: number;
    icon: React.ReactNode;
    iconBg: string;
    isPosition?: boolean;
  }

  const gscKpiCards: KpiCardItem[] = [
    {
      label: 'Tổng lượt nhấp (Clicks)',
      value: summary?.clicks.current.toLocaleString() ?? '0',
      delta: summary?.clicks.delta_percent,
      icon: <MousePointerClick className="w-5 h-5 text-[#2583E9]" />,
      iconBg: 'bg-[#EAF3FF]',
    },
    {
      label: 'Tổng lượt hiển thị (Impressions)',
      value: summary?.impressions.current.toLocaleString() ?? '0',
      delta: summary?.impressions.delta_percent,
      icon: <Eye className="w-5 h-5 text-[#3895E8]" />,
      iconBg: 'bg-[#EAF3FF]',
    },
    {
      label: 'Tỷ lệ CTR trung bình',
      value: summary ? `${(summary.ctr.current * 100).toFixed(2)}%` : '0.00%',
      delta: summary?.ctr.delta_percent,
      icon: <Percent className="w-5 h-5 text-[#16A36A]" />,
      iconBg: 'bg-[#ECFDF5]',
    },
    {
      label: 'Vị trí Google TB',
      value: summary?.position.current ? summary.position.current.toFixed(1) : '0.0',
      delta: summary?.position.delta_value,
      isPosition: true,
      icon: <Search className="w-5 h-5 text-[#E9A23B]" />,
      iconBg: 'bg-[#FEF6E7]',
    },
  ];

  const ga4KpiCards: KpiCardItem[] = [
    {
      label: 'Phiên truy cập (Sessions)',
      value: summary?.sessions.current.toLocaleString() ?? '0',
      delta: summary?.sessions.delta_percent,
      icon: <Activity className="w-5 h-5 text-[#2583E9]" />,
      iconBg: 'bg-[#EAF3FF]',
    },
    {
      label: 'Người dùng hoạt động',
      value: summary?.active_users.current.toLocaleString() ?? '0',
      delta: summary?.active_users.delta_percent,
      icon: <Users className="w-5 h-5 text-[#3895E8]" />,
      iconBg: 'bg-[#EAF3FF]',
    },
    {
      label: 'Tỷ lệ tương tác',
      value: summary ? `${(summary.engagement_rate.current * 100).toFixed(1)}%` : '0.0%',
      delta: summary?.engagement_rate.delta_percent,
      icon: <Clock className="w-5 h-5 text-[#16A36A]" />,
      iconBg: 'bg-[#ECFDF5]',
    },
    {
      label: 'Lượt chuyển đổi',
      value: summary?.conversions.current.toLocaleString() ?? '0',
      delta: summary?.conversions.delta_percent,
      icon: <Target className="w-5 h-5 text-[#E9A23B]" />,
      iconBg: 'bg-[#FEF6E7]',
    },
  ];

  const activeCards = metricTab === 'gsc' ? gscKpiCards : ga4KpiCards;

  return (
    <div className="space-y-6">
      {/* Switcher & Period Indicator */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div className="inline-flex p-1 bg-[#F1F5F9] rounded-[11px] border border-[#E8EDF3]">
          <button
            type="button"
            onClick={() => setMetricTab('gsc')}
            className={`px-4 py-1.5 rounded-[8px] text-xs font-semibold transition-all cursor-pointer ${
              metricTab === 'gsc'
                ? 'bg-white text-[#2583E9] shadow-[0_1px_2px_rgba(16,24,40,0.06)]'
                : 'text-[#667085] hover:text-[#172B4D]'
            }`}
          >
            Google Search Console
          </button>
          <button
            type="button"
            onClick={() => setMetricTab('ga4')}
            className={`px-4 py-1.5 rounded-[8px] text-xs font-semibold transition-all cursor-pointer ${
              metricTab === 'ga4'
                ? 'bg-white text-[#2583E9] shadow-[0_1px_2px_rgba(16,24,40,0.06)]'
                : 'text-[#667085] hover:text-[#172B4D]'
            }`}
          >
            Google Analytics 4
          </button>
        </div>

        {data?.compare && data.compare_date_from && (
          <span className="text-xs font-medium text-[#667085] bg-white border border-[#E8EDF3] px-3 py-1.5 rounded-full">
            Đối chiếu với kỳ trước ({data.compare_date_from} → {data.compare_date_to})
          </span>
        )}
      </div>

      {/* KPI Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {activeCards.map((card, idx) => (
          <div
            key={idx}
            className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5 transition-colors hover:border-[#D5DFEC]"
          >
            <div className="flex items-center justify-between mb-3">
              <span className={`flex h-10 w-10 items-center justify-center rounded-[10px] ${card.iconBg}`}>
                {card.icon}
              </span>
              {card.isPosition ? (
                card.delta !== undefined ? (
                  <span
                    className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${
                      card.delta < 0
                        ? 'text-[#16A36A] bg-[#ECFDF5]'
                        : card.delta > 0
                        ? 'text-[#E35D5B] bg-[#FEF2F2]'
                        : 'text-[#667085] bg-[#F1F5F9]'
                    }`}
                  >
                    {card.delta < 0 ? `▲ ${Math.abs(card.delta)}` : card.delta > 0 ? `▼ ${card.delta}` : '0.0'}
                  </span>
                ) : null
              ) : (
                renderDelta(card.delta)
              )}
            </div>
            <div className="text-2xl font-bold text-[#172B4D] tracking-tight">{card.value}</div>
            <div className="text-xs font-medium text-[#667085] mt-1">
              {card.label}
            </div>
          </div>
        ))}
      </div>

      {/* Recharts Area Chart */}
      <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5">
        <div className="flex items-center justify-between mb-5">
          <div>
            <h3 className="text-[15px] font-semibold text-[#172B4D]">
              {metricTab === 'gsc'
                ? 'Biểu đồ Hiệu suất Tìm kiếm (Clicks & Impressions)'
                : 'Biểu đồ Truy cập Website (Sessions & Active Users)'}
            </h3>
            <p className="text-xs text-[#667085] mt-0.5">
              Dữ liệu chuỗi thời gian phân tách theo từng ngày
            </p>
          </div>
        </div>

        {chartData.length > 0 ? (
          <div className="h-72 w-full min-h-[260px]">
            {mounted && (
            <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={260}>
              {metricTab === 'gsc' ? (
                <ComposedChart data={chartData} margin={{ top: 8, right: 12, left: -10, bottom: 0 }}>
                  <defs>
                    <linearGradient id="clicksGrad" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="5%" stopColor="#2583E9" stopOpacity={0.2} />
                      <stop offset="95%" stopColor="#2583E9" stopOpacity={0} />
                    </linearGradient>
                    <linearGradient id="impGrad" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="5%" stopColor="#16A36A" stopOpacity={0.14} />
                      <stop offset="95%" stopColor="#16A36A" stopOpacity={0} />
                    </linearGradient>
                  </defs>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E8EDF3" />
                  <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#98A2B3' }} />
                  <YAxis yAxisId="left" tick={{ fontSize: 11, fill: '#98A2B3' }} />
                  <YAxis
                    yAxisId="right"
                    orientation="right"
                    tick={{ fontSize: 11, fill: '#16A36A' }}
                  />
                  <Tooltip content={<CustomTooltip />} />
                  <Legend />
                  <Area
                    yAxisId="left"
                    type="monotone"
                    dataKey="clicks"
                    name="Lượt nhấp (Clicks)"
                    stroke="#2583E9"
                    fill="url(#clicksGrad)"
                    strokeWidth={2}
                  />
                  <Line
                    yAxisId="right"
                    type="monotone"
                    dataKey="impressions"
                    name="Lượt hiển thị (Impressions)"
                    stroke="#16A36A"
                    strokeWidth={2}
                    dot={false}
                  />
                </ComposedChart>
              ) : (
                <ComposedChart data={chartData} margin={{ top: 8, right: 12, left: -10, bottom: 0 }}>
                  <defs>
                    <linearGradient id="sessionsGrad" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="5%" stopColor="#2583E9" stopOpacity={0.2} />
                      <stop offset="95%" stopColor="#2583E9" stopOpacity={0} />
                    </linearGradient>
                  </defs>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E8EDF3" />
                  <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#98A2B3' }} />
                  <YAxis tick={{ fontSize: 11, fill: '#98A2B3' }} />
                  <Tooltip content={<CustomTooltip />} />
                  <Legend />
                  <Area
                    type="monotone"
                    dataKey="sessions"
                    name="Phiên truy cập (Sessions)"
                    stroke="#2583E9"
                    fill="url(#sessionsGrad)"
                    strokeWidth={2}
                  />
                  <Line
                    type="monotone"
                    dataKey="active_users"
                    name="Người dùng hoạt động"
                    stroke="#16A36A"
                    strokeWidth={2}
                    dot={false}
                  />
                </ComposedChart>
              )}
            </ResponsiveContainer>
            )}
          </div>
        ) : (
          <div className="h-64 flex items-center justify-center text-[#98A2B3] text-sm font-medium">
            Chưa có dữ liệu chuỗi thời gian cho khoảng ngày này.
          </div>
        )}
      </div>
    </div>
  );
}
