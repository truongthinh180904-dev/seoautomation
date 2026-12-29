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
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useAuthStore } from '@/stores/authStore';
import { useNotifications, useNotificationActions } from '@/hooks/useNotifications';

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
  '/competitor/serp': 'Đối thủ Top 10 SERP',
  '/competitor/content-gap': 'Khoảng trống Nội dung (Content Gap)',
  '/campaigns': 'Chiến dịch SEO',
  '/internal-links': 'Mạng lưới Link (Internal & External)',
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
  const [mounted, setMounted] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [commandQuery, setCommandQuery] = useState('');
  const { data: notificationsData } = useNotifications(false);
  const notificationActions = useNotificationActions();
  const notifications = notificationsData?.data ?? [];
  const unreadCount = notifications.filter((n) => !n.read_at).length;

  useEffect(() => {
    setMounted(true);
  }, []);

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
      <header className="sticky top-0 z-30 flex h-14 w-full items-center justify-between gap-3 bg-white/95 backdrop-blur-sm px-4 md:px-6 border-b border-[#E8EDF3] font-sans">
        {/* Left: Mobile trigger, Collapse restore & Breadcrumb */}
        <div className="flex items-center gap-2.5 min-w-0">
          <div className="flex items-center md:hidden">
            <Sheet>
              <SheetTrigger className="inline-flex h-8 w-8 items-center justify-center rounded-[9px] border border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D] cursor-pointer">
                <Menu className="h-4 w-4" />
                <span className="sr-only">Mở menu</span>
              </SheetTrigger>
              <SheetContent side="left" className="w-64 p-0 border-r-[#E8EDF3] bg-white">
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
              className="hidden md:inline-flex h-8 w-8 items-center justify-center rounded-[9px] border border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#EAF3FF] hover:text-[#2583E9] hover:border-[#2583E9]/30 transition-colors cursor-pointer"
              title="Mở thanh bên"
            >
              <PanelLeftOpen className="h-4 w-4" />
            </button>
          )}

          {/* Clean SaaS Breadcrumb */}
          <nav className="flex items-center gap-1.5 text-[13px] text-[#667085] truncate">
            <Link
              href="/dashboard"
              className="font-medium text-[#667085] hover:text-[#2583E9] transition-colors hidden sm:inline"
            >
              AuraSeo
            </Link>
            <ChevronRight className="h-3.5 w-3.5 text-[#98A2B3] hidden sm:inline shrink-0" />
            <span className="font-semibold text-[#172B4D] truncate">{pageTitle}</span>
          </nav>
        </div>

        {/* Center: Minimalist Command Search Bar */}
        <button
          type="button"
          onClick={() => setPaletteOpen(true)}
          className="hidden sm:flex items-center justify-between gap-3 h-9 w-full max-w-sm px-3 rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] hover:bg-white hover:border-[#D0D9E4] text-[13px] text-[#98A2B3] transition-colors cursor-pointer"
        >
          <span className="flex items-center gap-2 truncate">
            <Search className="h-4 w-4 text-[#98A2B3] shrink-0" />
            <span className="truncate">Tìm bài viết, từ khóa, công cụ...</span>
          </span>
          <kbd className="inline-flex items-center rounded-[6px] border border-[#E8EDF3] bg-white px-1.5 py-0.5 text-[10px] font-medium text-[#667085] shrink-0">
            Ctrl K
          </kbd>
        </button>

        {/* Right: Actions */}
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setPaletteOpen(true)}
            className="flex sm:hidden h-8 w-8 items-center justify-center rounded-[9px] border border-[#E8EDF3] bg-white text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D] cursor-pointer"
            title="Tìm kiếm nhanh"
          >
            <Search className="h-4 w-4" />
          </button>

          <Link
            href="/settings/ai-providers"
            className="hidden md:inline-flex items-center gap-1.5 h-8 px-3 rounded-[9px] border border-[#E8EDF3] bg-white hover:bg-[#F8FAFC] hover:border-[#D0D9E4] text-xs font-medium text-[#172B4D] transition-colors"
            title="Cấu hình AI & API Keys"
          >
            <Cpu className="h-3.5 w-3.5 text-[#2583E9]" />
            <span>AI Keys</span>
          </Link>

          <Popover>
            <PopoverTrigger
              className="relative flex h-8 w-8 items-center justify-center rounded-[9px] text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D] transition-colors cursor-pointer outline-hidden"
              title="Thông báo"
            >
              <Bell className="h-[18px] w-[18px]" />
              {mounted && unreadCount > 0 && (
                <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[#E35D5B] px-1 text-[10px] font-bold text-white">
                  {unreadCount > 9 ? '9+' : unreadCount}
                </span>
              )}
            </PopoverTrigger>
            <PopoverContent align="end" className="w-80 p-0 rounded-[14px] border-[#E8EDF3] bg-white shadow-lg">
              <div className="flex items-center justify-between px-4 py-3 border-b border-[#E8EDF3]">
                <span className="text-xs font-semibold text-[#172B4D]">
                  Thông báo hệ thống {unreadCount > 0 ? `(${unreadCount} mới)` : ''}
                </span>
                <Link
                  href="/notifications"
                  className="text-[11px] font-medium text-[#2583E9] hover:underline"
                >
                  Xem tất cả
                </Link>
              </div>
              <div className="max-h-72 overflow-y-auto divide-y divide-[#E8EDF3]">
                {notifications.length === 0 ? (
                  <div className="px-4 py-8 text-center text-xs text-[#98A2B3]">
                    Chưa có thông báo nào.
                  </div>
                ) : (
                  notifications.slice(0, 6).map((item) => (
                    <div
                      key={item.id}
                      className={`px-4 py-3 transition-colors ${!item.read_at ? 'bg-[#EAF3FF]/40' : 'bg-white'}`}
                    >
                      <div className="flex items-start justify-between gap-2">
                        <p className="text-xs font-semibold text-[#172B4D] line-clamp-1">
                          {item.subject || item.type}
                        </p>
                        {!item.read_at && (
                          <button
                            type="button"
                            onClick={() => notificationActions.markRead.mutate(item.id)}
                            className="text-[10px] font-medium text-[#2583E9] hover:underline shrink-0 cursor-pointer"
                          >
                            Đã đọc
                          </button>
                        )}
                      </div>
                      {item.message && (
                        <p className="mt-1 text-[11px] text-[#667085] line-clamp-2">{item.message}</p>
                      )}
                    </div>
                  ))
                )}
              </div>
            </PopoverContent>
          </Popover>

          <DropdownMenu>
            <DropdownMenuTrigger className="ml-0.5 outline-hidden cursor-pointer group">
              <Avatar className="h-8 w-8 rounded-full ring-1 ring-[#E8EDF3] group-hover:ring-[#2583E9] transition-all">
                <AvatarImage src={mounted ? (user?.avatar_url || '') : ''} alt={mounted ? (user?.name || 'User') : 'User'} />
                <AvatarFallback className="rounded-full bg-[#EAF3FF] text-[#2583E9] text-xs font-semibold">
                  {mounted && user?.name ? getInitials(user.name) : 'U'}
                </AvatarFallback>
              </Avatar>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-56" align="end">
              <DropdownMenuLabel className="font-normal p-2.5">
                <p className="text-[13px] font-semibold text-[#172B4D] leading-none truncate">
                  {user?.name || 'Tài khoản'}
                </p>
                <p className="text-[11px] text-[#667085] leading-none mt-1.5 truncate">
                  {user?.email || ''}
                </p>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/ai-providers"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full cursor-pointer text-[13px] text-[#172B4D]"
                >
                  <Cpu className="w-4 h-4 text-[#2583E9]" />
                  <span>Cấu hình AI & API Keys</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/subscription"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full cursor-pointer text-[13px] text-[#172B4D]"
                >
                  <CreditCard className="w-4 h-4 text-[#2583E9]" />
                  <span>Ví Credit & Gói cước</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full cursor-pointer text-[13px] text-[#172B4D]"
                >
                  <Settings className="w-4 h-4 text-[#667085]" />
                  <span>Cài đặt chung</span>
                </Link>
              </DropdownMenuItem>
              {isSuperAdmin && (
                <DropdownMenuItem className="p-0">
                  <Link
                    href="/admin"
                    className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[#2583E9] cursor-pointer text-[13px] font-semibold"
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
                variant="destructive"
                className="cursor-pointer flex items-center gap-2.5 px-2.5 py-2 text-[13px] font-medium"
              >
                <LogOut className="w-4 h-4" />
                <span>Đăng xuất</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      {/* Ctrl+K Command Palette */}
      <Dialog open={paletteOpen} onOpenChange={setPaletteOpen}>
        <DialogContent className="sm:max-w-lg p-0 overflow-hidden gap-0">
          <DialogTitle className="sr-only">Tìm kiếm nhanh AuraSeo</DialogTitle>
          <div className="flex items-center border-b border-[#E8EDF3] bg-[#F8FAFC] px-4">
            <Search className="h-4 w-4 text-[#2583E9] shrink-0" />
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
              className="w-full h-12 px-3 text-sm text-[#172B4D] placeholder:text-[#98A2B3] outline-hidden bg-transparent"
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
                  className="flex w-full items-center justify-between gap-2.5 rounded-[10px] px-3 py-2 text-left text-[13px] text-[#172B4D] hover:bg-[#EAF3FF] hover:text-[#2583E9] transition-colors cursor-pointer"
                >
                  <div className="flex items-center gap-2.5 min-w-0">
                    <IconComp className="h-4 w-4 text-[#2583E9] shrink-0" />
                    <span className="truncate font-medium">{item.title}</span>
                  </div>
                  <span className="rounded-full bg-[#F8FAFC] border border-[#E8EDF3] px-2.5 py-0.5 text-[10px] font-medium text-[#667085] shrink-0">
                    {item.group}
                  </span>
                </button>
              );
            })}

            {commandQuery.trim() && (
              <button
                type="button"
                onClick={handleSearchArticles}
                className="flex w-full items-center gap-2.5 rounded-[10px] px-3 py-2.5 text-left text-[13px] font-semibold text-[#2583E9] bg-[#EAF3FF] hover:bg-[#DCEBFF] transition-colors cursor-pointer"
              >
                <Search className="h-4 w-4 text-[#2583E9] shrink-0" />
                <span>Tìm trong Kho bài viết: &ldquo;{commandQuery.trim()}&rdquo;</span>
              </button>
            )}
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}
