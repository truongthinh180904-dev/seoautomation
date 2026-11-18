'use client';

import React, { useState } from 'react';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Play, Video } from 'lucide-react';

interface EmbedDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onSubmit: (embed: { src: string; provider: 'youtube' | 'vimeo' | 'iframe'; title: string }) => void;
}

export function parseEmbedSource(input: string): { src: string; provider: 'youtube' | 'vimeo' | 'iframe' } | null {
  const trimmed = input.trim();
  if (!trimmed) return null;

  // Nếu người dùng dán cả thẻ <iframe src="...">
  const iframeMatch = trimmed.match(/src=["']([^"']+)["']/i);
  if (iframeMatch) {
    const rawSrc = iframeMatch[1];
    return {
      src: rawSrc,
      provider: rawSrc.includes('youtube') ? 'youtube' : rawSrc.includes('vimeo') ? 'vimeo' : 'iframe',
    };
  }

  // YouTube match: youtube.com/watch?v=ID hoặc youtu.be/ID hoặc youtube.com/embed/ID
  const ytMatch = trimmed.match(/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i);
  if (ytMatch) {
    return {
      src: `https://www.youtube.com/embed/${ytMatch[1]}`,
      provider: 'youtube',
    };
  }

  // Vimeo match: vimeo.com/ID
  const vimeoMatch = trimmed.match(/vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|)(\d+)/i);
  if (vimeoMatch) {
    const id = vimeoMatch[3] || vimeoMatch[2] || vimeoMatch[1];
    return {
      src: `https://player.vimeo.com/video/${id}`,
      provider: 'vimeo',
    };
  }

  // URL thông thường
  if (/^https?:\/\//i.test(trimmed)) {
    return {
      src: trimmed,
      provider: 'iframe',
    };
  }

  return null;
}

export default function EmbedDialog({ open, onOpenChange, onSubmit }: EmbedDialogProps) {
  const [inputVal, setInputVal] = useState('');
  const [title, setTitle] = useState('');
  const [error, setError] = useState('');

  const handleInsert = () => {
    setError('');
    const parsed = parseEmbedSource(inputVal);
    if (!parsed) {
      setError('Vui lòng nhập đường dẫn YouTube/Vimeo hợp lệ hoặc mã nhúng <iframe>.');
      return;
    }

    onSubmit({
      src: parsed.src,
      provider: parsed.provider,
      title: title.trim() || 'Video Embed',
    });

    setInputVal('');
    setTitle('');
    onOpenChange(false);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-md" onClick={(e) => e.stopPropagation()}>
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <Video className="h-5 w-5 text-sky-600" />
            Nhúng Video / Iframe Responsive
          </DialogTitle>
          <DialogDescription>
            Dán đường dẫn YouTube, Vimeo hoặc mã nhúng &lt;iframe&gt; để tạo khung video chuẩn SEO WordPress.
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-3.5 py-2">
          <div>
            <label className="mb-1 block text-xs font-medium text-slate-700">
              Đường dẫn Video hoặc Mã nhúng &lt;iframe&gt;
            </label>
            <Textarea
              rows={3}
              value={inputVal}
              onChange={(e) => {
                setInputVal(e.target.value);
                setError('');
              }}
              placeholder="VD: https://www.youtube.com/watch?v=... hoặc <iframe src=...>"
              className="resize-none font-mono text-xs"
            />
            {error && <p className="mt-1 text-xs text-rose-500 font-medium">{error}</p>}
          </div>

          <div>
            <label className="mb-1 block text-xs font-medium text-slate-700">
              Tiêu đề mô tả video (Title chuẩn trợ năng &amp; SEO)
            </label>
            <Input
              type="text"
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              placeholder="VD: Video hướng dẫn niềng răng trong suốt"
              className="h-8 text-xs"
            />
          </div>
        </div>

        <DialogFooter className="gap-2 sm:gap-0">
          <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
            Hủy
          </Button>
          <Button
            type="button"
            size="sm"
            onClick={handleInsert}
            className="gap-1.5 bg-blue-600 hover:bg-blue-700 text-white font-medium"
          >
            <Play className="h-3.5 w-3.5" /> Chèn Video
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
