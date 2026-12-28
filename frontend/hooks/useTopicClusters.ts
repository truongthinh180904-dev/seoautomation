import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '@/lib/api/client';

export interface TopicClusterKeyword {
  id: number;
  keyword: string;
  search_volume: number | null;
  difficulty: number | null;
  search_intent: string | null;
  status: string | null;
  scheduled_at?: string | null;
}

export interface TopicClusterItem {
  id: number;
  workspace_id: number;
  website_id: number;
  name: string;
  topic?: string;
  slug: string;
  description: string | null;
  target_audience: string | null;
  total_search_volume: number;
  avg_difficulty: number;
  status: 'planning' | 'in_progress' | 'completed';
  created_at: string;
  pillar_keyword_id: number | null;
  pillar_article_id: number | null;
  pillar_keyword?: TopicClusterKeyword | null;
  pillar_article?: {
    id: number;
    title: string;
    slug: string;
    status: string | null;
  } | null;
  keywords?: TopicClusterKeyword[];
  website?: {
    id: number;
    name: string;
    domain: string;
  };
}

export interface TopicClusterDetail {
  cluster: TopicClusterItem;
  metrics: {
    total_keywords: number;
    completed_keywords: number;
    progress_percent: number;
    total_search_volume: number;
    avg_difficulty: number;
  };
  pillar_keyword: TopicClusterKeyword | null;
  pillar_article: unknown;
  keywords: TopicClusterKeyword[];
}

export function useTopicClusters(filters: { website_id?: number | null; status?: string; search?: string } = {}) {
  return useQuery({
    queryKey: ['topic-clusters', filters],
    queryFn: async () => {
      const params: Record<string, unknown> = {};
      if (filters.website_id) params.website_id = filters.website_id;
      if (filters.status && filters.status !== 'all') params.status = filters.status;
      if (filters.search) params.search = filters.search;

      const { data } = await apiClient.get<{ success: boolean; data: TopicClusterItem[] }>('/topic-clusters', {
        params,
      });
      return data.data || [];
    },
    refetchInterval: 15000,
  });
}

export function useTopicCluster(id: number) {
  return useQuery({
    queryKey: ['topic-clusters', id],
    enabled: Number.isFinite(id) && id > 0,
    queryFn: async () => {
      const { data } = await apiClient.get<{ success: boolean; data: TopicClusterDetail }>(`/topic-clusters/${id}`);
      return data.data;
    },
  });
}

export function useTopicClusterActions() {
  const queryClient = useQueryClient();

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['topic-clusters'] });
    queryClient.invalidateQueries({ queryKey: ['keywords'] });
  };

  const createCluster = useMutation({
    mutationFn: async (payload: {
      website_id: number;
      name: string;
      slug?: string;
      description?: string;
      target_audience?: string;
      status?: string;
      pillar_keyword_id?: number;
      keyword_ids?: number[];
    }) => {
      const { data } = await apiClient.post<{ success: boolean; data: TopicClusterItem }>('/topic-clusters', payload);
      return data.data;
    },
    onSuccess: invalidate,
  });

  const updateCluster = useMutation({
    mutationFn: async ({ id, data }: { id: number; data: Partial<TopicClusterItem> }) => {
      const response = await apiClient.put(`/topic-clusters/${id}`, data);
      return response.data;
    },
    onSuccess: invalidate,
  });

  const deleteCluster = useMutation({
    mutationFn: async (id: number) => {
      await apiClient.delete(`/topic-clusters/${id}`);
    },
    onSuccess: invalidate,
  });

  const assignKeywords = useMutation({
    mutationFn: async ({ clusterId, keywordIds }: { clusterId: number; keywordIds: number[] }) => {
      const { data } = await apiClient.post(`/topic-clusters/${clusterId}/assign-keywords`, {
        keyword_ids: keywordIds,
      });
      return data;
    },
    onSuccess: invalidate,
  });

  const removeKeyword = useMutation({
    mutationFn: async ({ clusterId, keywordId }: { clusterId: number; keywordId: number }) => {
      const { data } = await apiClient.post(`/topic-clusters/${clusterId}/remove-keyword`, {
        keyword_id: keywordId,
      });
      return data;
    },
    onSuccess: invalidate,
  });

  const generateAiClusters = useMutation({
    mutationFn: async (payload: {
      website_id: number;
      seed_topic: string;
      niche?: string;
    }) => {
      const { data } = await apiClient.post<{
        success: boolean;
        data: {
          seed_topic: string;
          total_clusters: number;
          clusters: Array<{
            name: string;
            slug: string;
            description: string;
            target_audience: string;
            pillar_keyword: {
              keyword: string;
              search_volume: number;
              difficulty: number;
              search_intent: string;
            };
            supporting_keywords: Array<{
              keyword: string;
              search_volume: number;
              difficulty: number;
              search_intent: string;
            }>;
          }>;
        };
      }>('/topic-clusters/generate-ai', payload);
      return data.data;
    },
  });

  return {
    createCluster,
    updateCluster,
    deleteCluster,
    assignKeywords,
    removeKeyword,
    generateAiClusters,
  };
}
