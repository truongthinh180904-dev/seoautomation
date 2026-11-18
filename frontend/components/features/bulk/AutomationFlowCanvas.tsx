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
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export type NodeStatus = 'idle' | 'running' | 'completed' | 'error';

export interface FlowNode {
  id: string;
  name: string;
  subtitle: string;
  icon: React.ComponentType<{ className?: string }>;
  color: string;
  x: number;
  y: number;
  status: NodeStatus;
  duration?: string;
  details?: string;
}

export interface FlowLogItem {
  id: string;
  timestamp: string;
  nodeId: string;
  nodeName: string;
  type: 'info' | 'success' | 'process' | 'warning';
  message: string;
}

// 8 Nodes: Hàng 1 (4 nodes trái sang phải) -> Đường vòng nối tiếp -> Hàng 2 (4 nodes trái sang phải)
const NODE_WIDTH = 220;
const NODE_HEIGHT = 86;

const INITIAL_NODES: FlowNode[] = [
  // Hàng 1 (y = 40): Cổng vào ở x = 30, x = 300, x = 570, x = 840
  {
    id: 'trigger',
    name: 'Schedule Trigger',
    subtitle: 'Cadence: 3 bài / ngày',
    icon: Clock,
    color: 'text-amber-500 bg-amber-50 border-amber-200',
    x: 30,
    y: 40,
    status: 'idle',
  },
  {
    id: 'silo_filter',
    name: 'Silo & Duplicate Filter',
    subtitle: 'Lọc bài đã có • Gom cụm',
    icon: Layers,
    color: 'text-sky-600 bg-sky-50 border-sky-200',
    x: 300,
    y: 40,
    status: 'idle',
  },
  {
    id: 'serp_crawler',
    name: 'SERP Top 3 Crawler',
    subtitle: 'Google Search • Đối thủ',
    icon: Globe,
    color: 'text-emerald-600 bg-emerald-50 border-emerald-200',
    x: 570,
    y: 40,
    status: 'idle',
  },
  {
    id: 'outline_architect',
    name: 'Outline Architect',
    subtitle: 'Dàn ý H2/H3 • Bảng so sánh',
    icon: FileText,
    color: 'text-indigo-600 bg-indigo-50 border-indigo-200',
    x: 840,
    y: 40,
    status: 'idle',
  },
  // Hàng 2 (y = 200): Cổng vào ở x = 30, x = 300, x = 570, x = 840 (Chảy từ trái sang phải)
  {
    id: 'ai_writer',
    name: 'AI Deep Writer',
    subtitle: 'Gemini 2.5 Pro / Claude',
    icon: Sparkles,
    color: 'text-purple-600 bg-purple-50 border-purple-200',
    x: 30,
    y: 200,
    status: 'idle',
  },
  {
    id: 'link_weaver',
    name: 'Internal Link Weaver',
    subtitle: 'Dệt link Silo Pillar ⇄ Cluster',
    icon: Link2,
    color: 'text-cyan-600 bg-cyan-50 border-cyan-200',
    x: 300,
    y: 200,
    status: 'idle',
  },
  {
    id: 'media_engine',
    name: 'SEO Media Engine',
    subtitle: 'Ảnh AI WebP • Thẻ ALT & Figure',
    icon: ImageIcon,
    color: 'text-pink-600 bg-pink-50 border-pink-200',
    x: 570,
    y: 200,
    status: 'idle',
  },
  {
    id: 'wp_publisher',
    name: 'WordPress Auto Sync',
    subtitle: 'Hẹn giờ đăng REST API',
    icon: Send,
    color: 'text-emerald-600 bg-emerald-50 border-emerald-200',
    x: 840,
    y: 200,
    status: 'idle',
  },
];

interface AutomationFlowCanvasProps {
  campaignName?: string;
  totalArticles?: number;
  onViewArticles?: () => void;
}

export function AutomationFlowCanvas({
  campaignName = 'Chiến dịch Nha khoa Thẩm mỹ Silo 2026',
  totalArticles = 12,
  onViewArticles,
}: AutomationFlowCanvasProps) {
  const [nodes, setNodes] = useState<FlowNode[]>(INITIAL_NODES);
  const [isRunning, setIsRunning] = useState(false);
  const [currentStepIndex, setCurrentStepIndex] = useState(-1);
  const [currentArticleIndex, setCurrentArticleIndex] = useState(1);
  const [speed, setSpeed] = useState<'1x' | '2x' | '3x'>('1x');
  const [logs, setLogs] = useState<FlowLogItem[]>([]);
  const [isConsoleOpen, setIsConsoleOpen] = useState(true);
  const [elapsedSeconds, setElapsedSeconds] = useState(0);

  const logsEndRef = useRef<HTMLDivElement>(null);
  const timerRef = useRef<NodeJS.Timeout | null>(null);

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

  // Execution simulation engine
  useEffect(() => {
    if (!isRunning) return;

    const baseDelay = speed === '1x' ? 1800 : speed === '2x' ? 1000 : 500;

    const runStep = (index: number) => {
      if (index >= nodes.length) {
        // Hoàn thành một bài viết
        if (currentArticleIndex < totalArticles) {
          addLog(
            'wp_publisher',
            'WordPress Sync',
            'success',
            `✓ Đã sản xuất và lên lịch thành công Bài viết #${currentArticleIndex} / ${totalArticles}. Chuyển sang bài tiếp theo...`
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
            `🎉 Đã hoàn tất 100% toàn bộ ${totalArticles} bài viết trong chiến dịch! Sẵn sàng đồng bộ WordPress.`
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

      // Thêm log tương ứng
      switch (currentNode.id) {
        case 'trigger':
          addLog(
            'trigger',
            'Schedule Trigger',
            'process',
            `[Bài #${currentArticleIndex}] Kích hoạt pipeline theo lịch hẹn. Nạp từ khóa mục tiêu...`
          );
          break;
        case 'silo_filter':
          addLog(
            'silo_filter',
            'Silo Filter',
            'info',
            `[Bài #${currentArticleIndex}] Kiểm tra trùng lặp: Từ khóa hợp lệ. Ghép vào cụm Silo...`
          );
          break;
        case 'serp_crawler':
          addLog(
            'serp_crawler',
            'SERP Crawler',
            'info',
            `[Bài #${currentArticleIndex}] Quét Google SERP top 3 đối thủ. Trích xuất mật độ từ khóa và câu hỏi PAA...`
          );
          break;
        case 'outline_architect':
          addLog(
            'outline_architect',
            'Outline Architect',
            'process',
            `[Bài #${currentArticleIndex}] Xây dựng dàn ý: 6 H2, 11 H3, 1 bảng so sánh chi phí và FAQ Schema...`
          );
          break;
        case 'ai_writer':
          addLog(
            'ai_writer',
            'AI Deep Writer',
            'process',
            `[Bài #${currentArticleIndex}] AI đang sinh nội dung chuyên sâu 2.200 từ, tối ưu E-E-A-T và giọng văn...`
          );
          break;
        case 'link_weaver':
          addLog(
            'link_weaver',
            'Link Weaver',
            'success',
            `[Bài #${currentArticleIndex}] Tự động đính kèm 3 Internal Links ngữ cảnh trỏ về bài Pillar...`
          );
          break;
        case 'media_engine':
          addLog(
            'media_engine',
            'SEO Media Engine',
            'info',
            `[Bài #${currentArticleIndex}] Tạo ảnh AI WebP 16:9, tối ưu thẻ ALT và tự động bọc thẻ <figure>...`
          );
          break;
        case 'wp_publisher':
          addLog(
            'wp_publisher',
            'WordPress Sync',
            'success',
            `[Bài #${currentArticleIndex}] Đẩy bài viết sang WordPress REST API với trạng thái Scheduled...`
          );
          break;
      }

      const timeout = setTimeout(() => {
        setNodes((prev) =>
          prev.map((n, i) => (i === index ? { ...n, status: 'completed', duration: '1.4s' } : n))
        );
        setCurrentStepIndex(index + 1);
        runStep(index + 1);
      }, baseDelay);

      return () => clearTimeout(timeout);
    };

    runStep(currentStepIndex >= 0 ? currentStepIndex : 0);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isRunning, currentStepIndex]);

  const handleStart = () => {
    if (currentStepIndex === -1) {
      setCurrentStepIndex(0);
      addLog('engine', 'Automation Engine', 'info', `Khởi động chuỗi tự động hóa cho ${campaignName}...`);
    }
    setIsRunning(true);
  };

  const handlePause = () => {
    setIsRunning(false);
    addLog('engine', 'Automation Engine', 'warning', 'Tạm dừng quy trình tự động hóa.');
  };

  const handleReset = () => {
    setIsRunning(false);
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

  return (
    <div className="space-y-5">
      {/* Top Controller Bar - Clean Light Theme */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 rounded-3xl border border-slate-100 bg-white p-5 shadow-xs">
        <div className="flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
            <Zap className="h-5 w-5" />
          </div>
          <div>
            <div className="flex items-center gap-2">
              <h2 className="text-base font-semibold text-slate-800 tracking-tight">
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
                {isRunning ? '● ĐANG THỰC THI REAL-TIME' : '○ SẴN SÀNG KÍCH HOẠT'}
              </Badge>
            </div>
            <p className="text-xs text-slate-500 mt-0.5 truncate max-w-md">
              {campaignName} • Lập lịch {totalArticles} bài viết
            </p>
          </div>
        </div>

        {/* Action Buttons & Speed */}
        <div className="flex items-center gap-2.5 self-end sm:self-center">
          <div className="flex items-center rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-xs text-slate-600">
            {(['1x', '2x', '3x'] as const).map((spd) => (
              <button
                key={spd}
                type="button"
                onClick={() => setSpeed(spd)}
                className={cn(
                  'rounded-lg px-2.5 py-1 text-xs font-medium transition-all',
                  speed === spd ? 'bg-white text-blue-600 shadow-2xs font-semibold' : 'hover:text-slate-900'
                )}
              >
                {spd}
              </button>
            ))}
          </div>

          {isRunning ? (
            <Button
              type="button"
              size="sm"
              onClick={handlePause}
              className="h-9 gap-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-semibold shadow-xs"
            >
              <Pause className="h-3.5 w-3.5" /> Tạm dừng
            </Button>
          ) : (
            <Button
              type="button"
              size="sm"
              onClick={handleStart}
              className="h-9 gap-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold shadow-xs"
            >
              <Play className="h-3.5 w-3.5" /> Kích hoạt Flow
            </Button>
          )}

          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={handleReset}
            className="h-9 w-9 p-0 rounded-xl border-slate-200 hover:bg-slate-100 text-slate-500"
            title="Khởi tạo lại luồng"
          >
            <RotateCcw className="h-3.5 w-3.5" />
          </Button>
        </div>
      </div>

      {/* Metrics Row - Light Cards */}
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

      {/* Interactive Node Canvas - PURE WHITE THEME WITH DOT GRID & ACCURATE CONNECTORS */}
      <div className="relative overflow-x-auto rounded-3xl border border-slate-200/90 bg-white p-6 shadow-xs min-h-[350px]">
        {/* Subtle Slate Dot Grid Background */}
        <div
          className="absolute inset-0 pointer-events-none opacity-40 rounded-3xl"
          style={{
            backgroundImage: 'radial-gradient(#94a3b8 1.1px, transparent 1.1px)',
            backgroundSize: '24px 24px',
          }}
        />

        {/* SVG Bezier Connection Lines - Exactly Aligned to Node Ports */}
        <svg
          className="absolute inset-0 h-full w-full pointer-events-none z-0"
          style={{ minWidth: '1100px', minHeight: '330px' }}
        >
          <defs>
            <marker
              id="flowArrow"
              viewBox="0 0 10 10"
              refX="6"
              refY="5"
              markerWidth="6"
              markerHeight="6"
              orient="auto-start-reverse"
            >
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#94a3b8" />
            </marker>

            <marker
              id="flowArrowActive"
              viewBox="0 0 10 10"
              refX="6"
              refY="5"
              markerWidth="6"
              markerHeight="6"
              orient="auto-start-reverse"
            >
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#0284c7" />
            </marker>

            <marker
              id="flowArrowDone"
              viewBox="0 0 10 10"
              refX="6"
              refY="5"
              markerWidth="6"
              markerHeight="6"
              orient="auto-start-reverse"
            >
              <path d="M 0 1.5 L 8 5 L 0 8.5 z" fill="#10b981" />
            </marker>
          </defs>

          {/* HÀNG 1: Line 1 -> 2 (Trigger sang Silo) */}
          <line
            x1="250"
            y1="83"
            x2="294"
            y2="83"
            stroke={nodes[0].status === 'completed' ? '#10b981' : nodes[0].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[0].status === 'completed' ? 'url(#flowArrowDone)' : nodes[0].status === 'running' ? 'url(#flowArrowActive)' : 'url(#flowArrow)'}
          />

          {/* HÀNG 1: Line 2 -> 3 (Silo sang SERP) */}
          <line
            x1="520"
            y1="83"
            x2="564"
            y2="83"
            stroke={nodes[1].status === 'completed' ? '#10b981' : nodes[1].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[1].status === 'completed' ? 'url(#flowArrowDone)' : nodes[1].status === 'running' ? 'url(#flowArrowActive)' : 'url(#flowArrow)'}
          />

          {/* HÀNG 1: Line 3 -> 4 (SERP sang Outline) */}
          <line
            x1="790"
            y1="83"
            x2="834"
            y2="83"
            stroke={nodes[2].status === 'completed' ? '#10b981' : nodes[2].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[2].status === 'completed' ? 'url(#flowArrowDone)' : nodes[2].status === 'running' ? 'url(#flowArrowActive)' : 'url(#flowArrow)'}
          />

          {/* ĐƯỜNG VÒNG CHUYỂN TỪ HÀNG 1 XUỐNG HÀNG 2: Outline (x:1060, y:83) -> AI Deep Writer (x:30, y:243) */}
          <path
            d="M 1060 83 C 1095 83, 1095 142, 1060 142 L 30 142 C -5 142, -5 243, 24 243"
            fill="none"
            stroke={nodes[3].status === 'completed' ? '#8b5cf6' : nodes[3].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[3].status === 'completed' ? 'url(#flowArrowDone)' : 'url(#flowArrow)'}
          />

          {/* HÀNG 2: Line 5 -> 6 (AI Writer sang Link Weaver) */}
          <line
            x1="250"
            y1="243"
            x2="294"
            y2="243"
            stroke={nodes[4].status === 'completed' ? '#10b981' : nodes[4].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[4].status === 'completed' ? 'url(#flowArrowDone)' : nodes[4].status === 'running' ? 'url(#flowArrowActive)' : 'url(#flowArrow)'}
          />

          {/* HÀNG 2: Line 6 -> 7 (Link Weaver sang Media Engine) */}
          <line
            x1="520"
            y1="243"
            x2="564"
            y2="243"
            stroke={nodes[5].status === 'completed' ? '#10b981' : nodes[5].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[5].status === 'completed' ? 'url(#flowArrowDone)' : nodes[5].status === 'running' ? 'url(#flowArrowActive)' : 'url(#flowArrow)'}
          />

          {/* HÀNG 2: Line 7 -> 8 (Media Engine sang WordPress Sync) */}
          <line
            x1="790"
            y1="243"
            x2="834"
            y2="243"
            stroke={nodes[6].status === 'completed' ? '#10b981' : nodes[6].status === 'running' ? '#0284c7' : '#cbd5e1'}
            strokeWidth="2.5"
            markerEnd={nodes[6].status === 'completed' ? 'url(#flowArrowDone)' : nodes[6].status === 'running' ? 'url(#flowArrowActive)' : 'url(#flowArrow)'}
          />
        </svg>

        {/* Nodes Grid with Exactly Aligned Input/Output Ports */}
        <div className="relative z-10" style={{ minWidth: '1100px', minHeight: '300px' }}>
          {nodes.map((node, index) => {
            const Icon = node.icon;
            const isCurrent = node.status === 'running';
            const isDone = node.status === 'completed';

            return (
              <div
                key={node.id}
                style={{
                  position: 'absolute',
                  left: `${node.x}px`,
                  top: `${node.y}px`,
                  width: `${NODE_WIDTH}px`,
                  height: `${NODE_HEIGHT}px`,
                }}
                className={cn(
                  'group flex flex-col justify-between rounded-2xl border p-3.5 bg-white transition-all duration-300 shadow-2xs select-none',
                  isCurrent && 'border-blue-500 ring-4 ring-blue-500/15 shadow-md shadow-blue-500/10 scale-[1.02]',
                  isDone && 'border-emerald-500 ring-2 ring-emerald-500/15 shadow-xs',
                  !isCurrent && !isDone && 'border-slate-200 hover:border-slate-300 hover:shadow-xs'
                )}
              >
                {/* Input Port Dot (Left Edge Center) */}
                <div
                  style={{ top: '50%', transform: 'translateY(-50%)' }}
                  className={cn(
                    'absolute -left-1.5 h-3 w-3 rounded-full border-2 bg-white transition-colors',
                    isCurrent || isDone ? 'border-blue-500 bg-blue-50' : 'border-slate-300'
                  )}
                />

                {/* Output Port Dot (Right Edge Center) */}
                <div
                  style={{ top: '50%', transform: 'translateY(-50%)' }}
                  className={cn(
                    'absolute -right-1.5 h-3 w-3 rounded-full border-2 bg-white transition-colors',
                    isDone ? 'border-emerald-500 bg-emerald-50' : isCurrent ? 'border-blue-500' : 'border-slate-300'
                  )}
                />

                {/* Node Header */}
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2.5 min-w-0">
                    <div className={cn('flex h-8 w-8 items-center justify-center rounded-xl border shrink-0', node.color)}>
                      <Icon className="h-4 w-4" />
                    </div>
                    <div className="min-w-0">
                      <p className="text-xs font-semibold text-slate-800 truncate">{node.name}</p>
                      <p className="text-[10px] text-slate-400 truncate">{node.subtitle}</p>
                    </div>
                  </div>

                  {/* Status Indicator */}
                  {isCurrent && <Loader2 className="h-3.5 w-3.5 animate-spin text-blue-600 shrink-0" />}
                  {isDone && <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600 shrink-0" />}
                </div>

                {/* Sub status pill */}
                <div className="flex items-center justify-between border-t border-slate-100 pt-1 text-[10px]">
                  <span className={cn('font-medium', isCurrent ? 'text-blue-600 font-semibold' : isDone ? 'text-emerald-600' : 'text-slate-400')}>
                    {isCurrent ? 'Đang thực thi...' : isDone ? 'Hoàn thành' : 'Chờ nạp'}
                  </span>
                  {node.duration && <span className="text-slate-400 font-mono">{node.duration}</span>}
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Real-time Execution Console Logs - Clean Light Terminal */}
      <div className="rounded-3xl border border-slate-200/90 bg-white overflow-hidden shadow-xs">
        <button
          type="button"
          onClick={() => setIsConsoleOpen(!isConsoleOpen)}
          className="flex w-full items-center justify-between px-5 py-3 bg-slate-50/70 hover:bg-slate-50 text-xs font-medium text-slate-700 border-b border-slate-100 transition-colors"
        >
          <div className="flex items-center gap-2">
            <Terminal className="h-3.5 w-3.5 text-blue-600" />
            <span className="font-semibold text-slate-800">Terminal Log Sự Kiện Thực Thi</span>
            <span className="rounded-md bg-slate-200/80 px-1.5 py-0.2 text-[10px] text-slate-600 font-mono">
              {logs.length} bản ghi
            </span>
          </div>
          {isConsoleOpen ? <ChevronUp className="h-4 w-4 text-slate-400" /> : <ChevronDown className="h-4 w-4 text-slate-400" />}
        </button>

        {isConsoleOpen && (
          <div className="p-4 max-h-52 overflow-y-auto font-mono text-[11px] space-y-1.5 bg-white selection:bg-blue-100">
            {logs.length === 0 ? (
              <p className="text-slate-400 italic">Chưa có sự kiện thực thi nào. Bấm &quot;Kích hoạt Flow&quot; để khởi động chuỗi tự động hóa.</p>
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
    </div>
  );
}
