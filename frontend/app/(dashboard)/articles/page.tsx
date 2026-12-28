"use client";

import { Suspense, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import ArticleTable from '@/components/features/articles/ArticleTable';
import { ContentGenerationModal } from '@/components/features/articles/ContentGenerationModal';
import { ProductionSectionTabs } from '@/components/features/articles/ProductionSectionTabs';
import { QuickWriteBar } from '@/components/features/dashboard/QuickWriteBar';
import { PageHeader } from '@/components/shared/PageHeader';
import { Button } from '@/components/ui/button';
import { useArticles } from '@/hooks/useArticles';
import { Search, Filter, Loader2, Sparkles, Plus } from 'lucide-react';
import Link from 'next/link';

function ArticlesPageContent() {
  const searchParams = useSearchParams();
  const campaignId = Number(searchParams.get('campaign_id'));
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [isGenerateModalOpen, setIsGenerateModalOpen] = useState(false);

  const { data, isLoading, refetch } = useArticles({
    page,
    status,
    search: debouncedSearch,
    campaign_id: Number.isFinite(campaignId) && campaignId > 0 ? campaignId : undefined,
  });

  return (
    <div className="space-y-5 animate-in fade-in duration-300">
      <ProductionSectionTabs />
      <PageHeader
        title="Kho Bài Viết AI"
        description="Theo dõi tiến độ, chi phí và chất lượng SEO đa ngành"
        actions={
          <>
            <Button
              type="button"
              onClick={() => setIsGenerateModalOpen(true)}
              className="gap-1.5"
            >
              <Plus className="w-4 h-4" />
              Tạo Bài Viết Chuyên Sâu
            </Button>
            <Button asChild variant="outline" className="gap-1.5">
              <Link href="/keywords">
                <Sparkles className="w-4 h-4 text-[#2583E9]" />
                Từ Keywords
              </Link>
            </Button>
          </>
        }
      />

      <ContentGenerationModal
        open={isGenerateModalOpen}
        onOpenChange={setIsGenerateModalOpen}
        onSuccess={() => refetch()}
      />

      <QuickWriteBar compact onSuccess={() => refetch()} />

      <div className="bg-white p-3 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col sm:flex-row gap-3 items-center">
        <div className="relative flex-1 w-full">
          <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-[#98A2B3]" />
          <input
            type="text"
            placeholder="Tìm theo từ khoá hoặc tiêu đề..."
            className="w-full h-9.5 pl-10 pr-4 bg-white border border-[#E8EDF3] hover:border-[#D0D9E4] focus:border-[#2583E9] rounded-[9px] text-sm text-[#172B4D] placeholder:text-[#98A2B3] focus:ring-[3px] focus:ring-[#2583E9]/15 outline-none transition-all"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter') setDebouncedSearch(search);
            }}
          />
        </div>

        <div className="flex items-center gap-2 w-full sm:w-auto relative">
          <div className="absolute left-3.5 pointer-events-none">
            <Filter className="w-4 h-4 text-[#98A2B3]" />
          </div>
          <select
            className="w-full sm:w-52 h-9.5 pl-9 pr-4 bg-white border border-[#E8EDF3] hover:border-[#D0D9E4] focus:border-[#2583E9] rounded-[9px] focus:ring-[3px] focus:ring-[#2583E9]/15 outline-none transition-all text-sm font-medium text-[#172B4D] cursor-pointer appearance-none"
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
          >
            <option value="">Tất cả trạng thái</option>
            <option value="draft">Bản nháp</option>
            <option value="review">Chờ duyệt</option>
            <option value="approved">Đã duyệt</option>
            <option value="publishing">Đang đăng</option>
            <option value="published">Đã đăng</option>
            <option value="failed">Thất bại</option>
          </select>
        </div>
      </div>

      <ArticleTable articles={data?.data || []} isLoading={isLoading} />

      {data?.meta && data.meta.last_page > 1 && (
        <div className="flex items-center justify-between bg-white px-5 py-3.5 border border-[#E8EDF3] rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="text-xs font-medium text-[#667085]">
            Trang <span className="text-[#172B4D] bg-[#F1F5F9] px-2 py-0.5 rounded-[6px] font-semibold">{data.meta.current_page}</span> / {data.meta.last_page}
          </div>
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setPage((p) => Math.max(1, p - 1))}
              disabled={page === 1}
            >
              Trước
            </Button>
            <Button
              variant="outline"
              size="sm"
              onClick={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
              disabled={page === data.meta.last_page}
            >
              Sau
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}

export default function ArticlesPage() {
  return (
    <Suspense
      fallback={
        <div className="flex h-64 items-center justify-center">
          <Loader2 className="h-7 w-7 animate-spin text-[#2583E9]" />
        </div>
      }
    >
      <ArticlesPageContent />
    </Suspense>
  );
}
