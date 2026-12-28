"use client";

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { ShieldCheck, CreditCard, Building2, ArrowLeft, Loader2, AlertTriangle, LayoutDashboard, ListOrdered } from 'lucide-react';
import { useAuthStore } from '@/stores/authStore';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';

interface AdminLayoutProps {
  children: React.ReactNode;
}

export default function AdminLayout({ children }: AdminLayoutProps) {
  const router = useRouter();
  const pathname = usePathname();
  const { user, isAuthenticated } = useAuthStore();
  const [mounted, setMounted] = useState(false);

  useEffect(() => {
    setMounted(true);
  }, []);

  const isSuperAdmin =
    user?.role === 'super_admin' ||
    Boolean((user as { is_platform_admin?: boolean } | null)?.is_platform_admin);

  useEffect(() => {
    if (mounted && !isAuthenticated) {
      router.push('/login');
    }
  }, [mounted, isAuthenticated, router]);

  if (!mounted || !isAuthenticated || !user) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[#F8FAFC]">
        <Loader2 className="h-8 w-8 animate-spin text-[#2583E9]" />
      </div>
    );
  }

  if (!isSuperAdmin) {
    return (
      <div className="flex min-h-screen flex-col items-center justify-center bg-[#F8FAFC] px-4 text-center">
        <div className="rounded-2xl border border-[#E8EDF3] bg-white p-8 shadow-sm max-w-md">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#FEF2F2] text-[#E35D5B] mb-4">
            <AlertTriangle className="h-6 w-6" />
          </div>
          <h2 className="text-xl font-semibold text-[#172B4D]">Từ chối quyền truy cập (403)</h2>
          <p className="mt-2 text-[13px] text-[#667085]">
            Khu vực Quản trị Hệ thống chỉ dành riêng cho Quản trị viên Toàn quyền (Super Admin).
          </p>
          <div className="mt-6">
            <Link href="/dashboard">
              <Button>
                <ArrowLeft className="mr-1.5 h-3.5 w-3.5" /> Trở về Trang làm việc
              </Button>
            </Link>
          </div>
        </div>
      </div>
    );
  }

  const navItems = [
    {
      label: 'Tổng quan hệ thống',
      href: '/admin',
      icon: LayoutDashboard,
      exact: true,
    },
    {
      label: 'Đơn thanh toán chuyển khoản',
      href: '/admin/payment-orders',
      icon: CreditCard,
      exact: false,
    },
    {
      label: 'Quản lý Workspaces & Credit',
      href: '/admin/workspaces',
      icon: Building2,
      exact: false,
    },
    {
      label: 'Hàng đợi tác vụ (Queue)',
      href: '/admin/queue',
      icon: ListOrdered,
      exact: false,
    },
  ];

  return (
    <div className="min-h-screen bg-[#F8FAFC] flex flex-col">
      {/* Admin Top Navigation */}
      <header className="sticky top-0 z-30 border-b border-[#E8EDF3] bg-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="flex h-14 items-center justify-between">
            <div className="flex items-center space-x-4">
              <div className="flex items-center space-x-2.5">
                <div className="flex h-8 w-8 items-center justify-center rounded-[10px] bg-[#2583E9] text-white font-bold">
                  <ShieldCheck className="h-4.5 w-4.5" />
                </div>
                <div className="flex items-center gap-2">
                  <span className="font-semibold text-sm text-[#172B4D]">Admin Portal</span>
                  <Badge variant="secondary" className="text-[10px]">
                    Super Admin
                  </Badge>
                </div>
              </div>

              {/* Navigation links */}
              <nav className="hidden md:flex space-x-1 pl-6">
                {navItems.map((item) => {
                  const Icon = item.icon;
                  const isActive = item.exact ? pathname === item.href : pathname.startsWith(item.href);

                  return (
                    <Link
                      key={item.href}
                      href={item.href}
                      className={`inline-flex items-center px-3.5 py-1.5 rounded-[10px] text-[13px] font-medium transition-colors ${
                        isActive
                          ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                          : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                      }`}
                    >
                      <Icon className="mr-1.5 h-4 w-4" />
                      {item.label}
                    </Link>
                  );
                })}
              </nav>
            </div>

            <div className="flex items-center space-x-3">
              <span className="text-xs text-[#667085] hidden sm:inline">
                {user?.email}
              </span>
              <Link href="/dashboard">
                <Button variant="outline" size="sm">
                  <ArrowLeft className="mr-1.5 h-3.5 w-3.5" /> Về Khách hàng
                </Button>
              </Link>
            </div>
          </div>
        </div>

        {/* Mobile Navigation bar */}
        <div className="flex md:hidden border-t border-[#E8EDF3] px-4 py-2 space-x-2 overflow-x-auto">
          {navItems.map((item) => {
            const Icon = item.icon;
            const isActive = item.exact ? pathname === item.href : pathname.startsWith(item.href);

            return (
              <Link
                key={item.href}
                href={item.href}
                className={`inline-flex whitespace-nowrap items-center px-3 py-1.5 rounded-[10px] text-xs font-medium transition-colors ${
                  isActive
                    ? 'bg-[#EAF3FF] text-[#2583E9] font-semibold'
                    : 'text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D]'
                }`}
              >
                <Icon className="mr-1.5 h-3.5 w-3.5" />
                {item.label}
              </Link>
            );
          })}
        </div>
      </header>

      {/* Main Content */}
      <main className="flex-1 mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        {children}
      </main>
    </div>
  );
}
