"use client";

import React from 'react';
import { Clock, CheckCircle2, XCircle, Send, type LucideIcon } from 'lucide-react';

interface TimelineEvent {
  id: string;
  status: string;
  user: string;
  timestamp: string;
  note?: string;
}

interface ArticleTimelineProps {
  events: TimelineEvent[];
}

const STATUS_ICONS: Record<string, LucideIcon> = {
  draft: Clock,
  review: Clock,
  approved: CheckCircle2,
  rejected: XCircle,
  publishing: Send,
  published: CheckCircle2,
};

const STATUS_COLORS: Record<string, string> = {
  draft: 'text-[#667085] bg-[#F8FAFC] border border-[#E8EDF3]',
  review: 'text-[#2583E9] bg-[#EAF3FF]',
  approved: 'text-[#16A36A] bg-[#ECFDF5]',
  rejected: 'text-[#E35D5B] bg-[#FEF2F2]',
  publishing: 'text-[#3895E8] bg-[#EAF3FF]',
  published: 'text-[#16A36A] bg-[#ECFDF5]',
};

export default function ArticleTimeline({ events }: ArticleTimelineProps) {
  return (
    <div className="bg-white rounded-[14px] border border-[#E8EDF3] shadow-[0_1px_2px_rgba(16,24,40,0.03)] p-5">
      <h3 className="font-semibold text-[15px] text-[#172B4D] mb-5">Activity Timeline</h3>
      
      <div className="space-y-5 relative before:absolute before:left-4 before:top-2 before:bottom-2 before:w-px before:bg-[#E8EDF3]">
        {events.map((event) => {
          const Icon = STATUS_ICONS[event.status] || Clock;
          const colorClass = STATUS_COLORS[event.status] || 'text-[#667085] bg-[#F8FAFC]';
          
          return (
            <div key={event.id} className="relative pl-10">
              <div className={`absolute left-0 top-0.5 w-8 h-8 rounded-full flex items-center justify-center z-10 ${colorClass}`}>
                <Icon className="w-4 h-4" />
              </div>
              
              <div>
                <div className="flex items-center justify-between gap-2 mb-1">
                  <span className="text-xs font-semibold text-[#172B4D] uppercase tracking-tight">
                    {event.status.replace('_', ' ')}
                  </span>
                  <span className="text-[11px] font-medium text-[#98A2B3]">
                    {event.timestamp}
                  </span>
                </div>
                
                <div className="text-xs text-[#667085]">
                  By <span className="font-medium text-[#172B4D]">{event.user}</span>
                </div>
                
                {event.note && (
                  <div className="mt-2 text-xs text-[#667085] bg-[#F8FAFC] rounded-[9px] p-2.5 border border-[#E8EDF3] italic">
                    &quot;{event.note}&quot;
                  </div>
                )}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
