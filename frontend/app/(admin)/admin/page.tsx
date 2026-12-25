"use client";

import React, { useState } from 'react';
import Link from 'next/link';
import { 
  Building2, 
  Users, 
  CreditCard, 
  Wallet, 
  Cpu, 
  AlertOctagon, 
  ArrowRight, 
  RefreshCw, 
  CheckCircle2,
  AlertTriangle
} from 'lucide-react';
import { useAdminPlatformOverview } from '@/hooks/useAnalytics';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { 
  ResponsiveContainer, 
  PieChart, 
  Pie, 
  Cell, 
  Tooltip, 
  Legend
} from 'recharts';

const PROVIDER_COLORS: Record<string, string> = {
  openai: '#16A36A',
  anthropic: '#E9A23B',
  gemini: '#2583E9',
  open_ai: '#16A36A',
};

export default function AdminOverviewPage() {
  const [days, setDays] = useState(30);
  const { data, isLoading, refetch, isFetching, isError } = useAdminPlatformOverview(days);

  const workspaces = data?.workspaces;
  const users = data?.users;
  const websites = data?.websites;
  const orders = data?.orders;
  const ai = data?.ai;
  const queue = data?.queue;

  const providerChartData = (ai?.providers ?? []).map((p) => ({
    name: p.provider.toUpperCase(),
    cost: p.cost,
    calls: p.calls,
    color: PROVIDER_COLORS[p.provider.toLowerCase()] || '#3895E8',
  }));

  const failedTasks = queue?.recent_failed_tasks ?? [];

  return (
    <div className="space-y-6 animate-in fade-in duration-300">
      
      {/* Error Alert State */}
      {isError && (
        <div className="rounded-[14px] border border-[#E35D5B]/30 bg-[#FEF2F2] p-4 text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <AlertTriangle className="h-5 w-5 text-[#E35D5B] shrink-0" />
            <div>
              <p className="text-sm font-semibold text-[#172B4D]">Không thể tải dữ liệu quản trị hệ thống</p>
              <p className="text-xs text-[#E35D5B]">Đã xảy ra lỗi khi lấy số liệu thống kê toàn sàn.</p>
            </div>
          </div>
          <Button 
            variant="outline" 
            size="sm" 
            onClick={() => refetch()}
            className="border-[#E35D5B]/30 bg-white text-[#E35D5B] hover:bg-[#FEF2F2] text-xs font-semibold"
          >
            <RefreshCw className="mr-1.5 h-3.5 w-3.5" /> Thử lại
          </Button>
        </div>
      )}

      {/* Header & Date Range Filter */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-[#E8EDF3] pb-5">
        <div>
          <div className="flex items-center gap-2.5">
            <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#172B4D]">
              Tổng quan Hệ thống SaaS
            </h1>
            <Badge className="bg-[#EAF3FF] text-[#2583E9] border-[#2583E9]/20 font-semibold text-xs">
              Platform Admin
            </Badge>
          </div>
          <p className="mt-1 text-xs text-[#667085] sm:text-sm">
            Giám sát thời gian thực hoạt động của toàn bộ khách hàng, lưu lượng API AI, hàng đợi Horizon và doanh thu thanh toán.
          </p>
        </div>

        <div className="flex items-center gap-3">
          <div className="flex items-center gap-1 rounded-[9px] border border-[#E8EDF3] bg-white p-1 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            {[7, 30, 90].map((d) => (
              <button
                key={d}
                onClick={() => setDays(d)}
                className={`rounded-[7px] px-3 py-1 text-xs font-medium transition-all cursor-pointer ${
                  days === d
                    ? 'bg-[#2583E9] text-white'
                    : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                }`}
              >
                {d} ngày
              </button>
            ))}
          </div>

          <Button
            variant="outline"
            size="sm"
            onClick={() => refetch()}
            disabled={isLoading}
            className="text-xs font-medium cursor-pointer"
          >
            <RefreshCw className={`mr-1.5 h-3.5 w-3.5 ${isFetching ? 'animate-spin' : ''}`} />
            Làm mới
          </Button>
        </div>
      </div>

      {/* KPI Cards Grid */}
      {isLoading && !data ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {[1, 2, 3, 4].map((i) => (
            <Card key={i} className="p-5">
              <Skeleton className="h-3 w-28 mb-3" />
              <Skeleton className="h-8 w-20 mb-2" />
              <Skeleton className="h-3 w-36" />
            </Card>
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          
          {/* Workspaces */}
          <Card className="p-0">
            <CardContent className="p-5">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Không gian làm việc</p>
                  <h3 className="text-2xl font-bold text-[#172B4D] mt-2">
                    {(workspaces?.total ?? 0).toLocaleString()}
                  </h3>
                  <div className="mt-2 flex items-center gap-2 text-[11px] font-semibold">
                    <span className="text-[#16A36A] bg-[#ECFDF5] px-2 py-0.5 rounded-full">
                      {workspaces?.active ?? 0} active
                    </span>
                    {(workspaces?.suspended ?? 0) > 0 && (
                      <span className="text-[#E35D5B] bg-[#FEF2F2] px-2 py-0.5 rounded-full">
                        {workspaces?.suspended} khóa
                      </span>
                    )}
                  </div>
                </div>
                <div className="flex h-11 w-11 items-center justify-center rounded-[12px] bg-[#EAF3FF] text-[#2583E9]">
                  <Building2 className="h-5 w-5" />
                </div>
              </div>
            </CardContent>
          </Card>

          {/* Khách hàng & Websites */}
          <Card className="p-0">
            <CardContent className="p-5">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Khách hàng & Website</p>
                  <h3 className="text-2xl font-bold text-[#172B4D] mt-2">
                    {(users?.total ?? 0).toLocaleString()}
                    <span className="text-sm font-medium text-[#98A2B3] ml-1">users</span>
                  </h3>
                  <div className="mt-2 text-xs font-medium text-[#667085]">
                    Quản lý <strong className="text-[#172B4D]">{websites?.total ?? 0}</strong> websites WordPress
                  </div>
                </div>
                <div className="flex h-11 w-11 items-center justify-center rounded-[12px] bg-[#EAF3FF] text-[#3895E8]">
                  <Users className="h-5 w-5" />
                </div>
              </div>
            </CardContent>
          </Card>

          {/* Đơn thanh toán */}
          <Card className="p-0">
            <CardContent className="p-5">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Đơn hàng chuyển khoản</p>
                  <h3 className="text-2xl font-bold text-[#172B4D] mt-2">
                    {(orders?.total ?? 0).toLocaleString()}
                  </h3>
                  <div className="mt-2 flex items-center gap-2 text-[11px] font-semibold">
                    {(orders?.pending ?? 0) > 0 ? (
                      <span className="text-[#E9A23B] bg-[#FEF6E7] px-2 py-0.5 rounded-full animate-pulse">
                        {orders?.pending} chờ duyệt
                      </span>
                    ) : (
                      <span className="text-[#667085] bg-[#F1F5F9] px-2 py-0.5 rounded-full">0 chờ duyệt</span>
                    )}
                    <span className="text-[#16A36A] bg-[#ECFDF5] px-2 py-0.5 rounded-full">
                      {orders?.approved ?? 0} thành công
                    </span>
                  </div>
                </div>
                <div className="flex h-11 w-11 items-center justify-center rounded-[12px] bg-[#FEF6E7] text-[#E9A23B]">
                  <CreditCard className="h-5 w-5" />
                </div>
              </div>
            </CardContent>
          </Card>

          {/* Chi phí AI toàn sàn */}
          <Card className="p-0">
            <CardContent className="p-5">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">Chi phí AI toàn sàn</p>
                  <h3 className="text-2xl font-bold text-[#172B4D] mt-2">
                    ${(ai?.total_cost_usd ?? 0).toFixed(4)}
                  </h3>
                  <div className="mt-2 text-xs font-medium text-[#667085]">
                    {(ai?.total_tokens ?? 0).toLocaleString()} tokens đã tiêu thụ
                  </div>
                </div>
                <div className="flex h-11 w-11 items-center justify-center rounded-[12px] bg-[#ECFDF5] text-[#16A36A]">
                  <Wallet className="h-5 w-5" />
                </div>
              </div>
            </CardContent>
          </Card>

        </div>
      )}

      {/* Charts & Queue section */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        {/* Chi phí AI theo Provider */}
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between mb-4">
            <div className="flex items-center gap-2">
              <Cpu className="h-4 w-4 text-[#2583E9]" />
              <h2 className="text-[15px] font-semibold text-[#172B4D]">Chi phí AI theo Provider</h2>
            </div>
            <span className="text-xs font-medium text-[#98A2B3]">{days} ngày</span>
          </div>

          {isLoading && !data ? (
            <div className="h-60 flex flex-col items-center justify-center gap-3">
              <Skeleton className="h-36 w-36 rounded-full" />
              <Skeleton className="h-4 w-28" />
            </div>
          ) : providerChartData.length > 0 ? (
            <ResponsiveContainer width="100%" height={240}>
              <PieChart>
                <Pie 
                  data={providerChartData} 
                  cx="50%" 
                  cy="50%" 
                  innerRadius={50} 
                  outerRadius={85} 
                  paddingAngle={4} 
                  dataKey="cost"
                >
                  {providerChartData.map((entry, idx) => (
                    <Cell key={idx} fill={entry.color} />
                  ))}
                </Pie>
                <Tooltip formatter={(val: unknown) => [`$${Number(val).toFixed(4)}`, 'Chi phí']} />
                <Legend iconType="circle" iconSize={10} />
              </PieChart>
            </ResponsiveContainer>
          ) : (
            <div className="h-60 flex flex-col items-center justify-center text-[#98A2B3] text-xs">
              <Cpu className="w-8 h-8 mb-2 opacity-40" />
              Chưa có dữ liệu gọi API AI trong kỳ.
            </div>
          )}
        </div>

        {/* Hàng đợi Horizon & Dead Letter Queue */}
        <div className="lg:col-span-2 rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between mb-4">
              <div className="flex items-center gap-2">
                <AlertOctagon className="h-4 w-4 text-[#E35D5B]" />
                <h2 className="text-[15px] font-semibold text-[#172B4D]">Giám sát Lỗi Hàng đợi (Dead Letter Queue)</h2>
              </div>
              <span className={`text-xs font-semibold px-2.5 py-0.5 rounded-full ${
                (queue?.failed_tasks_count ?? 0) > 0 ? 'bg-[#FEF2F2] text-[#E35D5B]' : 'bg-[#ECFDF5] text-[#16A36A]'
              }`}>
                {queue?.failed_tasks_count ?? 0} lỗi phát hiện
              </span>
            </div>

            {isLoading && !data ? (
              <div className="space-y-3 py-4">
                <Skeleton className="h-8 w-full" />
                <Skeleton className="h-8 w-full" />
                <Skeleton className="h-8 w-full" />
              </div>
            ) : failedTasks.length > 0 ? (
              <div className="w-full overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-[#E8EDF3] text-[#98A2B3] uppercase tracking-wider font-semibold">
                      <th className="pb-2.5 whitespace-nowrap">ID</th>
                      <th className="pb-2.5 whitespace-nowrap">Workspace</th>
                      <th className="pb-2.5 whitespace-nowrap">Loại tác vụ</th>
                      <th className="pb-2.5">Thông báo lỗi</th>
                      <th className="pb-2.5 whitespace-nowrap text-right">Thời gian</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E8EDF3]">
                    {failedTasks.map((task) => (
                      <tr key={task.id} className="hover:bg-[#F8FAFC]">
                        <td className="py-2.5 font-mono font-semibold text-[#667085] whitespace-nowrap">#{task.id}</td>
                        <td className="py-2.5 font-medium text-[#172B4D] whitespace-nowrap">WS #{task.workspace_id}</td>
                        <td className="py-2.5 whitespace-nowrap">
                          <span className="rounded-full bg-[#FEF2F2] px-2 py-0.5 font-mono text-[10px] font-semibold text-[#E35D5B]">
                            {task.task_type}
                          </span>
                        </td>
                        <td className="py-2.5 text-[#E35D5B] max-w-[280px] truncate font-medium" title={task.error_message || ''}>
                          {task.error_message || 'Unknown error'}
                        </td>
                        <td className="py-2.5 text-right text-[#98A2B3] whitespace-nowrap">
                          {new Date(task.created_at).toLocaleTimeString('vi-VN')}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ) : (
              <div className="py-12 text-center text-[#98A2B3]">
                <CheckCircle2 className="w-10 h-10 text-[#16A36A] mx-auto mb-2 opacity-80" />
                <p className="text-xs font-semibold text-[#172B4D]">Hàng đợi đang vận hành ổn định</p>
                <p className="text-[11px] text-[#98A2B3] mt-1">Không có tác vụ thất bại nào cần xử lý khẩn cấp.</p>
              </div>
            )}
          </div>

          <div className="mt-4 pt-3 border-t border-[#E8EDF3] flex justify-between items-center">
            <span className="text-xs text-[#98A2B3]">Auto-isolated Multi-Tenant Queue</span>
            <Link href="/queue">
              <Button variant="ghost" size="sm" className="text-xs font-semibold text-[#2583E9] hover:bg-[#EAF3FF] hover:text-[#1474D4]">
                Xem chi tiết Horizon Queue <ArrowRight className="w-3.5 h-3.5 ml-1" />
              </Button>
            </Link>
          </div>
        </div>

      </div>

      {/* Quick Action Navigation Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        
        <Card className="p-6 hover:border-[#2583E9]/40 transition-colors">
          <div className="flex items-start justify-between">
            <div>
              <div className="flex items-center gap-2.5">
                <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
                  <CreditCard className="w-4 h-4" />
                </div>
                <h3 className="font-semibold text-[#172B4D] text-base">Duyệt Đơn Chuyển Khoản</h3>
              </div>
              <p className="mt-2.5 text-xs text-[#667085] leading-relaxed">
                Kiểm tra minh chứng chuyển khoản của khách hàng, xác nhận số tiền thực tế và kích hoạt subscription kèm cấp credit tự động.
              </p>
              <div className="mt-4">
                <Link href="/admin/payment-orders">
                  <Button size="sm" className="text-xs font-semibold">
                    Đi tới Quản lý Đơn hàng ({(orders?.pending ?? 0)} đơn chờ) <ArrowRight className="w-3.5 h-3.5 ml-1.5" />
                  </Button>
                </Link>
              </div>
            </div>
          </div>
        </Card>

        <Card className="p-6 hover:border-[#2583E9]/40 transition-colors">
          <div className="flex items-start justify-between">
            <div>
              <div className="flex items-center gap-2.5">
                <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#ECFDF5] text-[#16A36A]">
                  <Building2 className="w-4 h-4" />
                </div>
                <h3 className="font-semibold text-[#172B4D] text-base">Quản lý Workspaces & Ví Credit</h3>
              </div>
              <p className="mt-2.5 text-xs text-[#667085] leading-relaxed">
                Kiểm soát toàn bộ không gian làm việc của khách hàng, thực hiện điều chỉnh số dư credit thủ công kèm ghi nhận lý do kiểm toán, khóa/mở khóa workspace.
              </p>
              <div className="mt-4">
                <Link href="/admin/workspaces">
                  <Button variant="outline" size="sm" className="text-xs font-semibold">
                    Đi tới Danh sách Workspaces <ArrowRight className="w-3.5 h-3.5 ml-1.5" />
                  </Button>
                </Link>
              </div>
            </div>
          </div>
        </Card>

      </div>

    </div>
  );
}
