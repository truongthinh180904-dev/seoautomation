'use client';

import React, { useState } from 'react';
import { useAddTrackedKeyword, CreateTrackedKeywordPayload } from '@/hooks/useRankTracker';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Loader2, Plus, Globe, Monitor, Smartphone } from 'lucide-react';

interface AddTrackedKeywordModalProps {
  isOpen: boolean;
  onClose: () => void;
  websiteId: number;
  websiteDomain: string;
}

export default function AddTrackedKeywordModal({
  isOpen,
  onClose,
  websiteId,
  websiteDomain,
}: AddTrackedKeywordModalProps) {
  const [keyword, setKeyword] = useState('');
  const [targetUrl, setTargetUrl] = useState('');
  const [country, setCountry] = useState('vn');
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
  const [trackingFrequency, setTrackingFrequency] = useState<'daily' | 'weekly'>('daily');
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const addMutation = useAddTrackedKeyword();

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!keyword.trim()) {
      setErrorMessage('Vui lòng nhập từ khóa mục tiêu.');
      return;
    }

    setErrorMessage(null);

    const payload: CreateTrackedKeywordPayload = {
      website_id: websiteId,
      keyword: keyword.trim(),
      target_url: targetUrl.trim() || undefined,
      country,
      device,
      tracking_frequency: trackingFrequency,
    };

    try {
      await addMutation.mutateAsync(payload);
      setKeyword('');
      setTargetUrl('');
      setErrorMessage(null);
      onClose();
    } catch (err: unknown) {
      const errorMsg =
        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
        (err as Error).message ||
        'Có lỗi xảy ra khi thêm từ khóa. Vui lòng thử lại.';
      setErrorMessage(errorMsg);
    }
  };

  const handleClose = () => {
    if (!addMutation.isPending) {
      setErrorMessage(null);
      onClose();
    }
  };

  return (
    <Dialog open={isOpen} onOpenChange={handleClose}>
      <DialogContent className="sm:max-w-[500px] rounded-[16px] border-[#E8EDF3]">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2 text-base font-semibold text-[#172B4D]">
            <Plus className="w-5 h-5 text-[#2583E9]" />
            Thêm từ khóa theo dõi thứ hạng
          </DialogTitle>
          <DialogDescription className="text-xs text-[#667085]">
            Theo dõi vị trí Top 100 Google Search hàng ngày cho website{' '}
            <span className="font-semibold text-[#172B4D]">{websiteDomain}</span>.
          </DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit} className="space-y-4 py-2">
          {errorMessage && (
            <div className="p-3 text-xs font-medium text-[#E35D5B] bg-[#FEF2F2] border border-[#FECACA]/60 rounded-[10px]">
              {errorMessage}
            </div>
          )}

          <div className="space-y-1.5">
            <Label htmlFor="keyword" className="text-xs font-medium text-[#172B4D]">
              Từ khóa theo dõi <span className="text-[#E35D5B]">*</span>
            </Label>
            <Input
              id="keyword"
              placeholder="VD: bọc răng sứ thẩm mỹ"
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              disabled={addMutation.isPending}
              required
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="targetUrl" className="text-xs font-medium text-[#172B4D]">
              URL bài viết mục tiêu (Tùy chọn)
            </Label>
            <Input
              id="targetUrl"
              placeholder={`VD: https://${websiteDomain}/boc-rang-su`}
              value={targetUrl}
              onChange={(e) => setTargetUrl(e.target.value)}
              disabled={addMutation.isPending}
            />
            <p className="text-[11px] text-[#98A2B3]">
              Để trống nếu muốn tự động khớp bất kỳ URL nào thuộc domain.
            </p>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div className="space-y-1.5">
              <Label className="text-xs font-medium text-[#172B4D]">Quốc gia (Vị trí)</Label>
              <Select
                value={country}
                onValueChange={(val) => {
                  if (val) setCountry(val);
                }}
                disabled={addMutation.isPending}
              >
                <SelectTrigger className="w-full rounded-[9px] border-[#E8EDF3]">
                  <SelectValue placeholder="Chọn quốc gia">
                    {country === 'vn'
                      ? 'Việt Nam (vn)'
                      : country === 'us'
                        ? 'Hoa Kỳ (us)'
                        : country === 'uk'
                          ? 'Vương Quốc Anh (uk)'
                          : 'Chọn quốc gia'}
                  </SelectValue>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="vn">
                    <span className="flex items-center gap-1.5">
                      <Globe className="w-3.5 h-3.5 text-[#667085]" />
                      Việt Nam (vn)
                    </span>
                  </SelectItem>
                  <SelectItem value="us">
                    <span className="flex items-center gap-1.5">
                      <Globe className="w-3.5 h-3.5 text-[#667085]" />
                      Hoa Kỳ (us)
                    </span>
                  </SelectItem>
                  <SelectItem value="uk">
                    <span className="flex items-center gap-1.5">
                      <Globe className="w-3.5 h-3.5 text-[#667085]" />
                      Vương Quốc Anh (uk)
                    </span>
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-1.5">
              <Label className="text-xs font-medium text-[#172B4D]">Thiết bị</Label>
              <Select
                value={device}
                onValueChange={(val) => {
                  if (val === 'desktop' || val === 'mobile') {
                    setDevice(val);
                  }
                }}
                disabled={addMutation.isPending}
              >
                <SelectTrigger className="w-full rounded-[9px] border-[#E8EDF3]">
                  <SelectValue placeholder="Chọn thiết bị">
                    {device === 'mobile' ? 'Điện thoại (Mobile)' : 'Máy tính (Desktop)'}
                  </SelectValue>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="desktop">
                    <span className="flex items-center gap-1.5">
                      <Monitor className="w-3.5 h-3.5 text-[#667085]" />
                      Máy tính (Desktop)
                    </span>
                  </SelectItem>
                  <SelectItem value="mobile">
                    <span className="flex items-center gap-1.5">
                      <Smartphone className="w-3.5 h-3.5 text-[#667085]" />
                      Điện thoại (Mobile)
                    </span>
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>

          <div className="space-y-1.5">
            <Label className="text-xs font-medium text-[#172B4D]">Tần suất kiểm tra</Label>
            <Select
              value={trackingFrequency}
              onValueChange={(val) => {
                if (val === 'daily' || val === 'weekly') {
                  setTrackingFrequency(val);
                }
              }}
              disabled={addMutation.isPending}
            >
              <SelectTrigger className="w-full rounded-[9px] border-[#E8EDF3]">
                <SelectValue placeholder="Tần suất kiểm tra">
                  {trackingFrequency === 'weekly'
                    ? 'Hàng tuần (Weekly)'
                    : 'Hàng ngày (Daily - Khuyến nghị)'}
                </SelectValue>
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="daily">Hàng ngày (Daily - Khuyến nghị)</SelectItem>
                <SelectItem value="weekly">Hàng tuần (Weekly)</SelectItem>
              </SelectContent>
            </Select>
          </div>

          <DialogFooter className="pt-2 flex items-center justify-end gap-2">
            <Button
              type="button"
              variant="outline"
              onClick={handleClose}
              disabled={addMutation.isPending}
            >
              Hủy
            </Button>
            <Button
              type="submit"
              disabled={addMutation.isPending || !keyword.trim()}
            >
              {addMutation.isPending ? (
                <>
                  <Loader2 className="w-4 h-4 mr-1.5 animate-spin" />
                  Đang thêm...
                </>
              ) : (
                'Thêm từ khóa'
              )}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
