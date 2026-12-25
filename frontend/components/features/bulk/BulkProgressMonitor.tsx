"use client";

import React from 'react';
import Link from 'next/link';
import {
  CheckCircle2,
  AlertCircle,
  Clock,
  Loader2,
  Layers,
  Coins,
  Ban,
  RefreshCw,
  FileText,
  ExternalLink,
  AlertTriangle,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';

export interface BulkBatchItem {
  index: number;
  keyword_id?: number;
  keyword: string;
  status: 'pending' | 'processing' | 'completed' | 'failed' | 'cancelled';
  article_id?: number | null;
  article_title?: string | null;
  error?: string | null;
}

export interface BulkBatchProgress {
  id: number;
  uuid: string;
  name: string;
  status: 'pending' | 'processing' | 'completed' | 'partially_failed' | 'failed' | 'cancelled';
  total_items: number;
  completed_items: number;
  failed_items: number;
  progress_percent: number;
  credits_reserved: number;
  credits_settled: number;
  started_at?: string | null;
  finished_at?: string | null;
  created_at?: string | null;
  generation_settings?: {
    tone?: string;
    target_word_count?: number;
    unit_cost?: number;
    include_images?: boolean;
    auto_publish?: boolean;
    items?: BulkBatchItem[];
  };
  items?: BulkBatchItem[];
}

interface BulkProgressMonitorProps {
  batch: BulkBatchProgress;
  onRefresh?: () => void;
  onCancel?: (uuid: string) => void;
  isCancelling?: boolean;
  isRefreshing?: boolean;
}

export function BulkProgressMonitor({
  batch,
  onRefresh,
  onCancel,
  isCancelling = false,
  isRefreshing = false,
}: BulkProgressMonitorProps) {
  const items = batch.items || batch.generation_settings?.items || [];
  const isFinished = ['completed', 'partially_failed', 'failed', 'cancelled'].includes(batch.status);
  const isRunning = batch.status === 'processing';

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'completed':
        return (
          <Badge className="rounded-full bg-[#ECFDF5] hover:bg-[#ECFDF5] text-[#16A36A] border border-[#16A36A]/20 flex items-center gap-1">
            <CheckCircle2 className="w-3.5 h-3.5" />
            Hoàn thành 100%
          </Badge>
        );
      case 'processing':
        return (
          <Badge className="rounded-full bg-[#EAF3FF] hover:bg-[#EAF3FF] text-[#2583E9] border border-[#2583E9]/20 flex items-center gap-1">
            <Loader2 className="w-3.5 h-3.5 animate-spin" />
            Đang sản xuất bài viết...
          </Badge>
        );
      case 'partially_failed':
        return (
          <Badge className="rounded-full bg-[#FEF6E7] hover:bg-[#FEF6E7] text-[#E9A23B] border border-[#E9A23B]/20 flex items-center gap-1">
            <AlertTriangle className="w-3.5 h-3.5" />
            Hoàn tất một phần (Có hoàn credit)
          </Badge>
        );
      case 'failed':
        return (
          <Badge className="rounded-full bg-[#FEF2F2] hover:bg-[#FEF2F2] text-[#E35D5B] border border-[#E35D5B]/20 flex items-center gap-1">
            <AlertCircle className="w-3.5 h-3.5" />
            Thất bại (Đã hoàn 100% credit)
          </Badge>
        );
      case 'cancelled':
        return (
          <Badge variant="outline" className="rounded-full text-[#667085] border-[#E8EDF3] flex items-center gap-1">
            <Ban className="w-3.5 h-3.5" />
            Đã hủy (Đã hoàn credit)
          </Badge>
        );
      default:
        return (
          <Badge variant="secondary" className="rounded-full bg-[#F8FAFC] text-[#667085] border border-[#E8EDF3] flex items-center gap-1">
            <Clock className="w-3.5 h-3.5" />
            Đang chờ xử lý
          </Badge>
        );
    }
  };

  const getItemStatusBadge = (status: string) => {
    switch (status) {
      case 'completed':
        return (
          <span className="inline-flex items-center gap-1 text-xs font-semibold text-[#16A36A] bg-[#ECFDF5] px-2.5 py-0.5 rounded-full">
            <CheckCircle2 className="w-3 h-3" /> Thành công
          </span>
        );
      case 'processing':
        return (
          <span className="inline-flex items-center gap-1 text-xs font-semibold text-[#2583E9] bg-[#EAF3FF] px-2.5 py-0.5 rounded-full">
            <Loader2 className="w-3 h-3 animate-spin" /> Đang viết
          </span>
        );
      case 'failed':
        return (
          <span className="inline-flex items-center gap-1 text-xs font-semibold text-[#E35D5B] bg-[#FEF2F2] px-2.5 py-0.5 rounded-full">
            <AlertCircle className="w-3 h-3" /> Lỗi (Đã hoàn tiền)
          </span>
        );
      case 'cancelled':
        return (
          <span className="inline-flex items-center gap-1 text-xs font-medium text-[#667085] bg-[#F8FAFC] px-2.5 py-0.5 rounded-full">
            <Ban className="w-3 h-3" /> Đã hủy
          </span>
        );
      default:
        return (
          <span className="inline-flex items-center gap-1 text-xs font-medium text-[#667085] bg-[#F8FAFC] px-2.5 py-0.5 rounded-full">
            <Clock className="w-3 h-3" /> Chờ xử lý
          </span>
        );
    }
  };

  return (
    <Card className="rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
      <CardHeader className="pb-4">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div className="flex flex-wrap items-center gap-3">
              <CardTitle className="text-lg font-semibold tracking-tight text-[#172B4D]">
                {batch.name}
              </CardTitle>
              {getStatusBadge(batch.status)}
            </div>
            <CardDescription className="text-xs text-[#667085] mt-1 flex items-center gap-2">
              <span>Mã lô: <code className="bg-[#F8FAFC] border border-[#E8EDF3] px-1.5 py-0.5 rounded text-[#172B4D] font-mono">{batch.uuid}</code></span>
              {batch.started_at && <span>• Bắt đầu: {new Date(batch.started_at).toLocaleTimeString('vi-VN')}</span>}
            </CardDescription>
          </div>

          <div className="flex items-center gap-2">
            {onRefresh && (
              <Button
                variant="outline"
                size="sm"
                onClick={onRefresh}
                disabled={isRefreshing}
                className="flex items-center gap-1.5 text-xs rounded-[9px] border-[#E8EDF3] text-[#172B4D]"
              >
                <RefreshCw className={`w-3.5 h-3.5 text-[#2583E9] ${isRefreshing ? 'animate-spin' : ''}`} />
                Làm mới
              </Button>
            )}

            {!isFinished && onCancel && (
              <Button
                variant="destructive"
                size="sm"
                onClick={() => onCancel(batch.uuid)}
                disabled={isCancelling}
                className="flex items-center gap-1.5 text-xs rounded-[9px] bg-[#E35D5B] hover:bg-[#E35D5B]/90 text-white"
              >
                {isCancelling ? (
                  <Loader2 className="w-3.5 h-3.5 animate-spin" />
                ) : (
                  <Ban className="w-3.5 h-3.5" />
                )}
                {isCancelling ? 'Đang hủy...' : 'Hủy lô & Hoàn credit'}
              </Button>
            )}
          </div>
        </div>
      </CardHeader>

      <CardContent className="space-y-6">
        {/* Progress Bar & Percent Indicator */}
        <div className="space-y-2">
          <div className="flex justify-between items-center text-sm">
            <span className="font-semibold text-[#172B4D] flex items-center gap-1.5">
              {isRunning && <Loader2 className="w-4 h-4 animate-spin text-[#2583E9]" />}
              Tiến độ sản xuất tổng thể
            </span>
            <span className="font-semibold text-[#172B4D]">
              {batch.completed_items + batch.failed_items} / {batch.total_items} bài viết ({batch.progress_percent}%)
            </span>
          </div>
          <Progress value={batch.progress_percent} className="h-2.5 w-full bg-[#F8FAFC]" />
        </div>

        {/* 4 KPI Metrics Grid */}
        <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
          <div className="p-4 rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <div className="flex items-center justify-between text-[#667085] text-xs mb-1">
              <span>Tổng bài viết</span>
              <Layers className="w-4 h-4 text-[#2583E9]" />
            </div>
            <div className="text-xl font-bold text-[#172B4D]">
              {batch.total_items}
            </div>
            <p className="text-[11px] text-[#98A2B3] mt-0.5">Số lượng đăng ký</p>
          </div>

          <div className="p-4 rounded-[14px] border border-[#16A36A]/20 bg-[#ECFDF5]">
            <div className="flex items-center justify-between text-[#16A36A] text-xs mb-1 font-medium">
              <span>Đã hoàn thành</span>
              <CheckCircle2 className="w-4 h-4 text-[#16A36A]" />
            </div>
            <div className="text-xl font-bold text-[#16A36A]">
              {batch.completed_items}
            </div>
            <p className="text-[11px] text-[#16A36A]/80 mt-0.5">Bài viết đã tạo</p>
          </div>

          <div className="p-4 rounded-[14px] border border-[#E35D5B]/20 bg-[#FEF2F2]">
            <div className="flex items-center justify-between text-[#E35D5B] text-xs mb-1 font-medium">
              <span>Lỗi xử lý</span>
              <AlertCircle className="w-4 h-4 text-[#E35D5B]" />
            </div>
            <div className="text-xl font-bold text-[#E35D5B]">
              {batch.failed_items}
            </div>
            <p className="text-[11px] text-[#E35D5B]/80 mt-0.5">Đã hoàn trả 100% credit</p>
          </div>

          <div className="p-4 rounded-[14px] border border-[#E9A23B]/20 bg-[#FEF6E7]">
            <div className="flex items-center justify-between text-[#E9A23B] text-xs mb-1 font-medium">
              <span>Quyết toán Credit</span>
              <Coins className="w-4 h-4 text-[#E9A23B]" />
            </div>
            <div className="text-xl font-bold text-[#172B4D]">
              {batch.credits_settled} <span className="text-xs font-normal text-[#667085]">/ {batch.credits_reserved + batch.credits_settled}</span>
            </div>
            <p className="text-[11px] text-[#667085] mt-0.5">
              {batch.credits_reserved > 0 ? `Còn giữ: ${batch.credits_reserved}` : 'Quyết toán xong'}
            </p>
          </div>
        </div>

        {/* Detailed Items Table */}
        <div className="space-y-3">
          <h4 className="text-sm font-semibold text-[#172B4D] flex items-center gap-2">
            <FileText className="w-4 h-4 text-[#2583E9]" />
            Chi tiết tiến độ từng bài viết trong lô
          </h4>

          <div className="w-full overflow-x-auto rounded-[12px] border border-[#E8EDF3]">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-[#E8EDF3] bg-[#F8FAFC]">
                  <th className="p-3 text-xs font-semibold text-[#667085] whitespace-nowrap w-12 text-center">#</th>
                  <th className="p-3 text-xs font-semibold text-[#667085]">Từ khóa SEO (Keyword)</th>
                  <th className="p-3 text-xs font-semibold text-[#667085] whitespace-nowrap">Trạng thái</th>
                  <th className="p-3 text-xs font-semibold text-[#667085]">Bài viết tạo</th>
                  <th className="p-3 text-xs font-semibold text-[#667085] whitespace-nowrap text-right">Thao tác</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#E8EDF3] bg-white">
                {items.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="p-6 text-center text-[#667085] text-xs">
                      Chưa có thông tin chi tiết bài viết.
                    </td>
                  </tr>
                ) : (
                  items.map((item, idx) => (
                    <tr key={idx} className="hover:bg-[#F8FAFC] transition-colors">
                      <td className="p-3 text-center text-xs text-[#98A2B3] font-mono whitespace-nowrap">
                        {idx + 1}
                      </td>
                      <td className="p-3 font-medium text-[#172B4D] text-xs">
                        {item.keyword}
                      </td>
                      <td className="p-3 whitespace-nowrap">
                        {getItemStatusBadge(item.status)}
                      </td>
                      <td className="p-3 text-xs text-[#667085]">
                        {item.article_title ? (
                          <span className="line-clamp-1">{item.article_title}</span>
                        ) : item.error ? (
                          <span className="text-[#E35D5B] line-clamp-1">{item.error}</span>
                        ) : (
                          <span className="text-[#98A2B3] italic">Đang chờ xử lý...</span>
                        )}
                      </td>
                      <td className="p-3 text-right whitespace-nowrap">
                        {item.article_id ? (
                          <Link
                            href={`/content-studio/${item.article_id}`}
                            className="inline-flex items-center gap-1 text-xs font-semibold text-[#2583E9] hover:text-white bg-[#EAF3FF] hover:bg-[#2583E9] px-2.5 py-1 rounded-[9px] transition-colors"
                          >
                            <ExternalLink className="w-3 h-3" />
                            Mở Studio
                          </Link>
                        ) : (
                          <span className="text-xs text-[#98A2B3]">—</span>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}
export default BulkProgressMonitor;
