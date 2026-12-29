'use client';

import React, { useMemo, useState } from 'react';
import Link from 'next/link';
import {
  ReactFlow,
  Background,
  Controls,
  Handle,
  Position,
  BackgroundVariant,
  type Node,
  type Edge,
  type NodeProps,
} from '@xyflow/react';
import '@xyflow/react/dist/style.css';
import {
  BotMessageSquare,
  CalendarClock,
  Cpu,
  BookOpen,
  Search,
  Image as ImageIcon,
  GitBranch,
  Send,
  Sparkles,
  TrendingUp,
  ArrowUpRight,
  X,
} from 'lucide-react';
import { cn } from '@/lib/utils';

type WorkflowNodeData = {
  label: string;
  subtitle?: string;
  icon?: string;
  active?: boolean;
  configHref?: string;
  detailText?: string;
};

const ICON_MAP: Record<string, React.ComponentType<{ className?: string }>> = {
  trigger: CalendarClock,
  agent: BotMessageSquare,
  model: Cpu,
  brand: BookOpen,
  serp: Search,
  image: ImageIcon,
  branch: GitBranch,
  publish: Send,
  autofix: Sparkles,
  monitor: TrendingUp,
};

function TriggerNode({ data }: NodeProps<Node<WorkflowNodeData>>) {
  const Icon = ICON_MAP[data.icon ?? 'trigger'] ?? CalendarClock;
  return (
    <div
      className={cn(
        'relative flex items-center gap-2.5 rounded-[5px] border bg-white px-3.5 py-2.5 shadow-xs min-w-[162px]',
        data.active ? 'border-[#0060AF] ring-2 ring-[#27A4F2]/25' : 'border-[#9FD7F9]'
      )}
    >
      <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-[5px] bg-[#0060AF] text-white">
        <Icon className="h-4 w-4" />
      </div>
      <div className="min-w-0">
        <p className="text-[11px] font-bold text-[#0060AF] leading-tight">{data.label}</p>
        {data.subtitle && (
          <p className="text-[10px] text-[#52718a] leading-tight mt-0.5">{data.subtitle}</p>
        )}
      </div>
      <Handle
        type="source"
        position={Position.Right}
        className="!h-2.5 !w-2.5 !bg-[#0060AF] !border-2 !border-white"
      />
    </div>
  );
}

function AgentNode({ data }: NodeProps<Node<WorkflowNodeData>>) {
  return (
    <div
      className={cn(
        'relative rounded-[5px] border-2 bg-white px-4 py-3 shadow-sm min-w-[238px]',
        data.active ? 'border-[#0060AF] ring-2 ring-[#27A4F2]/25' : 'border-[#0060AF]'
      )}
    >
      <Handle
        type="target"
        position={Position.Left}
        className="!h-2.5 !w-2.5 !bg-[#0060AF] !border-2 !border-white"
      />
      <div className="flex items-center gap-2.5 min-w-0">
        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-[5px] bg-gradient-to-br from-[#0060AF] to-[#27A4F2] text-white">
          <BotMessageSquare className="h-4.5 w-4.5" />
        </div>
        <div className="min-w-0">
          <p className="text-xs font-bold text-[#0060AF] leading-tight">{data.label}</p>
          {data.subtitle && (
            <p className="text-[10px] text-[#52718a] leading-tight mt-0.5">{data.subtitle}</p>
          )}
        </div>
      </div>

      {/* Bottom 4 tool handles like n8n AI Agent */}
      <div className="mt-2.5 pt-1.5 border-t border-[#CFEBFC] flex items-center justify-between text-[9px] font-semibold text-[#52718a]">
        <span>Model</span>
        <span>Brand</span>
        <span>SERP</span>
        <span>Ảnh 0đ</span>
      </div>
      <Handle
        id="model"
        type="source"
        position={Position.Bottom}
        style={{ left: '16%' }}
        className="!h-2 !w-2 !rounded-[2px] !rotate-45 !bg-[#27A4F2] !border !border-white"
      />
      <Handle
        id="brand"
        type="source"
        position={Position.Bottom}
        style={{ left: '40%' }}
        className="!h-2 !w-2 !rounded-[2px] !rotate-45 !bg-[#27A4F2] !border !border-white"
      />
      <Handle
        id="serp"
        type="source"
        position={Position.Bottom}
        style={{ left: '63%' }}
        className="!h-2 !w-2 !rounded-[2px] !rotate-45 !bg-[#27A4F2] !border !border-white"
      />
      <Handle
        id="image"
        type="source"
        position={Position.Bottom}
        style={{ left: '85%' }}
        className="!h-2 !w-2 !rounded-[2px] !rotate-45 !bg-[#27A4F2] !border !border-white"
      />

      <Handle
        id="out"
        type="source"
        position={Position.Right}
        className="!h-2.5 !w-2.5 !bg-[#0060AF] !border-2 !border-white"
      />
    </div>
  );
}

function SubToolNode({ data }: NodeProps<Node<WorkflowNodeData>>) {
  const Icon = ICON_MAP[data.icon ?? 'model'] ?? Cpu;
  return (
    <div className="flex flex-col items-center">
      <div className="relative flex h-10 w-10 items-center justify-center rounded-[5px] border border-[#6EC2F7] bg-white text-[#0060AF] shadow-2xs hover:border-[#0060AF] transition-colors">
        <Handle
          type="target"
          position={Position.Top}
          className="!h-2 !w-2 !rounded-[2px] !rotate-45 !bg-[#27A4F2] !border !border-white"
        />
        <Icon className="h-4 w-4" />
      </div>
      <p className="mt-1.5 text-[11px] font-semibold text-[#0060AF] text-center leading-tight whitespace-nowrap">
        {data.label}
      </p>
    </div>
  );
}

function BranchNode({ data }: NodeProps<Node<WorkflowNodeData>>) {
  return (
    <div className="relative flex items-center gap-2 rounded-[5px] border border-[#6EC2F7] bg-[#CFEBFC]/45 px-3 py-2.5 shadow-2xs min-w-[132px]">
      <Handle
        type="target"
        position={Position.Left}
        className="!h-2.5 !w-2.5 !bg-[#0060AF] !border-2 !border-white"
      />
      <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-[5px] bg-[#0060AF] text-white">
        <GitBranch className="h-3.5 w-3.5" />
      </div>
      <div className="min-w-0">
        <p className="text-[11px] font-bold text-[#0060AF] leading-tight">{data.label}</p>
        {data.subtitle && (
          <p className="text-[9px] text-[#52718a] leading-tight mt-0.5">{data.subtitle}</p>
        )}
      </div>
      <Handle
        id="true"
        type="source"
        position={Position.Right}
        style={{ top: '32%' }}
        className="!h-2.5 !w-2.5 !bg-emerald-500 !border-2 !border-white"
      />
      <Handle
        id="false"
        type="source"
        position={Position.Right}
        style={{ top: '70%' }}
        className="!h-2.5 !w-2.5 !bg-amber-500 !border-2 !border-white"
      />
    </div>
  );
}

function ActionNode({ data }: NodeProps<Node<WorkflowNodeData>>) {
  const Icon = ICON_MAP[data.icon ?? 'publish'] ?? Send;
  return (
    <div className="relative flex items-center gap-2.5 rounded-[5px] border border-[#9FD7F9] bg-white px-3 py-2 shadow-xs min-w-[162px]">
      <Handle
        type="target"
        position={Position.Left}
        className="!h-2.5 !w-2.5 !bg-[#0060AF] !border-2 !border-white"
      />
      <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-[5px] bg-[#CFEBFC] text-[#0060AF]">
        <Icon className="h-3.5 w-3.5" />
      </div>
      <div className="min-w-0">
        <p className="text-[11px] font-bold text-[#0f2537] leading-tight">{data.label}</p>
        {data.subtitle && (
          <p className="text-[9px] text-[#52718a] leading-tight mt-0.5">{data.subtitle}</p>
        )}
      </div>
      {data.icon === 'publish' && (
        <Handle
          type="source"
          position={Position.Right}
          className="!h-2.5 !w-2.5 !bg-[#27A4F2] !border-2 !border-white"
        />
      )}
    </div>
  );
}

const NODE_TYPES = {
  trigger: TriggerNode,
  agent: AgentNode,
  subTool: SubToolNode,
  branch: BranchNode,
  action: ActionNode,
};

export interface AuraWorkflowCanvasProps {
  compact?: boolean;
  isRunning?: boolean;
  campaignLabel?: string;
  className?: string;
}

export function AuraWorkflowCanvas({
  compact = false,
  isRunning = true,
  campaignLabel = 'Lịch chạy / Từ khóa',
  className,
}: AuraWorkflowCanvasProps) {
  const [selectedNode, setSelectedNode] = useState<WorkflowNodeData | null>(null);

  const nodes: Node<WorkflowNodeData>[] = useMemo(
    () => [
      {
        id: 'trigger',
        type: 'trigger',
        position: { x: 10, y: 65 },
        data: {
          label: campaignLabel,
          subtitle: 'Cron / Bulk Queue',
          icon: 'trigger',
          active: isRunning,
          configHref: '/settings/schedules',
          detailText: 'Tự động kích hoạt theo lịch định kỳ hoặc lô từ khóa từ Topic Cluster / CSV.',
        },
      },
      {
        id: 'agent',
        type: 'agent',
        position: { x: 230, y: 50 },
        data: {
          label: 'AuraSEO AI Agent',
          subtitle: 'Hybrid Writer & Chống bịa 3 lớp',
          active: isRunning,
          configHref: '/chatbot',
          detailText: 'Điều phối nghiên cứu SERP, dàn ý, viết bài chuyên sâu và kiểm duyệt sự thật.',
        },
      },
      {
        id: 'sub-model',
        type: 'subTool',
        position: { x: 162, y: 185 },
        data: {
          label: 'GPT-4.1 / Gemini',
          icon: 'model',
          configHref: '/settings/ai-providers',
          detailText: 'Phân vai thông minh: Gemini 2.5 Flash nghiên cứu + GPT-4.1 mini/Pillar viết bài.',
        },
      },
      {
        id: 'sub-brand',
        type: 'subTool',
        position: { x: 266, y: 185 },
        data: {
          label: 'Kho kiến thức',
          icon: 'brand',
          configHref: '/brand-knowledge',
          detailText: 'Nạp Hồ sơ doanh nghiệp, USP, văn phong mẫu (Style Blueprint) & Internal Links.',
        },
      },
      {
        id: 'sub-serp',
        type: 'subTool',
        position: { x: 364, y: 185 },
        data: {
          label: 'Top 10 SERP',
          icon: 'serp',
          configHref: '/competitor/serp',
          detailText: 'Phân tích Top 10 đối thủ Google & tìm thêm nguồn độc lập tạo Grounded Fact Sheet chống bịa.',
        },
      },
      {
        id: 'sub-img',
        type: 'subTool',
        position: { x: 454, y: 185 },
        data: {
          label: 'Ảnh Stock 0đ',
          icon: 'image',
          configHref: '/settings/ai-providers',
          detailText: 'Tự động tìm ảnh Pexels/Unsplash/Wikimedia miễn phí, nén WebP <150KB kèm ALT chuẩn SEO.',
        },
      },
      {
        id: 'branch',
        type: 'branch',
        position: { x: 528, y: 65 },
        data: {
          label: 'SEO >= 85?',
          subtitle: '100 tiêu chí',
          configHref: '/articles',
          detailText: 'Chấm điểm kỹ thuật SEO On-Page 100 tiêu chí thuần PHP (0 credit).',
        },
      },
      {
        id: 'publish',
        type: 'action',
        position: { x: 720, y: 34 },
        data: {
          label: 'Xuất bản đa kênh',
          subtitle: 'WP · Shopify · Haravan',
          icon: 'publish',
          configHref: '/multi-channel',
          detailText: 'Xuất bản 1-click lên 7 nền tảng: WordPress, WP.com, Ghost, Webflow, Shopify, Haravan, Webhook.',
        },
      },
      {
        id: 'autofix',
        type: 'action',
        position: { x: 720, y: 118 },
        data: {
          label: 'Auto-Fix SEO',
          subtitle: 'Heading · LSI · SILO',
          icon: 'autofix',
          configHref: '/articles',
          detailText: 'Tự động tối ưu lại mật độ từ khóa, heading và liên kết nội bộ khi điểm dưới ngưỡng.',
        },
      },
      {
        id: 'monitor',
        type: 'action',
        position: { x: 930, y: 34 },
        data: {
          label: 'GSC/GA4 & Rank',
          subtitle: 'Đo lường & Làm mới',
          icon: 'monitor',
          configHref: '/analytics',
          detailText: 'Theo dõi thứ hạng, Clicks/Impressions GSC & GA4 để phát hiện cơ hội làm mới bài viết.',
        },
      },
    ],
    [campaignLabel, isRunning]
  );

  const edges: Edge[] = useMemo(
    () => [
      {
        id: 'e-trigger-agent',
        source: 'trigger',
        target: 'agent',
        animated: isRunning,
        style: { stroke: '#0060AF', strokeWidth: 2 },
      },
      {
        id: 'e-agent-model',
        source: 'agent',
        sourceHandle: 'model',
        target: 'sub-model',
        animated: isRunning,
        style: { stroke: '#27A4F2', strokeWidth: 1.5, strokeDasharray: '4 4' },
      },
      {
        id: 'e-agent-brand',
        source: 'agent',
        sourceHandle: 'brand',
        target: 'sub-brand',
        animated: isRunning,
        style: { stroke: '#27A4F2', strokeWidth: 1.5, strokeDasharray: '4 4' },
      },
      {
        id: 'e-agent-serp',
        source: 'agent',
        sourceHandle: 'serp',
        target: 'sub-serp',
        animated: isRunning,
        style: { stroke: '#27A4F2', strokeWidth: 1.5, strokeDasharray: '4 4' },
      },
      {
        id: 'e-agent-img',
        source: 'agent',
        sourceHandle: 'image',
        target: 'sub-img',
        animated: isRunning,
        style: { stroke: '#27A4F2', strokeWidth: 1.5, strokeDasharray: '4 4' },
      },
      {
        id: 'e-agent-branch',
        source: 'agent',
        sourceHandle: 'out',
        target: 'branch',
        animated: isRunning,
        style: { stroke: '#0060AF', strokeWidth: 2 },
      },
      {
        id: 'e-branch-publish',
        source: 'branch',
        sourceHandle: 'true',
        target: 'publish',
        label: 'Đạt',
        labelStyle: { fontSize: 10, fontWeight: 700, fill: '#059669' },
        labelBgStyle: { fill: '#ecfdf5', fillOpacity: 0.9 },
        animated: isRunning,
        style: { stroke: '#10b981', strokeWidth: 2 },
      },
      {
        id: 'e-branch-autofix',
        source: 'branch',
        sourceHandle: 'false',
        target: 'autofix',
        label: 'Tối ưu',
        labelStyle: { fontSize: 10, fontWeight: 700, fill: '#d97706' },
        labelBgStyle: { fill: '#fffbeb', fillOpacity: 0.9 },
        animated: isRunning,
        style: { stroke: '#f59e0b', strokeWidth: 1.8, strokeDasharray: '4 3' },
      },
      {
        id: 'e-publish-monitor',
        source: 'publish',
        target: 'monitor',
        animated: isRunning,
        style: { stroke: '#27A4F2', strokeWidth: 2 },
      },
    ],
    [isRunning]
  );

  return (
    <div className="space-y-2">
      <div
        className={cn(
          'w-full rounded-[5px] border border-[#9FD7F9]/80 bg-[#f8fcff] overflow-hidden',
          compact ? 'h-[245px] pointer-events-none select-none' : 'h-[450px]',
          className
        )}
      >
        <ReactFlow
          nodes={nodes}
          edges={edges}
          nodeTypes={NODE_TYPES}
          fitView
          fitViewOptions={{ padding: compact ? 0.25 : 0.2, maxZoom: compact ? 0.8 : 1.1 }}
          proOptions={{ hideAttribution: true }}
          nodesDraggable={!compact}
          nodesConnectable={false}
          elementsSelectable={!compact}
          zoomOnScroll={!compact}
          zoomOnPinch={!compact}
          zoomOnDoubleClick={!compact}
          panOnDrag={!compact}
          preventScrolling={!compact}
          onNodeClick={(_, node) => {
            if (!compact) setSelectedNode(node.data as WorkflowNodeData);
          }}
          minZoom={0.4}
          maxZoom={1.35}
        >
          <Background
            variant={BackgroundVariant.Dots}
            gap={16}
            size={1.2}
            color="#9FD7F9"
          />
          {!compact && <Controls showInteractive={false} />}
        </ReactFlow>
      </div>

      {/* Node Inspector Bar when a node is clicked in full mode */}
      {!compact && selectedNode && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[5px] border border-[#9FD7F9] bg-[#f5faff] px-4 py-2.5 text-xs">
          <div className="min-w-0 flex-1">
            <span className="font-bold text-[#0060AF]">{selectedNode.label}: </span>
            <span className="text-[#334e68]">{selectedNode.detailText}</span>
          </div>
          <div className="flex items-center gap-2 shrink-0">
            {selectedNode.configHref && (
              <Link
                href={selectedNode.configHref}
                className="inline-flex items-center gap-1 rounded-[5px] bg-[#0060AF] px-3 py-1 text-[11px] font-semibold text-white hover:bg-[#005299]"
              >
                <span>Mở cấu hình</span>
                <ArrowUpRight className="h-3 w-3" />
              </Link>
            )}
            <button
              type="button"
              onClick={() => setSelectedNode(null)}
              className="rounded-[5px] p-1 text-[#52718a] hover:bg-[#CFEBFC]/50 cursor-pointer"
            >
              <X className="h-3.5 w-3.5" />
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
