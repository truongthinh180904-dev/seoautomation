'use client';

import React, { useEffect, useMemo, useState } from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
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
  Cpu,
  Check,
  Send,
  LogOut,
  Shield,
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
  const user = useAuthStore((state) => state.user);
  const { logout, isLoggingOut } = useAuth();
  const subQuery = useCurrentSubscription();

  const [mounted, setMounted] = useState(false);
  const [pinnedIds, setPinnedIds] = useState<string[]>(DEFAULT_PINNED_IDS);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);

  useEffect(() => {
    setMounted(true);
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

  const isSuperAdmin =
    user?.role === 'super_admin' ||
    Boolean((user as { is_platform_admin?: boolean } | null)?.is_platform_admin);

  const availableCredits = subQuery.data?.balance?.available_credits ?? 0;
  const cycleGranted = subQuery.data?.balance?.cycle_granted_credits ?? 1000;
  const creditPercent = Math.min(
    100,
    Math.round((availableCredits / Math.max(cycleGranted, 1)) * 100)
  );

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

  const displayUserName = mounted && user?.name ? user.name : 'Tài khoản';
  const displayUserEmail = mounted && user?.email ? user.email : '';
  const displayInitials = mounted && user?.name ? getInitials(user.name) : 'U';

  // Collapsed Icon-Rail Mode (68px wide)
  if (collapsed) {
    return (
      <nav
        className={cn(
          'flex flex-col h-full justify-between items-center select-none font-sans bg-white',
          className
        )}
      >
        <div className="flex flex-col items-center w-full">
          <div className="flex h-14 w-full items-center justify-center border-b border-[#E8EDF3] bg-white shrink-0">
            <Link
              href="/dashboard"
              title="AuraSeo"
              className="flex h-9 w-9 items-center justify-center rounded-xl"
            >
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src="/logo.png"
                alt="AuraSeo"
                className="h-9 w-9 object-contain"
              />
            </Link>
          </div>

          <div className="flex flex-col items-center gap-3 w-full px-2 py-3">
            {onCollapse && (
              <button
                type="button"
                onClick={onCollapse}
                title="Mở rộng thanh bên"
                className="flex h-8 w-8 items-center justify-center rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] text-[#667085] hover:bg-[#EAF3FF] hover:text-[#2583E9] hover:border-[#2583E9]/30 transition-colors cursor-pointer"
              >
                <ChevronRight className="h-4 w-4" />
              </button>
            )}

            <div className="flex flex-col items-center gap-1 w-full pt-2 border-t border-[#E8EDF3]">
              {PRIMARY_NAV.map((item) => {
                const active = isRouteActive(item.href);
                const IconComp = item.icon;
                return (
                  <Link
                    key={item.id}
                    href={item.href}
                    title={item.title}
                    className={cn(
                      'flex h-9 w-9 items-center justify-center rounded-[10px] transition-colors',
                      active
                        ? 'bg-[#EAF3FF] text-[#2583E9]'
                        : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                    )}
                  >
                    <IconComp className="h-[18px] w-[18px]" />
                  </Link>
                );
              })}
            </div>

            <div className="flex flex-col items-center gap-1 w-full pt-2 border-t border-[#E8EDF3]">
              {pinnedShortcuts.map((item) => {
                const active = isRouteActive(item.href);
                const IconComp = item.icon;
                return (
                  <Link
                    key={item.id}
                    href={item.href}
                    title={item.title}
                    className={cn(
                      'flex h-9 w-9 items-center justify-center rounded-[10px] transition-colors',
                      active
                        ? 'bg-[#EAF3FF] text-[#2583E9]'
                        : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                    )}
                  >
                    <IconComp className="h-[18px] w-[18px]" />
                  </Link>
                );
              })}
            </div>
          </div>
        </div>

        <div className="flex flex-col items-center gap-2 py-3 px-2 border-t border-[#E8EDF3] w-full">
          <Link
            href="/settings/subscription"
            title={`${availableCredits.toLocaleString()} Credits khả dụng`}
            className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#EAF3FF] text-[#2583E9] hover:bg-[#DCEBFF] transition-colors"
          >
            <CreditCard className="h-4 w-4" />
          </Link>
          <Link
            href="/settings"
            title={displayUserName}
            className="flex h-8 w-8 items-center justify-center rounded-full bg-[#2583E9] text-white text-[11px] font-semibold"
          >
            {displayInitials}
          </Link>
        </div>
      </nav>
    );
  }

  return (
    <>
      <nav
        className={cn(
          'flex flex-col h-full justify-between select-none font-sans bg-white',
          className
        )}
      >
        <div>
          {/* Brand Header */}
          <div className="flex h-14 items-center justify-between px-4 border-b border-[#E8EDF3] bg-white">
            <Link href="/dashboard" className="flex items-center gap-2.5 group min-w-0">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src="/logo.png"
                alt="AuraSeo"
                className="h-9 w-9 shrink-0 object-contain"
              />
              <div className="flex flex-col min-w-0">
                <span className="text-[17px] font-bold tracking-tight text-[#172B4D] leading-tight">
                  AuraSeo
                </span>
                <span className="text-[11px] font-normal text-[#98A2B3] leading-tight truncate">
                  Designed by auraweb.vn
                </span>
              </div>
            </Link>

            {onCollapse && (
              <button
                type="button"
                onClick={onCollapse}
                className="rounded-[8px] p-1.5 text-[#98A2B3] hover:bg-[#F8FAFC] hover:text-[#172B4D] transition-colors shrink-0 cursor-pointer"
                title="Thu gọn thành thanh icon"
              >
                <ChevronLeft className="h-4 w-4" />
              </button>
            )}
          </div>

          <div className="space-y-5 px-3 py-4">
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
                      'group flex items-center justify-between rounded-[10px] px-3 py-2.5 text-[13.5px] transition-colors duration-150',
                      active
                        ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                        : 'text-[#667085] font-medium hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                    )}
                  >
                    <div className="flex items-center gap-3 truncate">
                      <IconComp
                        className={cn(
                          'h-[18px] w-[18px] shrink-0 transition-colors',
                          active ? 'text-[#2583E9]' : 'text-[#98A2B3] group-hover:text-[#667085]'
                        )}
                      />
                      <span className="truncate">{item.title}</span>
                    </div>
                    {item.badge && (
                      <span
                        className={cn(
                          'rounded-full px-2 py-0.5 text-[10px] font-semibold leading-none',
                          active
                            ? 'bg-[#2583E9] text-white'
                            : 'bg-[#EAF3FF] text-[#2583E9]'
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
            <div className="space-y-1.5 pt-4 border-t border-[#E8EDF3]">
              <div className="flex items-center justify-between px-3 py-1">
                <span className="text-[11px] font-semibold uppercase tracking-wider text-[#98A2B3]">
                  Công cụ ghim nhanh
                </span>
                <button
                  type="button"
                  onClick={() => setShortcutsOpen(true)}
                  className="inline-flex items-center gap-1 rounded-[7px] px-1.5 py-0.5 text-[11px] font-medium text-[#2583E9] hover:bg-[#EAF3FF] transition-colors cursor-pointer"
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
                        'group flex items-center justify-between rounded-[10px] px-3 py-2 text-[13.5px] transition-colors duration-150',
                        active
                          ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                          : 'text-[#667085] font-normal hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                      )}
                    >
                      <div className="flex items-center gap-3 truncate">
                        <IconComp
                          className={cn(
                            'h-[17px] w-[17px] shrink-0 transition-colors',
                            active ? 'text-[#2583E9]' : 'text-[#98A2B3] group-hover:text-[#667085]'
                          )}
                        />
                        <span className="truncate">{item.title}</span>
                      </div>
                      {item.badge && (
                        <span className="rounded-full bg-[#EAF3FF] px-2 py-0.5 text-[10px] font-semibold text-[#2583E9] leading-none">
                          {item.badge}
                        </span>
                      )}
                    </Link>
                  );
                })}
              </div>
            </div>
          </div>
        </div>

        {/* Bottom: Credits + User Menu */}
        <div className="space-y-3 px-3 py-4 mt-4 border-t border-[#E8EDF3]">
          <div className="rounded-[12px] bg-[#F8FAFC] border border-[#E8EDF3] p-3">
            <div className="flex items-center justify-between text-xs">
              <span className="font-semibold text-[#172B4D] flex items-center gap-1.5">
                <span className="h-2 w-2 rounded-full bg-[#2583E9]" />
                {availableCredits.toLocaleString()} Credits
              </span>
              <Link
                href="/settings/subscription"
                className="text-[11px] font-semibold text-[#2583E9] hover:text-[#1474D4] hover:underline"
              >
                Nạp thêm
              </Link>
            </div>
            <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-[#E8EDF3]">
              <div
                className="h-full rounded-full bg-[#2583E9] transition-all duration-500"
                style={{ width: `${creditPercent}%` }}
              />
            </div>
            <div className="mt-1.5 flex items-center justify-between text-[11px] text-[#667085]">
              <span>Khả dụng {creditPercent}%</span>
              <span className="font-medium text-[#16A36A]">Sẵn sàng</span>
            </div>
          </div>

          <DropdownMenu>
            <DropdownMenuTrigger className="flex w-full items-center gap-2.5 rounded-[10px] px-2 py-1.5 hover:bg-[#F8FAFC] transition-colors outline-hidden cursor-pointer">
              <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#EAF3FF] text-[#2583E9] text-xs font-semibold">
                {displayInitials}
              </div>
              <div className="flex-1 min-w-0 text-left">
                <p className="text-[13px] font-semibold text-[#172B4D] truncate leading-tight">
                  {displayUserName}
                </p>
                <p className="text-[11px] text-[#98A2B3] truncate leading-tight mt-0.5">
                  {displayUserEmail}
                </p>
              </div>
              <Settings className="h-4 w-4 text-[#98A2B3] shrink-0" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" side="top" className="w-60">
              <DropdownMenuLabel className="text-xs font-semibold text-[#172B4D]">
                Cài đặt & Hệ thống
              </DropdownMenuLabel>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/ai-providers"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] text-[#172B4D]"
                >
                  <Cpu className="h-4 w-4 text-[#2583E9]" />
                  <span>Cấu hình AI & API Keys</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings/subscription"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] text-[#172B4D]"
                >
                  <CreditCard className="h-4 w-4 text-[#2583E9]" />
                  <span>Gói dịch vụ & Ví Credit</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/notifications"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] text-[#172B4D]"
                >
                  <Bell className="h-4 w-4 text-[#667085]" />
                  <span>Thông báo hệ thống</span>
                </Link>
              </DropdownMenuItem>
              <DropdownMenuItem className="p-0">
                <Link
                  href="/settings"
                  className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] text-[#172B4D]"
                >
                  <Settings className="h-4 w-4 text-[#667085]" />
                  <span>Cài đặt chung</span>
                </Link>
              </DropdownMenuItem>
              {isSuperAdmin && (
                <DropdownMenuItem className="p-0">
                  <Link
                    href="/admin"
                    className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] font-semibold text-[#2583E9]"
                  >
                    <Shield className="h-4 w-4" />
                    <span>Quản trị Admin</span>
                  </Link>
                </DropdownMenuItem>
              )}
              <DropdownMenuSeparator />
              <DropdownMenuItem
                onClick={() => logout()}
                disabled={isLoggingOut}
                variant="destructive"
                className="flex items-center gap-2.5 px-2.5 py-2 text-[13px] font-medium cursor-pointer"
              >
                <LogOut className="h-4 w-4" />
                <span>Đăng xuất</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </nav>

      {/* Customize Shortcuts Dialog */}
      <Dialog open={shortcutsOpen} onOpenChange={setShortcutsOpen}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>Tùy chỉnh công cụ ghim trên AuraSeo</DialogTitle>
            <DialogDescription>
              Chọn các công cụ bạn hay sử dụng để hiển thị gọn gàng trên thanh điều hướng.
            </DialogDescription>
          </DialogHeader>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-[60vh] overflow-y-auto pr-1 py-1">
            {OPTIONAL_SHORTCUTS.map((item) => {
              const checked = pinnedIds.includes(item.id);
              const IconComp = item.icon;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => toggleShortcut(item.id)}
                  className={cn(
                    'flex items-start gap-2.5 rounded-[12px] border p-3 text-left transition-all cursor-pointer',
                    checked
                      ? 'border-[#2583E9] bg-[#EAF3FF]/60'
                      : 'border-[#E8EDF3] hover:border-[#CBD5E1] bg-white'
                  )}
                >
                  <div
                    className={cn(
                      'mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-[8px]',
                      checked ? 'bg-[#2583E9] text-white' : 'bg-[#F8FAFC] text-[#667085]'
                    )}
                  >
                    <IconComp className="h-3.5 w-3.5" />
                  </div>
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center justify-between gap-1">
                      <span className="text-[13px] font-semibold text-[#172B4D] truncate">
                        {item.title}
                      </span>
                      {checked && <Check className="h-3.5 w-3.5 text-[#2583E9] shrink-0" />}
                    </div>
                    {item.description && (
                      <p className="text-[11px] text-[#667085] line-clamp-1 mt-0.5">
                        {item.description}
                      </p>
                    )}
                  </div>
                </button>
              );
            })}
          </div>

          <div className="flex items-center justify-between pt-3 border-t border-[#E8EDF3]">
            <button
              type="button"
              onClick={resetShortcuts}
              className="text-xs font-medium text-[#667085] hover:text-[#2583E9] cursor-pointer"
            >
              Khôi phục mặc định (4 mục)
            </button>
            <button
              type="button"
              onClick={() => setShortcutsOpen(false)}
              className="rounded-[10px] bg-[#2583E9] px-4 py-2 text-[13px] font-medium text-white hover:bg-[#1474D4] transition-colors cursor-pointer"
            >
              Lưu lựa chọn
            </button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}
