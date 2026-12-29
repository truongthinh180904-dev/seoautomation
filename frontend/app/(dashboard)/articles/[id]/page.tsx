"use client";

import { useState, useEffect } from 'react';
import { useParams } from 'next/navigation';
import Link from 'next/link';
import {
  ArrowLeft,
  Edit,
  Eye,
  ExternalLink,
  Loader2,
  Send,
  Sparkles,
  BarChart3,
  FileText,
  Clock,
  SlidersHorizontal,
  PanelRightClose,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import ArticlePreview from '@/components/features/articles/ArticlePreview';
import { ArticleFactSourcesPanel } from '@/components/features/articles/ArticleFactSourcesPanel';
import ArticleEditor from '@/components/features/articles/ArticleEditor';
import SEOScorePanel from '@/components/features/articles/ArticleEditor/SEOScorePanel';
import ArticleImportSettings from '@/components/features/articles/ArticleImportSettings';
import ArticleTimeline from '@/components/features/articles/ArticleTimeline';
import { useArticle, useArticleActions } from '@/hooks/useArticles';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';

export default function ArticleDetailPage() {
  const { id } = useParams();
  const articleId = Number(id);
  const { data: articleResponse, isLoading, error } = useArticle(articleId);
  const { updateArticle, autoFixArticle, approveArticle, selectTitleAndResume, publishArticle } = useArticleActions();
  const article = articleResponse?.data;

  const [mode, setMode] = useState<'preview' | 'edit'>('preview');
  const [isRightSidebarOpen, setIsRightSidebarOpen] = useState(true);
  const [activeRightTab, setActiveRightTab] = useState<'seo' | 'settings' | 'timeline'>('seo');
  const [reviewerNameInput, setReviewerNameInput] = useState<string>('');
  const [customTitleInput, setCustomTitleInput] = useState<string>('');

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

  const canPublish = ['review', 'approved', 'draft'].includes(article.status) && !!article.wordpress_site;

  const handleSave = async (updatedData: { title: string; content: string; metaDescription: string }) => {
    try {
      await updateArticle.mutateAsync({
        id: article.id,
        data: {
          title: updatedData.title,
          content: updatedData.content,
          seo_description: updatedData.metaDescription,
        },
      });
      toast.success('Đã lưu thay đổi bài viết!');
    } catch {
      toast.error('Không thể lưu bài viết.');
    }
  };

  const handleStatusChange = async (newStatus: Article['status']) => {
    try {
      await updateArticle.mutateAsync({
        id: article.id,
        data: { status: newStatus },
      });
      toast.success(`Đã cập nhật trạng thái: ${newStatus}`);
    } catch {
      toast.error('Lỗi cập nhật trạng thái.');
    }
  };

  const handleSettingsSave = async (payload: ArticleUpdatePayload) => {
    try {
      await updateArticle.mutateAsync({
        id: article.id,
        data: payload,
      });
      toast.success('Đã lưu cài đặt bài viết!');
    } catch {
      toast.error('Không thể lưu cài đặt bài viết.');
    }
  };

  const handleApproveOnly = async () => {
    try {
      await approveArticle.mutateAsync({
        id: article.id,
        reviewer_name: reviewerNameInput.trim() || undefined,
      });
      toast.success('Đã phê duyệt bài viết thành công!');
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        (err instanceof Error ? err.message : 'Không thể phê duyệt bài viết.');
      toast.error(msg);
    }
  };

  const handleSelectTitleAndResume = async (chosenTitle: string) => {
    const clean = chosenTitle.trim();
    if (clean.length < 10) {
      toast.error('Tiêu đề mới cần tối thiểu 10 ký tự.');
      return;
    }
    try {
      await selectTitleAndResume.mutateAsync({
        id: article.id,
        selected_title: clean,
      });
      toast.success('Đã chọn tiêu đề mới — AI đang tiếp tục lập dàn ý và viết bài!');
      setCustomTitleInput('');
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        (err instanceof Error ? err.message : 'Không thể chọn tiêu đề mới.');
      toast.error(msg);
    }
  };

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

  const handleAutoFix = async () => {
    try {
      await autoFixArticle.mutateAsync(article.id);
      toast.success('Đã tự động tối ưu SEO & cấu trúc bài viết!');
    } catch {
      toast.error('Không thể chạy Auto-fix SEO.');
    }
  };

  const timelineEvents: Array<{ id: string; status: string; user: string; timestamp: string; note?: string }> = [];
  if (article.created_at) {
    timelineEvents.push({
      id: 'init',
      status: 'draft',
      user: 'Khởi tạo từ khóa',
      timestamp: new Date(article.created_at).toLocaleString('vi-VN'),
      note: `Từ khóa: ${article.keyword?.keyword || article.focus_keyword || 'N/A'}`,
    });
  }
  if (article.published_at || article.status === 'published') {
    timelineEvents.push({
      id: 'published',
      status: 'published',
      user: `Xuất bản (${article.wordpress_site?.name || 'Web'})`,
      timestamp: article.published_at ? new Date(article.published_at).toLocaleString('vi-VN') : 'Đã xuất bản',
      note: article.wordpress_post_url || article.wordpress_url || 'Đã đẩy lên CMS',
    });
  }

  return (
    <div className="mx-auto max-w-[1560px] space-y-5 pb-12">
      {/* Unified Header */}
      <div className="flex flex-col gap-3 rounded-[14px] border border-[#E8EDF3] bg-white px-5 py-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] lg:flex-row lg:items-center lg:justify-between">
        <div className="flex items-center gap-3 min-w-0">
          <Link href="/articles">
            <Button variant="ghost" size="icon-sm" className="rounded-[9px] text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]">
              <ArrowLeft className="h-4 w-4" />
            </Button>
          </Link>
          <div className="min-w-0">
            <div className="flex items-center gap-2">
              <h1 className="text-lg font-semibold tracking-tight text-[#172B4D] truncate">
                {article.title || `Bài viết #${article.id}`}
              </h1>
              <span className="rounded-full bg-[#F8FAFC] px-2 py-0.5 text-[11px] font-medium text-[#667085] border border-[#E8EDF3] shrink-0">
                #{article.id}
              </span>
            </div>
            <p className="text-xs text-[#667085]">
              Xem trước, chỉnh sửa, kiểm duyệt QA &amp; xuất bản trong cùng 1 màn hình
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {/* Preview / Edit Switcher */}
          <div className="inline-flex items-center rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] p-0.5">
            <button
              type="button"
              onClick={() => setMode('preview')}
              className={cn(
                'inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer',
                mode === 'preview'
                  ? 'bg-white text-[#2583E9] shadow-[0_1px_2px_rgba(16,24,40,0.06)] font-semibold'
                  : 'text-[#667085] hover:text-[#172B4D]'
              )}
            >
              <Eye className="h-3.5 w-3.5" />
              Xem trước
            </button>
            <button
              type="button"
              onClick={() => setMode('edit')}
              className={cn(
                'inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer',
                mode === 'edit'
                  ? 'bg-white text-[#2583E9] shadow-[0_1px_2px_rgba(16,24,40,0.06)] font-semibold'
                  : 'text-[#667085] hover:text-[#172B4D]'
              )}
            >
              <Edit className="h-3.5 w-3.5" />
              Chỉnh sửa &amp; SEO
            </button>
          </div>

          {mode === 'edit' && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setIsRightSidebarOpen((v) => !v)}
              className="h-9 rounded-[9px] text-xs gap-1.5"
            >
              {isRightSidebarOpen ? (
                <>
                  <PanelRightClose className="h-3.5 w-3.5" />
                  Ẩn bảng SEO
                </>
              ) : (
                <>
                  <SlidersHorizontal className="h-3.5 w-3.5 text-[#2583E9]" />
                  Bảng SEO
                </>
              )}
            </Button>
          )}

          <Button
            variant="outline"
            size="sm"
            className="h-9 rounded-[9px] text-xs gap-1.5"
            onClick={handleAutoFix}
            disabled={autoFixArticle.isPending}
          >
            {autoFixArticle.isPending ? (
              <Loader2 className="h-3.5 w-3.5 animate-spin text-[#2583E9]" />
            ) : (
              <Sparkles className="h-3.5 w-3.5 text-[#2583E9]" />
            )}
            Auto-fix SEO
          </Button>

          {article.review_token && (
            <Link href={`/review/${article.review_token}`} target="_blank">
              <Button variant="outline" size="sm" className="h-9 rounded-[9px] text-xs gap-1.5">
                <ExternalLink className="h-3.5 w-3.5" />
                Link duyệt
              </Button>
            </Link>
          )}

          <Button
            size="sm"
            className="h-9 rounded-[9px] bg-[#16A36A] text-white hover:bg-[#138A59] text-xs gap-1.5"
            disabled={!canPublish || publishArticle.isPending}
            onClick={handlePublish}
            title={article.wordpress_site ? 'Duyệt & gửi bài lên WordPress' : 'Bài viết chưa gắn kênh xuất bản'}
          >
            {publishArticle.isPending ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Send className="h-3.5 w-3.5" />}
            Gửi WordPress
          </Button>
        </div>
      </div>

      {/* Industry Risk & Per-Article Approval Bar */}
      <div className="flex flex-col gap-3 rounded-[14px] border border-[#E8EDF3] bg-white px-5 py-3.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] lg:flex-row lg:items-center lg:justify-between">
        <div className="space-y-1 text-xs">
          <div className="flex flex-wrap items-center gap-2">
            <span className="font-semibold text-[#172B4D]">Phê duyệt bài viết:</span>
            {article.risk_policy?.risk_level && (
              <span
                className={cn(
                  'rounded-full px-2.5 py-0.5 text-[11px] font-semibold border',
                  article.risk_policy.risk_level === 'high'
                    ? 'bg-red-50 text-red-700 border-red-200'
                    : article.risk_policy.risk_level === 'medium'
                    ? 'bg-amber-50 text-amber-700 border-amber-200'
                    : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                )}
              >
                Rủi ro {article.risk_policy.risk_level.toUpperCase()} ({article.risk_policy.industry_key})
              </span>
            )}
            {article.risk_policy && article.risk_policy.allow_auto_publish === false && (
              <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                Cấm tự đăng
              </span>
            )}
            {article.has_valid_approval ? (
              <span className="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 border border-emerald-200">
                Đã duyệt hợp lệ
              </span>
            ) : (
              <span className="rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700 border border-amber-200">
                Chưa duyệt / Cần duyệt lại
              </span>
            )}
          </div>
          <p className="text-[#667085]">
            {article.has_valid_approval
              ? `Người duyệt: ${article.medical_reviewer_name || article.reviewer?.name || `User #${article.reviewed_by}`} · Lúc: ${new Date(article.medical_approved_at || article.approved_at).toLocaleString('vi-VN')}`
              : 'Mọi chỉnh sửa nội dung sau khi duyệt sẽ tự động yêu cầu phê duyệt lại trước khi xuất bản.'}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {article.risk_policy?.requires_specialist_reviewer && !article.has_valid_approval && (
            <input
              type="text"
              placeholder="Tên chuyên gia/bác sĩ duyệt..."
              value={reviewerNameInput}
              onChange={(e) => setReviewerNameInput(e.target.value)}
              className="h-9 rounded-[9px] border border-[#E8EDF3] px-3 text-xs text-[#172B4D] focus:border-[#2583E9] focus:outline-none"
            />
          )}
          <Button
            type="button"
            variant="outline"
            size="sm"
            className="h-9 rounded-[9px] text-xs font-semibold border-[#2583E9] text-[#2583E9] hover:bg-[#EFF6FF]"
            disabled={approveArticle.isPending || article.status === 'published' || !article.content?.trim()}
            title={!article.content?.trim() ? 'Bài viết chưa có nội dung, không thể phê duyệt' : undefined}
            onClick={handleApproveOnly}
          >
            {approveArticle.isPending ? <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" /> : null}
            {article.has_valid_approval ? 'Duyệt lại bài viết' : 'Phê duyệt bài viết'}
          </Button>
        </div>
      </div>

      {/* Awaiting Title Selection Banner (when Top/Listicle lacks verified_entities) */}
      {article.awaiting_title_selection && (
        <div className="rounded-[14px] border border-amber-300 bg-amber-50/80 p-5 space-y-3 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="space-y-1">
            <h3 className="text-sm font-bold text-amber-950">
              Thiếu nguồn kiểm chứng cho bài dạng &ldquo;Top&rdquo; — Chọn tiêu đề mới để AI viết tiếp
            </h3>
            <p className="text-xs text-amber-900">
              Hệ thống không tự bịa danh sách đơn vị khi chưa có nguồn xác minh độc lập (verified_entities). Chọn một tiêu đề gợi ý bên dưới hoặc nhập tiêu đề mới để tiếp tục lập dàn ý và viết bài ngay:
            </p>
          </div>

          {Array.isArray(article.suggested_title_alternatives) && article.suggested_title_alternatives.length > 0 && (
            <div className="space-y-2">
              {article.suggested_title_alternatives.map((altTitle: string, idx: number) => (
                <div
                  key={idx}
                  className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between rounded-xl border border-amber-200 bg-white px-3.5 py-2.5 text-xs"
                >
                  <span className="font-medium text-[#172B4D]">{altTitle}</span>
                  <Button
                    type="button"
                    size="sm"
                    disabled={selectTitleAndResume.isPending}
                    onClick={() => handleSelectTitleAndResume(altTitle)}
                    className="shrink-0 h-8 rounded-lg bg-[#2583E9] hover:bg-[#1D70CC] text-white text-xs"
                  >
                    {selectTitleAndResume.isPending ? <Loader2 className="h-3.5 w-3.5 animate-spin mr-1" /> : null}
                    Chọn &amp; Viết tiếp
                  </Button>
                </div>
              ))}
            </div>
          )}

          <div className="flex flex-col gap-2 sm:flex-row sm:items-center pt-1">
            <input
              type="text"
              placeholder="Hoặc tự nhập tiêu đề mới (tối thiểu 10 ký tự)..."
              value={customTitleInput}
              onChange={(e) => setCustomTitleInput(e.target.value)}
              className="flex-1 h-9 rounded-lg border border-amber-300 bg-white px-3 text-xs text-[#172B4D] focus:border-[#2583E9] focus:outline-none"
            />
            <Button
              type="button"
              size="sm"
              variant="outline"
              disabled={selectTitleAndResume.isPending || customTitleInput.trim().length < 10}
              onClick={() => handleSelectTitleAndResume(customTitleInput)}
              className="h-9 rounded-lg border-amber-400 bg-white text-amber-950 hover:bg-amber-100 text-xs font-semibold"
            >
              Dùng tiêu đề này &amp; Viết tiếp
            </Button>
          </div>
        </div>
      )}

      {/* Verified Fact Sources & Missing Data Notices */}
      <ArticleFactSourcesPanel
        facts={article.facts || []}
        missingDataNotices={article.missing_data_notices || []}
        factGroundingCheck={article.fact_grounding_check || null}
      />

      {/* Unified Body */}
      {mode === 'preview' ? (
        <ArticlePreview article={article} />
      ) : (
        <div className="flex flex-col xl:flex-row gap-6 items-start">
          <div className={cn('w-full transition-all', isRightSidebarOpen ? 'xl:w-[calc(100%-380px)]' : 'w-full')}>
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

          {isRightSidebarOpen && (
            <div className="w-full xl:w-[360px] shrink-0 space-y-4 sticky top-20">
              <div className="flex items-center p-1 bg-[#F8FAFC] rounded-[11px] border border-[#E8EDF3]">
                <button
                  type="button"
                  onClick={() => setActiveRightTab('seo')}
                  className={cn(
                    'flex-1 py-1.5 text-xs font-semibold rounded-[8px] transition-all flex items-center justify-center gap-1.5 cursor-pointer',
                    activeRightTab === 'seo'
                      ? 'bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.05)]'
                      : 'text-[#667085] hover:text-[#172B4D]'
                  )}
                >
                  <BarChart3 className="w-3.5 h-3.5 text-[#16A36A]" />
                  SEO Score
                </button>
                <button
                  type="button"
                  onClick={() => setActiveRightTab('settings')}
                  className={cn(
                    'flex-1 py-1.5 text-xs font-semibold rounded-[8px] transition-all flex items-center justify-center gap-1.5 cursor-pointer',
                    activeRightTab === 'settings'
                      ? 'bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.05)]'
                      : 'text-[#667085] hover:text-[#172B4D]'
                  )}
                >
                  <FileText className="w-3.5 h-3.5 text-[#2583E9]" />
                  Cài đặt
                </button>
                <button
                  type="button"
                  onClick={() => setActiveRightTab('timeline')}
                  className={cn(
                    'flex-1 py-1.5 text-xs font-semibold rounded-[8px] transition-all flex items-center justify-center gap-1.5 cursor-pointer',
                    activeRightTab === 'timeline'
                      ? 'bg-white text-[#172B4D] shadow-[0_1px_2px_rgba(16,24,40,0.05)]'
                      : 'text-[#667085] hover:text-[#172B4D]'
                  )}
                >
                  <Clock className="w-3.5 h-3.5 text-[#3895E8]" />
                  Lịch sử
                </button>
              </div>

              {activeRightTab === 'seo' && (
                <SEOScorePanel
                  content={editorValues.content || article.content || ''}
                  title={editorValues.title || article.title || ''}
                  metaDescription={editorValues.metaDescription || article.seo_description || ''}
                  keyword={article.keyword?.keyword || article.focus_keyword || ''}
                />
              )}

              {activeRightTab === 'settings' && (
                <ArticleImportSettings
                  article={article}
                  onSave={handleSettingsSave}
                  onStatusChange={handleStatusChange}
                  isSaving={updateArticle.isPending}
                />
              )}

              {activeRightTab === 'timeline' && <ArticleTimeline events={timelineEvents} />}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
