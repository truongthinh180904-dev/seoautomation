"use client";

import React, { useEffect, useState, useTransition } from 'react';
import Link from 'next/link';
import {
  Link2,
  ExternalLink,
  Search,
  CheckCircle2,
  XCircle,
  AlertTriangle,
  Network,
  Sparkles,
  ArrowRight,
  Layers,
  Globe,
  Loader2,
  FileText,
  Check,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs';
import { Skeleton } from '@/components/ui/skeleton';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';
import { ProductionSectionTabs } from '@/components/features/articles/ProductionSectionTabs';

interface WebsiteOption {
  id: number;
  name: string;
  domain: string;
}

interface ArticleRef {
  id: number;
  title: string;
  slug: string;
  focus_keyword?: string;
  status: string;
}

interface LinkSuggestion {
  id: number;
  workspace_id: number;
  website_id: number;
  source_article_id: number;
  target_article_id: number;
  suggested_anchor_text: string;
  context_sentence?: string;
  relevance_score: number;
  status: 'pending' | 'accepted' | 'rejected' | 'applied';
  created_at: string;
  source_article?: ArticleRef;
  target_article?: ArticleRef;
}

interface GraphNode {
  id: number;
  title: string;
  slug: string;
  status: string;
  focus_keyword?: string;
  inbound_count: number;
  outbound_count: number;
}

interface GraphEdge {
  id: number;
  source: number;
  target: number;
  anchor_text: string;
  relevance_score: number;
  status: string;
}

interface ExternalDomainNode {
  domain: string;
  inbound_count: number;
  broken_count: number;
  dofollow_count: number;
}

interface ExternalLinkItem {
  id: number;
  article_id: number;
  url: string;
  domain: string;
  anchor_text?: string;
  rel_attribute: string;
  http_status?: number | null;
  is_broken: boolean;
  last_checked_at?: string | null;
  article?: { id: number; title: string; slug: string; status: string };
}

interface ExternalLinksSummary {
  stats: {
    total_external_links: number;
    unique_domains: number;
    broken_links: number;
    dofollow_count: number;
    nofollow_count: number;
  };
  domains: Array<{ domain: string; count: number; broken_count: number; dofollow_count: number }>;
  links: ExternalLinkItem[];
}

interface GraphData {
  nodes: GraphNode[];
  edges: GraphEdge[];
  external_nodes?: ExternalDomainNode[];
  external_edges?: Array<{ id: number; source_article_id: number; target_domain: string; url: string; rel: string; is_broken: boolean }>;
}

interface OrphanArticle {
  id: number;
  title: string;
  slug: string;
  status: string;
  focus_keyword?: string;
  created_at: string;
}

export default function InternalLinksPage() {
  const [websites, setWebsites] = useState<WebsiteOption[]>([]);
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [isLoadingWebsites, setIsLoadingWebsites] = useState<boolean>(true);

  // Suggestions state
  const [suggestions, setSuggestions] = useState<LinkSuggestion[]>([]);
  const [isLoadingSuggestions, setIsLoadingSuggestions] = useState<boolean>(false);
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [searchQuery, setSearchQuery] = useState<string>('');

  // Graph state
  const [graphData, setGraphData] = useState<GraphData>({ nodes: [], edges: [] });
  const [isLoadingGraph, setIsLoadingGraph] = useState<boolean>(false);
  const [selectedNode, setSelectedNode] = useState<GraphNode | null>(null);

  // Orphans state
  const [orphans, setOrphans] = useState<OrphanArticle[]>([]);
  const [isLoadingOrphans, setIsLoadingOrphans] = useState<boolean>(false);

  // External links state
  const [externalData, setExternalData] = useState<ExternalLinksSummary>({
    stats: { total_external_links: 0, unique_domains: 0, broken_links: 0, dofollow_count: 0, nofollow_count: 0 },
    domains: [],
    links: [],
  });
  const [isLoadingExternal, setIsLoadingExternal] = useState<boolean>(false);
  const [isScanningExternal, setIsScanningExternal] = useState<boolean>(false);

  // Actions
  const [isScanning, setIsScanning] = useState<boolean>(false);
  const [applyingId, setApplyingId] = useState<number | null>(null);
  const [isPending, startTransition] = useTransition();

  // Load Websites
  useEffect(() => {
    async function loadWebsites() {
      try {
        setIsLoadingWebsites(true);
        const res = await apiClient.get<{ data: WebsiteOption[] }>('/websites');
        const list = res.data?.data || [];
        setWebsites(list);
        if (list.length > 0) {
          setSelectedWebsiteId(list[0].id);
        }
      } catch (err: unknown) {
        toast.error('Không thể tải danh sách websites');
      } finally {
        setIsLoadingWebsites(false);
      }
    }
    loadWebsites();
  }, []);

  // Load data when selectedWebsiteId changes
  useEffect(() => {
    if (!selectedWebsiteId) return;

    loadSuggestions(selectedWebsiteId);
    loadGraph(selectedWebsiteId);
    loadOrphans(selectedWebsiteId);
    loadExternalLinks(selectedWebsiteId);
  }, [selectedWebsiteId]);

  async function loadSuggestions(websiteId: number) {
    try {
      setIsLoadingSuggestions(true);
      const res = await apiClient.get<{ data: { data: LinkSuggestion[] } }>(
        `/internal-links?website_id=${websiteId}&per_page=50`
      );
      setSuggestions(res.data?.data?.data || []);
    } catch {
      toast.error('Lỗi tải danh sách gợi ý liên kết');
    } finally {
      setIsLoadingSuggestions(false);
    }
  }

  async function loadGraph(websiteId: number) {
    try {
      setIsLoadingGraph(true);
      const res = await apiClient.get<{ data: GraphData }>(
        `/internal-links/graph?website_id=${websiteId}`
      );
      setGraphData(res.data?.data || { nodes: [], edges: [] });
    } catch {
      // Graph might be empty initially
    } finally {
      setIsLoadingGraph(false);
    }
  }

  async function loadOrphans(websiteId: number) {
    try {
      setIsLoadingOrphans(true);
      const res = await apiClient.get<{ data: OrphanArticle[] }>(
        `/internal-links/orphans?website_id=${websiteId}`
      );
      setOrphans(res.data?.data || []);
    } catch {
      toast.error('Lỗi tải danh sách bài viết mồ côi');
    } finally {
      setIsLoadingOrphans(false);
    }
  }

  async function loadExternalLinks(websiteId: number) {
    try {
      setIsLoadingExternal(true);
      const res = await apiClient.get<{ data: ExternalLinksSummary }>(
        `/internal-links/external?website_id=${websiteId}`
      );
      if (res.data?.data) {
        setExternalData(res.data.data);
      }
    } catch {
      // ignore if empty
    } finally {
      setIsLoadingExternal(false);
    }
  }

  async function handleScanExternalLinks() {
    if (!selectedWebsiteId) return;
    try {
      setIsScanningExternal(true);
      const res = await apiClient.post<{ message: string; data: ExternalLinksSummary }>(
        '/internal-links/external/scan',
        { website_id: selectedWebsiteId, check_health: true }
      );
      if (res.data?.data) {
        setExternalData(res.data.data);
      }
      toast.success(res.data?.message || 'Đã quét External Links & kiểm tra mã HTTP 404!');
      loadGraph(selectedWebsiteId);
    } catch {
      toast.error('Không thể quét External Links.');
    } finally {
      setIsScanningExternal(false);
    }
  }

  // Handle Scan
  async function handleScanWebsite() {
    if (!selectedWebsiteId) return;
    try {
      setIsScanning(true);
      const res = await apiClient.post<{ message: string; data: { suggestions_found: number } }>(
        '/internal-links/scan',
        { website_id: selectedWebsiteId }
      );
      toast.success(res.data?.message || 'Quét thành công');
      loadSuggestions(selectedWebsiteId);
      loadGraph(selectedWebsiteId);
      loadOrphans(selectedWebsiteId);
    } catch (err: unknown) {
      toast.error('Không thể quét liên kết nội bộ');
    } finally {
      setIsScanning(false);
    }
  }

  // Handle Apply
  async function handleApply(id: number) {
    try {
      setApplyingId(id);
      const res = await apiClient.post<{ message: string }>(`/internal-links/${id}/apply`);
      toast.success(res.data?.message || 'Đã chèn liên kết vào bài viết');
      setSuggestions((prev) =>
        prev.map((s) => (s.id === id ? { ...s, status: 'applied' } : s))
      );
      if (selectedWebsiteId) {
        loadGraph(selectedWebsiteId);
        loadOrphans(selectedWebsiteId);
      }
    } catch {
      toast.error('Lỗi khi chèn liên kết');
    } finally {
      setApplyingId(null);
    }
  }

  // Handle Accept
  async function handleAccept(id: number) {
    try {
      await apiClient.post(`/internal-links/${id}/accept`);
      toast.success('Đã chấp nhận đề xuất');
      setSuggestions((prev) =>
        prev.map((s) => (s.id === id ? { ...s, status: 'accepted' } : s))
      );
    } catch {
      toast.error('Lỗi khi chấp nhận');
    }
  }

  // Handle Reject
  async function handleReject(id: number) {
    try {
      await apiClient.post(`/internal-links/${id}/reject`);
      toast.success('Đã từ chối đề xuất');
      setSuggestions((prev) =>
        prev.map((s) => (s.id === id ? { ...s, status: 'rejected' } : s))
      );
    } catch {
      toast.error('Lỗi khi từ chối');
    }
  }

  // Filtered suggestions
  const filteredSuggestions = suggestions.filter((s) => {
    if (statusFilter !== 'all' && s.status !== statusFilter) return false;
    if (!searchQuery) return true;
    const query = searchQuery.toLowerCase();
    return (
      s.suggested_anchor_text.toLowerCase().includes(query) ||
      s.source_article?.title.toLowerCase().includes(query) ||
      s.target_article?.title.toLowerCase().includes(query)
    );
  });

  const pendingCount = suggestions.filter((s) => s.status === 'pending').length;
  const appliedCount = suggestions.filter((s) => s.status === 'applied').length;

  return (
    <div className="space-y-6">
      <ProductionSectionTabs />
      {/* Top Header */}
      <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between bg-white p-6 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div>
          <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-[#172B4D] flex items-center gap-2.5">
            <div className="p-2 rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <Link2 className="h-5 w-5" />
            </div>
            Mạng Lưới Liên Kết Nội Bộ &amp; External Links
          </h1>
          <p className="mt-1 text-xs text-[#667085]">
            Quản trị toàn diện bản đồ Internal Link (Pillar/Cluster/Orphan) và kiểm soát External Links (dofollow/nofollow/link gãy 404).
          </p>
        </div>

        {/* Website Selector & Scan Action */}
        <div className="flex flex-wrap items-center gap-3">
          <div className="flex items-center gap-2 rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] px-3 py-1.5">
            <Globe className="h-4 w-4 text-[#98A2B3]" />
            <select
              value={selectedWebsiteId || ''}
              onChange={(e) => setSelectedWebsiteId(Number(e.target.value))}
              disabled={isLoadingWebsites}
              className="bg-transparent text-xs font-semibold text-[#172B4D] focus:outline-none"
            >
              {websites.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.name} ({w.domain})
                </option>
              ))}
            </select>
          </div>

          <Button
            onClick={handleScanWebsite}
            disabled={isScanning || !selectedWebsiteId}
            className="gap-2 bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs font-semibold"
          >
            {isScanning ? (
              <>
                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                Đang quét liên kết...
              </>
            ) : (
              <>
                <Sparkles className="h-3.5 w-3.5" />
                Quét cơ hội liên kết
              </>
            )}
          </Button>
        </div>
      </div>

      {/* KPI Cards */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Card className="border border-[#E8EDF3] rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-white">
          <CardContent className="p-4 flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-[#667085]">Tổng đề xuất</p>
              <h3 className="mt-1 text-xl font-bold text-[#172B4D]">{suggestions.length}</h3>
            </div>
            <div className="rounded-[10px] bg-[#EAF3FF] p-2.5 text-[#2583E9]">
              <Link2 className="h-5 w-5" />
            </div>
          </CardContent>
        </Card>

        <Card className="border border-[#E9A23B]/25 rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-[#FEF6E7]">
          <CardContent className="p-4 flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-[#667085]">Chờ duyệt (Pending)</p>
              <h3 className="mt-1 text-xl font-bold text-[#E9A23B]">{pendingCount}</h3>
            </div>
            <div className="rounded-[10px] bg-white/80 p-2.5 text-[#E9A23B]">
              <AlertTriangle className="h-5 w-5" />
            </div>
          </CardContent>
        </Card>

        <Card className="border border-[#16A36A]/25 rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-[#ECFDF5]">
          <CardContent className="p-4 flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-[#667085]">Đã chèn (Applied)</p>
              <h3 className="mt-1 text-xl font-bold text-[#16A36A]">{appliedCount}</h3>
            </div>
            <div className="rounded-[10px] bg-white/80 p-2.5 text-[#16A36A]">
              <CheckCircle2 className="h-5 w-5" />
            </div>
          </CardContent>
        </Card>

        <Card className="border border-[#E35D5B]/25 rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-[#FEF2F2]">
          <CardContent className="p-4 flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-[#667085]">Bài viết mồ côi</p>
              <h3 className="mt-1 text-xl font-bold text-[#E35D5B]">{orphans.length}</h3>
            </div>
            <div className="rounded-[10px] bg-white/80 p-2.5 text-[#E35D5B]">
              <Layers className="h-5 w-5" />
            </div>
          </CardContent>
        </Card>
      </div>

      {/* Main Tabs Container */}
      <Tabs defaultValue="suggestions" className="space-y-4">
        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <TabsList className="bg-[#F8FAFC] border border-[#E8EDF3] p-1 rounded-[10px]">
            <TabsTrigger value="suggestions" className="gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
              <Link2 className="h-3.5 w-3.5" />
              Cơ hội liên kết ({filteredSuggestions.length})
            </TabsTrigger>
            <TabsTrigger value="orphans" className="gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
              <Layers className="h-3.5 w-3.5" />
              Bài viết mồ côi ({orphans.length})
            </TabsTrigger>
            <TabsTrigger value="graph" className="gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
              <Network className="h-3.5 w-3.5" />
              Đồ thị liên kết ({graphData.nodes.length} bài)
            </TabsTrigger>
            <TabsTrigger value="external" className="gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
              <Globe className="h-3.5 w-3.5" />
              External Links ({externalData.stats.total_external_links})
            </TabsTrigger>
          </TabsList>
        </div>

        {/* TAB 1: SUGGESTIONS */}
        <TabsContent value="suggestions" className="space-y-4">
          <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <CardHeader className="pb-3">
              <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <CardTitle className="text-base font-semibold text-[#172B4D]">Danh sách đề xuất Anchor Text</CardTitle>
                  <CardDescription className="text-xs text-[#667085]">
                    Thuật toán tự động tìm câu văn phù hợp trong bài nguồn để chèn link tới bài đích.
                  </CardDescription>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                  <div className="relative w-64">
                    <Search className="absolute left-3 top-2.5 h-4 w-4 text-[#98A2B3]" />
                    <Input
                      placeholder="Tìm từ khóa / bài viết..."
                      value={searchQuery}
                      onChange={(e) => setSearchQuery(e.target.value)}
                      className="pl-9 text-xs rounded-[9px]"
                    />
                  </div>

                  <div className="flex items-center gap-1">
                    {['all', 'pending', 'accepted', 'applied', 'rejected'].map((st) => (
                      <Button
                        key={st}
                        variant={statusFilter === st ? 'default' : 'outline'}
                        size="sm"
                        onClick={() => setStatusFilter(st)}
                        className={`text-xs font-semibold capitalize rounded-[9px] ${
                          statusFilter === st
                            ? 'bg-[#2583E9] hover:bg-[#1474D4] text-white'
                            : 'border-[#E8EDF3] text-[#667085] hover:bg-[#F8FAFC]'
                        }`}
                      >
                        {st === 'all' ? 'Tất cả' : st}
                      </Button>
                    ))}
                  </div>
                </div>
              </div>
            </CardHeader>

            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm text-[#667085]">
                  <thead className="bg-[#F8FAFC] border-y border-[#E8EDF3] text-xs uppercase text-[#98A2B3] font-semibold">
                    <tr>
                      <th className="px-6 py-3">Bài viết nguồn</th>
                      <th className="px-6 py-3">Bài viết đích</th>
                      <th className="px-6 py-3">Anchor Text đề xuất</th>
                      <th className="px-6 py-3">Ngữ cảnh chèn câu</th>
                      <th className="px-6 py-3 whitespace-nowrap">Độ liên quan</th>
                      <th className="px-6 py-3 whitespace-nowrap">Trạng thái</th>
                      <th className="px-6 py-3 text-right whitespace-nowrap">Hành động</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E8EDF3]">
                    {isLoadingSuggestions ? (
                      <tr>
                        <td colSpan={7} className="px-6 py-8 text-center text-[#98A2B3]">
                          <Loader2 className="mx-auto h-6 w-6 animate-spin text-[#2583E9]" />
                          <p className="mt-2 text-xs">Đang tải đề xuất...</p>
                        </td>
                      </tr>
                    ) : filteredSuggestions.length === 0 ? (
                      <tr>
                        <td colSpan={7} className="px-6 py-12 text-center text-[#667085]">
                          <Link2 className="mx-auto h-8 w-8 text-[#98A2B3]" />
                          <p className="mt-2 font-semibold text-[#172B4D]">Chưa có đề xuất nào</p>
                          <p className="text-xs text-[#667085]">Bấm &quot;Quét cơ hội liên kết&quot; để AI phân tích toàn bộ website.</p>
                        </td>
                      </tr>
                    ) : (
                      filteredSuggestions.map((item) => (
                        <tr key={item.id} className="hover:bg-[#F8FAFC] transition-colors">
                          <td className="px-6 py-4 max-w-xs">
                            <div className="font-semibold text-[#172B4D] line-clamp-2">
                              {item.source_article?.title || `#${item.source_article_id}`}
                            </div>
                            <span className="text-xs text-[#98A2B3]">
                              Slug: {item.source_article?.slug}
                            </span>
                          </td>

                          <td className="px-6 py-4 max-w-xs">
                            <div className="font-semibold text-[#2583E9] line-clamp-2 flex items-center gap-1">
                              {item.target_article?.title || `#${item.target_article_id}`}
                              <ArrowRight className="h-3 w-3 shrink-0 text-[#98A2B3]" />
                            </div>
                            <span className="text-xs text-[#98A2B3]">
                              Keyword: {item.target_article?.focus_keyword || 'N/A'}
                            </span>
                          </td>

                          <td className="px-6 py-4">
                            <Badge variant="secondary" className="rounded-full font-semibold text-[#2583E9] bg-[#EAF3FF]">
                              {item.suggested_anchor_text}
                            </Badge>
                          </td>

                          <td className="px-6 py-4 max-w-md">
                            <p className="text-xs text-[#667085] italic bg-[#F8FAFC] p-2.5 rounded-[9px] border border-[#E8EDF3] line-clamp-3">
                              &quot;{item.context_sentence || 'N/A'}&quot;
                            </p>
                          </td>

                          <td className="px-6 py-4 whitespace-nowrap">
                            <div className="flex items-center gap-2">
                              <span className="font-semibold text-xs text-[#172B4D]">
                                {Number(item.relevance_score).toFixed(0)}%
                              </span>
                              <div className="h-1.5 w-16 bg-[#F8FAFC] border border-[#E8EDF3] rounded-full overflow-hidden">
                                <div
                                  className="h-full bg-[#16A36A] rounded-full"
                                  style={{ width: `${Math.min(100, item.relevance_score)}%` }}
                                />
                              </div>
                            </div>
                          </td>

                          <td className="px-6 py-4 whitespace-nowrap">
                            {item.status === 'applied' && (
                              <Badge className="rounded-full bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5] font-semibold text-xs gap-1">
                                <Check className="h-3 w-3" /> Đã chèn
                              </Badge>
                            )}
                            {item.status === 'accepted' && (
                              <Badge className="rounded-full bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF] font-semibold text-xs">
                                Đã chấp nhận
                              </Badge>
                            )}
                            {item.status === 'pending' && (
                              <Badge className="rounded-full bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FEF6E7] font-semibold text-xs">
                                Chờ duyệt
                              </Badge>
                            )}
                            {item.status === 'rejected' && (
                              <Badge className="rounded-full bg-[#F8FAFC] text-[#667085] hover:bg-[#F8FAFC] border border-[#E8EDF3] font-semibold text-xs">
                                Từ chối
                              </Badge>
                            )}
                          </td>

                          <td className="px-6 py-4 text-right whitespace-nowrap">
                            <div className="flex items-center justify-end gap-1.5">
                              {item.status !== 'applied' && (
                                <Button
                                  size="sm"
                                  variant="default"
                                  disabled={applyingId === item.id}
                                  onClick={() => handleApply(item.id)}
                                  className="h-8 gap-1 rounded-[9px] bg-[#16A36A] font-semibold text-xs hover:bg-[#16A36A]/90 text-white"
                                >
                                  {applyingId === item.id ? (
                                    <Loader2 className="h-3 w-3 animate-spin" />
                                  ) : (
                                    <CheckCircle2 className="h-3 w-3" />
                                  )}
                                  Áp dụng
                                </Button>
                              )}

                              {item.status === 'pending' && (
                                <>
                                  <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => handleAccept(item.id)}
                                    className="h-8 text-xs font-semibold rounded-[9px] border-[#E8EDF3] text-[#172B4D]"
                                  >
                                    Chấp nhận
                                  </Button>
                                  <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => handleReject(item.id)}
                                    className="h-8 text-xs rounded-[9px] text-[#E35D5B] hover:bg-[#FEF2F2]"
                                  >
                                    Từ chối
                                  </Button>
                                </>
                              )}
                            </div>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        {/* TAB 2: ORPHAN ARTICLES */}
        <TabsContent value="orphans" className="space-y-4">
          <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <CardHeader>
              <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                <AlertTriangle className="h-5 w-5 text-[#E9A23B]" />
                Cảnh Báo: Các Bài Viết Chưa Được Liên Kết Nội Bộ (Orphan Articles)
              </CardTitle>
              <CardDescription className="text-xs text-[#667085]">
                Bài viết mồ côi là những bài không có bất kỳ liên kết nội bộ nào trỏ về từ các bài viết khác trong website.
                Google bot khó thu thập dữ liệu và xếp hạng những trang này.
              </CardDescription>
            </CardHeader>

            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm text-[#667085]">
                  <thead className="bg-[#F8FAFC] border-y border-[#E8EDF3] text-xs uppercase text-[#98A2B3] font-semibold">
                    <tr>
                      <th className="px-6 py-3">Tiêu đề bài viết</th>
                      <th className="px-6 py-3">Slug</th>
                      <th className="px-6 py-3">Từ khóa chính</th>
                      <th className="px-6 py-3">Trạng thái bài</th>
                      <th className="px-6 py-3 text-right whitespace-nowrap">Hành động</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E8EDF3]">
                    {isLoadingOrphans ? (
                      <tr>
                        <td colSpan={5} className="px-6 py-8 text-center text-[#98A2B3]">
                          <Loader2 className="mx-auto h-6 w-6 animate-spin text-[#2583E9]" />
                          <p className="mt-2 text-xs">Đang kiểm tra bài viết mồ côi...</p>
                        </td>
                      </tr>
                    ) : orphans.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-6 py-12 text-center text-[#667085]">
                          <CheckCircle2 className="mx-auto h-8 w-8 text-[#16A36A]" />
                          <p className="mt-2 font-semibold text-[#172B4D]">Tuyệt vời! Không có bài viết mồ côi nào.</p>
                          <p className="text-xs text-[#667085]">Tất cả các bài viết đều có ít nhất 1 internal link trỏ về.</p>
                        </td>
                      </tr>
                    ) : (
                      orphans.map((art) => (
                        <tr key={art.id} className="hover:bg-[#F8FAFC] transition-colors">
                          <td className="px-6 py-4 font-semibold text-[#172B4D]">
                            {art.title}
                          </td>
                          <td className="px-6 py-4 text-xs font-mono text-[#667085]">
                            /{art.slug}
                          </td>
                          <td className="px-6 py-4">
                            <Badge variant="outline" className="rounded-full font-medium border-[#E8EDF3] text-[#172B4D]">
                              {art.focus_keyword || 'Chưa đặt'}
                            </Badge>
                          </td>
                          <td className="px-6 py-4">
                            <Badge className="rounded-full capitalize text-xs font-semibold bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF]">
                              {art.status}
                            </Badge>
                          </td>
                          <td className="px-6 py-4 text-right whitespace-nowrap">
                            <Link href={`/articles/${art.id}`}>
                              <Button size="sm" variant="outline" className="text-xs font-semibold gap-1 rounded-[9px] border-[#E8EDF3] text-[#2583E9] hover:bg-[#EAF3FF]">
                                <ExternalLink className="h-3 w-3" />
                                Mở &amp; Sửa bài
                              </Button>
                            </Link>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        {/* TAB 3: LINK GRAPH */}
        <TabsContent value="graph" className="space-y-4">
          <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <CardHeader>
              <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                    <Network className="h-5 w-5 text-[#2583E9]" />
                    Bản Đồ Mạng Lưới Liên Kết Nội Bộ (Knowledge Graph)
                  </CardTitle>
                  <CardDescription className="text-xs text-[#667085]">
                    Trực quan hóa cấu trúc liên kết bài viết: Vòng tròn biểu diễn bài viết, đường nối là liên kết nội bộ.
                  </CardDescription>
                </div>

                <Badge variant="secondary" className="rounded-full font-semibold text-xs bg-[#F8FAFC] border border-[#E8EDF3] text-[#667085]">
                  {graphData.nodes.length} Nodes • {graphData.edges.length} Edges
                </Badge>
              </div>
            </CardHeader>

            <CardContent className="p-6">
              {isLoadingGraph ? (
                <div className="h-96 flex flex-col items-center justify-center text-[#667085]">
                  <Loader2 className="h-8 w-8 animate-spin text-[#2583E9]" />
                  <p className="mt-2 text-sm font-medium">Đang kết xuất đồ thị liên kết...</p>
                </div>
              ) : graphData.nodes.length === 0 ? (
                <div className="h-96 flex flex-col items-center justify-center text-[#667085] border border-dashed border-[#E8EDF3] rounded-[14px] bg-[#F8FAFC]">
                  <Network className="h-10 w-10 text-[#98A2B3]" />
                  <p className="mt-2 font-semibold text-[#172B4D]">Chưa có bài viết nào trên website này</p>
                  <p className="text-xs text-[#667085]">Tạo thêm bài viết để xem bản đồ liên kết.</p>
                </div>
              ) : (
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                  {/* Visual Node Grid */}
                  <div className="lg:col-span-2 rounded-[14px] border border-[#E8EDF3] bg-[#F8FAFC] p-6 min-h-[460px] relative overflow-hidden flex flex-wrap gap-3.5 items-center justify-center">
                    <div className="absolute top-3 left-4 text-[11px] font-mono text-[#98A2B3] uppercase tracking-widest">
                      Visual Cluster Graph
                    </div>

                    {graphData.nodes.map((node) => {
                      const isSelected = selectedNode?.id === node.id;
                      const hasInbound = node.inbound_count > 0;
                      return (
                        <div
                          key={node.id}
                          onClick={() => setSelectedNode(node)}
                          className={`cursor-pointer rounded-[12px] p-4 transition-all duration-200 border ${
                            isSelected
                              ? 'bg-[#2583E9] border-[#2583E9] text-white shadow-sm ring-2 ring-[#2583E9]/25'
                              : hasInbound
                              ? 'bg-white border-[#E8EDF3] text-[#172B4D] hover:border-[#2583E9]/50'
                              : 'bg-[#FEF2F2] border-[#E35D5B]/30 text-[#172B4D] hover:border-[#E35D5B]'
                          }`}
                        >
                          <div className="flex items-center gap-2">
                            <FileText className={`h-4 w-4 shrink-0 ${isSelected ? 'text-white/80' : hasInbound ? 'text-[#2583E9]' : 'text-[#E35D5B]'}`} />
                            <h4 className="font-semibold text-xs max-w-[180px] truncate">
                              {node.title}
                            </h4>
                          </div>

                          <div className={`mt-3 flex items-center justify-between text-[11px] ${isSelected ? 'text-white/85' : 'text-[#667085]'}`}>
                            <span className="flex items-center gap-1 font-mono">
                              📥 {node.inbound_count} in
                            </span>
                            <span className="flex items-center gap-1 font-mono">
                              📤 {node.outbound_count} out
                            </span>
                          </div>
                        </div>
                      );
                    })}
                  </div>

                  {/* Node Inspector Details */}
                  <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] space-y-4">
                    <h3 className="font-semibold text-xs uppercase tracking-wider text-[#98A2B3]">
                      Chi tiết bài viết đã chọn
                    </h3>

                    {selectedNode ? (
                      <div className="space-y-4">
                        <div>
                          <h4 className="text-base font-semibold text-[#172B4D]">{selectedNode.title}</h4>
                          <p className="text-xs text-[#98A2B3] font-mono mt-0.5">/{selectedNode.slug}</p>
                        </div>

                        <div className="grid grid-cols-2 gap-2.5 text-center">
                          <div className="rounded-[10px] bg-[#EAF3FF] p-3">
                            <p className="text-[11px] font-semibold uppercase text-[#667085]">Liên kết trỏ vào</p>
                            <p className="text-xl font-bold text-[#2583E9] mt-1">{selectedNode.inbound_count}</p>
                          </div>
                          <div className="rounded-[10px] bg-[#ECFDF5] p-3">
                            <p className="text-[11px] font-semibold uppercase text-[#667085]">Liên kết trỏ ra</p>
                            <p className="text-xl font-bold text-[#16A36A] mt-1">{selectedNode.outbound_count}</p>
                          </div>
                        </div>

                        {selectedNode.inbound_count === 0 && (
                          <div className="rounded-[10px] bg-[#FEF2F2] border border-[#E35D5B]/20 p-3 text-xs text-[#E35D5B] font-medium flex items-center gap-2">
                            <AlertTriangle className="h-4 w-4 shrink-0 text-[#E35D5B]" />
                            Bài viết này chưa có liên kết nào trỏ vào!
                          </div>
                        )}

                        <div className="pt-2">
                          <Link href={`/articles/${selectedNode.id}`} className="w-full">
                            <Button className="w-full gap-2 font-semibold bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs">
                              <ExternalLink className="h-3.5 w-3.5" />
                              Mở &amp; Sửa bài viết
                            </Button>
                          </Link>
                        </div>
                      </div>
                    ) : (
                      <div className="p-8 text-center text-[#98A2B3]">
                        <FileText className="mx-auto h-8 w-8 text-[#98A2B3]/70" />
                        <p className="mt-2 text-xs text-[#667085]">Click vào bất kỳ bài viết nào trong đồ thị để xem chi tiết liên kết.</p>
                      </div>
                    )}

                    {(graphData.external_nodes?.length ?? 0) > 0 && (
                      <div className="pt-4 border-t border-[#E8EDF3] space-y-2">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">
                          External Domains kết nối ({graphData.external_nodes?.length})
                        </p>
                        <div className="flex flex-wrap gap-1.5">
                          {graphData.external_nodes?.slice(0, 12).map((ext) => (
                            <span
                              key={ext.domain}
                              className={`inline-flex items-center gap-1 rounded-full border border-dashed px-2.5 py-0.5 text-[11px] font-medium ${
                                ext.broken_count > 0
                                  ? 'border-[#E35D5B] bg-[#FEF2F2] text-[#E35D5B]'
                                  : 'border-[#2583E9]/40 bg-[#EAF3FF]/50 text-[#2583E9]'
                              }`}
                            >
                              <Globe className="h-3 w-3" />
                              {ext.domain} ({ext.inbound_count})
                            </span>
                          ))}
                        </div>
                      </div>
                    )}
                  </div>
                </div>
              )}
            </CardContent>
          </Card>
        </TabsContent>

        {/* TAB 4: EXTERNAL LINKS AUDIT */}
        <TabsContent value="external" className="space-y-4">
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <Card className="border-[#E8EDF3] rounded-[14px] bg-white">
              <CardContent className="p-4">
                <p className="text-xs text-[#667085]">Tổng External Links</p>
                <p className="mt-1 text-xl font-bold text-[#172B4D]">{externalData.stats.total_external_links}</p>
              </CardContent>
            </Card>
            <Card className="border-[#E8EDF3] rounded-[14px] bg-white">
              <CardContent className="p-4">
                <p className="text-xs text-[#667085]">Domain đích duy nhất</p>
                <p className="mt-1 text-xl font-bold text-[#2583E9]">{externalData.stats.unique_domains}</p>
              </CardContent>
            </Card>
            <Card className="border-[#E8EDF3] rounded-[14px] bg-white">
              <CardContent className="p-4">
                <p className="text-xs text-[#667085]">Dofollow / Nofollow</p>
                <p className="mt-1 text-xl font-bold text-[#16A36A]">
                  {externalData.stats.dofollow_count}{' '}
                  <span className="text-sm font-medium text-[#667085]">/ {externalData.stats.nofollow_count}</span>
                </p>
              </CardContent>
            </Card>
            <Card className="border-[#E35D5B]/25 rounded-[14px] bg-[#FEF2F2]">
              <CardContent className="p-4">
                <p className="text-xs text-[#667085]">Link gãy (404 / Lỗi)</p>
                <p className="mt-1 text-xl font-bold text-[#E35D5B]">{externalData.stats.broken_links}</p>
              </CardContent>
            </Card>
          </div>

          <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <CardHeader className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
              <div>
                <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                  <Globe className="h-5 w-5 text-[#2583E9]" />
                  Quản trị External Links &amp; Kiểm tra Sức khỏe Liên kết (404)
                </CardTitle>
                <CardDescription className="text-xs text-[#667085]">
                  Theo dõi toàn bộ liên kết trỏ ra ngoài từ bài viết, kiểm soát thuộc tính rel và phát hiện link hỏng kịp thời.
                </CardDescription>
              </div>
              <Button
                onClick={handleScanExternalLinks}
                disabled={isScanningExternal || !selectedWebsiteId}
                className="gap-1.5 bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs font-semibold"
              >
                {isScanningExternal ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Sparkles className="h-3.5 w-3.5" />}
                Quét External Links &amp; Check 404
              </Button>
            </CardHeader>

            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs text-[#667085]">
                  <thead className="bg-[#F8FAFC] border-y border-[#E8EDF3] uppercase text-[#98A2B3] font-semibold">
                    <tr>
                      <th className="px-5 py-3">Domain &amp; URL đích</th>
                      <th className="px-5 py-3">Anchor Text</th>
                      <th className="px-5 py-3">Bài viết nguồn</th>
                      <th className="px-5 py-3">Rel</th>
                      <th className="px-5 py-3">HTTP Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E8EDF3]">
                    {isLoadingExternal ? (
                      <tr>
                        <td colSpan={5} className="px-5 py-8 text-center">
                          <Loader2 className="mx-auto h-5 w-5 animate-spin text-[#2583E9]" />
                        </td>
                      </tr>
                    ) : externalData.links.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-5 py-10 text-center text-[#667085]">
                          Chưa có dữ liệu External Links. Bấm <strong>Quét External Links &amp; Check 404</strong> để trích xuất từ toàn bộ bài viết.
                        </td>
                      </tr>
                    ) : (
                      externalData.links.map((lnk) => (
                        <tr key={lnk.id} className="hover:bg-[#F8FAFC]">
                          <td className="px-5 py-3.5 max-w-xs">
                            <p className="font-semibold text-[#172B4D]">{lnk.domain}</p>
                            <a
                              href={lnk.url}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="text-[11px] text-[#2583E9] hover:underline truncate block"
                            >
                              {lnk.url}
                            </a>
                          </td>
                          <td className="px-5 py-3.5 text-[#172B4D] font-medium">
                            {lnk.anchor_text || '—'}
                          </td>
                          <td className="px-5 py-3.5">
                            {lnk.article ? (
                              <Link href={`/articles/${lnk.article.id}`} className="text-[#2583E9] hover:underline font-medium">
                                {lnk.article.title}
                              </Link>
                            ) : (
                              `#${lnk.article_id}`
                            )}
                          </td>
                          <td className="px-5 py-3.5">
                            <Badge variant="outline" className="text-[10px] uppercase">
                              {lnk.rel_attribute}
                            </Badge>
                          </td>
                          <td className="px-5 py-3.5">
                            {lnk.is_broken ? (
                              <Badge className="bg-[#FEF2F2] text-[#E35D5B] hover:bg-[#FEF2F2]">
                                Lỗi ({lnk.http_status || 'Unreachable'})
                              </Badge>
                            ) : lnk.http_status ? (
                              <Badge className="bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5]">
                                HTTP {lnk.http_status}
                              </Badge>
                            ) : (
                              <Badge variant="secondary">Chưa kiểm tra</Badge>
                            )}
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>
  );
}
