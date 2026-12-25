'use client';

import React, { useState } from 'react';
import {
  ShieldAlert,
  CheckCircle2,
  XCircle,
  Clock,
  Globe,
  Coins,
  FileText,
  Loader2,
  ExternalLink,
  Layers,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export interface PendingActionData {
  uuid: string;
  actionName: string;
  title?: string;
  targetWebsite?: string;
  targetWebsiteUrl?: string;
  targetArticleTitle?: string;
  estimatedCredits: number;
  expiresAt?: string;
  status: 'pending' | 'approved' | 'rejected' | 'expired';
  reviewedAt?: string;
  payload?: Record<string, unknown>;
}

export interface ChatApprovalCardProps {
  action: PendingActionData;
  onApprove?: (actionUuid: string) => Promise<void> | void;
  onReject?: (actionUuid: string, reason?: string) => Promise<void> | void;
  className?: string;
}

export function ChatApprovalCard({
  action,
  onApprove,
  onReject,
  className,
}: ChatApprovalCardProps) {
  const [isApproving, setIsApproving] = useState(false);
  const [isRejecting, setIsRejecting] = useState(false);

  const isSubmitting = isApproving || isRejecting;
  const isPending = action.status === 'pending';

  const handleApprove = async () => {
    if (!isPending || isSubmitting) return;

    try {
      setIsApproving(true);
      await onApprove?.(action.uuid);
    } catch {
      // Error handled by parent or toast
    } finally {
      setIsApproving(false);
    }
  };

  const handleReject = async () => {
    if (!isPending || isSubmitting) return;

    try {
      setIsRejecting(true);
      await onReject?.(action.uuid);
    } catch {
      // Error handled by parent or toast
    } finally {
      setIsRejecting(false);
    }
  };

  // Human-readable action title
  const getActionTitle = (name: string): string => {
    switch (name) {
      case 'publish_to_wordpress':
      case 'wordpress_publish':
        return 'Xuất bản bài viết lên WordPress';
      case 'push_update_wordpress':
      case 'update_wordpress_post':
      case 'update_to_wordpress':
        return 'Xác nhận cập nhật bài viết lên WordPress';
      case 'content_refresh':
        return 'Phê duyệt làm mới bài viết cũ (AI Refresh)';
      case 'start_bulk_generation':
      case 'bulk_generation':
        return 'Sản xuất nội dung hàng loạt (Bulk)';
      case 'deduct_large_credits':
        return 'Xác nhận tiêu hao Credit lớn';
      default:
        return action.title || `Hành động: ${name}`;
    }
  };

  return (
    <div
      className={cn(
        'relative my-3 overflow-hidden rounded-[14px] border border-[#E9A23B]/35 bg-[#FEF6E7] p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] transition-all',
        action.status === 'approved' &&
          'border-[#16A36A]/30 bg-[#ECFDF5]',
        action.status === 'rejected' &&
          'border-[#E8EDF3] bg-[#F8FAFC] opacity-85',
        action.status === 'expired' &&
          'border-[#E35D5B]/30 bg-[#FEF2F2] opacity-80',
        className
      )}
    >
      {/* Header bar */}
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-center gap-2.5">
          <div
            className={cn(
              'flex h-8 w-8 items-center justify-center rounded-[9px]',
              action.status === 'approved'
                ? 'bg-[#16A36A] text-white'
                : action.status === 'rejected'
                  ? 'bg-[#667085] text-white'
                  : action.status === 'expired'
                    ? 'bg-[#E35D5B] text-white'
                    : 'bg-[#E9A23B] text-white'
            )}
          >
            {action.status === 'approved' ? (
              <CheckCircle2 className="h-4 w-4" />
            ) : action.status === 'rejected' ? (
              <XCircle className="h-4 w-4" />
            ) : action.status === 'expired' ? (
              <Clock className="h-4 w-4" />
            ) : (
              <ShieldAlert className="h-4 w-4" />
            )}
          </div>
          <div>
            <h4 className="text-[11px] font-semibold uppercase tracking-wider text-[#667085]">
              Cổng Xác Nhận Hành Động
            </h4>
            <h3 className="text-sm font-semibold text-[#172B4D]">
              {getActionTitle(action.actionName)}
            </h3>
          </div>
        </div>

        {/* Status Badge */}
        <div>
          {action.status === 'pending' && (
            <Badge
              variant="outline"
              className="border-[#E9A23B]/35 bg-white text-[#E9A23B] text-[11px]"
            >
              Chờ phê duyệt
            </Badge>
          )}
          {action.status === 'approved' && (
            <Badge
              variant="outline"
              className="border-[#16A36A]/30 bg-white text-[#16A36A] text-[11px]"
            >
              Đã phê duyệt
            </Badge>
          )}
          {action.status === 'rejected' && (
            <Badge
              variant="outline"
              className="border-[#E8EDF3] bg-white text-[#667085] text-[11px]"
            >
              Đã hủy bỏ
            </Badge>
          )}
          {action.status === 'expired' && (
            <Badge
              variant="outline"
              className="border-[#E35D5B]/30 bg-white text-[#E35D5B] text-[11px]"
            >
              Đã quá hạn
            </Badge>
          )}
        </div>
      </div>

      {/* Details Box */}
      <div className="mt-3.5 space-y-2 rounded-[10px] border border-[#E8EDF3] bg-white p-3 text-xs">
        {/* Target Article */}
        {action.targetArticleTitle && (
          <div className="flex items-center justify-between gap-2 border-b border-[#E8EDF3] pb-2">
            <span className="flex items-center gap-1.5 text-[#667085] font-medium">
              <FileText className="h-3.5 w-3.5 text-[#2583E9]" />
              <span>Bài viết:</span>
            </span>
            <span className="font-semibold text-[#172B4D] truncate max-w-[260px] text-right">
              {action.targetArticleTitle}
            </span>
          </div>
        )}

        {/* Target Website */}
        <div className="flex items-center justify-between gap-2 border-b border-[#E8EDF3] pb-2">
          <span className="flex items-center gap-1.5 text-[#667085] font-medium">
            <Globe className="h-3.5 w-3.5 text-[#3895E8]" />
            <span>Website đích:</span>
          </span>
          <span className="font-semibold text-[#172B4D] truncate max-w-[260px] text-right flex items-center gap-1">
            {action.targetWebsite || 'Website mặc định'}
            {action.targetWebsiteUrl && (
              <ExternalLink className="h-3 w-3 text-[#98A2B3]" />
            )}
          </span>
        </div>

        {/* Estimated Credits */}
        <div className="flex items-center justify-between gap-2 border-b border-[#E8EDF3] pb-2">
          <span className="flex items-center gap-1.5 text-[#667085] font-medium">
            <Coins className="h-3.5 w-3.5 text-[#E9A23B]" />
            <span>Chi phí dự kiến:</span>
          </span>
          <span className="font-semibold text-[#172B4D]">
            {action.estimatedCredits > 0 ? (
              <span className="text-[#E9A23B]">
                {action.estimatedCredits} Credits
              </span>
            ) : (
              <span className="text-[#16A36A]">
                0 Credits (Miễn phí)
              </span>
            )}
          </span>
        </div>

        {/* Expiry notice */}
        <div className="flex items-center justify-between gap-2 pt-0.5 text-[11px] text-[#667085]">
          <span className="flex items-center gap-1.5">
            <Clock className="h-3 w-3" />
            <span>Thời gian hiệu lực:</span>
          </span>
          <span>
            {action.status === 'expired'
              ? 'Hết hạn lúc: ' + (action.expiresAt || '30 phút trước')
              : 'Tự động hủy sau 30 phút'}
          </span>
        </div>
      </div>

      {/* Action Buttons with Double-Submit Protection */}
      {isPending && (
        <div className="mt-3.5 flex items-center gap-2.5">
          <Button
            type="button"
            size="sm"
            onClick={handleApprove}
            disabled={isSubmitting}
            className="flex-1 gap-1.5 bg-[#16A36A] text-white hover:bg-[#138A59] rounded-[9px] h-8 text-xs font-medium"
          >
            {isApproving ? (
              <>
                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                <span>Đang xử lý...</span>
              </>
            ) : (
              <>
                <CheckCircle2 className="h-3.5 w-3.5" />
                <span>Xác nhận thực hiện</span>
              </>
            )}
          </Button>

          <Button
            type="button"
            size="sm"
            variant="outline"
            onClick={handleReject}
            disabled={isSubmitting}
            className="flex-1 gap-1.5 border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#FEF2F2] hover:text-[#E35D5B] hover:border-[#E35D5B]/30 rounded-[9px] h-8 text-xs font-medium"
          >
            {isRejecting ? (
              <>
                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                <span>Đang hủy...</span>
              </>
            ) : (
              <>
                <XCircle className="h-3.5 w-3.5" />
                <span>Hủy bỏ</span>
              </>
            )}
          </Button>
        </div>
      )}

      {/* Reviewed / Handled notice */}
      {!isPending && (
        <div className="mt-2.5 text-center text-[11px] text-[#667085] italic">
          {action.status === 'approved' &&
            'Hành động đã được xác nhận thực hiện thành công.'}
          {action.status === 'rejected' &&
            'Hành động đã được hủy bỏ an toàn, không có thao tác nào diễn ra.'}
          {action.status === 'expired' &&
            'Yêu cầu xác nhận đã hết hạn, vui lòng ra lệnh lại nếu bạn vẫn muốn thực hiện.'}
        </div>
      )}
    </div>
  );
}
