'use client';

import React, { useEffect, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { toast } from 'sonner';
import {
  FolderOpen,
  Image as ImageIcon,
  ImageUp,
  Link2,
  Loader2,
  Search,
} from 'lucide-react';
import { get, postForm } from '@/lib/api/client';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  Form,
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form';
import { cn } from '@/lib/utils';

const imageDetailsSchema = z.object({
  src: z
    .string()
    .trim()
    .min(1, 'Vui lòng tải ảnh lên hoặc dán đường dẫn ảnh.')
    .refine(
      (v) => /^(https?:\/\/|\/|data:image)/i.test(v),
      'Đường dẫn ảnh phải bắt đầu bằng http(s):// hoặc /'
    ),
  altText: z.string().trim().max(255, 'ALT tối đa 255 ký tự.'),
  title: z.string().trim().max(255, 'Tiêu đề tối đa 255 ký tự.').optional(),
  caption: z.string().trim().max(300, 'Chú thích tối đa 300 ký tự.'),
  width: z.number().min(20).max(100),
  align: z.enum(['left', 'center', 'right', 'full']),
});

export type ImageDetails = z.infer<typeof imageDetailsSchema>;

interface UploadResponse {
  success: boolean;
  data: { url: string };
}

interface MediaAssetItem {
  id: number;
  source_url?: string;
  wordpress_media_url?: string;
  alt_text?: string;
  caption?: string;
  title?: string;
}

/** Tải ảnh từ máy lên backend (nén WebP/resize) và trả về URL công khai. */
export async function uploadEditorImage(file: File, alt?: string): Promise<string> {
  const formData = new FormData();
  formData.append('image', file);
  if (alt) formData.append('alt', alt);
  try {
    const res = await postForm<UploadResponse>('/editor/images', formData);
    toast.success('Đã tải ảnh lên thành công');
    return res.data.url;
  } catch (error) {
    const message =
      (error as { response?: { data?: { message?: string } } })?.response?.data?.message ||
      'Không thể tải ảnh lên. Vui lòng thử lại.';
    toast.error(message);
    throw error;
  }
}

interface ImageDetailsDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  submitLabel: string;
  initial?: Partial<ImageDetails>;
  onSubmit: (details: ImageDetails) => void;
}

const DEFAULTS: ImageDetails = {
  src: '',
  altText: '',
  title: '',
  caption: '',
  width: 100,
  align: 'center',
};

export function ImageDetailsDialog({
  open,
  onOpenChange,
  title,
  submitLabel,
  initial,
  onSubmit,
}: ImageDetailsDialogProps) {
  const fileRef = useRef<HTMLInputElement>(null);
  const [activeTab, setActiveTab] = useState<'upload' | 'library' | 'url'>('upload');
  const [isUploading, setUploading] = useState(false);

  // Library state
  const [libraryAssets, setLibraryAssets] = useState<MediaAssetItem[]>([]);
  const [isLoadingLibrary, setIsLoadingLibrary] = useState(false);
  const [librarySearch, setLibrarySearch] = useState('');

  const form = useForm<ImageDetails>({
    resolver: zodResolver(imageDetailsSchema),
    defaultValues: { ...DEFAULTS, ...initial },
  });

  useEffect(() => {
    if (open) {
      form.reset({ ...DEFAULTS, ...initial });
      if (initial?.src) {
        setActiveTab('url');
      } else {
        setActiveTab('upload');
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  // Load thư viện media khi chuyển sang tab library
  useEffect(() => {
    if (open && activeTab === 'library') {
      setIsLoadingLibrary(true);
      get<{ data: MediaAssetItem[] }>('/media-assets', { per_page: 24 })
        .then((res) => {
          setLibraryAssets(res.data || []);
        })
        .catch(() => {
          setLibraryAssets([]);
        })
        .finally(() => {
          setIsLoadingLibrary(false);
        });
    }
  }, [open, activeTab]);

  const src = form.watch('src');

  const handleFile = async (file?: File) => {
    if (!file) return;
    setUploading(true);
    try {
      const url = await uploadEditorImage(file, form.getValues('altText'));
      form.setValue('src', url, { shouldValidate: true });
    } catch {
      // toast đã hiển thị lỗi
    } finally {
      setUploading(false);
    }
  };

  const selectLibraryAsset = (asset: MediaAssetItem) => {
    const url = asset.wordpress_media_url || asset.source_url || '';
    form.setValue('src', url, { shouldValidate: true });
    if (asset.alt_text && !form.getValues('altText')) {
      form.setValue('altText', asset.alt_text);
    }
    if (asset.caption && !form.getValues('caption')) {
      form.setValue('caption', asset.caption);
    }
    toast.success('Đã chọn hình ảnh từ thư viện');
  };

  const submit = form.handleSubmit((values) => {
    onSubmit(values);
    onOpenChange(false);
  });

  const filteredAssets = libraryAssets.filter((a) => {
    if (!librarySearch.trim()) return true;
    const q = librarySearch.toLowerCase();
    return (
      (a.alt_text && a.alt_text.toLowerCase().includes(q)) ||
      (a.caption && a.caption.toLowerCase().includes(q)) ||
      (a.title && a.title.toLowerCase().includes(q))
    );
  });

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-2xl max-h-[92vh] overflow-y-auto" onClick={(e) => e.stopPropagation()}>
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <ImageIcon className="h-5 w-5 text-sky-600" />
            {title}
          </DialogTitle>
          <DialogDescription>
            Quản lý và chèn hình ảnh chuẩn SEO WordPress. Bổ sung thẻ ALT và chú thích giúp tăng thứ hạng On-Page.
          </DialogDescription>
        </DialogHeader>

        {/* 3 Tabs: Upload | Media Library | Direct URL */}
        <Tabs value={activeTab} onValueChange={(val) => setActiveTab(val as any)} className="w-full">
          <TabsList className="grid w-full grid-cols-3 mb-4">
            <TabsTrigger value="upload" className="flex items-center gap-1.5 text-xs">
              <ImageUp className="h-3.5 w-3.5" /> Tải từ máy tính
            </TabsTrigger>
            <TabsTrigger value="library" className="flex items-center gap-1.5 text-xs">
              <FolderOpen className="h-3.5 w-3.5" /> Thư viện Media
            </TabsTrigger>
            <TabsTrigger value="url" className="flex items-center gap-1.5 text-xs">
              <Link2 className="h-3.5 w-3.5" /> Chèn từ URL
            </TabsTrigger>
          </TabsList>

          {/* Tab 1: Upload */}
          <TabsContent value="upload" className="space-y-3">
            <div
              className={cn(
                'flex min-h-[160px] items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 transition-colors',
                !src && 'cursor-pointer hover:border-sky-400 hover:bg-sky-50/50'
              )}
              onClick={() => !src && fileRef.current?.click()}
              onDragOver={(e) => e.preventDefault()}
              onDrop={(e) => {
                e.preventDefault();
                void handleFile(e.dataTransfer.files?.[0]);
              }}
            >
              {isUploading ? (
                <div className="flex flex-col items-center gap-2">
                  <Loader2 className="h-7 w-7 animate-spin text-sky-600" />
                  <p className="text-xs text-slate-500">Đang tối ưu &amp; tải ảnh lên...</p>
                </div>
              ) : src ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={src} alt="Xem trước" className="max-h-56 w-full object-contain" />
              ) : (
                <div className="text-center text-xs text-slate-500 p-4">
                  <ImageUp className="mx-auto mb-2 h-8 w-8 text-sky-500" />
                  Kéo thả ảnh vào đây hoặc <span className="font-semibold text-sky-600">bấm để chọn ảnh từ máy</span>
                  <p className="mt-1 text-[11px] text-slate-400">Hỗ trợ JPG, PNG, WebP, GIF (tự động nén WebP)</p>
                </div>
              )}
            </div>

            <div className="flex justify-between items-center">
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={isUploading}
                onClick={() => fileRef.current?.click()}
                className="text-xs"
              >
                <ImageUp className="mr-1.5 h-3.5 w-3.5" /> {src ? 'Tải ảnh khác thay thế' : 'Chọn tệp từ máy tính'}
              </Button>
              <input
                ref={fileRef}
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                className="hidden"
                onChange={(e) => {
                  void handleFile(e.target.files?.[0]);
                  e.target.value = '';
                }}
              />
            </div>
          </TabsContent>

          {/* Tab 2: Thư viện Media */}
          <TabsContent value="library" className="space-y-3">
            <div className="relative">
              <Search className="absolute left-2.5 top-2.5 h-3.5 w-3.5 text-slate-400" />
              <Input
                type="text"
                placeholder="Tìm kiếm hình ảnh trong thư viện..."
                value={librarySearch}
                onChange={(e) => setLibrarySearch(e.target.value)}
                className="h-8 pl-8 text-xs"
              />
            </div>

            {isLoadingLibrary ? (
              <div className="flex h-36 items-center justify-center">
                <Loader2 className="h-6 w-6 animate-spin text-sky-600" />
              </div>
            ) : filteredAssets.length > 0 ? (
              <div className="grid grid-cols-4 gap-2.5 max-h-56 overflow-y-auto p-1">
                {filteredAssets.map((asset) => {
                  const assetUrl = asset.wordpress_media_url || asset.source_url || '';
                  const isCurrent = src === assetUrl;
                  return (
                    <button
                      key={asset.id}
                      type="button"
                      onClick={() => selectLibraryAsset(asset)}
                      className={cn(
                        'group relative aspect-video overflow-hidden rounded-lg border border-slate-200 bg-slate-100 hover:border-sky-500 transition-all text-left',
                        isCurrent && 'ring-2 ring-sky-500 border-sky-500'
                      )}
                    >
                      {/* eslint-disable-next-line @next/next/no-img-element */}
                      <img src={assetUrl} alt={asset.alt_text || 'Media'} className="h-full w-full object-cover" />
                      <div className="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-end p-1.5">
                        <span className="truncate text-[10px] text-white font-medium">
                          {asset.alt_text || asset.title || 'Chọn ảnh này'}
                        </span>
                      </div>
                    </button>
                  );
                })}
              </div>
            ) : (
              <div className="flex h-32 flex-col items-center justify-center rounded-xl border border-dashed border-slate-200 text-xs text-slate-400">
                <FolderOpen className="h-6 w-6 mb-1 text-slate-300" />
                <span>Chưa có hình ảnh nào trong thư viện media</span>
              </div>
            )}
          </TabsContent>

          {/* Tab 3: Chèn từ URL */}
          <TabsContent value="url" className="space-y-3">
            <FormField
              control={form.control}
              name="src"
              render={({ field }) => (
                <FormItem>
                  <FormLabel className="flex items-center gap-1 text-xs">
                    <Link2 className="h-3.5 w-3.5" /> Đường dẫn trực tiếp hình ảnh (URL)
                  </FormLabel>
                  <FormControl>
                    <Input placeholder="https://example.com/hinh-anh.webp" className="h-8 text-xs font-mono" {...field} />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />

            {src && (
              <div className="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 p-2 text-center">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={src} alt="Xem trước" className="max-h-48 mx-auto object-contain rounded-lg" />
              </div>
            )}
          </TabsContent>
        </Tabs>

        {/* SEO Attributes Form */}
        <Form {...form}>
          <form onSubmit={submit} className="space-y-3 border-t border-slate-100 pt-3">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              <FormField
                control={form.control}
                name="altText"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel className="text-xs font-semibold text-slate-700">Văn bản thay thế (Thẻ ALT chuẩn SEO)</FormLabel>
                    <FormControl>
                      <Input placeholder="VD: Bác sĩ niềng răng Invisalign" className="h-8 text-xs" {...field} />
                    </FormControl>
                    <FormDescription className="text-[10px]">Chứa từ khóa chính/phụ tự nhiên.</FormDescription>
                    <FormMessage />
                  </FormItem>
                )}
              />

              <FormField
                control={form.control}
                name="title"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel className="text-xs font-semibold text-slate-700">Tiêu đề ảnh (Title Tooltip)</FormLabel>
                    <FormControl>
                      <Input placeholder="VD: Quy trình niềng răng tiêu chuẩn" className="h-8 text-xs" {...field} />
                    </FormControl>
                    <FormDescription className="text-[10px]">Hiển thị khi di chuột vào ảnh.</FormDescription>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>

            <FormField
              control={form.control}
              name="caption"
              render={({ field }) => (
                <FormItem>
                  <FormLabel className="text-xs font-semibold text-slate-700">Chú thích dưới ảnh (&lt;figcaption&gt;)</FormLabel>
                  <FormControl>
                    <Textarea
                      rows={2}
                      className="resize-none text-xs"
                      placeholder="VD: Ảnh: Quy trình thăm khám và quét dấu răng 3D tại phòng khám..."
                      {...field}
                    />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />

            <div className="grid grid-cols-2 gap-4 pt-1">
              <FormField
                control={form.control}
                name="width"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel className="text-xs font-semibold text-slate-700">Chiều rộng: {field.value}%</FormLabel>
                    <div className="flex items-center gap-2">
                      <input
                        type="range"
                        min={20}
                        max={100}
                        step={5}
                        value={field.value}
                        onChange={(e) => field.onChange(Number(e.target.value))}
                        className="w-full accent-sky-600"
                      />
                      <span className="text-xs font-mono text-slate-600 w-9">{field.value}%</span>
                    </div>
                  </FormItem>
                )}
              />

              <FormField
                control={form.control}
                name="align"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel className="text-xs font-semibold text-slate-700">Căn lề hiển thị</FormLabel>
                    <div className="flex gap-1">
                      {(
                        [
                          ['left', 'Trái'],
                          ['center', 'Giữa'],
                          ['right', 'Phải'],
                          ['full', 'Toàn rộng'],
                        ] as const
                      ).map(([a, lbl]) => (
                        <Button
                          key={a}
                          type="button"
                          size="sm"
                          variant={field.value === a ? 'default' : 'outline'}
                          onClick={() => {
                            field.onChange(a);
                            if (a === 'full') {
                              form.setValue('width', 100);
                            }
                          }}
                          className={cn('h-7 px-2 text-xs flex-1', field.value === a && 'bg-blue-600 hover:bg-blue-700')}
                        >
                          {lbl}
                        </Button>
                      ))}
                    </div>
                  </FormItem>
                )}
              />
            </div>

            <DialogFooter className="pt-3">
              <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
                Hủy
              </Button>
              <Button type="submit" size="sm" disabled={isUploading} className="bg-blue-600 hover:bg-blue-700 text-white font-medium">
                {submitLabel}
              </Button>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  );
}
