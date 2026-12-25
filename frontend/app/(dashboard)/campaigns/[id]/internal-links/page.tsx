"use client";

import { useParams } from 'next/navigation';
import Link from 'next/link';
import { ArrowLeft, Link2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/shared/PageHeader';
import { useArticles } from '@/hooks/useArticles';

export default function CampaignInternalLinksPage() {
  const { id } = useParams();
  const campaignId = Number(id);
  const { data, isLoading } = useArticles({ page: 1, campaign_id: campaignId, per_page: 100 });
  const articles = data?.data ?? [];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Internal Link Map"
        description="Theo dõi internal links đã được gắn cho bài viết trong campaign."
        actions={
          <Link href={`/campaigns/${campaignId}`}>
            <Button variant="outline">
              <ArrowLeft className="h-4 w-4 mr-1.5" />
              Quay lại chiến dịch
            </Button>
          </Link>
        }
      />

      <div className="rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] overflow-hidden">
        {isLoading ? (
          <div className="p-8 text-sm font-medium text-[#667085]">Đang tải...</div>
        ) : articles.length === 0 ? (
          <div className="p-10 text-center">
            <Link2 className="mx-auto h-10 w-10 text-[#98A2B3]" />
            <h2 className="mt-4 text-base font-semibold text-[#172B4D]">Chưa có bài viết</h2>
          </div>
        ) : (
          <div className="divide-y divide-[#E8EDF3]">
            {articles.map((article: Article) => {
              const links = Array.isArray(article.internal_links) ? article.internal_links : [];
              return (
                <div key={article.id} className="p-5">
                  <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                      <h2 className="font-semibold text-[#172B4D]">{article.title}</h2>
                      <p className="mt-1 text-xs text-[#667085]">{links.length} internal links</p>
                    </div>
                    <Link href={`/articles/${article.id}`}>
                      <Button variant="outline" size="sm">Xem bài</Button>
                    </Link>
                  </div>
                  {links.length > 0 && (
                    <div className="mt-4 grid grid-cols-1 gap-2 md:grid-cols-2">
                      {links.slice(0, 8).map((link: unknown, index: number) => {
                        const item = link as { url?: string; anchor?: string; text?: string };
                        return (
                          <div key={index} className="rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 text-xs">
                            <div className="font-semibold text-[#172B4D]">{item.anchor || item.text || 'Internal link'}</div>
                            <div className="mt-1 break-all text-[#667085]">{item.url || JSON.stringify(item)}</div>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );
}
