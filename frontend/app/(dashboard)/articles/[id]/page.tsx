"use client";

import { useParams } from 'next/navigation';
import Link from 'next/link';
import { ArrowLeft, Edit, ExternalLink, Loader2, Send } from 'lucide-react';
import { Button } from '@/components/ui/button';
import ArticlePreview from '@/components/features/articles/ArticlePreview';
import { useArticle, useArticleActions } from '@/hooks/useArticles';
import { toast } from 'sonner';

export default function ArticleDetailPage() {
  const { id } = useParams();
  const articleId = Number(id);
  const { data: articleResponse, isLoading, error } = useArticle(articleId);
  const { autoFixArticle, publishArticle } = useArticleActions();
  const article = articleResponse?.data;

  if (isLoading) {
    return (
      <div className="flex h-[60vh] items-center justify-center">
        <Loader2 className="h-8 w-8 animate-spin text-[#2583E9]" />
      </div>
    );
  }

  if (error || !article) {
    return (
      <div className="flex h-[60vh] flex-col items-center justify-center gap-4">
        <div className="text-lg font-semibold text-[#E35D5B]">Không tải được bài viết</div>
        <Link href="/articles">
          <Button variant="outline">Quay lại danh sách</Button>
        </Link>
      </div>
    );
  }

  const canPublish = ['review', 'approved'].includes(article.status) && !!article.wordpress_site;

  const handlePublish = async () => {
    if (!window.confirm('Duyệt bài và gửi lên WordPress site đã kết nối?')) {
      return;
    }

    try {
      await publishArticle.mutateAsync(article.id);
      toast.success('Đã đưa bài vào queue đăng WordPress.');
    } catch (err) {
      toast.error(err instanceof Error ? err.message : 'Không thể gửi bài lên WordPress.');
    }
  };

  return (
    <div className="mx-auto max-w-5xl space-y-6">
      <div className="flex flex-col gap-4 rounded-[14px] border border-[#E8EDF3] bg-white px-5 py-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-3">
          <Link href="/articles">
            <Button variant="ghost" size="icon-sm" className="rounded-[9px] text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]">
              <ArrowLeft className="h-4 w-4" />
            </Button>
          </Link>
          <div>
            <h1 className="text-xl font-semibold tracking-tight text-[#172B4D]">Xem bài viết</h1>
            <p className="text-xs text-[#667085]">Bản xem trước nội dung & thông số Onpage</p>
          </div>
        </div>

        <div className="flex flex-wrap gap-2">
          <Button
            className="rounded-[9px] bg-[#16A36A] text-white hover:bg-[#138A59]"
            disabled={!canPublish || publishArticle.isPending}
            onClick={handlePublish}
            title={article.wordpress_site ? 'Gửi bài lên WordPress' : 'Bài viết chưa gắn WordPress site'}
          >
            {publishArticle.isPending ? <Loader2 className="mr-1.5 h-4 w-4 animate-spin" /> : <Send className="mr-1.5 h-4 w-4" />}
            Gửi WordPress
          </Button>
          {article.review_token && (
            <Link href={`/review/${article.review_token}`} target="_blank">
              <Button variant="outline" className="rounded-[9px]">
                <ExternalLink className="mr-1.5 h-4 w-4" />
                Link duyệt public
              </Button>
            </Link>
          )}
          <Link href={`/articles/${article.id}/edit`}>
            <Button className="rounded-[9px]">
              <Edit className="mr-1.5 h-4 w-4" />
              Sửa bài
            </Button>
          </Link>
          <Button
            variant="outline"
            className="rounded-[9px]"
            onClick={() => autoFixArticle.mutate(article.id)}
            disabled={autoFixArticle.isPending}
          >
            Auto-fix SEO
          </Button>
        </div>
      </div>

      <ArticlePreview article={article} />
    </div>
  );
}
