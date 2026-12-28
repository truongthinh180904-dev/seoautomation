"use client";

import React, { useState } from 'react';
import Image from 'next/image';
import { Copy, Check, QrCode, AlertCircle, Building2, User, CreditCard } from 'lucide-react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { toast } from 'sonner';

interface BankTransferCardProps {
  order: PaymentOrder;
  onOpenSubmitProof?: () => void;
  onCancelOrder?: () => void;
  isCancelling?: boolean;
}

export function BankTransferCard({
  order,
  onOpenSubmitProof,
  onCancelOrder,
  isCancelling = false,
}: BankTransferCardProps) {
  const [copiedField, setCopiedField] = useState<string | null>(null);

  const bankInfo = order.bank_info_snapshot;

  if (!bankInfo) {
    return null;
  }

  const handleCopy = (text: string, label: string) => {
    navigator.clipboard.writeText(text);
    setCopiedField(label);
    toast.success(`Đã sao chép ${label}`);
    setTimeout(() => setCopiedField(null), 2000);
  };

  const isPending = order.status === 'pending_payment';
  const isAwaitingVerification = order.status === 'pending_verification';

  return (
    <Card className="overflow-hidden border-[#E9A23B]/35 bg-[#FEF6E7]/50 p-6 gap-0">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#E9A23B]/25 pb-4">
        <div>
          <span className="inline-flex items-center rounded-full bg-[#FEF6E7] border border-[#E9A23B]/30 px-2.5 py-0.5 text-xs font-semibold text-[#E9A23B]">
            {order.status_label}
          </span>
          <h3 className="mt-1.5 text-base font-semibold text-[#172B4D]">
            Thông tin chuyển khoản đơn hàng #{order.reference_code}
          </h3>
        </div>
        <div className="text-right">
          <div className="text-xs text-[#667085]">Số tiền cần thanh toán</div>
          <div className="text-2xl font-bold text-[#172B4D]">
            {order.amount_formatted}
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 md:grid-cols-12">
        {/* Cột trái: QR Code */}
        <div className="flex flex-col items-center justify-center rounded-[12px] border border-[#E8EDF3] bg-white p-4 md:col-span-4">
          {bankInfo.qr_payload ? (
            <div className="relative aspect-square w-full max-w-[220px]">
              <Image
                src={bankInfo.qr_payload}
                alt="VietQR Chuyển khoản"
                width={220}
                height={220}
                className="h-auto w-full rounded-[8px] object-contain"
                unoptimized
              />
            </div>
          ) : (
            <div className="flex aspect-square w-full max-w-[220px] flex-col items-center justify-center rounded-[8px] bg-[#F8FAFC] text-[#98A2B3]">
              <QrCode className="h-12 w-12 stroke-[1.5]" />
              <span className="mt-2 text-xs">Không có mã QR</span>
            </div>
          )}
          <p className="mt-2 text-center text-xs text-[#667085]">
            Mở App ngân hàng bất kỳ để quét mã VietQR tự động điền số tiền & cú pháp
          </p>
        </div>

        {/* Cột phải: Thông tin ngân hàng & Cú pháp */}
        <div className="flex flex-col justify-between space-y-4 md:col-span-8">
          <div className="space-y-3">
            <div className="flex items-center justify-between rounded-[10px] border border-[#E8EDF3] bg-white p-3">
              <div className="flex items-center space-x-3">
                <Building2 className="h-5 w-5 text-[#98A2B3]" />
                <div>
                  <div className="text-xs text-[#667085]">Ngân hàng nhận</div>
                  <div className="text-sm font-semibold text-[#172B4D]">
                    {bankInfo.bank_name}
                  </div>
                </div>
              </div>
            </div>

            <div className="flex items-center justify-between rounded-[10px] border border-[#E8EDF3] bg-white p-3">
              <div className="flex items-center space-x-3">
                <CreditCard className="h-5 w-5 text-[#98A2B3]" />
                <div>
                  <div className="text-xs text-[#667085]">Số tài khoản</div>
                  <div className="font-mono text-base font-bold text-[#172B4D]">
                    {bankInfo.account_number}
                  </div>
                </div>
              </div>
              <Button
                size="sm"
                variant="outline"
                onClick={() => handleCopy(bankInfo.account_number, 'Số tài khoản')}
                className="h-8 text-xs"
              >
                {copiedField === 'Số tài khoản' ? (
                  <Check className="mr-1 h-3.5 w-3.5 text-[#16A36A]" />
                ) : (
                  <Copy className="mr-1 h-3.5 w-3.5" />
                )}
                Sao chép
              </Button>
            </div>

            <div className="flex items-center justify-between rounded-[10px] border border-[#E8EDF3] bg-white p-3">
              <div className="flex items-center space-x-3">
                <User className="h-5 w-5 text-[#98A2B3]" />
                <div>
                  <div className="text-xs text-[#667085]">Chủ tài khoản</div>
                  <div className="text-sm font-semibold uppercase text-[#172B4D]">
                    {bankInfo.account_holder}
                  </div>
                </div>
              </div>
            </div>

            <div className="flex items-center justify-between rounded-[10px] border border-dashed border-[#2583E9]/50 bg-[#EAF3FF]/60 p-3">
              <div>
                <div className="text-xs font-semibold uppercase tracking-wider text-[#2583E9]">
                  Nội dung chuyển khoản (Bắt buộc giữ nguyên)
                </div>
                <div className="mt-0.5 font-mono text-lg font-bold text-[#172B4D]">
                  {bankInfo.transfer_syntax}
                </div>
              </div>
              <Button
                size="sm"
                onClick={() => handleCopy(bankInfo.transfer_syntax, 'Nội dung chuyển khoản')}
                className="h-8 text-xs font-semibold"
              >
                {copiedField === 'Nội dung chuyển khoản' ? (
                  <Check className="mr-1 h-3.5 w-3.5 text-white" />
                ) : (
                  <Copy className="mr-1 h-3.5 w-3.5" />
                )}
                Copy cú pháp
              </Button>
            </div>
          </div>

          <div className="flex items-start space-x-2 rounded-[10px] bg-white border border-[#E9A23B]/25 p-3 text-xs text-[#667085]">
            <AlertCircle className="h-4 w-4 shrink-0 text-[#E9A23B] mt-0.5" />
            <p>
              Hệ thống sẽ tự động đối soát và kích hoạt gói cước ngay khi Admin xác nhận giao dịch khớp sao kê. 
              Sau khi chuyển khoản, quý khách vui lòng bấm <strong className="text-[#172B4D]">Tải minh chứng thanh toán</strong> để được duyệt nhanh nhất.
            </p>
          </div>

          <div className="flex flex-wrap items-center justify-end gap-3 pt-2">
            {isPending && onCancelOrder && (
              <Button
                variant="ghost"
                size="sm"
                onClick={onCancelOrder}
                disabled={isCancelling}
                className="text-xs text-[#667085] hover:text-[#E35D5B]"
              >
                Hủy đơn này
              </Button>
            )}

            {isPending && onOpenSubmitProof && (
              <Button
                size="sm"
                onClick={onOpenSubmitProof}
                className="bg-[#16A36A] hover:bg-[#138A59] text-white font-semibold text-xs shadow-none"
              >
                Tải ảnh minh chứng chuyển khoản
              </Button>
            )}

            {isAwaitingVerification && (
              <div className="text-xs font-medium text-[#2583E9] flex items-center">
                <Check className="mr-1 h-4 w-4 text-[#2583E9]" />
                Đã gửi minh chứng lúc {order.proof_submitted_at ? new Date(order.proof_submitted_at).toLocaleString('vi-VN') : ''}. Đang chờ Admin xác nhận sao kê.
              </div>
            )}
          </div>
        </div>
      </div>
    </Card>
  );
}
