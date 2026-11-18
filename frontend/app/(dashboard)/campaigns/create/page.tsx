"use client";

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { ArrowLeft, Loader2, Save, Target, Globe, CalendarClock } from 'lucide-react';
import Link from 'next/link';
import apiClient from '@/lib/api/client';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
      <div className="flex items-center gap-3">
        <Link href="/campaigns">
          <Button variant="ghost" size="icon" className="rounded-2xl hover:bg-slate-100">
            <ArrowLeft className="h-5 w-5 text-slate-600" />
          </Button>
        </Link>
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 flex items-center gap-2">
            <Target className="w-5 h-5 text-blue-600" />
            Tạo Chiến dịch SEO mới
          </h1>
          <p className="mt-0.5 text-xs text-slate-500">
            Chiến dịch sẽ gom nhóm toàn bộ từ khóa, cụm chủ đề Silo và điều phối lịch xuất bản theo ngày.
          </p>
        </div>
      </div>

      <form onSubmit={handleSubmit} className="space-y-4 rounded-3xl border border-slate-100 bg-white p-6 shadow-xs">
        {error && <div className="rounded-2xl bg-rose-50 p-3 text-xs font-semibold text-rose-700">{error}</div>}

        <div>
          <label className="text-xs font-semibold text-slate-700">
            Tên Chiến dịch <span className="text-rose-500">*</span>
          </label>
          <Input
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
            className="mt-1 rounded-xl text-xs"
            placeholder="VD: Chiến dịch SEO Dịch vụ Răng Sứ Q1"
          />
        </div>

        <div>
          <label className="text-xs font-semibold text-slate-700">Website áp dụng</label>
          <select
            value={websiteId}
            onChange={(e) => setWebsiteId(e.target.value !== '' ? Number(e.target.value) : '')}
            className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium outline-none focus:border-blue-500"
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
          <label className="text-xs font-semibold text-slate-700">Mục tiêu & ghi chú chiến lược</label>
          <textarea
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            rows={3}
            className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-medium outline-none focus:border-blue-500"
            placeholder="Nêu nhóm dịch vụ trọng tâm, thị trường, tone giọng thương hiệu hoặc mục tiêu chuyển đổi..."
          />
        </div>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div>
            <label className="text-xs font-semibold text-slate-700">Ngôn ngữ</label>
            <Input
              value={language}
              onChange={(e) => setLanguage(e.target.value)}
              className="mt-1 rounded-xl text-xs"
            />
          </div>
          <div>
            <label className="text-xs font-semibold text-slate-700">Số từ chuẩn / bài</label>
            <Input
              type="number"
              min={300}
              max={10000}
              value={defaultWordCount}
              onChange={(e) => setDefaultWordCount(Number(e.target.value))}
              className="mt-1 rounded-xl text-xs"
            />
          </div>
          <div>
            <label className="text-xs font-semibold text-slate-700">Mục tiêu đăng / ngày</label>
            <select
              value={articlesPerDay}
              onChange={(e) => setArticlesPerDay(Number(e.target.value))}
              className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs font-medium outline-none focus:border-blue-500"
            >
              <option value={1}>1 bài / ngày</option>
              <option value={2}>2 bài / ngày</option>
              <option value={3}>3 bài / ngày</option>
              <option value={5}>5 bài / ngày</option>
            </select>
          </div>
        </div>

        <label className="flex items-center gap-2.5 rounded-2xl border border-slate-100 bg-slate-50/60 p-3.5 cursor-pointer">
          <input
            type="checkbox"
            checked={approvalRequired}
            onChange={(e) => setApprovalRequired(e.target.checked)}
            className="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
          />
          <div className="text-xs">
            <span className="font-semibold text-slate-800">Bắt buộc duyệt bài trước khi xuất bản lên WordPress</span>
            <p className="text-[11px] text-slate-400">
              Kiểm tra điểm SEO, tính an toàn thông tin YMYL và hình ảnh trước khi đẩy lên web.
            </p>
          </div>
        </label>

        <div className="flex justify-end pt-2">
          <Button
            type="submit"
            disabled={isSaving || name.trim().length < 2}
            className="rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs px-5"
          >
            {isSaving ? <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" /> : <Save className="mr-1.5 h-3.5 w-3.5" />}
            Lưu Chiến dịch
          </Button>
        </div>
      </form>
    </div>
  );
}
