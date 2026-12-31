import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '@/lib/api/client';

export interface ProductCatalogItem {
  name: string;
  description?: string | null;
  url?: string | null;
  price_range?: string | null;
  unit?: string | null;
}

export type MediaPoolType = 'brand' | 'stock' | 'ai';

export interface BrandMediaItem {
  pool?: MediaPoolType;
  local_path: string;
  public_url: string;
  source_url?: string | null;
  gallery_page_url?: string | null;
  alt: string;
  caption?: string | null;
  provider?: string | null;
  target_heading?: string | null;
  keyword?: string | null;
  mime_type?: string | null;
  size_bytes?: number | null;
  width?: number | null;
  height?: number | null;
  content_hash?: string | null;
  uploaded_at?: string | null;
}

export interface ThreePoolMediaResponse {
  brand: BrandMediaItem[];
  stock: BrandMediaItem[];
  ai: BrandMediaItem[];
  counts: {
    brand: number;
    stock: number;
    ai: number;
    total: number;
  };
}

export interface BusinessProfileInfo {
  company_name?: string;
  brand_name?: string;
  website_url?: string;
  primary_industry?: string;
  secondary_industry?: string;
  country_market?: string;
  service_area?: string;
  content_language?: string;
  business_model?: 'B2B' | 'B2C' | 'B2B2C' | 'Other' | string;
  company_intro?: string;
  company_history?: string;
  customer_locations?: string;
  problems_solved?: string;
  competitive_differentiation?: string;
  sales_policy?: string;
  warranty_policy?: string;
  contact_info?: string;
  address?: string;
  pricing_info?: string;
  brand_media_library?: BrandMediaItem[];
  stock_media_library?: BrandMediaItem[];
  ai_media_library?: BrandMediaItem[];
}

export interface VerifiedClaimItem {
  claim: string;
  evidence: string;
  verified_by: string;
  verified_at?: string;
}

export interface EeatCredentialsInfo {
  expert_team?: string[];
  verified_qualifications?: string[];
  operating_license?: string;
  verified_achievements?: string[];
  partners_certifications?: string[];
  reference_sources?: string[];
  content_reviewer?: string;
  content_reviewer_credentials?: string;
  verified_claims?: VerifiedClaimItem[];
}

export interface BrandOrientationInfo {
  writing_style?: string;
  brand_voice?: string;
  pronouns_addressing?: string;
  brand_positioning?: string;
  priority_cta?: string;
}

export interface IndustryProfileConfig {
  key: string;
  name: string;
  ymyl_level: 'high' | 'medium' | 'low';
  verification_requirement: 'strict' | 'high' | 'moderate' | 'standard';
  content_rules: string[];
  domain_terminology: string[];
  common_search_intents: string[];
  recommended_structures: Record<string, string[]>;
  sensitive_claims_to_control: string[];
  appropriate_ctas: string[];
  recommended_schemas: string[];
  required_disclaimer?: string | null;
}

export interface BrandKnowledgeBase {
  id: number;
  workspace_id: number;
  website_id: number;
  brand_name: string;
  tagline?: string | null;
  tone_of_voice: string;
  industry_key?: string;
  business_model?: string;
  target_personas?: string[] | null;
  unique_selling_points?: string[] | null;
  product_catalog?: ProductCatalogItem[] | null;
  taboo_words?: string[] | null;
  preferred_terms?: string[] | null;
  custom_rules?: string | null;
  business_profile?: BusinessProfileInfo | null;
  eeat_credentials?: EeatCredentialsInfo | null;
  brand_orientation?: BrandOrientationInfo | null;
  industry_profile?: IndustryProfileConfig | null;
  is_default: boolean;
  created_at: string;
  updated_at: string;
  website?: {
    id: number;
    name: string;
    domain: string;
    url?: string;
  };
}

export interface BrandKnowledgePayload {
  website_id: number;
  brand_name: string;
  tagline?: string;
  tone_of_voice?: string;
  industry_key?: string;
  business_model?: string;
  target_personas?: string[];
  unique_selling_points?: string[];
  product_catalog?: ProductCatalogItem[];
  taboo_words?: string[];
  preferred_terms?: string[];
  custom_rules?: string;
  business_profile?: BusinessProfileInfo;
  eeat_credentials?: EeatCredentialsInfo;
  brand_orientation?: BrandOrientationInfo;
  industry_profile?: Partial<IndustryProfileConfig>;
  is_default?: boolean;
}

export interface TabooValidationResult {
  clean: boolean;
  violations: Record<string, number>;
  taboo_count: number;
}

export interface InjectContextResult {
  context_text: string;
  injected_prompt: string;
}

export function useBrandKnowledgeList(websiteId?: number, filters?: { search?: string; tone_of_voice?: string }) {
  return useQuery({
    queryKey: ['brand-knowledge', websiteId, filters],
    queryFn: async (): Promise<BrandKnowledgeBase[]> => {
      const response = await apiClient.get<{ success: boolean; data: BrandKnowledgeBase[] }>('/brand-knowledge', {
        params: {
          website_id: websiteId,
          search: filters?.search,
          tone_of_voice: filters?.tone_of_voice,
        },
      });
      return response.data.data;
    },
  });
}

export function useIndustryProfiles() {
  return useQuery({
    queryKey: ['brand-knowledge-industries'],
    queryFn: async (): Promise<IndustryProfileConfig[]> => {
      const response = await apiClient.get<{ success: boolean; data: IndustryProfileConfig[] }>('/brand-knowledge/industries');
      return response.data.data;
    },
    staleTime: 5 * 60 * 1000,
  });
}

export function useDetectIndustry() {
  return useMutation({
    mutationFn: async (payload: Record<string, unknown>): Promise<{ industry_key: string; industry_profile: IndustryProfileConfig }> => {
      const response = await apiClient.post<{ success: boolean; data: { industry_key: string; industry_profile: IndustryProfileConfig } }>(
        '/brand-knowledge/detect-industry',
        payload
      );
      return response.data.data;
    },
  });
}

export function useBrandKnowledgeDetail(id?: number) {
  return useQuery({
    queryKey: ['brand-knowledge', id],
    queryFn: async (): Promise<BrandKnowledgeBase | null> => {
      if (!id) return null;
      const response = await apiClient.get<{ success: boolean; data: BrandKnowledgeBase }>(`/brand-knowledge/${id}`);
      return response.data.data;
    },
    enabled: Boolean(id),
  });
}

export function useBrandKnowledgeActions() {
  const queryClient = useQueryClient();

  const invalidateBrandKnowledge = () => {
    queryClient.invalidateQueries({ queryKey: ['brand-knowledge'] });
    queryClient.invalidateQueries({ queryKey: ['websites'] });
  };

  return {
    create: useMutation({
      mutationFn: async (payload: BrandKnowledgePayload): Promise<BrandKnowledgeBase> => {
        const response = await apiClient.post<{ success: boolean; data: BrandKnowledgeBase }>('/brand-knowledge', payload);
        return response.data.data;
      },
      onSuccess: invalidateBrandKnowledge,
    }),

    update: useMutation({
      mutationFn: async ({ id, payload }: { id: number; payload: Partial<BrandKnowledgePayload> }): Promise<BrandKnowledgeBase> => {
        const response = await apiClient.put<{ success: boolean; data: BrandKnowledgeBase }>(`/brand-knowledge/${id}`, payload);
        return response.data.data;
      },
      onSuccess: invalidateBrandKnowledge,
    }),

    remove: useMutation({
      mutationFn: async (id: number): Promise<void> => {
        await apiClient.delete(`/brand-knowledge/${id}`);
      },
      onSuccess: invalidateBrandKnowledge,
    }),

    setDefault: useMutation({
      mutationFn: async (id: number): Promise<BrandKnowledgeBase> => {
        const response = await apiClient.post<{ success: boolean; data: BrandKnowledgeBase }>(`/brand-knowledge/${id}/set-default`);
        return response.data.data;
      },
      onSuccess: invalidateBrandKnowledge,
    }),
  };
}

export function useInjectBrandContext() {
  return useMutation({
    mutationFn: async (params: { website_id: number; brand_knowledge_id?: number; prompt?: string }): Promise<InjectContextResult> => {
      const response = await apiClient.post<{ success: boolean; data: InjectContextResult }>('/brand-knowledge/inject-context', params);
      return response.data.data;
    },
  });
}

export function useValidateTabooWords() {
  return useMutation({
    mutationFn: async (params: { website_id: number; content: string; brand_knowledge_id?: number }): Promise<TabooValidationResult> => {
      const response = await apiClient.post<{ success: boolean; data: TabooValidationResult }>('/brand-knowledge/validate-taboo', params);
      return response.data.data;
    },
  });
}

export interface StyleBlueprint {
  style_name?: string;
  voice_and_tone?: string;
  pronoun_usage?: string;
  opening_hook_style?: string;
  paragraph_rhythm?: string;
  heading_style?: string;
  formatting_patterns?: string[];
  closing_cta_style?: string;
  do_rules?: string[];
  dont_rules?: string[];
  source_urls?: string[];
  extracted_at?: string;
}

export interface WebsiteScanPayload {
  website_url: string;
  brand_name?: string;
  main_products_services?: string;
  industry_hint?: string;
  content_goal?: string;
  target_audience?: string;
  save_profile?: boolean;
  website_id?: number;
}

export interface WebsiteScanResult {
  profile_draft: Record<string, unknown> & {
    brand_name?: string;
    tagline?: string;
    tone_of_voice?: string;
    industry_key?: string;
    unique_selling_points?: string[];
    product_catalog?: Array<string | ProductCatalogItem>;
    business_profile?: Record<string, unknown>;
    brand_orientation?: Record<string, unknown>;
  };
  scanned_pages: Array<{ url: string; title: string; word_count: number }>;
  internal_urls: string[];
  website: { id: number; name: string; domain: string; url: string } | null;
  brand_knowledge: BrandKnowledgeBase | null;
}

export interface StyleExtractResult {
  style_blueprint: StyleBlueprint;
  samples_analyzed: Array<{
    url: string;
    title: string;
    avg_paragraph_words: number;
    heading_count: number;
    has_tables: boolean;
    has_lists: boolean;
    has_callouts: boolean;
  }>;
  brand_knowledge: BrandKnowledgeBase | null;
}

export function useScanWebsiteBrand() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: WebsiteScanPayload): Promise<WebsiteScanResult> => {
      const response = await apiClient.post<{ success: boolean; data: WebsiteScanResult }>(
        '/brand-knowledge/scan-website',
        payload
      );
      return response.data.data;
    },
    onSuccess: (data) => {
      if (data.brand_knowledge) {
        queryClient.invalidateQueries({ queryKey: ['brand-knowledge'] });
        queryClient.invalidateQueries({ queryKey: ['websites'] });
      }
    },
  });
}

export function useExtractStyleBlueprint() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: {
      urls: string[];
      brand_knowledge_id?: number;
      style_name?: string;
    }): Promise<StyleExtractResult> => {
      const response = await apiClient.post<{ success: boolean; data: StyleExtractResult }>(
        '/brand-knowledge/extract-style',
        payload
      );
      return response.data.data;
    },
    onSuccess: (data) => {
      if (data.brand_knowledge) {
        queryClient.invalidateQueries({ queryKey: ['brand-knowledge'] });
      }
    },
  });
}

export function useBrandMediaLibrary(brandKnowledgeId?: number, pool: MediaPoolType = 'brand') {
  return useQuery({
    queryKey: ['brand-media-library', brandKnowledgeId, pool],
    queryFn: async (): Promise<BrandMediaItem[]> => {
      if (!brandKnowledgeId) return [];
      const response = await apiClient.get<{ success: boolean; data: BrandMediaItem[] }>(
        `/brand-knowledge/${brandKnowledgeId}/media`,
        { params: { pool } }
      );
      return response.data.data;
    },
    enabled: Boolean(brandKnowledgeId),
  });
}

export function useBrandMediaPools(brandKnowledgeId?: number) {
  return useQuery({
    queryKey: ['brand-media-pools', brandKnowledgeId],
    queryFn: async (): Promise<ThreePoolMediaResponse> => {
      if (!brandKnowledgeId) {
        return { brand: [], stock: [], ai: [], counts: { brand: 0, stock: 0, ai: 0, total: 0 } };
      }
      const response = await apiClient.get<{ success: boolean; data: ThreePoolMediaResponse }>(
        `/brand-knowledge/${brandKnowledgeId}/media`,
        { params: { pool: 'all' } }
      );
      return response.data.data;
    },
    enabled: Boolean(brandKnowledgeId),
  });
}

export interface BrandMediaUploadResult {
  pool: MediaPoolType;
  uploaded: BrandMediaItem[];
  skipped_duplicates?: Array<{ filename: string; existing_path: string; existing_pool: string }>;
  library: BrandMediaItem[];
}

export function useBrandMediaActions(brandKnowledgeId?: number) {
  const queryClient = useQueryClient();

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['brand-media-pools', brandKnowledgeId] });
    queryClient.invalidateQueries({ queryKey: ['brand-media-library', brandKnowledgeId] });
    queryClient.invalidateQueries({ queryKey: ['brand-knowledge'] });
  };

  return {
    upload: useMutation({
      mutationFn: async (params: {
        id: number;
        files: File[];
        pool?: MediaPoolType;
        alt?: string;
        caption?: string;
      }): Promise<BrandMediaUploadResult> => {
        const formData = new FormData();
        params.files.forEach((file) => formData.append('images[]', file));
        if (params.pool) formData.append('pool', params.pool);
        if (params.alt?.trim()) formData.append('alt', params.alt.trim());
        if (params.caption?.trim()) formData.append('caption', params.caption.trim());

        const response = await apiClient.post<{
          success: boolean;
          data: BrandMediaUploadResult;
        }>(`/brand-knowledge/${params.id}/media`, formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        return response.data.data;
      },
      onSuccess: invalidate,
    }),

    updateItem: useMutation({
      mutationFn: async (params: {
        id: number;
        pool?: MediaPoolType;
        local_path: string;
        source_url?: string | null;
        alt: string;
        caption: string;
      }): Promise<BrandMediaItem[]> => {
        const response = await apiClient.patch<{ success: boolean; data: BrandMediaItem[] }>(
          `/brand-knowledge/${params.id}/media`,
          {
            pool: params.pool ?? 'brand',
            local_path: params.local_path,
            source_url: params.source_url ?? undefined,
            alt: params.alt,
            caption: params.caption,
          }
        );
        return response.data.data;
      },
      onSuccess: invalidate,
    }),

    removeItem: useMutation({
      mutationFn: async (params: {
        id: number;
        pool?: MediaPoolType;
        local_path: string;
        source_url?: string | null;
      }): Promise<BrandMediaItem[]> => {
        const response = await apiClient.delete<{ success: boolean; data: BrandMediaItem[] }>(
          `/brand-knowledge/${params.id}/media`,
          {
            params: {
              pool: params.pool ?? 'brand',
              local_path: params.local_path,
              source_url: params.source_url ?? undefined,
            },
          }
        );
        return response.data.data;
      },
      onSuccess: invalidate,
    }),
  };
}
