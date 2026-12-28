"use client";

import React from 'react';
import ArticleStatusBadge from './ArticleStatusBadge';
import { Eye, Edit, RotateCcw, Trash2 } from 'lucide-react';
import { useArticleActions } from '@/hooks/useArticles';
import Link from 'next/link';

interface ArticleTableProps {
  articles: Article[];
  isLoading: boolean;
}

export default function ArticleTable({ articles, isLoading }: ArticleTableProps) {
  const { deleteArticle, retryArticle } = useArticleActions();
  
  if (isLoading) {
    return <div className="text-center py-12 text-[#667085] text-sm animate-pulse">Đang tải dữ liệu bài viết...</div>;
  }

  if (!articles?.length) {
    return <div className="text-center py-12 text-[#667085] text-sm bg-[#F8FAFC] rounded-[14px] border border-[#E8EDF3] border-dashed">Không tìm thấy bài viết nào phù hợp.</div>;
  }

  return (
    <div className="bg-white rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] border border-[#E8EDF3] overflow-hidden">
      <div className="overflow-x-auto">
        <table className="min-w-full divide-y divide-[#E8EDF3]">
          <thead className="bg-[#F8FAFC] sticky top-0">
            <tr>
              <th className="px-5 py-3.5 text-left text-[11px] font-semibold text-[#667085] uppercase tracking-wider">Tiêu đề</th>
              <th className="px-5 py-3.5 text-left text-[11px] font-semibold text-[#667085] uppercase tracking-wider">Từ khoá</th>
              <th className="px-5 py-3.5 text-left text-[11px] font-semibold text-[#667085] uppercase tracking-wider whitespace-nowrap">Trạng thái</th>
              <th className="px-5 py-3.5 text-left text-[11px] font-semibold text-[#667085] uppercase tracking-wider whitespace-nowrap">Điểm SEO</th>
              <th className="px-5 py-3.5 text-left text-[11px] font-semibold text-[#667085] uppercase tracking-wider whitespace-nowrap">Credit</th>
              <th className="px-5 py-3.5 text-right text-[11px] font-semibold text-[#667085] uppercase tracking-wider whitespace-nowrap">Thao tác</th>
            </tr>
          </thead>
          <tbody className="bg-white divide-y divide-[#E8EDF3]">
            {articles.map((article) => (
              <tr key={article.id} className="hover:bg-[#F8FAFC] transition-colors group">
                <td className="px-5 py-3.5">
                  <div className="text-sm font-semibold text-[#172B4D] line-clamp-1">{article.title || 'Đang tạo nội dung...'}</div>
                  <div className="text-xs text-[#667085] mt-1 flex items-center gap-2">
                    {article.word_count ? <span>{article.word_count} từ</span> : null}
                    {article.wordpress_site?.name && (
                      <span className="rounded-full bg-[#EAF3FF] text-[#2583E9] px-2 py-0.5 text-[11px] font-medium">
                        {article.wordpress_site.name}
                      </span>
                    )}
                  </div>
                </td>
                <td className="px-5 py-3.5 text-sm font-medium text-[#667085]">
                  {article.keyword?.keyword || 'N/A'}
                </td>
                <td className="px-5 py-3.5 whitespace-nowrap">
                  <ArticleStatusBadge status={article.status} />
                </td>
                <td className="px-5 py-3.5 whitespace-nowrap">
                  {article.seo_score ? (
                    <span className={`inline-flex items-center justify-center w-8 h-8 rounded-full font-semibold text-xs ${article.seo_score >= 80 ? 'bg-[#ECFDF5] text-[#16A36A]' : article.seo_score >= 60 ? 'bg-[#FEF6E7] text-[#E9A23B]' : 'bg-[#FEF2F2] text-[#E35D5B]'}`}>
                      {article.seo_score}
                    </span>
                  ) : (
                    <span className="text-[#98A2B3] font-medium">--</span>
                  )}
                </td>
                <td className="px-5 py-3.5 text-sm font-mono text-[#2583E9] font-semibold whitespace-nowrap">
                  {article.status === 'failed' ? '0 cr' : '20 cr'}
                </td>
                <td className="px-5 py-3.5 text-right text-sm font-medium whitespace-nowrap">
                  <div className="flex items-center justify-end gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                    <Link href={`/articles/${article.id}`} className="p-2 text-[#98A2B3] hover:text-[#2583E9] hover:bg-[#EAF3FF] rounded-[9px] transition-colors" title="Xem bài viết">
                      <Eye className="w-4 h-4" />
                    </Link>
                    <Link href={`/articles/${article.id}/edit`} className="p-2 text-[#98A2B3] hover:text-[#16A36A] hover:bg-[#ECFDF5] rounded-[9px] transition-colors" title="Chỉnh sửa">
                      <Edit className="w-4 h-4" />
                    </Link>
                    {article.status === 'failed' && (
                      <button 
                        onClick={() => {
                          if (confirm('Thử lại quá trình đăng bài?')) retryArticle.mutate(article.id);
                        }}
                        className="p-2 text-[#98A2B3] hover:text-[#E9A23B] hover:bg-[#FEF6E7] rounded-[9px] transition-colors cursor-pointer" 
                        title="Thử lại (Retry)"
                        disabled={retryArticle.isPending}
                      >
                        <RotateCcw className="w-4 h-4" />
                      </button>
                    )}
                    <button 
                      onClick={() => {
                        if (confirm('Bạn có chắc chắn muốn xóa bài viết này?')) deleteArticle.mutate(article.id);
                      }}
                      className="p-2 text-[#98A2B3] hover:text-[#E35D5B] hover:bg-[#FEF2F2] rounded-[9px] transition-colors cursor-pointer" 
                      title="Xóa bài viết"
                      disabled={deleteArticle.isPending}
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
