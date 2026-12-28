"use client";

import React, { useState, useEffect } from 'react';
import { useParams } from 'next/navigation';
import { useArticle, useArticleActions } from '@/hooks/useArticles';
import ArticleEditor from '@/components/features/articles/ArticleEditor';
import SEOScorePanel from '@/components/features/articles/ArticleEditor/SEOScorePanel';
import ArticleImportSettings from '@/components/features/articles/ArticleImportSettings';
import ArticleTimeline from '@/components/features/articles/ArticleTimeline';
import {
  ArrowLeft,
  Loader2,
  PanelRight,
  PanelRightClose,
  SlidersHorizontal,
  Sparkles,
  BarChart3,
  FileText,
  Clock,
  ExternalLink,
  Send,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import Link from 'next/link';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';

export default function ArticleEditPage() {
  const { id } = useParams();
  const { data: articleResponse, isLoading, error } = useArticle(Number(id));
  const { updateArticle, publishArticle, autoFixArticle } = useArticleActions();

  // MẶC ĐỊNH ĐÓNG TAB BÊN PHẢI (TRẠNG THÁI BÀI VIẾT & SEO) THEO YÊU CẦU NGƯỜI DÙNG
  const [isRightSidebarOpen, setIsRightSidebarOpen] = useState(false);
  const [activeRightTab, setActiveRightTab] = useState<'settings' | 'seo' | 'timeline'>('settings');

  const article = articleResponse?.data;

  // Track live typing values from Editor to sync with SEO Score panel
  const [editorValues, setEditorValues] = useState<{
    title: string;
    content: string;
    metaDescription: string;
  }>({
    title: '',
    content: '',
    metaDescription: '',
  });

  useEffect(() => {
    if (article) {
      setEditorValues({
        title: article.title || '',
        content: article.content || '',
        metaDescription: article.seo_description || '',
      });
    }
  }, [article]);

  const handleSave = async (updatedData: { title: string; content: string; metaDescription: string }) => {
    try {
      await updateArticle.mutateAsync({
        id: Number(id),
        data: {
          title: updatedData.title,
          content: updatedData.content,
          seo_description: updatedData.metaDescription,
        }
      });
      toast.success("Đã lưu bài viết thành công!");
    } catch {
      toast.error("Không thể lưu bài viết");
    }
  };

  const handleStatusChange = async (newStatus: Article['status']) => {
    try {
      await updateArticle.mutateAsync({
        id: Number(id),
        data: { status: newStatus }
      });
      toast.success(`Đã cập nhật trạng thái: ${newStatus}`);
    } catch {
      toast.error("Lỗi cập nhật trạng thái");
    }
  };

  const handleSettingsSave = async (payload: ArticleUpdatePayload) => {
    try {
      await updateArticle.mutateAsync({
        id: Number(id),
        data: payload,
      });
      toast.success("Đã lưu cài đặt bài viết thành công!");
    } catch {
      toast.error("Không thể lưu cài đặt bài viết");
    }
  };

  const handlePublish = async () => {
    if (!window.confirm('Duyệt bài và gửi lên WordPress site đã kết nối?')) {
      return;
    }

    try {
      await publishArticle.mutateAsync(Number(id));
      toast.success('Đã đưa bài vào queue đăng WordPress.');
    } catch (err) {
      toast.error(err instanceof Error ? err.message : 'Không thể gửi bài lên WordPress.');
    }
  };

  if (isLoading) {
    return (
      <div className="h-[60vh] flex items-center justify-center">
        <Loader2 className="w-8 h-8 text-[#2583E9] animate-spin" />
      </div>
    );
  }

  if (error || !article) {
    return (
      <div className="h-[60vh] flex flex-col items-center justify-center space-y-4">
        <div className="text-[#E35D5B] font-semibold text-lg">Không tìm thấy bài viết</div>
        <Button asChild variant="outline">
          <Link href="/articles">Quay lại danh sách</Link>
        </Button>
      </div>
    );
  }

  // Xây dựng Timeline sự kiện thực tế từ dữ liệu bài viết
  const timelineEvents: Array<{ id: string; status: string; user: string; timestamp: string; note?: string }> = [];

  if (article.created_at) {
    timelineEvents.push({
      id: 'init',
      status: 'draft',
      user: 'Khởi tạo từ khóa',
      timestamp: new Date(article.created_at).toLocaleString('vi-VN'),
      note: `Từ khóa: ${article.keyword?.keyword || 'N/A'}`
    });
  }

  if (article.pipeline_status?.steps) {
    const steps = article.pipeline_status.steps;
    if (steps.writing?.status === 'completed') {
      timelineEvents.push({
        id: 'writing',
        status: 'review',
        user: 'AI Writing Agent',
        timestamp: steps.writing.finished_at ? new Date(steps.writing.finished_at).toLocaleString('vi-VN') : 'Đã hoàn thành',
        note: `Độ dài: ${article.word_count || 0} từ`
      });
    }
    if (steps.seo_metadata?.status === 'completed') {
      timelineEvents.push({
        id: 'seo',
        status: 'review',
        user: 'SEO Optimization Agent',
        timestamp: steps.seo_metadata.finished_at ? new Date(steps.seo_metadata.finished_at).toLocaleString('vi-VN') : 'Đã tối ưu',
        note: `SEO Score: ${article.seo_score ?? 'N/A'}/100`
      });
    }
  }

  if (article.status === 'approved' || article.status === 'published') {
    timelineEvents.push({
      id: 'approved',
      status: 'approved',
      user: 'Quản trị viên',
      timestamp: article.updated_at ? new Date(article.updated_at).toLocaleString('vi-VN') : 'Đã duyệt',
      note: 'Bài viết đã được duyệt chất lượng.'
    });
  }

  if (article.published_at || article.status === 'published') {
    timelineEvents.push({
      id: 'published',
      status: 'published',
      user: `WordPress (${article.wordpress_site?.name || 'Site'})`,
      timestamp: article.published_at ? new Date(article.published_at).toLocaleString('vi-VN') : 'Đã xuất bản',
      note: (article.wordpress_post_url || article.wordpress_url) ? `URL: ${article.wordpress_post_url || article.wordpress_url}` : 'Đã đẩy lên WordPress'
    });
  }

  if (article.status === 'failed') {
    timelineEvents.push({
      id: 'failed',
      status: 'rejected',
      user: 'System Error Handler',
      timestamp: article.updated_at ? new Date(article.updated_at).toLocaleString('vi-VN') : 'Lỗi xử lý',
      note: article.review_notes || 'Tác vụ gặp sự cố trong pipeline.'
    });
  }

  return (
    <div className="space-y-6 max-w-[1600px] mx-auto pb-12">
      {/* Header Bar */}
      <div className="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 bg-white px-5 py-4 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-center gap-3 min-w-0">
          <Button asChild variant="ghost" size="icon-sm" className="rounded-[9px] hover:bg-[#F8FAFC] text-[#667085] hover:text-[#172B4D] shrink-0">
            <Link href="/articles">
              <ArrowLeft className="w-4 h-4" />
            </Link>
          </Button>
          <div className="min-w-0">
            <div className="flex items-center gap-2">
              <h1 className="text-lg md:text-xl font-semibold text-[#172B4D] tracking-tight">
                Chỉnh sửa bài viết
              </h1>
              <span className="rounded-full bg-[#F8FAFC] px-2.5 py-0.5 text-[11px] font-medium text-[#667085] border border-[#E8EDF3] shrink-0">
                ID #{article.id}
              </span>
            </div>
          </div>
        </div>

        {/* Action Buttons Toolbar: Beautiful, balanced, single-line aligned without awkward breaks */}
        <div className="flex items-center gap-2 shrink-0 self-end lg:self-center flex-wrap sm:flex-nowrap">
          {/* Nút Toggle mở/đóng tab Trạng thái & SEO Score */}
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => setIsRightSidebarOpen(!isRightSidebarOpen)}
            className={cn(
              "h-9 rounded-[9px] px-3 text-xs font-medium transition-all gap-1.5",
              isRightSidebarOpen
                ? "bg-[#2583E9] text-white hover:bg-[#1474D4] border-transparent"
                : "bg-white text-[#172B4D] hover:bg-[#F8FAFC] border-[#E8EDF3]"
            )}
          >
            {isRightSidebarOpen ? (
              <>
                <PanelRightClose className="w-3.5 h-3.5" />
                <span>Thu gọn SEO</span>
              </>
            ) : (
              <>
                <SlidersHorizontal className="w-3.5 h-3.5 text-[#2583E9]" />
                <span>Trạng thái & SEO</span>
                <span className="flex items-center gap-1 ml-0.5">
                  <span className="text-[10px] py-0.5 px-2 rounded-full bg-[#ECFDF5] text-[#16A36A] border border-[#16A36A]/20 font-semibold uppercase">
                    {article.status}
                  </span>
                  {article.seo_score ? (
                    <span className="text-[10px] py-0.5 px-2 rounded-full bg-[#EAF3FF] text-[#2583E9] border border-[#2583E9]/20 font-semibold">
                      SEO {article.seo_score}đ
                    </span>
                  ) : null}
                </span>
              </>
            )}
          </Button>

          {/* Auto-fix SEO */}
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={autoFixArticle.isPending}
            onClick={async () => {
              try {
                await autoFixArticle.mutateAsync(article.id);
                toast.success('Đã tự động tối ưu SEO cho bài viết!');
              } catch {
                toast.error('Không thể chạy Auto-fix SEO.');
              }
            }}
            className="h-9 rounded-[9px] border-[#E8EDF3] text-[#172B4D] hover:bg-[#EAF3FF] hover:text-[#2583E9] hover:border-[#2583E9]/30 text-xs font-medium gap-1.5"
          >
            {autoFixArticle.isPending ? (
              <Loader2 className="w-3.5 h-3.5 animate-spin text-[#2583E9]" />
            ) : (
              <Sparkles className="w-3.5 h-3.5 text-[#2583E9]" />
            )}
            <span>Auto-fix SEO</span>
          </Button>

          {/* Publish Button */}
          {article.status !== 'published' && (
            <Button
              size="sm"
              onClick={handlePublish}
              disabled={publishArticle.isPending}
              className="h-9 rounded-[9px] bg-[#16A36A] hover:bg-[#138A59] text-white font-medium text-xs gap-1.5 px-3.5"
            >
              {publishArticle.isPending ? (
                <Loader2 className="w-3.5 h-3.5 animate-spin" />
              ) : (
                <Send className="w-3.5 h-3.5" />
              )}
              <span>Duyệt & Đăng WordPress</span>
            </Button>
          )}
        </div>
      </div>

      {/* Main Workspace Layout with Smooth Toggle */}
      <div className="relative flex flex-col xl:flex-row gap-6 items-start w-full transition-all duration-300 ease-in-out">
        {/* Editor Area (Chiếm toàn bộ không gian thoáng đãng khi Tab Phải đóng) */}
        <div
          className={cn(
            "w-full transition-all duration-300 ease-in-out",
            isRightSidebarOpen ? "xl:w-[calc(100%-380px)]" : "w-full"
          )}
        >
          <ArticleEditor 
            initialTitle={article.title || ''}
            initialContent={article.content || ''}
            initialMetaDescription={article.seo_description || ''}
            keyword={article.keyword?.keyword || article.focus_keyword || ''}
            onSave={handleSave}
            isSaving={updateArticle.isPending}
            hideSeoPanel={true}
            onValuesChange={(vals) => setEditorValues(vals)}
          />
        </div>

        {/* Right Collapsible Panel (Mặc định đóng, mở ra trượt mượt mà) */}
        <div
          className={cn(
            "transition-all duration-300 ease-in-out shrink-0",
            isRightSidebarOpen
              ? "w-full xl:w-[360px] opacity-100 translate-x-0 visible"
              : "w-0 xl:w-0 opacity-0 translate-x-8 overflow-hidden pointer-events-none hidden xl:block"
          )}
        >
          {isRightSidebarOpen && (
            <div className="space-y-4 w-full xl:w-[360px] sticky top-20">
              {/* Tab Selector */}
              <div className="flex items-center p-1 bg-[#F8FAFC] rounded-[11px] border border-[#E8EDF3]">
                <button
                  type="button"
                  onClick={() => setActiveRightTab('settings')}
                  className={cn(
                    "flex-1 py-1.5 text-xs font-semibold rounded-[8px] transition-all flex items-center justify-center gap-1.5 cursor-pointer",
                    activeRightTab === 'settings'
                      ? "bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.05)]"
                      : "text-[#667085] hover:text-[#172B4D]"
                  )}
                >
                  <FileText className="w-3.5 h-3.5 text-[#2583E9]" />
                  <span>Trạng Thái</span>
                </button>
                <button
                  type="button"
                  onClick={() => setActiveRightTab('seo')}
                  className={cn(
                    "flex-1 py-1.5 text-xs font-semibold rounded-[8px] transition-all flex items-center justify-center gap-1.5 cursor-pointer",
                    activeRightTab === 'seo'
                      ? "bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.05)]"
                      : "text-[#667085] hover:text-[#172B4D]"
                  )}
                >
                  <BarChart3 className="w-3.5 h-3.5 text-[#16A36A]" />
                  <span>SEO Score</span>
                </button>
                <button
                  type="button"
                  onClick={() => setActiveRightTab('timeline')}
                  className={cn(
                    "flex-1 py-1.5 text-xs font-semibold rounded-[8px] transition-all flex items-center justify-center gap-1.5 cursor-pointer",
                    activeRightTab === 'timeline'
                      ? "bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.05)]"
                      : "text-[#667085] hover:text-[#172B4D]"
                  )}
                >
                  <Clock className="w-3.5 h-3.5 text-[#3895E8]" />
                  <span>Lịch Sử</span>
                </button>
              </div>

              {/* Tab 1: Cài đặt & Trạng thái bài viết */}
              {activeRightTab === 'settings' && (
                <div className="animate-in fade-in-50 duration-200 space-y-4">
                  <ArticleImportSettings 
                    article={article}
                    onSave={handleSettingsSave}
                    onStatusChange={handleStatusChange}
                    isSaving={updateArticle.isPending}
                  />
                </div>
              )}

              {/* Tab 2: Chấm điểm SEO On-Page cập nhật trực tiếp theo thời gian thực */}
              {activeRightTab === 'seo' && (
                <div className="animate-in fade-in-50 duration-200">
                  <SEOScorePanel 
                    content={editorValues.content || article.content || ''} 
                    title={editorValues.title || article.title || ''} 
                    metaDescription={editorValues.metaDescription || article.seo_description || ''} 
                    keyword={article.keyword?.keyword || article.focus_keyword || ''} 
                  />
                </div>
              )}

              {/* Tab 3: Timeline lịch sử xử lý */}
              {activeRightTab === 'timeline' && (
                <div className="animate-in fade-in-50 duration-200">
                  <ArticleTimeline events={timelineEvents} />
                </div>
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
