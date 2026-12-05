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
  writing_quality_tier: 'standard' | 'premium';
  image_source_strategy: 'stock' | 'hybrid' | 'ai';
  openai_writing_model: string;
  openai_premium_model: string;
  gemini_utility_model: string;
  providers: {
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
  };
}

export default function AIProvidersSettingsPage() {
  const [config, setConfig] = useState<AIProviderConfig | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  // Form states
  const [openAiKey, setOpenAiKey] = useState('');
  const [geminiKey, setGeminiKey] = useState('');
  const [pexelsKey, setPexelsKey] = useState('');
  const [unsplashKey, setUnsplashKey] = useState('');
  const [hybridEnabled, setHybridEnabled] = useState(true);
  const [qualityTier, setQualityTier] = useState<'standard' | 'premium'>('standard');
  const [imageStrategy, setImageStrategy] = useState<'stock' | 'hybrid' | 'ai'>('stock');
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
      setQualityTier(data.writing_quality_tier === 'premium' ? 'premium' : 'standard');
      setImageStrategy(
        data.image_source_strategy === 'ai' || data.image_source_strategy === 'hybrid'
          ? data.image_source_strategy
          : 'stock'
      );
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
        writing_quality_tier: qualityTier,
        image_source_strategy: imageStrategy,
        openai_writing_model: openAiWritingModel.trim() || 'gpt-4.1-mini',
        openai_premium_model: openAiPremiumModel.trim() || 'gpt-4.1',
        gemini_utility_model: geminiUtilityModel.trim() || 'gemini-2.5-flash',
      };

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
        <Skeleton className="h-24 w-full rounded-2xl" />
        <Skeleton className="h-64 w-full rounded-2xl" />
      </div>
    );
  }

  return (
    <div className="max-w-4xl mx-auto space-y-6 pb-10">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 flex items-center gap-2.5">
            <Cpu className="h-6 w-6 text-blue-600" />
            Cấu hình AI Providers &amp; Hybrid Routing
          </h1>
          <p className="text-sm text-slate-500 mt-1">
            Kết hợp sức mạnh <strong>Gemini 2.5 Flash</strong> (nghiên cứu Top 3 SERP, Fact Sheet, Outline, QA siêu rẻ) + <strong>OpenAI ChatGPT</strong> (viết bài tiếng Việt mượt, đúng văn phong mẫu).
          </p>
        </div>
        <Button onClick={handleSave} disabled={saving} className="bg-blue-600 hover:bg-blue-700 text-white">
          {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
          Lưu cấu hình
        </Button>
      </div>

      {/* API Keys Card */}
      <Card className="rounded-2xl border-slate-200/80 shadow-xs">
        <CardHeader>
          <CardTitle className="text-base flex items-center gap-2">
            <KeyRound className="h-4 w-4 text-blue-600" />
            API Keys (Mã hóa an toàn cấp Workspace)
          </CardTitle>
          <CardDescription>
            API Key được mã hóa bằng chuẩn AES-256 trên máy chủ và không bao giờ hiển thị lại dạng văn bản gốc.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-5">
          {/* OpenAI Key */}
          <div className="space-y-2">
            <div className="flex items-center justify-between flex-wrap gap-2">
              <label className="text-sm font-semibold text-slate-800">OpenAI (ChatGPT) API Key</label>
              {config?.providers.openai.configured ? (
                <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">
                  <CheckCircle2 className="h-3.5 w-3.5 mr-1" />
                  Đã kết nối ({config.providers.openai.masked_key}) • Nguồn: {config.providers.openai.source}
                </Badge>
              ) : (
                <Badge variant="outline" className="text-amber-700 border-amber-300 bg-amber-50">
                  <AlertCircle className="h-3.5 w-3.5 mr-1" />
                  Chưa nhập key (đang tự động fallback sang Gemini)
                </Badge>
              )}
            </div>
            <Input
              type="password"
              placeholder="sk-proj-... (Để trống nếu giữ nguyên key hiện tại)"
              value={openAiKey}
              onChange={(e) => setOpenAiKey(e.target.value)}
            />
          </div>

          {/* Gemini Key */}
          <div className="space-y-2">
            <div className="flex items-center justify-between flex-wrap gap-2">
              <label className="text-sm font-semibold text-slate-800">Google Gemini API Key</label>
              {config?.providers.gemini.configured ? (
                <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">
                  <CheckCircle2 className="h-3.5 w-3.5 mr-1" />
                  Đã kết nối ({config.providers.gemini.masked_key}) • Nguồn: {config.providers.gemini.source}
                </Badge>
              ) : (
                <Badge variant="outline" className="text-rose-700 border-rose-300 bg-rose-50">
                  <AlertCircle className="h-3.5 w-3.5 mr-1" />
                  Chưa cấu hình
                </Badge>
              )}
            </div>
            <Input
              type="password"
              placeholder="AIzaSy... (Để trống nếu giữ nguyên key hiện tại)"
              value={geminiKey}
              onChange={(e) => setGeminiKey(e.target.value)}
            />
          </div>
        </CardContent>
      </Card>

      {/* Hybrid Routing & Quality Tier */}
      <Card className="rounded-2xl border-slate-200/80 shadow-xs">
        <CardHeader>
          <CardTitle className="text-base flex items-center gap-2">
            <Sparkles className="h-4 w-4 text-violet-600" />
            Phân vai Multi-Model AI &amp; Tối ưu Chi phí
          </CardTitle>
          <CardDescription>
            Tự động chia việc: Gemini xử lý tác vụ nặng dữ liệu (Quét web, SERP Top 3, Fact Sheet, Outline, QA) — ChatGPT đảm nhận viết bài chính.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-5">
          <label className="flex items-center justify-between rounded-xl border border-slate-200 p-3.5 cursor-pointer hover:bg-slate-50">
            <div>
              <p className="text-sm font-semibold text-slate-800">Bật Hybrid Multi-Model Routing (Khuyên dùng)</p>
              <p className="text-xs text-slate-500">
                Tự động dùng OpenAI cho bước Viết bài và Gemini 2.5 Flash cho bước Research/Outline/QA. Nếu thiếu 1 key sẽ tự fallback an toàn.
              </p>
            </div>
            <input
              type="checkbox"
              checked={hybridEnabled}
              onChange={(e) => setHybridEnabled(e.target.checked)}
              className="h-5 w-5 rounded border-slate-300 accent-blue-600"
            />
          </label>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <button
              type="button"
              onClick={() => setQualityTier('standard')}
              className={`text-left rounded-xl border-2 p-4 transition-all ${
                qualityTier === 'standard'
                  ? 'border-blue-600 bg-blue-50/60'
                  : 'border-slate-200 hover:border-slate-300 bg-white'
              }`}
            >
              <div className="flex items-center justify-between">
                <span className="font-semibold text-sm text-slate-900 flex items-center gap-1.5">
                  <Zap className="h-4 w-4 text-blue-600" />
                  Tiêu chuẩn (Siêu tiết kiệm)
                </span>
                <Badge className="bg-blue-100 text-blue-700 hover:bg-blue-100">~150–200đ / bài</Badge>
              </div>
              <p className="text-xs text-slate-600 mt-1.5">
                Dùng <strong>{openAiWritingModel}</strong> viết bài + <strong>{geminiUtilityModel}</strong> xử lý nghiên cứu &amp; Fact Sheet. Tối ưu nhất cho sản xuất hàng loạt SaaS.
              </p>
            </button>

            <button
              type="button"
              onClick={() => setQualityTier('premium')}
              className={`text-left rounded-xl border-2 p-4 transition-all ${
                qualityTier === 'premium'
                  ? 'border-violet-600 bg-violet-50/60'
                  : 'border-slate-200 hover:border-slate-300 bg-white'
              }`}
            >
              <div className="flex items-center justify-between">
                <span className="font-semibold text-sm text-slate-900 flex items-center gap-1.5">
                  <Crown className="h-4 w-4 text-violet-600" />
                  Chuyên sâu (Pillar Page)
                </span>
                <Badge className="bg-violet-100 text-violet-700 hover:bg-violet-100">~750–1.000đ / bài</Badge>
              </div>
              <p className="text-xs text-slate-600 mt-1.5">
                Dùng <strong>{openAiPremiumModel}</strong> cho văn phong sắc sảo, chiều sâu chuyên môn cao, thích hợp cho bài trụ cột (Pillar) và chuyển đổi cao.
              </p>
            </button>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">Model OpenAI (Tiêu chuẩn)</label>
              <Input value={openAiWritingModel} onChange={(e) => setOpenAiWritingModel(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">Model OpenAI (Pillar/Pro)</label>
              <Input value={openAiPremiumModel} onChange={(e) => setOpenAiPremiumModel(e.target.value)} />
            </div>
            <div className="space-y-1">
              <label className="text-xs font-medium text-slate-600">Model Gemini (Research/QA)</label>
              <Input value={geminiUtilityModel} onChange={(e) => setGeminiUtilityModel(e.target.value)} />
            </div>
          </div>

          <div className="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5 flex items-start gap-2.5 text-xs text-slate-600">
            <ShieldCheck className="h-4 w-4 text-emerald-600 shrink-0 mt-0.5" />
            <span>
              <strong>Cơ chế Chống Bịa 3 Lớp (Anti-Hallucination)</strong> luôn được bật tự động: hệ thống trích xuất <em>Grounded Fact Sheet</em> từ Top 3 SERP + Hồ sơ Doanh nghiệp trước khi giao cho ChatGPT viết theo Style Blueprint.
            </span>
          </div>
        </CardContent>
      </Card>

      {/* Image Source Strategy Card */}
      <Card className="rounded-2xl border-slate-200/80 shadow-xs">
        <CardHeader>
          <CardTitle className="text-base flex items-center gap-2">
            <ImageIcon className="h-4 w-4 text-emerald-600" />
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
              className={`text-left rounded-xl border-2 p-3.5 transition-all ${
                imageStrategy === 'stock'
                  ? 'border-emerald-600 bg-emerald-50/70'
                  : 'border-slate-200 hover:border-slate-300 bg-white'
              }`}
            >
              <div className="flex items-center justify-between gap-1">
                <span className="font-semibold text-sm text-slate-900">Ảnh Stock (Mặc định)</span>
                <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">0đ / ảnh</Badge>
              </div>
              <p className="text-xs text-slate-600 mt-1.5">
                Lấy ảnh miễn phí từ Pexels, Unsplash &amp; Wikimedia Commons. Tiết kiệm 100% phí tạo ảnh AI.
              </p>
            </button>

            <button
              type="button"
              onClick={() => setImageStrategy('hybrid')}
              className={`text-left rounded-xl border-2 p-3.5 transition-all ${
                imageStrategy === 'hybrid'
                  ? 'border-blue-600 bg-blue-50/70'
                  : 'border-slate-200 hover:border-slate-300 bg-white'
              }`}
            >
              <div className="flex items-center justify-between gap-1">
                <span className="font-semibold text-sm text-slate-900">Kết hợp (Hybrid)</span>
                <Badge className="bg-blue-100 text-blue-700 hover:bg-blue-100">Linh hoạt</Badge>
              </div>
              <p className="text-xs text-slate-600 mt-1.5">
                Ưu tiên lấy ảnh Stock miễn phí trước; nếu chủ đề ngách không có ảnh Stock mới gọi AI tạo bổ sung.
              </p>
            </button>

            <button
              type="button"
              onClick={() => setImageStrategy('ai')}
              className={`text-left rounded-xl border-2 p-3.5 transition-all ${
                imageStrategy === 'ai'
                  ? 'border-violet-600 bg-violet-50/70'
                  : 'border-slate-200 hover:border-slate-300 bg-white'
              }`}
            >
              <div className="flex items-center justify-between gap-1">
                <span className="font-semibold text-sm text-slate-900">AI Tạo Ảnh 100%</span>
                <Badge className="bg-violet-100 text-violet-700 hover:bg-violet-100">~750đ / ảnh</Badge>
              </div>
              <p className="text-xs text-slate-600 mt-1.5">
                Tạo ảnh độc quyền bằng Gemini Image cho mọi mục H2 (phù hợp bài Pillar cao cấp).
              </p>
            </button>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
            <div className="space-y-1.5">
              <div className="flex items-center justify-between">
                <label className="text-xs font-medium text-slate-700">Pexels API Key (Miễn phí, tùy chọn)</label>
                {config?.providers.pexels?.configured && (
                  <Badge variant="secondary" className="text-[10px] bg-emerald-50 text-emerald-700">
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
                <label className="text-xs font-medium text-slate-700">Unsplash Access Key (Miễn phí, tùy chọn)</label>
                {config?.providers.unsplash?.configured && (
                  <Badge variant="secondary" className="text-[10px] bg-emerald-50 text-emerald-700">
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
