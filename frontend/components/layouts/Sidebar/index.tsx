'use client';

import React, { useEffect, useMemo, useState } from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { cn } from '@/lib/utils';
import { ROUTES } from '@/lib/constants/routes';
import { useAuthStore } from '@/stores/authStore';
import { useAuth } from '@/hooks/useAuth';
import { useCurrentSubscription } from '@/hooks/useBilling';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  LayoutDashboard,
  BotMessageSquare,
  Target,
  Key,
  FileText,
  ListOrdered,
  BarChart3,
  Globe,
  Bell,
  Calendar,
  Settings,
  CreditCard,
  Search,
  Network,
  Swords,
  Layers,
  BookOpen,
  Link2,
  TrendingUp,
  ChevronLeft,
  ChevronRight,
  ChevronDown,
  Plus,
  Cpu,
  Check,
  Send,
  LogOut,
  Shield,
  Sparkles,
  SlidersHorizontal,
} from 'lucide-react';

interface NavItem {
  id: string;
  title: string;
  href: string;
  icon: React.ComponentType<{ className?: string }>;
  badge?: string;
  description?: string;
}

const PRIMARY_NAV: NavItem[] = [
  { id: 'overview', title: 'Tổng quan', href: ROUTES.DASHBOARD.HOME, icon: LayoutDashboard },
  { id: 'articles', title: 'Kho nội dung', href: ROUTES.DASHBOARD.ARTICLES, icon: FileText },
  { id: 'chatbot', title: 'Trợ lý AI Aura', href: ROUTES.DASHBOARD.CHATBOT, icon: BotMessageSquare, badge: 'AI' },
  { id: 'seo', title: 'SEO & Phân tích', href: ROUTES.DASHBOARD.ANALYTICS, icon: BarChart3 },
  { id: 'publishers', title: 'Xuất bản đa kênh', href: ROUTES.DASHBOARD.WORDPRESS, icon: Send },
];

const OPTIONAL_SHORTCUTS: NavItem[] = [
  { id: 'bulk', title: 'Sản xuất hàng loạt', href: '/bulk-generator', icon: Layers, description: 'Tạo nhiều bài từ Topic Cluster / CSV' },
  { id: 'brand', title: 'Hồ sơ & Kiến thức', href: '/brand-knowledge', icon: BookOpen, description: 'Quét website doanh nghiệp & copy văn phong' },
  { id: 'keywords', title: 'Từ khóa mục tiêu', href: ROUTES.DASHBOARD.KEYWORDS, icon: Key, description: 'Quản lý danh sách từ khóa SEO' },
  { id: 'schedules', title: 'Lịch chạy tự động', href: '/settings/schedules', icon: Calendar, description: 'Lịch đăng bài và quét tự động' },
  { id: 'keyword-research', title: 'Khám phá từ khóa', href: '/keywords/research', icon: Search, description: 'Gợi ý từ khóa & Search Intent' },
  { id: 'clusters', title: 'Cụm chủ đề (Clusters)', href: '/keywords/clusters', icon: Network, description: 'Nhóm Topic Clusters chuẩn Semantic SEO' },
  { id: 'serp', title: 'Đối thủ Top 3 SERP', href: '/competitor/serp', icon: Swords, description: 'Phân tích đối thủ & Content Gap' },
  { id: 'campaigns', title: 'Chiến dịch SEO', href: ROUTES.DASHBOARD.CAMPAIGNS, icon: Target, description: 'Theo dõi mục tiêu theo từng chiến dịch' },
  { id: 'internal-links', title: 'Liên kết nội bộ (SILO)', href: '/internal-links', icon: Link2, description: 'Đồ thị Internal Link & trang mồ côi' },
  { id: 'rank-tracker', title: 'Theo dõi thứ hạng', href: '/rank-tracker', icon: TrendingUp, description: 'Theo dõi thứ hạng từ khóa Google' },
  { id: 'queue', title: 'Hàng đợi tác vụ', href: ROUTES.DASHBOARD.QUEUE, icon: ListOrdered, description: 'Tiến độ viết bài chạy ngầm' },
  { id: 'websites', title: 'Quản lý Websites', href: '/websites', icon: Globe, description: 'Tên miền, GSC & GA4' },
  { id: 'ai-providers', title: 'Cấu hình AI & Keys', href: '/settings/ai-providers', icon: Cpu, badge: 'GPT', description: 'OpenAI, Gemini, Pexels/Unsplash & chế độ ảnh' },
];

const DEFAULT_PINNED_IDS = ['bulk', 'brand', 'keywords', 'schedules'];
const STORAGE_KEY = 'auraseo_sidebar_pinned_shortcuts_v1';

interface SidebarProps {
  className?: string;
  collapsed?: boolean;
  onCollapse?: () => void;
}

export function Sidebar({ className, collapsed = false, onCollapse }: SidebarProps) {
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const user = useAuthStore((state) => state.user);
  const activeWorkspaceId = useAuthStore((state) => state.activeWorkspaceId);
  const setActiveWorkspaceId = useAuthStore((state) => state.setActiveWorkspaceId);
  const { logout, isLoggingOut } = useAuth();
  const subQuery = useCurrentSubscription();

  const [pinnedIds, setPinnedIds] = useState<string[]>(DEFAULT_PINNED_IDS);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);

  useEffect(() => {
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      if (saved) {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) {
          setPinnedIds(parsed.filter((id): id is string => typeof id === 'string'));
        }
      }
    } catch {
      // ignore
    }
  }, []);

  const toggleShortcut = (id: string) => {
    setPinnedIds((prev) => {
      const next = prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id];
      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
      } catch {
        // ignore
      }
      return next;
    });
  };

  const resetShortcuts = () => {
    setPinnedIds(DEFAULT_PINNED_IDS);
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(DEFAULT_PINNED_IDS));
    } catch {
      // ignore
    }
  };

  const pinnedShortcuts = useMemo(
    () => OPTIONAL_SHORTCUTS.filter((item) => pinnedIds.includes(item.id)),
    [pinnedIds]
  );

  const workspaces = user?.workspaces ?? [];
  const currentWorkspace =
    workspaces.find((w) => w.id === activeWorkspaceId) ?? workspaces[0] ?? null;

  const isSuperAdmin =
    user?.role === 'super_admin' ||
    Boolean((user as { is_platform_admin?: boolean } | null)?.is_platform_admin);

  const availableCredits = subQuery.data?.balance?.available_credits ?? 0;
  const cycleGranted = subQuery.data?.balance?.cycle_granted_credits ?? 1000;
  const creditPercent = Math.min(
    100,
    Math.round((availableCredits / Math.max(cycleGranted, 1)) * 100)
  );

  const handleSwitchWorkspace = (workspaceId: number) => {
    setActiveWorkspaceId(workspaceId);
    queryClient.invalidateQueries();
    router.refresh();
  };

  const isRouteActive = (href: string) => {
    if (href === ROUTES.DASHBOARD.KEYWORDS) {
      if (
        pathname.startsWith('/keywords/research') ||
        pathname.startsWith('/keywords/clusters')
      ) {
        return false;
      }
    }
    if (href === ROUTES.DASHBOARD.HOME) {
      return pathname === href;
    }
    return pathname === href || pathname.startsWith(`${href}/`);
  };

  const getInitials = (name: string) =>
    name
      .split(' ')
      .map((n) => n[0])
      .join('')
      .toUpperCase()
      .slice(0, 2);

  // Collapsed Icon-Rail Mode (68px wide, stays visible with crisp icons)
  if (collapsed) {
    return (
      <nav
        className={cn(
          'flex flex-col h-full justify-between items-center select-none py-4 px-2 font-sans bg-gradient-to-b from-[#f8fcff] via-white to-white',
          className
        )}
      >
        <div className="flex flex-col items-center gap-3 w-full">
          <Link
            href="/dashboard"
            title="AuraSEO"
            className="flex h-9 w-9 items-center justify-center rounded-[5px] bg-[#0060AF] p-1 shadow-xs"
          >
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src="/logo.png"
              alt="AuraSEO"
              className="h-full w-full object-contain rounded-[3px] bg-white/95 p-0.5"
            />
          </Link>

          {onCollapse && (
            <button
              type="button"
              onClick={onCollapse}
              title="Mở rộng thanh bên"
              className="flex h-8 w-8 items-center justify-center rounded-[5px] border border-[#CFEBFC] bg-[#f5faff] text-[#0060AF] hover:bg-[#CFEBFC]/60 transition-colors cursor-pointer"
            >
              <ChevronRight className="h-4 w-4" />
            </button>
          )}

          <Link
            href="/chatbot"
            title="Viết bài SEO với AI"
            className="flex h-9 w-9 items-center justify-center rounded-[5px] bg-[#0060AF] hover:bg-[#005299] text-white shadow-xs transition-colors"
          >
            <Sparkles className="h-4 w-4 text-[#CFEBFC]" />
          </Link>

          <div className="flex flex-col items-center gap-1 w-full pt-2 border-t border-[#CFEBFC]">
            {PRIMARY_NAV.map((item) => {
              const active = isRouteActive(item.href);
              const IconComp = item.icon;
              return (
                <Link
                  key={item.id}
                  href={item.href}
                  title={item.title}
                  className={cn(
                    'relative flex h-9 w-9 items-center justify-center rounded-[5px] transition-all',
                    active
                      ? 'bg-[#CFEBFC]/80 text-[#0060AF]'
                      : 'text-[#52718a] hover:bg-[#CFEBFC]/35 hover:text-[#0060AF]'
                  )}
                >
                  {active && (
                    <span className="absolute -left-2 top-1/2 -translate-y-1/2 h-5 w-1 rounded-r-[3px] bg-[#0060AF]" />
                  )}
                  <IconComp className="h-4 w-4" />
                </Link>
              );
            })}
          </div>

          <div className="flex flex-col items-center gap-1 w-full pt-2 border-t border-[#CFEBFC]">
            {pinnedShortcuts.map((item) => {
              const active = isRouteActive(item.href);
              const IconComp = item.icon;
              return (
                <Link
                  key={item.id}
                  href={item.href}
                  title={item.title}
                  className={cn(
                    'relative flex h-9 w-9 items-center justify-center rounded-[5px] transition-all',
                    active
                      ? 'bg-[#CFEBFC]/80 text-[#0060AF]'
                      : 'text-[#627d98] hover:bg-[#CFEBFC]/35 hover:text-[#0060AF]'
                  )}
                >
                  {active && (
                    <span className="absolute -left-2 top-1/2 -translate-y-1/2 h-5 w-1 rounded-r-[3px] bg-[#0060AF]" />
                  )}
                  <IconComp className="h-4 w-4" />
                </Link>
              );
            })}
          </div>
        </div>

        <div className="flex flex-col items-center gap-2 pt-3 border-t border-[#CFEBFC] w-full">
          <Link
            href="/settings/subscription"
            title={`${availableCredits.toLocaleString()} Credits khả dụng`}
            className="flex h-8 w-8 items-center justify-center rounded-[5px] bg-[#CFEBFC]/60 text-[#0060AF] hover:bg-[#CFEBFC] transition-colors"
          >
            <CreditCard className="h-4 w-4" />
          </Link>
          <Link
            href="/settings"
            title={user?.name || 'Cài đặt tài khoản'}
            className="flex h-8 w-8 items-center justify-center rounded-[5px] bg-[#0060AF] text-white text-[11px] font-bold"
          >
            {user?.name ? getInitials(user.name) : 'U'}
          </Link>
        </div>
      </nav>
    );
  }

  return (
    <>
      <nav
        className={cn(
          'flex flex-col h-full justify-between select-none px-3 py-4 font-sans bg-gradient-to-b from-[#f8fcff] via-white to-white',
          className
        )}
      >
        <div className="space-y-4">
          {/* Brand Header */}
          <div className="flex items-center justify-between px-1.5">
            <Link href="/dashboard" className="flex items-center gap-2.5 group min-w-0">
              <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-[5px] bg-[#0060AF] p-1 shadow-xs">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img
                  src="/logo.png"
                  alt="AuraSEO"
                  className="h-full w-full object-contain rounded-[3px] bg-white/95 p-0.5"
                />
              </div>
              <div className="flex flex-col min-w-0">
                <span className="text-[15px] font-extrabold tracking-tight text-[#0060AF] leading-none">
                  Aura<span className="text-[#27A4F2]">SEO</span>
                </span>
                <span className="text-[10px] font-medium text-[#52718a] mt-1 truncate">
                  AI Content Suite
                </span>
              </div>
            </Link>

            {onCollapse && (
              <button
                type="button"
                onClick={onCollapse}
                className="rounded-[5px] p-1.5 text-[#52718a] hover:bg-[#CFEBFC]/50 hover:text-[#0060AF] transition-colors shrink-0 cursor-pointer"
                title="Thu gọn thành thanh icon"
              >
                <ChevronLeft className="h-4 w-4" />
              </button>
            )}
          </div>

          {/* Workspace Selector */}
          <DropdownMenu>
            <DropdownMenuTrigger className="flex w-full items-center justify-between gap-2 rounded-[5px] border border-[#9FD7F9]/80 bg-[#CFEBFC]/35 hover:bg-[#CFEBFC]/55 px-3 py-2 text-left transition-colors outline-hidden cursor-pointer">
              <div className="min-w-0 flex-1">
                <p className="text-[10px] font-bold uppercase tracking-wider text-[#0060AF]">
                  Workspace
                </p>
                <p className="text-xs font-semibold text-[#0f2537] truncate mt-0.5">
                  {currentWorkspace?.name || 'Workspace mặc định'}
                </p>
              </div>
              <ChevronDown className="h-3.5 w-3.5 text-[#0060AF] shrink-0" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-60 rounded-[5px] border-[#9FD7F9] shadow-lg">
              <DropdownMenuLabel className="text-[11px] font-semibold text-[#52718a] uppercase tracking-wider">
                Chuyển không gian làm việc
              </DropdownMenuLabel>
              {workspaces.length > 0 ? (
                workspaces.map((ws) => (
                  <DropdownMenuItem
                    key={ws.id}
                    onClick={() => handleSwitchWorkspace(ws.id)}
                    className="flex items-center justify-between gap-2 cursor-pointer text-xs py-2"
                  >
                    <div className="min-w-0">
                      <p className="font-semibold text-[#0f2537] truncate">{ws.name}</p>
                      <p className="text-[10px] text-[#52718a] truncate">{ws.slug}</p>
                    </div>
                    {ws.id === currentWorkspace?.id && (
                      <Check className="h-3.5 w-3.5 text-[#0060AF] shrink-0" />
                    )}
                  </DropdownMenuItem>
                ))
              ) : (
                <DropdownMenuItem disabled className="text-xs text-[#52718a]">
                  Workspace mặc định
                </DropdownMenuItem>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuItem className="p-0">
                <Link
                  href="/websites"
                  className="flex items-center gap-2 px-2 py-1.5 w-full text-xs font-semibold text-[#0060AF]"
                >
                  <Plus className="h-3.5 w-3.5" />
                  <span>Quản lý Websites</span>
                </Link>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>

          {/* Primary CTA */}
          <Link
            href="/chatbot"
            className="flex w-full items-center justify-center gap-2 rounded-[5px] bg-[#0060AF] hover:bg-[#005299] px-3.5 py-2.5 text-xs font-semibold text-white shadow-xs transition-all"
          >
            <Sparkles className="h-3.5 w-3.5 text-[#CFEBFC]" />
            <span>Viết bài SEO với AI</span>
          </Link>

          {/* Primary Navigation */}
          <div className="space-y-1">
            {PRIMARY_NAV.map((item) => {
              const active = isRouteActive(item.href);
              const IconComp = item.icon;
              return (
                <Link
                  key={item.id}
                  href={item.href}
                  className={cn(
                    'relative group flex items-center justify-between rounded-[5px] px-3 py-2 text-[13px] transition-all duration-150',
                    active
                      ? 'bg-[#CFEBFC]/70 text-[#0060AF] font-semibold'
                      : 'text-[#334e68] font-medium hover:bg-[#CFEBFC]/30 hover:text-[#0060AF]'
                  )}
                >
                  {active && (
                    <span className="absolute left-0 top-1/2 -translate-y-1/2 h-5 w-1 rounded-r-[3px] bg-[#0060AF]" />
                  )}
                  <div className="flex items-center gap-2.5 truncate">
                    <IconComp
                      className={cn(
                        'h-4 w-4 shrink-0',
                        active ? 'text-[#0060AF]' : 'text-[#627d98] group-hover:text-[#0060AF]'
                      )}
                    />
                    <span className="truncate">{item.title}</span>
                  </div>
                  {item.badge && (
                    <span
                      className={cn(
                        'rounded-[5px] px-1.5 py-0.5 text-[10px] font-bold leading-none',
                        active ? 'bg-[#0060AF] text-white' : 'bg-[#CFEBFC] text-[#0060AF]'
                      )}
                    >
                      {item.badge}
                    </span>
                  )}
                </Link>
              );
            })}
          </div>

          {/* Customizable Tools */}
          <div className="space-y-1 pt-2 border-t border-[#CFEBFC]">
            <div className="flex items-center justify-between px-3 py-1">
              <span className="text-[11px] font-semibold text-[#52718a]">
                Công cụ ghim nhanh
              </span>
              <button
                type="button"
                onClick={() => setShortcutsOpen(true)}
                className="inline-flex items-center gap-1 rounded-[5px] px-1.5 py-0.5 text-[10px] font-semibold text-[#0060AF] hover:bg-[#CFEBFC]/50 transition-colors cursor-pointer"
                title="Tùy chỉnh công cụ hiển thị"
              >
                <SlidersHorizontal className="h-3 w-3" />
                <span>Tùy chỉnh</span>
              </button>
            </div>

            <div className="space-y-0.5">
              {pinnedShortcuts.map((item) => {
                const active = isRouteActive(item.href);
                const IconComp = item.icon;
                return (
                  <Link
                    key={item.id}
                    href={item.href}
                    className={cn(
                      'relative group flex items-center justify-between rounded-[5px] px-3 py-2 text-[13px] transition-all duration-150',
                      active
                        ? 'bg-[#CFEBFC]/70 text-[#0060AF] font-semibold'
                        : 'text-[#334e68] font-normal hover:bg-[#CFEBFC]/30 hover:text-[#0060AF]'
                    )}
                  >
                    {active && (
                      <span className="absolute left-0 top-1/2 -translate-y-1/2 h-5 w-1 rounded-r-[3px] bg-[#0060AF]" />
                    )}
                    <div className="flex items-center gap-2.5 truncate">
                      <IconComp
                        className={cn(
                          'h-4 w-4 shrink-0',
                          active ? 'text-[#0060AF]' : 'text-[#627d98] group-hover:text-[#0060AF]'
                        )}
                      />
                      <span className="truncate">{item.title}</span>
                    </div>
                    {item.badge && (
                      <span className="rounded-[5px] bg-[#CFEBFC] px-1.5 py-0.5 text-[10px] font-semibold text-[#0060AF] leading-none">
                        {item.badge}
                      </span>
                    )}
                  </Link>
                );
              })}
            </div>
          </div>
        </div>

        {/* Bottom: Credits + User Menu */}
        <div className="space-y-2.5 pt-4 mt-4 border-t border-[#CFEBFC]">
          <div className="rounded-[5px] bg-gradient-to-br from-[#CFEBFC]/55 via-[#eef8ff] to-white border border-[#9FD7F9]/80 p-3">
            <div className="flex items-center justify-between text-xs">
              <span className="font-bold text-[#0060AF] flex items-center gap-1.5">
                <span className="h-2 w-2 rounded-[2px] bg-[#0060AF]" />
                {availableCredits.toLocaleString()} Credits
              </span>
              <Link
                href="/settings/subscription"
                className="text-[11px] font-semibold text-[#0060AF] hover:underline"
              >
                Nạp thêm
              </Link>
            </div>
            <div className="mt-2 h-1.5 w-full overflow-hidden rounded-[5px] bg-[#9FD7F9]/45">
              <div
                className="h-full rounded-[5px] bg-gradient-to-r from-[#0060AF] to-[#27A4F2] transition-all duration-500"
                style={{ width: `${creditPercent}%` }}
              />
            </div>
            <div className="mt-1.5 flex items-center justify-between text-[10px] text-[#52718a]">
              <span>Khả dụng {creditPercent}%</span>
              <span className="font-semibold text-[#0060AF]">Sẵn sàng</span>
            </div>
          </div>

          <DropdownMenu>
            <DropdownMenuTrigger className="flex w-full items-center gap-2.5 rounded-[5px] px-2 py-1.5 hover:bg-[#CFEBFC]/35 transition-colors outline-hidden cursor-pointer">
              <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-[5px] bg-[#0060AF] text-white text-[11px] font-bold">
                {user?.name ? getInitials(user.name) : 'U'}
              </div>
              <div className="flex-1 min-w-0 text-left">
                <p className="text-xs font-semibold text-[#0f2537] truncate leading-tight">
                  {user?.name || 'Tài khoản'}
                </p>
                <p className="text-[10px] text-[#52718a] truncate leading-tight">
                  {user?.email || ''}
                </p>
              </div>
              <Settings className="h-3.5 w-3.5 text-[#52718a] shrink-0" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" side="top" className="w-60 rounded-[5px] border-[#9FD7F9] shadow-lg">
              <DropdownMenuLabel className="text-xs font-semibold text-[#0f2537]">
                Cài đặt & Hệ thống
              </DropdownMenuLabel>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/ai-providers"
                  className="flex items-center gap-2 px-2.5 py-2 w-full text-xs text-[#334e68]"
                >
                  <Cpu className="h-3.5 w-3.5 text-[#0060AF]" />
                  <span>Cấu hình AI & API Keys</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/subscription"
                  className="flex items-center gap-2 px-2.5 py-2 w-full text-xs text-[#334e68]"
                >
                  <CreditCard className="h-3.5 w-3.5 text-[#0060AF]" />
                  <span>Gói dịch vụ & Ví Credit</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/notifications"
                  className="flex items-center gap-2 px-2.5 py-2 w-full text-xs text-[#334e68]"
                >
                  <Bell className="h-3.5 w-3.5 text-[#627d98]" />
                  <span>Thông báo hệ thống</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings"
                  className="flex items-center gap-2 px-2.5 py-2 w-full text-xs text-[#334e68]"
                >
                  <Settings className="h-3.5 w-3.5 text-[#627d98]" />
                  <span>Cài đặt chung</span>
                </Link>
              </DropdownMenuItem>
              {isSuperAdmin && (
                <DropdownMenuItem className="p-0">
                  <Link
                    href="/admin"
                    className="flex items-center gap-2 px-2.5 py-2 w-full text-xs font-semibold text-[#0060AF]"
                  >
                    <Shield className="h-3.5 w-3.5" />
                    <span>Quản trị Admin</span>
                  </Link>
                </DropdownMenuItem>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuItem
                onClick={() => logout()}
                disabled={isLoggingOut}
                className="flex items-center gap-2 px-2.5 py-2 text-xs font-medium text-rose-600 cursor-pointer"
              >
                <LogOut className="h-3.5 w-3.5" />
                <span>Đăng xuất</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </nav>

      {/* Customize Shortcuts Dialog */}
      <Dialog open={shortcutsOpen} onOpenChange={setShortcutsOpen}>
        <DialogContent className="sm:max-w-lg rounded-[5px] border-[#9FD7F9]">
          <DialogHeader>
            <DialogTitle className="text-base font-bold text-[#0060AF]">
              Tùy chỉnh công cụ ghim trên AuraSEO
            </DialogTitle>
            <DialogDescription className="text-xs text-[#52718a]">
              Chọn các công cụ bạn hay sử dụng để hiển thị gọn gàng trên thanh điều hướng.
            </DialogDescription>
          </DialogHeader>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-[60vh] overflow-y-auto pr-1 py-2">
            {OPTIONAL_SHORTCUTS.map((item) => {
              const checked = pinnedIds.includes(item.id);
              const IconComp = item.icon;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => toggleShortcut(item.id)}
                  className={cn(
                    'flex items-start gap-2.5 rounded-[5px] border p-2.5 text-left transition-all cursor-pointer',
                    checked
                      ? 'border-[#0060AF] bg-[#CFEBFC]/35'
                      : 'border-[#d9ecfa] hover:border-[#9FD7F9] bg-white'
                  )}
                >
                  <div
                    className={cn(
                      'mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-[5px]',
                      checked ? 'bg-[#0060AF] text-white' : 'bg-[#eef7fe] text-[#52718a]'
                    )}
                  >
                    <IconComp className="h-3.5 w-3.5" />
                  </div>
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center justify-between gap-1">
                      <span className="text-xs font-semibold text-[#0f2537] truncate">
                        {item.title}
                      </span>
                      {checked && <Check className="h-3.5 w-3.5 text-[#0060AF] shrink-0" />}
                    </div>
                    {item.description && (
                      <p className="text-[11px] text-[#52718a] line-clamp-1 mt-0.5">
                        {item.description}
                      </p>
                    )}
                  </div>
                </button>
              );
            })}
          </div>

          <div className="flex items-center justify-between pt-2 border-t border-[#CFEBFC]">
            <button
              type="button"
              onClick={resetShortcuts}
              className="text-xs font-medium text-[#52718a] hover:text-[#0060AF] cursor-pointer"
            >
              Khôi phục mặc định (4 mục)
            </button>
            <button
              type="button"
              onClick={() => setShortcutsOpen(false)}
              className="rounded-[5px] bg-[#0060AF] px-4 py-1.5 text-xs font-semibold text-white hover:bg-[#005299] cursor-pointer"
            >
              Lưu lựa chọn
            </button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}
