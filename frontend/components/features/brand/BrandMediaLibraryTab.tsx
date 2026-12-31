"use client";

import React, { useEffect, useRef, useState } from 'react';
import {
  ImageIcon,
  UploadCloud,
  Trash2,
  Edit3,
  Check,
  X,
  ExternalLink,
  Loader2,
  Sparkles,
  FileImage,
  Globe,
  Wand2,
  Building2,
  Copy,
  ShieldCheck,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { toast } from 'sonner';
import {
  BrandKnowledgeBase,
  BrandMediaItem,
  MediaPoolType,
  useBrandMediaActions,
  useBrandMediaPools,
} from '@/hooks/useBrandKnowledge';
import { resolveStorageUrl } from '@/lib/utils/html';

interface BrandMediaLibraryTabProps {
  profiles: BrandKnowledgeBase[];
  initialProfileId?: number | null;
}

const POOL_CONFIG: Record<
  MediaPoolType,
  {
    title: string;
    shortTitle: string;
    description: string;
    ratioBadge: string;
    folderHint: string;
    accentBg: string;
    accentText: string;
    accentBorder: string;
    icon: React.ComponentType<{ className?: string }>;
  }
> = {
  brand: {
    title: 'Kho ảnh thực tế Doanh nghiệp',
    shortTitle: 'Ảnh thực tế',
    description:
      'Ảnh chụp thật của doanh nghiệp. Ưu tiên số 1 (~50% số ảnh mỗi bài) và tự xoay vòng tránh lặp lại.',
    ratioBadge: '50% · Ưu tiên số 1',
    folderHint: '/storage/media/brand/...',
    accentBg: 'bg-[#EAF3FF]',
    accentText: 'text-[#2583E9]',
    accentBorder: 'border-[#2583E9]',
    icon: Building2,
  },
  stock: {
    title: 'Kho ảnh Unsplash / Stock',
    shortTitle: 'Unsplash / Stock',
    description:
      'Ảnh Stock sạch bản quyền đã lọc khớp từng H2 (~30% số ảnh bài). Tự tải về nén WebP sắc nét & lưu vào kho để tái sử dụng.',
    ratioBadge: '30% · Theo từng H2',
    folderHint: '/storage/media/stock/...',
    accentBg: 'bg-[#ECFDF5]',
    accentText: 'text-[#16A36A]',
    accentBorder: 'border-[#16A36A]',
    icon: Globe,
  },
  ai: {
    title: 'Kho ảnh Gemini AI',
    shortTitle: 'Gemini AI',
    description:
      'Ảnh AI bối cảnh đặc thù (~20% + bù khi Stock không khớp). Tự nén WebP lưu kho để các bài sau tái sử dụng với chi phí 0đ.',
    ratioBadge: '20% · Tái sử dụng 0đ',
    folderHint: '/storage/media/ai/...',
    accentBg: 'bg-[#F5F3FF]',
    accentText: 'text-[#7C3AED]',
    accentBorder: 'border-[#7C3AED]',
    icon: Wand2,
  },
};

const POOL_ORDER: MediaPoolType[] = ['brand', 'stock', 'ai'];

export function BrandMediaLibraryTab({ profiles, initialProfileId }: BrandMediaLibraryTabProps) {
  const defaultProfile =
    profiles.find((p) => p.id === initialProfileId) ||
    profiles.find((p) => p.is_default) ||
    profiles[0] ||
    null;

  const [selectedProfileId, setSelectedProfileId] = useState<number | undefined>(defaultProfile?.id);
  const [activePool, setActivePool] = useState<MediaPoolType>('brand');
  const [defaultAlt, setDefaultAlt] = useState<string>('');
  const [defaultCaption, setDefaultCaption] = useState<string>('');
  const [isDragging, setIsDragging] = useState<boolean>(false);
  const [editingKey, setEditingKey] = useState<string | null>(null);
  const [editAlt, setEditAlt] = useState<string>('');
  const [editCaption, setEditCaption] = useState<string>('');
  const [copiedKey, setCopiedKey] = useState<string | null>(null);

  const fileInputRef = useRef<HTMLInputElement | null>(null);

  useEffect(() => {
    if (initialProfileId && profiles.some((p) => p.id === initialProfileId)) {
      setSelectedProfileId(initialProfileId);
      return;
    }
    if (!selectedProfileId || !profiles.some((p) => p.id === selectedProfileId)) {
      const next = profiles.find((p) => p.is_default) || profiles[0];
      setSelectedProfileId(next?.id);
    }
  }, [profiles, initialProfileId, selectedProfileId]);

  const activeProfile = profiles.find((p) => p.id === selectedProfileId) || null;
  const { data: poolsData, isLoading } = useBrandMediaPools(selectedProfileId);
  const { upload, updateItem, removeItem } = useBrandMediaActions(selectedProfileId);

  const items: BrandMediaItem[] = poolsData?.[activePool] ?? [];
  const counts = poolsData?.counts ?? { brand: 0, stock: 0, ai: 0, total: 0 };
  const currentPoolMeta = POOL_CONFIG[activePool];
  const CurrentPoolIcon = currentPoolMeta.icon;

  const getItemKey = (item: BrandMediaItem) => item.local_path || item.source_url || item.public_url;

  const handleFilesSelected = async (fileList: FileList | File[] | null) => {
    if (!fileList || !selectedProfileId) return;
    const files = Array.from(fileList).filter((f) => f.type.startsWith('image/'));
    if (files.length === 0) {
      toast.error('Vui lòng chọn tệp hình ảnh hợp lệ (JPG, PNG, WebP).');
      return;
    }

    try {
      const res = await upload.mutateAsync({
        id: selectedProfileId,
        pool: activePool,
        files: files.slice(0, 15),
        alt: defaultAlt,
        caption: defaultCaption,
      });

      const uploadedCount = res.uploaded.length;
      const skippedCount = res.skipped_duplicates?.length ?? 0;

      if (uploadedCount > 0 && skippedCount > 0) {
        toast.success(
          `Đã tải lên & nén WebP ${uploadedCount} ảnh vào ${currentPoolMeta.shortTitle}; bỏ qua ${skippedCount} ảnh trùng đã có trong kho.`
        );
      } else if (uploadedCount > 0) {
        toast.success(`Đã tải lên & nén WebP thành công ${uploadedCount} ảnh vào ${currentPoolMeta.shortTitle}!`);
      } else if (skippedCount > 0) {
        toast.info(`Bỏ qua ${skippedCount} ảnh vì đã tồn tại trong kho (chống lưu trùng).`);
      }

      setDefaultAlt('');
      setDefaultCaption('');
      if (fileInputRef.current) {
        fileInputRef.current.value = '';
      }
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Không thể tải hình ảnh lên.';
      toast.error(msg);
    }
  };

  const startEditing = (item: BrandMediaItem) => {
    setEditingKey(getItemKey(item));
    setEditAlt(item.alt || '');
    setEditCaption(item.caption || '');
  };

  const handleSaveEdit = async (item: BrandMediaItem) => {
    if (!selectedProfileId) return;
    try {
      await updateItem.mutateAsync({
        id: selectedProfileId,
        pool: activePool,
        local_path: item.local_path || '',
        source_url: item.source_url,
        alt: editAlt,
        caption: editCaption,
      });
      toast.success('Đã cập nhật Alt & chú thích hình ảnh.');
      setEditingKey(null);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Không thể cập nhật thông tin hình ảnh.';
      toast.error(msg);
    }
  };

  const handleDelete = async (item: BrandMediaItem) => {
    if (!selectedProfileId) return;
    if (!window.confirm(`Xóa hình ảnh "${item.alt || item.local_path || item.source_url}" khỏi ${currentPoolMeta.title}?`)) {
      return;
    }
    try {
      await removeItem.mutateAsync({
        id: selectedProfileId,
        pool: activePool,
        local_path: item.local_path || '',
        source_url: item.source_url,
      });
      toast.success(`Đã xóa hình ảnh khỏi ${currentPoolMeta.shortTitle}.`);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Không thể xóa hình ảnh.';
      toast.error(msg);
    }
  };

  const handleCopyPath = async (item: BrandMediaItem) => {
    const pathToCopy = item.public_url || (item.local_path ? `/storage/${item.local_path}` : item.source_url || '');
    if (!pathToCopy) return;
    try {
      await navigator.clipboard.writeText(pathToCopy);
      const key = getItemKey(item);
      setCopiedKey(key);
      toast.success('Đã sao chép đường dẫn kho ảnh.');
      setTimeout(() => setCopiedKey((prev) => (prev === key ? null : prev)), 1800);
    } catch {
      toast.error('Không thể sao chép đường dẫn.');
    }
  };

  if (profiles.length === 0) {
    return (
      <Card className="rounded-[14px] border-dashed border-[#E8EDF3] bg-white py-12 text-center shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <CardContent className="space-y-3">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#EAF3FF] text-[#2583E9]">
            <ImageIcon className="h-6 w-6" />
          </div>
          <h3 className="text-base font-semibold text-[#172B4D]">Chưa có Hồ sơ Doanh nghiệp</h3>
          <p className="text-xs text-[#667085] max-w-md mx-auto">
            Hãy tạo Hồ sơ Doanh nghiệp trước để bắt đầu tải lên và quản lý 3 kho hình ảnh của dự án.
          </p>
        </CardContent>
      </Card>
    );
  }

  return (
    <div className="space-y-6">
      {/* Bộ chọn 3 kho ảnh tách biệt (Thực tế / Unsplash-Stock / Gemini AI) */}
      <div className="grid gap-3 md:grid-cols-3">
        {POOL_ORDER.map((poolKey) => {
          const cfg = POOL_CONFIG[poolKey];
          const Icon = cfg.icon;
          const isActive = activePool === poolKey;
          const poolCount = counts[poolKey];

          return (
            <button
              key={poolKey}
              type="button"
              onClick={() => {
                setActivePool(poolKey);
                setEditingKey(null);
              }}
              className={`text-left rounded-[14px] border p-4 transition-all cursor-pointer bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] ${
                isActive
                  ? `${cfg.accentBorder} ring-2 ring-offset-1 ring-current/10`
                  : 'border-[#E8EDF3] hover:border-[#CBD5E1]'
              }`}
            >
              <div className="flex items-start justify-between gap-2">
                <div className={`flex h-9 w-9 items-center justify-center rounded-[10px] ${cfg.accentBg} ${cfg.accentText}`}>
                  <Icon className="h-4.5 w-4.5" />
                </div>
                <div className="flex items-center gap-1.5">
                  <Badge className={`${cfg.accentBg} hover:${cfg.accentBg} ${cfg.accentText} border-0 rounded-full text-[10px] font-semibold`}>
                    {cfg.ratioBadge}
                  </Badge>
                  <Badge variant="secondary" className="rounded-full text-xs font-bold px-2.5 bg-[#F1F5F9] text-[#172B4D]">
                    {poolCount}
                  </Badge>
                </div>
              </div>
              <p className="mt-3 text-sm font-semibold text-[#172B4D]">{cfg.title}</p>
              <p className="mt-1 text-[11px] text-[#667085] line-clamp-2">{cfg.description}</p>
              <p className="mt-2 font-mono text-[10px] text-[#94A3B8] truncate">{cfg.folderHint}</p>
            </button>
          );
        })}
      </div>

      {/* Thanh chọn hồ sơ & khu vực tải ảnh lên cho kho đang chọn */}
      <Card className="rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]">
        <CardHeader className="pb-3">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <CardTitle className="text-base font-semibold text-[#172B4D] flex items-center gap-2">
                <CurrentPoolIcon className={`h-5 w-5 ${currentPoolMeta.accentText}`} />
                {currentPoolMeta.title}
              </CardTitle>
              <CardDescription className="text-xs text-[#667085] mt-1">
                {currentPoolMeta.description}
              </CardDescription>
            </div>

            {profiles.length > 1 && (
              <div className="flex items-center gap-2">
                <span className="text-xs font-medium text-[#667085]">Hồ sơ:</span>
                <select
                  value={selectedProfileId ?? ''}
                  onChange={(e) => setSelectedProfileId(Number(e.target.value))}
                  className="h-9 rounded-[9px] border border-[#E8EDF3] bg-[#F8FAFC] px-3 text-xs font-semibold text-[#172B4D] focus:border-[#2583E9] focus:outline-none"
                >
                  {profiles.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.brand_name} {p.is_default ? '(Mặc định)' : ''}
                    </option>
                  ))}
                </select>
              </div>
            )}
          </div>
        </CardHeader>

        <CardContent className="space-y-4">
          <div className="grid gap-3 md:grid-cols-2">
            <div className="space-y-1">
              <label className="text-[11px] font-semibold text-[#667085]">
                Thẻ ALT mặc định (tuỳ chọn — bỏ trống sẽ tự tạo theo tên ảnh &amp; thương hiệu)
              </label>
              <Input
                value={defaultAlt}
                onChange={(e) => setDefaultAlt(e.target.value)}
                placeholder={`VD: Hình minh họa cho ${currentPoolMeta.shortTitle} — ${activeProfile?.brand_name || 'dự án'}`}
                className="h-9 rounded-[9px] text-xs"
              />
            </div>
            <div className="space-y-1">
              <label className="text-[11px] font-semibold text-[#667085]">
                Chú thích ảnh (Caption) mặc định (tuỳ chọn)
              </label>
              <Input
                value={defaultCaption}
                onChange={(e) => setDefaultCaption(e.target.value)}
                placeholder={`VD: ${currentPoolMeta.shortTitle} — ${activeProfile?.brand_name || 'Doanh nghiệp'}`}
                className="h-9 rounded-[9px] text-xs"
              />
            </div>
          </div>

          <div
            onDragOver={(e) => {
              e.preventDefault();
              setIsDragging(true);
            }}
            onDragLeave={() => setIsDragging(false)}
            onDrop={(e) => {
              e.preventDefault();
              setIsDragging(false);
              handleFilesSelected(e.dataTransfer.files);
            }}
            onClick={() => fileInputRef.current?.click()}
            className={`cursor-pointer rounded-[12px] border-2 border-dashed p-6 text-center transition-colors ${
              isDragging
                ? 'border-[#2583E9] bg-[#EAF3FF]/60'
                : 'border-[#D0D5DD] bg-[#F8FAFC] hover:border-[#2583E9]/60 hover:bg-[#EAF3FF]/30'
            }`}
          >
            <input
              ref={fileInputRef}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              multiple
              className="hidden"
              onChange={(e) => handleFilesSelected(e.target.files)}
            />
            <div className="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-white text-[#2583E9] shadow-xs border border-[#E8EDF3]">
              {upload.isPending ? (
                <Loader2 className="h-5 w-5 animate-spin" />
              ) : (
                <UploadCloud className="h-5 w-5" />
              )}
            </div>
            <p className="mt-2.5 text-sm font-semibold text-[#172B4D]">
              {upload.isPending
                ? `Đang nén WebP sắc nét & lưu vào ${currentPoolMeta.shortTitle}...`
                : `Kéo thả hình ảnh vào đây để tải lên ${currentPoolMeta.title}`}
            </p>
            <p className="mt-1 text-xs text-[#667085]">
              Hỗ trợ JPG, PNG, WebP (tối đa 15 ảnh/lần, 10MB/ảnh). Tự nén WebP sắc nét ≤ 100 KB (giữ rộng ≥ 800–1200px, không mờ) và chống lưu trùng SHA-256 trên cả 3 kho.
            </p>
          </div>
        </CardContent>
      </Card>

      {/* Lưới hiển thị hình ảnh trong kho đang chọn */}
      <div className="space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-sm font-semibold text-[#172B4D] flex items-center gap-2">
            <FileImage className={`h-4 w-4 ${currentPoolMeta.accentText}`} />
            {currentPoolMeta.title} ({items.length})
            <span className="text-xs font-normal text-[#667085]">· Tổng cả 3 kho: {counts.total} ảnh</span>
          </h3>
          <div className="flex items-center gap-1.5">
            <Badge className="bg-[#F8FAFC] hover:bg-[#F8FAFC] text-[#475467] border border-[#E2E8F0] rounded-full text-[11px] font-medium gap-1">
              <ShieldCheck className="h-3 w-3 text-[#16A36A]" />
              Chống lưu trùng SHA-256
            </Badge>
            {items.length > 0 && (
              <Badge className={`${currentPoolMeta.accentBg} hover:${currentPoolMeta.accentBg} ${currentPoolMeta.accentText} border-0 rounded-full text-[11px] font-semibold gap-1`}>
                <Sparkles className="h-3 w-3" />
                {currentPoolMeta.ratioBadge}
              </Badge>
            )}
          </div>
        </div>

        {isLoading ? (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Skeleton className="h-64 rounded-[14px]" />
            <Skeleton className="h-64 rounded-[14px]" />
            <Skeleton className="h-64 rounded-[14px]" />
          </div>
        ) : items.length === 0 ? (
          <Card className="rounded-[14px] border-dashed border-[#E8EDF3] bg-white py-10 text-center">
            <CardContent className="space-y-2">
              <p className="text-sm font-semibold text-[#172B4D]">
                Chưa có hình ảnh nào trong {currentPoolMeta.title}
              </p>
              <p className="text-xs text-[#667085] max-w-md mx-auto">
                Bạn có thể tải ảnh lên thủ công ở khung phía trên, hoặc hệ thống sẽ tự động nén WebP và lưu vào kho này khi AI viết bài mới.
              </p>
            </CardContent>
          </Card>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {items.map((item) => {
              const itemKey = getItemKey(item);
              const resolvedUrl = resolveStorageUrl(item.public_url || item.source_url || '');
              const displayPath = item.local_path ? `/storage/${item.local_path}` : (item.public_url || item.source_url || '');
              const sizeKb = item.size_bytes ? Math.round(item.size_bytes / 1024) : null;
              const isEditing = editingKey === itemKey;

              return (
                <Card
                  key={itemKey}
                  className="overflow-hidden rounded-[14px] border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] flex flex-col"
                >
                  <div className="relative aspect-[4/3] w-full bg-[#F8FAFC] overflow-hidden border-b border-[#E8EDF3]">
                    {/* eslint-disable-next-line @next/next/no-img-element */}
                    <img
                      src={resolvedUrl}
                      alt={item.alt || 'Hình ảnh trong kho'}
                      loading="lazy"
                      className="h-full w-full object-cover"
                    />
                    <div className="absolute top-2 left-2 flex flex-wrap gap-1">
                      <Badge className="bg-[#172B4D]/80 hover:bg-[#172B4D]/80 text-white text-[10px] font-semibold px-2 py-0.5 rounded-full">
                        {(item.mime_type || 'image/webp').replace('image/', '').toUpperCase()}
                      </Badge>
                      {sizeKb !== null && (
                        <Badge
                          className={`text-[10px] font-semibold px-2 py-0.5 rounded-full ${
                            sizeKb <= 110
                              ? 'bg-[#16A36A]/90 hover:bg-[#16A36A]/90 text-white'
                              : 'bg-[#E9A23B]/90 hover:bg-[#E9A23B]/90 text-white'
                          }`}
                        >
                          {sizeKb} KB
                        </Badge>
                      )}
                      {item.width && item.height ? (
                        <Badge className="bg-white/90 hover:bg-white/90 text-[#172B4D] text-[10px] font-medium px-2 py-0.5 rounded-full">
                          {item.width}×{item.height}
                        </Badge>
                      ) : null}
                    </div>
                  </div>

                  <CardContent className="p-3.5 flex-1 flex flex-col justify-between gap-3">
                    {isEditing ? (
                      <div className="space-y-2">
                        <div className="space-y-1">
                          <label className="text-[10px] font-semibold text-[#667085]">ALT chuẩn SEO</label>
                          <Input
                            value={editAlt}
                            onChange={(e) => setEditAlt(e.target.value)}
                            className="h-8 text-xs rounded-[8px]"
                          />
                        </div>
                        <div className="space-y-1">
                          <label className="text-[10px] font-semibold text-[#667085]">Chú thích (Caption)</label>
                          <Input
                            value={editCaption}
                            onChange={(e) => setEditCaption(e.target.value)}
                            className="h-8 text-xs rounded-[8px]"
                          />
                        </div>
                        <div className="flex items-center justify-end gap-1.5 pt-1">
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setEditingKey(null)}
                            className="h-7 px-2 text-xs"
                          >
                            <X className="h-3.5 w-3.5 mr-1" /> Hủy
                          </Button>
                          <Button
                            type="button"
                            size="sm"
                            disabled={updateItem.isPending}
                            onClick={() => handleSaveEdit(item)}
                            className="h-7 px-2.5 text-xs bg-[#2583E9] hover:bg-[#1474D4] text-white"
                          >
                            {updateItem.isPending ? (
                              <Loader2 className="h-3.5 w-3.5 animate-spin mr-1" />
                            ) : (
                              <Check className="h-3.5 w-3.5 mr-1" />
                            )}
                            Lưu
                          </Button>
                        </div>
                      </div>
                    ) : (
                      <>
                        <div className="space-y-1.5">
                          <p className="text-xs font-semibold text-[#172B4D] line-clamp-2" title={item.alt}>
                            {item.alt || 'Chưa có mô tả ALT'}
                          </p>
                          {item.caption && (
                            <p className="text-[11px] text-[#667085] line-clamp-2" title={item.caption}>
                              {item.caption}
                            </p>
                          )}
                          {displayPath && (
                            <div className="flex items-center justify-between gap-1 rounded-[7px] bg-[#F8FAFC] border border-[#E8EDF3] px-2 py-1">
                              <span
                                className="font-mono text-[10px] text-[#475467] truncate"
                                title={displayPath}
                              >
                                {displayPath}
                              </span>
                              <button
                                type="button"
                                onClick={() => handleCopyPath(item)}
                                title="Sao chép đường dẫn trong kho"
                                className="shrink-0 text-[#667085] hover:text-[#2583E9] cursor-pointer"
                              >
                                {copiedKey === itemKey ? (
                                  <Check className="h-3 w-3 text-[#16A36A]" />
                                ) : (
                                  <Copy className="h-3 w-3" />
                                )}
                              </button>
                            </div>
                          )}
                        </div>

                        <div className="flex items-center justify-between pt-2 border-t border-[#F1F5F9]">
                          <a
                            href={resolvedUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 text-[11px] font-medium text-[#2583E9] hover:underline"
                          >
                            <ExternalLink className="h-3 w-3" />
                            Xem ảnh
                          </a>

                          <div className="flex items-center gap-1">
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon"
                              onClick={() => startEditing(item)}
                              title="Sửa ALT & chú thích"
                              className="h-7 w-7 text-[#667085] hover:text-[#2583E9] hover:bg-[#EAF3FF]"
                            >
                              <Edit3 className="h-3.5 w-3.5" />
                            </Button>
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon"
                              disabled={removeItem.isPending}
                              onClick={() => handleDelete(item)}
                              title="Xóa ảnh khỏi kho"
                              className="h-7 w-7 text-[#667085] hover:text-[#E35D5B] hover:bg-[#FEF2F2]"
                            >
                              <Trash2 className="h-3.5 w-3.5" />
                            </Button>
                          </div>
                        </div>
                      </>
                    )}
                  </CardContent>
                </Card>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );
}
