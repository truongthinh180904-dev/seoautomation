"use client";

import React, { useState } from 'react';
import { 
  CreditCard, 
  WalletCards, 
  Zap, 
  History, 
  FileText, 
  ShieldCheck, 
  Calendar, 
  Sparkles,
  RefreshCw,
  Clock
} from 'lucide-react';
import { 
  usePlans, 
  useCurrentSubscription, 
  usePaymentOrders, 
  useCreditHistory, 
  useCreatePaymentOrder 
} from '@/hooks/useBilling';
import { PricingTable } from '@/components/features/billing/PricingTable';
import { BankTransferCard } from '@/components/features/billing/BankTransferCard';
import { PaymentOrderList } from '@/components/features/billing/PaymentOrderList';
import { CreditHistoryTable } from '@/components/features/billing/CreditHistoryTable';
import { SubmitProofDialog } from '@/components/features/billing/SubmitProofDialog';
import { Card } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { toast } from 'sonner';
import { getErrorMessage } from '@/lib/utils';

export default function SubscriptionSettingsPage() {
  const [selectedPlanForOrder, setSelectedPlanForOrder] = useState<number | null>(null);
  const [activeProofOrder, setActiveProofOrder] = useState<PaymentOrder | null>(null);
  const [isProofDialogOpen, setIsProofDialogOpen] = useState(false);
  const [pageOrders, setPageOrders] = useState(1);
  const [pageCredits, setPageCredits] = useState(1);

  // Queries
  const { data: plans, isLoading: isLoadingPlans } = usePlans();
  const { data: subData, isLoading: isLoadingSub, refetch: refetchSub } = useCurrentSubscription();
  const { data: ordersData, isLoading: isLoadingOrders } = usePaymentOrders(pageOrders);
  const { data: creditData, isLoading: isLoadingCredits } = useCreditHistory(pageCredits);

  // Mutation
  const createOrderMutation = useCreatePaymentOrder();

  const currentPlan = subData?.plan;
  const balance = subData?.balance;
  const subscription = subData?.subscription;

  // Tìm đơn hàng đang chờ thanh toán hoặc chờ xác nhận gần nhất
  const pendingOrder = ordersData?.data?.find(
    (o) => o.status === 'pending_payment' || o.status === 'pending_verification'
  );

  const handleSelectPlan = async (plan: Plan) => {
    if (plan.code === 'free') {
      toast.info('Gói Miễn phí đã được kích hoạt mặc định.');
      return;
    }

    setSelectedPlanForOrder(plan.id);

    try {
      const newOrder = await createOrderMutation.mutateAsync({
        plan_id: plan.id,
        customer_note: `Đăng ký gói ${plan.name} qua cổng thanh toán chuyển khoản`,
      });

      toast.success(
        `Đã tạo đơn hàng #${newOrder.reference_code}. Vui lòng chuyển khoản theo thông tin bên dưới.`
      );
    } catch (err: unknown) {
      toast.error(getErrorMessage(err, 'Không thể tạo đơn hàng. Vui lòng thử lại sau.'));
    } finally {
      setSelectedPlanForOrder(null);
    }
  };

  const handleOpenProofDialog = (order: PaymentOrder) => {
    setActiveProofOrder(order);
    setIsProofDialogOpen(true);
  };

  return (
    <div className="space-y-6 pb-12">
      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-4 border-b border-[#E8EDF3] pb-5">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#172B4D]">
            Gói dịch vụ & Ví Credit
          </h1>
          <p className="mt-1 text-xs text-[#667085] sm:text-sm">
            Quản lý gói đăng ký cước, nạp credit viết bài SEO và theo dõi lịch sử thanh toán chuyển khoản ngân hàng.
          </p>
        </div>
        <div className="flex items-center space-x-2">
          <Button
            variant="outline"
            size="sm"
            onClick={() => refetchSub()}
            disabled={isLoadingSub}
            className="h-8 text-xs font-medium"
          >
            <RefreshCw className={`mr-1.5 h-3.5 w-3.5 ${isLoadingSub ? 'animate-spin' : ''}`} />
            Làm mới
          </Button>
        </div>
      </div>

      {/* KPI Cards: Gói cước & Credit */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {/* Card 1: Gói hiện tại */}
        <Card className="p-5 gap-0">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Gói cước</span>
            <span className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#EAF3FF] text-[#2583E9]">
              <WalletCards className="h-4 w-4" />
            </span>
          </div>
          <div className="mt-3 flex items-baseline">
            <span className="text-2xl font-bold capitalize text-[#172B4D]">
              {currentPlan?.name ?? 'Free'}
            </span>
            <Badge variant="outline" className="ml-2 border-[#16A36A]/30 bg-[#ECFDF5] text-[#16A36A] text-[10px] font-semibold">
              {subscription?.status_label ?? 'Hoạt động'}
            </Badge>
          </div>
          <p className="mt-2 text-xs text-[#667085] flex items-center">
            <Calendar className="mr-1 h-3.5 w-3.5 text-[#98A2B3]" />
            {subscription?.current_period_end 
              ? `Hết hạn: ${new Date(subscription.current_period_end).toLocaleDateString('vi-VN')}`
              : 'Gói miễn phí vĩnh viễn'}
          </p>
        </Card>

        {/* Card 2: Credit khả dụng */}
        <Card className="p-5 gap-0">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Credit khả dụng</span>
            <span className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#FEF6E7] text-[#E9A23B]">
              <Zap className="h-4 w-4" />
            </span>
          </div>
          <div className="mt-3">
            <span className="font-mono text-2xl font-bold text-[#172B4D]">
              {balance?.available_credits?.toLocaleString() ?? 0}
            </span>
            <span className="ml-1 text-xs text-[#98A2B3] font-medium">credit</span>
          </div>
          <p className="mt-2 text-xs text-[#667085]">
            Dùng để sinh bài viết, nghiên cứu đối thủ & Imagen 4
          </p>
        </Card>

        {/* Card 3: Credit đã dùng chu kỳ này */}
        <Card className="p-5 gap-0">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Tiêu thụ chu kỳ này</span>
            <span className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#EAF3FF] text-[#3895E8]">
              <FileText className="h-4 w-4" />
            </span>
          </div>
          <div className="mt-3">
            <span className="font-mono text-2xl font-bold text-[#2583E9]">
              {balance?.cycle_used_credits?.toLocaleString() ?? 0}
            </span>
            <span className="ml-1 text-xs text-[#98A2B3] font-medium">credit</span>
          </div>
          <p className="mt-2 text-xs text-[#667085]">
            Hạn mức chu kỳ: {balance?.cycle_granted_credits?.toLocaleString() ?? 0} credit
          </p>
        </Card>

        {/* Card 4: Đơn chờ xác nhận */}
        <Card className="p-5 gap-0">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[#98A2B3]">Đơn thanh toán</span>
            <span className="flex h-8 w-8 items-center justify-center rounded-[9px] bg-[#ECFDF5] text-[#16A36A]">
              <Clock className="h-4 w-4" />
            </span>
          </div>
          <div className="mt-3">
            <span className="text-2xl font-bold text-[#172B4D]">
              {pendingOrder ? 1 : 0}
            </span>
            <span className="ml-1 text-xs text-[#98A2B3] font-medium">chờ xử lý</span>
          </div>
          <p className="mt-2 text-xs text-[#667085]">
            {pendingOrder 
              ? `Mã đơn: #${pendingOrder.reference_code}`
              : 'Không có giao dịch đang treo'}
          </p>
        </Card>
      </div>

      {/* Unified Credit Tariff Strip */}
      <div className="rounded-[14px] border border-[#2583E9]/20 bg-[#F5F9FF] p-4 space-y-2.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <p className="text-xs font-semibold text-[#172B4D] flex items-center gap-1.5">
            <Zap className="h-4 w-4 text-[#2583E9]" />
            Đồng bộ 100% Credit toàn hệ thống — Không giới hạn số bài viết, chỉ trừ theo từng tính năng:
          </p>
        </div>
        <div className="flex flex-wrap gap-2 text-[11px]">
          {[
            'Viết bài SEO 10/10: 20 cr',
            'Hàng loạt (≥10 bài): 18 cr/bài',
            'Khám phá từ khóa: 2 cr',
            'Phân tích SERP / Content Gap: 3 cr',
            'AI Content Refresh: 2 cr',
            'Claude Phân tích GA4/GSC: 2 cr',
            'Tạo ảnh AI: 5 cr',
            'Ảnh Stock & Đồng bộ GA4/GSC: 0 cr',
          ].map((item) => (
            <span
              key={item}
              className="rounded-full border border-[#2583E9]/20 bg-white px-2.5 py-1 font-medium text-[#172B4D]"
            >
              {item}
            </span>
          ))}
        </div>
      </div>

      {/* Hiển thị Card chuyển khoản nếu có đơn chờ thanh toán / chờ xác nhận */}
      {pendingOrder && (
        <div className="space-y-3">
          <div className="flex items-center space-x-2">
            <Sparkles className="h-4 w-4 text-[#E9A23B]" />
            <h2 className="text-xs font-semibold uppercase tracking-wider text-[#667085]">
              Đơn hàng cần thanh toán ngay
            </h2>
          </div>
          <BankTransferCard
            order={pendingOrder}
            onOpenSubmitProof={() => handleOpenProofDialog(pendingOrder)}
          />
        </div>
      )}

      {/* Tabs Chức Năng: Bảng giá, Lịch sử Đơn, Biến động Credit */}
      <Tabs defaultValue="pricing" className="space-y-6">
        <TabsList className="bg-[#F1F5F9] p-1 rounded-[11px] border border-[#E8EDF3]">
          <TabsTrigger value="pricing" className="text-xs font-semibold px-4 py-2 rounded-[8px]">
            <CreditCard className="mr-1.5 h-3.5 w-3.5" /> Bảng giá & Nâng cấp gói
          </TabsTrigger>
          <TabsTrigger value="orders" className="text-xs font-semibold px-4 py-2 rounded-[8px]">
            <FileText className="mr-1.5 h-3.5 w-3.5" /> Lịch sử đơn hàng ({ordersData?.meta?.total ?? 0})
          </TabsTrigger>
          <TabsTrigger value="credit_history" className="text-xs font-semibold px-4 py-2 rounded-[8px]">
            <History className="mr-1.5 h-3.5 w-3.5" /> Sổ phụ biến động Credit
          </TabsTrigger>
        </TabsList>

        {/* Tab 1: Bảng Giá */}
        <TabsContent value="pricing" className="space-y-4">
          <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <div className="mb-6">
              <h2 className="text-base font-semibold text-[#172B4D]">Chọn gói dịch vụ phù hợp</h2>
              <p className="text-xs text-[#667085] mt-1">
                Thanh toán an toàn qua hình thức chuyển khoản ngân hàng Việt Nam (VietQR 24/7). 
                Gói cước và số credit sẽ được kích hoạt ngay sau khi Admin xác nhận.
              </p>
            </div>

            <PricingTable
              plans={plans}
              currentPlanCode={currentPlan?.code}
              onSelectPlan={handleSelectPlan}
              isLoading={isLoadingPlans}
              isCreatingOrder={createOrderMutation.isPending}
              selectedPlanId={selectedPlanForOrder}
            />

            <div className="mt-8 rounded-[12px] bg-[#F8FAFC] border border-[#E8EDF3] p-4 text-xs text-[#667085] space-y-2">
              <div className="font-semibold text-[#172B4D] flex items-center">
                <ShieldCheck className="mr-1.5 h-4 w-4 text-[#2583E9]" />
                Chính sách kích hoạt gói & hoàn trả minh bạch
              </div>
              <p>
                - Mỗi đơn hàng được gắn một mã tham chiếu duy nhất dạng <code className="bg-white px-1.5 py-0.5 rounded border border-[#E8EDF3] text-[#172B4D]">SEOPRO_xxxxx</code>. Quý khách vui lòng điền chính xác nội dung này khi chuyển tiền.
              </p>
              <p>
                - Credit định kỳ được cấp mới vào ngày đầu chu kỳ đăng ký. Credit không cộng dồn qua tháng nếu gói không bật chính sách carryover.
              </p>
              <p>
                - Trong trường hợp cần hỗ trợ khẩn cấp, vui lòng liên hệ bộ phận hỗ trợ kỹ thuật qua Hotline/Zalo hiển thị trên hệ thống.
              </p>
            </div>
          </div>
        </TabsContent>

        {/* Tab 2: Lịch sử đơn thanh toán */}
        <TabsContent value="orders" className="space-y-4">
          <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <div className="mb-4 flex items-center justify-between">
              <div>
                <h2 className="text-[15px] font-semibold text-[#172B4D]">Danh sách đơn hàng chuyển khoản</h2>
                <p className="text-xs text-[#667085] mt-0.5">
                  Theo dõi trạng thái duyệt đơn, xem mã tham chiếu và minh chứng thanh toán.
                </p>
              </div>
            </div>

            <PaymentOrderList
              orders={ordersData?.data ?? []}
              onSelectOrder={(order) => {
                setActiveProofOrder(order);
                // Nếu order đang pending thì mở form nộp proof
                if (order.status === 'pending_payment') {
                  setIsProofDialogOpen(true);
                } else {
                  toast.info(`Đơn hàng #${order.reference_code}: ${order.status_label}`);
                }
              }}
              onOpenSubmitProof={handleOpenProofDialog}
              isLoading={isLoadingOrders}
            />

            {/* Pagination */}
            {ordersData?.meta && ordersData.meta.last_page > 1 && (
              <div className="mt-4 flex items-center justify-end space-x-2">
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => setPageOrders((p) => Math.max(1, p - 1))}
                  disabled={pageOrders <= 1}
                  className="h-8 text-xs"
                >
                  Trang trước
                </Button>
                <span className="text-xs text-[#667085] font-medium">
                  Trang {pageOrders} / {ordersData.meta.last_page}
                </span>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => setPageOrders((p) => p + 1)}
                  disabled={pageOrders >= ordersData.meta.last_page}
                  className="h-8 text-xs"
                >
                  Trang sau
                </Button>
              </div>
            )}
          </div>
        </TabsContent>

        {/* Tab 3: Sổ phụ biến động Credit */}
        <TabsContent value="credit_history" className="space-y-4">
          <div className="rounded-[14px] border border-[#E8EDF3] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
            <div className="mb-4">
              <h2 className="text-[15px] font-semibold text-[#172B4D]">Sổ cái lịch sử Credit</h2>
              <p className="text-xs text-[#667085] mt-0.5">
                Chi tiết mọi giao dịch nạp, trừ credit viết bài và điều chỉnh thủ công của workspace.
              </p>
            </div>

            <CreditHistoryTable
              transactions={creditData?.data ?? []}
              isLoading={isLoadingCredits}
            />

            {/* Pagination */}
            {creditData?.meta && creditData.meta.last_page > 1 && (
              <div className="mt-4 flex items-center justify-end space-x-2">
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => setPageCredits((p) => Math.max(1, p - 1))}
                  disabled={pageCredits <= 1}
                  className="h-8 text-xs"
                >
                  Trang trước
                </Button>
                <span className="text-xs text-[#667085] font-medium">
                  Trang {pageCredits} / {creditData.meta.last_page}
                </span>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => setPageCredits((p) => p + 1)}
                  disabled={pageCredits >= creditData.meta.last_page}
                  className="h-8 text-xs"
                >
                  Trang sau
                </Button>
              </div>
            )}
          </div>
        </TabsContent>
      </Tabs>

      {/* Dialog nộp ảnh minh chứng */}
      <SubmitProofDialog
        open={isProofDialogOpen}
        onOpenChange={setIsProofDialogOpen}
        order={activeProofOrder}
      />
    </div>
  );
}
