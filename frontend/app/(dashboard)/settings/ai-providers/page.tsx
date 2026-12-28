'use client';

import React, { useEffect, useState } from 'react';
import {
  Cpu,
  KeyRound,
  Sparkles,
  CheckCircle2,
  AlertCircle,
  Save,
  Loader2,
  ShieldCheck,
  Zap,
  Crown,
  Image as ImageIcon,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';

interface ProviderStatus {
  configured: boolean;
  source: 'workspace' | 'env' | 'none';
  masked_key: string | null;
}

interface AIProviderConfig {
  hybrid_routing_enabled: boolean;
  writing_provider: 'auto' | 'anthropic' | 'openai' | 'gemini';
  writing_quality_tier: 'standard' | 'premium';
  image_source_strategy: 'stock' | 'hybrid' | 'ai';
  anthropic_writing_model: string;
  openai_writing_model: string;
  openai_premium_model: string;
  gemini_utility_model: string;
  providers: {
    anthropic?: ProviderStatus;
    openai: ProviderStatus;
    gemini: ProviderStatus;
    pexels?: ProviderStatus;
    unsplash?: ProviderStatus;
  };
  estimated_cost_per_article: {
    standard_usd: number;
    standard_vnd: number;
    premium_usd: number;
    premium_vnd: number;
    claude_sonnet_usd?: number;
    claude_sonnet_vnd?: number;
  };
}

export default function AIProvidersSettingsPage() {
  const [config, setConfig] = useState<AIProviderConfig | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  // Form states
  const [anthropicKey, setAnthropicKey] = useState('');
  const [openAiKey, setOpenAiKey] = useState('');
  const [geminiKey, setGeminiKey] = useState('');
  const [pexelsKey, setPexelsKey] = useState('');
  const [unsplashKey, setUnsplashKey] = useState('');
  const [hybridEnabled, setHybridEnabled] = useState(true);
  const [writingProvider, setWritingProvider] = useState<'auto' | 'anthropic' | 'openai' | 'gemini'>('auto');
  const [qualityTier, setQualityTier] = useState<'standard' | 'premium'>('standard');
  const [imageStrategy, setImageStrategy] = useState<'stock' | 'hybrid' | 'ai'>('stock');
  const [anthropicWritingModel, setAnthropicWritingModel] = useState('claude-sonnet-4-6');
  const [openAiWritingModel, setOpenAiWritingModel] = useState('gpt-4.1-mini');
  const [openAiPremiumModel, setOpenAiPremiumModel] = useState('gpt-4.1');
  const [geminiUtilityModel, setGeminiUtilityModel] = useState('gemini-2.5-flash');

  const fetchConfig = async () => {
    setLoading(true);
    try {
      const res = await apiClient.get<{ data: AIProviderConfig }>('/settings/ai-providers');
      const data = res.data.data;
      setConfig(data);
      setHybridEnabled(data.hybrid_routing_enabled);
      setWritingProvider(
        data.writing_provider === 'anthropic' ||
          data.writing_provider === 'openai' ||
          data.writing_provider === 'gemini'
          ? data.writing_provider
          : 'auto'
      );
      setQualityTier(data.writing_quality_tier === 'premium' ? 'premium' : 'standard');
      setImageStrategy(
        data.image_source_strategy === 'ai' || data.image_source_strategy === 'hybrid'
          ? data.image_source_strategy
          : 'stock'
      );
      setAnthropicWritingModel(data.anthropic_writing_model || 'claude-sonnet-4-6');
      setOpenAiWritingModel(data.openai_writing_model || 'gpt-4.1-mini');
      setOpenAiPremiumModel(data.openai_premium_model || 'gpt-4.1');
      setGeminiUtilityModel(data.gemini_utility_model || 'gemini-2.5-flash');
    } catch {
      toast.error('Không thể tải cấu hình AI Providers.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchConfig();
  }, []);

  const handleSave = async () => {
    setSaving(true);
    try {
      const payload: Record<string, unknown> = {
        hybrid_routing_enabled: hybridEnabled,
        writing_provider: writingProvider,
        writing_quality_tier: qualityTier,
        image_source_strategy: imageStrategy,
        anthropic_writing_model: anthropicWritingModel.trim() || 'claude-sonnet-4-6',
        openai_writing_model: openAiWritingModel.trim() || 'gpt-4.1-mini',
        openai_premium_model: openAiPremiumModel.trim() || 'gpt-4.1',
        gemini_utility_model: geminiUtilityModel.trim() || 'gemini-2.5-flash',
      };

      if (anthropicKey.trim() !== '') {
        payload.anthropic_api_key = anthropicKey.trim();
      }
      if (openAiKey.trim() !== '') {
        payload.openai_api_key = openAiKey.trim();
      }
      if (geminiKey.trim() !== '') {
        payload.gemini_api_key = geminiKey.trim();
      }
      if (pexelsKey.trim() !== '') {
        payload.pexels_api_key = pexelsKey.trim();
      }
      if (unsplashKey.trim() !== '') {
        payload.unsplash_access_key = unsplashKey.trim();
      }

      const res = await apiClient.put<{ data: AIProviderConfig; message: string }>(
        '/settings/ai-providers',
        payload
      );
      setConfig(res.data.data);
      setAnthropicKey('');
      setOpenAiKey('');
      setGeminiKey('');
      setPexelsKey('');
      setUnsplashKey('');
      toast.success(res.data.message || 'Đã lưu cấu hình AI Providers thành công!');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Lỗi khi lưu cấu hình AI.';
      toast.error(msg);
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <div className="max-w-4xl mx-auto space-y-4">
        <Skeleton className="h-24 w-full rounded-[14px]" />
        <Skeleton className="h-64 w-full rounded-[14px]" />
      </div>
    );
  }

  return (
    <div className="max-w-4xl mx-auto space-y-6 pb-10">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-[#172B4D] tracking-tight flex items-center gap-2.5">
            <span className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <Cpu className="h-5 w-5" />
            </span>
            Cấu hình AI Providers &amp; Hybrid Routing
          </h1>
          <p className="text-sm text-[#667085] mt-1">
            Kết hợp sức mạnh <strong className="text-[#172B4D]">Gemini 2.5 Flash</strong> (nghiên cứu Top SERP, Fact Sheet, Outline, QA siêu rẻ) + <strong className="text-[#172B4D]">Claude Sonnet / OpenAI</strong> (viết bài tiếng Việt tự nhiên như người thật, chuẩn Google People-First).
          </p>
        </div>
        <Button onClick={handleSave} disabled={saving}>
          {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
          Lưu cấu hình
        </Button>
      </div>

      {/* API Keys Card */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <KeyRound className="h-4 w-4 text-[#2583E9]" />
            API Keys (Mã hóa an toàn cấp Workspace)
          </CardTitle>
          <CardDescription>
            API Key được mã hóa bằng chuẩn AES-256 trên máy chủ và không bao giờ hiển thị lại dạng văn bản gốc.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-5">
          {/* Anthropic Claude Sonnet Key */}
          <div className="space-y-2">
            <div className="flex items-center justify-between flex-wrap gap-2">
              <label className="text-sm font-semibold text-[#172B4D] flex items-center gap-1.5">
                Anthropic (Claude Sonnet) API Key
                <Badge className="bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF] text-[10px]">Khuyên dùng viết bài</Badge>
              </label>
              {config?.providers.anthropic?.configured ? (
                <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5]">
                  <CheckCircle2 className="h-3.5 w-3.5 mr-1" />
                  Đã kết nối ({config.providers.anthropic.masked_key}) • Nguồn: {config.providers.anthropic.source}
                </Badge>
              ) : (
                <Badge variant="outline" className="text-[#667085] border-[#E8EDF3] bg-[#F8FAFC]">
                  <AlertCircle className="h-3.5 w-3.5 mr-1" />
                  Chưa nhập key (Tùy chọn)
                </Badge>
              )}
            </div>
            <Input
              type="password"
              autoComplete="new-password"
              placeholder="sk-ant-... (Nhập để dùng Claude Sonnet viết bài tự nhiên như người thật)"
              value={anthropicKey}
              onChange={(e) => setAnthropicKey(e.target.value)}
            />
          </div>

          {/* OpenAI Key */}
          <div className="space-y-2">
            <div className="flex items-center justify-between flex-wrap gap-2">
              <label className="text-sm font-semibold text-[#172B4D]">OpenAI (ChatGPT) API Key</label>
              {config?.providers.openai.configured ? (
                <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5]">
                  <CheckCircle2 className="h-3.5 w-3.5 mr-1" />
                  Đã kết nối ({config.providers.openai.masked_key}) • Nguồn: {config.providers.openai.source}
                </Badge>
              ) : (
                <Badge variant="outline" className="text-[#E9A23B] border-[#E9A23B]/30 bg-[#FEF6E7]">
                  <AlertCircle className="h-3.5 w-3.5 mr-1" />
                  Chưa nhập key (đang tự động fallback sang Gemini)
                </Badge>
              )}
            </div>
            <Input
              type="password"
              autoComplete="new-password"
              placeholder="sk-proj-... (Để trống nếu giữ nguyên key hiện tại)"
              value={openAiKey}
              onChange={(e) => setOpenAiKey(e.target.value)}
            />
          </div>

          {/* Gemini Key */}
          <div className="space-y-2">
            <div className="flex items-center justify-between flex-wrap gap-2">
              <label className="text-sm font-semibold text-[#172B4D]">Google Gemini API Key</label>
              {config?.providers.gemini.configured ? (
                <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5]">
                  <CheckCircle2 className="h-3.5 w-3.5 mr-1" />
                  Đã kết nối ({config.providers.gemini.masked_key}) • Nguồn: {config.providers.gemini.source}
                </Badge>
              ) : (
                <Badge variant="outline" className="text-[#E35D5B] border-[#E35D5B]/30 bg-[#FEF2F2]">
                  <AlertCircle className="h-3.5 w-3.5 mr-1" />
                  Chưa cấu hình
                </Badge>
              )}
            </div>
            <Input
              type="password"
              autoComplete="new-password"
              placeholder="AIzaSy... (Để trống nếu giữ nguyên key hiện tại)"
              value={geminiKey}
              onChange={(e) => setGeminiKey(e.target.value)}
            />
          </div>
        </CardContent>
      </Card>

      {/* Hybrid Routing & Quality Tier */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Sparkles className="h-4 w-4 text-[#2583E9]" />
            Phân vai Multi-Model AI &amp; Tối ưu Chi phí
          </CardTitle>
          <CardDescription>
            Tự động chia việc thông minh: Gemini 2.5 Flash xử lý tác vụ nặng dữ liệu (Quét web, SERP, Fact Sheet, Outline, SEO Metadata, QA siêu rẻ) — Claude Sonnet / OpenAI tập trung viết bài chính.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-5">
          <label className="flex items-center justify-between rounded-[12px] border border-[#E8EDF3] p-3.5 cursor-pointer hover:bg-[#F8FAFC] transition-colors">
            <div>
              <p className="text-sm font-semibold text-[#172B4D]">Bật Hybrid Multi-Model Routing (Khuyên dùng)</p>
              <p className="text-xs text-[#667085] mt-0.5">
                Tự động dùng Claude Sonnet / OpenAI cho bước Viết bài và Gemini 2.5 Flash cho bước Research/Outline/SEO/QA. Nếu thiếu 1 key sẽ tự fallback an toàn.
              </p>
            </div>
            <input
              type="checkbox"
              checked={hybridEnabled}
              onChange={(e) => setHybridEnabled(e.target.checked)}
              className="h-5 w-5 rounded border-[#E8EDF3] accent-[#2583E9]"
            />
          </label>

          <div className="space-y-2">
            <p className="text-xs font-semibold uppercase tracking-wide text-[#98A2B3]">
              Chọn AI Viết bài chính (Writing Engine)
            </p>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <button
                type="button"
                onClick={() => setWritingProvider('anthropic')}
                className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                  writingProvider === 'anthropic'
                    ? 'border-[#2583E9] bg-[#EAF3FF]/60 ring-1 ring-[#2583E9]/20'
                    : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
                }`}
              >
                <div className="flex items-center justify-between gap-1">
                  <span className="font-semibold text-sm text-[#172B4D]">Claude Sonnet</span>
                  <Badge className="bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF] text-[10px]">~900–1.150đ / bài</Badge>
                </div>
                <p className="text-xs text-[#667085] mt-1">
                  Văn phong tiếng Việt tự nhiên nhất như người thật, né dấu vết AI, giữ logic chuẩn Google People-First.
                </p>
              </button>

              <button
                type="button"
                onClick={() => setWritingProvider('openai')}
                className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                  writingProvider === 'openai'
                    ? 'border-[#2583E9] bg-[#EAF3FF]/60 ring-1 ring-[#2583E9]/20'
                    : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
                }`}
              >
                <div className="flex items-center justify-between gap-1">
                  <span className="font-semibold text-sm text-[#172B4D]">OpenAI ChatGPT</span>
                  <Badge className="bg-[#EAF3FF] text-[#3895E8] hover:bg-[#EAF3FF] text-[10px]">Tiết kiệm</Badge>
                </div>
                <p className="text-xs text-[#667085] mt-1">
                  Ổn định, chi phí tối ưu cho sản xuất hàng loạt theo gói Tiêu chuẩn hoặc Chuyên sâu.
                </p>
              </button>

              <button
                type="button"
                onClick={() => setWritingProvider('auto')}
                className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                  writingProvider === 'auto'
                    ? 'border-[#16A36A] bg-[#ECFDF5]/70 ring-1 ring-[#16A36A]/20'
                    : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
                }`}
              >
                <div className="flex items-center justify-between gap-1">
                  <span className="font-semibold text-sm text-[#172B4D]">Tự động (Auto)</span>
                  <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5] text-[10px]">Mặc định</Badge>
                </div>
                <p className="text-xs text-[#667085] mt-1">
                  Tự chọn theo cấu hình server và tự động fallback an toàn nếu 1 provider hết quota.
                </p>
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <button
              type="button"
              onClick={() => setQualityTier('standard')}
              className={`text-left rounded-[12px] border p-4 transition-all cursor-pointer ${
                qualityTier === 'standard'
                  ? 'border-[#2583E9] bg-[#EAF3FF]/60 ring-1 ring-[#2583E9]/20'
                  : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
              }`}
            >
              <div className="flex items-center justify-between">
                <span className="font-semibold text-sm text-[#172B4D] flex items-center gap-1.5">
                  <Zap className="h-4 w-4 text-[#2583E9]" />
                  Tiêu chuẩn (Siêu tiết kiệm)
                </span>
                <Badge className="bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF]">~150–200đ / bài</Badge>
              </div>
              <p className="text-xs text-[#667085] mt-1.5">
                Dùng <strong className="text-[#172B4D]">{openAiWritingModel}</strong> viết bài + <strong className="text-[#172B4D]">{geminiUtilityModel}</strong>{' '}xử lý nghiên cứu &amp; Fact Sheet. Tối ưu nhất cho sản xuất hàng loạt SaaS.
              </p>
            </button>

            <button
              type="button"
              onClick={() => setQualityTier('premium')}
              className={`text-left rounded-[12px] border p-4 transition-all cursor-pointer ${
                qualityTier === 'premium'
                  ? 'border-[#2583E9] bg-[#EAF3FF]/60 ring-1 ring-[#2583E9]/20'
                  : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
              }`}
            >
              <div className="flex items-center justify-between">
                <span className="font-semibold text-sm text-[#172B4D] flex items-center gap-1.5">
                  <Crown className="h-4 w-4 text-[#E9A23B]" />
                  Chuyên sâu (Pillar Page)
                </span>
                <Badge className="bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FEF6E7]">~750–1.000đ / bài</Badge>
              </div>
              <p className="text-xs text-[#667085] mt-1.5">
                Dùng <strong className="text-[#172B4D]">{openAiPremiumModel}</strong> cho văn phong sắc sảo, chiều sâu chuyên môn cao, thích hợp cho bài trụ cột (Pillar) và chuyển đổi cao.
              </p>
            </button>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
            <div className="space-y-1">
              <label className="text-xs font-medium text-[#667085]">Model Claude Sonnet</label>
              <Input value={anthropicWritingModel} onChange={(e) => setAnthropicWritingModel(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-[#667085]">Model OpenAI (Tiêu chuẩn)</label>
              <Input value={openAiWritingModel} onChange={(e) => setOpenAiWritingModel(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-[#667085]">Model OpenAI (Pillar/Pro)</label>
              <Input value={openAiPremiumModel} onChange={(e) => setOpenAiPremiumModel(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-[#667085]">Model Gemini (Research/QA)</label>
              <Input value={geminiUtilityModel} onChange={(e) => setGeminiUtilityModel(e.target.value)} />
            </div>
          </div>

          <div className="rounded-[12px] bg-[#F8FAFC] border border-[#E8EDF3] p-3.5 flex items-start gap-2.5 text-xs text-[#667085]">
            <ShieldCheck className="h-4 w-4 text-[#16A36A] shrink-0 mt-0.5" />
            <span>
              <strong className="text-[#172B4D]">Chuẩn Google People-First, E-E-A-T &amp; Chống Bịa 3 Lớp</strong> luôn được bật tự động: hệ thống trích xuất <em>Grounded Fact Sheet</em> từ Top SERP + Hồ sơ Doanh nghiệp, viết bằng <strong className="text-[#172B4D]">Claude Sonnet / OpenAI</strong> theo tiêu chuẩn chống spam Google (không nhồi từ khóa, không bịa số liệu, trả lời thẳng trọng tâm) và kiểm duyệt toàn bài qua QA Agent.
            </span>
          </div>
        </CardContent>
      </Card>

      {/* Image Source Strategy Card */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <ImageIcon className="h-4 w-4 text-[#16A36A]" />
            Nguồn Hình Ảnh Minh Họa (Tiết kiệm chi phí Token AI)
          </CardTitle>
          <CardDescription>
            Mặc định hệ thống lấy ảnh miễn phí từ các nền tảng ảnh Stock (Pexels, Unsplash, Wikimedia). Chỉ khi bạn chọn chế độ AI thì hệ thống mới gọi API tạo ảnh AI.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <button
              type="button"
              onClick={() => setImageStrategy('stock')}
              className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                imageStrategy === 'stock'
                  ? 'border-[#16A36A] bg-[#ECFDF5]/70 ring-1 ring-[#16A36A]/20'
                  : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
              }`}
            >
              <div className="flex items-center justify-between gap-1">
                <span className="font-semibold text-sm text-[#172B4D]">Ảnh Stock (Mặc định)</span>
                <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5]">0đ / ảnh</Badge>
              </div>
              <p className="text-xs text-[#667085] mt-1.5">
                Lấy ảnh miễn phí từ Pexels, Unsplash &amp; Wikimedia Commons. Tiết kiệm 100% phí tạo ảnh AI.
              </p>
            </button>

            <button
              type="button"
              onClick={() => setImageStrategy('hybrid')}
              className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                imageStrategy === 'hybrid'
                  ? 'border-[#2583E9] bg-[#EAF3FF]/60 ring-1 ring-[#2583E9]/20'
                  : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
              }`}
            >
              <div className="flex items-center justify-between gap-1">
                <span className="font-semibold text-sm text-[#172B4D]">Kết hợp (Hybrid)</span>
                <Badge className="bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF]">Linh hoạt</Badge>
              </div>
              <p className="text-xs text-[#667085] mt-1.5">
                Ưu tiên lấy ảnh Stock miễn phí trước; nếu chủ đề ngách không có ảnh Stock mới gọi AI tạo bổ sung.
              </p>
            </button>

            <button
              type="button"
              onClick={() => setImageStrategy('ai')}
              className={`text-left rounded-[12px] border p-3.5 transition-all cursor-pointer ${
                imageStrategy === 'ai'
                  ? 'border-[#E9A23B] bg-[#FEF6E7]/70 ring-1 ring-[#E9A23B]/20'
                  : 'border-[#E8EDF3] hover:border-[#D5DFEC] bg-white'
              }`}
            >
              <div className="flex items-center justify-between gap-1">
                <span className="font-semibold text-sm text-[#172B4D]">AI Tạo Ảnh 100%</span>
                <Badge className="bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FEF6E7]">~750đ / ảnh</Badge>
              </div>
              <p className="text-xs text-[#667085] mt-1.5">
                Tạo ảnh độc quyền bằng Gemini Image cho mọi mục H2 (phù hợp bài Pillar cao cấp).
              </p>
            </button>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
            <div className="space-y-1.5">
              <div className="flex items-center justify-between">
                <label className="text-xs font-medium text-[#172B4D]">Pexels API Key (Miễn phí, tùy chọn)</label>
                {config?.providers.pexels?.configured && (
                  <Badge variant="secondary" className="text-[10px] bg-[#ECFDF5] text-[#16A36A]">
                    Đã kết nối ({config.providers.pexels.masked_key})
                  </Badge>
                )}
              </div>
              <Input
                type="password"
                placeholder="Nhập Pexels API Key để lấy ảnh Stock sắc nét hơn"
                value={pexelsKey}
                onChange={(e) => setPexelsKey(e.target.value)}
              />
            </div>

            <div className="space-y-1.5">
              <div className="flex items-center justify-between">
                <label className="text-xs font-medium text-[#172B4D]">Unsplash Access Key (Miễn phí, tùy chọn)</label>
                {config?.providers.unsplash?.configured && (
                  <Badge variant="secondary" className="text-[10px] bg-[#ECFDF5] text-[#16A36A]">
                    Đã kết nối ({config.providers.unsplash.masked_key})
                  </Badge>
                )}
              </div>
              <Input
                type="password"
                placeholder="Nhập Unsplash Access Key (tùy chọn)"
                value={unsplashKey}
                onChange={(e) => setUnsplashKey(e.target.value)}
              />
            </div>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
