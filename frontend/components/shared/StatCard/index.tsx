import React from 'react';
import { cn } from '@/lib/utils';

interface StatCardProps {
  title: string;
  value: React.ReactNode;
  description?: string;
  icon?: React.ComponentType<{ className?: string }>;
  tone?: 'primary' | 'success' | 'warning' | 'danger' | 'neutral';
  trend?: React.ReactNode;
  className?: string;
}

const TONE_ICON_STYLES: Record<NonNullable<StatCardProps['tone']>, string> = {
  primary: 'bg-[#EAF3FF] text-[#2583E9]',
  success: 'bg-[#ECFDF5] text-[#16A36A]',
  warning: 'bg-[#FEF6E7] text-[#E9A23B]',
  danger: 'bg-[#FEF2F2] text-[#E35D5B]',
  neutral: 'bg-[#F1F5F9] text-[#667085]',
};

export function StatCard({
  title,
  value,
  description,
  icon: Icon,
  tone = 'primary',
  trend,
  className,
}: StatCardProps) {
  return (
    <div
      className={cn(
        'rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)] transition-colors hover:border-[#D5E0EC] flex flex-col justify-between',
        className
      )}
    >
      <div className="flex items-center justify-between gap-2">
        <p className="text-[13px] font-medium text-[#667085] truncate">{title}</p>
        {Icon && (
          <div
            className={cn(
              'flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px]',
              TONE_ICON_STYLES[tone]
            )}
          >
            <Icon className="h-[18px] w-[18px]" />
          </div>
        )}
      </div>
      <div className="mt-3">
        <div className="flex items-baseline gap-2">
          <p className="text-2xl font-semibold text-[#172B4D] tracking-tight">{value}</p>
          {trend}
        </div>
        {description && (
          <p className="mt-1 text-xs text-[#98A2B3] truncate">{description}</p>
        )}
      </div>
    </div>
  );
}
