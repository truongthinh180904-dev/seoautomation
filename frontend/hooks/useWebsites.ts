import { useQuery } from '@tanstack/react-query';
import apiClient from '@/lib/api/client';

export interface WebsiteItem {
  id: number;
  name: string;
  domain: string;
  url?: string;
  niche?: string;
  default_language?: string;
  status?: string;
}

export function useWebsites() {
  return useQuery({
    queryKey: ['websites'],
    queryFn: async () => {
      const { data } = await apiClient.get<{ data: WebsiteItem[] }>('/websites');
      return Array.isArray(data) ? data : (data?.data || []);
    },
    staleTime: 60000,
  });
}
