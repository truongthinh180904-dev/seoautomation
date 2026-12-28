"use client";

import React from 'react';
import { PieChart, Pie, Cell, Tooltip, Legend, ResponsiveContainer, BarChart, Bar, XAxis, YAxis, CartesianGrid } from 'recharts';
import { useAnalyticsSummary, useFailingAgents } from '@/hooks/useAnalytics';

const STATUS_COLORS: Record<string, string> = {
  draft:      '#98A2B3',
  review:     '#2583E9',
  approved:   '#16A36A',
  publishing: '#3895E8',
  published:  '#15803D',
  rejected:   '#E9A23B',
  failed:     '#E35D5B',
};

const STATUS_LABELS: Record<string, string> = {
  draft: 'Nháp', review: 'Chờ duyệt', approved: 'Đã duyệt',
  publishing: 'Đang đăng', published: 'Đã đăng', rejected: 'Từ chối', failed: 'Lỗi',
};

interface PublishingStatsProps {
  days: number;
}

interface FailingAgentRow {
  agent_type?: string;
  count?: number;
}

export default function PublishingStats({ days }: PublishingStatsProps) {
  const summary = useAnalyticsSummary(days);
  const agents = useFailingAgents(days);

  const donutData = Object.entries(summary.data?.by_status ?? {}).map(([status, count]) => ({
    name: STATUS_LABELS[status] ?? status,
    value: count as number,
    color: STATUS_COLORS[status] ?? '#cbd5e1',
  })).filter(d => d.value > 0);

  const agentData = ((agents.data?.data ?? []) as FailingAgentRow[]).map((row) => ({
    agent: row.agent_type?.replace(/_/g, ' '),
    lỗi: row.count ?? 0,
  }));

  const kpiCards = [
    { label: 'Tổng bài viết', value: summary.data?.total ?? '--', accent: 'text-[#2583E9]', badgeBg: 'bg-[#EAF3FF]' },
    { label: 'Điểm SEO TB', value: summary.data?.avg_seo ? `${summary.data.avg_seo}` : '--', accent: 'text-[#16A36A]', badgeBg: 'bg-[#ECFDF5]' },
    { label: 'Số từ TB', value: summary.data?.avg_words ? `${(summary.data.avg_words).toLocaleString()}` : '--', accent: 'text-[#3895E8]', badgeBg: 'bg-[#EAF3FF]' },
    { label: 'Credit đã dùng', value: `${(summary.data?.total_credits_used ?? 0).toLocaleString()} cr`, accent: 'text-[#E9A23B]', badgeBg: 'bg-[#FEF6E7]' },
  ];

  return (
    <div className="space-y-6">
      {/* KPI cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {kpiCards.map((kpi) => (
          <div key={kpi.label} className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5">
            {summary.isLoading
              ? <div className="h-8 bg-[#F1F5F9] rounded-[8px] animate-pulse mb-2 w-16" />
              : <div className={`text-2xl font-bold tracking-tight ${kpi.accent}`}>{kpi.value}</div>
            }
            <div className="text-xs font-medium text-[#667085] mt-1.5">{kpi.label}</div>
          </div>
        ))}
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Donut chart */}
        <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5">
          <h3 className="text-[15px] font-semibold text-[#172B4D] mb-4">Bài viết theo trạng thái</h3>
          {donutData.length > 0 ? (
            <ResponsiveContainer width="100%" height={240}>
              <PieChart>
                <Pie data={donutData} cx="50%" cy="50%" innerRadius={60} outerRadius={95} paddingAngle={3} dataKey="value">
                  {donutData.map((entry, i) => (
                    <Cell key={i} fill={entry.color} />
                  ))}
                </Pie>
                <Tooltip formatter={(v: unknown) => [`${v} bài`, '']} />
                <Legend iconType="circle" iconSize={10} />
              </PieChart>
            </ResponsiveContainer>
          ) : (
            <div className="h-60 flex items-center justify-center text-[#98A2B3] text-sm font-medium">Chưa có dữ liệu</div>
          )}
        </div>

        {/* Failing agents */}
        <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5">
          <h3 className="text-[15px] font-semibold text-[#172B4D] mb-4">Agent hay thất bại nhất</h3>
          {agentData.length > 0 ? (
            <ResponsiveContainer width="100%" height={240}>
              <BarChart data={agentData} layout="vertical" margin={{ left: 16 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="#E8EDF3" horizontal={false} />
                <XAxis type="number" tick={{ fontSize: 11, fill: '#98A2B3' }} />
                <YAxis type="category" dataKey="agent" tick={{ fontSize: 11, fill: '#667085' }} width={110} />
                <Tooltip />
                <Bar dataKey="lỗi" fill="#E35D5B" radius={[0, 6, 6, 0]} />
              </BarChart>
            </ResponsiveContainer>
          ) : (
            <div className="h-60 flex items-center justify-center text-[#98A2B3] text-sm font-medium">🎉 Không có agent lỗi!</div>
          )}
        </div>
      </div>
    </div>
  );
}
