'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import { cn } from '@/lib/utils';
import { ROUTES } from '@/lib/constants/routes';
import { useAuthStore } from '@/stores/authStore';
import { useCurrentSubscription } from '@/hooks/useBilling';
import {
  LayoutDashboard,
  BotMessageSquare,
  Target,
  Key,
  FileSpreadsheet,
  FileText,
  ListOrdered,
  BarChart,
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
  Cloud,
  ChevronLeft,
  Users,
  Plus,
  Cpu,
} from 'lucide-react';

interface NavItem {
  title: string;
  href: string;
  icon: React.ComponentType<{ className?: string }>;
  badge?: string;
  badgeColor?: string;
}

interface NavGroup {
  label: string;
  items: NavItem[];
}

const navGroups: NavGroup[] = [
  {
    label: 'Trung tâm Điều hành',
    items: [
      { title: 'Bảng điều khiển', href: ROUTES.DASHBOARD.HOME, icon: LayoutDashboard },
      { title: 'Trợ lý AI Aura', href: ROUTES.DASHBOARD.CHATBOT, icon: BotMessageSquare, badge: 'AI', badgeColor: 'bg-blue-100 text-blue-700' },
    ],
  },
  {
    label: 'Nghiên cứu & Chiến lược',
    items: [
      { title: 'Quản lý Từ khóa', href: ROUTES.DASHBOARD.KEYWORDS, icon: Key },
      { title: 'Khám phá Từ khóa', href: '/keywords/research', icon: Search },
      { title: 'Cụm chủ đề (Clusters)', href: '/keywords/clusters', icon: Network },
      { title: 'Đối thủ & Top 3 SERP', href: '/competitor/serp', icon: Swords },
      { title: 'Chiến dịch SEO', href: ROUTES.DASHBOARD.CAMPAIGNS, icon: Target },
    ],
  },
  {
    label: 'Sản xuất & Nội dung',
    items: [
      { title: 'Kho Bài viết SEO', href: ROUTES.DASHBOARD.ARTICLES, icon: FileText },
      { title: 'Sản xuất Hàng loạt', href: '/bulk-generator', icon: Layers },
      { title: 'Liên kết Nội bộ (SILO)', href: '/internal-links', icon: Link2 },
      { title: 'Hồ sơ Thương hiệu', href: '/brand-knowledge', icon: BookOpen },
    ],
  },
  {
    label: 'Phân tích & Tự động hóa',
    items: [
      { title: 'Thống kê GSC & GA4', href: ROUTES.DASHBOARD.ANALYTICS, icon: BarChart },
      { title: 'Theo dõi Thứ hạng', href: '/rank-tracker', icon: TrendingUp },
      { title: 'Lịch chạy Tự động', href: ROUTES.DASHBOARD.SCHEDULES, icon: Calendar },
      { title: 'Hàng đợi Tác vụ', href: ROUTES.DASHBOARD.QUEUE, icon: ListOrdered },
    ],
  },
  {
    label: 'Hệ thống & Kết nối',
    items: [
      { title: 'Websites & WordPress', href: ROUTES.DASHBOARD.WORDPRESS, icon: Globe },
      { title: 'Cấu hình AI & API Keys', href: '/settings/ai-providers', icon: Cpu, badge: 'GPT', badgeColor: 'bg-emerald-100 text-emerald-700' },
      { title: 'Gói cước & Ví Credit', href: ROUTES.DASHBOARD.SUBSCRIPTION, icon: CreditCard },
      { title: 'Thông báo Hệ thống', href: ROUTES.DASHBOARD.NOTIFICATIONS, icon: Bell, badge: '3', badgeColor: 'bg-rose-100 text-rose-700' },
      { title: 'Cài đặt Chung', href: ROUTES.DASHBOARD.SETTINGS, icon: Settings },
    ],
  },
];

interface SidebarProps {
  className?: string;
  onCollapse?: () => void;
}

export function Sidebar({ className, onCollapse }: SidebarProps) {
  const pathname = usePathname();
  const subQuery = useCurrentSubscription();

  const availableCredits = subQuery.data?.balance?.available_credits ?? 500;
  const cycleGranted = subQuery.data?.balance?.cycle_granted_credits ?? 1000;
  const creditPercent = Math.min(100, Math.round((availableCredits / Math.max(cycleGranted, 1)) * 100));

  return (
    <nav className={cn('flex flex-col h-full justify-between select-none px-3 py-4 font-sans bg-white', className)}>
      <div className="space-y-4">
        {/* Workspace Brand Header */}
        <div className="flex items-center justify-between px-2 pb-1">
          <Link href="/dashboard" className="flex items-center gap-2.5 group">
            <div className="grid grid-cols-2 gap-1 p-1.5 rounded-xl bg-blue-50 group-hover:bg-blue-100 transition-colors">
              <span className="w-2 h-2 rounded-xs bg-blue-600" />
              <span className="w-2 h-2 rounded-xs bg-sky-400" />
              <span className="w-2 h-2 rounded-xs bg-indigo-500" />
              <span className="w-2 h-2 rounded-xs bg-blue-700" />
            </div>
            <div className="flex flex-col">
              <span className="text-base font-bold tracking-tight text-slate-900 leading-none">
                Workspace
              </span>
              <span className="text-[10px] font-medium text-blue-600 tracking-wide mt-1">
                Nha Khoa Smile Luxury
              </span>
            </div>
          </Link>

          {onCollapse && (
            <button
              type="button"
              onClick={onCollapse}
              className="rounded-full p-1.5 text-slate-400 hover:bg-slate-200/60 hover:text-slate-700 transition-colors"
              title="Thu gọn menu"
            >
              <ChevronLeft className="h-4 w-4" />
            </button>
          )}
        </div>

        {/* Full Functional Navigation Groups */}
        <div className="space-y-4">
          {navGroups.map((group) => (
            <div key={group.label} className="space-y-1">
              {/* Group Label: Giảm bold, chữ nhẹ nhàng tinh tế */}
              <p className="px-3.5 text-xs font-medium text-slate-500 tracking-normal">
                {group.label}
              </p>
              <div className="space-y-0.5">
                {group.items.map((item) => {
                  const isExactSubroute =
                    item.href === ROUTES.DASHBOARD.KEYWORDS &&
                    (pathname.startsWith('/keywords/research') || pathname.startsWith('/keywords/clusters'));
                  const isActive =
                    !isExactSubroute &&
                    (pathname === item.href ||
                      (item.href !== ROUTES.DASHBOARD.HOME && pathname.startsWith(`${item.href}/`)));

                  const IconComp = item.icon;

                  return (
                    <Link
                      key={item.href}
                      href={item.href}
                      className={cn(
                        'group flex items-center justify-between rounded-2xl px-3.5 py-2 text-[13px] transition-all duration-150',
                        isActive
                          ? 'bg-blue-600 text-white font-semibold shadow-xs'
                          : 'text-slate-900 font-normal hover:bg-slate-100/90 hover:text-black'
                      )}
                    >
                      <div className="flex items-center gap-3 truncate">
                        <IconComp
                          className={cn(
                            'h-[18px] w-[18px] shrink-0 transition-transform group-hover:scale-105',
                            isActive ? 'text-white' : 'text-slate-600 group-hover:text-black'
                          )}
                        />
                        <span className="truncate">{item.title}</span>
                      </div>

                      {item.badge && (
                        <span
                          className={cn(
                            'flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-[10px] font-medium',
                            isActive
                              ? 'bg-white/20 text-white'
                              : item.badgeColor || 'bg-blue-100 text-blue-700'
                          )}
                        >
                          {item.badge}
                        </span>
                      )}
                    </Link>
                  );
                })}
              </div>
            </div>
          ))}
        </div>

        {/* Không gian làm việc (Workspaces / Projects Section) */}
        <div className="pt-2 border-t border-slate-200/60">
          <div className="flex items-center justify-between px-3.5 py-1.5">
            <span className="text-xs font-medium text-slate-500">
              Không gian làm việc
            </span>
            <Link
              href="/websites"
              className="rounded-full p-1 text-slate-400 hover:bg-slate-200/60 hover:text-slate-700 transition-colors"
              title="Thêm website/workspace"
            >
              <Plus className="h-3.5 w-3.5" />
            </Link>
          </div>

          <div className="mt-1 space-y-0.5">
            <Link
              href="/websites"
              className="group flex items-center gap-2.5 rounded-2xl px-3.5 py-1.5 text-xs text-slate-900 font-normal hover:bg-slate-100/90 hover:text-black transition-colors"
            >
              <div className="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-purple-100 text-purple-700">
                <Users className="h-3.5 w-3.5" />
              </div>
              <span className="truncate flex-1">Dự án Website (Smile Dental)</span>
            </Link>

            <Link
              href="/campaigns"
              className="group flex items-center gap-2.5 rounded-2xl px-3.5 py-1.5 text-xs text-slate-900 font-normal hover:bg-slate-100/90 hover:text-black transition-colors"
            >
              <div className="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700">
                <Users className="h-3.5 w-3.5" />
              </div>
              <span className="truncate flex-1">Marketing</span>
            </Link>

            <Link
              href="/analytics"
              className="group flex items-center gap-2.5 rounded-2xl px-3.5 py-1.5 text-xs text-slate-900 font-normal hover:bg-slate-100/90 hover:text-black transition-colors"
            >
              <div className="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                <Users className="h-3.5 w-3.5" />
              </div>
              <span className="truncate flex-1">Kinh doanh</span>
            </Link>
          </div>
        </div>
      </div>

      {/* Bottom Storage / Credit Widget */}
      <div className="pt-4 mt-4 border-t border-slate-200/60">
        <div className="rounded-2xl bg-slate-50/90 border border-slate-200/80 p-3.5 shadow-2xs">
          <div className="flex items-center gap-2.5">
            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
              <Cloud className="h-4 w-4" />
            </div>
            <div className="flex-1 min-w-0">
              <p className="text-xs font-semibold text-slate-800">Dung lượng / Credit</p>
              <p className="text-[11px] text-slate-500 font-normal">
                {availableCredits.toLocaleString()} / {cycleGranted.toLocaleString()} Credits
              </p>
            </div>
          </div>

          <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
            <div
              className="h-full rounded-full bg-blue-600 transition-all duration-500"
              style={{ width: `${creditPercent}%` }}
            />
          </div>

          <div className="mt-2 flex items-center justify-between text-[10px] text-slate-500 font-normal">
            <span>Dùng: <strong className="font-semibold text-slate-700">{creditPercent}%</strong></span>
            <Link href="/settings/subscription" className="text-blue-600 font-semibold hover:underline">
              Nâng cấp
            </Link>
          </div>
        </div>
      </div>
    </nav>
  );
}
