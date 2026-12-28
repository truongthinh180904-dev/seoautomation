'use client';

import React from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { FileText, Layers, Link2, Send } from 'lucide-react';
import { cn } from '@/lib/utils';

const TABS = [
  { href: '/articles', label: 'Kho bài viết', icon: FileText, exact: true },
  { href: '/bulk-generator', label: 'Lịch tự động & Hàng loạt', icon: Layers, exact: false },
  { href: '/internal-links', label: 'Mạng lưới Link (Internal & External)', icon: Link2, exact: false },
  { href: '/multi-channel', label: 'Kênh xuất bản', icon: Send, exact: false },
];

export function ProductionSectionTabs() {
  const pathname = usePathname();

  return (
    <div className="flex items-center gap-1 overflow-x-auto rounded-[12px] border border-[#E8EDF3] bg-white p-1.5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
      {TABS.map((tab) => {
        const Icon = tab.icon;
        const active = tab.exact ? pathname === tab.href : pathname.startsWith(tab.href);
        return (
          <Link
            key={tab.href}
            href={tab.href}
            className={cn(
              'inline-flex items-center gap-1.5 whitespace-nowrap rounded-[9px] px-3 py-1.5 text-xs font-medium transition-colors',
              active
                ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
            )}
          >
            <Icon className="h-3.5 w-3.5" />
            <span>{tab.label}</span>
          </Link>
        );
      })}
    </div>
  );
}
