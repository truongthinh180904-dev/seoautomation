"use client";

import React from 'react';
import { Check, Sparkles, Zap, ArrowRight, Loader2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';

interface PricingTableProps {
  plans?: Plan[];
  currentPlanCode?: string;
  onSelectPlan: (plan: Plan) => void;
  isLoading?: boolean;
  isCreatingOrder?: boolean;
  selectedPlanId?: number | null;
}

export function PricingTable({
  plans = [],
  currentPlanCode = 'free',
  onSelectPlan,
  isLoading = false,
  isCreatingOrder = false,
  selectedPlanId = null,
}: PricingTableProps) {
  if (isLoading) {
    return (
      <div className="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-4">
        {[1, 2, 3, 4].map((i) => (
          <div key={i} className="flex flex-col rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <Skeleton className="h-6 w-24 mb-2" />
            <Skeleton className="h-4 w-40 mb-6" />
            <Skeleton className="h-10 w-32 mb-6" />
            <div className="space-y-3 mb-8">
              <Skeleton className="h-4 w-full" />
              <Skeleton className="h-4 w-5/6" />
              <Skeleton className="h-4 w-4/6" />
            </div>
            <Skeleton className="h-10 w-full mt-auto" />
          </div>
        ))}
      </div>
    );
  }

  return (
    <div className="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-4">
      {plans.map((plan) => {
        const isCurrent = currentPlanCode.toLowerCase() === plan.code.toLowerCase();
        const isPro = plan.code === 'pro';
        const isFree = plan.code === 'free';
        const isProcessing = isCreatingOrder && selectedPlanId === plan.id;

        return (
          <Card
            key={plan.id}
            className={`relative flex flex-col p-6 gap-0 overflow-visible transition-colors duration-200 ${
              isPro
                ? 'border-[#2583E9] ring-2 ring-[#2583E9]/15'
                : 'border-[#E8EDF3] hover:border-[#D5DFEC]'
            }`}
          >
            {isPro && (
              <div className="absolute -top-3 left-1/2 -translate-x-1/2">
                <Badge className="bg-[#2583E9] px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-white">
                  <Sparkles className="mr-1 h-3 w-3 inline" /> Phổ biến nhất
                </Badge>
              </div>
            )}

            <div className="mb-4">
              <div className="flex items-center justify-between">
                <h3 className="text-lg font-bold text-[#172B4D]">{plan.name}</h3>
                {isCurrent && (
                  <Badge variant="outline" className="border-[#16A36A]/30 bg-[#ECFDF5] text-[#16A36A] font-medium">
                    Đang sử dụng
                  </Badge>
                )}
              </div>
              <p className="mt-1 text-xs text-[#667085] line-clamp-2 min-h-[32px]">{plan.description}</p>
            </div>

            <div className="mb-6 border-b border-[#E8EDF3] pb-5">
              <div className="flex items-baseline">
                {isFree ? (
                  <span className="text-3xl font-bold text-[#172B4D]">0 đ</span>
                ) : (
                  <>
                    <span className="text-3xl font-bold text-[#172B4D]">
                      {new Intl.NumberFormat('vi-VN').format(plan.price_monthly_vnd)} đ
                    </span>
                    <span className="ml-1 text-xs font-medium text-[#667085]">/tháng</span>
                  </>
                )}
              </div>
              <p className="mt-2 text-xs font-semibold text-[#2583E9] flex items-center">
                <Zap className="mr-1 h-3.5 w-3.5" />
                {plan.credits_per_cycle.toLocaleString()} credit / chu kỳ
              </p>
            </div>

            <ul className="mb-8 space-y-2.5 text-xs text-[#667085] flex-1">
              <li className="flex items-start">
                <Check className="mr-2 h-4 w-4 shrink-0 text-[#16A36A] mt-0.5" />
                <span>Giới hạn <strong className="text-[#172B4D]">{plan.articles_limit_per_cycle}</strong> bài viết / tháng</span>
              </li>
              <li className="flex items-start">
                <Check className="mr-2 h-4 w-4 shrink-0 text-[#16A36A] mt-0.5" />
                <span>Kết nối tối đa <strong className="text-[#172B4D]">{plan.websites_limit}</strong> website WordPress</span>
              </li>
              <li className="flex items-start">
                <Check className="mr-2 h-4 w-4 shrink-0 text-[#16A36A] mt-0.5" />
                <span>Tối đa <strong className="text-[#172B4D]">{plan.max_concurrent_tasks}</strong> tác vụ chạy đồng thời</span>
              </li>
              <li className="flex items-start">
                <Check className="mr-2 h-4 w-4 shrink-0 text-[#16A36A] mt-0.5" />
                <span>Tối đa <strong className="text-[#172B4D]">{plan.max_images_per_article}</strong> ảnh mỗi bài viết</span>
              </li>
              {plan.features?.map((feature, idx) => (
                <li key={idx} className="flex items-start">
                  <Check className="mr-2 h-4 w-4 shrink-0 text-[#16A36A] mt-0.5" />
                  <span>{feature}</span>
                </li>
              ))}
            </ul>

            <div className="mt-auto">
              {isCurrent ? (
                <Button
                  disabled
                  variant="outline"
                  className="w-full bg-[#F8FAFC] text-[#98A2B3] border-[#E8EDF3] cursor-not-allowed"
                >
                  Gói hiện tại
                </Button>
              ) : isFree ? (
                <Button
                  disabled
                  variant="outline"
                  className="w-full bg-[#F8FAFC] text-[#98A2B3] border-[#E8EDF3]"
                >
                  Gói mặc định
                </Button>
              ) : (
                <Button
                  onClick={() => onSelectPlan(plan)}
                  disabled={isCreatingOrder}
                  variant={isPro ? 'default' : 'outline'}
                  className={`w-full font-semibold transition-all ${
                    isPro
                      ? ''
                      : 'border-[#172B4D] bg-[#172B4D] text-white hover:bg-[#172B4D]/90 hover:text-white'
                  }`}
                >
                  {isProcessing ? (
                    <>
                      <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                      Đang tạo đơn...
                    </>
                  ) : (
                    <>
                      Nâng cấp ngay <ArrowRight className="ml-1.5 h-4 w-4" />
                    </>
                  )}
                </Button>
              )}
            </div>
          </Card>
        );
      })}
    </div>
  );
}
