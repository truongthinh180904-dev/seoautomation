'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import api from '@/lib/api/client';
import { cn } from '@/lib/utils';
import { toast } from 'sonner';
import { AuraWorkflowCanvas } from '@/components/features/workflow/AuraWorkflowCanvas';
import { MultiPlatformPublishersGrid } from '@/components/features/publishing/MultiPlatformPublishersGrid';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
  ArrowRight,
  ArrowUpRight,
  BookOpen,
  BotMessageSquare,
  CheckCircle2,
  Cpu,
  FileText,
  Send,
  ChevronDown,
  ChevronUp,
  Layers,
  ShieldCheck,
  Loader2,
  Globe,
  Sparkles,
} from 'lucide-react';

interface OnboardingAndHealthBannerProps {
  userName: string;
  totalArticles: number;
  publishedArticles: number;
  totalKeywords: number;
}

type StepModalId = 'brand' | 'ai' | 'publisher' | 'article' | 'publish' | null;

const COLLAPSE_KEY = 'auraseo_onboarding_collapsed_v1';

export function OnboardingAndHealthBanner({
  userName,
  totalArticles,
  publishedArticles,
  totalKeywords,
}: OnboardingAndHealthBannerProps) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [collapsed, setCollapsed] = useState(false);
  const [activeModal, setActiveModal] = useState<StepModalId>(null);

  // Step 1: Quick website scan state
  const [scanUrl, setScanUrl] = useState('');
  const [isScanning, setIsScanning] = useState(false);

  // Step 2: Quick AI & Image config state
  const [qualityTier, setQualityTier] = useState<'standard' | 'premium'>('standard');
  const [imageStrategy, setImageStrategy] = useState<'stock' | 'hybrid' | 'ai'>('stock');
  const [isSavingAi, setIsSavingAi] = useState(false);

  // Step 4: Quick Write Keyword state
  const [quickKeyword, setQuickKeyword] = useState('');

  useEffect(() => {
    try {
      setCollapsed(localStorage.getItem(COLLAPSE_KEY) === '1');
    } catch {
      // ignore
    }
  }, []);

  const toggleCollapse = () => {
    setCollapsed((prev) => {
      const next = !prev;
      try {
        localStorage.setItem(COLLAPSE_KEY, next ? '1' : '0');
      } catch {
        // ignore
      }
      return next;
    });
  };

  const brandQuery = useQuery({
    queryKey: ['onboarding', 'brand-knowledge'],
    queryFn: async () => {
      const res = await api.get<{ data?: unknown[] }>('/brand-knowledge');
      return Array.isArray(res.data?.data) ? res.data.data.length : 0;
    },
    retry: false,
    staleTime: 60_000,
  });

  const channelsQuery = useQuery({
    queryKey: ['onboarding', 'publishing-channels'],
    queryFn: async () => {
      try {
        const res = await api.get<{ data?: unknown[] }>('/publishing-channels');
        const count = Array.isArray(res.data?.data) ? res.data.data.length : 0;
        if (count > 0) return count;
      } catch {
        // fallback to legacy wordpress-sites
      }
      try {
        const wpRes = await api.get<{ data?: unknown[] }>('/wordpress-sites');
        return Array.isArray(wpRes.data?.data) ? wpRes.data.data.length : 0;
      } catch {
        return 0;
      }
    },
    retry: false,
    staleTime: 60_000,
  });

  const recentArticlesQuery = useQuery({
    queryKey: ['onboarding', 'recent-articles'],
    enabled: activeModal === 'publish',
    queryFn: async () => {
      const res = await api.get<{
        data?: Array<{ id: number; title: string; status: string; seo_score?: number }>;
      }>('/articles?per_page=5');
      return Array.isArray(res.data?.data) ? res.data.data : [];
    },
    retry: false,
  });

  useEffect(() => {
    if (activeModal !== 'ai') return;
    api
      .get<{
        data?: {
          writing_quality_tier?: 'standard' | 'premium';
          image_source_strategy?: 'stock' | 'hybrid' | 'ai';
        };
      }>('/settings/ai-providers')
      .then((res) => {
        if (res.data?.data?.writing_quality_tier) {
          setQualityTier(res.data.data.writing_quality_tier);
        }
        if (res.data?.data?.image_source_strategy) {
          setImageStrategy(res.data.data.image_source_strategy);
        }
      })
      .catch(() => {
        // ignore
      });
  }, [activeModal]);

  const handleQuickScanWebsite = async (e: React.FormEvent) => {
    e.preventDefault();
    const cleaned = scanUrl.trim();
    if (!cleaned) return;
    setIsScanning(true);
    try {
      const normalized = /^https?:\/\//i.test(cleaned) ? cleaned : `https://${cleaned}`;
      await api.post('/brand-knowledge/scan-website', { url: normalized, save_profile: true });
      toast.success('Đã quét website và tạo Hồ sơ Doanh nghiệp thành công!');
      queryClient.invalidateQueries({ queryKey: ['onboarding', 'brand-knowledge'] });
      setScanUrl('');
      setActiveModal(null);
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        'Không thể quét website. Hãy kiểm tra lại URL.';
      toast.error(msg);
    } finally {
      setIsScanning(false);
    }
  };

  const handleSaveQuickAiConfig = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingAi(true);
    try {
      await api.put('/settings/ai-providers', {
        writing_quality_tier: qualityTier,
        image_source_strategy: imageStrategy,
      });
      toast.success('Đã lưu cấu hình AI Hybrid & Chế độ ảnh thành công!');
      setActiveModal(null);
    } catch {
      toast.error('Không thể lưu cấu hình AI.');
    } finally {
      setIsSavingAi(false);
    }
  };

  const handleQuickWriteRedirect = (e: React.FormEvent) => {
    e.preventDefault();
    const kw = quickKeyword.trim();
    setActiveModal(null);
    if (kw) {
      router.push(`/chatbot?prompt=${encodeURIComponent(`Viết bài chuẩn SEO về: ${kw}`)}`);
    } else {
      router.push('/chatbot');
    }
  };

  const hasBrand = (brandQuery.data ?? 0) > 0;
  const hasChannel = (channelsQuery.data ?? 0) > 0;
  const hasKeywords = totalKeywords > 0;
  const hasArticle = totalArticles > 0;
  const hasPublished = publishedArticles > 0;

  const steps: Array<{
    id: Exclude<StepModalId, null>;
    title: string;
    subtitle: string;
    href: string;
    done: boolean;
    icon: React.ComponentType<{ className?: string }>;
  }> = [
    {
      id: 'brand',
      title: 'Quét Web & Hồ sơ',
      subtitle: 'Tạo kiến thức & copy văn phong',
      href: '/brand-knowledge',
      done: hasBrand,
      icon: BookOpen,
    },
    {
      id: 'ai',
      title: 'AI Hybrid & Ảnh 0đ',
      subtitle: 'Gemini + ChatGPT + Stock 0đ',
      href: '/settings/ai-providers',
      done: true,
      icon: Cpu,
    },
    {
      id: 'publisher',
      title: 'Kênh xuất bản',
      subtitle: 'WP, Shopify, Haravan, Webhook',
      href: '/multi-channel',
      done: hasChannel,
      icon: Send,
    },
    {
      id: 'article',
      title: 'Viết bài AI Aura',
      subtitle: 'Chuẩn Top 3 SERP chống bịa',
      href: '/chatbot',
      done: hasArticle,
      icon: BotMessageSquare,
    },
    {
      id: 'publish',
      title: 'Xuất bản 1-Click',
      subtitle: 'Đẩy bài kèm ảnh WebP',
      href: '/articles',
      done: hasPublished,
      icon: FileText,
    },
  ];

  const completedSteps = steps.filter((s) => s.done).length;
  const progressPercent = Math.round((completedSteps / steps.length) * 100);
  const nextStep = steps.find((s) => !s.done) ?? steps[steps.length - 1];

  const healthAreas = [
    { label: 'Hồ sơ thương hiệu', ready: hasBrand },
    { label: 'Kênh xuất bản', ready: hasChannel },
    { label: 'Bộ từ khóa SEO', ready: hasKeywords },
    { label: 'Bài viết đã tạo', ready: hasArticle },
  ];
  const readyHealthCount = healthAreas.filter((h) => h.ready).length;

  return (
    <>
      <div className="space-y-4">
        {/* AuraSEO Signature Deep-Blue Hero Strip (#0060AF -> #27A4F2, 5px radius) */}
        <div className="relative overflow-hidden rounded-[5px] bg-gradient-to-r from-[#0060AF] via-[#137fd0] to-[#27A4F2] p-5 sm:p-6 text-white shadow-sm">
          <div className="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-[#6EC2F7]/20 blur-2xl" />
          <div className="pointer-events-none absolute right-24 -bottom-16 h-36 w-36 rounded-full bg-[#CFEBFC]/20 blur-2xl" />

          <div className="relative flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div className="space-y-1">
              <h1 className="text-lg sm:text-[22px] font-semibold tracking-tight leading-snug text-white">
                Xin chào {userName}, hôm nay mình sản xuất nội dung gì?
              </h1>
              <p className="text-xs sm:text-[13px] font-normal text-[#CFEBFC]/95 max-w-2xl">
                Kết hợp phân tích Top 3 SERP, chống bịa 3 lớp và xuất bản đa nền tảng chỉ trong một luồng gọn nhẹ.
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2 shrink-0">
              <Link
                href="/bulk-generator"
                className="inline-flex items-center gap-1.5 rounded-[5px] bg-white/15 hover:bg-white/25 backdrop-blur-xs border border-white/30 px-3.5 py-2 text-xs font-semibold text-white transition-colors"
              >
                <Layers className="h-3.5 w-3.5" />
                <span>Sản xuất hàng loạt</span>
              </Link>
              <button
                type="button"
                onClick={() => setActiveModal('publisher')}
                className="inline-flex items-center gap-1.5 rounded-[5px] bg-white/15 hover:bg-white/25 backdrop-blur-xs border border-white/30 px-3.5 py-2 text-xs font-semibold text-white transition-colors cursor-pointer"
              >
                <Send className="h-3.5 w-3.5" />
                <span>Xuất bản đa kênh</span>
              </button>
              <Link
                href="/chatbot"
                className="inline-flex items-center gap-1.5 rounded-[5px] bg-white text-[#0060AF] hover:bg-[#CFEBFC] px-4 py-2 text-xs font-bold shadow-xs transition-colors"
              >
                <BotMessageSquare className="h-3.5 w-3.5 text-[#0060AF]" />
                <span>Mở Trợ lý AI Aura</span>
              </Link>
            </div>
          </div>

          {/* Interactive @xyflow/react Automation Pipeline Showcase with generous top/bottom spacing */}
          <div className="relative mt-5">
            <AuraWorkflowCanvas compact isRunning />
          </div>
        </div>

        {/* AuraSEO Stepper & Readiness Strip (click any step -> opens in-place action modal!) */}
        <div className="rounded-[5px] border border-[#CFEBFC] bg-white p-4 sm:p-5 shadow-2xs">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-3">
              <div className="flex items-center gap-2">
                <ShieldCheck className="h-4 w-4 text-[#0060AF]" />
                <span className="text-sm font-bold text-[#0060AF]">
                  Lộ trình thiết lập nhanh
                </span>
              </div>
              <span className="rounded-[5px] bg-[#CFEBFC]/70 px-2.5 py-0.5 text-[11px] font-bold text-[#0060AF]">
                {completedSteps}/{steps.length} bước · Sức khỏe {readyHealthCount}/4
              </span>
            </div>

            <div className="flex items-center gap-2">
              {completedSteps < steps.length && (
                <button
                  type="button"
                  onClick={() => setActiveModal(nextStep.id)}
                  className="inline-flex items-center gap-1 rounded-[5px] bg-[#0060AF] hover:bg-[#005299] px-3.5 py-1.5 text-[11px] font-semibold text-white transition-colors cursor-pointer"
                >
                  <span>Tiếp tục: {nextStep.title}</span>
                  <ArrowRight className="h-3 w-3" />
                </button>
              )}
              <button
                type="button"
                onClick={toggleCollapse}
                className="rounded-[5px] p-1.5 text-[#52718a] hover:bg-[#CFEBFC]/40 hover:text-[#0060AF] transition-colors cursor-pointer"
                title={collapsed ? 'Mở rộng lộ trình' : 'Thu gọn lộ trình'}
              >
                {collapsed ? <ChevronDown className="h-4 w-4" /> : <ChevronUp className="h-4 w-4" />}
              </button>
            </div>
          </div>

          <div className="mt-3 h-1.5 w-full overflow-hidden rounded-[5px] bg-[#CFEBFC]/60">
            <div
              className="h-full rounded-[5px] bg-gradient-to-r from-[#0060AF] via-[#27A4F2] to-[#6EC2F7] transition-all duration-500"
              style={{ width: `${progressPercent}%` }}
            />
          </div>

          {!collapsed && (
            <div className="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
              {steps.map((step, idx) => {
                const IconComp = step.icon;
                const isNext = !step.done && nextStep.id === step.id;
                return (
                  <button
                    key={step.id}
                    type="button"
                    onClick={() => setActiveModal(step.id)}
                    className={cn(
                      'group relative flex items-start gap-2.5 rounded-[5px] border p-3 text-left transition-all cursor-pointer',
                      step.done
                        ? 'border-[#9FD7F9]/80 bg-[#CFEBFC]/25 hover:bg-[#CFEBFC]/45'
                        : isNext
                          ? 'border-[#0060AF] bg-[#f5faff] ring-1 ring-[#0060AF]/25'
                          : 'border-[#e4f2fc] bg-white hover:border-[#9FD7F9] hover:bg-[#f8fcff]'
                    )}
                  >
                    <div
                      className={cn(
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-[5px] text-xs font-bold',
                        step.done
                          ? 'bg-[#0060AF] text-white'
                          : isNext
                            ? 'bg-[#CFEBFC] text-[#0060AF]'
                            : 'bg-[#eef7fe] text-[#52718a]'
                      )}
                    >
                      {step.done ? (
                        <CheckCircle2 className="h-4 w-4" />
                      ) : (
                        <IconComp className="h-4 w-4" />
                      )}
                    </div>
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center justify-between gap-1">
                        <span className="text-[10px] font-bold uppercase tracking-wider text-[#0060AF]">
                          0{idx + 1}
                        </span>
                        {step.done && (
                          <span className="text-[10px] font-semibold text-[#0060AF]">Xong</span>
                        )}
                      </div>
                      <p className="text-xs font-bold text-[#0f2537] leading-snug mt-0.5 truncate">
                        {step.title}
                      </p>
                      <p className="text-[11px] text-[#52718a] line-clamp-1 mt-0.5">
                        {step.subtitle}
                      </p>
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* ===== IN-PLACE ACTION MODALS FOR ALL 5 STEPS ===== */}

      {/* Modal 01: Quét Website & Tạo Hồ sơ Thương hiệu */}
      <Dialog open={activeModal === 'brand'} onOpenChange={(o) => !o && setActiveModal(null)}>
        <DialogContent className="sm:max-w-lg rounded-[5px] border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0060AF] flex items-center gap-2">
              <Globe className="h-4 w-4" />
              Bước 01 · Quét Website & Tạo Hồ sơ Thương hiệu
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
              Nhập đường dẫn trang chủ doanh nghiệp — AI sẽ tự động quét giới thiệu, dịch vụ, USP, hotline và sitemap Internal Link để lưu thành Kho kiến thức.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleQuickScanWebsite} className="space-y-4 py-2">
            <div>
              <label className="block text-xs font-semibold text-[#0f2537] mb-1.5">
                Đường dẫn Website doanh nghiệp *
              </label>
              <Input
                required
                value={scanUrl}
                onChange={(e) => setScanUrl(e.target.value)}
                placeholder="https://tenmien-cua-ban.vn"
              />
            </div>
            <DialogFooter className="flex items-center justify-between sm:justify-between gap-2">
              <Link
                href="/brand-knowledge"
                className="inline-flex items-center gap-1 text-xs font-semibold text-[#0060AF] hover:underline"
              >
                <span>Mở trang Kho kiến thức đầy đủ</span>
                <ArrowUpRight className="h-3.5 w-3.5" />
              </Link>
              <div className="flex items-center gap-2">
                <Button type="button" variant="outline" onClick={() => setActiveModal(null)} className="text-xs">
                  Đóng
                </Button>
                <Button type="submit" disabled={isScanning} className="bg-[#0060AF] hover:bg-[#005299] text-white text-xs">
                  {isScanning ? <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" /> : <Sparkles className="h-3.5 w-3.5 mr-1.5" />}
                  Quét & Tạo ngay
                </Button>
              </div>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Modal 02: Cấu hình nhanh AI Hybrid & Ảnh 0đ */}
      <Dialog open={activeModal === 'ai'} onOpenChange={(o) => !o && setActiveModal(null)}>
        <DialogContent className="sm:max-w-lg rounded-[5px] border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0060AF] flex items-center gap-2">
              <Cpu className="h-4 w-4" />
              Bước 02 · Cấu hình nhanh AI Hybrid & Ảnh 0đ
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
              Chỉnh nhanh mô hình viết bài và chiến lược ảnh minh họa cho toàn Workspace ngay tại đây.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSaveQuickAiConfig} className="space-y-4 py-2">
            <div>
              <label className="block text-xs font-semibold text-[#0f2537] mb-1.5">
                Chế độ viết bài AI (Model Routing)
              </label>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                {(
                  [
                    { value: 'standard', title: 'Tiêu chuẩn (GPT-4.1 mini)', desc: '~150đ/bài · 1.200–1.500 từ' },
                    { value: 'premium', title: 'Chuyên sâu (GPT-4.1 Pillar)', desc: '~700đ/bài · 1.800–2.500 từ' },
                  ] as const
                ).map((opt) => (
                  <button
                    key={opt.value}
                    type="button"
                    onClick={() => setQualityTier(opt.value)}
                    className={cn(
                      'rounded-[5px] border p-3 text-left transition-all cursor-pointer',
                      qualityTier === opt.value
                        ? 'border-[#0060AF] bg-[#CFEBFC]/35'
                        : 'border-[#d9ecfa] hover:border-[#9FD7F9]'
                    )}
                  >
                    <p className="text-xs font-bold text-[#0060AF]">{opt.title}</p>
                    <p className="text-[11px] text-[#52718a] mt-0.5">{opt.desc}</p>
                  </button>
                ))}
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-[#0f2537] mb-1.5">
                Chiến lược ảnh minh họa
              </label>
              <div className="grid grid-cols-3 gap-2">
                {(
                  [
                    { value: 'stock', label: 'Ảnh Stock (0đ)' },
                    { value: 'hybrid', label: 'Kết hợp Hybrid' },
                    { value: 'ai', label: 'AI Tạo ảnh 100%' },
                  ] as const
                ).map((opt) => (
                  <button
                    key={opt.value}
                    type="button"
                    onClick={() => setImageStrategy(opt.value)}
                    className={cn(
                      'rounded-[5px] border px-2.5 py-2 text-xs font-semibold transition-all cursor-pointer',
                      imageStrategy === opt.value
                        ? 'border-[#0060AF] bg-[#0060AF] text-white'
                        : 'border-[#d9ecfa] text-[#334e68] hover:bg-[#CFEBFC]/30'
                    )}
                  >
                    {opt.label}
                  </button>
                ))}
              </div>
            </div>

            <DialogFooter className="flex items-center justify-between sm:justify-between gap-2 pt-2">
              <Link
                href="/settings/ai-providers"
                className="inline-flex items-center gap-1 text-xs font-semibold text-[#0060AF] hover:underline"
              >
                <span>Quản lý API Keys</span>
                <ArrowUpRight className="h-3.5 w-3.5" />
              </Link>
              <div className="flex items-center gap-2">
                <Button type="button" variant="outline" onClick={() => setActiveModal(null)} className="text-xs">
                  Hủy
                </Button>
                <Button type="submit" disabled={isSavingAi} className="bg-[#0060AF] hover:bg-[#005299] text-white text-xs">
                  {isSavingAi && <Loader2 className="h-3.5 w-3.5 animate-spin mr-1.5" />}
                  Lưu cấu hình
                </Button>
              </div>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Modal 03: Kết nối Kênh xuất bản đa nền tảng ngay tại Dashboard */}
      <Dialog open={activeModal === 'publisher'} onOpenChange={(o) => !o && setActiveModal(null)}>
        <DialogContent className="sm:max-w-4xl max-h-[85vh] overflow-y-auto rounded-[5px] border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0060AF] flex items-center gap-2">
              <Send className="h-4 w-4" />
              Bước 03 · Kết nối Kênh xuất bản đa nền tảng (7 kênh)
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
              Kết nối ngay WordPress, WordPress.com, Ghost, Webflow, Shopify, Haravan hoặc Webhook tùy chỉnh.
            </DialogDescription>
          </DialogHeader>
          <div className="py-2">
            <MultiPlatformPublishersGrid />
          </div>
        </DialogContent>
      </Dialog>

      {/* Modal 04: Tạo bài viết nhanh với AI Aura */}
      <Dialog open={activeModal === 'article'} onOpenChange={(o) => !o && setActiveModal(null)}>
        <DialogContent className="sm:max-w-lg rounded-[5px] border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0060AF] flex items-center gap-2">
              <BotMessageSquare className="h-4 w-4" />
              Bước 04 · Tạo bài viết SEO với Trợ lý AI Aura
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
              Nhập từ khóa chính muốn lên Top Google — Trợ lý AI Aura sẽ phân tích Top 3 SERP, áp dụng Hồ sơ thương hiệu và soạn bài hoàn chỉnh.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleQuickWriteRedirect} className="space-y-4 py-2">
            <div>
              <label className="block text-xs font-semibold text-[#0f2537] mb-1.5">
                Từ khóa mục tiêu *
              </label>
              <Input
                required
                value={quickKeyword}
                onChange={(e) => setQuickKeyword(e.target.value)}
                placeholder="VD: dịch vụ bảo vệ chuyên nghiệp tại TPHCM"
              />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setActiveModal(null)} className="text-xs">
                Hủy
              </Button>
              <Button type="submit" className="bg-[#0060AF] hover:bg-[#005299] text-white text-xs">
                <Sparkles className="h-3.5 w-3.5 mr-1.5" />
                Mở AI Aura & Viết ngay
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Modal 05: Xuất bản 1-Click từ bài viết gần nhất */}
      <Dialog open={activeModal === 'publish'} onOpenChange={(o) => !o && setActiveModal(null)}>
        <DialogContent className="sm:max-w-lg rounded-[5px] border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0060AF] flex items-center gap-2">
              <FileText className="h-4 w-4" />
              Bước 05 · Duyệt & Xuất bản bài viết gần đây
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
              Chọn nhanh bài viết để mở trình soạn thảo Gutenberg và xuất bản 1-click.
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-2 py-2 max-h-72 overflow-y-auto">
            {recentArticlesQuery.isLoading ? (
              <div className="flex items-center justify-center py-6 text-xs text-[#52718a]">
                <Loader2 className="h-4 w-4 animate-spin mr-2 text-[#0060AF]" />
                Đang tải bài viết...
              </div>
            ) : (recentArticlesQuery.data ?? []).length === 0 ? (
              <p className="text-xs text-[#52718a] text-center py-4">
                Chưa có bài viết nào. Hãy tạo bài đầu tiên ở Bước 04!
              </p>
            ) : (
              (recentArticlesQuery.data ?? []).map((art) => (
                <Link
                  key={art.id}
                  href={`/articles/${art.id}/edit`}
                  onClick={() => setActiveModal(null)}
                  className="flex items-center justify-between gap-2 rounded-[5px] border border-[#d9ecfa] p-2.5 hover:border-[#0060AF] hover:bg-[#f5faff] transition-colors"
                >
                  <div className="min-w-0">
                    <p className="text-xs font-semibold text-[#0f2537] truncate">{art.title}</p>
                    <p className="text-[11px] text-[#52718a]">
                      Trạng thái: {art.status} · Điểm SEO: {art.seo_score ?? 0}/100
                    </p>
                  </div>
                  <ArrowUpRight className="h-4 w-4 text-[#0060AF] shrink-0" />
                </Link>
              ))
            )}
          </div>
          <DialogFooter>
            <Link
              href="/articles"
              onClick={() => setActiveModal(null)}
              className="inline-flex items-center gap-1 rounded-[5px] bg-[#0060AF] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#005299]"
            >
              <span>Mở toàn bộ Kho nội dung</span>
              <ArrowUpRight className="h-3.5 w-3.5" />
            </Link>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
