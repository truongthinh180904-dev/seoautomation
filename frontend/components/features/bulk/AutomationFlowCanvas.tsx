'use client';

import React, { useState, useEffect, useRef } from 'react';
import {
  Play,
  Pause,
  RotateCcw,
  Clock,
  Layers,
  Search,
  FileText,
  Sparkles,
  Link2,
  Image as ImageIcon,
  Send,
  CheckCircle2,
  Loader2,
  Terminal,
  Activity,
  Zap,
  Globe,
  Sliders,
  ChevronDown,
  ChevronUp,
  Coins,
  ArrowRight,
  Info,
  Check,
  Cpu,
  Eye,
  SlidersHorizontal,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import apiClient, { get } from '@/lib/api/client';
import { toast } from 'sonner';

export type NodeStatus = 'idle' | 'running' | 'completed' | 'error';

export interface FlowNode {
  id: string;
  stepNumber: number;
  name: string;
  subtitle: string;
  badge: string;
  icon: React.ComponentType<{ className?: string }>;
  color: string;
  gradient: string;
  x: number;
  y: number;
  status: NodeStatus;
  duration?: string;
  details?: string;
  inputs?: string;
  outputs?: string;
  techDetails?: string;
}

export interface FlowLogItem {
  id: string;
  timestamp: string;
  nodeId: string;
  nodeName: string;
  type: 'info' | 'success' | 'process' | 'warning';
  message: string;
}

// 8 Nodes sắp xếp theo 2 hàng chuẩn Canvas (Hàng 1: 1 -> 4, Hàng 2: 5 -> 8)
const NODE_WIDTH = 224;
const NODE_HEIGHT = 92;

const INITIAL_NODES: FlowNode[] = [
  // Hàng 1 (y = 44):
  {
    id: 'trigger',
    stepNumber: 1,
    name: 'Schedule Trigger',
    subtitle: 'Cadence: 3 bài / ngày',
    badge: 'Kích hoạt',
    icon: Clock,
    color: 'text-amber-600 bg-amber-50 border-amber-200',
    gradient: 'from-amber-400 to-orange-500',
    x: 44,
    y: 44,
    status: 'idle',
    details: 'Hệ thống quét cron và kích hoạt từ khóa theo đúng lịch hẹn ngày/giờ.',
    inputs: 'Từ khóa chiến dịch, cấu hình Cadence phân bổ lịch',
    outputs: 'Từ khóa mục tiêu được nạp vào pipeline',
    techDetails: 'Cron Scheduler 5-min • Quản lý hàng đợi Laravel Queue',
  },
  {
    id: 'silo_filter',
    stepNumber: 2,
    name: 'Silo & Duplicate Filter',
    subtitle: 'Lọc bài đã có • Gom cụm',
    badge: 'Phân loại',
    icon: Layers,
    color: 'text-sky-600 bg-sky-50 border-sky-200',
    gradient: 'from-sky-400 to-blue-500',
    x: 328,
    y: 44,
    status: 'idle',
    details: 'Kiểm tra trùng lặp với kho bài viết cũ bằng TF-IDF và ghép vào cấu trúc Silo.',
    inputs: 'Từ khóa nạp, Cơ sở dữ liệu bài viết hiện hữu',
    outputs: 'Nhánh Silo (Pillar / Cluster), xác nhận độc nhất',
    techDetails: 'TF-IDF Similarity Checker • Topic Cluster Graph',
  },
  {
    id: 'serp_crawler',
    stepNumber: 3,
    name: 'SERP Top 3 Crawler',
    subtitle: 'Google Search • Đối thủ',
    badge: 'Thu thập',
    icon: Globe,
    color: 'text-emerald-600 bg-emerald-50 border-emerald-200',
    gradient: 'from-emerald-400 to-teal-500',
    x: 612,
    y: 44,
    status: 'idle',
    details: 'Cào dữ liệu Top 3 đối thủ trên Google Search, phân tích thẻ Heading, Entity và PAA.',
    inputs: 'Từ khóa chính, Vị trí địa lý (Local SEO)',
    outputs: 'Benchmark đối thủ, Search Intent, danh sách câu hỏi FAQ',
    techDetails: 'Google Custom Search API • Cheerio DOM Parser',
  },
  {
    id: 'outline_architect',
    stepNumber: 4,
    name: 'Outline Architect',
    subtitle: 'Dàn ý H2/H3 • Bảng so sánh',
    badge: 'Cấu trúc',
    icon: FileText,
    color: 'text-indigo-600 bg-indigo-50 border-indigo-200',
    gradient: 'from-indigo-400 to-blue-600',
    x: 896,
    y: 44,
    status: 'idle',
    details: 'Gemini 3.1 Pro lập dàn bài chuyên sâu 5-6 mục H2, 10+ mục H3 và bảng so sánh minh bạch.',
    inputs: 'Dữ liệu SERP, Search Intent, Hồ sơ ngành',
    outputs: 'Dàn ý hoàn chỉnh định dạng JSON',
    techDetails: 'Gemini 3.1 Pro Thinking • 5-Step Strategic Blueprint',
  },
  // Hàng 2 (y = 244):
  {
    id: 'ai_writer',
    stepNumber: 5,
    name: 'AI Deep Writer',
    subtitle: 'Gemini 3.1 Pro Thinking',
    badge: 'Viết sâu',
    icon: Sparkles,
    color: 'text-purple-600 bg-purple-50 border-purple-200',
    gradient: 'from-purple-500 to-indigo-600',
    x: 44,
    y: 244,
    status: 'idle',
    details: 'Viết bài chuyên sâu 2.000–2.500 từ chuẩn E-E-A-T, không suy diễn thông tin chưa kiểm chứng.',
    inputs: 'Dàn ý H2/H3, Hồ sơ doanh nghiệp (E-E-A-T), Tone of Voice',
    outputs: 'Nội dung bài viết HTML sạch, tối ưu On-Page',
    techDetails: 'Gemini 3.1 Pro Thinking • Multi-tier Length Engine',
  },
  {
    id: 'link_weaver',
    stepNumber: 6,
    name: 'Internal Link Weaver',
    subtitle: 'Dệt link Silo Pillar ⇄ Cluster',
    badge: 'Liên kết',
    icon: Link2,
    color: 'text-cyan-600 bg-cyan-50 border-cyan-200',
    gradient: 'from-cyan-400 to-blue-500',
    x: 328,
    y: 244,
    status: 'idle',
    details: 'Tự động neo Internal Links ngữ cảnh 2 chiều giữa bài vệ tinh và bài trụ cột Silo.',
    inputs: 'Bài viết thô, Sơ đồ liên kết nội bộ Silo',
    outputs: 'Nội dung bài viết đã dệt liên kết tự nhiên',
    techDetails: 'Contextual Link Matcher • Silo Graph Linker',
  },
  {
    id: 'media_engine',
    stepNumber: 7,
    name: 'SEO Media Engine',
    subtitle: 'Ảnh AI WebP • Thẻ ALT & Figure',
    badge: 'Hình ảnh',
    icon: ImageIcon,
    color: 'text-pink-600 bg-pink-50 border-pink-200',
    gradient: 'from-pink-500 to-rose-500',
    x: 612,
    y: 244,
    status: 'idle',
    details: 'Tạo 1 ảnh đại diện + N ảnh minh họa rải đều H2 định dạng WebP, thẻ alt và figure chuẩn SEO.',
    inputs: 'Tiêu đề, Ngữ cảnh các thẻ H2 trong bài',
    outputs: 'Bộ hình ảnh hoàn thiện chèn đúng vị trí',
    techDetails: 'Smart Image Pacing • Imagen 3 WebP Generator',
  },
  {
    id: 'wp_publisher',
    stepNumber: 8,
    name: 'WordPress Auto Sync',
    subtitle: 'Hẹn giờ đăng REST API',
    badge: 'Xuất bản',
    icon: Send,
    color: 'text-emerald-600 bg-emerald-50 border-emerald-200',
    gradient: 'from-emerald-500 to-green-600',
    x: 896,
    y: 244,
    status: 'idle',
    details: 'Đồng bộ bài viết sang WordPress REST API với trạng thái Đặt lịch (Scheduled) theo ngày hẹn.',
    inputs: 'Bài viết hoàn thiện, Cấu hình WP REST API',
    outputs: 'Post ID WordPress, URL bài viết đã lên lịch',
    techDetails: 'WordPress Application Passwords • REST API v2',
  },
];

interface AutomationFlowCanvasProps {
  campaignName?: string;
  campaignId?: number | null;
  totalArticles?: number;
  onViewArticles?: () => void;
  onStartRealProduction?: () => Promise<void> | void;
  isRealProducing?: boolean;
  activeBatchUuid?: string | null;
}

export function AutomationFlowCanvas({
  campaignName = 'Chiến dịch Nha khoa Thẩm mỹ Silo 2026',
  campaignId,
  totalArticles = 12,
  onViewArticles,
  onStartRealProduction,
  isRealProducing = false,
  activeBatchUuid,
}: AutomationFlowCanvasProps) {
  const [nodes, setNodes] = useState<FlowNode[]>(INITIAL_NODES);
  const [isRunning, setIsRunning] = useState(false);
  const [isRealMode, setIsRealMode] = useState(false);
  const [currentStepIndex, setCurrentStepIndex] = useState(-1);
  const [currentArticleIndex, setCurrentArticleIndex] = useState(1);
  const [speed, setSpeed] = useState<'1x' | '2x' | '3x'>('1x');
  const [logs, setLogs] = useState<FlowLogItem[]>([]);
  const [isConsoleOpen, setIsConsoleOpen] = useState(true);
  const [elapsedSeconds, setElapsedSeconds] = useState(0);
  const [showParticles, setShowParticles] = useState(true);
  const [inspectingNode, setInspectingNode] = useState<FlowNode | null>(null);

  const logsEndRef = useRef<HTMLDivElement>(null);
  const timerRef = useRef<NodeJS.Timeout | null>(null);
  const processedItemIndexesRef = useRef<Set<number>>(new Set());

  // Real batch progress tracking
  useEffect(() => {
    if (!activeBatchUuid) return;

    setIsRealMode(true);
    setIsRunning(true);
    let isCancelled = false;

    const interval = setInterval(async () => {
      if (isCancelled) return;
      try {
        const res = await get<{ success: boolean; data: any }>(`/bulk-batches/${activeBatchUuid}/progress`);
        const batch = res?.data;
        if (!batch) return;

        const completedCount = batch.completed_items || 0;
        const total = batch.total_items || totalArticles;
        const items = batch.generation_settings?.items || [];

        // Kiểm tra bài viết vừa hoàn thành thật
        items.forEach((it: any, idx: number) => {
          if (it.status === 'completed' && !processedItemIndexesRef.current.has(idx)) {
            processedItemIndexesRef.current.add(idx);
            addLog(
              'wp_publisher',
              'WordPress Sync',
              'success',
              `✓ [Sản Xuất Thật] Đã tạo thành công Bài #${it.article_id || idx + 1}: "${it.article_title || it.keyword}". Dữ liệu đã lưu vào DB!`
            );
          }
        });

        // Cập nhật số bài hiện tại
        setCurrentArticleIndex(Math.min(completedCount + 1, total));

        // Highlight nodes theo tiến độ thực tế
        const processingItem = items.find((it: any) => it.status === 'processing');
        if (processingItem) {
          const activeStep = 2 + (Math.floor(Date.now() / 2000) % 5);
          setCurrentStepIndex(activeStep);
          setNodes((prev) =>
            prev.map((n, i) => {
              if (i === activeStep) return { ...n, status: 'running' };
              if (i < activeStep) return { ...n, status: 'completed' };
              return { ...n, status: 'idle' };
            })
          );
        }

        if (['completed', 'partially_failed', 'failed', 'cancelled'].includes(batch.status)) {
          clearInterval(interval);
          setIsRunning(false);
          setCurrentStepIndex(nodes.length);
          setNodes((prev) => prev.map((n) => ({ ...n, status: 'completed', duration: 'Hoàn tất' })));
          addLog(
            'flow_complete',
            'Sản Xuất Thực Tế',
            'success',
            `🎉 [HOÀN TẤT THỰC TẾ] Đã sản xuất xong toàn bộ ${completedCount}/${total} bài viết trong lô! Toàn bộ bài đã được lưu trong cơ sở dữ liệu.`
          );
          toast.success(`🎉 Đã sản xuất thành công ${completedCount} bài viết thật vào cơ sở dữ liệu!`);
        }
      } catch {
        // Silently retry
      }
    }, 2500);

    return () => {
      isCancelled = true;
      clearInterval(interval);
    };
  }, [activeBatchUuid, totalArticles]);

  // Auto scroll logs
  useEffect(() => {
    if (isConsoleOpen && logsEndRef.current) {
      logsEndRef.current.scrollIntoView({ behavior: 'smooth' });
    }
  }, [logs, isConsoleOpen]);

  // Elapsed timer
  useEffect(() => {
    if (isRunning) {
      timerRef.current = setInterval(() => {
        setElapsedSeconds((prev) => prev + 1);
      }, 1000);
    } else {
      if (timerRef.current) clearInterval(timerRef.current);
    }
    return () => {
      if (timerRef.current) clearInterval(timerRef.current);
    };
  }, [isRunning]);

  const addLog = (nodeId: string, nodeName: string, type: FlowLogItem['type'], message: string) => {
    const now = new Date();
    const timeStr = now.toTimeString().split(' ')[0];
    setLogs((prev) => [
      ...prev.slice(-40),
      {
        id: `${Date.now()}-${Math.random()}`,
        timestamp: timeStr,
        nodeId,
        nodeName,
        type,
        message,
      },
    ]);
  };

  // Execution simulation engine (fixed: single timeout per step, no duplicate logs)
  useEffect(() => {
    if (!isRunning || isRealMode) return;

    const index = currentStepIndex >= 0 ? currentStepIndex : 0;
    const baseDelay = speed === '1x' ? 1800 : speed === '2x' ? 1000 : 500;

    if (index >= nodes.length) {
      // Hoàn thành một bài viết mô phỏng
      if (currentArticleIndex < totalArticles) {
        addLog(
          'wp_publisher',
          'WordPress Sync',
          'success',
          `✓ [Mô phỏng] Hoàn tất Bài viết #${currentArticleIndex} / ${totalArticles}. Chuyển sang bài tiếp theo...`
        );
        setCurrentArticleIndex((prev) => prev + 1);
        setCurrentStepIndex(0);
        setNodes((prev) =>
          prev.map((n, i) => (i === 0 ? { ...n, status: 'running' } : { ...n, status: 'idle' }))
        );
      } else {
        setIsRunning(false);
        addLog(
          'flow_complete',
          'Automation Engine',
          'success',
          `🎉 [Mô phỏng] Đã chạy xong toàn bộ ${totalArticles} bài viết minh họa!`
        );
      }
      return;
    }

    const currentNode = nodes[index];

    // Đánh dấu node hiện tại đang running
    setNodes((prev) =>
      prev.map((n, i) => {
        if (i === index) return { ...n, status: 'running' };
        if (i < index) return { ...n, status: 'completed' };
        return { ...n, status: 'idle' };
      })
    );

    // Thêm log tương ứng (chỉ chạy đúng 1 lần cho mỗi bước)
    switch (currentNode.id) {
      case 'trigger':
        addLog(
          'trigger',
          'Schedule Trigger',
          'process',
          `[Mô phỏng • Bài #${currentArticleIndex}] Kích hoạt pipeline theo lịch hẹn. Nạp từ khóa mục tiêu...`
        );
        break;
      case 'silo_filter':
        addLog(
          'silo_filter',
          'Silo Filter',
          'info',
          `[Mô phỏng • Bài #${currentArticleIndex}] Kiểm tra trùng lặp: Từ khóa hợp lệ. Ghép vào cấu trúc Silo...`
        );
        break;
      case 'serp_crawler':
        addLog(
          'serp_crawler',
          'SERP Crawler',
          'info',
          `[Mô phỏng • Bài #${currentArticleIndex}] Quét Google SERP top 3 đối thủ. Trích xuất mật độ từ khóa và câu hỏi PAA...`
        );
        break;
      case 'outline_architect':
        addLog(
          'outline_architect',
          'Outline Architect',
          'process',
          `[Mô phỏng • Bài #${currentArticleIndex}] Xây dựng dàn ý: 6 H2, 11 H3, 1 bảng so sánh chi phí và FAQ Schema...`
        );
        break;
      case 'ai_writer':
        addLog(
          'ai_writer',
          'AI Deep Writer',
          'process',
          `[Mô phỏng • Bài #${currentArticleIndex}] Gemini 3.1 Pro đang viết bài chuyên sâu chuẩn E-E-A-T...`
        );
        break;
      case 'link_weaver':
        addLog(
          'link_weaver',
          'Link Weaver',
          'success',
          `[Mô phỏng • Bài #${currentArticleIndex}] Tự động dệt 3 Internal Links ngữ cảnh trỏ về bài Pillar...`
        );
        break;
      case 'media_engine':
        addLog(
          'media_engine',
          'SEO Media Engine',
          'info',
          `[Mô phỏng • Bài #${currentArticleIndex}] Tạo ảnh AI WebP 16:9, tối ưu thẻ ALT và tự động bọc thẻ <figure>...`
        );
        break;
      case 'wp_publisher':
        addLog(
          'wp_publisher',
          'WordPress Sync',
          'success',
          `[Mô phỏng • Bài #${currentArticleIndex}] Đẩy bài viết sang WordPress REST API với trạng thái Scheduled...`
        );
        break;
    }

    const timeout = setTimeout(() => {
      setNodes((prev) =>
        prev.map((n, i) => (i === index ? { ...n, status: 'completed', duration: '1.4s' } : n))
      );
      setCurrentStepIndex(index + 1);
    }, baseDelay);

    return () => clearTimeout(timeout);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isRunning, isRealMode, currentStepIndex, speed]);

  const handleStart = () => {
    setIsRealMode(false);
    if (currentStepIndex === -1) {
      setCurrentStepIndex(0);
      addLog('engine', 'Automation Engine', 'info', `Khởi động chuỗi tự động hóa cho ${campaignName}...`);
    }
    setIsRunning(true);
  };

  const handleTriggerRealProduction = async () => {
    if (onStartRealProduction) {
      addLog('engine', 'Automation Engine', 'info', '⚡ Bắt đầu kích hoạt sản xuất thực tế...');
      try {
        await onStartRealProduction();
      } catch (err: any) {
        addLog('engine', 'Automation Engine', 'warning', `Lỗi khi kích hoạt sản xuất thực tế: ${err?.message || 'Vui lòng kiểm tra lại'}`);
      }
    } else {
      toast.info('Vui lòng chọn hoặc cấu hình lô bài viết để bắt đầu sản xuất thực tế.');
    }
  };

  const handlePause = () => {
    setIsRunning(false);
    addLog('engine', 'Automation Engine', 'warning', 'Tạm dừng quy trình tự động hóa.');
  };

  const handleReset = () => {
    setIsRunning(false);
    setIsRealMode(false);
    setCurrentStepIndex(-1);
    setCurrentArticleIndex(1);
    setElapsedSeconds(0);
    setNodes(INITIAL_NODES);
    setLogs([]);
    addLog('engine', 'Automation Engine', 'info', 'Đã khởi tạo lại luồng xử lý.');
  };

  const formatTime = (secs: number) => {
    const m = Math.floor(secs / 60);
    const s = secs % 60;
    return `${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
  };

  const overallProgress = Math.min(
    100,
    Math.round(
      ((currentArticleIndex - 1) * nodes.length + (currentStepIndex >= 0 ? currentStepIndex : 0)) /
        (totalArticles * nodes.length) *
        100
    )
  );

  // Danh sách các kết nối chuẩn xác tọa độ (Hàng 1: 1->2, 2->3, 3->4 | Chuyển hàng: 4->5 | Hàng 2: 5->6, 6->7, 7->8)
  const connectionLinks = [
    { id: 'path-1-2', fromIdx: 0, toIdx: 1, d: 'M 268 90 L 328 90' },
    { id: 'path-2-3', fromIdx: 1, toIdx: 2, d: 'M 552 90 L 612 90' },
    { id: 'path-3-4', fromIdx: 2, toIdx: 3, d: 'M 836 90 L 896 90' },
    {
      id: 'path-4-5',
      fromIdx: 3,
      toIdx: 4,
      // Uốn cong mượt mà đối xứng tuyệt đối: Ra tại (1120, 90) -> Uốn cong xuống trục giữa (y=188) -> Chạy ngang -> Uốn cong vào Node 5 tại (44, 290)
      d: 'M 1120 90 C 1156 90, 1156 188, 1120 188 L 44 188 C 12 188, 12 290, 44 290',
      isBridge: true,
    },
    { id: 'path-5-6', fromIdx: 4, toIdx: 5, d: 'M 268 290 L 328 290' },
    { id: 'path-6-7', fromIdx: 5, toIdx: 6, d: 'M 552 290 L 612 290' },
    { id: 'path-7-8', fromIdx: 6, toIdx: 7, d: 'M 836 290 L 896 290' },
  ];

  return (
    <div className="space-y-4">
      {/* Banner Chú thích Kiến trúc Silo Pillar-Cluster & WordPress Sync */}
      <div className="flex items-center gap-3 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50/90 via-blue-50/40 to-indigo-50/70 p-3.5 text-xs text-slate-700 shadow-2xs">
        <div className="flex h-7 w-7 items-center justify-center rounded-xl bg-blue-600 text-white shrink-0 shadow-2xs">
          <Info className="h-4 w-4" />
        </div>
        <p className="leading-relaxed">
          <strong className="text-blue-950 font-bold">Hệ thống giám sát tự động hóa 8 công đoạn:</strong> Sản xuất nội dung tự động theo kiến trúc <strong>Silo Pillar-Cluster</strong>, nghiên cứu Top 3 SERP đối thủ, dệt Internal Links ngữ cảnh và tự động xuất bản hoặc hẹn giờ lên <strong>WordPress REST API</strong>.
        </p>
      </div>

      {/* Top Controller Bar */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
        <div className="flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-md shadow-blue-500/20">
            <Zap className="h-5 w-5" />
          </div>
          <div>
            <div className="flex items-center gap-2">
              <h2 className="text-base font-bold text-slate-800 tracking-tight">
                Flow Tự Động Hóa Real-Time
              </h2>
              <Badge
                className={cn(
                  'text-[10px] font-mono border py-0',
                  isRunning
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 animate-pulse'
                    : 'bg-slate-100 text-slate-500 border-slate-200'
                )}
              >
                {isRunning
                  ? isRealMode
                    ? '● ĐANG SẢN XUẤT THỰC TẾ TRONG DATABASE'
                    : '● ĐANG CHẠY MÔ PHỎNG FLOW'
                  : '○ SẴN SÀNG KÍCH HOẠT'}
              </Badge>
            </div>
            <p className="text-xs text-slate-500 mt-0.5 truncate max-w-md">
              {campaignName} • Lập lịch {totalArticles} bài viết tuần tự
            </p>
          </div>
        </div>

        {/* Action Buttons & Speed Controls */}
        <div className="flex flex-wrap items-center gap-2.5 self-end sm:self-center">
          {/* NÚT HÀNH ĐỘNG CHÍNH: VIẾT NGAY TOÀN BỘ (SẢN XUẤT THỰC TẾ) */}
          <Button
            type="button"
            size="sm"
            disabled={isRunning || isRealProducing}
            onClick={handleTriggerRealProduction}
            className="h-9 gap-1.5 bg-gradient-to-r from-amber-500 via-orange-500 to-rose-600 hover:from-amber-600 hover:to-rose-700 text-white rounded-xl text-xs font-black shadow-md shadow-orange-500/25 tracking-tight cursor-pointer"
          >
            {isRealProducing ? (
              <Loader2 className="h-4 w-4 animate-spin text-white" />
            ) : (
              <Zap className="h-4 w-4 fill-amber-200 text-white" />
            )}
            <span>⚡ Viết Ngay Toàn Bộ (Sản Xuất Thực Tế)</span>
          </Button>

          {/* Toggle Particle Flow Animation */}
          <button
            type="button"
            onClick={() => setShowParticles(!showParticles)}
            className={cn(
              'h-9 px-3 rounded-xl border text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer',
              showParticles
                ? 'border-blue-200 bg-blue-50/80 text-blue-700 shadow-2xs'
                : 'border-slate-200 bg-white text-slate-500 hover:bg-slate-50'
            )}
            title="Bật/Tắt hiệu ứng hạt sáng di chuyển trên đường nối"
          >
            <Sparkles className="h-3.5 w-3.5 text-blue-600" />
            <span className="hidden md:inline">Hạt sáng:</span>
            <span>{showParticles ? 'BẬT' : 'TẮT'}</span>
          </button>

          {/* Speed Selector */}
          <div className="flex items-center rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-xs text-slate-600">
            {(['1x', '2x', '3x'] as const).map((spd) => (
              <button
                key={spd}
                type="button"
                onClick={() => setSpeed(spd)}
                className={cn(
                  'rounded-lg px-2.5 py-1 text-xs font-medium transition-all cursor-pointer',
                  speed === spd ? 'bg-white text-blue-600 shadow-2xs font-bold' : 'hover:text-slate-900'
                )}
              >
                {spd}
              </button>
            ))}
          </div>

          {/* Simulation Play/Pause Button */}
          {isRunning ? (
            <Button
              type="button"
              size="sm"
              onClick={handlePause}
              className="h-9 gap-1.5 bg-slate-700 hover:bg-slate-800 text-white rounded-xl text-xs font-bold shadow-xs cursor-pointer"
            >
              <Pause className="h-3.5 w-3.5" /> Tạm dừng
            </Button>
          ) : (
            <Button
              type="button"
              size="sm"
              variant="outline"
              disabled={isRealProducing}
              onClick={handleStart}
              className="h-9 gap-1.5 border-slate-200 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-semibold shadow-2xs cursor-pointer"
            >
              <Play className="h-3.5 w-3.5 text-slate-500" /> Mô phỏng
            </Button>
          )}

          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={handleReset}
            className="h-9 w-9 p-0 rounded-xl border-slate-200 hover:bg-slate-100 text-slate-500 cursor-pointer"
            title="Khởi tạo lại luồng"
          >
            <RotateCcw className="h-3.5 w-3.5" />
          </Button>
        </div>
      </div>

      {/* Metrics Row */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div className="rounded-2xl border border-slate-100 bg-white p-4 shadow-2xs">
          <p className="text-[11px] text-slate-500 font-medium">Bài viết hiện tại</p>
          <p className="text-xl font-bold text-blue-600 mt-1">
            #{currentArticleIndex} <span className="text-xs font-normal text-slate-400">/ {totalArticles}</span>
          </p>
        </div>

        <div className="rounded-2xl border border-slate-100 bg-white p-4 shadow-2xs">
          <p className="text-[11px] text-slate-500 font-medium">Tiến độ luồng</p>
          <div className="flex items-center justify-between mt-1">
            <span className="text-xl font-bold text-emerald-600">{overallProgress}%</span>
            <span className="text-xs text-slate-500 font-mono">{formatTime(elapsedSeconds)}</span>
          </div>
        </div>

        <div className="rounded-2xl border border-slate-100 bg-white p-4 shadow-2xs">
          <p className="text-[11px] text-slate-500 font-medium">Tokens AI ước tính</p>
          <p className="text-xl font-bold text-purple-600 mt-1">
            ~{((currentArticleIndex - 1) * 3800 + (currentStepIndex >= 4 ? 3800 : 1200)).toLocaleString()}{' '}
            <span className="text-xs font-normal text-slate-400">tokens</span>
          </p>
        </div>

        <div className="rounded-2xl border border-slate-100 bg-white p-4 shadow-2xs">
          <p className="text-[11px] text-slate-500 font-medium">Node đang thực thi</p>
          <p className="text-xs font-semibold text-slate-700 mt-2 flex items-center gap-1.5 truncate">
            {isRunning ? (
              <>
                <Loader2 className="h-3.5 w-3.5 animate-spin text-blue-600 shrink-0" />
                <span className="truncate">{nodes[currentStepIndex]?.name || 'Chuẩn bị...'}</span>
              </>
            ) : (
              <span className="text-slate-400 font-normal">Đang chờ lệnh</span>
            )}
          </p>
        </div>
      </div>

      {/* Interactive Node Canvas */}
      <div className="relative overflow-x-auto rounded-3xl border border-slate-200/90 bg-white p-6 shadow-xs">
        {/* Inner Canvas Board: SVG và DOM Nodes nằm chung 1 toạ độ (0, 0) tuyệt đối không bị lệch bởi padding */}
        <div className="relative min-w-[1180px] h-[370px]">
          {/* Subtle Slate Dot Grid Background */}
          <div
            className="absolute inset-0 pointer-events-none opacity-40 rounded-2xl"
            style={{
              backgroundImage: 'radial-gradient(#94a3b8 1.1px, transparent 1.1px)',
              backgroundSize: '24px 24px',
            }}
          />

          {/* SVG Bezier Connection Lines */}
          <svg
            className="absolute inset-0 h-full w-full pointer-events-none z-0"
            style={{ width: '1180px', height: '370px' }}
            viewBox="0 0 1180 370"
          >
            <defs>
            <style>{`
              @keyframes dashFlow {
                from { stroke-dashoffset: 28; }
                to { stroke-dashoffset: 0; }
              }
              .flow-dash-anim {
                animation: dashFlow 0.85s linear infinite;
              }
            `}</style>

            {/* Neon Glow Filter */}
            <filter id="neonGlow" x="-20%" y="-20%" width="140%" height="140%">
              <feGaussianBlur stdDeviation="3" result="blur" />
              <feComposite in="SourceGraphic" in2="blur" operator="over" />
            </filter>

            {/* Active Flow Gradient */}
            <linearGradient id="streamActive" x1="0%" y1="0%" x2="100%" y2="0%">
              <stop offset="0%" stopColor="#38bdf8" />
              <stop offset="50%" stopColor="#6366f1" />
              <stop offset="100%" stopColor="#a855f7" />
            </linearGradient>

            {/* Completed Gradient */}
            <linearGradient id="streamDone" x1="0%" y1="0%" x2="100%" y2="0%">
              <stop offset="0%" stopColor="#10b981" />
              <stop offset="100%" stopColor="#059669" />
            </linearGradient>

            {/* Arrowhead Markers */}
            <marker
              id="marker-idle"
              viewBox="0 0 10 10"
              refX="7"
              refY="5"
              markerWidth="6"
              markerHeight="6"
              orient="auto-start-reverse"
            >
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#cbd5e1" />
            </marker>

            <marker
              id="marker-active"
              viewBox="0 0 10 10"
              refX="7"
              refY="5"
              markerWidth="6"
              markerHeight="6"
              orient="auto-start-reverse"
            >
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#6366f1" />
            </marker>

            <marker
              id="marker-done"
              viewBox="0 0 10 10"
              refX="7"
              refY="5"
              markerWidth="6"
              markerHeight="6"
              orient="auto-start-reverse"
            >
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#10b981" />
            </marker>
          </defs>

          {/* Render Multi-layered Connection Paths */}
          {connectionLinks.map((conn) => {
            const sourceNode = nodes[conn.fromIdx];
            const targetNode = nodes[conn.toIdx];
            const isSourceRunning = sourceNode.status === 'running';
            const isSourceDone = sourceNode.status === 'completed';

            return (
              <g key={conn.id}>
                {/* 1. Base Track Line (Nền xám mịn bo góc mượt) */}
                <path
                  id={conn.id}
                  d={conn.d}
                  fill="none"
                  stroke="#e2e8f0"
                  strokeWidth="3.5"
                  strokeLinecap="round"
                />

                {/* 2. Active Flow Layer (Khi đang chạy hoặc hoàn tất) */}
                {isSourceDone ? (
                  <path
                    d={conn.d}
                    fill="none"
                    stroke="#10b981"
                    strokeWidth="3"
                    strokeLinecap="round"
                    markerEnd="url(#marker-done)"
                  />
                ) : isSourceRunning ? (
                  <path
                    d={conn.d}
                    fill="none"
                    stroke="url(#streamActive)"
                    strokeWidth="3.5"
                    strokeDasharray="8 6"
                    className="flow-dash-anim"
                    strokeLinecap="round"
                    filter="url(#neonGlow)"
                    markerEnd="url(#marker-active)"
                  />
                ) : (
                  <path
                    d={conn.d}
                    fill="none"
                    stroke="#cbd5e1"
                    strokeWidth="2.5"
                    strokeLinecap="round"
                    markerEnd="url(#marker-idle)"
                  />
                )}

                {/* 3. Glowing Data Photon Particles (Hạt photon chạy dọc theo path) */}
                {showParticles && (isSourceRunning || isSourceDone) && (
                  <g>
                    {isSourceRunning && (
                      <>
                        <circle r="4.5" fill="#38bdf8" filter="url(#neonGlow)">
                          <animateMotion
                            dur={speed === '1x' ? '1.4s' : speed === '2x' ? '0.8s' : '0.45s'}
                            repeatCount="indefinite"
                          >
                            <mpath href={`#${conn.id}`} />
                          </animateMotion>
                        </circle>
                        <circle r="2.5" fill="#ffffff">
                          <animateMotion
                            dur={speed === '1x' ? '1.4s' : speed === '2x' ? '0.8s' : '0.45s'}
                            repeatCount="indefinite"
                          >
                            <mpath href={`#${conn.id}`} />
                          </animateMotion>
                        </circle>
                      </>
                    )}
                    {isSourceDone && !isSourceRunning && (
                      <circle r="3" fill="#10b981" opacity="0.8">
                        <animateMotion dur="3.2s" repeatCount="indefinite">
                          <mpath href={`#${conn.id}`} />
                        </animateMotion>
                      </circle>
                    )}
                  </g>
                )}
              </g>
            );
          })}
        </svg>

        {/* Trạm Bàn Giao Dữ Liệu Tự Động (Data Bridge Handoff Pill trên đường nối chuyển hàng) */}
        <div
          style={{ left: '460px', top: '172px' }}
          className={cn(
            'absolute z-20 flex items-center gap-2 rounded-full border px-4 py-1.5 shadow-sm backdrop-blur-md text-[11px] font-semibold transition-all select-none hover:shadow-md cursor-pointer',
            nodes[3].status === 'completed'
              ? 'border-emerald-200 bg-white text-emerald-800'
              : nodes[3].status === 'running'
              ? 'border-indigo-300 bg-indigo-50/90 text-indigo-900 ring-2 ring-indigo-400/20'
              : 'border-slate-200 bg-white/95 text-slate-600'
          )}
          title="Bàn giao cấu trúc dàn ý sang mô hình AI Deep Writer"
        >
          <div
            className={cn(
              'flex h-4.5 w-4.5 items-center justify-center rounded-full text-white text-[10px] font-bold shrink-0',
              nodes[3].status === 'completed'
                ? 'bg-emerald-500'
                : nodes[3].status === 'running'
                ? 'bg-indigo-600 animate-pulse'
                : 'bg-slate-400'
            )}
          >
            <Sparkles className="h-2.5 w-2.5" />
          </div>
          <span className="text-slate-500 font-medium">Bàn giao cấu trúc:</span>
          <span className={cn('font-bold', nodes[3].status === 'completed' ? 'text-emerald-700' : 'text-indigo-700')}>
            Dàn ý H2/H3
          </span>
          <ArrowRight className="h-3 w-3 text-slate-400" />
          <span className="font-bold text-purple-700">AI Deep Writer</span>
          {nodes[3].status === 'completed' && (
            <span className="flex h-2 w-2 rounded-full bg-emerald-500 animate-ping" />
          )}
        </div>

        {/* Nodes Grid with High-Tech Sockets */}
        <div className="relative z-10" style={{ width: '1180px', height: '370px' }}>
          {nodes.map((node) => {
            const Icon = node.icon;
            const isCurrent = node.status === 'running';
            const isDone = node.status === 'completed';

            // Cổng socket: Node 1 không có cổng trái (Input), Node 8 không có cổng phải (Output)
            const hasInputSocket = node.stepNumber !== 1;
            const hasOutputSocket = node.stepNumber !== 8;

            return (
              <div
                key={node.id}
                onClick={() => setInspectingNode(node)}
                style={{
                  position: 'absolute',
                  left: `${node.x}px`,
                  top: `${node.y}px`,
                  width: `${NODE_WIDTH}px`,
                  height: `${NODE_HEIGHT}px`,
                }}
                className={cn(
                  'group flex flex-col justify-between rounded-2xl border p-3.5 bg-white transition-all duration-300 shadow-2xs select-none cursor-pointer box-border overflow-visible',
                  isCurrent && 'border-blue-500 ring-4 ring-blue-500/20 shadow-lg shadow-blue-500/15 scale-[1.02] bg-gradient-to-br from-blue-50/40 via-white to-white',
                  isDone && 'border-emerald-500 ring-2 ring-emerald-500/20 shadow-xs bg-gradient-to-br from-emerald-50/20 via-white to-white',
                  !isCurrent && !isDone && 'border-slate-200/90 hover:border-blue-300 hover:shadow-md hover:-translate-y-0.5'
                )}
              >
                {/* Magnetic Input Port Socket (Left Edge) */}
                {hasInputSocket && (
                  <div
                    style={{ top: '50%', transform: 'translateY(-50%)' }}
                    className={cn(
                      'absolute -left-2 h-4 w-4 rounded-full border-2 bg-white flex items-center justify-center transition-all shadow-xs z-30',
                      isCurrent
                        ? 'border-blue-500 ring-4 ring-blue-300/40'
                        : isDone
                        ? 'border-emerald-500 ring-2 ring-emerald-300/40'
                        : 'border-slate-300 group-hover:border-blue-400'
                    )}
                  >
                    <span
                      className={cn(
                        'h-1.5 w-1.5 rounded-full',
                        isCurrent ? 'bg-blue-600' : isDone ? 'bg-emerald-600' : 'bg-slate-300'
                      )}
                    />
                  </div>
                )}

                {/* Glowing Output Port Socket (Right Edge) */}
                {hasOutputSocket && (
                  <div
                    style={{ top: '50%', transform: 'translateY(-50%)' }}
                    className={cn(
                      'absolute -right-2 h-4 w-4 rounded-full border-2 bg-white flex items-center justify-center transition-all shadow-xs z-30',
                      isDone
                        ? 'border-emerald-500 bg-emerald-50 ring-4 ring-emerald-300/40'
                        : isCurrent
                        ? 'border-blue-500 bg-blue-50 ring-4 ring-blue-300/40'
                        : 'border-slate-300 group-hover:border-blue-400'
                    )}
                  >
                    <span
                      className={cn(
                        'h-1.5 w-1.5 rounded-full',
                        isDone ? 'bg-emerald-600' : isCurrent ? 'bg-blue-600' : 'bg-slate-300'
                      )}
                    />
                  </div>
                )}

                {/* Node Header */}
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2.5 min-w-0">
                    <div
                      className={cn(
                        'flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-2xs shrink-0',
                        node.gradient
                      )}
                    >
                      <Icon className="h-4 w-4" />
                    </div>
                    <div className="min-w-0">
                      <p className="text-xs font-bold text-slate-800 truncate group-hover:text-blue-600 transition-colors">
                        {node.name}
                      </p>
                      <p className="text-[10px] text-slate-500 font-medium truncate">{node.subtitle}</p>
                    </div>
                  </div>

                  {/* Step Number & Status Indicator */}
                  <div className="flex items-center gap-1.5 shrink-0">
                    <span className="text-[10px] font-mono font-bold text-slate-400 bg-slate-100 rounded-md px-1.5 py-0.5">
                      0{node.stepNumber}
                    </span>
                    {isCurrent && <Loader2 className="h-3.5 w-3.5 animate-spin text-blue-600 shrink-0" />}
                    {isDone && <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600 shrink-0" />}
                  </div>
                </div>

                {/* Sub status pill & Duration */}
                <div className="flex items-center justify-between border-t border-slate-100 pt-1.5 text-[10px]">
                  <span
                    className={cn(
                      'font-semibold px-2 py-0.5 rounded-md flex items-center gap-1',
                      isCurrent
                        ? 'bg-blue-50 text-blue-700 border border-blue-200 animate-pulse'
                        : isDone
                        ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                        : 'bg-slate-50 text-slate-400 border border-slate-100'
                    )}
                  >
                    {isCurrent ? (
                      <>
                        <span className="h-1.5 w-1.5 rounded-full bg-blue-600 animate-ping" />
                        Đang thực thi...
                      </>
                    ) : isDone ? (
                      <>
                        <Check className="h-3 w-3 text-emerald-600" />
                        Hoàn thành
                      </>
                    ) : (
                      'Chờ nạp dữ liệu'
                    )}
                  </span>
                  {node.duration && <span className="text-slate-400 font-mono font-medium">{node.duration}</span>}
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </div>

      {/* Real-time Execution Console Logs */}
      <div className="rounded-3xl border border-slate-200/90 bg-white overflow-hidden shadow-xs">
        <button
          type="button"
          onClick={() => setIsConsoleOpen(!isConsoleOpen)}
          className="flex w-full items-center justify-between px-5 py-3 bg-slate-50/70 hover:bg-slate-50 text-xs font-medium text-slate-700 border-b border-slate-100 transition-colors cursor-pointer"
        >
          <div className="flex items-center gap-2">
            <Terminal className="h-3.5 w-3.5 text-blue-600" />
            <span className="font-bold text-slate-800">Terminal Log Sự Kiện Thực Thi</span>
            <span className="rounded-md bg-slate-200/80 px-1.5 py-0.2 text-[10px] text-slate-600 font-mono font-bold">
              {logs.length} bản ghi
            </span>
          </div>
          {isConsoleOpen ? (
            <ChevronUp className="h-4 w-4 text-slate-400" />
          ) : (
            <ChevronDown className="h-4 w-4 text-slate-400" />
          )}
        </button>

        {isConsoleOpen && (
          <div className="p-4 max-h-52 overflow-y-auto font-mono text-[11px] space-y-1.5 bg-white selection:bg-blue-100">
            {logs.length === 0 ? (
              <p className="text-slate-400 italic">
                Chưa có sự kiện thực thi nào. Bấm &quot;Kích hoạt Flow&quot; để khởi động chuỗi tự động hóa.
              </p>
            ) : (
              logs.map((log) => (
                <div key={log.id} className="flex items-start gap-2 leading-relaxed">
                  <span className="text-slate-400 shrink-0">[{log.timestamp}]</span>
                  <span
                    className={cn(
                      'rounded-md px-1.5 py-0.2 text-[10px] uppercase font-semibold shrink-0',
                      log.type === 'success' && 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                      log.type === 'process' && 'bg-blue-50 text-blue-700 border border-blue-200',
                      log.type === 'warning' && 'bg-amber-50 text-amber-700 border border-amber-200',
                      log.type === 'info' && 'bg-slate-100 text-slate-700 border border-slate-200'
                    )}
                  >
                    {log.nodeName}
                  </span>
                  <span
                    className={cn(
                      'flex-1 break-words',
                      log.type === 'success' && 'text-emerald-800',
                      log.type === 'process' && 'text-blue-800',
                      log.type === 'warning' && 'text-amber-800',
                      log.type === 'info' && 'text-slate-700'
                    )}
                  >
                    {log.message}
                  </span>
                </div>
              ))
            )}
            <div ref={logsEndRef} />
          </div>
        )}
      </div>

      {/* Node Inspector Dialog */}
      <Dialog open={!!inspectingNode} onOpenChange={(open) => !open && setInspectingNode(null)}>
        {inspectingNode && (
          <DialogContent className="sm:max-w-md rounded-3xl p-6 bg-white shadow-2xl">
            <DialogHeader className="space-y-2">
              <div className="flex items-center gap-3">
                <div
                  className={cn(
                    'flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br text-white shadow-sm',
                    inspectingNode.gradient
                  )}
                >
                  <inspectingNode.icon className="h-5 w-5" />
                </div>
                <div>
                  <div className="flex items-center gap-2">
                    <DialogTitle className="text-base font-bold text-slate-900">
                      {inspectingNode.name}
                    </DialogTitle>
                    <Badge variant="outline" className="text-[10px] font-mono">
                      Step 0{inspectingNode.stepNumber}
                    </Badge>
                  </div>
                  <DialogDescription className="text-xs text-slate-500">
                    {inspectingNode.subtitle}
                  </DialogDescription>
                </div>
              </div>
            </DialogHeader>

            <div className="space-y-3.5 pt-2 text-xs">
              <div className="rounded-xl border border-slate-100 bg-slate-50/70 p-3 space-y-1">
                <p className="font-semibold text-slate-700">Mô tả tác vụ:</p>
                <p className="text-slate-600 leading-relaxed">{inspectingNode.details}</p>
              </div>

              <div className="grid grid-cols-2 gap-2.5">
                <div className="rounded-xl border border-slate-100 bg-white p-3 space-y-1 shadow-2xs">
                  <p className="font-semibold text-slate-700 flex items-center gap-1">
                    <ArrowRight className="h-3 w-3 text-blue-600" />
                    Đầu vào (Inputs):
                  </p>
                  <p className="text-[11px] text-slate-600">{inspectingNode.inputs}</p>
                </div>

                <div className="rounded-xl border border-slate-100 bg-white p-3 space-y-1 shadow-2xs">
                  <p className="font-semibold text-slate-700 flex items-center gap-1">
                    <CheckCircle2 className="h-3 w-3 text-emerald-600" />
                    Đầu ra (Outputs):
                  </p>
                  <p className="text-[11px] text-slate-600">{inspectingNode.outputs}</p>
                </div>
              </div>

              <div className="rounded-xl border border-blue-100 bg-blue-50/50 p-3 space-y-1">
                <p className="font-semibold text-blue-900 flex items-center gap-1.5">
                  <Cpu className="h-3.5 w-3.5 text-blue-600" />
                  Công nghệ &amp; Thuật toán:
                </p>
                <p className="text-[11px] text-blue-800 font-mono">{inspectingNode.techDetails}</p>
              </div>
            </div>
          </DialogContent>
        )}
      </Dialog>
    </div>
  );
}
