"use client";

import Link from 'next/link';
import { Loader2, WalletCards, Coins, FileText, Sparkles } from 'lucide-react';
import { useUsageAnalytics } from '@/hooks/useAnalytics';
import { useCurrentSubscription } from '@/hooks/useBilling';
import { Button } from '@/components/ui/button';

const PRICING_LABELS: Record<string, { label: string; desc: string }> = {
  standard_article: { label: 'Viết bài chuẩn SEO 10/10 (1 bài)', desc: 'Full 4 bước: Outline + Claude Sonnet + SEO Meta/FAQ + QA' },
  bulk_article_unit: { label: 'Sản xuất hàng loạt (từ 10 bài trở lên)', desc: 'Ưu đãi giảm 10% đơn giá credit mỗi bài' },
  keyword_research: { label: 'Khám phá từ khóa AI (50 từ khóa)', desc: 'Phân tích Search Intent & gợi ý cụm chủ đề' },
  serp_analysis: { label: 'Phân tích đối thủ Top 10 SERP', desc: 'Cào cấu trúc đối thủ & bảng benchmark' },
  content_gap: { label: 'Phân tích Khoảng trống Nội dung', desc: 'Tìm từ khóa đối thủ có nhưng bạn chưa có' },
  content_optimization_plan: { label: 'AI Content Refresh (Làm mới bài)', desc: 'Cập nhật nội dung tụt hạng theo dữ liệu GA4/GSC' },
  claude_seo_analysis: { label: 'Phân tích GA4 & GSC (Claude API)', desc: 'Nhận định chiến lược & sinh đề xuất Aura 1-Click' },
  seo_autofix: { label: 'Auto-fix SEO tự động', desc: 'Chuẩn hóa Meta Title, Description & FAQ' },
  image_generation: { label: 'Tạo ảnh minh họa AI (1 ảnh)', desc: 'Ảnh Stock Pexels/Unsplash hoàn toàn 0 credit' },
  serp_lookup: { label: 'Kiểm tra thứ hạng từ khóa', desc: 'Quét Top 100 Google SERP' },
};

const ACTION_LABELS: Record<string, string> = {
  article_generation: 'Viết bài SEO',
  bulk_batch: 'Sản xuất hàng loạt',
  bulk_batch_article: 'Bài viết trong lô hàng loạt',
  keyword_research: 'Khám phá từ khóa',
  serp_analysis: 'Phân tích SERP',
  content_gap: 'Phân tích Content Gap',
  content_optimization_plan: 'AI Content Refresh',
  image_generation: 'Tạo ảnh AI',
};

export default function UsageAnalyticsPage() {
  const { data, isLoading } = useUsageAnalytics();
  const subQuery = useCurrentSubscription();
  const usage = data as UsageAnalytics | undefined;

  if (isLoading) {
    return (
      <div className="flex h-[60vh] items-center justify-center">
        <Loader2 className="h-8 w-8 animate-spin text-[#2583E9]" />
      </div>
    );
  }

  if (!usage) {
    return (
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 text-sm text-[#667085] shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        Không tải được dữ liệu tiêu thụ Credit.
      </div>
    );
  }

  const availableCredits = subQuery.data?.balance?.available_credits ?? 0;
  const creditsUsed = usage.quota.creditsUsed ?? subQuery.data?.balance?.cycle_used_credits ?? 0;
  const creditsLimit = usage.quota.creditsLimit ?? subQuery.data?.balance?.cycle_granted_credits ?? 100;
  const percent = creditsLimit > 0 ? Math.min(100, Math.round((creditsUsed / creditsLimit) * 100)) : 0;

  const creditActions = Object.entries(usage.credits_by_action ?? {});
  const pricingEntries = Object.entries(usage.credit_pricing ?? {
    standard_article: 20,
    bulk_article_unit: 18,
    keyword_research: 2,
    serp_analysis: 3,
    content_gap: 3,
    content_optimization_plan: 2,
    claude_seo_analysis: 2,
    seo_autofix: 2,
    image_generation: 5,
    serp_lookup: 1,
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#172B4D]">
            Tiêu Thụ Credit &amp; Biểu Phí Thống Nhất
          </h1>
          <p className="mt-1 text-sm text-[#667085]">
            Hệ thống đồng bộ 100% bằng Credit — không giới hạn số bài viết, chỉ trừ đúng số Credit cho từng tính năng bạn sử dụng.
          </p>
        </div>
        <Link href="/settings/subscription">
          <Button className="bg-[#2583E9] hover:bg-[#1474D4] text-white text-xs font-semibold">
            Nạp thêm Credit
          </Button>
        </Link>
      </div>

      {/* 3 Pure Credit KPI Cards */}
      <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Credit khả dụng</span>
            <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#FEF6E7] text-[#E9A23B]">
              <Coins className="h-4.5 w-4.5" />
            </div>
          </div>
          <p className="mt-2 text-2xl font-bold text-[#172B4D] font-mono">
            {availableCredits.toLocaleString()} <span className="text-sm font-normal text-[#667085]">credits</span>
          </p>
          <p className="mt-1.5 text-xs text-[#667085]">
            Gói hiện tại: <strong className="capitalize text-[#172B4D]">{subQuery.data?.plan?.name ?? usage.subscription.plan.name}</strong>
          </p>
        </div>

        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Credit đã dùng chu kỳ này</span>
            <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#EAF3FF] text-[#2583E9]">
              <WalletCards className="h-4.5 w-4.5" />
            </div>
          </div>
          <p className="mt-2 text-2xl font-bold text-[#172B4D] font-mono">
            {creditsUsed.toLocaleString()}
            <span className="text-sm font-normal text-[#98A2B3]"> / {creditsLimit.toLocaleString()} cr</span>
          </p>
          <div className="mt-3 h-2 rounded-full bg-[#F1F5F9] overflow-hidden">
            <div className="h-2 rounded-full bg-[#2583E9]" style={{ width: `${percent}%` }} />
          </div>
        </div>

        <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Bài viết đã tạo kỳ này</span>
            <div className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-[#ECFDF5] text-[#16A36A]">
              <FileText className="h-4.5 w-4.5" />
            </div>
          </div>
          <p className="mt-2 text-2xl font-bold text-[#172B4D] font-mono">
            {usage.quota.articlesUsed} <span className="text-sm font-normal text-[#16A36A]">bài</span>
          </p>
          <p className="mt-1.5 text-xs text-[#667085]">Không giới hạn số bài — chỉ tính theo số dư Credit</p>
        </div>
      </div>

      {/* Breakdown of Credits Used by Action */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <h2 className="text-[15px] font-semibold text-[#172B4D]">Credit đã tiêu thụ theo loại tác vụ (Tháng này)</h2>
        <div className="mt-4 space-y-2.5">
          {creditActions.length === 0 ? (
            <p className="text-sm text-[#667085]">Chưa có giao dịch trừ Credit nào trong tháng này.</p>
          ) : (
            creditActions.map(([action, credits]) => (
              <div key={action} className="flex items-center justify-between rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] px-4 py-3">
                <span className="text-sm font-medium text-[#172B4D]">{ACTION_LABELS[action] || action}</span>
                <span className="text-sm font-semibold text-[#2583E9] font-mono">{credits.toLocaleString()} credits</span>
              </div>
            ))
          )}
        </div>
      </div>

      {/* Unified Credit Tariff Table */}
      <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <div className="flex items-center gap-2 mb-4">
          <Sparkles className="h-4 w-4 text-[#2583E9]" />
          <h2 className="text-[15px] font-semibold text-[#172B4D]">Bảng Quy Đổi Credit Thống Nhất Toàn Hệ Thống</h2>
        </div>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-2.5">
          {pricingEntries.map(([key, cost]) => {
            const meta = PRICING_LABELS[key];
            return (
              <div key={key} className="flex items-center justify-between gap-3 rounded-[10px] border border-[#E8EDF3] bg-[#F8FAFC] px-4 py-3">
                <div className="min-w-0">
                  <p className="text-xs font-semibold text-[#172B4D]">{meta?.label || key}</p>
                  {meta?.desc && <p className="text-[11px] text-[#667085] mt-0.5">{meta.desc}</p>}
                </div>
                <span className="shrink-0 rounded-full bg-[#EAF3FF] px-3 py-1 text-xs font-bold text-[#2583E9] font-mono">
                  {cost} credit
                </span>
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}
