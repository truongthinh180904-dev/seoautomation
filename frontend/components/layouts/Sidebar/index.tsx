'use client';

import React, { useEffect, useState } from 'react';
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
  LayoutDashboard,
  BotMessageSquare,
  Key,
  FileText,
  BarChart3,
  Bell,
  Calendar,
  Settings,
  CreditCard,
  Layers,
  BookOpen,
  Link2,
  TrendingUp,
  ChevronLeft,
  ChevronRight,
  Cpu,
  Send,
  LogOut,
  Shield,
} from 'lucide-react';

interface NavItem {
  id: string;
  title: string;
  href: string;
  icon: React.ComponentType<{ className?: string }>;
  badge?: string;
}

interface NavGroup {
  label: string;
  items: NavItem[];
}

const NAV_GROUPS: NavGroup[] = [
  {
    label: 'Điều hành & Phân tích',
    items: [
      { id: 'overview', title: 'Trung tâm SEO', href: ROUTES.DASHBOARD.HOME, icon: LayoutDashboard },
      { id: 'chatbot', title: 'Trợ lý AI Aura', href: ROUTES.DASHBOARD.CHATBOT, icon: BotMessageSquare, badge: 'AI' },
      { id: 'analytics', title: 'Phân tích GA4 & GSC', href: ROUTES.DASHBOARD.ANALYTICS, icon: BarChart3 },
      { id: 'rank-tracker', title: 'Theo dõi thứ hạng', href: '/rank-tracker', icon: TrendingUp },
    ],
  },
  {
    label: 'Nội dung & Tự động hóa',
    items: [
      { id: 'brand', title: 'Kho Tri Thức & Web', href: '/brand-knowledge', icon: BookOpen },
      { id: 'keywords', title: 'Từ khóa & Đối thủ', href: ROUTES.DASHBOARD.KEYWORDS, icon: Key },
      { id: 'articles', title: 'Kho bài viết', href: ROUTES.DASHBOARD.ARTICLES, icon: FileText },
      { id: 'bulk', title: 'Lịch tự động & Hàng loạt', href: '/bulk-generator', icon: Layers },
      { id: 'internal-links', title: 'Mạng lưới Link', href: '/internal-links', icon: Link2 },
      { id: 'publishers', title: 'Xuất bản đa kênh', href: '/multi-channel', icon: Send },
    ],
  },
  {
    label: 'Hệ thống & Ví Credit',
    items: [
      { id: 'schedules', title: 'Lịch chạy & Autopilot', href: '/settings/schedules', icon: Calendar },
      { id: 'ai-providers', title: 'Cấu hình AI & Keys', href: '/settings/ai-providers', icon: Cpu },
      { id: 'subscription', title: 'Gói & Ví Credit', href: '/settings/subscription', icon: CreditCard },
    ],
  },
];

const ALL_NAV_ITEMS: NavItem[] = NAV_GROUPS.flatMap((g) => g.items);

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

  useEffect(() => {
    setMounted(true);
  }, []);

  const isSuperAdmin =
    mounted &&
    (user?.role === 'super_admin' ||
      Boolean((user as { is_platform_admin?: boolean } | null)?.is_platform_admin));

  const availableCredits = subQuery.data?.balance?.available_credits ?? 0;
  const cycleGranted = subQuery.data?.balance?.cycle_granted_credits ?? 100;
  const creditPercent = Math.min(
    100,
    Math.round((availableCredits / Math.max(cycleGranted, 1)) * 100)
  );

  const isRouteActive = (href: string) => {
    if (href === ROUTES.DASHBOARD.KEYWORDS) {
      return (
        pathname === '/keywords' ||
        pathname.startsWith('/keywords/') ||
        pathname.startsWith('/competitor/')
      );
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
        <div className="flex flex-col items-center w-full overflow-y-auto">
          <div className="flex h-14 w-full items-center justify-center border-b border-[#E8EDF3] bg-white shrink-0">
            <Link
              href="/dashboard"
              title="AuraSeo"
              className="flex h-9 w-9 items-center justify-center rounded-xl"
            >
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src="/logo.png" alt="AuraSeo" className="h-9 w-9 object-contain" />
            </Link>
          </div>

          <div className="flex flex-col items-center gap-2 w-full px-2 py-3">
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
              {ALL_NAV_ITEMS.map((item) => {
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

        <div className="flex flex-col items-center gap-2 py-3 px-2 border-t border-[#E8EDF3] w-full shrink-0">
          <Link
            href="/settings/subscription"
            title={`${availableCredits.toLocaleString()} Credits khả dụng`}
            className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#EAF3FF] text-[#2583E9] hover:bg-[#DCEBFF] transition-colors"
          >
            <CreditCard className="h-4 w-4" />
          </Link>
          <Link
            href="/settings/subscription"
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
    <nav
      className={cn(
        'flex flex-col h-full justify-between select-none font-sans bg-white',
        className
      )}
    >
      <div className="flex flex-col min-h-0 flex-1">
        {/* Brand Header */}
        <div className="flex h-14 items-center justify-between px-4 border-b border-[#E8EDF3] bg-white shrink-0">
          <Link href="/dashboard" className="flex items-center gap-2.5 group min-w-0">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src="/logo.png" alt="AuraSeo" className="h-9 w-9 shrink-0 object-contain" />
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

        {/* All Navigation Groups Shown Directly */}
        <div className="flex-1 overflow-y-auto space-y-4 px-3 py-3.5">
          {NAV_GROUPS.map((group, groupIndex) => (
            <div
              key={group.label}
              className={cn('space-y-0.5', groupIndex > 0 && 'pt-3 border-t border-[#E8EDF3]')}
            >
              <p className="px-3 pb-1 text-[10.5px] font-semibold uppercase tracking-wider text-[#98A2B3]">
                {group.label}
              </p>
              {group.items.map((item) => {
                const active = isRouteActive(item.href);
                const IconComp = item.icon;
                return (
                  <Link
                    key={item.id}
                    href={item.href}
                    className={cn(
                      'group flex items-center justify-between rounded-[10px] px-3 py-2 text-[13px] transition-colors duration-150',
                      active
                        ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                        : 'text-[#667085] font-medium hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                    )}
                  >
                    <div className="flex items-center gap-2.5 truncate">
                      <IconComp
                        className={cn(
                          'h-[17px] w-[17px] shrink-0 transition-colors',
                          active ? 'text-[#2583E9]' : 'text-[#98A2B3] group-hover:text-[#667085]'
                        )}
                      />
                      <span className="truncate">{item.title}</span>
                    </div>
                    {item.badge && (
                      <span
                        className={cn(
                          'rounded-full px-2 py-0.5 text-[10px] font-semibold leading-none',
                          active ? 'bg-[#2583E9] text-white' : 'bg-[#EAF3FF] text-[#2583E9]'
                        )}
                      >
                        {item.badge}
                      </span>
                    )}
                  </Link>
                );
              })}
            </div>
          ))}
        </div>
      </div>

      {/* Bottom: Unified Credit Wallet + User Menu */}
      <div className="space-y-3 px-3 py-3.5 border-t border-[#E8EDF3] shrink-0">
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
          <div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-[#E8EDF3]">
            <div
              className="h-full rounded-full bg-[#2583E9] transition-all duration-500"
              style={{ width: `${creditPercent}%` }}
            />
          </div>
          <div className="mt-1.5 flex items-center justify-between text-[11px] text-[#667085]">
            <span>Dùng chung mọi tính năng</span>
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
              Cài đặt &amp; Hệ thống
            </DropdownMenuLabel>
            <DropdownMenuItem className="p-0">
              <Link
                href="/settings/ai-providers"
                className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] text-[#172B4D]"
              >
                <Cpu className="h-4 w-4 text-[#2583E9]" />
                <span>Cấu hình AI &amp; API Keys</span>
              </Link>
            </DropdownMenuItem>
            <DropdownMenuItem className="p-0">
              <Link
                href="/settings/subscription"
                className="flex items-center gap-2.5 px-2.5 py-2 w-full text-[13px] text-[#172B4D]"
              >
                <CreditCard className="h-4 w-4 text-[#2583E9]" />
                <span>Gói dịch vụ &amp; Ví Credit</span>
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
  );
}
