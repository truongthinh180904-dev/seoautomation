import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import apiClient from '@/lib/api/client';
import { toast } from 'sonner';

export interface ArticleFilter {
  page: number;
  status?: string;
  search?: string;
  campaign_id?: number;
  wp_site_id?: number;
  per_page?: number;
}

export function useArticles(filters: ArticleFilter) {
  return useQuery({
    queryKey: ['articles', filters],
    queryFn: async () => {
      const { data } = await apiClient.get('/articles', { params: filters });
      return data;
    },
  });
}

export function useArticle(id: number) {
  return useQuery({
    queryKey: ['article', id],
    queryFn: async () => {
      const { data } = await apiClient.get(`/articles/${id}`);
      return data;
    },
    enabled: !!id,
    refetchInterval: (query) => {
      const article = query.state.data?.data;
      const status = article?.status;
      const pipeline = article?.pipeline_status;
      const pipelineCurrent = pipeline?.current;
      const doneStatus = pipeline?.steps?.done?.status;

      if (status === 'processing' || status === 'publishing' || status === 'queued') {
        return 5000;
      }

      // Bài viết vừa khởi tạo giữ status='draft' trong suốt các bước AI pipeline (SERP -> Outline -> Writing -> SEO -> QA)
      // Tiếp tục poll cho đến khi bước 'done' hoàn tất để SEO Score và nội dung tự cập nhật thay vì kẹt ở N/A.
      if (
        status === 'draft' &&
        pipelineCurrent &&
        pipelineCurrent !== 'cancelled' &&
        pipelineCurrent !== 'awaiting_title_selection' &&
        doneStatus !== 'completed' &&
        doneStatus !== 'failed'
      ) {
        return 5000;
      }

      return false;
    },
  });
}

export function useArticleActions() {
  const queryClient = useQueryClient();

  const updateArticle = useMutation({
    mutationFn: async ({ id, data }: { id: number, data: ArticleUpdatePayload }) => {
      await apiClient.put(`/articles/${id}`, data);
    },
    onSuccess: (_, { id }) => {
      queryClient.invalidateQueries({ queryKey: ['article', id] });
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
  });

  const deleteArticle = useMutation({
    mutationFn: async (id: number) => {
      await apiClient.delete(`/articles/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
  });

  const retryArticle = useMutation({
    mutationFn: async (id: number) => {
      await apiClient.post(`/articles/${id}/retry`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
  });

  const autoFixArticle = useMutation({
    mutationFn: async (id: number) => {
      await apiClient.post(`/articles/${id}/auto-fix`);
    },
    onSuccess: (_, id) => {
      queryClient.invalidateQueries({ queryKey: ['article', id] });
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
  });

  const approveArticle = useMutation({
    mutationFn: async ({ id, reviewer_name, review_notes }: { id: number; reviewer_name?: string; review_notes?: string }) => {
      const { data } = await apiClient.post(`/articles/${id}/approve`, { reviewer_name, review_notes });
      return data;
    },
    onSuccess: (_, { id }) => {
      queryClient.invalidateQueries({ queryKey: ['article', id] });
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
  });

  const selectTitleAndResume = useMutation({
    mutationFn: async ({ id, selected_title }: { id: number; selected_title: string }) => {
      const { data } = await apiClient.post(`/articles/${id}/select-title`, { selected_title });
      return data;
    },
    onSuccess: (_, { id }) => {
      queryClient.invalidateQueries({ queryKey: ['article', id] });
      queryClient.invalidateQueries({ queryKey: ['articles'] });
    },
  });

  const publishArticle = useMutation({
    mutationFn: async (id: number) => {
      await apiClient.post(`/articles/${id}/approve-publish`);
    },
    onSuccess: (_, id) => {
      queryClient.invalidateQueries({ queryKey: ['article', id] });
      queryClient.invalidateQueries({ queryKey: ['articles'] });
      queryClient.invalidateQueries({ queryKey: ['queue-status'] });
    },
  });

  const generateImages = useMutation({
    mutationFn: async (id: number) => {
      await apiClient.post(`/articles/${id}/generate-images`);
    },
    onSuccess: (_, id) => {
      queryClient.invalidateQueries({ queryKey: ['article', id] });
      queryClient.invalidateQueries({ queryKey: ['media-assets'] });
      queryClient.invalidateQueries({ queryKey: ['queue-status'] });
    },
  });

  const generateArticle = useMutation({
    mutationFn: async (keywordId: number) => {
      const res = await apiClient.post('/articles/generate', { keyword_id: keywordId });
      return res.data;
    },
    onSuccess: () => {
      toast.success('Đã khởi tạo quy trình tạo bài viết AI thành công! Trạng thái đang được cập nhật.');
      queryClient.invalidateQueries({ queryKey: ['articles'] });
      queryClient.invalidateQueries({ queryKey: ['keywords'] });
    },
    onError: (err: any) => {
      const msg = err?.response?.data?.message || 'Không thể tạo bài viết cho từ khóa này.';
      toast.error(msg);
    },
  });

  return { updateArticle, deleteArticle, retryArticle, autoFixArticle, approveArticle, selectTitleAndResume, publishArticle, generateImages, generateArticle };
}
