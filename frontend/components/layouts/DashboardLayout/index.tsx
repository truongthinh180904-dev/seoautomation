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
        'flex flex-col bg-[#f5faff] text-[#0f2537] antialiased',
        isFixedViewportPage ? 'h-screen max-h-screen overflow-hidden' : 'min-h-screen'
      )}
    >
      <div className={cn('flex flex-1', isFixedViewportPage && 'min-h-0 overflow-hidden')}>
        {/* Left Sidebar: Full 256px or Mini Icon-Rail 68px when collapsed */}
        <aside
          className={cn(
            'hidden flex-col border-r border-[#CFEBFC] bg-white transition-all duration-200 md:flex shrink-0 sticky top-0 h-screen max-h-screen overflow-hidden',
            isSidebarCollapsed ? 'w-[68px]' : 'w-64'
          )}
        >
          <div className="flex-1 min-h-0 overflow-y-auto [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
            <Sidebar
              collapsed={isSidebarCollapsed}
              onCollapse={() => setIsSidebarCollapsed((prev) => !prev)}
            />
          </div>
        </aside>

        {/* Main Content Area */}
        <main
          className={cn(
            'flex w-full flex-col flex-1 min-w-0 bg-[#f5faff]',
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
