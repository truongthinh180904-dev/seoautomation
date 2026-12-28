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
import { PageHeader } from '@/components/shared/PageHeader';
import { KeywordSectionTabs } from '@/components/features/keywords/KeywordSectionTabs';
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
      <KeywordSectionTabs />
      {/* Header & Page Title */}
      <PageHeader
        title="Phân tích SERP & Đối thủ Top 3 Google"
        description="Bóc tách cấu trúc bài viết Top 3 & Top 10 Google: Word count, Heading H1–H4, Schema Markup và công thức vượt Top."
        actions={
          <Badge variant="outline" className="bg-[#FEF6E7] text-[#E9A23B] border-[#FDE68A] text-xs px-3 py-1 font-medium">
            <Coins className="w-3.5 h-3.5 mr-1.5" />
            Chi phí: 3 Credits / lượt audit sâu
          </Badge>
        }
      />

      {/* Search Input Card */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <form onSubmit={handleAnalyze} className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative flex-1">
            <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-[#98A2B3]" />
            <Input
              type="text"
              placeholder="Nhập từ khóa mục tiêu cần soi đối thủ (VD: bọc răng sứ giá bao nhiêu, niềng răng trong suốt...)"
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              className="pl-10 h-10 text-xs font-medium"
              disabled={isAnalyzing}
            />
          </div>

          <div className="flex items-center gap-2">
            <select
              value={language}
              onChange={(e) => setLanguage(e.target.value as 'vi' | 'en')}
              disabled={isAnalyzing}
              className="h-10 rounded-[9px] border border-[#E8EDF3] bg-white px-3 text-xs font-medium text-[#172B4D] focus:border-[#2583E9] outline-none"
            >
              <option value="vi">Tiếng Việt (Google VN)</option>
              <option value="en">English (Google US)</option>
            </select>

            <Button
              type="submit"
              size="lg"
              disabled={isAnalyzing || !keyword.trim()}
              className="shrink-0"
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
              <h2 className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                <Trophy className="w-4 h-4 text-[#E9A23B]" />
                Bộ 3 Đối thủ Dẫn đầu SERP (Top 3 Podium)
              </h2>
              <span className="text-xs text-[#667085] font-medium">
                Từ khóa: <strong className="text-[#172B4D]">{analysisData.keyword}</strong>
              </span>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {top3.map((comp, idx) => {
                const rankColors = [
                  { badge: 'bg-[#FEF6E7] text-[#E9A23B] border border-[#FDE68A]', border: 'border-[#FDE68A] bg-white' },
                  { badge: 'bg-[#F1F5F9] text-[#172B4D] border border-[#E8EDF3]', border: 'border-[#E8EDF3] bg-white' },
                  { badge: 'bg-[#EAF3FF] text-[#2583E9] border border-[#2583E9]/20', border: 'border-[#E8EDF3] bg-white' },
                ][idx] || { badge: 'bg-[#EAF3FF] text-[#2583E9]', border: 'border-[#E8EDF3] bg-white' };

                return (
                  <div
                    key={comp.position}
                    className={cn(
                      'rounded-[14px] border p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] transition-colors hover:border-[#D5E0EC] flex flex-col justify-between',
                      rankColors.border
                    )}
                  >
                    <div>
                      <div className="flex items-center justify-between">
                        <span className={cn('px-2.5 py-0.5 rounded-full text-xs font-semibold', rankColors.badge)}>
                          TOP #{comp.position}
                        </span>
                        <a
                          href={comp.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-xs font-medium text-[#667085] hover:text-[#2583E9] flex items-center gap-1"
                        >
                          {comp.domain}
                          <ExternalLink className="w-3 h-3" />
                        </a>
                      </div>

                      <h3 className="text-sm font-semibold text-[#172B4D] mt-2.5 line-clamp-2" title={comp.title}>
                        {comp.title || 'Tiêu đề bài viết đối thủ'}
                      </h3>
                      {comp.snippet && (
                        <p className="text-xs text-[#667085] mt-1 line-clamp-2">{comp.snippet}</p>
                      )}

                      <div className="grid grid-cols-3 gap-2 mt-4 pt-3 border-t border-[#E8EDF3] text-center">
                        <div className="p-2 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3]">
                          <p className="text-[10px] text-[#98A2B3] font-medium">Số từ</p>
                          <p className="text-xs font-semibold text-[#172B4D] mt-0.5">
                            {comp.word_count ? comp.word_count.toLocaleString() : 'N/A'}
                          </p>
                        </div>
                        <div className="p-2 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3]">
                          <p className="text-[10px] text-[#98A2B3] font-medium">Thẻ H2</p>
                          <p className="text-xs font-semibold text-[#172B4D] mt-0.5">
                            {comp.headings_count?.h2 ?? 0}
                          </p>
                        </div>
                        <div className="p-2 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3]">
                          <p className="text-[10px] text-[#98A2B3] font-medium">Số ảnh</p>
                          <p className="text-xs font-semibold text-[#172B4D] mt-0.5">
                            {comp.images_count ?? 0}
                          </p>
                        </div>
                      </div>
                    </div>

                    {comp.schemas && comp.schemas.length > 0 && (
                      <div className="mt-3.5 pt-2 flex flex-wrap gap-1">
                        {comp.schemas.map((sc, sIdx) => (
                          <span key={sIdx} className="text-[10px] font-medium bg-[#F1F5F9] text-[#667085] px-2 py-0.5 rounded-full">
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
          <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <h3 className="text-sm font-semibold text-[#172B4D] flex items-center gap-2 mb-3">
              <CheckCircle2 className="w-4 h-4 text-[#16A36A]" />
              Công thức Vượt Trội Top 3 (Winning SEO Formula)
            </h3>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
              <div className="p-4 rounded-[12px] bg-[#ECFDF5] border border-[#A7F3D0]">
                <p className="text-xs font-semibold text-[#172B4D]">Mục tiêu Số từ đề xuất</p>
                <p className="text-xl font-semibold text-[#16A36A] mt-1">
                  {analysisData.benchmark.recommended_word_count.toLocaleString()} từ
                </p>
                <p className="text-[11px] text-[#667085] mt-0.5">
                  Cao hơn 15% so với mức trung bình {analysisData.benchmark.avg_word_count.toLocaleString()} từ của đối thủ.
                </p>
              </div>

              <div className="p-4 rounded-[12px] bg-[#EAF3FF] border border-[#2583E9]/20">
                <p className="text-xs font-semibold text-[#172B4D]">Mục tiêu Thẻ Heading</p>
                <p className="text-xl font-semibold text-[#2583E9] mt-1">
                  {analysisData.benchmark.recommended_h2_count} mục H2 + {Math.max(3, Math.round(analysisData.benchmark.avg_h3_count))} H3
                </p>
                <p className="text-[11px] text-[#667085] mt-0.5">
                  Đảm bảo cấu trúc Silo logic, bao trọn mọi ý định tìm kiếm của người dùng.
                </p>
              </div>

              <div className="p-4 rounded-[12px] bg-[#F8FAFC] border border-[#E8EDF3]">
                <p className="text-xs font-semibold text-[#172B4D]">Mục tiêu Hình ảnh</p>
                <p className="text-xl font-semibold text-[#172B4D] mt-1">
                  ≥ {analysisData.benchmark.recommended_image_count} hình ảnh
                </p>
                <p className="text-[11px] text-[#667085] mt-0.5">
                  100% hình ảnh có thuộc tính Alt text chứa từ khóa LSI tự nhiên.
                </p>
              </div>

              <div className="p-4 rounded-[12px] bg-[#FEF6E7] border border-[#FDE68A]">
                <p className="text-xs font-semibold text-[#172B4D]">Mật độ Từ khóa (Density)</p>
                <p className="text-xl font-semibold text-[#E9A23B] mt-1">
                  1.2% - 1.8%
                </p>
                <p className="text-[11px] text-[#667085] mt-0.5">
                  Mật độ tự nhiên, không nhồi nhét, kết hợp chặt chẽ từ khóa ngữ nghĩa LSI.
                </p>
              </div>
            </div>
          </div>

          {/* Deep Tabs */}
          <Tabs defaultValue="table" className="space-y-4">
            <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-2 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
              <TabsList className="bg-transparent p-0 flex gap-2">
                <TabsTrigger
                  value="table"
                  className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
                >
                  <BarChart3 className="w-3.5 h-3.5 mr-1.5" />
                  Bảng So sánh Benchmark Top 10
                </TabsTrigger>
                <TabsTrigger
                  value="paa"
                  className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
                >
                  <HelpCircle className="w-3.5 h-3.5 mr-1.5" />
                  Câu hỏi Thường gặp (People Also Ask)
                </TabsTrigger>
                <TabsTrigger
                  value="related"
                  className="rounded-[9px] px-4 py-2 text-xs font-medium text-[#667085] data-[state=active]:bg-[#EAF3FF] data-[state=active]:text-[#2583E9]"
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
              <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-3">
                <div className="flex items-center justify-between pb-2.5 border-b border-[#E8EDF3]">
                  <h3 className="text-sm font-semibold text-[#172B4D]">
                    Câu hỏi Google đề xuất (People Also Ask)
                  </h3>
                  <span className="text-xs text-[#98A2B3]">
                    Dùng làm mục H2, H3 hoặc bổ sung vào FAQ Schema
                  </span>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  {analysisData.people_also_ask.map((paa, idx) => (
                    <div
                      key={idx}
                      className="p-4 rounded-[12px] bg-[#F8FAFC] border border-[#E8EDF3] hover:bg-white transition-colors flex flex-col justify-between"
                    >
                      <div>
                        <p className="text-xs font-semibold text-[#172B4D]">{paa.question}</p>
                        {paa.snippet && (
                          <p className="text-xs text-[#667085] mt-1 line-clamp-2">{paa.snippet}</p>
                        )}
                      </div>
                      <div className="mt-3 pt-2 border-t border-[#E8EDF3] flex justify-end">
                        <Button
                          size="xs"
                          variant="secondary"
                          onClick={() => handleSaveKeyword(paa.question, 'informational')}
                        >
                          <Plus className="w-3 h-3 mr-1" />
                          Lưu làm từ khóa bài viết
                        </Button>
                      </div>
                    </div>
                  ))}

                  {analysisData.people_also_ask.length === 0 && (
                    <p className="text-xs text-[#98A2B3] italic py-4 col-span-2 text-center">
                      Không có câu hỏi đề xuất cho từ khóa này.
                    </p>
                  )}
                </div>
              </div>
            </TabsContent>

            {/* Tab 3: Related Searches */}
            <TabsContent value="related">
              <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-3">
                <div className="flex items-center justify-between pb-2.5 border-b border-[#E8EDF3]">
                  <h3 className="text-sm font-semibold text-[#172B4D]">
                    Truy vấn Tìm kiếm liên quan từ Google
                  </h3>
                  <span className="text-xs text-[#98A2B3]">
                    Từ khóa vệ tinh tiềm năng cho cụm chủ đề Silo
                  </span>
                </div>

                <div className="flex flex-wrap gap-2">
                  {analysisData.related_searches.map((rel, idx) => (
                    <div
                      key={idx}
                      className="flex items-center gap-2 px-3 py-1.5 rounded-full bg-[#F8FAFC] border border-[#E8EDF3] hover:bg-[#EAF3FF] hover:border-[#2583E9]/30 transition-colors text-xs font-medium text-[#172B4D]"
                    >
                      <span>{rel}</span>
                      <button
                        type="button"
                        onClick={() => handleSaveKeyword(rel, 'commercial')}
                        className="text-[#2583E9] hover:text-[#1474D4] p-0.5"
                        title="Thêm vào danh sách từ khóa"
                      >
                        <Plus className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  ))}

                  {analysisData.related_searches.length === 0 && (
                    <p className="text-xs text-[#98A2B3] italic py-4 text-center w-full">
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
          <div className="inline-block h-8 w-8 animate-spin rounded-full border-2 border-[#2583E9] border-t-transparent" />
        </div>
      }
    >
      <CompetitorSerpContent />
    </Suspense>
  );
}
