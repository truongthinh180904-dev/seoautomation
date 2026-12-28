"use client";

import React from 'react';
import {
  ComposedChart, Line, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, Legend, Area
} from 'recharts';
import { useAnalyticsSummary } from '@/hooks/useAnalytics';

interface AIUsageChartProps {
  days: number;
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
      <p className="text-[#2583E9]">Credit đã dùng: <strong>{Number(payload[0]?.value || 0).toLocaleString()} cr</strong></p>
      <p className="text-[#16A36A]">Số tác vụ: <strong>{payload[1]?.value ?? 0}</strong></p>
    </div>
  );
}

export default function AIUsageChart({ days }: AIUsageChartProps) {
  const { data, isLoading } = useAnalyticsSummary(days);
  const [mounted, setMounted] = React.useState(false);

  React.useEffect(() => {
    setMounted(true);
  }, []);

  const chartData = (data?.credit_history_daily ?? []).map((row) => ({
    date: row.date?.slice(5),
    credits: row.credits_used ?? 0,
    tasks: row.tx_count ?? 0,
  }));

  if (isLoading) {
    return <div className="h-72 bg-[#F8FAFC] rounded-[12px] animate-pulse flex items-center justify-center text-[#98A2B3] text-sm font-medium">Đang tải biểu đồ Credit...</div>;
  }

  if (!chartData.length) {
    return <div className="h-72 bg-[#F8FAFC] rounded-[12px] flex items-center justify-center text-[#98A2B3] text-sm font-medium">Chưa có dữ liệu tiêu thụ Credit trong khoảng thời gian này.</div>;
  }

  return (
    <div className="h-72 w-full min-h-[260px]">
      {mounted && (
        <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={260}>
          <ComposedChart data={chartData} margin={{ top: 4, right: 8, left: 0, bottom: 0 }}>
            <defs>
              <linearGradient id="creditGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="5%" stopColor="#2583E9" stopOpacity={0.18} />
                <stop offset="95%" stopColor="#2583E9" stopOpacity={0} />
              </linearGradient>
            </defs>
            <CartesianGrid strokeDasharray="3 3" stroke="#E8EDF3" />
            <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#98A2B3' }} />
            <YAxis tick={{ fontSize: 11, fill: '#98A2B3' }} tickFormatter={(v) => `${v} cr`} />
            <Tooltip content={<CustomTooltip />} />
            <Legend />
            <Area type="monotone" dataKey="credits" name="Credit tiêu thụ" stroke="#2583E9" fill="url(#creditGrad)" strokeWidth={2} dot={false} />
            <Line type="monotone" dataKey="tasks" name="Số tác vụ" stroke="#16A36A" strokeWidth={1.5} dot={false} />
          </ComposedChart>
        </ResponsiveContainer>
      )}
    </div>
  );
}
