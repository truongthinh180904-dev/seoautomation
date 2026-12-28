"use client";

import React, { useState } from 'react';
import {
  ExternalLink,
  ChevronDown,
  ChevronUp,
  FileText,
  Heading,
  Layers,
  Image as ImageIcon,
  CheckCircle2,
  AlertTriangle,
  Sparkles,
  Info,
} from 'lucide-react';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from '@/components/ui/dialog';
import { ScrollArea } from '@/components/ui/scroll-area';

export interface HeadingItem {
  tag: string;
  level: number;
  text: string;
}

export interface HeadingsCount {
  h1: number;
  h2: number;
  h3: number;
  h4: number;
  total: number;
}

export interface CompetitorItem {
  position: number;
  url: string;
  domain: string;
  title: string;
  snippet?: string;
  word_count: number;
  headings_count: HeadingsCount;
  heading_structure?: HeadingItem[];
  schemas: string[];
  keyword_density: number;
  images_count: number;
  images_with_alt?: number;
  images_without_alt?: number;
  lsi_keywords?: string[];
  is_safe?: boolean;
  error?: string;
}

export interface SchemaMetric {
  name: string;
  count: number;
  percentage: number;
}

export interface BenchmarkSummary {
  total_analyzed: number;
  avg_word_count: number;
  min_word_count: number;
  max_word_count: number;
  avg_h2_count: number;
  avg_h3_count: number;
  avg_h4_count: number;
  avg_headings_count: number;
  avg_image_count: number;
  avg_keyword_density: number;
  recommended_word_count: number;
  recommended_h2_count: number;
  recommended_image_count: number;
  common_schemas: SchemaMetric[];
  common_lsi_keywords: string[];
}

export interface SerpBenchmarkTableProps {
  benchmark: BenchmarkSummary;
  competitors: CompetitorItem[];
  isLoading?: boolean;
}

export function SerpBenchmarkTable({
  benchmark,
  competitors = [],
  isLoading = false,
}: SerpBenchmarkTableProps) {
  const [selectedCompetitor, setSelectedCompetitor] = useState<CompetitorItem | null>(null);

  if (isLoading) {
    return (
      <div className="space-y-6">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {[1, 2, 3, 4].map((i) => (
            <div key={i} className="h-28 rounded-[14px] border border-[#E8EDF3] bg-[#F8FAFC] animate-pulse" />
          ))}
        </div>
        <div className="h-80 rounded-[14px] border border-[#E8EDF3] bg-[#F8FAFC] animate-pulse" />
      </div>
    );
  }

  if (competitors.length === 0) {
    return (
      <Card className="p-8 text-center">
        <Info className="mx-auto h-8 w-8 text-[#98A2B3]" />
        <CardTitle className="mt-3 text-base text-[#172B4D]">Chưa có dữ liệu phân tích đối thủ</CardTitle>
        <CardDescription className="mt-1 text-xs text-[#667085]">
          Hãy nhập từ khóa tìm kiếm và nhấn &quot;Phân tích Đối thủ&quot; để bóc tách Top 10 Google.
        </CardDescription>
      </Card>
    );
  }

  const getRankBadge = (pos: number) => {
    switch (pos) {
      case 1:
        return (
          <span className="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#FEF6E7] text-xs font-semibold text-[#E9A23B] border border-[#FDE68A]">
            1
          </span>
        );
      case 2:
        return (
          <span className="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#F1F5F9] text-xs font-semibold text-[#172B4D] border border-[#E8EDF3]">
            2
          </span>
        );
      case 3:
        return (
          <span className="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#EAF3FF] text-xs font-semibold text-[#2583E9] border border-[#2583E9]/20">
            3
          </span>
        );
      default:
        return (
          <span className="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#F8FAFC] text-xs font-medium text-[#667085] border border-[#E8EDF3]">
            {pos}
          </span>
        );
    }
  };

  return (
    <div className="space-y-6">
      {/* KPI Cards: Benchmark Overview */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {/* Card 1: Độ dài bài viết */}
        <Card>
          <CardHeader className="pb-2">
            <CardDescription className="text-xs font-medium text-[#667085] flex items-center justify-between">
              <span>Độ dài từ khóa Top 10</span>
              <FileText className="h-4 w-4 text-[#2583E9]" />
            </CardDescription>
            <CardTitle className="text-2xl font-semibold text-[#172B4D]">
              {benchmark.avg_word_count.toLocaleString()} <span className="text-xs font-normal text-[#667085]">từ TB</span>
            </CardTitle>
          </CardHeader>
          <CardContent className="pt-0 text-xs text-[#667085]">
            <div className="flex items-center justify-between border-t border-[#E8EDF3] pt-2">
              <span>Khuyến nghị mục tiêu:</span>
              <span className="font-semibold text-[#16A36A]">≥ {benchmark.recommended_word_count.toLocaleString()} từ</span>
            </div>
          </CardContent>
        </Card>

        {/* Card 2: Cấu trúc Headings */}
        <Card>
          <CardHeader className="pb-2">
            <CardDescription className="text-xs font-medium text-[#667085] flex items-center justify-between">
              <span>Số thẻ Heading H2</span>
              <Heading className="h-4 w-4 text-[#2583E9]" />
            </CardDescription>
            <CardTitle className="text-2xl font-semibold text-[#172B4D]">
              {benchmark.avg_h2_count} <span className="text-xs font-normal text-[#667085]">thẻ H2 TB</span>
            </CardTitle>
          </CardHeader>
          <CardContent className="pt-0 text-xs text-[#667085]">
            <div className="flex items-center justify-between border-t border-[#E8EDF3] pt-2">
              <span>Khuyên dùng bài viết:</span>
              <span className="font-semibold text-[#2583E9]">≥ {benchmark.recommended_h2_count} mục H2</span>
            </div>
          </CardContent>
        </Card>

        {/* Card 3: Mật độ từ khóa */}
        <Card>
          <CardHeader className="pb-2">
            <CardDescription className="text-xs font-medium text-[#667085] flex items-center justify-between">
              <span>Mật độ từ khóa TB</span>
              <Sparkles className="h-4 w-4 text-[#E9A23B]" />
            </CardDescription>
            <CardTitle className="text-2xl font-semibold text-[#172B4D]">
              {benchmark.avg_keyword_density}%
            </CardTitle>
          </CardHeader>
          <CardContent className="pt-0 text-xs text-[#667085]">
            <div className="flex items-center justify-between border-t border-[#E8EDF3] pt-2">
              <span>Khoảng an toàn:</span>
              <span className="font-semibold text-[#172B4D]">1.0% – 2.0%</span>
            </div>
          </CardContent>
        </Card>

        {/* Card 4: Số lượng hình ảnh */}
        <Card>
          <CardHeader className="pb-2">
            <CardDescription className="text-xs font-medium text-[#667085] flex items-center justify-between">
              <span>Hình ảnh minh họa</span>
              <ImageIcon className="h-4 w-4 text-[#16A36A]" />
            </CardDescription>
            <CardTitle className="text-2xl font-semibold text-[#172B4D]">
              {benchmark.avg_image_count} <span className="text-xs font-normal text-[#667085]">ảnh TB</span>
            </CardTitle>
          </CardHeader>
          <CardContent className="pt-0 text-xs text-[#667085]">
            <div className="flex items-center justify-between border-t border-[#E8EDF3] pt-2">
              <span>Khuyên dùng bài viết:</span>
              <span className="font-semibold text-[#16A36A]">≥ {benchmark.recommended_image_count} ảnh có ALT</span>
            </div>
          </CardContent>
        </Card>
      </div>

      {/* Benchmark Matrix Data Table */}
      <div className="overflow-x-auto rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <Table>
          <TableHeader className="bg-[#F8FAFC]">
            <TableRow className="border-b border-[#E8EDF3]">
              <TableHead className="w-14 whitespace-nowrap text-center text-xs font-semibold text-[#667085]">Hạng</TableHead>
              <TableHead className="min-w-[260px] text-xs font-semibold text-[#667085]">Trang web đối thủ</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Số từ</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Cấu trúc Headings</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Mật độ KW</TableHead>
              <TableHead className="min-w-[150px] text-xs font-semibold text-[#667085]">Schema phát hiện</TableHead>
              <TableHead className="whitespace-nowrap text-xs font-semibold text-[#667085]">Hình ảnh</TableHead>
              <TableHead className="whitespace-nowrap text-right text-xs font-semibold text-[#667085]">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {competitors.map((comp) => {
              const diffWords = comp.word_count - benchmark.avg_word_count;
              const isAboveAvg = diffWords >= 0;

              return (
                <TableRow key={`${comp.position}-${comp.url}`} className="border-b border-[#E8EDF3] hover:bg-[#F8FAFC] transition-colors">
                  {/* Position Badge */}
                  <TableCell className="text-center whitespace-nowrap">
                    {getRankBadge(comp.position)}
                  </TableCell>

                  {/* Domain & Title */}
                  <TableCell>
                    <div className="flex flex-col space-y-1">
                      <div className="flex items-center space-x-1.5">
                        <span className="text-xs font-semibold text-[#172B4D] hover:text-[#2583E9]">
                          {comp.domain}
                        </span>
                        <a
                          href={comp.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-[#98A2B3] hover:text-[#2583E9]"
                          title="Mở liên kết đối thủ"
                        >
                          <ExternalLink className="h-3.5 w-3.5" />
                        </a>
                      </div>
                      <p className="line-clamp-1 text-xs text-[#667085] font-normal" title={comp.title}>
                        {comp.title || comp.url}
                      </p>
                    </div>
                  </TableCell>

                  {/* Word Count */}
                  <TableCell className="whitespace-nowrap">
                    <div className="flex flex-col">
                      <span className="font-mono text-xs font-semibold text-[#172B4D]">
                        {comp.word_count.toLocaleString()} từ
                      </span>
                      <span
                        className={`text-[10px] font-medium ${
                          isAboveAvg ? 'text-[#16A36A]' : 'text-[#98A2B3]'
                        }`}
                      >
                        {isAboveAvg ? `+${diffWords.toLocaleString()}` : `${diffWords.toLocaleString()}`} so với TB
                      </span>
                    </div>
                  </TableCell>

                  {/* Headings Structure Breakdown */}
                  <TableCell className="whitespace-nowrap">
                    <div className="flex items-center space-x-1 text-xs">
                      <span className="rounded-full bg-[#F1F5F9] px-2 py-0.5 font-mono text-[11px] text-[#172B4D]" title="Thẻ H1">
                        H1: <strong>{comp.headings_count.h1}</strong>
                      </span>
                      <span className="rounded-full bg-[#EAF3FF] px-2 py-0.5 font-mono text-[11px] text-[#2583E9] font-semibold" title="Thẻ H2">
                        H2: {comp.headings_count.h2}
                      </span>
                      <span className="rounded-full bg-[#F1F5F9] px-2 py-0.5 font-mono text-[11px] text-[#667085]" title="Thẻ H3">
                        H3: {comp.headings_count.h3}
                      </span>
                    </div>
                  </TableCell>

                  {/* Keyword Density */}
                  <TableCell className="whitespace-nowrap">
                    <span
                      className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ${
                        comp.keyword_density >= 1.0 && comp.keyword_density <= 2.2
                          ? 'bg-[#ECFDF5] text-[#16A36A] border border-[#A7F3D0]'
                          : comp.keyword_density > 2.2
                          ? 'bg-[#FEF6E7] text-[#E9A23B] border border-[#FDE68A]'
                          : 'bg-[#F1F5F9] text-[#667085] border border-[#E8EDF3]'
                      }`}
                    >
                      {comp.keyword_density}%
                    </span>
                  </TableCell>

                  {/* Schemas */}
                  <TableCell>
                    <div className="flex flex-wrap gap-1">
                      {comp.schemas.length > 0 ? (
                        comp.schemas.slice(0, 2).map((s) => (
                          <Badge
                            key={s}
                            variant="outline"
                            className="text-[10px] bg-[#F8FAFC] border-[#E8EDF3] text-[#667085] px-2 py-0"
                          >
                            {s}
                          </Badge>
                        ))
                      ) : (
                        <span className="text-[11px] text-[#98A2B3] italic">Không có</span>
                      )}
                      {comp.schemas.length > 2 && (
                        <Badge variant="outline" className="text-[10px] text-[#667085] px-1.5 py-0">
                          +{comp.schemas.length - 2}
                        </Badge>
                      )}
                    </div>
                  </TableCell>

                  {/* Images Count */}
                  <TableCell className="whitespace-nowrap">
                    <span className="font-mono text-xs text-[#667085] flex items-center space-x-1">
                      <ImageIcon className="h-3 w-3 text-[#98A2B3]" />
                      <span>{comp.images_count} ảnh</span>
                    </span>
                  </TableCell>

                  {/* View Details Action */}
                  <TableCell className="text-right whitespace-nowrap">
                    <Button
                      variant="ghost"
                      size="sm"
                      className="text-xs font-medium text-[#2583E9] hover:text-[#1474D4] hover:bg-[#EAF3FF]"
                      onClick={() => setSelectedCompetitor(comp)}
                    >
                      Chi tiết
                    </Button>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </div>

      {/* Competitor Heading Map & Details Modal */}
      <Dialog open={!!selectedCompetitor} onOpenChange={(open) => !open && setSelectedCompetitor(null)}>
        <DialogContent className="max-w-2xl rounded-[16px] border-[#E8EDF3]">
          <DialogHeader>
            <DialogTitle className="text-base font-semibold text-[#172B4D] flex items-center space-x-2">
              <span>Bóc tách nội dung: {selectedCompetitor?.domain}</span>
            </DialogTitle>
            <DialogDescription className="text-xs text-[#667085] line-clamp-1">
              {selectedCompetitor?.url}
            </DialogDescription>
          </DialogHeader>

          {selectedCompetitor && (
            <div className="space-y-4 pt-2">
              {/* Quick stats in modal */}
              <div className="grid grid-cols-3 gap-2 rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 text-center text-xs">
                <div>
                  <span className="text-[#667085]">Số từ:</span>
                  <p className="font-semibold text-[#172B4D] mt-0.5">{selectedCompetitor.word_count.toLocaleString()}</p>
                </div>
                <div>
                  <span className="text-[#667085]">Mật độ KW:</span>
                  <p className="font-semibold text-[#172B4D] mt-0.5">{selectedCompetitor.keyword_density}%</p>
                </div>
                <div>
                  <span className="text-[#667085]">Số ảnh:</span>
                  <p className="font-semibold text-[#172B4D] mt-0.5">{selectedCompetitor.images_count}</p>
                </div>
              </div>

              {/* LSI Entities tags */}
              {selectedCompetitor.lsi_keywords && selectedCompetitor.lsi_keywords.length > 0 && (
                <div>
                  <h4 className="text-xs font-semibold text-[#172B4D] mb-1.5 flex items-center space-x-1">
                    <Sparkles className="h-3.5 w-3.5 text-[#E9A23B]" />
                    <span>Thực thể ngữ nghĩa LSI tìm thấy:</span>
                  </h4>
                  <div className="flex flex-wrap gap-1.5">
                    {selectedCompetitor.lsi_keywords.map((lsi) => (
                      <Badge key={lsi} variant="outline" className="text-xs bg-[#F8FAFC] text-[#172B4D] font-normal">
                        {lsi}
                      </Badge>
                    ))}
                  </div>
                </div>
              )}

              {/* Heading Map Tree */}
              <div>
                <h4 className="text-xs font-semibold text-[#172B4D] mb-1.5 flex items-center space-x-1">
                  <Heading className="h-3.5 w-3.5 text-[#2583E9]" />
                  <span>Cấu trúc Headings (Heading Map):</span>
                </h4>
                <ScrollArea className="h-56 rounded-[12px] border border-[#E8EDF3] bg-white p-3">
                  {selectedCompetitor.heading_structure && selectedCompetitor.heading_structure.length > 0 ? (
                    <div className="space-y-1.5">
                      {selectedCompetitor.heading_structure.map((h, idx) => (
                        <div
                          key={`${h.tag}-${idx}`}
                          className={`text-xs flex items-start space-x-2 ${
                            h.level === 1
                              ? 'font-semibold text-[#172B4D] border-b border-[#E8EDF3] pb-1'
                              : h.level === 2
                              ? 'font-semibold text-[#2583E9] pl-3'
                              : h.level === 3
                              ? 'text-[#667085] pl-6'
                              : 'text-[#98A2B3] pl-9 italic'
                          }`}
                        >
                          <span className="rounded-full bg-[#F1F5F9] px-1.5 py-0.5 text-[10px] font-mono uppercase text-[#667085]">
                            {h.tag}
                          </span>
                          <span className="leading-snug">{h.text}</span>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <p className="text-xs text-[#98A2B3] italic text-center py-4">Không trích xuất được heading</p>
                  )}
                </ScrollArea>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
