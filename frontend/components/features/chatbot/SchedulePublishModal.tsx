'use client';

import React, { useState } from 'react';
import {
  Calendar as CalendarIcon,
  Clock,
  Send,
  Loader2,
  Sparkles,
  FileText,
  CheckCircle2,
} from 'lucide-react';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import apiClient from '@/lib/api/client';
import { toast } from 'sonner';

interface SchedulePublishModalProps {
  isOpen: boolean;
  onClose: () => void;
  articleId: number;
  articleTitle?: string;
  onScheduledSuccess?: (scheduledAt: string) => void;
}

export function SchedulePublishModal({
  isOpen,
  onClose,
  articleId,
  articleTitle,
  onScheduledSuccess,
}: SchedulePublishModalProps) {
  // Mặc định chọn ngày mai lúc 08:00 sáng (khung giờ vàng SEO)
  const tomorrow = new Date();
  tomorrow.setDate(tomorrow.getDate() + 1);
  const defaultDateStr = tomorrow.toISOString().split('T')[0];

  const [date, setDate] = useState<string>(defaultDateStr);
  const [time, setTime] = useState<string>('08:00');
  const [isSubmitting, setIsSubmitting] = useState(false);

  const setPreset = (daysOffset: number, presetTime: string) => {
    const target = new Date();
    target.setDate(target.getDate() + daysOffset);
    setDate(target.toISOString().split('T')[0]);
    setTime(presetTime);
  };

  const handleConfirmSchedule = async () => {
    if (!date || !time) {
      toast.error('Vui lòng chọn ngày và giờ hẹn đăng hợp lệ.');
      return;
    }

    const scheduledDateTime = new Date(`${date}T${time}:00`);
    if (isNaN(scheduledDateTime.getTime())) {
      toast.error('Ngày giờ không đúng định dạng.');
      return;
    }

    if (scheduledDateTime.getTime() <= Date.now()) {
      toast.warning('Thời gian hẹn đăng phải sau thời điểm hiện tại.');
      return;
    }

    setIsSubmitting(true);
    try {
      const res = await apiClient.post(`/articles/${articleId}/schedule`, {
        scheduled_at: scheduledDateTime.toISOString(),
      });

      const message =
        res.data?.message ||
        `Đã lên lịch xuất bản bài viết thành công vào lúc ${time} ngày ${new Date(date).toLocaleDateString('vi-VN')}!`;

      toast.success(message);
      if (onScheduledSuccess) {
        onScheduledSuccess(scheduledDateTime.toISOString());
      }
      onClose();
    } catch (err: any) {
      const msg =
        err?.response?.data?.message ||
        err?.message ||
        'Không thể lên lịch xuất bản. Vui lòng thử lại sau.';
      toast.error(msg);
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <Dialog open={isOpen} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="w-[95vw] sm:max-w-md rounded-[16px] border border-[#E8EDF3] bg-white p-6 shadow-[0_8px_24px_rgba(16,24,40,0.08)]">
        <DialogHeader className="space-y-1.5 text-left">
          <div className="flex items-center gap-2.5">
            <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <Clock className="h-5 w-5" />
            </div>
            <div>
              <DialogTitle className="text-base font-semibold text-[#172B4D]">
                Lên Lịch Hẹn Giờ Đăng Bài
              </DialogTitle>
              <DialogDescription className="text-xs text-[#667085]">
                Tự động gửi bài sang WordPress theo trạng thái Đặt lịch (Scheduled).
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        {/* Article Preview Card */}
        {articleTitle && (
          <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5 space-y-1">
            <div className="flex items-center gap-1.5 text-[11px] font-semibold text-[#2583E9]">
              <FileText className="h-3.5 w-3.5" />
              <span>Bài viết áp dụng (#ID: {articleId})</span>
            </div>
            <p className="text-xs font-semibold text-[#172B4D] line-clamp-2">
              {articleTitle}
            </p>
          </div>
        )}

        {/* Quick Presets */}
        <div className="space-y-1.5">
          <label className="text-[11px] font-semibold text-[#667085] flex items-center gap-1">
            <Sparkles className="h-3 w-3 text-[#E9A23B]" />
            Khung giờ vàng xuất bản đề xuất:
          </label>
          <div className="grid grid-cols-3 gap-1.5 text-[11px]">
            <button
              type="button"
              onClick={() => setPreset(1, '08:00')}
              className="rounded-[9px] border border-[#E8EDF3] bg-white px-2.5 py-1.5 font-medium text-[#172B4D] hover:border-[#2583E9]/40 hover:bg-[#EAF3FF] hover:text-[#2583E9] transition-colors text-center cursor-pointer"
            >
              🌅 Sáng mai (08:00)
            </button>
            <button
              type="button"
              onClick={() => setPreset(1, '14:00')}
              className="rounded-[9px] border border-[#E8EDF3] bg-white px-2.5 py-1.5 font-medium text-[#172B4D] hover:border-[#2583E9]/40 hover:bg-[#EAF3FF] hover:text-[#2583E9] transition-colors text-center cursor-pointer"
            >
              ☀️ Chiều mai (14:00)
            </button>
            <button
              type="button"
              onClick={() => setPreset(1, '20:00')}
              className="rounded-[9px] border border-[#E8EDF3] bg-white px-2.5 py-1.5 font-medium text-[#172B4D] hover:border-[#2583E9]/40 hover:bg-[#EAF3FF] hover:text-[#2583E9] transition-colors text-center cursor-pointer"
            >
              🌙 Tối mai (20:00)
            </button>
          </div>
        </div>

        {/* Date & Time Input Fields */}
        <div className="grid grid-cols-2 gap-3 pt-1">
          <div className="space-y-1.5">
            <label className="text-xs font-medium text-[#172B4D] flex items-center gap-1">
              <CalendarIcon className="h-3.5 w-3.5 text-[#2583E9]" />
              Ngày đăng
            </label>
            <input
              type="date"
              value={date}
              min={new Date().toISOString().split('T')[0]}
              onChange={(e) => setDate(e.target.value)}
              className="w-full h-10 px-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] focus:border-[#2583E9] focus:outline-none focus:ring-2 focus:ring-[#2583E9]/20"
            />
          </div>

          <div className="space-y-1.5">
            <label className="text-xs font-medium text-[#172B4D] flex items-center gap-1">
              <Clock className="h-3.5 w-3.5 text-[#2583E9]" />
              Giờ đăng
            </label>
            <input
              type="time"
              value={time}
              onChange={(e) => setTime(e.target.value)}
              className="w-full h-10 px-3 text-xs font-medium rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] focus:border-[#2583E9] focus:outline-none focus:ring-2 focus:ring-[#2583E9]/20"
            />
          </div>
        </div>

        <DialogFooter className="flex flex-col-reverse sm:flex-row gap-2 pt-2">
          <Button
            type="button"
            variant="outline"
            onClick={onClose}
            disabled={isSubmitting}
            className="rounded-[9px] text-xs font-medium"
          >
            Hủy bỏ
          </Button>
          <Button
            type="button"
            onClick={handleConfirmSchedule}
            disabled={isSubmitting}
            className="rounded-[9px] text-xs font-medium gap-1.5"
          >
            {isSubmitting ? (
              <Loader2 className="h-3.5 w-3.5 animate-spin" />
            ) : (
              <CheckCircle2 className="h-3.5 w-3.5" />
            )}
            <span>Xác nhận lên lịch xuất bản</span>
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
