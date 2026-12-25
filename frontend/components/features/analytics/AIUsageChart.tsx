"use client";

import React from 'react';
import {
  ComposedChart, Line, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, Legend, Area
} from 'recharts';
import { useAICosts } from '@/hooks/useAnalytics';

interface AIUsageChartProps {
  days: number;
}

interface AICostRow {
  date?: string;
  total_cost?: number | string;
  calls?: number;
  tokens?: number;
}

interface ChartTooltipProps {
  active?: boolean;
  payload?: Array<{ value?: number | string }>;
  label?: string;
}

function CustomTooltip({ active, payload, label }: ChartTooltipProps) {
  if (!active || !payload?.length) return null;

  return (
    <div className="bg-white border border-[#E8EDF3] rounded-[12px] shadow-[0_4px_12px_rgba(16,24,40,0.08)] p-3 text-xs">
      <p className="font-semibold text-[#172B4D] mb-1">{label}</p>
      <p className="text-[#2583E9]">Chi phí: <strong>${payload[0]?.value}</strong></p>
      <p className="text-[#16A36A]">Lượt gọi: <strong>{payload[1]?.value}</strong></p>
    </div>
  );
}

export default function AIUsageChart({ days }: AIUsageChartProps) {
  const { data, isLoading } = useAICosts(days);

  const chartData = ((data?.data ?? []) as AICostRow[]).map((row) => ({
    date: row.date?.slice(5), // "MM-DD"
    cost: parseFloat(Number(row.total_cost).toFixed(4)),
    calls: row.calls ?? 0,
    tokens: row.tokens ?? 0,
  }));

  if (isLoading) {
    return <div className="h-72 bg-[#F8FAFC] rounded-[12px] animate-pulse flex items-center justify-center text-[#98A2B3] text-sm font-medium">Đang tải biểu đồ...</div>;
  }

  if (!chartData.length) {
    return <div className="h-72 bg-[#F8FAFC] rounded-[12px] flex items-center justify-center text-[#98A2B3] text-sm font-medium">Chưa có dữ liệu AI trong khoảng thời gian này.</div>;
  }

  return (
    <ResponsiveContainer width="100%" height={288}>
      <ComposedChart data={chartData} margin={{ top: 4, right: 8, left: 0, bottom: 0 }}>
        <defs>
          <linearGradient id="costGrad" x1="0" y1="0" x2="0" y2="1">
            <stop offset="5%" stopColor="#2583E9" stopOpacity={0.16} />
            <stop offset="95%" stopColor="#2583E9" stopOpacity={0} />
          </linearGradient>
        </defs>
        <CartesianGrid strokeDasharray="3 3" stroke="#E8EDF3" />
        <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#98A2B3' }} />
        <YAxis tick={{ fontSize: 11, fill: '#98A2B3' }} tickFormatter={v => `$${v}`} />
        <Tooltip content={<CustomTooltip />} />
        <Legend />
        <Area type="monotone" dataKey="cost" name="Chi phí (USD)" stroke="#2583E9" fill="url(#costGrad)" strokeWidth={2} dot={false} />
        <Line type="monotone" dataKey="calls" name="Lượt gọi" stroke="#16A36A" strokeWidth={1.5} dot={false} yAxisId={0} />
      </ComposedChart>
    </ResponsiveContainer>
  );
}
