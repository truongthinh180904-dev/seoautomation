'use client';

import React, { useState } from 'react';
import { useRouter } from 'next/navigation';
import { Sparkles, Loader2, ChevronDown, ChevronUp, Zap } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';

interface QuickWriteBarProps {
  onSuccess?: () => void;
  compact?: boolean;
}

export function QuickWriteBar({ onSuccess, compact = false }: QuickWriteBarProps) {
  const router = useRouter();
  const [keyword, setKeyword] = useState('');
  const [experienceNotes, setExperienceNotes] = useState('');
  const [showAdvanced, setShowAdvanced] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleQuickWrite = async (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = keyword.trim();
    if (!trimmed) {
      toast.error('Nhập từ khóa cần viết bài trước nhé.');
      return;
    }

    setIsSubmitting(true);
    try {
      const res = await apiClient.post<{ data?: { article_id?: number; id?: number }; message?: string }>(
        '/articles/generate',
        {
          keyword: trimmed,
          target_word_count: 1500,
          brief_notes: experienceNotes.trim() || undefined,
          auto_internal_links: true,
          auto_external_links: true,
        }
      );

      toast.success(
        res.data?.message || `Đã khởi chạy pipeline 10/10 cho "${trimmed}"!`
      );
      setKeyword('');
      setExperienceNotes('');
      setShowAdvanced(false);

      if (onSuccess) {
        onSuccess();
      } else {
        const articleId = res.data?.data?.article_id || res.data?.data?.id;
        if (articleId) {
          router.push(`/articles/${articleId}`);
        }
      }
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        'Không thể khởi tạo bài viết lúc này.';
      toast.error(msg);
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <form
      onSubmit={handleQuickWrite}
      className={`rounded-[14px] border border-[#2583E9]/20 bg-gradient-to-r from-[#F5F9FF] via-white to-[#F8FAFC] shadow-[0_1px_2px_rgba(16,24,40,0.03)] ${
        compact ? 'p-3.5' : 'p-4 sm:p-5'
      }`}
    >
      <div className="flex flex-col sm:flex-row sm:items-center gap-2.5">
        <div className="flex items-center gap-2 shrink-0">
          <div className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#2583E9] text-white">
            <Zap className="h-4 w-4" />
          </div>
          <div className="hidden md:block">
            <p className="text-xs font-semibold text-[#172B4D] leading-tight">Viết nhanh 1-Click</p>
            <p className="text-[10px] text-[#667085]">Tự gắn Brand + Internal Link + QA</p>
          </div>
        </div>

        <Input
          value={keyword}
          onChange={(e) => setKeyword(e.target.value)}
          placeholder="Nhập từ khóa SEO (vd: bọc răng sứ giá bao nhiêu 2026)..."
          disabled={isSubmitting}
          className="flex-1 h-9.5 bg-white border-[#D5E0EC] text-sm"
        />

        <div className="flex items-center gap-2 shrink-0">
          <button
            type="button"
            onClick={() => setShowAdvanced((v) => !v)}
            className="inline-flex items-center gap-1 h-9.5 px-2.5 rounded-[9px] border border-[#E8EDF3] bg-white text-[11px] font-medium text-[#667085] hover:text-[#172B4D] cursor-pointer"
            title="Thêm góc nhìn/kinh nghiệm thực tế để bài viết đạt E-E-A-T 10/10"
          >
            <span>Góc nhìn thật</span>
            {showAdvanced ? <ChevronUp className="h-3.5 w-3.5" /> : <ChevronDown className="h-3.5 w-3.5" />}
          </button>

          <Button
            type="submit"
            disabled={isSubmitting || !keyword.trim()}
            className="h-9.5 rounded-[9px] bg-[#2583E9] hover:bg-[#1474D4] text-white text-xs font-semibold gap-1.5 px-4"
          >
            {isSubmitting ? (
              <Loader2 className="h-3.5 w-3.5 animate-spin" />
            ) : (
              <Sparkles className="h-3.5 w-3.5" />
            )}
            <span>{isSubmitting ? 'Đang tạo...' : 'Viết 1-Click'}</span>
          </Button>
        </div>
      </div>

      {showAdvanced && (
        <div className="mt-3 pt-3 border-t border-[#E8EDF3]">
          <label className="block text-[11px] font-semibold text-[#172B4D] mb-1">
            Kinh nghiệm / Số liệu thực tế của doanh nghiệp (Tùy chọn — giúp triệt tiêu mùi AI & tăng E-E-A-T)
          </label>
          <textarea
            rows={2}
            value={experienceNotes}
            onChange={(e) => setExperienceNotes(e.target.value)}
            placeholder="VD: Thực tế 85% khách hàng tại phòng khám chọn sứ Emax vì giữ màu tốt; bảo hành điện tử 15 năm; lưu ý không nên mài quá 0.3mm..."
            className="w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-2 text-xs text-[#172B4D] placeholder:text-[#98A2B3] outline-none focus:border-[#2583E9]"
          />
        </div>
      )}
    </form>
  );
}
