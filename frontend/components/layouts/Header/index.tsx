'use client';

import React, { useEffect, useMemo, useState } from 'react';
import {
  Menu,
  Search,
  Settings,
  Bell,
  Shield,
  CreditCard,
  LogOut,
  FileText,
  Key,
  Layers,
  BotMessageSquare,
  BarChart3,
  TrendingUp,
  Send,
  PanelLeftOpen,
  BookOpen,
  Cpu,
  Calendar,
  ChevronRight,
  Sparkles,
} from 'lucide-react';
import { Sheet, SheetContent, SheetTrigger, SheetTitle } from '@/components/ui/sheet';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Sidebar } from '../Sidebar';
import { useAuth } from '@/hooks/useAuth';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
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

const ROUTE_TITLES: Record<string, string> = {
  '/dashboard': 'Tổng quan',
  '/articles': 'Kho nội dung',
  '/chatbot': 'Trợ lý AI Aura',
  '/analytics': 'SEO & Phân tích',
  '/multi-channel': 'Xuất bản đa kênh',
  '/wordpress': 'Xuất bản đa kênh',
  '/bulk-generator': 'Sản xuất hàng loạt',
  '/brand-knowledge': 'Hồ sơ & Kiến thức',
  '/keywords': 'Từ khóa mục tiêu',
  '/keywords/research': 'Khám phá từ khóa',
  '/keywords/clusters': 'Cụm chủ đề',
  '/competitor/serp': 'Đối thủ Top 3 SERP',
  '/campaigns': 'Chiến dịch SEO',
  '/internal-links': 'Liên kết nội bộ',
  '/rank-tracker': 'Theo dõi thứ hạng',
  '/queue': 'Hàng đợi tác vụ',
  '/websites': 'Quản lý Websites',
  '/settings': 'Cài đặt chung',
  '/settings/ai-providers': 'Cấu hình AI & API Keys',
  '/settings/schedules': 'Lịch chạy tự động',
  '/settings/subscription': 'Gói dịch vụ & Ví Credit',
  '/notifications': 'Thông báo',
};

const COMMAND_ITEMS = [
  { title: 'Tạo bài viết mới bằng Trợ lý AI Aura', href: '/chatbot', icon: BotMessageSquare, group: 'Thao tác nhanh' },
  { title: 'Sản xuất bài viết hàng loạt', href: '/bulk-generator', icon: Layers, group: 'Thao tác nhanh' },
  { title: 'Kết nối kênh xuất bản đa nền tảng', href: '/multi-channel', icon: Send, group: 'Thao tác nhanh' },
  { title: 'Quét website & tạo Hồ sơ thương hiệu', href: '/brand-knowledge', icon: BookOpen, group: 'Thao tác nhanh' },
  { title: 'Tổng quan bảng điều khiển', href: '/dashboard', icon: Sparkles, group: 'Điều hướng' },
  { title: 'Kho bài viết SEO', href: '/articles', icon: FileText, group: 'Điều hướng' },
  { title: 'Quản lý từ khóa', href: '/keywords', icon: Key, group: 'Điều hướng' },
  { title: 'Thống kê GSC & GA4', href: '/analytics', icon: BarChart3, group: 'Điều hướng' },
  { title: 'Theo dõi thứ hạng từ khóa', href: '/rank-tracker', icon: TrendingUp, group: 'Điều hướng' },
  { title: 'Lịch chạy tự động', href: '/settings/schedules', icon: Calendar, group: 'Điều hướng' },
  { title: 'Cấu hình AI & API Keys', href: '/settings/ai-providers', icon: Cpu, group: 'Hệ thống' },
  { title: 'Gói dịch vụ & Ví Credit', href: '/settings/subscription', icon: CreditCard, group: 'Hệ thống' },
  { title: 'Cài đặt chung', href: '/settings', icon: Settings, group: 'Hệ thống' },
];

export function Header({ isSidebarCollapsed = false, onToggleSidebar }: HeaderProps) {
  const { logout, isLoggingOut } = useAuth();
  const user = useAuthStore((state) => state.user);
  const router = useRouter();
  const pathname = usePathname();
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [commandQuery, setCommandQuery] = useState('');

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setPaletteOpen((prev) => !prev);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);

  const isSuperAdmin =
    user?.role === 'super_admin' ||
    Boolean((user as { is_platform_admin?: boolean } | null)?.is_platform_admin);

  const pageTitle = useMemo(() => {
    if (ROUTE_TITLES[pathname]) return ROUTE_TITLES[pathname];
    const match = Object.keys(ROUTE_TITLES)
      .sort((a, b) => b.length - a.length)
      .find((key) => pathname.startsWith(`${key}/`));
    return match ? ROUTE_TITLES[match] : 'Tổng quan';
  }, [pathname]);

  const filteredCommands = useMemo(() => {
    const q = commandQuery.trim().toLowerCase();
    if (!q) return COMMAND_ITEMS;
    return COMMAND_ITEMS.filter(
      (item) =>
        item.title.toLowerCase().includes(q) ||
        item.group.toLowerCase().includes(q) ||
        item.href.toLowerCase().includes(q)
    );
  }, [commandQuery]);

  const getInitials = (name: string) =>
    name
      .split(' ')
      .map((n) => n[0])
      .join('')
      .toUpperCase()
      .substring(0, 2);

  const handleSelectCommand = (href: string) => {
    setPaletteOpen(false);
    setCommandQuery('');
    router.push(href);
  };

  const handleSearchArticles = () => {
    const q = commandQuery.trim();
    if (!q) return;
    setPaletteOpen(false);
    setCommandQuery('');
    router.push(`/articles?search=${encodeURIComponent(q)}`);
  };

  return (
    <>
      <header className="sticky top-0 z-30 flex h-14 w-full items-center justify-between gap-3 bg-white/90 backdrop-blur-md px-4 md:px-6 border-b border-[#CFEBFC] font-sans">
        {/* Left: Mobile trigger, Collapse restore & Breadcrumb */}
        <div className="flex items-center gap-2.5 min-w-0">
          <div className="flex items-center md:hidden">
            <Sheet>
              <SheetTrigger className="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#9FD7F9] bg-[#CFEBFC]/30 text-[#0b5fa5] hover:bg-[#CFEBFC]/60 cursor-pointer">
                <Menu className="h-4 w-4" />
                <span className="sr-only">Mở menu</span>
              </SheetTrigger>
              <SheetContent side="left" className="w-64 p-0 border-r-[#CFEBFC] bg-white">
                <SheetTitle className="sr-only">Menu Điều Hướng</SheetTitle>
                <div className="h-full overflow-y-auto">
                  <Sidebar />
                </div>
              </SheetContent>
            </Sheet>
          </div>

          {isSidebarCollapsed && onToggleSidebar && (
            <button
              type="button"
              onClick={onToggleSidebar}
              className="hidden md:inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#9FD7F9] bg-[#CFEBFC]/30 text-[#27A4F2] hover:bg-[#CFEBFC]/60 transition-colors cursor-pointer"
              title="Mở thanh bên"
            >
              <PanelLeftOpen className="h-4 w-4" />
            </button>
          )}

          {/* AuraSEO Breadcrumb */}
          <nav className="flex items-center gap-1.5 text-xs text-[#52718a] truncate">
            <Link
              href="/dashboard"
              className="font-bold text-[#0060AF] hover:text-[#27A4F2] transition-colors hidden sm:inline"
            >
              AuraSEO
            </Link>
            <ChevronRight className="h-3.5 w-3.5 text-[#9FD7F9] hidden sm:inline shrink-0" />
            <span className="font-bold text-[#0f2537] truncate">{pageTitle}</span>
          </nav>
        </div>

        {/* Center: Signature Ice-Blue Command Search Bar (5px radius) */}
        <button
          type="button"
          onClick={() => setPaletteOpen(true)}
          className="hidden sm:flex items-center justify-between gap-3 h-9 w-full max-w-sm px-3.5 rounded-[5px] border border-[#9FD7F9]/80 bg-[#CFEBFC]/25 hover:bg-[#CFEBFC]/45 text-xs text-[#52718a] transition-colors cursor-pointer"
        >
          <span className="flex items-center gap-2 truncate">
            <Search className="h-3.5 w-3.5 text-[#0060AF] shrink-0" />
            <span className="truncate">Tìm bài viết, từ khóa, công cụ...</span>
          </span>
          <kbd className="inline-flex items-center rounded-[5px] border border-[#9FD7F9] bg-white px-2 py-0.5 text-[10px] font-semibold text-[#0060AF] shrink-0">
            Ctrl K
          </kbd>
        </button>

        {/* Right: Actions */}
        <div className="flex items-center gap-1.5">
          <button
            type="button"
            onClick={() => setPaletteOpen(true)}
            className="flex sm:hidden h-8 w-8 items-center justify-center rounded-[5px] bg-[#CFEBFC]/40 text-[#0060AF] cursor-pointer"
            title="Tìm kiếm nhanh"
          >
            <Search className="h-4 w-4" />
          </button>

          <Link
            href="/settings/ai-providers"
            className="hidden md:inline-flex items-center gap-1.5 h-8 px-2.5 rounded-[5px] border border-[#9FD7F9]/80 bg-white hover:bg-[#CFEBFC]/35 text-[11px] font-semibold text-[#0060AF] transition-colors"
            title="Cấu hình AI & API Keys"
          >
            <Cpu className="h-3.5 w-3.5 text-[#0060AF]" />
            <span>AI Keys</span>
          </Link>

          <Link
            href="/notifications"
            className="relative flex h-8 w-8 items-center justify-center rounded-[5px] text-[#52718a] hover:bg-[#CFEBFC]/40 hover:text-[#0060AF] transition-colors"
            title="Thông báo"
          >
            <Bell className="h-4 w-4" />
          </Link>

          <DropdownMenu>
            <DropdownMenuTrigger className="ml-0.5 outline-hidden cursor-pointer group">
              <Avatar className="h-8 w-8 rounded-[5px] ring-1 ring-[#9FD7F9] group-hover:ring-[#0060AF] transition-all">
                <AvatarImage src={user?.avatar_url || ''} alt={user?.name || 'User'} />
                <AvatarFallback className="rounded-[5px] bg-[#0060AF] text-white text-[11px] font-bold">
                  {user?.name ? getInitials(user.name) : 'U'}
                </AvatarFallback>
              </Avatar>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-56 rounded-xl border-[#9FD7F9] shadow-lg" align="end">
              <DropdownMenuLabel className="font-normal p-2.5">
                <p className="text-xs font-bold text-[#0f2537] leading-none truncate">
                  {user?.name || 'Tài khoản'}
                </p>
                <p className="text-[11px] text-[#52718a] leading-none mt-1 truncate">
                  {user?.email || ''}
                </p>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/ai-providers"
                  className="flex items-center gap-2 px-2.5 py-2 w-full cursor-pointer text-xs text-[#334e68]"
                >
                  <Cpu className="w-3.5 h-3.5 text-[#27A4F2]" />
                  <span>Cấu hình AI & API Keys</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/subscription"
                  className="flex items-center gap-2 px-2.5 py-2 w-full cursor-pointer text-xs text-[#334e68]"
                >
                  <CreditCard className="w-3.5 h-3.5 text-[#27A4F2]" />
                  <span>Ví Credit & Gói cước</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings"
                  className="flex items-center gap-2 px-2.5 py-2 w-full cursor-pointer text-xs text-[#334e68]"
                >
                  <Settings className="w-3.5 h-3.5 text-[#52718a]" />
                  <span>Cài đặt chung</span>
                </Link>
              </DropdownMenuItem>
              {isSuperAdmin && (
                <DropdownMenuItem className="p-0">
                  <Link
                    href="/admin"
                    className="flex items-center gap-2 px-2.5 py-2 w-full text-[#27A4F2] cursor-pointer text-xs font-semibold"
                  >
                    <Shield className="w-3.5 h-3.5" />
                    <span>Trang Quản trị Admin</span>
                  </Link>
                </DropdownMenuItem>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuItem
                onClick={() => logout()}
                disabled={isLoggingOut}
                className="text-rose-600 cursor-pointer focus:text-rose-600 flex items-center gap-2 px-2.5 py-2 text-xs font-medium"
              >
                <LogOut className="w-3.5 h-3.5" />
                <span>Đăng xuất</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      {/* Ctrl+K Command Palette */}
      <Dialog open={paletteOpen} onOpenChange={setPaletteOpen}>
        <DialogContent className="sm:max-w-lg p-0 overflow-hidden rounded-2xl border-[#9FD7F9] gap-0">
          <DialogTitle className="sr-only">Tìm kiếm nhanh AuraSEO</DialogTitle>
          <div className="flex items-center border-b border-[#CFEBFC] bg-[#f8fcff] px-3.5">
            <Search className="h-4 w-4 text-[#27A4F2] shrink-0" />
            <input
              type="text"
              autoFocus
              value={commandQuery}
              onChange={(e) => setCommandQuery(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && filteredCommands.length === 0 && commandQuery.trim()) {
                  handleSearchArticles();
                } else if (e.key === 'Enter' && filteredCommands.length > 0) {
                  handleSelectCommand(filteredCommands[0].href);
                }
              }}
              placeholder="Đi tới trang, công cụ hoặc gõ từ khóa tìm bài viết..."
              className="w-full h-12 px-3 text-sm text-[#0f2537] placeholder:text-[#627d98] outline-hidden bg-transparent"
            />
          </div>

          <div className="max-h-80 overflow-y-auto p-2 space-y-1">
            {filteredCommands.map((item) => {
              const IconComp = item.icon;
              return (
                <button
                  key={item.href + item.title}
                  type="button"
                  onClick={() => handleSelectCommand(item.href)}
                  className="flex w-full items-center justify-between gap-2.5 rounded-xl px-3 py-2 text-left text-xs text-[#334e68] hover:bg-[#CFEBFC]/45 hover:text-[#0b5fa5] transition-colors cursor-pointer"
                >
                  <div className="flex items-center gap-2.5 min-w-0">
                    <IconComp className="h-4 w-4 text-[#27A4F2] shrink-0" />
                    <span className="truncate font-medium">{item.title}</span>
                  </div>
                  <span className="rounded-full bg-[#eef7fe] px-2 py-0.5 text-[10px] font-medium text-[#52718a] shrink-0">
                    {item.group}
                  </span>
                </button>
              );
            })}

            {commandQuery.trim() && (
              <button
                type="button"
                onClick={handleSearchArticles}
                className="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-xs font-semibold text-[#0b5fa5] bg-[#CFEBFC]/60 hover:bg-[#CFEBFC] transition-colors cursor-pointer"
              >
                <Search className="h-4 w-4 text-[#27A4F2] shrink-0" />
                <span>Tìm trong Kho bài viết: &ldquo;{commandQuery.trim()}&rdquo;</span>
              </button>
            )}
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}
