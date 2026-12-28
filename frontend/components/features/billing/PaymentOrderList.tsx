"use client";

import React, { useState, useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Eye, XCircle, UploadCloud, Loader2, Clock, CheckCircle2, AlertTriangle, Ban } from 'lucide-react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { useCancelOrder } from '@/hooks/useBilling';
import { toast } from 'sonner';
import { getErrorMessage } from '@/lib/utils';

const cancelOrderSchema = z.object({
  reason: z.string().max(500, 'Lý do hủy đơn không được vượt quá 500 ký tự').optional(),
});

type CancelOrderFormData = z.infer<typeof cancelOrderSchema>;

interface PaymentOrderListProps {
  orders: PaymentOrder[];
  onSelectOrder: (order: PaymentOrder) => void;
  onOpenSubmitProof: (order: PaymentOrder) => void;
  isLoading?: boolean;
}

export function PaymentOrderList({
  orders,
  onSelectOrder,
  onOpenSubmitProof,
  isLoading = false,
}: PaymentOrderListProps) {
  const [cancellingOrder, setCancellingOrder] = useState<PaymentOrder | null>(null);
  const cancelOrderMutation = useCancelOrder();

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors, isSubmitting },
  } = useForm<CancelOrderFormData>({
    resolver: zodResolver(cancelOrderSchema),
    defaultValues: {
      reason: '',
    },
  });

  useEffect(() => {
    if (cancellingOrder) {
      reset({ reason: '' });
    }
  }, [cancellingOrder, reset]);

  const onCancelSubmit = async (data: CancelOrderFormData) => {
    if (!cancellingOrder) return;

    try {
      await cancelOrderMutation.mutateAsync({
        orderId: cancellingOrder.id,
        reason: data.reason?.trim() || 'Khách hàng yêu cầu hủy đơn',
      });
      toast.success('Đã hủy đơn hàng thành công');
      setCancellingOrder(null);
      reset({ reason: '' });
    } catch (err: unknown) {
      toast.error(getErrorMessage(err, 'Không thể hủy đơn hàng. Vui lòng thử lại sau.'));
    }
  };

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
          <Badge variant="outline" className="border-[#2583E9]/30 bg-[#EAF3FF] text-[#2583E9] whitespace-nowrap font-medium">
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
        return (
          <Badge variant="outline" className="whitespace-nowrap font-medium">
            {label}
          </Badge>
        );
    }
  };

  if (isLoading) {
    return (
      <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-8 text-center">
        <Loader2 className="mx-auto h-6 w-6 animate-spin text-[#2583E9]" />
        <p className="mt-2 text-xs text-[#667085]">Đang tải danh sách đơn thanh toán...</p>
      </div>
    );
  }

  if (orders.length === 0) {
    return (
      <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-8 text-center">
        <p className="text-sm text-[#667085]">Chưa có đơn hàng thanh toán chuyển khoản nào.</p>
      </div>
    );
  }

  return (
    <>
      <div className="overflow-x-auto rounded-[12px] border border-[#E8EDF3] bg-white">
        <Table>
          <TableHeader className="bg-[#F8FAFC]">
            <TableRow className="border-b border-[#E8EDF3]">
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Mã tham chiếu</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Gói cước</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Số tiền</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Trạng thái</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Minh chứng</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Ngày tạo</TableHead>
              <TableHead className="whitespace-nowrap text-right text-xs font-semibold text-[#667085]">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {orders.map((order) => {
              const isPending = order.status === 'pending_payment';
              const hasProof = !!order.proof_image_path || !!order.proof_image_url;

              return (
                <TableRow key={order.id} className="hover:bg-[#F8FAFC] border-b border-[#E8EDF3]">
                  <TableCell className="font-mono text-xs font-semibold text-[#2583E9] whitespace-nowrap">
                    {order.reference_code}
                  </TableCell>
                  <TableCell className="text-xs font-medium text-[#172B4D] whitespace-nowrap">
                    {order.plan?.name ?? '—'}
                  </TableCell>
                  <TableCell className="text-xs font-semibold text-[#172B4D] whitespace-nowrap">
                    {order.amount_formatted}
                  </TableCell>
                  <TableCell className="whitespace-nowrap">
                    {getStatusBadge(order.status, order.status_label)}
                  </TableCell>
                  <TableCell className="text-xs text-[#667085] whitespace-nowrap">
                    {hasProof ? (
                      <span className="inline-flex items-center text-[#16A36A] font-medium">
                        <CheckCircle2 className="mr-1 h-3.5 w-3.5" /> Đã gửi
                      </span>
                    ) : (
                      <span className="text-[#98A2B3]">Chưa tải</span>
                    )}
                  </TableCell>
                  <TableCell className="text-xs text-[#667085] whitespace-nowrap">
                    {new Date(order.created_at).toLocaleString('vi-VN')}
                  </TableCell>
                  <TableCell className="text-right whitespace-nowrap">
                    <div className="flex items-center justify-end space-x-1.5">
                      <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => onSelectOrder(order)}
                        className="h-8 px-2 text-xs text-[#667085] hover:text-[#2583E9]"
                        title="Xem chi tiết đơn"
                      >
                        <Eye className="h-3.5 w-3.5 mr-1" /> Chi tiết
                      </Button>

                      {isPending && (
                        <>
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => onOpenSubmitProof(order)}
                            className="h-8 border-[#16A36A]/30 text-xs text-[#16A36A] hover:bg-[#ECFDF5] hover:text-[#16A36A]"
                            title="Tải ảnh biên lai"
                          >
                            <UploadCloud className="h-3.5 w-3.5 mr-1" /> Tải minh chứng
                          </Button>
                          <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => setCancellingOrder(order)}
                            className="h-8 px-2 text-xs text-[#E35D5B] hover:bg-[#FEF2F2] hover:text-[#E35D5B]"
                            title="Hủy đơn hàng"
                          >
                            <XCircle className="h-3.5 w-3.5 mr-1" /> Hủy
                          </Button>
                        </>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </div>

      {/* Dialog Hủy đơn */}
      <Dialog open={cancellingOrder !== null} onOpenChange={(open) => !open && setCancellingOrder(null)}>
        <DialogContent className="max-w-md rounded-[16px] border-[#E8EDF3] bg-white">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D]">
              Xác nhận hủy đơn hàng #{cancellingOrder?.reference_code}
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085]">
              Bạn có chắc chắn muốn hủy đơn hàng chuyển khoản này không? Thao tác này không thể hoàn tác.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSubmit(onCancelSubmit)} className="space-y-4 py-2">
            <div className="space-y-2">
              <Label htmlFor="cancel_reason" className="text-xs font-semibold text-[#172B4D]">
                Lý do hủy đơn (tùy chọn)
              </Label>
              <Textarea
                id="cancel_reason"
                rows={3}
                placeholder="Ví dụ: Đổi gói dịch vụ khác, nhập sai thông tin..."
                {...register('reason')}
                disabled={cancelOrderMutation.isPending || isSubmitting}
                className="text-xs resize-none"
              />
              {errors.reason && (
                <p className="text-xs text-[#E35D5B]">{errors.reason.message}</p>
              )}
            </div>

            <DialogFooter className="pt-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setCancellingOrder(null)}
                disabled={cancelOrderMutation.isPending || isSubmitting}
                className="text-xs"
              >
                Quay lại
              </Button>
              <Button
                type="submit"
                disabled={cancelOrderMutation.isPending || isSubmitting}
                className="bg-[#E35D5B] hover:bg-[#CC4B49] text-white text-xs font-semibold shadow-none"
              >
                {cancelOrderMutation.isPending || isSubmitting ? (
                  <>
                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                    Đang hủy...
                  </>
                ) : (
                  'Xác nhận hủy đơn'
                )}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  );
}
