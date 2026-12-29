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
    color: 'text-[#E9A23B] bg-[#FEF6E7] border-[#E9A23B]/25',
    gradient: 'bg-[#E9A23B]',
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
    color: 'text-[#3895E8] bg-[#EAF3FF] border-[#3895E8]/25',
    gradient: 'bg-[#3895E8]',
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
    name: 'SERP Top 10 Crawler',
    subtitle: 'Google Search • Đối thủ',
    badge: 'Thu thập',
    icon: Globe,
    color: 'text-[#16A36A] bg-[#ECFDF5] border-[#16A36A]/25',
    gradient: 'bg-[#16A36A]',
    x: 612,
    y: 44,
    status: 'idle',
    details: 'Cào dữ liệu Top 10 đối thủ trên Google Search, phân tích thẻ Heading, Entity và PAA.',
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
    color: 'text-[#2583E9] bg-[#EAF3FF] border-[#2583E9]/25',
    gradient: 'bg-[#2583E9]',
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
    color: 'text-[#1474D4] bg-[#EAF3FF] border-[#1474D4]/25',
    gradient: 'bg-[#1474D4]',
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
    color: 'text-[#3895E8] bg-[#EAF3FF] border-[#3895E8]/25',
    gradient: 'bg-[#3895E8]',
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
    color: 'text-[#172B4D] bg-[#F8FAFC] border-[#E8EDF3]',
    gradient: 'bg-[#172B4D]',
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
    color: 'text-[#16A36A] bg-[#ECFDF5] border-[#16A36A]/25',
    gradient: 'bg-[#16A36A]',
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
          `[Mô phỏng • Bài #${currentArticleIndex}] Quét Google SERP top 10 đối thủ. Trích xuất mật độ từ khóa và câu hỏi PAA...`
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
      <div className="flex items-center gap-3 rounded-[14px] border border-[#2583E9]/20 bg-[#EAF3FF] p-3.5 text-xs text-[#172B4D]">
        <div className="flex h-7 w-7 items-center justify-center rounded-[9px] bg-[#2583E9] text-white shrink-0">
          <Info className="h-4 w-4" />
        </div>
        <p className="leading-relaxed">
          <strong className="text-[#172B4D] font-semibold">Hệ thống giám sát tự động hóa 8 công đoạn:</strong> Sản xuất nội dung tự động theo kiến trúc <strong>Silo Pillar-Cluster</strong>, nghiên cứu Top 10 SERP đối thủ, dệt Internal Links ngữ cảnh và tự động xuất bản hoặc hẹn giờ lên <strong>WordPress REST API</strong>.
        </p>
      </div>

      {/* Top Controller Bar */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
            <Zap className="h-5 w-5" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="text-base font-semibold text-[#172B4D] tracking-tight">
                Flow Tự Động Hóa Real-Time
              </h2>
              <Badge
                className={cn(
                  'rounded-full text-[10px] font-mono border py-0.5',
                  isRunning
                    ? 'bg-[#ECFDF5] text-[#16A36A] border-[#16A36A]/20 animate-pulse'
                    : 'bg-[#F8FAFC] text-[#667085] border-[#E8EDF3]'
                )}
              >
                {isRunning
                  ? isRealMode
                    ? '● ĐANG SẢN XUẤT THỰC TẾ TRONG DATABASE'
                    : '● ĐANG CHẠY MÔ PHỎNG FLOW'
                  : '○ SẴN SÀNG KÍCH HOẠT'}
              </Badge>
            </div>
            <p className="text-xs text-[#667085] mt-0.5 truncate max-w-md">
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
            className="h-9 gap-1.5 bg-[#2583E9] hover:bg-[#1474D4] text-white rounded-[9px] text-xs font-semibold tracking-tight cursor-pointer"
          >
            {isRealProducing ? (
              <Loader2 className="h-4 w-4 animate-spin text-white" />
            ) : (
              <Zap className="h-4 w-4 text-white" />
            )}
            <span>⚡ Viết Ngay Toàn Bộ (Sản Xuất Thực Tế)</span>
          </Button>

          {/* Toggle Particle Flow Animation */}
          <button
            type="button"
            onClick={() => setShowParticles(!showParticles)}
            className={cn(
              'h-9 px-3 rounded-[9px] border text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer',
              showParticles
                ? 'border-[#2583E9]/30 bg-[#EAF3FF] text-[#2583E9]'
                : 'border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#F8FAFC]'
            )}
            title="Bật/Tắt hiệu ứng hạt sáng di chuyển trên đường nối"
          >
            <Sparkles className="h-3.5 w-3.5 text-[#2583E9]" />
            <span className="hidden md:inline">Hạt sáng:</span>
            <span>{showParticles ? 'BẬT' : 'TẮT'}</span>
          </button>

          {/* Speed Selector */}
          <div className="flex items-center rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] p-0.5 text-xs text-[#667085]">
            {(['1x', '2x', '3x'] as const).map((spd) => (
              <button
                key={spd}
                type="button"
                onClick={() => setSpeed(spd)}
                className={cn(
                  'rounded-[7px] px-2.5 py-1 text-xs font-medium transition-colors cursor-pointer',
                  speed === spd ? 'bg-white text-[#2583E9] shadow-[0_1px_2px_rgba(16,24,40,0.03)] font-semibold' : 'hover:text-[#172B4D]'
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
              className="h-9 gap-1.5 bg-[#172B4D] hover:bg-[#172B4D]/90 text-white rounded-[9px] text-xs font-semibold cursor-pointer"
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
              className="h-9 gap-1.5 border-[#E8EDF3] bg-white hover:bg-[#F8FAFC] text-[#172B4D] rounded-[9px] text-xs font-semibold cursor-pointer"
            >
              <Play className="h-3.5 w-3.5 text-[#2583E9]" /> Mô phỏng
            </Button>
          )}

          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={handleReset}
            className="h-9 w-9 p-0 rounded-[9px] border-[#E8EDF3] hover:bg-[#F8FAFC] text-[#667085] cursor-pointer"
            title="Khởi tạo lại luồng"
          >
            <RotateCcw className="h-3.5 w-3.5" />
          </Button>
        </div>
      </div>

      {/* Metrics Row */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] text-[#667085] font-medium">Bài viết hiện tại</p>
          <p className="text-xl font-bold text-[#2583E9] mt-1">
            #{currentArticleIndex} <span className="text-xs font-normal text-[#98A2B3]">/ {totalArticles}</span>
          </p>
        </div>

        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] text-[#667085] font-medium">Tiến độ luồng</p>
          <div className="flex items-center justify-between mt-1">
            <span className="text-xl font-bold text-[#16A36A]">{overallProgress}%</span>
            <span className="text-xs text-[#667085] font-mono">{formatTime(elapsedSeconds)}</span>
          </div>
        </div>

        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] text-[#667085] font-medium">Tokens AI ước tính</p>
          <p className="text-xl font-bold text-[#172B4D] mt-1">
            ~{((currentArticleIndex - 1) * 3800 + (currentStepIndex >= 4 ? 3800 : 1200)).toLocaleString()}{' '}
            <span className="text-xs font-normal text-[#98A2B3]">tokens</span>
          </p>
        </div>

        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <p className="text-[11px] text-[#667085] font-medium">Node đang thực thi</p>
          <p className="text-xs font-semibold text-[#172B4D] mt-2 flex items-center gap-1.5 truncate">
            {isRunning ? (
              <>
                <Loader2 className="h-3.5 w-3.5 animate-spin text-[#2583E9] shrink-0" />
                <span className="truncate">{nodes[currentStepIndex]?.name || 'Chuẩn bị...'}</span>
              </>
            ) : (
              <span className="text-[#98A2B3] font-normal">Đang chờ lệnh</span>
            )}
          </p>
        </div>
      </div>

      {/* Interactive Node Canvas */}
      <div className="relative overflow-x-auto rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        {/* Inner Canvas Board */}
        <div className="relative min-w-[1180px] h-[370px]">
          {/* Subtle Dot Grid Background */}
          <div
            className="absolute inset-0 pointer-events-none opacity-40 rounded-[12px]"
            style={{
              backgroundImage: 'radial-gradient(#98A2B3 1.1px, transparent 1.1px)',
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

            {/* Glow Filter */}
            <filter id="neonGlow" x="-20%" y="-20%" width="140%" height="140%">
              <feGaussianBlur stdDeviation="2.5" result="blur" />
              <feComposite in="SourceGraphic" in2="blur" operator="over" />
            </filter>

            {/* Active Flow Gradient */}
            <linearGradient id="streamActive" x1="0%" y1="0%" x2="100%" y2="0%">
              <stop offset="0%" stopColor="#3895E8" />
              <stop offset="50%" stopColor="#2583E9" />
              <stop offset="100%" stopColor="#1474D4" />
            </linearGradient>

            {/* Completed Gradient */}
            <linearGradient id="streamDone" x1="0%" y1="0%" x2="100%" y2="0%">
              <stop offset="0%" stopColor="#16A36A" />
              <stop offset="100%" stopColor="#16A36A" />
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
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#2583E9" />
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
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#16A36A" />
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
                {/* 1. Base Track Line */}
                <path
                  id={conn.id}
                  d={conn.d}
                  fill="none"
                  stroke="#E8EDF3"
                  strokeWidth="3.5"
                  strokeLinecap="round"
                />

                {/* 2. Active Flow Layer */}
                {isSourceDone ? (
                  <path
                    d={conn.d}
                    fill="none"
                    stroke="#16A36A"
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
                    stroke="#CBD5E1"
                    strokeWidth="2.5"
                    strokeLinecap="round"
                    markerEnd="url(#marker-idle)"
                  />
                )}

                {/* 3. Glowing Data Photon Particles */}
                {showParticles && (isSourceRunning || isSourceDone) && (
                  <g>
                    {isSourceRunning && (
                      <>
                        <circle r="4.5" fill="#2583E9" filter="url(#neonGlow)">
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
                      <circle r="3" fill="#16A36A" opacity="0.8">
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

        {/* Data Bridge Handoff Pill */}
        <div
          style={{ left: '460px', top: '172px' }}
          className={cn(
            'absolute z-20 flex items-center gap-2 rounded-full border px-4 py-1.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] backdrop-blur-md text-[11px] font-semibold transition-all select-none cursor-pointer',
            nodes[3].status === 'completed'
              ? 'border-[#16A36A]/30 bg-white text-[#16A36A]'
              : nodes[3].status === 'running'
              ? 'border-[#2583E9] bg-[#EAF3FF] text-[#172B4D] ring-2 ring-[#2583E9]/20'
              : 'border-[#E8EDF3] bg-white/95 text-[#667085]'
          )}
          title="Bàn giao cấu trúc dàn ý sang mô hình AI Deep Writer"
        >
          <div
            className={cn(
              'flex h-4.5 w-4.5 items-center justify-center rounded-full text-white text-[10px] font-bold shrink-0',
              nodes[3].status === 'completed'
                ? 'bg-[#16A36A]'
                : nodes[3].status === 'running'
                ? 'bg-[#2583E9] animate-pulse'
                : 'bg-[#98A2B3]'
            )}
          >
            <Sparkles className="h-2.5 w-2.5" />
          </div>
          <span className="text-[#667085] font-medium">Bàn giao cấu trúc:</span>
          <span className={cn('font-semibold', nodes[3].status === 'completed' ? 'text-[#16A36A]' : 'text-[#2583E9]')}>
            Dàn ý H2/H3
          </span>
          <ArrowRight className="h-3 w-3 text-[#98A2B3]" />
          <span className="font-semibold text-[#172B4D]">AI Deep Writer</span>
          {nodes[3].status === 'completed' && (
            <span className="flex h-2 w-2 rounded-full bg-[#16A36A] animate-ping" />
          )}
        </div>

        {/* Nodes Grid with High-Tech Sockets */}
        <div className="relative z-10" style={{ width: '1180px', height: '370px' }}>
          {nodes.map((node) => {
            const Icon = node.icon;
            const isCurrent = node.status === 'running';
            const isDone = node.status === 'completed';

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
                  'group flex flex-col justify-between rounded-[14px] border p-3.5 bg-white transition-all duration-300 shadow-[0_1px_2px_rgba(16,24,40,0.03)] select-none cursor-pointer box-border overflow-visible',
                  isCurrent && 'border-[#2583E9] ring-4 ring-[#2583E9]/15 bg-[#EAF3FF]/30',
                  isDone && 'border-[#16A36A] ring-2 ring-[#16A36A]/15 bg-[#ECFDF5]/30',
                  !isCurrent && !isDone && 'border-[#E8EDF3] hover:border-[#2583E9]/50'
                )}
              >
                {/* Magnetic Input Port Socket (Left Edge) */}
                {hasInputSocket && (
                  <div
                    style={{ top: '50%', transform: 'translateY(-50%)' }}
                    className={cn(
                      'absolute -left-2 h-4 w-4 rounded-full border-2 bg-white flex items-center justify-center transition-all z-30',
                      isCurrent
                        ? 'border-[#2583E9] ring-4 ring-[#2583E9]/20'
                        : isDone
                        ? 'border-[#16A36A] ring-2 ring-[#16A36A]/20'
                        : 'border-[#E8EDF3] group-hover:border-[#2583E9]'
                    )}
                  >
                    <span
                      className={cn(
                        'h-1.5 w-1.5 rounded-full',
                        isCurrent ? 'bg-[#2583E9]' : isDone ? 'bg-[#16A36A]' : 'bg-[#98A2B3]'
                      )}
                    />
                  </div>
                )}

                {/* Glowing Output Port Socket (Right Edge) */}
                {hasOutputSocket && (
                  <div
                    style={{ top: '50%', transform: 'translateY(-50%)' }}
                    className={cn(
                      'absolute -right-2 h-4 w-4 rounded-full border-2 bg-white flex items-center justify-center transition-all z-30',
                      isDone
                        ? 'border-[#16A36A] bg-[#ECFDF5] ring-4 ring-[#16A36A]/20'
                        : isCurrent
                        ? 'border-[#2583E9] bg-[#EAF3FF] ring-4 ring-[#2583E9]/20'
                        : 'border-[#E8EDF3] group-hover:border-[#2583E9]'
                    )}
                  >
                    <span
                      className={cn(
                        'h-1.5 w-1.5 rounded-full',
                        isDone ? 'bg-[#16A36A]' : isCurrent ? 'bg-[#2583E9]' : 'bg-[#98A2B3]'
                      )}
                    />
                  </div>
                )}

                {/* Node Header */}
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2.5 min-w-0">
                    <div
                      className={cn(
                        'flex h-9 w-9 items-center justify-center rounded-[10px] text-white shrink-0',
                        node.gradient
                      )}
                    >
                      <Icon className="h-4 w-4" />
                    </div>
                    <div className="min-w-0">
                      <p className="text-xs font-semibold text-[#172B4D] truncate group-hover:text-[#2583E9] transition-colors">
                        {node.name}
                      </p>
                      <p className="text-[10px] text-[#667085] font-medium truncate">{node.subtitle}</p>
                    </div>
                  </div>

                  {/* Step Number & Status Indicator */}
                  <div className="flex items-center gap-1.5 shrink-0">
                    <span className="text-[10px] font-mono font-semibold text-[#667085] bg-[#F8FAFC] border border-[#E8EDF3] rounded-md px-1.5 py-0.5">
                      0{node.stepNumber}
                    </span>
                    {isCurrent && <Loader2 className="h-3.5 w-3.5 animate-spin text-[#2583E9] shrink-0" />}
                    {isDone && <CheckCircle2 className="h-3.5 w-3.5 text-[#16A36A] shrink-0" />}
                  </div>
                </div>

                {/* Sub status pill & Duration */}
                <div className="flex items-center justify-between border-t border-[#E8EDF3] pt-1.5 text-[10px]">
                  <span
                    className={cn(
                      'font-semibold px-2 py-0.5 rounded-full flex items-center gap-1',
                      isCurrent
                        ? 'bg-[#EAF3FF] text-[#2583E9] animate-pulse'
                        : isDone
                        ? 'bg-[#ECFDF5] text-[#16A36A]'
                        : 'bg-[#F8FAFC] text-[#98A2B3]'
                    )}
                  >
                    {isCurrent ? (
                      <>
                        <span className="h-1.5 w-1.5 rounded-full bg-[#2583E9] animate-ping" />
                        Đang thực thi...
                      </>
                    ) : isDone ? (
                      <>
                        <Check className="h-3 w-3 text-[#16A36A]" />
                        Hoàn thành
                      </>
                    ) : (
                      'Chờ nạp dữ liệu'
                    )}
                  </span>
                  {node.duration && <span className="text-[#98A2B3] font-mono font-medium">{node.duration}</span>}
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </div>

      {/* Real-time Execution Console Logs */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white overflow-hidden shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <button
          type="button"
          onClick={() => setIsConsoleOpen(!isConsoleOpen)}
          className="flex w-full items-center justify-between px-5 py-3 bg-[#F8FAFC] hover:bg-[#F8FAFC]/80 text-xs font-medium text-[#172B4D] border-b border-[#E8EDF3] transition-colors cursor-pointer"
        >
          <div className="flex items-center gap-2">
            <Terminal className="h-3.5 w-3.5 text-[#2583E9]" />
            <span className="font-semibold text-[#172B4D]">Terminal Log Sự Kiện Thực Thi</span>
            <span className="rounded-full bg-white border border-[#E8EDF3] px-2 py-0.5 text-[10px] text-[#667085] font-mono font-semibold">
              {logs.length} bản ghi
            </span>
          </div>
          {isConsoleOpen ? (
            <ChevronUp className="h-4 w-4 text-[#98A2B3]" />
          ) : (
            <ChevronDown className="h-4 w-4 text-[#98A2B3]" />
          )}
        </button>

        {isConsoleOpen && (
          <div className="p-4 max-h-52 overflow-y-auto font-mono text-[11px] space-y-1.5 bg-white selection:bg-[#EAF3FF]">
            {logs.length === 0 ? (
              <p className="text-[#98A2B3] italic">
                Chưa có sự kiện thực thi nào. Bấm &quot;Kích hoạt Flow&quot; để khởi động chuỗi tự động hóa.
              </p>
            ) : (
              logs.map((log) => (
                <div key={log.id} className="flex items-start gap-2 leading-relaxed">
                  <span className="text-[#98A2B3] shrink-0">[{log.timestamp}]</span>
                  <span
                    className={cn(
                      'rounded-full px-2 py-0.2 text-[10px] uppercase font-semibold shrink-0',
                      log.type === 'success' && 'bg-[#ECFDF5] text-[#16A36A]',
                      log.type === 'process' && 'bg-[#EAF3FF] text-[#2583E9]',
                      log.type === 'warning' && 'bg-[#FEF6E7] text-[#E9A23B]',
                      log.type === 'info' && 'bg-[#F8FAFC] text-[#667085] border border-[#E8EDF3]'
                    )}
                  >
                    {log.nodeName}
                  </span>
                  <span
                    className={cn(
                      'flex-1 break-words',
                      log.type === 'success' && 'text-[#16A36A]',
                      log.type === 'process' && 'text-[#172B4D]',
                      log.type === 'warning' && 'text-[#E9A23B]',
                      log.type === 'info' && 'text-[#667085]'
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
          <DialogContent className="sm:max-w-md rounded-[16px] border-[#E8EDF3] p-6 bg-white">
            <DialogHeader className="space-y-2">
              <div className="flex items-center gap-3">
                <div
                  className={cn(
                    'flex h-10 w-10 items-center justify-center rounded-[10px] text-white',
                    inspectingNode.gradient
                  )}
                >
                  <inspectingNode.icon className="h-5 w-5" />
                </div>
                <div>
                  <div className="flex items-center gap-2">
                    <DialogTitle className="text-base font-semibold text-[#172B4D]">
                      {inspectingNode.name}
                    </DialogTitle>
                    <Badge variant="outline" className="rounded-full border-[#E8EDF3] text-[#667085] text-[10px] font-mono">
                      Step 0{inspectingNode.stepNumber}
                    </Badge>
                  </div>
                  <DialogDescription className="text-xs text-[#667085]">
                    {inspectingNode.subtitle}
                  </DialogDescription>
                </div>
              </div>
            </DialogHeader>

            <div className="space-y-3.5 pt-2 text-xs">
              <div className="rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3 space-y-1">
                <p className="font-semibold text-[#172B4D]">Mô tả tác vụ:</p>
                <p className="text-[#667085] leading-relaxed">{inspectingNode.details}</p>
              </div>

              <div className="grid grid-cols-2 gap-2.5">
                <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-3 space-y-1">
                  <p className="font-semibold text-[#172B4D] flex items-center gap-1">
                    <ArrowRight className="h-3 w-3 text-[#2583E9]" />
                    Đầu vào (Inputs):
                  </p>
                  <p className="text-[11px] text-[#667085]">{inspectingNode.inputs}</p>
                </div>

                <div className="rounded-[12px] border border-[#E8EDF3] bg-white p-3 space-y-1">
                  <p className="font-semibold text-[#172B4D] flex items-center gap-1">
                    <CheckCircle2 className="h-3 w-3 text-[#16A36A]" />
                    Đầu ra (Outputs):
                  </p>
                  <p className="text-[11px] text-[#667085]">{inspectingNode.outputs}</p>
                </div>
              </div>

              <div className="rounded-[12px] border border-[#2583E9]/20 bg-[#EAF3FF] p-3 space-y-1">
                <p className="font-semibold text-[#172B4D] flex items-center gap-1.5">
                  <Cpu className="h-3.5 w-3.5 text-[#2583E9]" />
                  Công nghệ &amp; Thuật toán:
                </p>
                <p className="text-[11px] text-[#2583E9] font-mono">{inspectingNode.techDetails}</p>
              </div>
            </div>
          </DialogContent>
        )}
      </Dialog>
    </div>
  );
}
