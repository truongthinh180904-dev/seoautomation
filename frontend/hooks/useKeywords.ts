import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import apiClient, { postForm } from '@/lib/api/client';

export interface KeywordFilterOptions {
  page?: number;
  per_page?: number;
  search?: string;
  campaign_id?: number;
  topic_cluster_id?: number;
  search_intent?: string;
  status?: string;
}

export function useKeywords(
  filterOrPage: KeywordFilterOptions | number = 1,
  legacySearch = '',
  legacyCampaignId?: number
) {
  const params: KeywordFilterOptions =
    typeof filterOrPage === 'number'
      ? { page: filterOrPage, search: legacySearch, campaign_id: legacyCampaignId }
      : filterOrPage;

  return useQuery({
    queryKey: ['keywords', params],
    queryFn: async () => {
      const { data } = await apiClient.get('/keywords', { params });
      return data;
    },
    refetchInterval: 10000,
  });
}

export function useKeywordStats() {
  return useQuery({
    queryKey: ['keywords', 'stats'],
    queryFn: async () => {
      const { data } = await apiClient.get<{
        success: boolean;
        data: {
          total: number;
          in_campaigns: number;
          in_clusters: number;
          scheduled: number;
          completed: number;
          processing: number;
          avg_volume: number;
        };
      }>('/keywords/stats');
      return data.data;
    },
    refetchInterval: 15000,
  });
}

export function useKeyword(id: number) {
  return useQuery({
    queryKey: ['keyword', id],
    queryFn: async () => {
      const { data } = await apiClient.get(`/keywords/${id}`);
      return data as { data: Keyword };
    },
    enabled: !!id,
  });
}

export function useKeywordImport() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ file, campaignId }: { file: File; campaignId?: number }) => {
      const formData = new FormData();
      formData.append('file', file);
      if (campaignId) {
        formData.append('campaign_id', String(campaignId));
      }

      return postForm<KeywordImportResult>('/keywords/import', formData);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['keywords'] });
    },
  });
}

export function useKeywordImportPreview() {
  return useMutation({
    mutationFn: async ({ file, campaignId }: { file: File; campaignId?: number }) => {
      const formData = new FormData();
      formData.append('file', file);
      if (campaignId) {
        formData.append('campaign_id', String(campaignId));
      }

      return postForm<KeywordImportPreviewResult>('/keywords/import/preview', formData);
    },
  });
}

export function useKeywordActions() {
  const queryClient = useQueryClient();

  const createKeyword = useMutation({
    mutationFn: async (data: { keyword: string; campaign_id?: number; search_volume?: number }) => {
      const response = await apiClient.post('/keywords', data);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['keywords'] });
    },
  });

  const bulkDelete = useMutation({
    mutationFn: async (ids: number[]) => {
      await apiClient.post('/keywords/bulk-destroy', { ids });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['keywords'] });
    }
  });

  const bulkAssign = useMutation({
    mutationFn: async (payload: {
      ids: number[];
      campaign_id?: number | null;
      topic_cluster_id?: number | null;
      status?: string;
      scheduled_at?: string | null;
      distribute_schedule?: boolean;
      articles_per_day?: number;
      start_date?: string;
    }) => {
      const response = await apiClient.post('/keywords/bulk-assign', payload);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['keywords'] });
      queryClient.invalidateQueries({ queryKey: ['campaigns'] });
      queryClient.invalidateQueries({ queryKey: ['topic-clusters'] });
    },
  });

  const updateKeyword = useMutation({
    mutationFn: async ({ id, data }: { id: number; data: Partial<Keyword> }) => {
      await apiClient.put(`/keywords/${id}`, data);
    },
    onSuccess: (_, { id }) => {
      queryClient.invalidateQueries({ queryKey: ['keyword', id] });
      queryClient.invalidateQueries({ queryKey: ['keywords'] });
    }
  });

  return { createKeyword, bulkDelete, bulkAssign, updateKeyword };
}
