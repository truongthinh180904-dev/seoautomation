"use client";

import React, { useState, useEffect, useCallback } from 'react';
import Link from 'next/link';
import {
  Layers,
  PlusCircle,
  Sparkles,
  Clock,
  Coins,
  AlertCircle,
  CheckCircle2,
  Globe,
  RefreshCw,
  Sliders,
  FileText,
  Loader2,
  History,
  Info,
  Check,
  Upload,
  FolderTree,
  FileSpreadsheet,
  Calendar as CalendarIcon,
  Zap,
  Send,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs';
import { Skeleton } from '@/components/ui/skeleton';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';
import apiClient, { get, post } from '@/lib/api/client';
import { BulkProgressMonitor, BulkBatchProgress } from '@/components/features/bulk/BulkProgressMonitor';
import { BulkProductionCalendar, CampaignOption } from '@/components/features/bulk/BulkProductionCalendar';
import { AutomationFlowCanvas } from '@/components/features/bulk/AutomationFlowCanvas';
import { ProductionSectionTabs } from '@/components/features/articles/ProductionSectionTabs';

interface WebsiteItem {
  id: number;
  name: string;
  domain: string;
  url?: string;
}

interface ApiResponseEnvelope<T> {
  success: boolean;
  message?: string;
  data: T;
}

interface BatchListResponse {
  success: boolean;
  data: BulkBatchProgress[];
  meta?: {
    current_page: number;
    last_page: number;
    total: number;
  };
}

interface TopicClusterItem {
  id: number;
  topic: string;
  pillar_keyword?: { id: number; keyword: string };
  keywords?: Array<{ id: number; keyword: string }>;
}

export default function BulkGeneratorPage() {
  const [websites, setWebsites] = useState<WebsiteItem[]>([]);
  const [selectedWebsiteId, setSelectedWebsiteId] = useState<number | null>(null);
  const [isLoadingWebsites, setIsLoadingWebsites] = useState(true);

  // Topic Clusters State
  const [topicClusters, setTopicClusters] = useState<TopicClusterItem[]>([]);
  const [isLoadingClusters, setIsLoadingClusters] = useState(false);

  // Form State
  const [batchName, setBatchName] = useState('');
  const [keywordsText, setKeywordsText] = useState('');
  const [tone, setTone] = useState<'professional' | 'conversational' | 'authoritative' | 'persuasive'>('professional');
  const [lengthTierOption, setLengthTierOption] = useState<'auto' | 'short' | 'standard' | 'comprehensive' | 'pillar' | 'custom'>('auto');
  const [customWordCount, setCustomWordCount] = useState<number>(1500);
  const [targetWordCount, setTargetWordCount] = useState<number>(1400);
  const [qualityTier, setQualityTier] = useState<'standard' | 'premium'>('standard');
  const [imageMode, setImageMode] = useState<'stock' | 'hybrid' | 'ai'>('stock');
  const [includeImages, setIncludeImages] = useState<boolean>(true);
  const [autoInternalLinks, setAutoInternalLinks] = useState<boolean>(true);
  const [publishMode, setPublishMode] = useState<'publish' | 'scheduled' | 'draft'>('scheduled');
  const [autoPublish, setAutoPublish] = useState<boolean>(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isRealProducing, setIsRealProducing] = useState(false);

  // Monitor & History State
  const [activeBatch, setActiveBatch] = useState<BulkBatchProgress | null>(null);
  const [pastBatches, setPastBatches] = useState<BulkBatchProgress[]>([]);
  const [isLoadingHistory, setIsLoadingHistory] = useState(false);
  const [isCancelling, setIsCancelling] = useState(false);
  const [activeTab, setActiveTab] = useState<'calendar' | 'flow' | 'create' | 'monitor' | 'history'>('calendar');

  // Flow canvas states passed from calendar
  const [activeFlowCampaign, setActiveFlowCampaign] = useState<string>('Chiến dịch Nha khoa Thẩm mỹ Silo 2026');
  const [activeFlowCampaignId, setActiveFlowCampaignId] = useState<number | null>(null);
  const [activeFlowTotal, setActiveFlowTotal] = useState<number>(12);

  // Parse keywords list
  const parsedKeywords = keywordsText
    .split(/[\r\n,]+/)
    .map((k) => k.trim())
    .filter((k) => k.length > 0);

  const keywordCount = parsedKeywords.length;
  const isTierEligible = keywordCount >= 10;
  const unitCost = isTierEligible ? 18 : 20;
  const estimatedCredits = keywordCount * unitCost;

  // Load websites on mount
  const fetchWebsites = useCallback(async () => {
    try {
      setIsLoadingWebsites(true);
      const res = await get<ApiResponseEnvelope<WebsiteItem[]>>('/websites');
      if (res && res.data) {
        setWebsites(res.data);
        if (res.data.length > 0) {
          setSelectedWebsiteId((prev) => prev ?? res.data[0].id);
        }
      }
    } catch {
      // Fallback
    } finally {
      setIsLoadingWebsites(false);
    }
  }, []);

  // Load topic clusters
  const fetchTopicClusters = useCallback(async () => {
    try {
      setIsLoadingClusters(true);
      const res = await get<ApiResponseEnvelope<TopicClusterItem[]>>('/topic-clusters');
      if (res && res.data) {
        setTopicClusters(res.data);
      }
    } catch {
      // Silently catch
    } finally {
      setIsLoadingClusters(false);
    }
  }, []);

  // Load batch history
  const fetchBatchHistory = useCallback(async () => {
    try {
      setIsLoadingHistory(true);
      const res = await get<BatchListResponse>('/bulk-batches');
      if (res && res.data) {
        setPastBatches(res.data);
      }
    } catch {
      // Silently catch
    } finally {
      setIsLoadingHistory(false);
    }
  }, []);

  useEffect(() => {
    fetchWebsites();
    fetchBatchHistory();
    fetchTopicClusters();

    if (typeof window !== 'undefined') {
      const prefillRaw = sessionStorage.getItem('bulk_generator_prefill');
      const campaignIdRaw = sessionStorage.getItem('bulk_generator_campaign_id');
      if (prefillRaw) {
        try {
          const parsed = JSON.parse(prefillRaw);
          if (Array.isArray(parsed) && parsed.length > 0) {
            setKeywordsText(parsed.join('\n'));
            if (campaignIdRaw) {
              setBatchName(`Lô bài viết Chiến dịch #${campaignIdRaw}`);
            } else {
              setBatchName(`Lô bài viết chiến lược (${parsed.length} từ khóa)`);
            }
            setActiveTab('create');
            toast.success(`Đã tự động nạp ${parsed.length} từ khóa từ Nghiên cứu & Chiến lược!`);
          }
        } catch {
          // ignore parsing error
        } finally {
          sessionStorage.removeItem('bulk_generator_prefill');
          sessionStorage.removeItem('bulk_generator_campaign_id');
        }
      }
    }
  }, [fetchWebsites, fetchBatchHistory, fetchTopicClusters]);

  const handleSelectCluster = (clusterId: number) => {
    const cluster = topicClusters.find((c) => c.id === clusterId);
    if (!cluster) return;

    const list: string[] = [];
    if (cluster.pillar_keyword?.keyword) {
      list.push(cluster.pillar_keyword.keyword);
    }
    if (cluster.keywords && cluster.keywords.length > 0) {
      cluster.keywords.forEach((k) => {
        if (k.keyword && !list.includes(k.keyword)) {
          list.push(k.keyword);
        }
      });
    }

    if (list.length > 0) {
      setKeywordsText((prev) => {
        const existing = prev.trim();
        return existing ? `${existing}\n${list.join('\n')}` : list.join('\n');
      });
      if (!batchName) {
        setBatchName(`Lô bài viết Cụm: ${cluster.topic}`);
      }
      toast.success(`Đã thêm ${list.length} từ khóa từ Cụm chủ đề "${cluster.topic}"`);
    } else {
      toast.info('Cụm chủ đề chưa có từ khóa con.');
    }
  };

  const handleInsertSampleKeywords = () => {
    const sample = [
      'bọc răng sứ thẩm mỹ giá bao nhiêu',
      'trồng răng implant toàn hàm all on 4',
      'chi phí niềng răng trong suốt invisalign',
      'dán sứ veneer không mài răng uy tín',
      'cấy ghép răng implant có đau không',
      'tẩy trắng răng bằng laser công nghệ cao',
      'nhổ răng khôn số 8 không đau giá rẻ',
      'chữa tủy răng công nghệ vi phẫu',
      'viêm nha chu triệu chứng và cách điều trị',
      'bảng giá dịch vụ nha khoa tổng quát 2026',
    ];
    setKeywordsText(sample.join('\n'));
    if (!batchName) {
      setBatchName('Lô bài viết SEO Mẫu - Nha Khoa 10 Bài');
    }
    toast.success('Đã tải 10 từ khóa chuẩn SEO nha khoa mẫu!');
  };

  const handleFileUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = (event) => {
      const text = event.target?.result as string;
      if (!text) return;

      const lines = text
        .split(/[\r\n]+/)
        .map((l) => l.trim().replace(/^["']|["']$/g, '').split(/[,;\t]/)[0]?.trim())
        .filter((l) => l && l.length > 2 && !l.toLowerCase().startsWith('keyword') && !l.toLowerCase().startsWith('từ khóa'));

      if (lines.length > 0) {
        setKeywordsText((prev) => {
          const existing = prev.trim();
          return existing ? `${existing}\n${lines.join('\n')}` : lines.join('\n');
        });
        toast.success(`Đã nhập thành công ${lines.length} từ khóa từ tệp ${file.name}`);
      } else {
        toast.error('Không tìm thấy danh sách từ khóa hợp lệ trong tệp.');
      }
    };
    reader.readAsText(file);
    e.target.value = '';
  };

  // Poll progress if activeBatch is processing
  useEffect(() => {
    if (!activeBatch || activeBatch.status !== 'processing') return;

    const interval = setInterval(async () => {
      try {
        const res = await get<ApiResponseEnvelope<BulkBatchProgress>>(`/bulk-batches/${activeBatch.uuid}/progress`);
        if (res && res.data) {
          setActiveBatch(res.data);
          if (['completed', 'partially_failed', 'failed', 'cancelled'].includes(res.data.status)) {
            fetchBatchHistory();
          }
        }
      } catch {
        // Silently keep polling
      }
    }, 4000);

    return () => clearInterval(interval);
  }, [activeBatch, fetchBatchHistory]);

  const handleCancelBatch = async (uuid: string) => {
    if (!confirm('Bạn có chắc chắn muốn hủy sản xuất các bài viết còn lại trong lô này? Tiền credit chưa dùng sẽ được hoàn trả.')) {
      return;
    }

    try {
      setIsCancelling(true);
      const res = await post<ApiResponseEnvelope<BulkBatchProgress>>(`/bulk-batches/${uuid}/cancel`);
      if (res && res.data) {
        setActiveBatch(res.data);
        toast.success(res.message || 'Đã hủy lô bài viết thành công. Credit dư đã được hoàn lại.');
        fetchBatchHistory();
      }
    } catch {
      toast.error('Không thể hủy lô bài viết. Vui lòng thử lại.');
    } finally {
      setIsCancelling(false);
    }
  };

  const handleSubmitBatch = async (e: React.FormEvent) => {
    e.preventDefault();

    if (keywordCount < 1) {
      toast.error('Vui lòng nhập tối thiểu 1 từ khóa để sản xuất.');
      return;
    }

    if (keywordCount > 100) {
      toast.error('Mỗi đợt sản xuất tối đa 100 từ khóa để đảm bảo hiệu năng máy chủ.');
      return;
    }

    setIsSubmitting(true);
    try {
      const computedWordCount =
        lengthTierOption === 'auto'
          ? 1400
          : lengthTierOption === 'short'
          ? 1000
          : lengthTierOption === 'standard'
          ? 1500
          : lengthTierOption === 'comprehensive'
          ? 2200
          : lengthTierOption === 'pillar'
          ? 3000
          : customWordCount || 1500;

      const payload = {
        name: batchName.trim() || `Lô bài viết SEO (${keywordCount} từ khóa)`,
        website_id: selectedWebsiteId,
        keywords: parsedKeywords,
        tone,
        target_word_count: computedWordCount,
        length_tier: lengthTierOption,
        quality_tier: qualityTier,
        image_mode: imageMode,
        include_images: includeImages,
        auto_publish: publishMode === 'publish',
        auto_internal_links: autoInternalLinks,
        publish_mode: publishMode,
      };

      const res = await post<ApiResponseEnvelope<BulkBatchProgress>>('/bulk-batches', payload);

      if (res && res.data) {
        toast.success('Khởi tạo lô bài viết thành công! Đang tiến hành sản xuất ngầm.');
        setActiveBatch(res.data);
        setActiveTab('monitor');
        setKeywordsText('');
        setBatchName('');
        fetchBatchHistory();
      }
    } catch (err: unknown) {
      const errorObj = err as { message?: string; error_code?: string; required_credits?: number };
      if (errorObj?.error_code === 'INSUFFICIENT_CREDITS') {
        toast.error(`Số dư credit không đủ! Cần tối thiểu ${errorObj.required_credits || estimatedCredits} credits.`);
      } else {
        toast.error(errorObj?.message || 'Có lỗi xảy ra khi tạo lô bài viết.');
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleStartRealProduction = async () => {
    // Nếu activeBatch đang xử lý
    if (activeBatch && activeBatch.status === 'processing') {
      toast.info('Lô bài viết hiện tại đang được sản xuất ngầm!');
      return;
    }

    if (activeFlowCampaignId) {
      setIsRealProducing(true);
      try {
        await post<ApiResponseEnvelope<any>>(`/campaigns/${activeFlowCampaignId}/start`);
        toast.success(`⚡ Đã kích hoạt sản xuất thực tế cho chiến dịch #${activeFlowCampaignId}!`);
        fetchBatchHistory();
      } catch (err: any) {
        toast.error(err?.message || 'Không thể kích hoạt chiến dịch.');
      } finally {
        setIsRealProducing(false);
      }
      return;
    }

    let keywordsToProduce = parsedKeywords;
    if (keywordsToProduce.length === 0) {
      keywordsToProduce = [
        'bọc răng sứ thẩm mỹ giá bao nhiêu',
        'trồng răng implant toàn hàm all on 4',
        'chi phí niềng răng trong suốt invisalign',
        'dán sứ veneer không mài răng uy tín',
        'cấy ghép răng implant có đau không',
        'tẩy trắng răng bằng laser công nghệ cao',
        'nhổ răng khôn số 8 không đau giá rẻ',
        'chữa tủy răng công nghệ vi phẫu',
        'viêm nha chu triệu chứng và cách điều trị',
        'bảng giá dịch vụ nha khoa tổng quát 2026',
      ];
    }

    setIsRealProducing(true);
    try {
      const computedWordCount =
        lengthTierOption === 'auto'
          ? 1400
          : lengthTierOption === 'short'
          ? 1000
          : lengthTierOption === 'standard'
          ? 1500
          : lengthTierOption === 'comprehensive'
          ? 2200
          : lengthTierOption === 'pillar'
          ? 3000
          : customWordCount || 1500;

      const payload = {
        name: batchName.trim() || `Sản xuất thực tế - ${keywordsToProduce.length} Bài Silo`,
        website_id: selectedWebsiteId || (websites[0]?.id ?? 1),
        keywords: keywordsToProduce,
        tone,
        target_word_count: computedWordCount,
        length_tier: lengthTierOption,
        quality_tier: qualityTier,
        image_mode: imageMode,
        include_images: includeImages,
        auto_publish: publishMode === 'publish',
        auto_internal_links: autoInternalLinks,
        publish_mode: publishMode,
      };

      const res = await post<ApiResponseEnvelope<BulkBatchProgress>>('/bulk-batches', payload);
      if (res && res.data) {
        setActiveBatch(res.data);
        setActiveFlowTotal(keywordsToProduce.length);
        toast.success(`⚡ Bắt đầu sản xuất thực tế ${keywordsToProduce.length} bài viết vào cơ sở dữ liệu!`);
        fetchBatchHistory();
      }
    } catch (err: any) {
      toast.error(err?.message || 'Có lỗi xảy ra khi khởi tạo sản xuất thực tế.');
    } finally {
      setIsRealProducing(false);
    }
  };

  const handleStartFlowWithCampaign = (campaign: CampaignOption, totalToProduce: number) => {
    setActiveFlowCampaign(campaign.name);
    setActiveFlowCampaignId(campaign.id);
    setActiveFlowTotal(totalToProduce);
    setActiveTab('flow');
    toast.success(`Đã nạp ${campaign.name} (${totalToProduce} bài viết) vào Flow Tự Động Hóa!`);
  };

  return (
    <div className="space-y-6 max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-6">
      <ProductionSectionTabs />
      {/* Header Section */}
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-6 rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div>
          <div className="flex items-center gap-3">
            <div className="p-2.5 rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <Layers className="w-5 h-5" />
            </div>
            <div>
              <h1 className="text-xl md:text-2xl font-semibold tracking-tight text-[#172B4D]">
                Sản Xuất Bài Viết Hàng Loạt
              </h1>
              <p className="text-xs text-[#667085] mt-0.5">
                Lên lịch theo cụm Silo, chia đều bài viết theo ngày và theo dõi luồng tự động hóa real-time.
              </p>
            </div>
          </div>
        </div>

        <div className="flex items-center gap-2">
          {activeBatch && (
            <Button
              variant="outline"
              size="sm"
              onClick={() => setActiveTab('monitor')}
              className="flex items-center gap-1.5 text-xs h-9 rounded-[9px] border-[#E8EDF3] text-[#172B4D] hover:bg-[#EAF3FF] hover:text-[#2583E9]"
            >
              <Loader2 className={`w-3.5 h-3.5 ${activeBatch.status === 'processing' ? 'animate-spin text-[#2583E9]' : ''}`} />
              Lô đang chạy ({activeBatch.progress_percent}%)
            </Button>
          )}
        </div>
      </div>

      {/* Main Tabs Navigation */}
      <Tabs value={activeTab} onValueChange={(val) => setActiveTab(val as any)}>
        <TabsList className="bg-[#F8FAFC] border border-[#E8EDF3] p-1 rounded-[10px] flex flex-wrap gap-1 w-fit">
          <TabsTrigger value="calendar" className="flex items-center gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
            <CalendarIcon className="w-3.5 h-3.5" />
            Lịch Sản Xuất Silo
          </TabsTrigger>
          <TabsTrigger value="flow" className="flex items-center gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
            <Zap className="w-3.5 h-3.5" />
            Flow Tự Động Hóa Real-Time
          </TabsTrigger>
          <TabsTrigger value="monitor" className="flex items-center gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
            <Clock className="w-3.5 h-3.5" />
            Tiến Độ Realtime
            {activeBatch && activeBatch.status === 'processing' && (
              <span className="w-2 h-2 rounded-full bg-current animate-pulse ml-0.5" />
            )}
          </TabsTrigger>
          <TabsTrigger value="history" className="flex items-center gap-1.5 text-xs font-semibold rounded-[8px] text-[#667085] data-[state=active]:bg-[#2583E9] data-[state=active]:text-white">
            <History className="w-3.5 h-3.5" />
            Lịch Sử Lô ({pastBatches.length})
          </TabsTrigger>
        </TabsList>

        {/* TAB 1: CUỐN LỊCH SẢN XUẤT HÀNG LOẠT (SILO CADENCE CALENDAR) */}
        <TabsContent value="calendar" className="mt-5 space-y-6">
          <BulkProductionCalendar onStartFlowWithCampaign={handleStartFlowWithCampaign} />
        </TabsContent>

        {/* TAB 2: FLOW TỰ ĐỘNG HÓA REAL-TIME */}
        <TabsContent value="flow" className="mt-5 space-y-6">
          <AutomationFlowCanvas
            campaignName={activeFlowCampaign}
            campaignId={activeFlowCampaignId}
            totalArticles={activeFlowTotal}
            onViewArticles={() => setActiveTab('monitor')}
            onStartRealProduction={handleStartRealProduction}
            isRealProducing={isRealProducing}
            activeBatchUuid={activeBatch?.status === 'processing' ? activeBatch.uuid : null}
          />
        </TabsContent>

        {/* TAB 3: FORM TẠO LÔ MỚI THỦ CÔNG */}
        <TabsContent value="create" className="mt-5 space-y-6">
          <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {/* Left 2 Cols: Form Inputs */}
            <div className="lg:col-span-2 space-y-6">
              <Card className="border border-[#E8EDF3] rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-white">
                <CardHeader>
                  <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                    <Sparkles className="w-4 h-4 text-[#2583E9]" />
                    Cấu Hình Lô Bài Viết
                  </CardTitle>
                  <CardDescription className="text-xs text-[#667085]">
                    Nhập danh sách từ khóa và thiết lập quy chuẩn phong cách bài viết.
                  </CardDescription>
                </CardHeader>
                <CardContent>
                  <form onSubmit={handleSubmitBatch} className="space-y-4">
                    {/* Website Selector */}
                    <div className="space-y-1.5">
                      <label className="text-xs font-semibold text-[#172B4D] flex items-center gap-1.5">
                        <Globe className="w-3.5 h-3.5 text-[#2583E9]" />
                        Website xuất bản
                      </label>
                      {isLoadingWebsites ? (
                        <Skeleton className="h-9 w-full rounded-[9px]" />
                      ) : (
                        <select
                          value={selectedWebsiteId || ''}
                          onChange={(e) => setSelectedWebsiteId(Number(e.target.value))}
                          className="w-full h-9 px-3 text-xs rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] focus:outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/15"
                        >
                          {websites.map((w) => (
                            <option key={w.id} value={w.id}>
                              {w.name} ({w.domain})
                            </option>
                          ))}
                        </select>
                      )}
                    </div>

                    {/* Batch Name */}
                    <div className="space-y-1.5">
                      <label className="text-xs font-semibold text-[#172B4D]">
                        Tên đợt sản xuất (Batch Name)
                      </label>
                      <Input
                        placeholder="VD: Chiến dịch SEO Dịch vụ Nha khoa..."
                        value={batchName}
                        onChange={(e) => setBatchName(e.target.value)}
                        className="h-9 text-xs rounded-[9px]"
                      />
                    </div>

                    {/* Keywords Textarea */}
                    <div className="space-y-2">
                      <div className="flex flex-col sm:flex-row justify-between sm:items-center gap-2">
                        <label className="text-xs font-semibold text-[#172B4D] flex items-center gap-1">
                          <FileText className="w-3.5 h-3.5 text-[#2583E9]" />
                          Danh sách từ khóa SEO (Mỗi từ khóa 1 dòng)
                        </label>
                        <span className="text-xs font-medium text-[#667085]">
                          Đã nhập: <strong className="text-[#2583E9] font-semibold">{keywordCount}</strong> từ khóa
                        </span>
                      </div>

                      {/* Quick Import Tools */}
                      <div className="flex flex-wrap items-center gap-2 p-2.5 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3]">
                        {topicClusters.length > 0 && (
                          <div className="flex items-center gap-1.5">
                            <FolderTree className="w-3.5 h-3.5 text-[#2583E9]" />
                            <select
                              onChange={(e) => {
                                if (e.target.value) {
                                  handleSelectCluster(Number(e.target.value));
                                  e.target.value = '';
                                }
                              }}
                              defaultValue=""
                              className="text-xs h-7 px-2 rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] font-medium"
                            >
                              <option value="">+ Chọn từ Cụm chủ đề ({topicClusters.length})</option>
                              {topicClusters.map((c) => (
                                <option key={c.id} value={c.id}>
                                  {c.topic} ({(c.keywords?.length ?? 0) + (c.pillar_keyword ? 1 : 0)} từ khóa)
                                </option>
                              ))}
                            </select>
                          </div>
                        )}

                        <button
                          type="button"
                          onClick={handleInsertSampleKeywords}
                          className="inline-flex items-center gap-1 text-xs h-7 px-2.5 rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] font-medium hover:bg-[#EAF3FF] hover:text-[#2583E9] hover:border-[#2583E9]/30 transition-colors cursor-pointer"
                        >
                          <Sparkles className="w-3 h-3 text-[#E9A23B]" />
                          <span>Tải 10 từ khóa mẫu</span>
                        </button>
                      </div>

                      <Textarea
                        rows={7}
                        placeholder="nhổ răng khôn không đau&#10;chi phí niềng răng trong suốt&#10;trồng răng implant giá bao nhiêu..."
                        value={keywordsText}
                        onChange={(e) => setKeywordsText(e.target.value)}
                        className="font-mono text-xs leading-relaxed resize-none rounded-[9px]"
                      />
                    </div>

                    {/* Quality & Tone Options */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                      <div className="space-y-1.5">
                        <label className="text-xs font-semibold text-[#172B4D]">Giọng văn bài viết (Tone of Voice)</label>
                        <select
                          value={tone}
                          onChange={(e) => setTone(e.target.value as any)}
                          className="w-full h-9 px-3 text-xs rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] focus:outline-none focus:border-[#2583E9]"
                        >
                          <option value="professional">Chuyên nghiệp &amp; Khách quan (Chuẩn SEO)</option>
                          <option value="conversational">Thân thiện, Gần gũi (Blog/Review)</option>
                          <option value="authoritative">Chuyên gia Y khoa / Kỹ thuật cao</option>
                          <option value="persuasive">Thuyết phục, Kêu gọi hành động (Bán hàng)</option>
                        </select>
                      </div>

                      <div className="space-y-1.5">
                        <div className="flex items-center justify-between">
                          <label className="text-xs font-semibold text-[#172B4D]">
                            Cấu hình độ dài bài viết &amp; Token
                          </label>
                          <span className="text-[10px] font-semibold text-[#2583E9] bg-[#EAF3FF] px-2 py-0.5 rounded-full">
                            {lengthTierOption === 'auto' ? 'Tiết kiệm 40% Token' : 'Độ dài tùy chọn'}
                          </span>
                        </div>
                        <select
                          value={lengthTierOption}
                          onChange={(e) => setLengthTierOption(e.target.value as any)}
                          className="w-full h-9 px-3 text-xs rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] font-medium focus:outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/15"
                        >
                          <option value="auto">🎯 Mặc định (Khuyên dùng): Tối ưu SEO &amp; Tiết kiệm chi phí nhất (AI tự tính ~1.200 - 1.600 từ, tiết kiệm 40% Token)</option>
                          <option value="short">📄 Ngắn gọn - Súc tích (800 - 1.200 từ)</option>
                          <option value="standard">📑 Tiêu chuẩn SEO (1.200 - 1.800 từ)</option>
                          <option value="comprehensive">📚 Chuyên sâu E-E-A-T (1.800 - 2.500 từ)</option>
                          <option value="pillar">🏛️ Pillar Page Trụ cột (2.500 - 3.500+ từ)</option>
                          <option value="custom">⚙️ Tùy chỉnh số từ tối đa</option>
                        </select>

                        {lengthTierOption === 'custom' && (
                          <div className="pt-1.5 flex items-center gap-2">
                            <span className="text-xs text-[#667085] font-medium whitespace-nowrap">Nhập số từ tối đa:</span>
                            <Input
                              type="number"
                              min={300}
                              max={10000}
                              value={customWordCount}
                              onChange={(e) => setCustomWordCount(Number(e.target.value))}
                              placeholder="VD: 1600"
                              className="h-8 text-xs rounded-[9px] w-32"
                            />
                            <span className="text-xs text-[#98A2B3]">từ</span>
                          </div>
                        )}
                      </div>
                    </div>

                    {/* Quick Selectors: Chế độ viết AI & Chế độ ảnh (0đ Stock / Hybrid / AI) */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-[#E8EDF3]">
                      <div className="space-y-1.5">
                        <label className="text-xs font-semibold text-[#172B4D]">
                          Chế độ viết AI (Model Routing)
                        </label>
                        <select
                          value={qualityTier}
                          onChange={(e) => setQualityTier(e.target.value as 'standard' | 'premium')}
                          className="w-full h-9 px-3 text-xs rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] focus:outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/15"
                        >
                          <option value="standard">Tiêu chuẩn — GPT-4.1 mini (~150đ/bài)</option>
                          <option value="premium">Chuyên sâu Pillar — GPT-4.1 (~700đ/bài)</option>
                        </select>
                      </div>
                      <div className="space-y-1.5">
                        <label className="text-xs font-semibold text-[#172B4D]">
                          Chế độ ảnh minh họa
                        </label>
                        <select
                          value={imageMode}
                          onChange={(e) => setImageMode(e.target.value as 'stock' | 'hybrid' | 'ai')}
                          className="w-full h-9 px-3 text-xs rounded-[9px] border border-[#E8EDF3] bg-white text-[#172B4D] focus:outline-none focus:border-[#2583E9] focus:ring-2 focus:ring-[#2583E9]/15"
                        >
                          <option value="stock">Ảnh Stock miễn phí (0đ — Pexels/Unsplash/Wikimedia)</option>
                          <option value="hybrid">Kết hợp Hybrid (Ưu tiên Stock, thiếu mới tạo AI)</option>
                          <option value="ai">AI Tạo ảnh 100% (Gemini Image / OpenAI)</option>
                        </select>
                      </div>
                    </div>

                    {/* Bật sẵn Dệt liên kết nội bộ chuẩn SEO Silo & Tạo ảnh WebP */}
                    <div className="space-y-2.5 pt-2 border-t border-[#E8EDF3]">
                      <div className="flex flex-col gap-2 text-xs text-[#172B4D]">
                        <label className="flex items-center gap-2.5 cursor-pointer select-none rounded-[10px] border border-[#2583E9]/20 bg-[#EAF3FF]/60 p-2.5 hover:bg-[#EAF3FF] transition-colors">
                          <input
                            type="checkbox"
                            checked={autoInternalLinks}
                            onChange={(e) => setAutoInternalLinks(e.target.checked)}
                            className="h-4 w-4 rounded border-[#E8EDF3] text-[#2583E9] focus:ring-[#2583E9]"
                          />
                          <span className="font-semibold text-[#172B4D]">
                            🔗 Tự động dệt liên kết nội bộ chuẩn SEO Silo (Internal Link Weaver giữa bài Pillar và Cluster)
                          </span>
                        </label>

                        <label className="flex items-center gap-2.5 cursor-pointer select-none rounded-[10px] border border-[#E8EDF3] bg-white p-2.5 hover:bg-[#F8FAFC] transition-colors">
                          <input
                            type="checkbox"
                            checked={includeImages}
                            onChange={(e) => setIncludeImages(e.target.checked)}
                            className="h-4 w-4 rounded border-[#E8EDF3] text-[#2583E9] focus:ring-[#2583E9]"
                          />
                          <span className="font-medium text-[#172B4D]">
                            🖼️ Tự động tạo và chèn hình ảnh WebP chuẩn SEO (Thẻ ALT, Caption &amp; tỉ lệ 16:9)
                          </span>
                        </label>
                      </div>
                    </div>

                    {/* Tùy chọn xuất bản linh hoạt (3 Chế độ) */}
                    <div className="space-y-2 pt-2 border-t border-[#E8EDF3]">
                      <label className="text-xs font-semibold text-[#172B4D] flex items-center gap-1.5">
                        <Send className="w-3.5 h-3.5 text-[#2583E9]" />
                        Chế độ xuất bản bài viết sang WordPress
                      </label>
                      <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <button
                          type="button"
                          onClick={() => setPublishMode('publish')}
                          className={cn(
                            'flex flex-col items-start p-3 rounded-[10px] border text-left transition-all cursor-pointer',
                            publishMode === 'publish'
                              ? 'border-[#16A36A] bg-[#ECFDF5] text-[#172B4D] ring-1 ring-[#16A36A]/30'
                              : 'border-[#E8EDF3] bg-white text-[#172B4D] hover:border-[#2583E9]/40'
                          )}
                        >
                          <span className="text-xs font-semibold flex items-center gap-1">🚀 Đăng ngay</span>
                          <span className="text-[11px] text-[#667085] mt-0.5">Xuất bản lên WordPress ngay khi viết xong</span>
                        </button>

                        <button
                          type="button"
                          onClick={() => setPublishMode('scheduled')}
                          className={cn(
                            'flex flex-col items-start p-3 rounded-[10px] border text-left transition-all cursor-pointer',
                            publishMode === 'scheduled'
                              ? 'border-[#2583E9] bg-[#EAF3FF] text-[#172B4D] ring-1 ring-[#2583E9]/30'
                              : 'border-[#E8EDF3] bg-white text-[#172B4D] hover:border-[#2583E9]/40'
                          )}
                        >
                          <span className="text-xs font-semibold flex items-center gap-1">⏰ Tự động lên lịch</span>
                          <span className="text-[11px] text-[#667085] mt-0.5">Giãn cách 2 bài/ngày khung 8h &amp; 14h</span>
                        </button>

                        <button
                          type="button"
                          onClick={() => setPublishMode('draft')}
                          className={cn(
                            'flex flex-col items-start p-3 rounded-[10px] border text-left transition-all cursor-pointer',
                            publishMode === 'draft'
                              ? 'border-[#3895E8] bg-[#EAF3FF]/60 text-[#172B4D] ring-1 ring-[#3895E8]/30'
                              : 'border-[#E8EDF3] bg-white text-[#172B4D] hover:border-[#2583E9]/40'
                          )}
                        >
                          <span className="text-xs font-semibold flex items-center gap-1">💾 Lưu bản nháp</span>
                          <span className="text-[11px] text-[#667085] mt-0.5">Rà soát thủ công trước khi xuất bản</span>
                        </button>
                      </div>
                    </div>

                    <div className="pt-3">
                      <Button
                        type="submit"
                        disabled={isSubmitting || keywordCount === 0}
                        className="w-full h-10 gap-2 bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs font-semibold"
                      >
                        {isSubmitting && <Loader2 className="w-4 h-4 animate-spin" />}
                        {isSubmitting ? 'Đang khởi tạo lô bài...' : `Bắt đầu Sản Xuất Hàng Loạt (${keywordCount} Bài)`}
                      </Button>
                    </div>
                  </form>
                </CardContent>
              </Card>
            </div>

            {/* Right Column: Pricing & Credit Preview */}
            <div className="space-y-4">
              <Card className="border border-[#E8EDF3] rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-white">
                <CardHeader>
                  <CardTitle className="text-sm font-semibold text-[#172B4D] flex items-center gap-1.5">
                    <Coins className="w-4 h-4 text-[#E9A23B]" />
                    Dự Toán Chi Phí Credit
                  </CardTitle>
                </CardHeader>
                <CardContent className="space-y-3.5 text-xs">
                  <div className="flex justify-between items-center py-1 border-b border-[#E8EDF3]">
                    <span className="text-[#667085]">Số lượng từ khóa:</span>
                    <span className="font-semibold text-[#172B4D]">{keywordCount} bài</span>
                  </div>

                  <div className="flex justify-between items-center py-1 border-b border-[#E8EDF3]">
                    <span className="text-[#667085]">Đơn giá mỗi bài:</span>
                    <span className="font-semibold text-[#172B4D] font-mono">{unitCost} credits</span>
                  </div>

                  {isTierEligible && (
                    <div className="p-2.5 rounded-[10px] bg-[#ECFDF5] border border-[#16A36A]/20 text-[#16A36A] text-[11px] flex items-center gap-1.5">
                      <CheckCircle2 className="w-3.5 h-3.5 text-[#16A36A] shrink-0" />
                      <span>Áp dụng chiết khấu lô lớn (Giảm 10% cho đợt từ 10 bài)</span>
                    </div>
                  )}

                  <div className="flex justify-between items-center pt-2">
                    <span className="font-semibold text-[#172B4D]">Tổng credit tạm giữ:</span>
                    <span className="text-lg font-bold text-[#2583E9] font-mono">
                      {estimatedCredits.toLocaleString()} <span className="text-xs font-normal text-[#667085]">credits</span>
                    </span>
                  </div>

                  <div className="p-3 rounded-[10px] bg-[#F8FAFC] border border-[#E8EDF3] text-[11px] text-[#667085] space-y-1">
                    <div className="flex items-center gap-1 text-[#172B4D] font-semibold">
                      <Info className="w-3 h-3 text-[#2583E9]" />
                      Cơ chế hoàn tiền tự động:
                    </div>
                    <p>Nếu có bất kỳ bài viết nào bị lỗi trong pipeline, hệ thống sẽ tự động hoàn trả 100% credit cho bài viết đó.</p>
                  </div>
                </CardContent>
              </Card>
            </div>
          </div>
        </TabsContent>

        {/* TAB 4: TIẾN ĐỘ REALTIME (MONITOR) */}
        <TabsContent value="monitor" className="mt-5 space-y-6">
          {activeBatch ? (
            <BulkProgressMonitor
              batch={activeBatch}
              onCancel={handleCancelBatch}
              isCancelling={isCancelling}
            />
          ) : (
            <div className="p-12 text-center rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
              <Clock className="w-8 h-8 text-[#98A2B3] mx-auto mb-2" />
              <p className="text-sm font-semibold text-[#172B4D]">Chưa có đợt sản xuất nào đang chạy</p>
              <p className="text-xs text-[#667085] mt-1 max-w-sm mx-auto">
                Chọn tab Lịch Sản Xuất hoặc Sản Xuất Nhanh để khởi động tiến trình tạo bài viết tự động.
              </p>
            </div>
          )}
        </TabsContent>

        {/* TAB 5: LỊCH SỬ LÔ BÀI VIẾT (HISTORY) */}
        <TabsContent value="history" className="mt-5 space-y-6">
          <Card className="border border-[#E8EDF3] rounded-[14px] shadow-[0_1px_2px_rgba(16,24,40,0.03)] bg-white">
            <CardHeader>
              <CardTitle className="text-base font-semibold text-[#172B4D]">Lịch Sử Các Đợt Sản Xuất</CardTitle>
              <CardDescription className="text-xs text-[#667085]">Xem lại các lô bài viết đã tạo và chi phí credit.</CardDescription>
            </CardHeader>
            <CardContent>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs border-collapse">
                  <thead>
                    <tr className="border-b border-[#E8EDF3] bg-[#F8FAFC] text-[#98A2B3] font-semibold">
                      <th className="p-3">Tên lô bài</th>
                      <th className="p-3">Số lượng</th>
                      <th className="p-3">Trạng thái</th>
                      <th className="p-3">Tiến độ</th>
                      <th className="p-3">Credit tiêu hao</th>
                      <th className="p-3">Ngày tạo</th>
                      <th className="p-3 text-right">Thao tác</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#E8EDF3]">
                    {pastBatches.length === 0 ? (
                      <tr>
                        <td colSpan={7} className="p-8 text-center text-[#667085] text-xs">
                          Chưa có đợt sản xuất bài viết nào được ghi nhận.
                        </td>
                      </tr>
                    ) : (
                      pastBatches.map((batch) => (
                        <tr key={batch.id} className="hover:bg-[#F8FAFC] transition-colors">
                          <td className="p-3 font-medium text-[#172B4D] whitespace-nowrap">
                            {batch.name}
                          </td>
                          <td className="p-3 text-xs text-[#667085] whitespace-nowrap">
                            {batch.total_items} bài
                          </td>
                          <td className="p-3 whitespace-nowrap">
                            {batch.status === 'completed' && (
                              <Badge className="rounded-full bg-[#ECFDF5] text-[#16A36A] hover:bg-[#ECFDF5] text-[11px] py-0.5">Hoàn thành</Badge>
                            )}
                            {batch.status === 'processing' && (
                              <Badge className="rounded-full bg-[#EAF3FF] text-[#2583E9] hover:bg-[#EAF3FF] text-[11px] py-0.5 animate-pulse">Đang xử lý</Badge>
                            )}
                            {batch.status === 'partially_failed' && (
                              <Badge className="rounded-full bg-[#FEF6E7] text-[#E9A23B] hover:bg-[#FEF6E7] text-[11px] py-0.5">Một phần lỗi</Badge>
                            )}
                            {batch.status === 'cancelled' && (
                              <Badge variant="outline" className="rounded-full border-[#E8EDF3] text-[#667085] text-[11px] py-0.5">Đã hủy</Badge>
                            )}
                            {batch.status === 'pending' && (
                              <Badge variant="secondary" className="rounded-full bg-[#F8FAFC] text-[#667085] text-[11px] py-0.5">Chờ xử lý</Badge>
                            )}
                          </td>
                          <td className="p-3 whitespace-nowrap">
                            <div className="flex items-center gap-2">
                              <span className="text-xs font-semibold text-[#172B4D]">{batch.progress_percent || 0}%</span>
                              <div className="w-16 h-1.5 bg-[#F8FAFC] border border-[#E8EDF3] rounded-full overflow-hidden">
                                <div
                                  className="h-full bg-[#2583E9] rounded-full"
                                  style={{ width: `${batch.progress_percent || 0}%` }}
                                />
                              </div>
                            </div>
                          </td>
                          <td className="p-3 text-xs text-[#667085] whitespace-nowrap">
                            {batch.credits_settled} credit
                          </td>
                          <td className="p-3 text-xs text-[#98A2B3] whitespace-nowrap">
                            {batch.created_at ? new Date(batch.created_at).toLocaleDateString('vi-VN') : '—'}
                          </td>
                          <td className="p-3 text-right whitespace-nowrap">
                            <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => {
                                setActiveBatch(batch);
                                setActiveTab('monitor');
                              }}
                              className="text-xs text-[#2583E9] hover:text-[#1474D4] hover:bg-[#EAF3FF] rounded-[9px] h-8 px-2.5"
                            >
                              Chi tiết tiến độ
                            </Button>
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
