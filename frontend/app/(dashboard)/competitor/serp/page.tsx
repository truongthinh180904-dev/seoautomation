"use client";

import React, { Suspense, useState } from 'react';
import { useSearchParams, useRouter } from 'next/navigation';
import {
  Search,
  Sparkles,
  BarChart3,
  HelpCircle,
  Link2,
  FileCheck,
  Coins,
  Loader2,
  ShieldCheck,
  CheckCircle2,
  Trophy,
  ExternalLink,
  Target,
  Plus,
  Network,
  Heading,
  Layers,
  ArrowRight,
  TrendingUp,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';
import {
  SerpBenchmarkTable,
  type BenchmarkSummary,
  type CompetitorItem,
} from '@/components/features/competitor/SerpBenchmarkTable';
import { useSaveKeywordsToCampaign } from '@/hooks/useKeywordResearch';
import { cn } from '@/lib/utils';

interface SerpAnalysisApiResponse {
  success: boolean;
  message: string;
  data: {
    keyword: string;
    language: string;
    country: string;
    credits_deducted: number;
    total_competitors: number;
    benchmark: BenchmarkSummary;
    competitors: CompetitorItem[];
    related_searches: string[];
    people_also_ask: Array<{
      question: string;
      snippet: string;
      title?: string;
      link?: string;
    }>;
  };
}

function StatCard({
  title,
  value,
  subtext,
  icon: Icon,
  iconBg,
}: {
  title: string;
  value: string | number;
  subtext: string;
  icon: React.ComponentType<{ className?: string }>;
  iconBg: string;
}) {
  return (
    <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs transition-all duration-200 hover:shadow-sm">
      <div className="flex items-center justify-between">
        <p className="text-xs font-medium text-slate-500">{title}</p>
        <div className={cn('p-2 rounded-xl', iconBg)}>
          <Icon className="w-4 h-4" />
        </div>
      </div>
      <p className="mt-2 text-2xl font-bold text-slate-800">{value}</p>
      <p className="mt-1 text-xs text-slate-400">{subtext}</p>
    </div>
  );
}

function CompetitorSerpContent() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const initialKeyword = searchParams.get('q') || searchParams.get('keyword') || '';

  const [keyword, setKeyword] = useState<string>(initialKeyword);
  const [language, setLanguage] = useState<'vi' | 'en'>('vi');
  const [isAnalyzing, setIsAnalyzing] = useState<boolean>(false);
  const [analysisData, setAnalysisData] = useState<SerpAnalysisApiResponse['data'] | null>(null);

  const saveMutation = useSaveKeywordsToCampaign();

  const handleAnalyze = async (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = keyword.trim();
    if (!trimmed) {
      toast.error('Vui lòng nhập từ khóa cần phân tích SERP đối thủ.');
      return;
    }

    setIsAnalyzing(true);
    try {
      const response = await apiClient.get<SerpAnalysisApiResponse>('/competitor/serp-analysis', {
        params: {
          keyword: trimmed,
          language,
          country: language === 'vi' ? 'vn' : 'us',
          limit: 10,
        },
      });

      if (response.data?.success && response.data?.data) {
        setAnalysisData(response.data.data);
        toast.success(
          `Đã phân tích xong Top 10 đối thủ cho "${trimmed}" (-${response.data.data.credits_deducted} credits)`
        );
      } else {
        toast.error('Không nhận được dữ liệu phân tích từ máy chủ.');
      }
    } catch (err: unknown) {
      const errorObj = err as { response?: { status?: number; data?: { message?: string } }; message?: string };
      if (errorObj?.response?.status === 402) {
        toast.error('Không đủ credit! Vui lòng kiểm tra số dư credit.');
      } else {
        const msg = errorObj?.response?.data?.message || errorObj?.message || 'Có lỗi xảy ra khi phân tích SERP đối thủ.';
        toast.error(msg);
      }
    } finally {
      setIsAnalyzing(false);
    }
  };

  // Quick save a question or related search as keyword
  const handleSaveKeyword = async (text: string, intent: 'informational' | 'commercial' = 'informational') => {
    try {
      await saveMutation.mutateAsync({
        keywords: [
          {
            keyword: text,
            search_intent: intent,
            search_volume: 800,
            difficulty: 25,
            cpc: 0.35,
          },
        ],
      });
      toast.success(`Đã lưu "${text}" vào danh sách từ khóa!`);
    } catch {
      toast.error('Không thể lưu từ khóa.');
    }
  };

  // Extract Top 3 competitors
  const top3 = (analysisData?.competitors || []).slice(0, 3);

  return (
    <div className="space-y-6">
      {/* Header & Page Title */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 flex items-center gap-2">
            <Trophy className="w-5 h-5 text-amber-500" />
            Phân tích SERP & Đối thủ Top 3 Google
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Bóc tách cấu trúc bài viết Top 3 & Top 10 Google: Word count, Heading H1–H4, Schema Markup và công thức vượt Top.
          </p>
        </div>

        <div className="flex items-center gap-2">
          <Badge variant="secondary" className="bg-amber-50 text-amber-800 border-amber-200 text-xs px-3 py-1 font-semibold">
            <Coins className="w-3.5 h-3.5 text-amber-600 mr-1.5" />
            Chi phí: 3 Credits / lượt audit sâu
          </Badge>
        </div>
      </div>

      {/* Search Input Card */}
      <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
        <form onSubmit={handleAnalyze} className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative flex-1">
            <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
            <Input
              type="text"
              placeholder="Nhập từ khóa mục tiêu cần soi đối thủ (VD: bọc răng sứ giá bao nhiêu, niềng răng trong suốt...)"
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              className="pl-10 h-10 rounded-2xl text-xs font-medium border-slate-200 bg-slate-50/60 focus:bg-white"
              disabled={isAnalyzing}
            />
          </div>

          <div className="flex items-center gap-2">
            <select
              value={language}
              onChange={(e) => setLanguage(e.target.value as 'vi' | 'en')}
              disabled={isAnalyzing}
              className="h-10 rounded-2xl border border-slate-200 bg-slate-50/60 px-3 text-xs font-medium focus:bg-white outline-none"
            >
              <option value="vi">Tiếng Việt (Google VN)</option>
              <option value="en">English (Google US)</option>
            </select>

            <Button
              type="submit"
              disabled={isAnalyzing || !keyword.trim()}
              className="h-10 px-5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white shadow-xs shrink-0"
            >
              {isAnalyzing ? (
                <>
                  <Loader2 className="w-3.5 h-3.5 mr-1.5 animate-spin" />
                  Đang soi Top 10...
                </>
              ) : (
                <>
                  <Sparkles className="w-3.5 h-3.5 mr-1.5" />
                  Phân tích SERP Top 3
                </>
              )}
            </Button>
          </div>
        </form>
      </div>

      {/* When data is present */}
      {analysisData && (
        <div className="space-y-6">
          {/* Top 3 Competitor Podium Cards */}
          <div>
            <div className="flex items-center justify-between mb-3 px-1">
              <h2 className="text-base font-bold text-slate-900 flex items-center gap-2">
                <Trophy className="w-4 h-4 text-amber-500" />
                Bộ 3 Đối thủ Dẫn đầu SERP (Top 3 Podium)
              </h2>
              <span className="text-xs text-slate-500 font-medium">
                Từ khóa: <strong className="text-slate-800">{analysisData.keyword}</strong>
              </span>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {top3.map((comp, idx) => {
                const rankColors = [
                  { badge: 'bg-amber-500 text-white', border: 'border-amber-200 bg-gradient-to-b from-amber-50/40 to-white' },
                  { badge: 'bg-slate-400 text-white', border: 'border-slate-200 bg-gradient-to-b from-slate-50/40 to-white' },
                  { badge: 'bg-amber-700 text-white', border: 'border-amber-200/60 bg-gradient-to-b from-orange-50/30 to-white' },
                ][idx] || { badge: 'bg-blue-600 text-white', border: 'border-slate-200 bg-white' };

                return (
                  <div
                    key={comp.position}
                    className={cn(
                      'rounded-3xl border p-5 shadow-xs transition-all hover:shadow-sm flex flex-col justify-between',
                      rankColors.border
                    )}
                  >
                    <div>
                      <div className="flex items-center justify-between">
                        <span className={cn('px-2.5 py-0.5 rounded-full text-xs font-black', rankColors.badge)}>
                          TOP #{comp.position}
                        </span>
                        <a
                          href={comp.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-xs font-semibold text-slate-500 hover:text-blue-600 flex items-center gap-1"
                        >
                          {comp.domain}
                          <ExternalLink className="w-3 h-3" />
                        </a>
                      </div>

                      <h3 className="text-sm font-bold text-slate-900 mt-2.5 line-clamp-2" title={comp.title}>
                        {comp.title || 'Tiêu đề bài viết đối thủ'}
                      </h3>
                      {comp.snippet && (
                        <p className="text-xs text-slate-500 mt-1 line-clamp-2">{comp.snippet}</p>
                      )}

                      <div className="grid grid-cols-3 gap-2 mt-4 pt-3 border-t border-slate-100 text-center">
                        <div className="p-2 rounded-2xl bg-white border border-slate-100">
                          <p className="text-[10px] text-slate-400 font-medium">Số từ</p>
                          <p className="text-xs font-black text-slate-800 mt-0.5">
                            {comp.word_count ? comp.word_count.toLocaleString() : 'N/A'}
                          </p>
                        </div>
                        <div className="p-2 rounded-2xl bg-white border border-slate-100">
                          <p className="text-[10px] text-slate-400 font-medium">Thẻ H2</p>
                          <p className="text-xs font-black text-slate-800 mt-0.5">
                            {comp.headings_count?.h2 ?? 0}
                          </p>
                        </div>
                        <div className="p-2 rounded-2xl bg-white border border-slate-100">
                          <p className="text-[10px] text-slate-400 font-medium">Số ảnh</p>
                          <p className="text-xs font-black text-slate-800 mt-0.5">
                            {comp.images_count ?? 0}
                          </p>
                        </div>
                      </div>
                    </div>

                    {comp.schemas && comp.schemas.length > 0 && (
                      <div className="mt-3.5 pt-2 flex flex-wrap gap-1">
                        {comp.schemas.map((sc, sIdx) => (
                          <span key={sIdx} className="text-[10px] font-medium bg-slate-100 text-slate-600 px-2 py-0.5 rounded-md">
                            {sc}
                          </span>
                        ))}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>

          {/* Winning Formula Benchmark Card */}
          <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
            <h3 className="text-sm font-bold text-slate-900 flex items-center gap-2 mb-3">
              <CheckCircle2 className="w-4 h-4 text-emerald-600" />
              Công thức Vượt Trội Top 3 (Winning SEO Formula)
            </h3>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
              <div className="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-100">
                <p className="text-xs font-semibold text-emerald-900">Mục tiêu Số từ đề xuất</p>
                <p className="text-xl font-black text-emerald-700 mt-1">
                  {analysisData.benchmark.recommended_word_count.toLocaleString()} từ
                </p>
                <p className="text-[11px] text-emerald-600 mt-0.5">
                  Cao hơn 15% so với mức trung bình {analysisData.benchmark.avg_word_count.toLocaleString()} từ của đối thủ.
                </p>
              </div>

              <div className="p-4 rounded-2xl bg-purple-50/70 border border-purple-100">
                <p className="text-xs font-semibold text-purple-900">Mục tiêu Thẻ Heading</p>
                <p className="text-xl font-black text-purple-700 mt-1">
                  {analysisData.benchmark.recommended_h2_count} mục H2 + {Math.max(3, Math.round(analysisData.benchmark.avg_h3_count))} H3
                </p>
                <p className="text-[11px] text-purple-600 mt-0.5">
                  Đảm bảo cấu trúc Silo logic, bao trọn mọi ý định tìm kiếm của người dùng.
                </p>
              </div>

              <div className="p-4 rounded-2xl bg-blue-50/70 border border-blue-100">
                <p className="text-xs font-semibold text-blue-900">Mục tiêu Hình ảnh</p>
                <p className="text-xl font-black text-blue-700 mt-1">
                  ≥ {analysisData.benchmark.recommended_image_count} hình ảnh
                </p>
                <p className="text-[11px] text-blue-600 mt-0.5">
                  100% hình ảnh có thuộc tính Alt text chứa từ khóa LSI tự nhiên.
                </p>
              </div>

              <div className="p-4 rounded-2xl bg-amber-50/70 border border-amber-100">
                <p className="text-xs font-semibold text-amber-900">Mật độ Từ khóa (Density)</p>
                <p className="text-xl font-black text-amber-700 mt-1">
                  1.2% - 1.8%
                </p>
                <p className="text-[11px] text-amber-600 mt-0.5">
                  Mật độ tự nhiên, không nhồi nhét, kết hợp chặt chẽ từ khóa ngữ nghĩa LSI.
                </p>
              </div>
            </div>
          </div>

          {/* Deep Tabs */}
          <Tabs defaultValue="table" className="space-y-4">
            <div className="rounded-3xl border border-slate-100 bg-white p-2 shadow-xs">
              <TabsList className="bg-transparent p-0 flex gap-2">
                <TabsTrigger
                  value="table"
                  className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-slate-100 data-[state=active]:text-slate-900"
                >
                  <BarChart3 className="w-3.5 h-3.5 mr-1.5" />
                  Bảng So sánh Benchmark Top 10
                </TabsTrigger>
                <TabsTrigger
                  value="paa"
                  className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-slate-100 data-[state=active]:text-slate-900"
                >
                  <HelpCircle className="w-3.5 h-3.5 mr-1.5" />
                  Câu hỏi Thường gặp (People Also Ask)
                </TabsTrigger>
                <TabsTrigger
                  value="related"
                  className="rounded-xl px-4 py-2 text-xs font-semibold data-[state=active]:bg-slate-100 data-[state=active]:text-slate-900"
                >
                  <Search className="w-3.5 h-3.5 mr-1.5" />
                  Tìm kiếm Liên quan (Related Queries)
                </TabsTrigger>
              </TabsList>
            </div>

            {/* Tab 1: Detailed Benchmark Table */}
            <TabsContent value="table">
              <SerpBenchmarkTable
                benchmark={analysisData.benchmark}
                competitors={analysisData.competitors}
                isLoading={isAnalyzing}
              />
            </TabsContent>

            {/* Tab 2: People Also Ask (PAA) */}
            <TabsContent value="paa">
              <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs space-y-3">
                <div className="flex items-center justify-between pb-2 border-b border-slate-100">
                  <h3 className="text-sm font-bold text-slate-800">
                    Câu hỏi Google đề xuất (People Also Ask)
                  </h3>
                  <span className="text-xs text-slate-400">
                    Dùng làm mục H2, H3 hoặc bổ sung vào FAQ Schema
                  </span>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  {analysisData.people_also_ask.map((paa, idx) => (
                    <div
                      key={idx}
                      className="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 hover:bg-white hover:shadow-xs transition-all flex flex-col justify-between"
                    >
                      <div>
                        <p className="text-xs font-bold text-slate-900">{paa.question}</p>
                        {paa.snippet && (
                          <p className="text-xs text-slate-500 mt-1 line-clamp-2">{paa.snippet}</p>
                        )}
                      </div>
                      <div className="mt-3 pt-2 border-t border-slate-100 flex justify-end">
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => handleSaveKeyword(paa.question, 'informational')}
                          className="h-7 text-[11px] font-semibold text-blue-600 hover:text-blue-700 hover:bg-blue-50 rounded-lg"
                        >
                          <Plus className="w-3 h-3 mr-1" />
                          Lưu làm từ khóa bài viết
                        </Button>
                      </div>
                    </div>
                  ))}

                  {analysisData.people_also_ask.length === 0 && (
                    <p className="text-xs text-slate-400 italic py-4 col-span-2 text-center">
                      Không có câu hỏi đề xuất cho từ khóa này.
                    </p>
                  )}
                </div>
              </div>
            </TabsContent>

            {/* Tab 3: Related Searches */}
            <TabsContent value="related">
              <div className="rounded-3xl border border-slate-100 bg-white p-5 shadow-xs space-y-3">
                <div className="flex items-center justify-between pb-2 border-b border-slate-100">
                  <h3 className="text-sm font-bold text-slate-800">
                    Truy vấn Tìm kiếm liên quan từ Google
                  </h3>
                  <span className="text-xs text-slate-400">
                    Từ khóa vệ tinh tiềm năng cho cụm chủ đề Silo
                  </span>
                </div>

                <div className="flex flex-wrap gap-2.5">
                  {analysisData.related_searches.map((rel, idx) => (
                    <div
                      key={idx}
                      className="flex items-center gap-2 px-3 py-2 rounded-2xl bg-slate-50 border border-slate-200/80 hover:bg-blue-50 hover:border-blue-200 transition-all text-xs font-semibold text-slate-800"
                    >
                      <span>{rel}</span>
                      <button
                        type="button"
                        onClick={() => handleSaveKeyword(rel, 'commercial')}
                        className="text-blue-600 hover:text-blue-800 p-0.5"
                        title="Thêm vào danh sách từ khóa"
                      >
                        <Plus className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  ))}

                  {analysisData.related_searches.length === 0 && (
                    <p className="text-xs text-slate-400 italic py-4 text-center w-full">
                      Không có tìm kiếm liên quan.
                    </p>
                  )}
                </div>
              </div>
            </TabsContent>
          </Tabs>
        </div>
      )}
    </div>
  );
}

export default function CompetitorSerpPage() {
  return (
    <Suspense
      fallback={
        <div className="flex h-60 items-center justify-center">
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-blue-600 border-t-transparent" />
        </div>
      }
    >
      <CompetitorSerpContent />
    </Suspense>
  );
}
