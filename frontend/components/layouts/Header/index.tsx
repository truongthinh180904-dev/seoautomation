'use client';

import React, { useState } from 'react';
import {
  Menu,
  Search,
  HelpCircle,
  Settings,
  Bell,
  LayoutGrid,
  UserCircle,
  Shield,
  CreditCard,
  LogOut,
  FileText,
  Key,
  Layers,
  Sparkles,
  BotMessageSquare,
  BarChart3,
  TrendingUp,
  Globe,
  PanelLeftOpen,
} from 'lucide-react';
import { Sheet, SheetContent, SheetTrigger, SheetTitle } from '@/components/ui/sheet';
import { Sidebar } from '../Sidebar';
import { useAuth } from '@/hooks/useAuth';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useAuthStore } from '@/stores/authStore';

interface HeaderProps {
  isSidebarCollapsed?: boolean;
  onToggleSidebar?: () => void;
}

export function Header({ isSidebarCollapsed = false, onToggleSidebar }: HeaderProps) {
  const { logout, isLoggingOut } = useAuth();
  const user = useAuthStore((state) => state.user);
  const router = useRouter();
  const [searchQuery, setSearchQuery] = useState('');

  const isSuperAdmin =
    user?.role === 'super_admin' ||
    Boolean((user as { is_platform_admin?: boolean } | null)?.is_platform_admin);

  const getInitials = (name: string) => {
    return name
      .split(' ')
      .map((n) => n[0])
      .join('')
      .toUpperCase()
      .substring(0, 2);
  };

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (searchQuery.trim()) {
      router.push(`/articles?search=${encodeURIComponent(searchQuery.trim())}`);
    }
  };

  // 9-dot app grid shortcuts
  const appShortcuts = [
    { title: 'Bài viết SEO', href: '/articles', icon: FileText, color: 'text-blue-600 bg-blue-50' },
    { title: 'Từ khóa', href: '/keywords', icon: Key, color: 'text-emerald-600 bg-emerald-50' },
    { title: 'Trợ lý AI', href: '/chatbot', icon: BotMessageSquare, color: 'text-purple-600 bg-purple-50' },
    { title: 'Sản xuất loạt', href: '/bulk-generator', icon: Layers, color: 'text-amber-600 bg-amber-50' },
    { title: 'Thứ hạng', href: '/rank-tracker', icon: TrendingUp, color: 'text-rose-600 bg-rose-50' },
    { title: 'Phân tích', href: '/analytics', icon: BarChart3, color: 'text-cyan-600 bg-cyan-50' },
    { title: 'WordPress', href: '/wordpress', icon: Globe, color: 'text-blue-700 bg-blue-50' },
    { title: 'Ví Credit', href: '/settings/subscription', icon: CreditCard, color: 'text-indigo-600 bg-indigo-50' },
    { title: 'Cài đặt', href: '/settings', icon: Settings, color: 'text-slate-600 bg-slate-100' },
  ];

  return (
    <header className="sticky top-0 z-30 flex h-16 w-full items-center justify-between bg-white/95 backdrop-blur-md px-4 md:px-6 border-b border-slate-100 shadow-2xs font-sans">
      {/* Left: Mobile trigger & Desktop Expand button */}
      <div className="flex items-center gap-3">
        {/* Mobile Hamburger */}
        <div className="flex items-center md:hidden">
          <Sheet>
            <SheetTrigger className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 cursor-pointer">
              <Menu className="h-5 w-5" />
              <span className="sr-only">Mở menu</span>
            </SheetTrigger>
            <SheetContent side="left" className="w-68 p-0 border-r-slate-200 bg-white">
              <SheetTitle className="sr-only">Menu Điều Hướng</SheetTitle>
              <div className="h-full overflow-y-auto">
                <Sidebar />
              </div>
            </SheetContent>
          </Sheet>
        </div>

        {/* Desktop Expand Sidebar Button (when collapsed) */}
        {isSidebarCollapsed && onToggleSidebar && (
          <button
            type="button"
            onClick={onToggleSidebar}
            className="hidden md:inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-2xs transition-colors"
            title="Mở menu Workspace"
          >
            <PanelLeftOpen className="h-4 w-4 text-blue-600" />
            <span>Workspace</span>
          </button>
        )}
      </div>

      {/* Center: Search Bar matching Google Workspace Style */}
      <div className="flex-1 max-w-2xl px-2 md:px-6">
        <form onSubmit={handleSearchSubmit} className="relative w-full">
          <div className="relative flex items-center">
            <Search className="absolute left-4 h-4 w-4 text-slate-400 pointer-events-none" />
            <input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Tìm kiếm tệp, email, sự kiện..."
              className="w-full h-11 pl-11 pr-4 rounded-full bg-[#edf2fa] hover:bg-[#e4ebf7] focus:bg-white focus:ring-2 focus:ring-blue-500/30 focus:border-blue-400 border border-transparent text-sm text-slate-800 placeholder:text-slate-500 transition-all outline-hidden shadow-2xs"
            />
          </div>
        </form>
      </div>

      {/* Right Action Icons matching reference screenshot */}
      <div className="flex items-center gap-1 sm:gap-2">
        {/* Help Icon */}
        <Link
          href="/chatbot"
          className="flex h-10 w-10 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition-colors"
          title="Trợ giúp & Hỗ trợ"
        >
          <HelpCircle className="h-5 w-5" />
        </Link>

        {/* Settings Icon */}
        <Link
          href="/settings"
          className="flex h-10 w-10 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition-colors"
          title="Cài đặt hệ thống"
        >
          <Settings className="h-5 w-5" />
        </Link>

        {/* Notifications Icon with Badge */}
        <Link
          href="/notifications"
          className="relative flex h-10 w-10 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition-colors"
          title="Thông báo"
        >
          <Bell className="h-5 w-5" />
          <span className="absolute top-2.5 right-2.5 h-2 w-2 rounded-full bg-blue-600 ring-2 ring-white" />
        </Link>

        {/* 9-dot Grid / Google-style App Launcher */}
        <DropdownMenu>
          <DropdownMenuTrigger className="flex h-10 w-10 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition-colors outline-hidden cursor-pointer">
            <LayoutGrid className="h-5 w-5" />
          </DropdownMenuTrigger>
          <DropdownMenuContent className="w-72 p-3 rounded-2xl border-slate-200 shadow-xl" align="end">
            <DropdownMenuLabel className="text-xs font-bold text-slate-500 uppercase tracking-wider px-2 pb-2">
              Ứng dụng & Công cụ SEO
            </DropdownMenuLabel>
            <div className="grid grid-cols-3 gap-2">
              {appShortcuts.map((app) => {
                const Icon = app.icon;
                return (
                  <Link
                    key={app.title}
                    href={app.href}
                    className="flex flex-col items-center justify-center p-2.5 rounded-xl hover:bg-slate-100 transition-all text-center group"
                  >
                    <div className={`flex h-10 w-10 items-center justify-center rounded-xl mb-1.5 ${app.color} transition-transform group-hover:scale-110 shadow-2xs`}>
                      <Icon className="h-5 w-5" />
                    </div>
                    <span className="text-[11px] font-semibold text-slate-700 leading-tight">
                      {app.title}
                    </span>
                  </Link>
                );
              })}
            </div>
          </DropdownMenuContent>
        </DropdownMenu>

        {/* User Profile Avatar Dropdown */}
        <DropdownMenu>
          <DropdownMenuTrigger className="ml-1 outline-hidden cursor-pointer group">
            <Avatar className="h-9 w-9 ring-2 ring-transparent group-hover:ring-blue-400/40 transition-all shadow-2xs">
              <AvatarImage src={user?.avatar_url || ''} alt={user?.name || 'Mai'} />
              <AvatarFallback className="bg-gradient-to-tr from-blue-600 to-indigo-600 text-white text-xs font-bold">
                {user?.name ? getInitials(user.name) : 'M'}
              </AvatarFallback>
            </Avatar>
          </DropdownMenuTrigger>
          <DropdownMenuContent className="w-60 rounded-2xl border-slate-200 shadow-xl" align="end">
            <DropdownMenuLabel className="font-normal p-3">
              <div className="flex flex-col space-y-1">
                <p className="text-sm font-bold text-slate-900 leading-none">
                  {user?.name || 'Mai (Nha Khoa Smile)'}
                </p>
                <p className="text-xs text-slate-500 leading-none mt-1">
                  {user?.email || 'admin@example.com'}
                </p>
              </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuItem className="p-0">
              <Link
                href="/settings/subscription"
                className="flex items-center gap-2.5 px-3 py-2 w-full cursor-pointer text-xs font-medium text-slate-700 hover:text-blue-600"
              >
                <CreditCard className="w-4 h-4 text-blue-600" />
                <span>Ví Credit & Gói cước</span>
              </Link>
            </DropdownMenuItem>
            {isSuperAdmin && (
              <DropdownMenuItem className="p-0">
                <Link
                  href="/admin"
                  className="flex items-center gap-2.5 px-3 py-2 w-full text-blue-700 cursor-pointer text-xs font-bold"
                >
                  <Shield className="w-4 h-4" />
                  <span>Trang Quản trị Admin</span>
                </Link>
              </DropdownMenuItem>
            )}
            <DropdownMenuSeparator />
            <DropdownMenuItem
              onClick={() => logout()}
              disabled={isLoggingOut}
              className="text-rose-600 cursor-pointer focus:text-rose-600 flex items-center gap-2.5 px-3 py-2 text-xs font-semibold"
            >
              <LogOut className="w-4 h-4" />
              <span>Đăng xuất</span>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </header>
  );
}
