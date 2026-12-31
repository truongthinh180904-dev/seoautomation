"use client";

import React, { useEffect, useState, useTransition } from 'react';
import {
  BookOpen,
  Sparkles,
  Plus,
  Search,
  CheckCircle2,
  Trash2,
  Edit3,
  ShieldAlert,
  ShieldCheck,
  Star,
  ExternalLink,
  Loader2,
  Copy,
  Check,
  Globe,
  AlertTriangle,
  Package,
  Building2,
  Award,
  Compass,
  Briefcase,
  Target,
  PenTool,
  ImageIcon,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from '@/components/ui/dialog';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs';
import { Skeleton } from '@/components/ui/skeleton';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';
import {
  BrandKnowledgeBase,
  BrandKnowledgePayload,
  BusinessProfileInfo,
  EeatCredentialsInfo,
  BrandOrientationInfo,
  ProductCatalogItem,
  useBrandKnowledgeList,
  useBrandKnowledgeActions,
  useIndustryProfiles,
  useDetectIndustry,
  useInjectBrandContext,
  useValidateTabooWords,
} from '@/hooks/useBrandKnowledge';
import { QuickOnboardingScannerModal } from '@/components/features/brand/QuickOnboardingScannerModal';
import { StyleCloningModal } from '@/components/features/brand/StyleCloningModal';
import { BrandMediaLibraryTab } from '@/components/features/brand/BrandMediaLibraryTab';

interface WebsiteOption {
  id: number;
  name: string;
  domain: string;
  url?: string;
}

const TONE_OPTIONS = [
  { value: 'professional', label: 'Chuyên nghiệp (Professional)' },
  { value: 'conversational', label: 'Gần gũi, Trò chuyện (Conversational)' },
  { value: 'authoritative', label: 'Chuyên gia uy tín (Authoritative)' },
  { value: 'friendly', label: 'Thân thiện, Nhiệt tình (Friendly)' },
  { value: 'inspiring', label: 'Truyền cảm hứng (Inspiring)' },
  { value: 'technical', label: 'Kỹ thuật chuyên sâu (Technical)' },
  { value: 'luxury', label: 'Cao cấp, Sang trọng (Luxury)' },
];

const BUSINESS_MODEL_OPTIONS = [
  { value: 'B2C', label: 'B2C (Khách hàng cá nhân)' },
  { value: 'B2B', label: 'B2B (Khách hàng doanh nghiệp)' },
  { value: 'B2B2C', label: 'B2B2C (Kết hợp đối tác & người tiêu dùng)' },
  { value: 'Other', label: 'Khác (Tổ chức / D2C / Agency)' },
];

export default function BrandKnowledgePage() {
  const [websites, setWebsites] = useState<WebsiteOption[]>([]);
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [toneFilter, setToneFilter] = useState<string>('all');
  const [activeTab, setActiveTab] = useState<'profiles' | 'media' | 'tester'>('profiles');
  const [mediaProfileId, setMediaProfileId] = useState<number | null>(null);
  const [dialogTab, setDialogTab] = useState<'basic' | 'operations' | 'eeat' | 'brand'>('basic');

  // Dialog & Modal States
  const [isDialogOpen, setIsDialogOpen] = useState<boolean>(false);
  const [isQuickScanOpen, setIsQuickScanOpen] = useState<boolean>(false);
  const [isStyleCloneOpen, setIsStyleCloneOpen] = useState<boolean>(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [isCopied, setIsCopied] = useState<boolean>(false);

  // Form State (3.1 - 3.5)
  const [formData, setFormData] = useState<{
    brand_name: string;
    tagline: string;
    tone_of_voice: string;
    industry_key: string;
    business_model: string;
    target_personas: string[];
    unique_selling_points: string[];
    product_catalog: ProductCatalogItem[];
    taboo_words: string[];
    preferred_terms: string[];
    custom_rules: string;
    business_profile: BusinessProfileInfo;
    eeat_credentials: EeatCredentialsInfo;
    brand_orientation: BrandOrientationInfo;
    is_default: boolean;
  }>({
    brand_name: '',
    tagline: '',
    tone_of_voice: 'professional',
    industry_key: '',
    business_model: 'B2C',
    target_personas: [],
    unique_selling_points: [],
    product_catalog: [],
    taboo_words: [],
    preferred_terms: [],
    custom_rules: '',
    business_profile: {
      company_name: '',
      brand_name: '',
      website_url: '',
      primary_industry: '',
      secondary_industry: '',
      country_market: 'Việt Nam',
      service_area: 'Toàn quốc',
      content_language: 'vi',
      business_model: 'B2C',
      company_intro: '',
      company_history: '',
      customer_locations: '',
      problems_solved: '',
      competitive_differentiation: '',
      sales_policy: '',
      warranty_policy: '',
      contact_info: '',
      address: '',
      pricing_info: '',
    },
    eeat_credentials: {
      expert_team: [],
      verified_qualifications: [],
      operating_license: '',
      verified_achievements: [],
      partners_certifications: [],
      reference_sources: [],
      content_reviewer: '',
      content_reviewer_credentials: '',
    },
    brand_orientation: {
      writing_style: 'Chuyên nghiệp, rõ ràng, dễ hiểu',
      brand_voice: 'professional',
      pronouns_addressing: 'Chúng tôi / Quý khách (hoặc Bạn)',
      brand_positioning: '',
      priority_cta: '',
    },
    is_default: true,
  });

  // Tag Inputs
  const [personaInput, setPersonaInput] = useState<string>('');
  const [uspInput, setUspInput] = useState<string>('');
  const [tabooInput, setTabooInput] = useState<string>('');
  const [preferredInput, setPreferredInput] = useState<string>('');

  // E-E-A-T Inputs (newline separated for convenience in form)
  const [expertTeamText, setExpertTeamText] = useState<string>('');
  const [qualificationsText, setQualificationsText] = useState<string>('');
  const [achievementsText, setAchievementsText] = useState<string>('');
  const [partnersText, setPartnersText] = useState<string>('');
  const [referencesText, setReferencesText] = useState<string>('');
  const [newClaimText, setNewClaimText] = useState<string>('');
  const [newClaimEvidence, setNewClaimEvidence] = useState<string>('');
  const [newClaimVerifier, setNewClaimVerifier] = useState<string>('');

  // Product Inputs
  const [newProdName, setNewProdName] = useState<string>('');
  const [newProdDesc, setNewProdDesc] = useState<string>('');
  const [newProdUrl, setNewProdUrl] = useState<string>('');

  // Tester State
  const [testContent, setTestContent] = useState<string>('');
  const [testPrompt, setTestPrompt] = useState<string>(
    "Viết bài giới thiệu về dịch vụ của chúng tôi.\n{{brand_context}}\nYêu cầu viết tối thiểu 1500 chữ có cấu trúc H2, H3 rõ ràng."
  );
  const [previewContext, setPreviewContext] = useState<string>('');
  const [tabooViolations, setTabooViolations] = useState<Record<string, number> | null>(null);

  const [isSubmitting, startTransition] = useTransition();

  // Queries & Mutations
  const { data: brandProfiles = [], isLoading, refetch } = useBrandKnowledgeList(
    selectedWebsiteId || undefined,
    {
      search: searchQuery || undefined,
      tone_of_voice: toneFilter === 'all' ? undefined : toneFilter,
    }
  );
  const { data: industryProfiles = [] } = useIndustryProfiles();
  const detectIndustryMutation = useDetectIndustry();

  const { create, update, remove, setDefault } = useBrandKnowledgeActions();
  const injectMutation = useInjectBrandContext();
  const validateTabooMutation = useValidateTabooWords();

  useEffect(() => {
    fetchWebsites();
  }, []);

  const fetchWebsites = async () => {
    try {
      const res = await apiClient.get<{ success: boolean; data: WebsiteOption[] }>('/websites');
      if (res.data?.data && res.data.data.length > 0) {
        setWebsites(res.data.data);
        setSelectedWebsiteId(res.data.data[0].id);
      }
    } catch {
      const defaultWebsites: WebsiteOption[] = [
        { id: 1, name: 'Website Mặc Định', domain: 'mywebsite.vn' },
      ];
      setWebsites(defaultWebsites);
      setSelectedWebsiteId(1);
    }
  };

  const resetForm = () => {
    setEditingId(null);
    setDialogTab('basic');
    const currentWebsite = websites.find((w) => w.id === selectedWebsiteId);
    setFormData({
      brand_name: '',
      tagline: '',
      tone_of_voice: 'professional',
      industry_key: '',
      business_model: 'B2C',
      target_personas: [],
      unique_selling_points: [],
      product_catalog: [],
      taboo_words: [],
      preferred_terms: [],
      custom_rules: '',
      business_profile: {
        company_name: '',
        brand_name: '',
        website_url: currentWebsite?.url || currentWebsite?.domain || '',
        primary_industry: '',
        secondary_industry: '',
        country_market: 'Việt Nam',
        service_area: 'Toàn quốc',
        content_language: 'vi',
        business_model: 'B2C',
        company_intro: '',
        company_history: '',
        customer_locations: '',
        problems_solved: '',
        competitive_differentiation: '',
        sales_policy: '',
        warranty_policy: '',
        contact_info: '',
        address: '',
        pricing_info: '',
      },
      eeat_credentials: {
        expert_team: [],
        verified_qualifications: [],
        operating_license: '',
        verified_achievements: [],
        partners_certifications: [],
        reference_sources: [],
        content_reviewer: '',
        content_reviewer_credentials: '',
        verified_claims: [],
      },
      brand_orientation: {
        writing_style: 'Chuyên nghiệp, rõ ràng, dễ hiểu',
        brand_voice: 'professional',
        pronouns_addressing: 'Chúng tôi / Quý khách (hoặc Bạn)',
        brand_positioning: '',
        priority_cta: '',
      },
      is_default: brandProfiles.length === 0,
    });
    setPersonaInput('');
    setUspInput('');
    setTabooInput('');
    setPreferredInput('');
    setExpertTeamText('');
    setQualificationsText('');
    setAchievementsText('');
    setPartnersText('');
    setReferencesText('');
    setNewProdName('');
    setNewProdDesc('');
    setNewProdUrl('');
  };

  const openCreateDialog = () => {
    resetForm();
    setIsDialogOpen(true);
  };

  const openEditDialog = (profile: BrandKnowledgeBase) => {
    setEditingId(profile.id);
    setDialogTab('basic');
    const bp = profile.business_profile || {};
    const eeat = profile.eeat_credentials || {};
    const orient = profile.brand_orientation || {};

    setFormData({
      brand_name: profile.brand_name,
      tagline: profile.tagline || '',
      tone_of_voice: profile.tone_of_voice || 'professional',
      industry_key: profile.industry_key || '',
      business_model: profile.business_model || bp.business_model || 'B2C',
      target_personas: profile.target_personas || [],
      unique_selling_points: profile.unique_selling_points || [],
      product_catalog: profile.product_catalog || [],
      taboo_words: profile.taboo_words || [],
      preferred_terms: profile.preferred_terms || [],
      custom_rules: profile.custom_rules || '',
      business_profile: {
        company_name: bp.company_name || profile.brand_name,
        brand_name: bp.brand_name || profile.brand_name,
        website_url: bp.website_url || profile.website?.url || profile.website?.domain || '',
        primary_industry: bp.primary_industry || '',
        secondary_industry: bp.secondary_industry || '',
        country_market: bp.country_market || 'Việt Nam',
        service_area: bp.service_area || 'Toàn quốc',
        content_language: bp.content_language || 'vi',
        business_model: bp.business_model || profile.business_model || 'B2C',
        company_intro: bp.company_intro || '',
        company_history: bp.company_history || '',
        customer_locations: bp.customer_locations || '',
        problems_solved: bp.problems_solved || '',
        competitive_differentiation: bp.competitive_differentiation || '',
        sales_policy: bp.sales_policy || '',
        warranty_policy: bp.warranty_policy || '',
        contact_info: bp.contact_info || '',
        address: bp.address || '',
        pricing_info: bp.pricing_info || '',
      },
      eeat_credentials: {
        expert_team: eeat.expert_team || [],
        verified_qualifications: eeat.verified_qualifications || [],
        operating_license: eeat.operating_license || '',
        verified_achievements: eeat.verified_achievements || [],
        partners_certifications: eeat.partners_certifications || [],
        reference_sources: eeat.reference_sources || [],
        content_reviewer: eeat.content_reviewer || '',
        content_reviewer_credentials: eeat.content_reviewer_credentials || '',
        verified_claims: Array.isArray(eeat.verified_claims) ? eeat.verified_claims : [],
      },
      brand_orientation: {
        writing_style: orient.writing_style || profile.tone_of_voice || 'professional',
        brand_voice: orient.brand_voice || profile.tone_of_voice || 'professional',
        pronouns_addressing: orient.pronouns_addressing || 'Chúng tôi / Quý khách',
        brand_positioning: orient.brand_positioning || profile.tagline || '',
        priority_cta: orient.priority_cta || '',
      },
      is_default: profile.is_default,
    });

    setExpertTeamText((eeat.expert_team || []).join('\n'));
    setQualificationsText((eeat.verified_qualifications || []).join('\n'));
    setAchievementsText((eeat.verified_achievements || []).join('\n'));
    setPartnersText((eeat.partners_certifications || []).join('\n'));
    setReferencesText((eeat.reference_sources || []).join('\n'));

    setIsDialogOpen(true);
  };

  const handleAutoDetectIndustry = async () => {
    try {
      const res = await detectIndustryMutation.mutateAsync({
        primary_industry: formData.business_profile.primary_industry,
        secondary_industry: formData.business_profile.secondary_industry,
        brand_name: formData.brand_name,
        tagline: formData.tagline,
        company_intro: formData.business_profile.company_intro,
        product_catalog: formData.product_catalog,
      });
      setFormData((prev) => ({
        ...prev,
        industry_key: res.industry_key,
      }));
      toast.success(`Đã phân loại tự động: ${res.industry_profile.name}`);
    } catch {
      toast.error('Không thể tự động phân loại ngành nghề');
    }
  };

  const splitLines = (text: string): string[] =>
    text
      .split('\n')
      .map((line) => line.trim())
      .filter((line) => line.length > 0);

  const handleSave = () => {
    if (!formData.brand_name.trim()) {
      toast.error('Vui lòng nhập Tên thương hiệu');
      return;
    }

    if (!selectedWebsiteId) {
      toast.error('Vui lòng chọn Website');
      return;
    }

    startTransition(async () => {
      try {
        const payload: BrandKnowledgePayload = {
          website_id: selectedWebsiteId,
          brand_name: formData.brand_name.trim(),
          tagline: formData.tagline.trim() || undefined,
          tone_of_voice: formData.tone_of_voice,
          industry_key: formData.industry_key || undefined,
          business_model: formData.business_model,
          target_personas: formData.target_personas,
          unique_selling_points: formData.unique_selling_points,
          product_catalog: formData.product_catalog,
          taboo_words: formData.taboo_words,
          preferred_terms: formData.preferred_terms,
          custom_rules: formData.custom_rules.trim() || undefined,
          business_profile: {
            ...formData.business_profile,
            brand_name: formData.brand_name.trim(),
            business_model: formData.business_model,
          },
          eeat_credentials: {
            expert_team: splitLines(expertTeamText),
            verified_qualifications: splitLines(qualificationsText),
            operating_license: formData.eeat_credentials.operating_license?.trim() || '',
            verified_achievements: splitLines(achievementsText),
            partners_certifications: splitLines(partnersText),
            reference_sources: splitLines(referencesText),
            content_reviewer: formData.eeat_credentials.content_reviewer?.trim() || '',
            content_reviewer_credentials: formData.eeat_credentials.content_reviewer_credentials?.trim() || '',
            verified_claims: (formData.eeat_credentials.verified_claims || []).filter(
              (c) => c.claim?.trim() && c.evidence?.trim() && c.verified_by?.trim()
            ),
          },
          brand_orientation: {
            ...formData.brand_orientation,
            brand_voice: formData.tone_of_voice,
          },
          is_default: formData.is_default,
        };

        if (editingId) {
          await update.mutateAsync({ id: editingId, payload });
          toast.success('Cập nhật hồ sơ doanh nghiệp & thương hiệu thành công!');
        } else {
          await create.mutateAsync(payload);
          toast.success('Tạo hồ sơ doanh nghiệp & thương hiệu thành công!');
        }

        setIsDialogOpen(false);
        resetForm();
        refetch();
      } catch (err: unknown) {
        const errMsg = err instanceof Error ? err.message : 'Đã có lỗi xảy ra';
        toast.error(errMsg);
      }
    });
  };

  const handleDelete = (profile: BrandKnowledgeBase) => {
    if (!confirm(`Bạn có chắc chắn muốn xóa hồ sơ thương hiệu "${profile.brand_name}" không?`)) {
      return;
    }

    startTransition(async () => {
      try {
        await remove.mutateAsync(profile.id);
        toast.success('Đã xóa hồ sơ thương hiệu');
        refetch();
      } catch (err: unknown) {
        const errMsg = err instanceof Error ? err.message : 'Không thể xóa hồ sơ';
        toast.error(errMsg);
      }
    });
  };

  const handleSetDefault = (profile: BrandKnowledgeBase) => {
    startTransition(async () => {
      try {
        await setDefault.mutateAsync(profile.id);
        toast.success(`Đã đặt "${profile.brand_name}" làm hồ sơ mặc định!`);
        refetch();
      } catch (err: unknown) {
        const errMsg = err instanceof Error ? err.message : 'Không thể đặt mặc định';
        toast.error(errMsg);
      }
    });
  };

  // Helper quản lý Tags
  const addTag = (
    field: 'target_personas' | 'unique_selling_points' | 'taboo_words' | 'preferred_terms',
    value: string,
    clearFn: (v: string) => void
  ) => {
    const trimmed = value.trim();
    if (!trimmed) return;
    if (!formData[field].includes(trimmed)) {
      setFormData((prev) => ({
        ...prev,
        [field]: [...prev[field], trimmed],
      }));
    }
    clearFn('');
  };

  const removeTag = (
    field: 'target_personas' | 'unique_selling_points' | 'taboo_words' | 'preferred_terms',
    indexToRemove: number
  ) => {
    setFormData((prev) => ({
      ...prev,
      [field]: prev[field].filter((_, idx) => idx !== indexToRemove),
    }));
  };

  // Helper quản lý Products
  const addProduct = () => {
    if (!newProdName.trim()) {
      toast.error('Vui lòng nhập tên sản phẩm/dịch vụ');
      return;
    }
    const item: ProductCatalogItem = {
      name: newProdName.trim(),
      description: newProdDesc.trim() || undefined,
      url: newProdUrl.trim() || undefined,
    };
    setFormData((prev) => ({
      ...prev,
      product_catalog: [...prev.product_catalog, item],
    }));
    setNewProdName('');
    setNewProdDesc('');
    setNewProdUrl('');
  };

  const removeProduct = (idx: number) => {
    setFormData((prev) => ({
      ...prev,
      product_catalog: prev.product_catalog.filter((_, i) => i !== idx),
    }));
  };

  // Tester Actions
  const handleTestInjectContext = () => {
    if (!selectedWebsiteId) return;

    startTransition(async () => {
      try {
        const res = await injectMutation.mutateAsync({
          website_id: selectedWebsiteId,
          prompt: testPrompt,
        });
        setPreviewContext(res.injected_prompt || res.context_text);
        toast.success('Đã tạo ngữ cảnh AI thành công');
      } catch (err: unknown) {
        const errMsg = err instanceof Error ? err.message : 'Lỗi khi tạo ngữ cảnh';
        toast.error(errMsg);
      }
    });
  };

  const handleTestTabooValidation = () => {
    if (!selectedWebsiteId) return;
    if (!testContent.trim()) {
      toast.error('Vui lòng nhập nội dung cần kiểm tra');
      return;
    }

    startTransition(async () => {
      try {
        const res = await validateTabooMutation.mutateAsync({
          website_id: selectedWebsiteId,
          content: testContent,
        });
        setTabooViolations(res.violations);
        if (res.clean) {
          toast.success('An toàn! Nội dung không chứa từ ngữ cấm kỵ.');
        } else {
          toast.error(`Cảnh báo: Phát hiện ${res.taboo_count} từ cấm kỵ vi phạm!`);
        }
      } catch (err: unknown) {
        const errMsg = err instanceof Error ? err.message : 'Lỗi khi kiểm tra từ cấm';
        toast.error(errMsg);
      }
    });
  };

  const handleCopyContext = () => {
    if (!previewContext) return;
    navigator.clipboard.writeText(previewContext);
    setIsCopied(true);
    toast.success('Đã sao chép nội dung vào Clipboard!');
    setTimeout(() => setIsCopied(false), 2000);
  };

  const activeIndustryProfile = industryProfiles.find((p) => p.key === formData.industry_key);

  return (
    <div className="space-y-6 font-sans">
      {/* Header */}
      <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between bg-white p-6 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div>
          <div className="flex items-center gap-3">
            <div className="flex h-10 w-10 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <BookOpen className="h-5 w-5" />
            </div>
            <div>
              <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-[#172B4D]">
                Kho Kiến Thức &amp; Hồ Sơ Thương Hiệu
              </h1>
              <p className="text-xs text-[#667085] mt-0.5">
                Biến website và tài liệu doanh nghiệp thành bộ não chuẩn E-E-A-T &amp; văn phong riêng cho AI Content Engine.
              </p>
            </div>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button
            onClick={() => setIsQuickScanOpen(true)}
            className="gap-1.5 bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs font-semibold"
          >
            <Sparkles className="h-3.5 w-3.5" />
            Quét Web Tạo Nhanh
          </Button>
          <Button
            variant="outline"
            onClick={() => setIsStyleCloneOpen(true)}
            className="gap-1.5 border-[#2583E9]/30 bg-[#EAF3FF] text-[#2583E9] hover:bg-[#2583E9] hover:text-white rounded-[9px] text-xs font-semibold"
          >
            <PenTool className="h-3.5 w-3.5" />
            Copy Văn Phong
          </Button>
          <Button
            variant="outline"
            onClick={openCreateDialog}
            className="gap-1.5 border-[#E8EDF3] text-[#172B4D] hover:border-[#2583E9]/40 hover:text-[#2583E9] rounded-[9px] text-xs font-semibold"
          >
            <Plus className="h-3.5 w-3.5" />
            Tạo thủ công
          </Button>
        </div>
      </div>

      {/* 4 KPI Knowledge Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] font-medium text-[#667085]">Tổng hồ sơ kiến thức</p>
          <p className="text-2xl font-bold text-[#2583E9] mt-1">{brandProfiles.length}</p>
          <p className="text-[11px] text-[#98A2B3] mt-0.5">Hồ sơ doanh nghiệp &amp; Skill</p>
        </div>
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] font-medium text-[#667085]">Sẵn sàng cho AI</p>
          <p className="text-2xl font-bold text-[#16A36A] mt-1">
            {brandProfiles.filter((p) => p.is_default || Boolean(p.brand_name)).length}
          </p>
          <p className="text-[11px] text-[#98A2B3] mt-0.5">Tự động nạp vào bài viết</p>
        </div>
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] font-medium text-[#667085]">Sản phẩm &amp; USP</p>
          <p className="text-2xl font-bold text-[#172B4D] mt-1">
            {brandProfiles.reduce(
              (acc, p) => acc + (p.unique_selling_points?.length || 0) + (p.product_catalog?.length || 0),
              0
            )}
          </p>
          <p className="text-[11px] text-[#98A2B3] mt-0.5">Sự thật xác minh chống bịa</p>
        </div>
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] font-medium text-[#667085]">Hồ sơ mặc định</p>
          <p className="text-sm font-semibold text-[#2583E9] mt-2 truncate">
            {brandProfiles.find((p) => p.is_default)?.brand_name || 'Chưa chọn mặc định'}
          </p>
          <p className="text-[11px] text-[#98A2B3] mt-1">Áp dụng tự động cho AI Aura</p>
        </div>
      </div>

      {/* Control Bar: Website selector & Filters */}
      <div className="flex flex-col gap-3 rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)] md:flex-row md:items-center md:justify-between">
        <div className="flex flex-wrap items-center gap-3">
          <div className="flex items-center gap-2">
            <Globe className="h-4 w-4 text-[#98A2B3]" />
            <span className="text-xs font-semibold text-[#172B4D]">Website:</span>
            <select
              value={selectedWebsiteId || ''}
              onChange={(e) => setSelectedWebsiteId(Number(e.target.value))}
              className="h-9 rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1 text-xs text-[#172B4D] focus:border-[#2583E9] focus:outline-none"
            >
              {websites.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.name} ({w.domain})
                </option>
              ))}
            </select>
          </div>

          <div className="flex items-center gap-2">
            <span className="text-xs text-[#667085]">Giọng văn:</span>
            <select
              value={toneFilter}
              onChange={(e) => setToneFilter(e.target.value)}
              className="h-9 rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1 text-xs text-[#172B4D] focus:border-[#2583E9] focus:outline-none"
            >
              <option value="all">Tất cả phong cách</option>
              {TONE_OPTIONS.map((t) => (
                <option key={t.value} value={t.value}>
                  {t.label}
                </option>
              ))}
            </select>
          </div>
        </div>

        <div className="relative w-full md:w-64">
          <Search className="absolute left-3 top-2.5 h-4 w-4 text-[#98A2B3]" />
          <Input
            placeholder="Tìm theo tên, tagline..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            className="pl-9 rounded-[9px] text-xs"
          />
        </div>
      </div>

      {/* Main Tabs */}
      <Tabs value={activeTab} onValueChange={(v) => setActiveTab(v as 'profiles' | 'media' | 'tester')}>
        <TabsList className="bg-[#F8FAFC] border border-[#E8EDF3] p-1 rounded-[10px] w-fit flex flex-wrap gap-1">
          <TabsTrigger
            value="profiles"
            className="gap-1.5 rounded-[8px] px-3.5 text-xs font-semibold text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white"
          >
            <BookOpen className="h-3.5 w-3.5" />
            Hồ sơ Doanh nghiệp ({brandProfiles.length})
          </TabsTrigger>
          <TabsTrigger
            value="media"
            className="gap-1.5 rounded-[8px] px-3.5 text-xs font-semibold text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white"
          >
            <ImageIcon className="h-3.5 w-3.5" />
            Kho 3 nguồn ảnh (
            {brandProfiles.reduce(
              (acc, p) =>
                acc +
                (p.business_profile?.brand_media_library?.length || 0) +
                (p.business_profile?.stock_media_library?.length || 0) +
                (p.business_profile?.ai_media_library?.length || 0),
              0
            )}
            )
          </TabsTrigger>
          <TabsTrigger
            value="tester"
            className="gap-1.5 rounded-[8px] px-3.5 text-xs font-semibold text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white"
          >
            <Sparkles className="h-3.5 w-3.5" />
            Thử nghiệm Context &amp; Từ cấm
          </TabsTrigger>
        </TabsList>

        {/* Tab 1: Danh sách hồ sơ */}
        <TabsContent value="profiles" className="mt-6 space-y-4">
          {isLoading ? (
            <div className="grid gap-4 md:grid-cols-2">
              <Skeleton className="h-64 rounded-[14px]" />
              <Skeleton className="h-64 rounded-[14px]" />
            </div>
          ) : brandProfiles.length === 0 ? (
            <Card className="rounded-[14px] border-dashed border-[#E8EDF3] bg-white py-12 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
              <CardContent className="space-y-4">
                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#EAF3FF] text-[#2583E9]">
                  <Building2 className="h-6 w-6" />
                </div>
                <div className="space-y-1">
                  <h3 className="font-semibold text-base text-[#172B4D]">Chưa có Hồ sơ Doanh nghiệp</h3>
                  <p className="text-xs text-[#667085] max-w-md mx-auto">
                    Khai báo thông tin doanh nghiệp, chuyên môn E-E-A-T và định hướng thương hiệu để tái sử dụng cho mọi bài viết SEO.
                  </p>
                </div>
                <Button onClick={openCreateDialog} className="gap-2 rounded-[9px] bg-[#2583E9] hover:bg-[#1474D4] text-white text-xs font-semibold">
                  <Plus className="h-4 w-4" /> Khai báo Hồ sơ Doanh nghiệp
                </Button>
              </CardContent>
            </Card>
          ) : (
            <div className="grid gap-5 md:grid-cols-2">
              {brandProfiles.map((profile) => {
                const indProfile = profile.industry_profile;
                const eeatCount =
                  (profile.eeat_credentials?.expert_team?.length || 0) +
                  (profile.eeat_credentials?.verified_qualifications?.length || 0) +
                  (profile.eeat_credentials?.verified_achievements?.length || 0) +
                  (profile.eeat_credentials?.operating_license ? 1 : 0);

                const completenessChecks = [
                  Boolean(profile.brand_name),
                  Boolean(profile.tagline || profile.business_profile?.company_intro),
                  (profile.unique_selling_points?.length || 0) > 0,
                  (profile.product_catalog?.length || 0) > 0,
                  Boolean(profile.tone_of_voice),
                  eeatCount > 0,
                ];
                const completenessPct = Math.round(
                  (completenessChecks.filter(Boolean).length / completenessChecks.length) * 100
                );

                return (
                  <Card
                    key={profile.id}
                    className={`relative flex flex-col justify-between rounded-[14px] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] transition-colors ${
                      profile.is_default
                        ? 'border-[#2583E9] ring-1 ring-[#2583E9]/15'
                        : 'border-[#E8EDF3] hover:border-[#2583E9]/40'
                    }`}
                  >
                    <CardHeader className="pb-3">
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0 flex-1">
                          <div className="flex flex-wrap items-center gap-2">
                            <CardTitle className="text-base font-semibold text-[#172B4D]">{profile.brand_name}</CardTitle>
                            {profile.is_default && (
                              <Badge className="bg-[#EAF3FF] hover:bg-[#EAF3FF] text-[#2583E9] rounded-full gap-1 text-[10px]">
                                <Star className="h-3 w-3 fill-current" />
                                Mặc định
                              </Badge>
                            )}
                            {profile.business_model && (
                              <Badge variant="outline" className="text-[10px] font-semibold rounded-full border-[#E8EDF3] text-[#667085]">
                                {profile.business_model}
                              </Badge>
                            )}
                          </div>
                          {profile.tagline && (
                            <CardDescription className="mt-1 text-xs font-medium italic text-[#667085]">
                              &ldquo;{profile.tagline}&rdquo;
                            </CardDescription>
                          )}

                          {/* Profile Completeness Meter */}
                          <div className="mt-2.5 flex items-center gap-2">
                            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-[#F8FAFC] border border-[#E8EDF3]">
                              <div
                                className="h-full rounded-full bg-[#2583E9] transition-all"
                                style={{ width: `${completenessPct}%` }}
                              />
                            </div>
                            <span className="text-[10px] font-semibold text-[#2583E9] shrink-0">
                              Hoàn thiện {completenessPct}%
                            </span>
                          </div>
                        </div>

                        <div className="flex items-center gap-1">
                          <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => {
                              setMediaProfileId(profile.id);
                              setActiveTab('media');
                            }}
                            title={`Kho 3 nguồn ảnh (${
                              (profile.business_profile?.brand_media_library?.length || 0) +
                              (profile.business_profile?.stock_media_library?.length || 0) +
                              (profile.business_profile?.ai_media_library?.length || 0)
                            })`}
                            className="rounded-[9px] text-[#667085] hover:text-[#2583E9] hover:bg-[#EAF3FF]"
                          >
                            <ImageIcon className="h-4 w-4" />
                          </Button>
                          <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => openEditDialog(profile)}
                            title="Chỉnh sửa"
                            className="rounded-[9px] text-[#667085] hover:text-[#2583E9] hover:bg-[#EAF3FF]"
                          >
                            <Edit3 className="h-4 w-4" />
                          </Button>
                          <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => handleDelete(profile)}
                            className="rounded-[9px] text-[#E35D5B] hover:bg-[#FEF2F2]"
                            title="Xóa hồ sơ"
                          >
                            <Trash2 className="h-4 w-4" />
                          </Button>
                        </div>
                      </div>
                    </CardHeader>

                    <CardContent className="space-y-4 pb-4">
                      {/* Industry Profile & Tone of Voice */}
                      <div className="flex flex-wrap items-center gap-2 text-xs">
                        {indProfile && (
                          <Badge variant="secondary" className="rounded-full bg-[#F8FAFC] border border-[#E8EDF3] text-[#172B4D] gap-1 font-medium">
                            <Briefcase className="h-3 w-3 text-[#667085]" />
                            {indProfile.name}
                          </Badge>
                        )}
                        {indProfile?.ymyl_level === 'high' && (
                          <Badge variant="outline" className="rounded-full border-[#E9A23B]/30 bg-[#FEF6E7] text-[#E9A23B]">
                            YMYL Cao (Kiểm duyệt chặt)
                          </Badge>
                        )}
                        <Badge variant="outline" className="rounded-full border-[#E8EDF3] text-[#667085] font-medium">
                          Giọng văn: {profile.tone_of_voice}
                        </Badge>
                        <Badge variant="outline" className="rounded-full gap-1 border-[#2583E9]/20 bg-[#EAF3FF] text-[#2583E9]">
                          <Award className="h-3 w-3" />
                          E-E-A-T: {eeatCount} dữ liệu xác thực
                        </Badge>
                      </div>

                      {/* Personas */}
                      {profile.target_personas && profile.target_personas.length > 0 && (
                        <div className="space-y-1.5">
                          <span className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">
                            Khách hàng mục tiêu ({profile.target_personas.length}):
                          </span>
                          <div className="flex flex-wrap gap-1.5">
                            {profile.target_personas.map((persona, idx) => (
                              <Badge key={idx} variant="outline" className="rounded-full border-[#E8EDF3] text-[#172B4D] text-xs">
                                {persona}
                              </Badge>
                            ))}
                          </div>
                        </div>
                      )}

                      {/* USPs */}
                      {profile.unique_selling_points && profile.unique_selling_points.length > 0 && (
                        <div className="space-y-1.5">
                          <span className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">
                            Lợi thế cạnh tranh (USPs):
                          </span>
                          <div className="flex flex-wrap gap-1.5">
                            {profile.unique_selling_points.map((usp, idx) => (
                              <Badge
                                key={idx}
                                variant="outline"
                                className="rounded-full bg-[#ECFDF5] text-[#16A36A] border-[#16A36A]/20 text-xs"
                              >
                                ✓ {usp}
                              </Badge>
                            ))}
                          </div>
                        </div>
                      )}

                      {/* Taboo Words & Preferred */}
                      <div className="grid grid-cols-2 gap-3 pt-1">
                        <div>
                          <span className="text-xs font-semibold text-[#E35D5B] flex items-center gap-1">
                            <ShieldAlert className="h-3.5 w-3.5" />
                            Từ cấm ({profile.taboo_words?.length || 0}):
                          </span>
                          <div className="mt-1.5 flex flex-wrap gap-1">
                            {profile.taboo_words && profile.taboo_words.length > 0 ? (
                              profile.taboo_words.slice(0, 4).map((w, i) => (
                                <Badge key={i} className="rounded-full bg-[#FEF2F2] text-[#E35D5B] hover:bg-[#FEF2F2] text-[11px] px-2 py-0">
                                  {w}
                                </Badge>
                              ))
                            ) : (
                              <span className="text-xs text-[#98A2B3]">Không có</span>
                            )}
                            {profile.taboo_words && profile.taboo_words.length > 4 && (
                              <span className="text-xs text-[#98A2B3]">+{profile.taboo_words.length - 4} từ</span>
                            )}
                          </div>
                        </div>

                        <div>
                          <span className="text-xs font-semibold text-[#2583E9] flex items-center gap-1">
                            <ShieldCheck className="h-3.5 w-3.5" />
                            Từ ưu tiên ({profile.preferred_terms?.length || 0}):
                          </span>
                          <div className="mt-1.5 flex flex-wrap gap-1">
                            {profile.preferred_terms && profile.preferred_terms.length > 0 ? (
                              profile.preferred_terms.slice(0, 4).map((w, i) => (
                                <Badge key={i} variant="secondary" className="rounded-full bg-[#EAF3FF] text-[#2583E9] text-[11px] px-2 py-0">
                                  {w}
                                </Badge>
                              ))
                            ) : (
                              <span className="text-xs text-[#98A2B3]">Không có</span>
                            )}
                          </div>
                        </div>
                      </div>

                      {/* Custom Rules preview */}
                      {profile.custom_rules && (
                        <div className="rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3] p-2.5 text-xs text-[#667085]">
                          <span className="font-semibold text-[#172B4D]">Quy tắc riêng: </span>
                          {profile.custom_rules.length > 120
                            ? `${profile.custom_rules.substring(0, 120)}...`
                            : profile.custom_rules}
                        </div>
                      )}
                    </CardContent>

                    <div className="border-t border-[#E8EDF3] bg-[#F8FAFC]/70 px-6 py-3 flex items-center justify-between rounded-b-[14px]">
                      <span className="text-xs text-[#98A2B3]">
                        Cập nhật: {new Date(profile.updated_at).toLocaleDateString('vi-VN')}
                      </span>
                      {!profile.is_default && (
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => handleSetDefault(profile)}
                          disabled={isSubmitting}
                          className="text-xs h-8 rounded-[9px] border-[#E8EDF3] text-[#172B4D] hover:bg-[#EAF3FF] hover:text-[#2583E9]"
                        >
                          Đặt làm mặc định
                        </Button>
                      )}
                    </div>
                  </Card>
                );
              })}
            </div>
          )}
        </TabsContent>

        {/* Tab 2: Kho hình ảnh thực tế của dự án / doanh nghiệp */}
        <TabsContent value="media" className="mt-6">
          <BrandMediaLibraryTab profiles={brandProfiles} initialProfileId={mediaProfileId} />
        </TabsContent>

        {/* Tab 3: Thử nghiệm Context & Kiểm tra từ cấm */}
        <TabsContent value="tester" className="mt-6 space-y-6">
          <div className="grid gap-6 md:grid-cols-2">
            {/* Context Injector Simulator */}
            <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
              <CardHeader>
                <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                  <Sparkles className="h-5 w-5 text-[#2583E9]" />
                  Mô phỏng nhúng ngữ cảnh Prompt
                </CardTitle>
                <CardDescription className="text-xs text-[#667085]">
                  Xem trước cách hệ thống tự động đưa Hồ sơ Doanh nghiệp, E-E-A-T &amp; Industry Profile vào Prompt hệ thống.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-2">
                  <label className="text-xs font-semibold text-[#172B4D]">Câu Prompt mẫu:</label>
                  <Textarea
                    rows={4}
                    value={testPrompt}
                    onChange={(e) => setTestPrompt(e.target.value)}
                    placeholder="Nhập prompt mẫu chứa {{brand_context}}..."
                    className="rounded-[9px]"
                  />
                  <span className="text-xs text-[#667085]">
                    Sử dụng biến placeholder <code>&#123;&#123;brand_context&#125;&#125;</code> để AI tự điền thông tin.
                  </span>
                </div>

                <Button
                  onClick={handleTestInjectContext}
                  disabled={isSubmitting || injectMutation.isPending}
                  className="gap-2 rounded-[9px] bg-[#2583E9] hover:bg-[#1474D4] text-white text-xs font-semibold"
                >
                  {(isSubmitting || injectMutation.isPending) && <Loader2 className="h-4 w-4 animate-spin" />}
                  Sinh Prompt hoàn chỉnh
                </Button>

                {previewContext && (
                  <div className="space-y-2 pt-2">
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-semibold text-[#667085]">Kết quả nhúng ngữ cảnh:</span>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={handleCopyContext}
                        className="h-7 text-xs gap-1 rounded-[9px] text-[#2583E9] hover:bg-[#EAF3FF]"
                      >
                        {isCopied ? <Check className="h-3.5 w-3.5 text-[#16A36A]" /> : <Copy className="h-3.5 w-3.5" />}
                        {isCopied ? 'Đã chép' : 'Sao chép'}
                      </Button>
                    </div>
                    <pre className="max-h-72 overflow-y-auto rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 text-xs text-[#172B4D] leading-relaxed whitespace-pre-wrap font-mono">
                      {previewContext}
                    </pre>
                  </div>
                )}
              </CardContent>
            </Card>

            {/* Taboo Words Scanner */}
            <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
              <CardHeader>
                <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                  <ShieldAlert className="h-5 w-5 text-[#E35D5B]" />
                  Quét phát hiện Từ ngữ cấm kỵ (Taboo Words)
                </CardTitle>
                <CardDescription className="text-xs text-[#667085]">
                  Dán nội dung bài viết vào đây để kiểm tra xem có vô tình xuất hiện các từ ngữ bị cấm hay không.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-2">
                  <label className="text-xs font-semibold text-[#172B4D]">Đoạn văn bản kiểm tra:</label>
                  <Textarea
                    rows={6}
                    value={testContent}
                    onChange={(e) => setTestContent(e.target.value)}
                    placeholder="Dán nội dung bài viết cần rà soát từ ngữ cấm kỵ..."
                    className="rounded-[9px]"
                  />
                </div>

                <Button
                  onClick={handleTestTabooValidation}
                  variant="outline"
                  disabled={isSubmitting || validateTabooMutation.isPending}
                  className="gap-2 rounded-[9px] border-[#E8EDF3] text-[#172B4D] hover:bg-[#EAF3FF] hover:text-[#2583E9] text-xs font-semibold"
                >
                  {(isSubmitting || validateTabooMutation.isPending) && (
                    <Loader2 className="h-4 w-4 animate-spin" />
                  )}
                  <ShieldCheck className="h-4 w-4 text-[#2583E9]" />
                  Quét rà soát từ cấm
                </Button>

                {tabooViolations !== null && (
                  <div className="pt-2">
                    {Object.keys(tabooViolations).length === 0 ? (
                      <div className="flex items-center gap-2 rounded-[10px] bg-[#ECFDF5] p-3 text-xs text-[#16A36A] border border-[#16A36A]/20">
                        <CheckCircle2 className="h-4 w-4 text-[#16A36A] flex-shrink-0" />
                        <span>Nội dung hoàn toàn sạch sẽ, không vi phạm bất kỳ từ ngữ cấm kỵ nào.</span>
                      </div>
                    ) : (
                      <div className="space-y-2 rounded-[10px] bg-[#FEF2F2] p-3 text-xs border border-[#E35D5B]/20">
                        <div className="flex items-center gap-2 font-semibold text-[#E35D5B]">
                          <AlertTriangle className="h-4 w-4 flex-shrink-0" />
                          <span>Phát hiện {Object.keys(tabooViolations).length} loại từ cấm kỵ vi phạm:</span>
                        </div>
                        <ul className="list-inside list-disc space-y-1 text-xs text-[#E35D5B]">
                          {Object.entries(tabooViolations).map(([word, count]) => (
                            <li key={word}>
                              Từ &ldquo;<strong>{word}</strong>&rdquo; xuất hiện <strong>{count}</strong> lần
                            </li>
                          ))}
                        </ul>
                      </div>
                    )}
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        </TabsContent>
      </Tabs>

      {/* Modal Dialog: Khai báo / Chỉnh sửa Hồ sơ Doanh nghiệp (Phần I: 3.1 - 3.5) */}
      <Dialog open={isDialogOpen} onOpenChange={setIsDialogOpen}>
        <DialogContent className="max-h-[90vh] overflow-y-auto w-[96vw] sm:max-w-4xl lg:max-w-5xl rounded-[16px] p-6 sm:p-7 border border-[#E8EDF3] bg-white">
          <DialogHeader className="space-y-1.5 pb-3 border-b border-[#E8EDF3]">
            <div className="flex items-center gap-2.5">
              <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
                <Building2 className="h-5 w-5" />
              </div>
              <div>
                <DialogTitle className="text-base sm:text-lg font-semibold text-[#172B4D]">
                  {editingId ? 'Chỉnh sửa Hồ sơ Doanh nghiệp & Thương hiệu' : 'Khai báo Hồ sơ Doanh nghiệp mới'}
                </DialogTitle>
                <DialogDescription className="text-xs text-[#667085]">
                  Thông tin doanh nghiệp được lưu trữ và tái sử dụng cho các lần viết bài tiếp theo. AI tuyệt đối không tự suy diễn thông tin chưa được xác minh.
                </DialogDescription>
              </div>
            </div>
          </DialogHeader>

          <Tabs value={dialogTab} onValueChange={(v) => setDialogTab(v as 'basic' | 'operations' | 'eeat' | 'brand')} className="w-full">
            <TabsList className="grid w-full grid-cols-2 sm:grid-cols-4 h-auto p-1 gap-1 bg-[#F8FAFC] rounded-[10px] border border-[#E8EDF3]">
              <TabsTrigger
                value="basic"
                className="h-9 px-2.5 py-2 text-xs font-semibold rounded-[8px] flex items-center justify-center gap-1.5 data-[state=active]:bg-[#2583E9] data-[state=active]:text-white transition-colors text-[#667085] hover:text-[#172B4D] cursor-pointer"
              >
                <Building2 className="h-3.5 w-3.5 shrink-0" />
                <span className="truncate">1. Cơ bản &amp; Ngành nghề</span>
              </TabsTrigger>
              <TabsTrigger
                value="operations"
                className="h-9 px-2.5 py-2 text-xs font-semibold rounded-[8px] flex items-center justify-center gap-1.5 data-[state=active]:bg-[#2583E9] data-[state=active]:text-white transition-colors text-[#667085] hover:text-[#172B4D] cursor-pointer"
              >
                <Briefcase className="h-3.5 w-3.5 shrink-0" />
                <span className="truncate">2. Hoạt động &amp; Sản phẩm</span>
              </TabsTrigger>
              <TabsTrigger
                value="eeat"
                className="h-9 px-2.5 py-2 text-xs font-semibold rounded-[8px] flex items-center justify-center gap-1.5 data-[state=active]:bg-[#2583E9] data-[state=active]:text-white transition-colors text-[#667085] hover:text-[#172B4D] cursor-pointer"
              >
                <Award className="h-3.5 w-3.5 shrink-0" />
                <span className="truncate">3. Chuyên môn E-E-A-T</span>
              </TabsTrigger>
              <TabsTrigger
                value="brand"
                className="h-9 px-2.5 py-2 text-xs font-semibold rounded-[8px] flex items-center justify-center gap-1.5 data-[state=active]:bg-[#2583E9] data-[state=active]:text-white transition-colors text-[#667085] hover:text-[#172B4D] cursor-pointer"
              >
                <Compass className="h-3.5 w-3.5 shrink-0" />
                <span className="truncate">4. Định hướng &amp; Từ cấm</span>
              </TabsTrigger>
            </TabsList>

            {/* 3.1 & 3.5: THÔNG TIN CƠ BẢN & INDUSTRY PROFILE */}
            <TabsContent value="basic" className="mt-4 space-y-4">
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">
                    Tên thương hiệu (Brand Name) <span className="text-destructive">*</span>
                  </label>
                  <Input
                    placeholder="Ví dụ: Aura Dental, NovaTech SaaS, Luật Minh Khuê..."
                    value={formData.brand_name}
                    onChange={(e) => setFormData({ ...formData, brand_name: e.target.value })}
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Tên pháp nhân / Tên doanh nghiệp</label>
                  <Input
                    placeholder="Ví dụ: Công ty Cổ phần Công nghệ..."
                    value={formData.business_profile.company_name || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, company_name: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-3">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Website chính thức</label>
                  <Input
                    placeholder="https://example.com"
                    value={formData.business_profile.website_url || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, website_url: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Mô hình doanh nghiệp</label>
                  <select
                    value={formData.business_model}
                    onChange={(e) => setFormData({ ...formData, business_model: e.target.value })}
                    className="h-9.5 w-full rounded-xl border border-input bg-background px-3 py-1.5 text-xs shadow-xs focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                  >
                    {BUSINESS_MODEL_OPTIONS.map((m) => (
                      <option key={m.value} value={m.value}>
                        {m.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Ngôn ngữ nội dung mặc định</label>
                  <select
                    value={formData.business_profile.content_language || 'vi'}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, content_language: e.target.value },
                      })
                    }
                    className="h-9.5 w-full rounded-xl border border-input bg-background px-3 py-1.5 text-xs shadow-xs focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                  >
                    <option value="vi">Tiếng Việt (vi)</option>
                    <option value="en">Tiếng Anh (en)</option>
                  </select>
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Ngành nghề kinh doanh chính</label>
                  <Input
                    placeholder="Ví dụ: Nha khoa thẩm mỹ, Bất động sản nghỉ dưỡng, Phần mềm CRM..."
                    value={formData.business_profile.primary_industry || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, primary_industry: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Ngành nghề phụ (nếu có)</label>
                  <Input
                    placeholder="Ví dụ: Đào tạo nội bộ, Tư vấn chuyển đổi số..."
                    value={formData.business_profile.secondary_industry || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, secondary_industry: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>

              {/* 3.5: Hồ sơ ngành nghề (Industry Profile) */}
              <div className="rounded-[12px] border border-[#2583E9]/20 bg-[#EAF3FF]/60 p-4 space-y-3">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                  <div>
                    <div className="flex items-center gap-2">
                      <Sparkles className="h-4 w-4 text-[#2583E9]" />
                      <span className="text-xs sm:text-sm font-semibold text-[#172B4D]">3.5. Hồ sơ ngành nghề (Industry Profile)</span>
                    </div>
                    <p className="text-[11px] text-[#667085] mt-0.5">
                      Hệ thống tự động phân loại hoặc cho phép chọn cấu hình quy tắc nội dung, YMYL &amp; cấu trúc chuẩn theo ngành.
                    </p>
                  </div>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleAutoDetectIndustry}
                    disabled={detectIndustryMutation.isPending}
                    className="h-8.5 text-xs font-semibold gap-1.5 rounded-[9px] border-[#2583E9]/30 bg-white text-[#2583E9] hover:bg-[#EAF3FF] shrink-0"
                  >
                    {detectIndustryMutation.isPending ? (
                      <Loader2 className="h-3.5 w-3.5 animate-spin" />
                    ) : (
                      <Sparkles className="h-3.5 w-3.5 text-[#2583E9]" />
                    )}
                    Tự động nhận diện ngành
                  </Button>
                </div>

                <select
                  value={formData.industry_key}
                  onChange={(e) => setFormData({ ...formData, industry_key: e.target.value })}
                  className="h-9.5 w-full rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1.5 text-xs font-medium text-[#172B4D] focus:border-[#2583E9] focus:outline-none focus:ring-2 focus:ring-[#2583E9]/15"
                >
                  <option value="">-- Tự động phân loại khi lưu --</option>
                  {industryProfiles.map((ind) => (
                    <option key={ind.key} value={ind.key}>
                      {ind.name} (YMYL: {ind.ymyl_level.toUpperCase()} | Xác thực: {ind.verification_requirement})
                    </option>
                  ))}
                </select>

                {activeIndustryProfile && (
                  <div className="rounded-[10px] border border-[#E8EDF3] bg-white p-3.5 text-xs space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                      <strong className="text-[#2583E9] font-semibold">{activeIndustryProfile.name}</strong>
                      <Badge variant="outline" className="rounded-full text-[10px] bg-[#EAF3FF] border-[#2583E9]/20 text-[#2583E9] font-semibold">
                        YMYL: {activeIndustryProfile.ymyl_level.toUpperCase()}
                      </Badge>
                      <Badge variant="outline" className="rounded-full text-[10px] bg-[#F8FAFC] border-[#E8EDF3] text-[#667085]">
                        Mức xác thực: {activeIndustryProfile.verification_requirement}
                      </Badge>
                    </div>
                    <p className="text-[#667085] text-[11px] leading-relaxed">
                      <strong className="text-[#172B4D]">Quy tắc trọng tâm:</strong> {activeIndustryProfile.content_rules.slice(0, 2).join(' ')}
                    </p>
                    <p className="text-[#667085] text-[11px] leading-relaxed">
                      <strong className="text-[#172B4D]">Kiểm soát tuyên bố nhạy cảm:</strong>{' '}
                      {activeIndustryProfile.sensitive_claims_to_control.join('; ')}
                    </p>
                  </div>
                )}
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Quốc gia &amp; Thị trường hoạt động</label>
                  <Input
                    placeholder="Ví dụ: Việt Nam, Đông Nam Á..."
                    value={formData.business_profile.country_market || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, country_market: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Địa chỉ &amp; Khu vực phục vụ</label>
                  <Input
                    placeholder="Ví dụ: Quận 1 TP.HCM, Hà Nội & phục vụ trực tuyến toàn quốc"
                    value={formData.business_profile.service_area || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, service_area: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>
            </TabsContent>

            {/* 3.2: MÔ TẢ HOẠT ĐỘNG KINH DOANH */}
            <TabsContent value="operations" className="mt-4 space-y-4">
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Giới thiệu doanh nghiệp &amp; Sứ mệnh</label>
                  <Textarea
                    rows={3}
                    placeholder="Tóm tắt hoạt động cốt lõi, sứ mệnh, giá trị cốt lõi và quy mô doanh nghiệp..."
                    value={formData.business_profile.company_intro || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, company_intro: e.target.value },
                      })
                    }
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-blue-500 focus:ring-blue-500/20"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Lịch sử hình thành &amp; Cột mốc thực tế</label>
                  <Textarea
                    rows={3}
                    placeholder="Năm thành lập, các cột mốc phát triển nổi bật đã được kiểm chứng..."
                    value={formData.business_profile.company_history || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, company_history: e.target.value },
                      })
                    }
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-blue-500 focus:ring-blue-500/20"
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Vấn đề doanh nghiệp giải quyết cho khách hàng</label>
                  <Textarea
                    rows={2}
                    placeholder="Nỗi đau, rào cản hoặc nhu cầu thực tế mà sản phẩm/dịch vụ giải quyết triệt để..."
                    value={formData.business_profile.problems_solved || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, problems_solved: e.target.value },
                      })
                    }
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-blue-500 focus:ring-blue-500/20"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Điểm khác biệt vượt trội so với đối thủ</label>
                  <Textarea
                    rows={2}
                    placeholder="Điểm độc đáo về công nghệ, bằng sáng chế, quy trình, dịch vụ hậu mãi vượt trội..."
                    value={formData.business_profile.competitive_differentiation || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: {
                          ...formData.business_profile,
                          competitive_differentiation: e.target.value,
                        },
                      })
                    }
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-blue-500 focus:ring-blue-500/20"
                  />
                </div>
              </div>

              {/* Target Personas & USPs */}
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="rounded-2xl border border-slate-200/80 bg-slate-50/60 p-3.5 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-800 flex items-center gap-1.5">
                      <Target className="h-3.5 w-3.5 text-blue-600" />
                      Đối tượng khách hàng mục tiêu (Personas)
                    </label>
                    <span className="text-[10px] text-slate-400">{formData.target_personas.length} đối tượng</span>
                  </div>
                  <div className="flex gap-2">
                    <Input
                      placeholder="Ví dụ: Chủ phòng khám nha khoa, Bác sĩ trưởng..."
                      value={personaInput}
                      onChange={(e) => setPersonaInput(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                          e.preventDefault();
                          addTag('target_personas', personaInput, setPersonaInput);
                        }
                      }}
                      className="h-9 rounded-xl text-xs bg-white"
                    />
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => addTag('target_personas', personaInput, setPersonaInput)}
                      className="h-9 px-3 rounded-xl text-xs font-medium text-slate-700 bg-white shrink-0 hover:bg-slate-100"
                    >
                      Thêm
                    </Button>
                  </div>
                  <div className="flex flex-wrap gap-1.5 pt-0.5 min-h-[28px]">
                    {formData.target_personas.length === 0 ? (
                      <span className="text-[11px] text-slate-400 italic">Chưa thêm đối tượng mục tiêu</span>
                    ) : (
                      formData.target_personas.map((item, idx) => (
                        <Badge key={idx} variant="outline" className="gap-1.5 py-1 px-2.5 rounded-lg text-xs bg-white border-slate-200 font-medium text-slate-700 shadow-2xs">
                          {item}
                          <button
                            type="button"
                            onClick={() => removeTag('target_personas', idx)}
                            className="ml-0.5 rounded-full p-0.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50"
                          >
                            ×
                          </button>
                        </Badge>
                      ))
                    )}
                  </div>
                </div>

                <div className="rounded-2xl border border-slate-200/80 bg-slate-50/60 p-3.5 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-800 flex items-center gap-1.5">
                      <Sparkles className="h-3.5 w-3.5 text-emerald-600" />
                      Lợi thế cạnh tranh độc nhất (USPs)
                    </label>
                    <span className="text-[10px] text-slate-400">{formData.unique_selling_points.length} USPs</span>
                  </div>
                  <div className="flex gap-2">
                    <Input
                      placeholder="Ví dụ: Bảo hành trọn đời, Độc quyền công nghệ AI..."
                      value={uspInput}
                      onChange={(e) => setUspInput(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                          e.preventDefault();
                          addTag('unique_selling_points', uspInput, setUspInput);
                        }
                      }}
                      className="h-9 rounded-xl text-xs bg-white"
                    />
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => addTag('unique_selling_points', uspInput, setUspInput)}
                      className="h-9 px-3 rounded-xl text-xs font-medium text-slate-700 bg-white shrink-0 hover:bg-slate-100"
                    >
                      Thêm
                    </Button>
                  </div>
                  <div className="flex flex-wrap gap-1.5 pt-0.5 min-h-[28px]">
                    {formData.unique_selling_points.length === 0 ? (
                      <span className="text-[11px] text-slate-400 italic">Chưa thêm USP nào</span>
                    ) : (
                      formData.unique_selling_points.map((item, idx) => (
                        <Badge
                          key={idx}
                          variant="secondary"
                          className="gap-1.5 py-1 px-2.5 rounded-lg text-xs bg-emerald-50 text-emerald-800 border border-emerald-200/80 font-medium shadow-2xs"
                        >
                          ✓ {item}
                          <button
                            type="button"
                            onClick={() => removeTag('unique_selling_points', idx)}
                            className="ml-0.5 rounded-full p-0.5 text-emerald-600 hover:text-rose-600 hover:bg-rose-100/60"
                          >
                            ×
                          </button>
                        </Badge>
                      ))
                    )}
                  </div>
                </div>
              </div>

              {/* Product Catalog */}
              <div className="space-y-3 rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <div className="flex h-7 w-7 items-center justify-center rounded-lg bg-blue-100/80 text-blue-700">
                      <Package className="h-4 w-4" />
                    </div>
                    <div>
                      <h4 className="text-xs sm:text-sm font-bold text-slate-900">Danh mục Sản phẩm &amp; Dịch vụ trọng tâm</h4>
                      <p className="text-[11px] text-slate-500">AI sẽ tự động lồng ghép sản phẩm và link phù hợp vào bài viết</p>
                    </div>
                  </div>
                  <Badge variant="outline" className="text-xs bg-white">
                    {formData.product_catalog.length} sản phẩm
                  </Badge>
                </div>

                <div className="grid gap-2.5 sm:grid-cols-12 bg-white p-3 rounded-xl border border-slate-200/70 shadow-2xs">
                  <div className="sm:col-span-4">
                    <Input
                      placeholder="Tên sản phẩm / dịch vụ *"
                      value={newProdName}
                      onChange={(e) => setNewProdName(e.target.value)}
                      className="h-9 rounded-xl text-xs"
                    />
                  </div>
                  <div className="sm:col-span-4">
                    <Input
                      placeholder="Mô tả ngắn / Lợi ích chính"
                      value={newProdDesc}
                      onChange={(e) => setNewProdDesc(e.target.value)}
                      className="h-9 rounded-xl text-xs"
                    />
                  </div>
                  <div className="sm:col-span-4 flex gap-2">
                    <Input
                      placeholder="URL đích (https://...)"
                      value={newProdUrl}
                      onChange={(e) => setNewProdUrl(e.target.value)}
                      className="h-9 rounded-xl text-xs"
                    />
                    <Button
                      type="button"
                      size="sm"
                      onClick={addProduct}
                      className="h-9 px-4 rounded-xl text-xs font-semibold bg-blue-600 hover:bg-blue-700 text-white shrink-0 shadow-2xs"
                    >
                      Thêm
                    </Button>
                  </div>
                </div>

                {formData.product_catalog.length > 0 && (
                  <div className="space-y-2 pt-1 max-h-48 overflow-y-auto">
                    {formData.product_catalog.map((prod, idx) => (
                      <div
                        key={idx}
                        className="flex items-center justify-between rounded-xl bg-white border border-slate-200/70 px-3.5 py-2.5 text-xs shadow-2xs hover:border-slate-300 transition-colors"
                      >
                        <div className="flex items-center gap-3 overflow-hidden">
                          <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-[10px] font-bold text-slate-600">
                            {idx + 1}
                          </span>
                          <div className="truncate">
                            <span className="font-semibold text-slate-900 mr-2">{prod.name}</span>
                            {prod.description && <span className="text-slate-500 text-[11px]">- {prod.description}</span>}
                          </div>
                          {prod.url && (
                            <a
                              href={prod.url}
                              target="_blank"
                              rel="noreferrer"
                              className="inline-flex items-center gap-1 text-blue-600 hover:text-blue-800 hover:underline shrink-0 text-[11px] font-medium"
                            >
                              <ExternalLink className="h-3 w-3" />
                              Link
                            </a>
                          )}
                        </div>
                        <button
                          type="button"
                          onClick={() => removeProduct(idx)}
                          className="text-slate-400 hover:text-rose-600 text-xs font-medium px-2 py-1 rounded-md hover:bg-rose-50 transition-colors"
                        >
                          Xóa
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="grid gap-4 sm:grid-cols-3">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Chính sách bán hàng / Báo giá</label>
                  <Input
                    placeholder="Ví dụ: Miễn phí dùng thử 14 ngày, giá từ 199k..."
                    value={formData.business_profile.sales_policy || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, sales_policy: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Chính sách bảo hành / Cam kết</label>
                  <Input
                    placeholder="Ví dụ: Bảo hành chính hãng 5 năm, hoàn tiền 100%..."
                    value={formData.business_profile.warranty_policy || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, warranty_policy: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Thông tin liên hệ chính thức</label>
                  <Input
                    placeholder="Hotline, Email CSKH..."
                    value={formData.business_profile.contact_info || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, contact_info: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Địa chỉ phòng khám / Cơ sở chính thức</label>
                  <Textarea
                    rows={2}
                    placeholder="Ví dụ: 123 Lê Lợi, Phường Bến Thành, Quận 1, TP.HCM"
                    value={formData.business_profile.address || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, address: e.target.value },
                      })
                    }
                    className="rounded-xl border-slate-200 text-xs"
                  />
                </div>
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Bảng giá / Khoảng giá dịch vụ xác thực</label>
                  <Textarea
                    rows={2}
                    placeholder={"Ví dụ:\nBọc răng sứ Zirconia: 3.500.000 - 4.500.000 VNĐ/răng\nDán sứ Veneer: 6.000.000 - 8.000.000 VNĐ/răng"}
                    value={formData.business_profile.pricing_info || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        business_profile: { ...formData.business_profile, pricing_info: e.target.value },
                      })
                    }
                    className="rounded-xl border-slate-200 text-xs"
                  />
                </div>
              </div>
            </TabsContent>

            {/* 3.3: THÔNG TIN CHUYÊN MÔN VÀ ĐỘ TIN CẬY (E-E-A-T TIER A VERIFIED DATA) */}
            <TabsContent value="eeat" className="mt-4 space-y-4">
              <div className="rounded-[12px] border border-[#E9A23B]/25 bg-[#FEF6E7] p-4">
                <div className="flex items-start gap-3">
                  <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-[10px] bg-white/80 text-[#E9A23B]">
                    <ShieldCheck className="h-4.5 w-4.5" />
                  </div>
                  <div>
                    <h4 className="text-xs sm:text-sm font-semibold text-[#172B4D]">
                      Nguyên tắc Dữ liệu Xác thực E-E-A-T (Chống Bịa đặt / Anti-Hallucination)
                    </h4>
                    <p className="text-[11px] leading-relaxed text-[#667085] mt-0.5">
                      Hệ thống chỉ sử dụng các thông tin chuyên gia, bằng cấp, giấy phép và giải thưởng thực tế đã được bạn khai báo tại đây (Dữ liệu hạng A). Nếu để trống, AI sẽ <strong className="text-[#172B4D]">tuyệt đối không tự suy diễn hoặc bịa đặt</strong> tên chuyên gia, số giấy phép hay chứng chỉ giả mạo.
                    </p>
                  </div>
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-700">Đội ngũ chuyên gia &amp; Cố vấn</label>
                    <span className="text-[10px] text-slate-400">1 người + chức danh / dòng</span>
                  </div>
                  <Textarea
                    rows={3}
                    placeholder={"Ví dụ:\nBS.CKI Nguyễn Văn A - Giám đốc chuyên môn (15 năm kinh nghiệm)\nThS. Luật sư Trần Thị B - Đoàn Luật sư TP.HCM"}
                    value={expertTeamText}
                    onChange={(e) => setExpertTeamText(e.target.value)}
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-amber-500 focus:ring-amber-500/20"
                  />
                </div>

                <div className="space-y-1.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-700">Bằng cấp &amp; Chứng chỉ đã xác minh</label>
                    <span className="text-[10px] text-slate-400">1 bằng cấp / dòng</span>
                  </div>
                  <Textarea
                    rows={3}
                    placeholder={"Ví dụ:\nChứng nhận ISO 27001:2022 về An toàn thông tin\nChứng chỉ hành nghề số 01234/BYT-CCHN\nChứng chỉ Master Scrum Alliance"}
                    value={qualificationsText}
                    onChange={(e) => setQualificationsText(e.target.value)}
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-amber-500 focus:ring-amber-500/20"
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Giấy phép hoạt động &amp; Pháp lý (nếu có)</label>
                  <Input
                    placeholder="Ví dụ: Giấy phép hoạt động khám chữa bệnh số 123/BYT-GPHĐ..."
                    value={formData.eeat_credentials.operating_license || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        eeat_credentials: { ...formData.eeat_credentials, operating_license: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Bác sĩ / Chuyên gia chịu trách nhiệm duyệt bài</label>
                  <Input
                    placeholder="Ví dụ: BS.CKI Nguyễn Văn An..."
                    value={formData.eeat_credentials.content_reviewer || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        eeat_credentials: { ...formData.eeat_credentials, content_reviewer: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-slate-700">Chuyên khoa &amp; Chứng chỉ hành nghề của Bác sĩ duyệt bài</label>
                <Input
                  placeholder="Ví dụ: Chuyên khoa Răng Hàm Mặt - CCHN số 005678/HCM-CCHN"
                  value={formData.eeat_credentials.content_reviewer_credentials || ''}
                  onChange={(e) =>
                    setFormData({
                      ...formData,
                      eeat_credentials: { ...formData.eeat_credentials, content_reviewer_credentials: e.target.value },
                    })
                  }
                  className="h-9.5 rounded-xl text-xs"
                />
              </div>

              {/* Verified Claims (Bắt buộc có bằng chứng & người xác nhận) */}
              <div className="space-y-3 rounded-xl border border-emerald-200 bg-emerald-50/40 p-3.5">
                <div className="flex items-center justify-between gap-2">
                  <div>
                    <label className="text-xs font-semibold text-slate-800">
                      Tuyên bố đã xác minh (Verified Claims — có bằng chứng &amp; người xác nhận)
                    </label>
                    <p className="text-[11px] text-slate-500">
                      USP không mặc nhiên là đã xác minh. Chỉ các claim có đủ bằng chứng và người xác nhận dưới đây mới vượt qua cổng kiểm duyệt tự động.
                    </p>
                  </div>
                </div>

                <div className="grid gap-2 sm:grid-cols-3">
                  <Input
                    placeholder="Nội dung tuyên bố (vd: Bảo hành chính hãng 10 năm)"
                    value={newClaimText}
                    onChange={(e) => setNewClaimText(e.target.value)}
                    className="h-9 rounded-lg text-xs bg-white"
                  />
                  <Input
                    placeholder="Bằng chứng / URL tài liệu chứng minh"
                    value={newClaimEvidence}
                    onChange={(e) => setNewClaimEvidence(e.target.value)}
                    className="h-9 rounded-lg text-xs bg-white"
                  />
                  <div className="flex gap-2">
                    <Input
                      placeholder="Người xác nhận (vd: BS. Nguyễn Văn An)"
                      value={newClaimVerifier}
                      onChange={(e) => setNewClaimVerifier(e.target.value)}
                      className="h-9 rounded-lg text-xs bg-white"
                    />
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      className="h-9 shrink-0 rounded-lg text-xs"
                      onClick={() => {
                        if (!newClaimText.trim() || !newClaimEvidence.trim() || !newClaimVerifier.trim()) {
                          toast.error('Cần nhập đủ: Tuyên bố, Bằng chứng và Người xác nhận.');
                          return;
                        }
                        const current = formData.eeat_credentials.verified_claims || [];
                        setFormData({
                          ...formData,
                          eeat_credentials: {
                            ...formData.eeat_credentials,
                            verified_claims: [
                              ...current,
                              {
                                claim: newClaimText.trim(),
                                evidence: newClaimEvidence.trim(),
                                verified_by: newClaimVerifier.trim(),
                                verified_at: new Date().toISOString().slice(0, 10),
                              },
                            ],
                          },
                        });
                        setNewClaimText('');
                        setNewClaimEvidence('');
                        setNewClaimVerifier('');
                      }}
                    >
                      Thêm
                    </Button>
                  </div>
                </div>

                {(formData.eeat_credentials.verified_claims || []).length > 0 && (
                  <div className="space-y-1.5">
                    {(formData.eeat_credentials.verified_claims || []).map((item, idx) => (
                      <div
                        key={idx}
                        className="flex items-start justify-between gap-2 rounded-lg border border-emerald-200/80 bg-white px-3 py-2 text-xs"
                      >
                        <div className="min-w-0 space-y-0.5">
                          <div className="font-semibold text-slate-800">{item.claim}</div>
                          <div className="text-[11px] text-slate-500">
                            Bằng chứng: <span className="text-slate-700">{item.evidence}</span> · Xác nhận bởi:{' '}
                            <span className="font-medium text-emerald-700">{item.verified_by}</span>
                            {item.verified_at ? ` (${item.verified_at})` : ''}
                          </div>
                        </div>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="h-6 px-2 text-[11px] text-red-600 hover:bg-red-50"
                          onClick={() => {
                            const updated = (formData.eeat_credentials.verified_claims || []).filter((_, i) => i !== idx);
                            setFormData({
                              ...formData,
                              eeat_credentials: { ...formData.eeat_credentials, verified_claims: updated },
                            });
                          }}
                        >
                          Xóa
                        </Button>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="grid gap-4 sm:grid-cols-3">
                <div className="space-y-1.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-700">Thành tựu &amp; Giải thưởng</label>
                    <span className="text-[10px] text-slate-400">1 giải thưởng / dòng</span>
                  </div>
                  <Textarea
                    rows={3}
                    placeholder="Ví dụ:\nGiải thưởng Sao Khuê 2024\nTop 10 Thương hiệu Dịch vụ Tiêu biểu"
                    value={achievementsText}
                    onChange={(e) => setAchievementsText(e.target.value)}
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-amber-500 focus:ring-amber-500/20"
                  />
                </div>

                <div className="space-y-1.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-700">Đối tác &amp; Hợp tác chiến lược</label>
                    <span className="text-[10px] text-slate-400">1 đối tác / dòng</span>
                  </div>
                  <Textarea
                    rows={3}
                    placeholder="Ví dụ:\nĐối tác Vàng Microsoft\nĐối tác chiến lược Viện Nghiên cứu Răng Hàm Mặt"
                    value={partnersText}
                    onChange={(e) => setPartnersText(e.target.value)}
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-amber-500 focus:ring-amber-500/20"
                  />
                </div>

                <div className="space-y-1.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-slate-700">Nguồn tài liệu chuyên môn tham chiếu</label>
                    <span className="text-[10px] text-slate-400">1 nguồn / dòng</span>
                  </div>
                  <Textarea
                    rows={3}
                    placeholder="Ví dụ:\nBộ Y tế Việt Nam\nGoogle Search Central Documentation\nPubMed / WHO"
                    value={referencesText}
                    onChange={(e) => setReferencesText(e.target.value)}
                    className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-amber-500 focus:ring-amber-500/20"
                  />
                </div>
              </div>
            </TabsContent>

            {/* 3.4: ĐỊNH HƯỚNG THƯƠNG HIỆU & TỪ VỰNG */}
            <TabsContent value="brand" className="mt-4 space-y-4">
              <div className="space-y-2">
                <div className="flex items-center justify-between">
                  <label className="text-xs font-semibold text-slate-700">
                    Giọng văn thương hiệu (Tone of Voice) <span className="text-destructive">*</span>
                  </label>
                  <span className="text-[11px] text-slate-500">Định hình phong thái truyền tải trong mọi bài viết</span>
                </div>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                  {TONE_OPTIONS.map((opt) => {
                    const isSelected = formData.tone_of_voice === opt.value;
                    return (
                      <button
                        key={opt.value}
                        type="button"
                        onClick={() => setFormData({ ...formData, tone_of_voice: opt.value })}
                        className={`group relative flex flex-col items-start p-2.5 rounded-xl border text-left transition-all cursor-pointer ${
                          isSelected
                            ? 'border-blue-500 bg-blue-50/70 text-blue-900 shadow-xs ring-1 ring-blue-400/40'
                            : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/80 text-slate-700'
                        }`}
                      >
                        <div className="flex items-center justify-between w-full">
                          <span className={`text-xs font-bold ${isSelected ? 'text-blue-700' : 'text-slate-800'}`}>
                            {opt.label}
                          </span>
                          {isSelected && (
                            <span className="flex h-4 w-4 items-center justify-center rounded-full bg-blue-600 text-[10px] text-white">
                              ✓
                            </span>
                          )}
                        </div>
                        <span className="text-[10px] text-slate-500 mt-1 line-clamp-1">
                          {opt.value === 'professional' && 'Chuyên nghiệp, chính xác, tin cậy'}
                          {opt.value === 'friendly' && 'Gần gũi, ấm áp, thấu cảm'}
                          {opt.value === 'authoritative' && 'Uy quyền, chuyên sâu, học thuật'}
                          {opt.value === 'casual' && 'Tự nhiên, trò chuyện, thoải mái'}
                          {opt.value === 'inspirational' && 'Truyền cảm hứng, tạo động lực'}
                          {opt.value === 'humorous' && 'Dí dỏm, thú vị, cuốn hút'}
                          {opt.value === 'technical' && 'Chuẩn xác kỹ thuật, chi tiết'}
                        </span>
                      </button>
                    );
                  })}
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Phong cách viết chi tiết</label>
                  <Input
                    placeholder="Ví dụ: Chuyên gia tận tâm, phân tích logic, dẫn chứng rõ ràng..."
                    value={formData.brand_orientation.writing_style || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        brand_orientation: { ...formData.brand_orientation, writing_style: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Cách xưng hô chuẩn trong bài</label>
                  <Input
                    placeholder="Ví dụ: Xưng 'Aura Dental' / 'Chúng tôi' - Gọi 'Bạn' hoặc 'Quý khách'..."
                    value={formData.brand_orientation.pronouns_addressing || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        brand_orientation: { ...formData.brand_orientation, pronouns_addressing: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Khẩu hiệu / Tagline định vị thương hiệu</label>
                  <Input
                    placeholder="Ví dụ: Đồng hành kiến tạo nụ cười hoàn mỹ"
                    value={formData.tagline}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        tagline: e.target.value,
                        brand_orientation: { ...formData.brand_orientation, brand_positioning: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>

                <div className="space-y-1.5">
                  <label className="text-xs font-semibold text-slate-700">Lời kêu gọi hành động (CTA) ưu tiên</label>
                  <Input
                    placeholder="Ví dụ: Đăng ký tư vấn miễn phí ngay hôm nay / Nhận ưu đãi 30%..."
                    value={formData.brand_orientation.priority_cta || ''}
                    onChange={(e) =>
                      setFormData({
                        ...formData,
                        brand_orientation: { ...formData.brand_orientation, priority_cta: e.target.value },
                      })
                    }
                    className="h-9.5 rounded-xl text-xs"
                  />
                </div>
              </div>

              {/* Taboo Words & Preferred Terms */}
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="rounded-2xl border border-rose-200/80 bg-rose-50/40 p-3.5 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-rose-800 flex items-center gap-1.5">
                      <ShieldAlert className="h-3.5 w-3.5 text-rose-600" />
                      Từ ngữ cấm kỵ (Taboo Words)
                    </label>
                    <span className="text-[10px] text-rose-600 font-semibold">{formData.taboo_words.length} từ cấm</span>
                  </div>
                  <div className="flex gap-2">
                    <Input
                      placeholder="Ví dụ: cam kết 100%, rẻ nhất, chữa khỏi hoàn toàn..."
                      value={tabooInput}
                      onChange={(e) => setTabooInput(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                          e.preventDefault();
                          addTag('taboo_words', tabooInput, setTabooInput);
                        }
                      }}
                      className="h-9 rounded-xl text-xs bg-white border-rose-200"
                    />
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => addTag('taboo_words', tabooInput, setTabooInput)}
                      className="h-9 px-3 rounded-xl text-xs font-semibold text-rose-700 border-rose-200 bg-white hover:bg-rose-100/60 shrink-0"
                    >
                      Thêm
                    </Button>
                  </div>
                  <div className="flex flex-wrap gap-1.5 pt-0.5 min-h-[28px]">
                    {formData.taboo_words.length === 0 ? (
                      <span className="text-[11px] text-slate-400 italic">Chưa khai báo từ cấm</span>
                    ) : (
                      formData.taboo_words.map((item, idx) => (
                        <Badge key={idx} variant="destructive" className="gap-1.5 py-1 px-2.5 rounded-lg text-xs bg-rose-600 text-white shadow-2xs">
                          {item}
                          <button
                            type="button"
                            onClick={() => removeTag('taboo_words', idx)}
                            className="ml-0.5 rounded-full p-0.5 hover:bg-rose-700"
                          >
                            ×
                          </button>
                        </Badge>
                      ))
                    )}
                  </div>
                </div>

                <div className="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-3.5 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-semibold text-emerald-800 flex items-center gap-1.5">
                      <ShieldCheck className="h-3.5 w-3.5 text-emerald-600" />
                      Thuật ngữ khuyến khích dùng (Preferred Terms)
                    </label>
                    <span className="text-[10px] text-emerald-700 font-semibold">{formData.preferred_terms.length} từ</span>
                  </div>
                  <div className="flex gap-2">
                    <Input
                      placeholder="Ví dụ: chuẩn y khoa, cá nhân hóa, tối ưu hóa..."
                      value={preferredInput}
                      onChange={(e) => setPreferredInput(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                          e.preventDefault();
                          addTag('preferred_terms', preferredInput, setPreferredInput);
                        }
                      }}
                      className="h-9 rounded-xl text-xs bg-white border-emerald-200"
                    />
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => addTag('preferred_terms', preferredInput, setPreferredInput)}
                      className="h-9 px-3 rounded-xl text-xs font-semibold text-emerald-800 border-emerald-200 bg-white hover:bg-emerald-100/60 shrink-0"
                    >
                      Thêm
                    </Button>
                  </div>
                  <div className="flex flex-wrap gap-1.5 pt-0.5 min-h-[28px]">
                    {formData.preferred_terms.length === 0 ? (
                      <span className="text-[11px] text-slate-400 italic">Chưa khai báo từ ưu tiên</span>
                    ) : (
                      formData.preferred_terms.map((item, idx) => (
                        <Badge key={idx} variant="secondary" className="gap-1.5 py-1 px-2.5 rounded-lg text-xs bg-emerald-100 text-emerald-800 border border-emerald-200 shadow-2xs">
                          {item}
                          <button
                            type="button"
                            onClick={() => removeTag('preferred_terms', idx)}
                            className="ml-0.5 rounded-full p-0.5 hover:bg-emerald-200"
                          >
                            ×
                          </button>
                        </Badge>
                      ))
                    )}
                  </div>
                </div>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-slate-700">Quy tắc biên tập đặc thù riêng biệt (Custom Rules)</label>
                <Textarea
                  rows={2}
                  placeholder="Các chỉ đạo đặc thù khác dành riêng cho bài viết của thương hiệu này (ví dụ: luôn trích dẫn nguồn luật, không so sánh trực tiếp tên đối thủ A)..."
                  value={formData.custom_rules}
                  onChange={(e) => setFormData({ ...formData, custom_rules: e.target.value })}
                  className="rounded-xl border-slate-200 text-xs sm:text-sm focus:border-blue-500 focus:ring-blue-500/20"
                />
              </div>

              <div className="flex items-center gap-2.5 rounded-xl border border-slate-200/80 bg-slate-50/70 p-3">
                <input
                  type="checkbox"
                  id="is_default"
                  checked={formData.is_default}
                  onChange={(e) => setFormData({ ...formData, is_default: e.target.checked })}
                  className="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                />
                <label htmlFor="is_default" className="text-xs font-semibold text-slate-800 cursor-pointer flex items-center gap-1.5">
                  <Star className="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
                  Đặt làm Hồ sơ Doanh nghiệp mặc định cho Website này
                </label>
              </div>
            </TabsContent>
          </Tabs>

          <DialogFooter className="mt-5 pt-3 border-t border-[#E8EDF3] flex flex-row items-center justify-between sm:justify-end gap-2.5 sticky bottom-0 bg-white/95 backdrop-blur-xs -mx-6 -mb-6 px-6 py-3.5 rounded-b-[16px]">
            <Button
              type="button"
              variant="outline"
              onClick={() => setIsDialogOpen(false)}
              disabled={isSubmitting}
              className="h-9 px-4 rounded-[9px] text-xs font-semibold text-[#667085] hover:text-[#172B4D] border-[#E8EDF3] hover:bg-[#F8FAFC]"
            >
              Hủy
            </Button>
            <Button
              type="button"
              onClick={handleSave}
              disabled={isSubmitting}
              className="h-9 px-5 rounded-[9px] text-xs font-semibold gap-2 bg-[#2583E9] hover:bg-[#1474D4] text-white"
            >
              {isSubmitting ? (
                <Loader2 className="h-4 w-4 animate-spin" />
              ) : (
                <CheckCircle2 className="h-4 w-4" />
              )}
              {editingId ? 'Cập nhật Hồ sơ Doanh nghiệp' : 'Lưu Hồ sơ Doanh nghiệp'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <QuickOnboardingScannerModal
        open={isQuickScanOpen}
        onOpenChange={setIsQuickScanOpen}
        defaultWebsiteId={selectedWebsiteId}
      />

      <StyleCloningModal
        open={isStyleCloneOpen}
        onOpenChange={setIsStyleCloneOpen}
        brands={brandProfiles}
      />
    </div>
  );
}
