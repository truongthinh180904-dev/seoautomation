'use client';

import React, { ReactNode, useState } from 'react';
import { Sidebar } from '../Sidebar';
import { Header } from '../Header';
import { usePathname } from 'next/navigation';
import { cn } from '@/lib/utils';

interface DashboardLayoutProps {
  children: ReactNode;
}

export function DashboardLayout({ children }: DashboardLayoutProps) {
  const [isSidebarCollapsed, setIsSidebarCollapsed] = useState(false);
  const pathname = usePathname();
  const isFixedViewportPage = pathname?.startsWith('/chatbot');

  return (
    <div
      className={cn(
        'flex flex-col bg-[#f0f4f9] text-slate-800 antialiased',
        isFixedViewportPage ? 'h-screen max-h-screen overflow-hidden' : 'min-h-screen'
      )}
    >
      <div className={cn('flex flex-1', isFixedViewportPage && 'min-h-0 overflow-hidden')}>
        {/* Left Sidebar: Nền trắng thuần (bg-white) & Ẩn thanh cuộn (scrollbar-none) */}
        <aside
          className={cn(
            'hidden flex-col border-r border-slate-200/80 bg-white transition-all duration-200 md:flex shrink-0 sticky top-0 h-screen max-h-screen overflow-hidden',
            isSidebarCollapsed ? 'w-0 overflow-hidden border-r-0' : 'w-64'
          )}
        >
          <div className="flex-1 min-h-0 overflow-y-auto [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
            <Sidebar onCollapse={() => setIsSidebarCollapsed(true)} />
          </div>
        </aside>

        {/* Main Content Area */}
        <main
          className={cn(
            'flex w-full flex-col flex-1 min-w-0 bg-[#f0f4f9]',
            isFixedViewportPage && 'h-screen max-h-screen overflow-hidden'
          )}
        >
          <Header
            isSidebarCollapsed={isSidebarCollapsed}
            onToggleSidebar={() => setIsSidebarCollapsed(!isSidebarCollapsed)}
          />
          <div
            className={cn(
              'flex-1',
              isFixedViewportPage
                ? 'flex flex-col min-h-0 overflow-hidden p-2 md:p-4'
                : 'p-4 md:p-6 lg:p-7'
            )}
          >
            {children}
          </div>
        </main>
      </div>
    </div>
  );
}
