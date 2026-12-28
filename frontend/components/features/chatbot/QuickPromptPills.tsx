'use client';

import React from 'react';
import {
  Search,
  TrendingUp,
  PenTool,
  Link as LinkIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';

export interface QuickPromptItem {
  id: string;
  title: string;
  prompt: string;
  icon: React.ElementType;
  badge?: string;
}

const DEFAULT_PROMPTS: QuickPromptItem[] = [
  {
    id: 'seo_writing',
    title: 'Viết bài SEO',
    prompt: 'Viết bài chuẩn SEO về: ',
    icon: PenTool,
    badge: 'Sonnet',
  },
  {
    id: 'gsc_ga4_analysis',
    title: 'Phân tích GSC / GA4',
    prompt: 'Phân tích dữ liệu GSC & GA4 tuần này, bài nào đang tăng/tụt và nên làm gì tiếp?',
    icon: TrendingUp,
    badge: 'Data',
  },
  {
    id: 'internal_linking',
    title: 'Tối ưu bài & Link',
    prompt: 'Xem các đề xuất tối ưu bài viết và đẩy Internal Links của Aura',
    icon: LinkIcon,
    badge: 'Aura',
  },
  {
    id: 'keyword_research',
    title: 'Nghiên cứu từ khóa',
    prompt: 'Nghiên cứu từ khóa tiềm năng về chủ đề: ',
    icon: Search,
  },
];

interface QuickPromptPillsProps {
  onSelectPrompt: (promptText: string) => void;
  className?: string;
  compact?: boolean;
}

export function QuickPromptPills({
  onSelectPrompt,
  className,
  compact = false,
}: QuickPromptPillsProps) {
  return (
    <div className={cn('w-full', className)}>
      <div className="flex items-center gap-1.5 overflow-x-auto pb-1.5 no-scrollbar scroll-smooth">
        {DEFAULT_PROMPTS.map((item) => {
          const Icon = item.icon;
          return (
            <button
              key={item.id}
              type="button"
              onClick={() => onSelectPrompt(item.prompt)}
              className={cn(
                'group inline-flex shrink-0 items-center gap-1.5 rounded-full border border-[#E8EDF3] bg-white px-2.5 py-1 text-xs font-medium text-[#172B4D] transition-all duration-150 hover:border-[#2583E9]/40 hover:bg-[#EAF3FF] hover:text-[#2583E9] active:scale-95 cursor-pointer',
                compact && 'px-2.5 py-0.5 text-[11px]'
              )}
            >
              <Icon className="h-3.5 w-3.5 text-[#667085] transition-colors group-hover:text-[#2583E9]" />
              <span>{item.title}</span>
              {item.badge && !compact && (
                <span className="rounded-full bg-[#F8FAFC] px-1.5 py-0.2 text-[10px] text-[#667085] group-hover:bg-white group-hover:text-[#2583E9]">
                  {item.badge}
                </span>
              )}
            </button>
          );
        })}
      </div>
    </div>
  );
}
