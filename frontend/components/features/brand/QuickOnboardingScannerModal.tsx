'use client';

import React, { useState } from 'react';
import { Globe, Sparkles, Loader2, CheckCircle2, Link2, Building2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from '@/components/ui/dialog';
import { toast } from 'sonner';
import { useScanWebsiteBrand, WebsiteScanResult } from '@/hooks/useBrandKnowledge';

interface QuickOnboardingScannerModalProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  defaultWebsiteId?: number | null;
  onProfileCreated?: () => void;
}

export function QuickOnboardingScannerModal({
  open,
  onOpenChange,
  defaultWebsiteId,
  onProfileCreated,
}: QuickOnboardingScannerModalProps) {
  const [brandName, setBrandName] = useState('');
  const [websiteUrl, setWebsiteUrl] = useState('');
  const [mainProducts, setMainProducts] = useState('');
  const [contentGoal, setContentGoal] = useState('Tăng traffic SEO tự nhiên và chuyển đổi khách hàng');
  const [scanResult, setScanResult] = useState<WebsiteScanResult | null>(null);

  const scanMutation = useScanWebsiteBrand();

  const handleScan = async (saveProfile: boolean) => {
    if (!websiteUrl.trim()) {
      toast.error('Vui lòng nhập đường dẫn website doanh nghiệp.');
      return;
    }

    try {
      const result = await scanMutation.mutateAsync({
        website_url: websiteUrl.trim(),
        brand_name: brandName.trim() || undefined,
        main_products_services: mainProducts.trim() || undefined,
        content_goal: contentGoal.trim() || undefined,
        save_profile: saveProfile,
        website_id: defaultWebsiteId || undefined,
      });

      setScanResult(result);

      if (saveProfile) {
        toast.success('Đã quét website và tạo Hồ sơ Doanh nghiệp thành công!');
        onProfileCreated?.();
        onOpenChange(false);
        setScanResult(null);
      } else {
        toast.success(`Đã quét xong ${result.scanned_pages.length} trang và phát hiện ${result.internal_urls.length} URL nội bộ.`);
      }
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Không thể quét website. Vui lòng kiểm tra lại URL.';
      toast.error(message);
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="w-[95vw] sm:max-w-2xl rounded-[16px] border-[#E8EDF3] bg-white p-6 max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2 text-lg font-semibold text-[#172B4D]">
            <Sparkles className="h-5 w-5 text-[#2583E9]" />
            Thiết lập nhanh &amp; Quét Website Doanh nghiệp
          </DialogTitle>
          <DialogDescription className="text-xs text-[#667085]">
            Nhập ngắn gọn thông tin doanh nghiệp và link web — hệ thống sẽ tự động quét trang chủ, giới thiệu, dịch vụ &amp; sitemap để tạo Hồ sơ Thương hiệu (Skill) và danh sách link nội bộ.
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4 py-2">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-[#172B4D]">1. Đường dẫn Website *</label>
              <div className="relative">
                <Globe className="h-4 w-4 text-[#98A2B3] absolute left-3 top-2.5" />
                <Input
                  placeholder="https://tencongty.vn"
                  value={websiteUrl}
                  onChange={(e) => setWebsiteUrl(e.target.value)}
                  className="pl-9 rounded-[9px]"
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-[#172B4D]">2. Tên Doanh nghiệp / Thương hiệu</label>
              <div className="relative">
                <Building2 className="h-4 w-4 text-[#98A2B3] absolute left-3 top-2.5" />
                <Input
                  placeholder="Để trống để AI tự nhận diện"
                  value={brandName}
                  onChange={(e) => setBrandName(e.target.value)}
                  className="pl-9 rounded-[9px]"
                />
              </div>
            </div>
          </div>

          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-[#172B4D]">3. Sản phẩm / Dịch vụ chủ lực (ngắn gọn, cách nhau bằng dấu phẩy)</label>
            <Input
              placeholder="VD: Bọc răng sứ, Trồng răng Implant, Niềng răng Invisalign"
              value={mainProducts}
              onChange={(e) => setMainProducts(e.target.value)}
              className="rounded-[9px]"
            />
          </div>

          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-[#172B4D]">4. Mục tiêu nội dung SEO</label>
            <Input
              placeholder="VD: Thu hút khách hàng tìm dịch vụ tại TP.HCM và đặt lịch tư vấn"
              value={contentGoal}
              onChange={(e) => setContentGoal(e.target.value)}
              className="rounded-[9px]"
            />
          </div>

          {scanResult && (
            <div className="rounded-[12px] border border-[#16A36A]/20 bg-[#ECFDF5] p-4 space-y-3">
              <div className="flex items-center justify-between flex-wrap gap-2">
                <div className="flex items-center gap-2 text-[#16A36A] font-semibold text-sm">
                  <CheckCircle2 className="h-4 w-4 text-[#16A36A]" />
                  Kết quả quét: {scanResult.profile_draft.brand_name || 'Doanh nghiệp'}
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant="secondary" className="rounded-full bg-white text-[#172B4D] border border-[#E8EDF3]">
                    {scanResult.scanned_pages.length} trang đã quét
                  </Badge>
                  <Badge variant="secondary" className="rounded-full bg-[#EAF3FF] text-[#2583E9]">
                    <Link2 className="h-3 w-3 mr-1" />
                    {scanResult.internal_urls.length} URL Internal Link
                  </Badge>
                </div>
              </div>

              {scanResult.profile_draft.tagline && (
                <p className="text-xs text-[#172B4D]">
                  <span className="font-semibold">Mô tả:</span> {String(scanResult.profile_draft.tagline)}
                </p>
              )}

              {Array.isArray(scanResult.profile_draft.unique_selling_points) &&
                scanResult.profile_draft.unique_selling_points.length > 0 && (
                  <div className="space-y-1">
                    <p className="text-xs font-semibold text-[#172B4D]">Điểm mạnh / USP nhận diện được:</p>
                    <div className="flex flex-wrap gap-1.5">
                      {scanResult.profile_draft.unique_selling_points.slice(0, 5).map((usp, idx) => (
                        <Badge key={idx} variant="outline" className="rounded-full bg-white border-[#E8EDF3] text-[#172B4D] text-[11px]">
                          {String(usp)}
                        </Badge>
                      ))}
                    </div>
                  </div>
                )}
            </div>
          )}
        </div>

        <DialogFooter className="flex flex-col sm:flex-row gap-2 pt-2">
          <Button
            type="button"
            variant="outline"
            disabled={scanMutation.isPending}
            onClick={() => handleScan(false)}
            className="rounded-[9px] border-[#E8EDF3] text-[#172B4D]"
          >
            {scanMutation.isPending ? (
              <Loader2 className="h-4 w-4 mr-2 animate-spin" />
            ) : (
              <Globe className="h-4 w-4 mr-2 text-[#2583E9]" />
            )}
            Quét &amp; Xem trước
          </Button>
          <Button
            type="button"
            disabled={scanMutation.isPending}
            onClick={() => handleScan(true)}
            className="rounded-[9px] bg-[#2583E9] hover:bg-[#1474D4] text-white"
          >
            {scanMutation.isPending ? (
              <Loader2 className="h-4 w-4 mr-2 animate-spin" />
            ) : (
              <Sparkles className="h-4 w-4 mr-2" />
            )}
            Quét &amp; Lưu thành Skill Doanh nghiệp
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
