"use client";

import React, { useEffect } from 'react';
import Image from 'next/image';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Loader2, CheckCircle2, AlertCircle, Building2, User, FileImage } from 'lucide-react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { useAdminApproveOrder } from '@/hooks/useAdminBilling';
import { toast } from 'sonner';
import { getErrorMessage } from '@/lib/utils';

const approveOrderSchema = z.object({
  admin_note: z.string().max(1000, 'Ghi chú không được vượt quá 1000 ký tự').optional(),
});

type ApprovalFormData = z.infer<typeof approveOrderSchema>;

interface AdminOrderApprovalDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  order: PaymentOrder | null;
}

export function AdminOrderApprovalDialog({
  open,
  onOpenChange,
  order,
}: AdminOrderApprovalDialogProps) {
  const approveMutation = useAdminApproveOrder();

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors, isSubmitting },
  } = useForm<ApprovalFormData>({
    resolver: zodResolver(approveOrderSchema),
    defaultValues: {
      admin_note: '',
    },
  });

  useEffect(() => {
    if (open) {
      reset({ admin_note: '' });
    }
  }, [open, order, reset]);

  if (!order) return null;

  const onSubmit = async (data: ApprovalFormData) => {
    try {
      await approveMutation.mutateAsync({
        orderId: order.id,
        adminNote: data.admin_note?.trim() || undefined,
      });

      toast.success(`Đã duyệt đơn #${order.reference_code} và kích hoạt gói ${order.plan?.name} thành công!`);
      reset();
      onOpenChange(false);
    } catch (err: unknown) {
      toast.error(getErrorMessage(err, 'Không thể duyệt đơn hàng. Vui lòng kiểm tra lại.'));
    }
  };

  const isPending = isSubmitting || approveMutation.isPending;
  const proofUrl = order.proof_image_url || (order.proof_image_path ? `/storage/${order.proof_image_path}` : null);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg rounded-[16px] border-[#E8EDF3] bg-white">
        <DialogHeader>
          <DialogTitle className="text-base font-semibold text-[#172B4D] flex items-center">
            <CheckCircle2 className="mr-2 h-5 w-5 text-[#16A36A]" />
            Duyệt đơn thanh toán #{order.reference_code}
          </DialogTitle>
          <DialogDescription className="text-xs text-[#667085]">
            Xác nhận số tiền chuyển khoản thực tế đã khớp với sao kê ngân hàng trước khi kích hoạt gói cước.
          </DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4 py-2 text-xs">
          {/* Tóm tắt thông tin */}
          <div className="grid grid-cols-2 gap-3 rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5">
            <div>
              <span className="text-[#98A2B3]">Không gian làm việc:</span>
              <p className="font-semibold text-[#172B4D] flex items-center mt-0.5">
                <Building2 className="mr-1 h-3.5 w-3.5 text-[#98A2B3]" />
                {order.workspace?.name}
              </p>
            </div>
            <div>
              <span className="text-[#98A2B3]">Khách hàng:</span>
              <p className="font-semibold text-[#172B4D] flex items-center mt-0.5">
                <User className="mr-1 h-3.5 w-3.5 text-[#98A2B3]" />
                {order.user?.email}
              </p>
            </div>
            <div>
              <span className="text-[#98A2B3]">Gói cước đăng ký:</span>
              <p className="font-semibold text-[#2583E9] mt-0.5">
                {order.plan?.name} ({order.plan?.credits_per_cycle.toLocaleString()} credit)
              </p>
            </div>
            <div>
              <span className="text-[#98A2B3]">Số tiền xác nhận:</span>
              <p className="font-bold text-[#16A36A] text-sm mt-0.5">
                {order.amount_formatted}
              </p>
            </div>
          </div>

          {/* Minh chứng khách hàng tải lên */}
          <div className="space-y-1.5">
            <Label className="text-xs font-semibold text-[#172B4D]">
              Minh chứng khách hàng tải lên
            </Label>
            {proofUrl ? (
              <div className="overflow-hidden rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] flex flex-col items-center p-2">
                <div className="relative aspect-video w-full max-h-[220px]">
                  <Image
                    src={proofUrl}
                    alt="Biên lai chuyển khoản"
                    fill
                    className="object-contain rounded-[8px]"
                    unoptimized
                  />
                </div>
                <a
                  href={proofUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="mt-2 text-xs font-medium text-[#2583E9] hover:underline"
                >
                  Xem ảnh gốc kích thước đầy đủ ↗
                </a>
              </div>
            ) : (
              <div className="rounded-[12px] border border-dashed border-[#E8EDF3] bg-[#F8FAFC] p-4 text-center text-[#98A2B3]">
                <FileImage className="mx-auto h-6 w-6" />
                <span className="mt-1 block text-xs">Khách hàng chưa tải lên ảnh minh chứng</span>
              </div>
            )}
            {order.customer_note && (
              <p className="rounded-[10px] bg-[#FEF6E7] p-2.5 text-[#172B4D] border border-[#E9A23B]/30">
                <strong>Ghi chú của khách:</strong> {order.customer_note}
              </p>
            )}
          </div>

          {/* Ô nhập ghi chú Admin */}
          <div className="space-y-1.5">
            <Label htmlFor="admin_note" className="text-xs font-semibold text-[#172B4D]">
              Ghi chú nội bộ Admin (tùy chọn)
            </Label>
            <Textarea
              id="admin_note"
              rows={3}
              placeholder="Ví dụ: Đã đối soát khớp sao kê Techcombank 450.000đ lúc 15h12..."
              {...register('admin_note')}
              disabled={isPending}
              className="text-xs resize-none"
            />
            {errors.admin_note && (
              <p className="text-xs text-[#E35D5B]">{errors.admin_note.message}</p>
            )}
          </div>

          <div className="flex items-start space-x-2 rounded-[10px] bg-[#ECFDF5] p-2.5 text-[11px] text-[#172B4D] border border-[#16A36A]/20">
            <AlertCircle className="h-4 w-4 shrink-0 text-[#16A36A] mt-0.5" />
            <p>
              Khi duyệt, hệ thống sẽ tự động kích hoạt subscription, cấp credit ngay lập tức và ghi log kiểm toán Admin ID kèm số tiền {order.amount_formatted}.
            </p>
          </div>

          <DialogFooter className="pt-2">
            <Button
              type="button"
              variant="outline"
              onClick={() => onOpenChange(false)}
              disabled={isPending}
              className="text-xs"
            >
              Đóng
            </Button>
            <Button
              type="submit"
              disabled={isPending}
              className="bg-[#16A36A] hover:bg-[#138A59] text-white text-xs font-semibold shadow-none"
            >
              {isPending ? (
                <>
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                  Đang duyệt & kích hoạt...
                </>
              ) : (
                'Xác nhận duyệt & Kích hoạt gói'
              )}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
