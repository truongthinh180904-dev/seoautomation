'use client';

import React, { useState } from 'react';
import { PenTool, Plus, Trash2, Loader2, CheckCircle2, ShieldCheck } from 'lucide-react';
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
import {
  BrandKnowledgeBase,
  StyleExtractResult,
  useExtractStyleBlueprint,
} from '@/hooks/useBrandKnowledge';

interface StyleCloningModalProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  brands: BrandKnowledgeBase[];
  defaultBrandId?: number | null;
}

export function StyleCloningModal({
  open,
  onOpenChange,
  brands,
  defaultBrandId,
}: StyleCloningModalProps) {
  const [selectedBrandId, setSelectedBrandId] = useState<string>(
    defaultBrandId ? String(defaultBrandId) : brands[0]?.id ? String(brands[0].id) : ''
  );
  const [styleName, setStyleName] = useState('');
  const [urls, setUrls] = useState<string[]>(['']);
  const [result, setResult] = useState<StyleExtractResult | null>(null);

  const extractMutation = useExtractStyleBlueprint();

  const handleAddUrl = () => {
    if (urls.length >= 3) return;
    setUrls([...urls, '']);
  };

  const handleUpdateUrl = (index: number, value: string) => {
    const next = [...urls];
    next[index] = value;
    setUrls(next);
  };

  const handleRemoveUrl = (index: number) => {
    if (urls.length <= 1) return;
    setUrls(urls.filter((_, idx) => idx !== index));
  };

  const handleExtract = async () => {
    const cleanUrls = urls.map((u) => u.trim()).filter(Boolean);
    if (cleanUrls.length === 0) {
      toast.error('Vui lòng nhập ít nhất 1 đường dẫn bài viết mẫu.');
      return;
    }

    try {
      const res = await extractMutation.mutateAsync({
        urls: cleanUrls,
        brand_knowledge_id: selectedBrandId ? Number(selectedBrandId) : undefined,
        style_name: styleName.trim() || undefined,
      });

      setResult(res);
      toast.success(
        selectedBrandId
          ? 'Đã trích xuất văn phong & gắn vào Hồ sơ Doanh nghiệp thành công!'
          : 'Đã trích xuất khuôn văn phong (Style Blueprint) thành công!'
      );
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Không thể phân tích bài viết mẫu.';
      toast.error(message);
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="w-[95vw] sm:max-w-2xl rounded-2xl p-6 max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2 text-lg">
            <PenTool className="h-5 w-5 text-violet-600" />
            Copy Văn Phong từ Link Bài Viết Mẫu (Style Cloning)
          </DialogTitle>
          <DialogDescription>
            Dán 1–3 link bài viết có cách trình bày &amp; giọng văn bạn thích. Hệ thống sẽ học <strong>khuôn văn phong</strong> và lưu lại để tái sử dụng ($0 phí phân tích lại), trong khi <strong>nội dung &amp; dữ liệu vẫn lấy từ Top 3 SERP</strong>.
          </DialogDescription>
        </DialogHeader>

        <div className="rounded-xl border border-violet-200 bg-violet-50/70 px-3.5 py-2.5 flex items-center gap-2 text-xs text-violet-800">
          <ShieldCheck className="h-4 w-4 text-violet-600 shrink-0" />
          <span>
            Cam kết tách biệt: <strong>Chỉ học văn phong, nhịp câu, bố cục trình bày &amp; CTA</strong> — tuyệt đối không sao chép thông tin hay bịa dữ liệu từ bài mẫu.
          </span>
        </div>

        <div className="space-y-4 py-1">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div className="space-y-1.5">
              <label className="text-xs font-medium text-slate-700">Gắn vào Hồ sơ Doanh nghiệp (Skill)</label>
              <select
                value={selectedBrandId}
                onChange={(e) => setSelectedBrandId(e.target.value)}
                className="w-full h-9 rounded-md border border-slate-200 bg-white px-3 text-sm text-slate-800"
              >
                <option value="">-- Chỉ phân tích xem trước --</option>
                {brands.map((b) => (
                  <option key={b.id} value={String(b.id)}>
                    {b.brand_name}
                  </option>
                ))}
              </select>
            </div>

            <div className="space-y-1.5">
              <label className="text-xs font-medium text-slate-700">Tên gọi phong cách (Tùy chọn)</label>
              <Input
                placeholder="VD: Văn phong chuyên gia dễ hiểu"
                value={styleName}
                onChange={(e) => setStyleName(e.target.value)}
              />
            </div>
          </div>

          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <label className="text-xs font-medium text-slate-700">Link bài viết mẫu (Tối đa 3 link)</label>
              {urls.length < 3 && (
                <Button type="button" variant="ghost" size="sm" onClick={handleAddUrl} className="h-7 text-xs text-violet-700">
                  <Plus className="h-3.5 w-3.5 mr-1" /> Thêm link
                </Button>
              )}
            </div>
            {urls.map((u, idx) => (
              <div key={idx} className="flex items-center gap-2">
                <Input
                  placeholder={`https://example.com/bai-viet-mau-${idx + 1}`}
                  value={u}
                  onChange={(e) => handleUpdateUrl(idx, e.target.value)}
                />
                {urls.length > 1 && (
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    onClick={() => handleRemoveUrl(idx)}
                    className="text-slate-400 hover:text-rose-600"
                  >
                    <Trash2 className="h-4 w-4" />
                  </Button>
                )}
              </div>
            ))}
          </div>

          {result && (
            <div className="rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 space-y-2.5 text-xs">
              <div className="flex items-center justify-between">
                <span className="font-semibold text-emerald-800 flex items-center gap-1.5">
                  <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                  Style Blueprint: {result.style_blueprint.style_name || 'Đã trích xuất'}
                </span>
                <Badge variant="secondary" className="bg-white text-emerald-700">
                  Đã lưu tái sử dụng
                </Badge>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                <div><strong>Giọng văn:</strong> {result.style_blueprint.voice_and_tone}</div>
                <div><strong>Xưng hô:</strong> {result.style_blueprint.pronoun_usage}</div>
                <div><strong>Mở bài (Hook):</strong> {result.style_blueprint.opening_hook_style}</div>
                <div><strong>Nhịp đoạn văn:</strong> {result.style_blueprint.paragraph_rhythm}</div>
                <div className="sm:col-span-2"><strong>Tiêu đề H2/H3:</strong> {result.style_blueprint.heading_style}</div>
                <div className="sm:col-span-2"><strong>Kết bài &amp; CTA:</strong> {result.style_blueprint.closing_cta_style}</div>
              </div>
            </div>
          )}
        </div>

        <DialogFooter className="pt-2">
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Đóng
          </Button>
          <Button
            type="button"
            disabled={extractMutation.isPending}
            onClick={handleExtract}
            className="bg-violet-600 hover:bg-violet-700 text-white"
          >
            {extractMutation.isPending ? (
              <Loader2 className="h-4 w-4 mr-2 animate-spin" />
            ) : (
              <PenTool className="h-4 w-4 mr-2" />
            )}
            Phân tích &amp; Học Văn Phong
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
