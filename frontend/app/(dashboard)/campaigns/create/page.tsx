"use client";

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { ArrowLeft, Loader2, Save, Target, Globe, CalendarClock } from 'lucide-react';
import Link from 'next/link';
import apiClient from '@/lib/api/client';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/shared/PageHeader';
import { useWebsites } from '@/hooks/useWebsites';

export default function CreateCampaignPage() {
  const router = useRouter();
  const { data: websitesList = [] } = useWebsites();

  const [name, setName] = useState('');
  const [websiteId, setWebsiteId] = useState<number | ''>(
    websitesList.length > 0 ? websitesList[0].id : ''
  );
  const [description, setDescription] = useState('');
  const [language, setLanguage] = useState('vi');
  const [defaultWordCount, setDefaultWordCount] = useState(1500);
  const [articlesPerDay, setArticlesPerDay] = useState(2);
  const [approvalRequired, setApprovalRequired] = useState(true);
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setIsSaving(true);
    setError(null);

    try {
      const response = await apiClient.post<ApiResponse<Campaign>>('/campaigns', {
        name,
        website_id: websiteId ? Number(websiteId) : undefined,
        description: description || null,
        language,
        default_word_count: defaultWordCount,
        approval_required: approvalRequired,
        settings: {
          cadence: {
            articles_per_day: articlesPerDay,
            total_days: 0,
            start_date: new Date().toISOString().slice(0, 10),
          },
        },
      });

      router.push(`/campaigns/${response.data.data.id}`);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Không tạo được campaign.');
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <div className="mx-auto max-w-2xl space-y-6">
      <PageHeader
        title="Tạo Chiến dịch SEO mới"
        description="Chiến dịch sẽ gom nhóm toàn bộ từ khóa, cụm chủ đề Silo và điều phối lịch xuất bản theo ngày."
        actions={
          <Link href="/campaigns">
            <Button variant="outline">
              <ArrowLeft className="h-4 w-4 mr-1.5" />
              Quay lại
            </Button>
          </Link>
        }
      />

      <form onSubmit={handleSubmit} className="space-y-4 rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        {error && <div className="rounded-[10px] bg-[#FEF2F2] border border-[#FECACA]/60 p-3 text-xs font-medium text-[#E35D5B]">{error}</div>}

        <div>
          <label className="text-xs font-medium text-[#172B4D]">
            Tên Chiến dịch <span className="text-[#E35D5B]">*</span>
          </label>
          <Input
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
            className="mt-1 text-xs"
            placeholder="VD: Chiến dịch SEO Dịch vụ Răng Sứ Q1"
          />
        </div>

        <div>
          <label className="text-xs font-medium text-[#172B4D]">Website áp dụng</label>
          <select
            value={websiteId}
            onChange={(e) => setWebsiteId(e.target.value !== '' ? Number(e.target.value) : '')}
            className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
          >
            <option value="">-- Chọn Website mục tiêu --</option>
            {websitesList.map((w) => (
              <option key={w.id} value={w.id}>
                {w.name} ({w.domain})
              </option>
            ))}
          </select>
        </div>

        <div>
          <label className="text-xs font-medium text-[#172B4D]">Mục tiêu & ghi chú chiến lược</label>
          <textarea
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            rows={3}
            className="mt-1 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-2 text-xs font-medium text-[#172B4D] placeholder:text-[#98A2B3] outline-none focus:border-[#2583E9]"
            placeholder="Nêu nhóm dịch vụ trọng tâm, thị trường, tone giọng thương hiệu hoặc mục tiêu chuyển đổi..."
          />
        </div>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div>
            <label className="text-xs font-medium text-[#172B4D]">Ngôn ngữ</label>
            <Input
              value={language}
              onChange={(e) => setLanguage(e.target.value)}
              className="mt-1 text-xs"
            />
          </div>
          <div>
            <label className="text-xs font-medium text-[#172B4D]">Số từ chuẩn / bài</label>
            <Input
              type="number"
              min={300}
              max={10000}
              value={defaultWordCount}
              onChange={(e) => setDefaultWordCount(Number(e.target.value))}
              className="mt-1 text-xs"
            />
          </div>
          <div>
            <label className="text-xs font-medium text-[#172B4D]">Mục tiêu đăng / ngày</label>
            <select
              value={articlesPerDay}
              onChange={(e) => setArticlesPerDay(Number(e.target.value))}
              className="mt-1 h-9 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-2.5 text-xs font-medium text-[#172B4D] outline-none focus:border-[#2583E9]"
            >
              <option value={1}>1 bài / ngày</option>
              <option value={2}>2 bài / ngày</option>
              <option value={3}>3 bài / ngày</option>
              <option value={5}>5 bài / ngày</option>
            </select>
          </div>
        </div>

        <label className="flex items-center gap-2.5 rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3.5 cursor-pointer">
          <input
            type="checkbox"
            checked={approvalRequired}
            onChange={(e) => setApprovalRequired(e.target.checked)}
            className="h-4 w-4 rounded border-[#D0D9E4] text-[#2583E9] focus:ring-[#2583E9]"
          />
          <div className="text-xs">
            <span className="font-medium text-[#172B4D]">Bắt buộc duyệt bài trước khi xuất bản lên WordPress</span>
            <p className="text-[11px] text-[#98A2B3]">
              Kiểm tra điểm SEO, tính an toàn thông tin YMYL và hình ảnh trước khi đẩy lên web.
            </p>
          </div>
        </label>

        <div className="flex justify-end pt-2">
          <Button
            type="submit"
            disabled={isSaving || name.trim().length < 2}
          >
            {isSaving ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <Save className="mr-1.5 h-3.5 w-3.5" />}
            Lưu Chiến dịch
          </Button>
        </div>
      </form>
    </div>
  );
}
