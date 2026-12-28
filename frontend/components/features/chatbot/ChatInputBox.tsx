'use client';

import React, { useState, useRef, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import {
  SendHorizontal,
  Paperclip,
  Image as ImageIcon,
  Loader2,
  X,
  Sparkles,
  Cpu,
} from 'lucide-react';
import api from '@/lib/api/client';
import { toast } from 'sonner';
import {
  ChatImageUploadDropzone,
  UploadedImage,
} from './ChatImageUploadDropzone';
import { QuickPromptPills } from './QuickPromptPills';
import { cn } from '@/lib/utils';

interface ChatInputBoxProps {
  onSendMessage: (content: string, images: UploadedImage[]) => void;
  isLoading?: boolean;
  disabled?: boolean;
  placeholder?: string;
  className?: string;
  showQuickPrompts?: boolean;
}

export function ChatInputBox({
  onSendMessage,
  isLoading = false,
  disabled = false,
  placeholder = 'Nhập câu lệnh SEO hoặc câu hỏi cho Aura Assistant... (Shift + Enter để xuống dòng)',
  className,
  showQuickPrompts = true,
}: ChatInputBoxProps) {
  const [content, setContent] = useState('');
  const [images, setImages] = useState<UploadedImage[]>([]);
  const [showDropzone, setShowDropzone] = useState(false);
  const [qualityTier, setQualityTier] = useState<'standard' | 'premium'>('standard');
  const [imageMode, setImageMode] = useState<'stock' | 'hybrid' | 'ai'>('stock');
  const textareaRef = useRef<HTMLTextAreaElement>(null);

  useEffect(() => {
    let mounted = true;
    api
      .get<{
        data?: {
          writing_quality_tier?: 'standard' | 'premium';
          image_source_strategy?: 'stock' | 'hybrid' | 'ai';
        };
      }>('/settings/ai-providers')
      .then((res) => {
        if (!mounted || !res.data?.data) return;
        if (res.data.data.writing_quality_tier) setQualityTier(res.data.data.writing_quality_tier);
        if (res.data.data.image_source_strategy) setImageMode(res.data.data.image_source_strategy);
      })
      .catch(() => {
        // ignore if unconfigured
      });
    return () => {
      mounted = false;
    };
  }, []);

  const updateQuickConfig = async (
    nextTier: 'standard' | 'premium',
    nextImgMode: 'stock' | 'hybrid' | 'ai'
  ) => {
    setQualityTier(nextTier);
    setImageMode(nextImgMode);
    try {
      await api.put('/settings/ai-providers', {
        writing_quality_tier: nextTier,
        image_source_strategy: nextImgMode,
      });
    } catch {
      toast.error('Không thể đồng bộ cấu hình AI nhanh.');
    }
  };

  // Auto-resize textarea height as content changes
  const handleInputChange = (e: React.ChangeEvent<HTMLTextAreaElement>) => {
    setContent(e.target.value);
    if (textareaRef.current) {
      textareaRef.current.style.height = 'auto';
      textareaRef.current.style.height = `${Math.min(
        textareaRef.current.scrollHeight,
        200
      )}px`;
    }
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      handleSubmit();
    }
  };

  const handleSelectPrompt = (promptText: string) => {
    setContent(promptText);
    if (textareaRef.current) {
      textareaRef.current.focus();
      textareaRef.current.style.height = 'auto';
      textareaRef.current.style.height = `${Math.min(
        textareaRef.current.scrollHeight,
        200
      )}px`;
    }
  };

  const handleSubmit = (e?: React.FormEvent) => {
    e?.preventDefault();
    if (isLoading || disabled) return;

    const trimmed = content.trim();
    if (!trimmed && images.length === 0) return;

    onSendMessage(trimmed, images);
    setContent('');
    setImages([]);
    setShowDropzone(false);

    if (textareaRef.current) {
      textareaRef.current.style.height = 'auto';
    }
  };

  const isSubmitDisabled =
    isLoading || disabled || (!content.trim() && images.length === 0);

  return (
    <div className={cn('relative w-full space-y-2', className)}>
      {/* Quick Prompts Pill Row */}
      {showQuickPrompts && (
        <div className="px-1">
          <QuickPromptPills onSelectPrompt={handleSelectPrompt} compact />
        </div>
      )}

      {/* Main Input Box Card */}
      <div className="relative rounded-[14px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)] focus-within:border-[#2583E9] focus-within:ring-2 focus-within:ring-[#2583E9]/15 transition-all overflow-hidden">
        {/* Dropzone drawer if open */}
        {showDropzone && (
          <div className="border-b border-[#E8EDF3] p-3 bg-[#F8FAFC]">
            <div className="flex items-center justify-between mb-2">
              <span className="text-xs font-semibold text-[#172B4D] flex items-center gap-1.5">
                <ImageIcon className="h-3.5 w-3.5 text-[#2583E9]" />
                Đính kèm hình ảnh minh họa cho Vision AI
              </span>
              <Button
                type="button"
                variant="ghost"
                size="icon-xs"
                onClick={() => setShowDropzone(false)}
                className="h-5 w-5 rounded-full text-[#98A2B3] hover:text-[#172B4D]"
              >
                <X className="h-3 w-3" />
                <span className="sr-only">Đóng</span>
              </Button>
            </div>
            <ChatImageUploadDropzone
              images={images}
              onImagesChange={setImages}
              disabled={isLoading || disabled}
              compact
            />
          </div>
        )}

        {/* Uploaded images quick preview strip if dropzone is closed */}
        {!showDropzone && images.length > 0 && (
          <div className="flex flex-wrap gap-2 border-b border-[#E8EDF3] p-2 bg-[#F8FAFC]">
            {images.map((img) => (
              <div
                key={img.id}
                className="group relative flex items-center gap-1.5 rounded-[9px] border border-[#E8EDF3] bg-white px-2 py-1 text-xs"
              >
                <div className="relative h-6 w-6 shrink-0 overflow-hidden rounded">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img
                    src={img.previewUrl}
                    alt={img.name}
                    className="h-full w-full object-cover"
                  />
                </div>
                <span className="max-w-[100px] truncate text-[11px] text-[#172B4D]">
                  {img.name}
                </span>
                <button
                  type="button"
                  onClick={() =>
                    setImages(images.filter((i) => i.id !== img.id))
                  }
                  className="rounded-full text-[#98A2B3] hover:text-[#E35D5B]"
                  title="Xóa ảnh"
                >
                  <X className="h-3 w-3" />
                </button>
              </div>
            ))}
          </div>
        )}

        {/* Text Area */}
        <div className="flex items-end gap-2 p-3">
          <textarea
            ref={textareaRef}
            value={content}
            onChange={handleInputChange}
            onKeyDown={handleKeyDown}
            disabled={disabled || isLoading}
            placeholder={placeholder}
            rows={1}
            className="flex-1 max-h-48 resize-none border-0 bg-transparent p-0 text-sm leading-relaxed text-[#172B4D] placeholder:text-[#98A2B3] outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-50"
          />

          {/* Action Buttons: Attach & Submit */}
          <div className="flex items-center gap-1 shrink-0 pb-0.5">
            {/* Attachment Button */}
            <Button
              type="button"
              variant="ghost"
              size="icon-sm"
              onClick={() => setShowDropzone(!showDropzone)}
              disabled={disabled || isLoading}
              className={cn(
                'size-8 rounded-[9px] text-[#667085] hover:bg-[#F8FAFC] hover:text-[#172B4D] transition-colors',
                showDropzone && 'bg-[#EAF3FF] text-[#2583E9]'
              )}
              title="Đính kèm hình ảnh (Hỗ trợ Vision AI ghim bài)"
            >
              <Paperclip className="h-4 w-4" />
              <span className="sr-only">Attach files</span>
            </Button>

            {/* Submit Button with Loading Spinner (Double-Submit Protection) */}
            <Button
              type="button"
              size="icon-sm"
              onClick={() => handleSubmit()}
              disabled={isSubmitDisabled}
              className={cn(
                'size-8 rounded-[9px] transition-all',
                isSubmitDisabled
                  ? 'bg-[#F1F5F9] text-[#98A2B3] opacity-60 cursor-not-allowed shadow-none'
                  : 'bg-[#2583E9] text-white hover:bg-[#1474D4]'
              )}
              title={isLoading ? 'Aura đang phản hồi...' : 'Gửi tin nhắn (Enter)'}
            >
              {isLoading ? (
                <Loader2 className="h-4 w-4 animate-spin" />
              ) : (
                <SendHorizontal className="h-4 w-4" />
              )}
              <span className="sr-only">Gửi</span>
            </Button>
          </div>
        </div>

        {/* Archust-inspired Quick Selector Footer */}
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[#E8EDF3] bg-[#F8FAFC] px-3 py-1.5 text-[11px] text-[#667085]">
          <div className="flex flex-wrap items-center gap-1.5">
            <div className="inline-flex items-center gap-1 rounded-[8px] border border-[#E8EDF3] bg-white px-2 py-0.5 text-[11px] text-[#172B4D]">
              <Cpu className="h-3 w-3 text-[#667085]" />
              <select
                value={qualityTier}
                onChange={(e) =>
                  updateQuickConfig(e.target.value as 'standard' | 'premium', imageMode)
                }
                aria-label="Chế độ viết AI"
                className="bg-transparent text-[11px] font-medium text-[#172B4D] outline-none cursor-pointer"
              >
                <option value="standard">Tự động · Sonnet viết bài & AI nhanh tư vấn</option>
                <option value="premium">Chuyên sâu Pillar · Claude Sonnet 4.6</option>
              </select>
            </div>

            <div className="inline-flex items-center gap-1 rounded-[8px] border border-[#E8EDF3] bg-white px-2 py-0.5 text-[11px] text-[#172B4D]">
              <ImageIcon className="h-3 w-3 text-[#667085]" />
              <select
                value={imageMode}
                onChange={(e) =>
                  updateQuickConfig(qualityTier, e.target.value as 'stock' | 'hybrid' | 'ai')
                }
                aria-label="Chế độ ảnh"
                className="bg-transparent text-[11px] font-medium text-[#172B4D] outline-none cursor-pointer"
              >
                <option value="stock">Ảnh: Stock (0đ)</option>
                <option value="hybrid">Ảnh: Kết hợp</option>
                <option value="ai">Ảnh: AI 100%</option>
              </select>
            </div>
          </div>

          <span className="hidden sm:inline text-[11px] text-[#98A2B3]">
            <Sparkles className="inline h-3 w-3 mr-1 text-[#2583E9]" />
            Enter gửi · Shift+Enter xuống dòng
          </span>
        </div>
      </div>
    </div>
  );
}
