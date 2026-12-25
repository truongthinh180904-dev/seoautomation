"use client";

import React, { useState } from 'react';
import { 
  CreditCard, 
  Search, 
  Filter, 
  CheckCircle2, 
  XCircle, 
  Clock, 
  AlertTriangle, 
  Ban, 
  Loader2, 
  RefreshCw,
  Building2,
  User,
  FileImage
} from 'lucide-react';
import { useAdminPaymentOrders } from '@/hooks/useAdminBilling';
import { AdminOrderApprovalDialog } from '@/components/features/billing/AdminOrderApprovalDialog';
import { AdminOrderRejectDialog } from '@/components/features/billing/AdminOrderRejectDialog';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export default function AdminPaymentOrdersPage() {
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [page, setPage] = useState(1);

  const [selectedOrderForApprove, setSelectedOrderForApprove] = useState<PaymentOrder | null>(null);
  const [selectedOrderForReject, setSelectedOrderForReject] = useState<PaymentOrder | null>(null);

  const { data, isLoading, refetch } = useAdminPaymentOrders({
    status: statusFilter === 'all' ? undefined : statusFilter,
    search: searchQuery.trim() || undefined,
    page,
  });

  const orders = data?.data ?? [];
  const meta = data?.meta;

  const getStatusBadge = (status: PaymentOrderStatusType, label: string) => {
    switch (status) {
      case 'pending_payment':
        return (
          <Badge variant="outline" className="border-[#E9A23B]/30 bg-[#FEF6E7] text-[#E9A23B] whitespace-nowrap font-medium">
            <Clock className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'pending_verification':
        return (
          <Badge variant="outline" className="border-[#2583E9]/30 bg-[#EAF3FF] text-[#2583E9] whitespace-nowrap font-medium animate-pulse">
            <Clock className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'approved':
        return (
          <Badge variant="outline" className="border-[#16A36A]/30 bg-[#ECFDF5] text-[#16A36A] whitespace-nowrap font-medium">
            <CheckCircle2 className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'rejected':
        return (
          <Badge variant="outline" className="border-[#E35D5B]/30 bg-[#FEF2F2] text-[#E35D5B] whitespace-nowrap font-medium">
            <AlertTriangle className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      case 'cancelled':
        return (
          <Badge variant="outline" className="border-[#E8EDF3] bg-[#F1F5F9] text-[#667085] whitespace-nowrap font-medium">
            <Ban className="mr-1 h-3 w-3 inline" /> {label}
          </Badge>
        );
      default:
        return <Badge variant="outline" className="whitespace-nowrap font-medium">{label}</Badge>;
    }
  };

  return (
    <div className="space-y-6">
      {/* Title & Actions */}
      <div className="flex flex-wrap items-center justify-between gap-4 border-b border-[#E8EDF3] pb-5">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#172B4D]">
            Quản lý Đơn thanh toán chuyển khoản
          </h1>
          <p className="mt-1 text-xs sm:text-sm text-[#667085]">
            Đối soát sao kê ngân hàng và kích hoạt gói subscription cho khách hàng toàn sàn.
          </p>
        </div>
        <div>
          <Button
            variant="outline"
            size="sm"
            onClick={() => refetch()}
            disabled={isLoading}
            className="h-8 text-xs font-medium"
          >
            <RefreshCw className={`mr-1.5 h-3.5 w-3.5 ${isLoading ? 'animate-spin' : ''}`} />
            Làm mới danh sách
          </Button>
        </div>
      </div>

      {/* Filter & Search Bar */}
      <Card className="p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
          <div className="relative sm:col-span-8">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#98A2B3]" />
            <Input
              placeholder="Tìm kiếm theo mã tham chiếu (#SEOPRO_...), email khách hàng, hoặc tên workspace..."
              value={searchQuery}
              onChange={(e) => {
                setSearchQuery(e.target.value);
                setPage(1);
              }}
              className="pl-9 text-xs"
            />
          </div>

          <div className="sm:col-span-4 flex items-center space-x-2">
            <Filter className="h-4 w-4 text-[#98A2B3] shrink-0" />
            <select
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
              className="w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-2 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/20"
            >
              <option value="all">Tất cả trạng thái</option>
              <option value="pending_verification">Chờ xác nhận (Ưu tiên duyệt)</option>
              <option value="pending_payment">Chờ khách chuyển khoản</option>
              <option value="approved">Đã duyệt thành công</option>
              <option value="rejected">Đã từ chối</option>
              <option value="cancelled">Khách đã hủy</option>
            </select>
          </div>
        </div>
      </Card>

      {/* Orders Table */}
      <Card className="overflow-hidden p-0">
        {isLoading ? (
          <div className="p-12 text-center">
            <Loader2 className="mx-auto h-7 w-7 animate-spin text-[#2583E9]" />
            <p className="mt-2 text-xs text-[#667085]">Đang tải danh sách đơn hàng...</p>
          </div>
        ) : orders.length === 0 ? (
          <div className="p-12 text-center">
            <CreditCard className="mx-auto h-8 w-8 text-[#98A2B3]" />
            <p className="mt-2 text-sm font-semibold text-[#172B4D]">Không tìm thấy đơn hàng nào</p>
            <p className="text-xs text-[#98A2B3]">Thử thay đổi từ khóa tìm kiếm hoặc bộ lọc trạng thái.</p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <Table>
              <TableHeader className="bg-[#F8FAFC]">
                <TableRow className="border-b border-[#E8EDF3]">
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Mã đơn</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Không gian làm việc</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Khách hàng</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Gói đăng ký</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Số tiền</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Trạng thái</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Minh chứng</TableHead>
                  <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Ngày tạo</TableHead>
                  <TableHead className="whitespace-nowrap text-right text-xs font-semibold text-[#667085]">Thao tác</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {orders.map((order) => {
                  const canReview = order.status === 'pending_payment' || order.status === 'pending_verification';
                  const proofUrl = order.proof_image_url || (order.proof_image_path ? `/storage/${order.proof_image_path}` : null);

                  return (
                    <TableRow key={order.id} className="hover:bg-[#F8FAFC] border-b border-[#E8EDF3]">
                      <TableCell className="font-mono text-xs font-semibold text-[#2583E9] whitespace-nowrap">
                        {order.reference_code}
                      </TableCell>

                      <TableCell className="text-xs whitespace-nowrap">
                        <div className="flex items-center space-x-1.5 font-medium text-[#172B4D]">
                          <Building2 className="h-3.5 w-3.5 text-[#98A2B3]" />
                          <span>{order.workspace?.name ?? '—'}</span>
                        </div>
                      </TableCell>

                      <TableCell className="text-xs whitespace-nowrap">
                        <div className="flex items-center space-x-1.5 text-[#667085]">
                          <User className="h-3.5 w-3.5 text-[#98A2B3]" />
                          <span>{order.user?.email ?? '—'}</span>
                        </div>
                      </TableCell>

                      <TableCell className="text-xs font-semibold text-[#172B4D] whitespace-nowrap">
                        {order.plan?.name ?? '—'}
                      </TableCell>

                      <TableCell className="text-xs font-mono font-semibold text-[#172B4D] whitespace-nowrap">
                        {order.amount_formatted}
                      </TableCell>

                      <TableCell className="whitespace-nowrap">
                        {getStatusBadge(order.status, order.status_label)}
                      </TableCell>

                      <TableCell className="whitespace-nowrap text-xs">
                        {proofUrl ? (
                          <a
                            href={proofUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center text-[#2583E9] hover:underline font-medium"
                          >
                            <FileImage className="mr-1 h-3.5 w-3.5" /> Xem ảnh
                          </a>
                        ) : (
                          <span className="text-[#98A2B3]">Chưa có</span>
                        )}
                      </TableCell>

                      <TableCell className="text-xs text-[#667085] whitespace-nowrap">
                        {new Date(order.created_at).toLocaleString('vi-VN')}
                      </TableCell>

                      <TableCell className="text-right whitespace-nowrap">
                        {canReview ? (
                          <div className="flex items-center justify-end space-x-1.5">
                            <Button
                              size="sm"
                              onClick={() => setSelectedOrderForApprove(order)}
                              className="h-8 bg-[#16A36A] hover:bg-[#138A59] text-white text-xs font-semibold px-2.5 shadow-none"
                            >
                              <CheckCircle2 className="mr-1 h-3.5 w-3.5" /> Duyệt đơn
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => setSelectedOrderForReject(order)}
                              className="h-8 border-[#E35D5B]/30 text-[#E35D5B] hover:bg-[#FEF2F2] hover:text-[#E35D5B] text-xs font-medium px-2.5"
                            >
                              <XCircle className="mr-1 h-3.5 w-3.5" /> Từ chối
                            </Button>
                          </div>
                        ) : (
                          <span className="text-xs text-[#98A2B3] italic">Đã xử lý</span>
                        )}
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
          </div>
        )}

        {/* Pagination */}
        {meta && meta.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-[#E8EDF3] p-4">
            <span className="text-xs text-[#667085]">
              Tổng số {meta.total} đơn hàng
            </span>
            <div className="flex items-center space-x-2">
              <Button
                size="sm"
                variant="outline"
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                disabled={page <= 1}
                className="h-8 text-xs"
              >
                Trang trước
              </Button>
              <span className="text-xs text-[#667085] font-medium">
                Trang {page} / {meta.last_page}
              </span>
              <Button
                size="sm"
                variant="outline"
                onClick={() => setPage((p) => p + 1)}
                disabled={page >= meta.last_page}
                className="h-8 text-xs"
              >
                Trang sau
              </Button>
            </div>
          </div>
        )}
      </Card>

      {/* Approval Dialog */}
      <AdminOrderApprovalDialog
        open={selectedOrderForApprove !== null}
        onOpenChange={(open) => !open && setSelectedOrderForApprove(null)}
        order={selectedOrderForApprove}
      />

      {/* Rejection Dialog */}
      <AdminOrderRejectDialog
        open={selectedOrderForReject !== null}
        onOpenChange={(open) => !open && setSelectedOrderForReject(null)}
        order={selectedOrderForReject}
      />
    </div>
  );
}
