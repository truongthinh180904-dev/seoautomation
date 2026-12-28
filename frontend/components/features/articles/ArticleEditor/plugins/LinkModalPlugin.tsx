'use client';

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import {
  $getSelection,
  $isRangeSelection,
  COMMAND_PRIORITY_NORMAL,
  KEY_DOWN_COMMAND,
  createCommand,
  type LexicalCommand,
} from 'lexical';
import { $isLinkNode, TOGGLE_LINK_COMMAND } from '@lexical/link';
import { $findMatchingParent } from '@lexical/utils';
import { Check, ExternalLink, FileText, Link2, Search, Trash2, X } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { get } from '@/lib/api/client';
import { cn } from '@/lib/utils';

export const OPEN_LINK_MODAL_COMMAND: LexicalCommand<void> = createCommand('OPEN_LINK_MODAL_COMMAND');

interface SuggestedArticle {
  id: number;
  title: string;
  slug: string;
  status?: string;
  wordpress_post_url?: string;
}

export default function LinkModalPlugin() {
  const [editor] = useLexicalComposerContext();
  const [isOpen, setIsOpen] = useState(false);
  const [url, setUrl] = useState('');
  const [openInNewTab, setOpenInNewTab] = useState(false);
  const [isNofollow, setIsNofollow] = useState(false);
  const [isExistingLink, setIsExistingLink] = useState(false);

  // Search gợi ý bài viết nội bộ (Internal Link Intelligence)
  const [searchQuery, setSearchQuery] = useState('');
  const [isSearching, setIsSearching] = useState(false);
  const [suggestions, setSuggestions] = useState<SuggestedArticle[]>([]);
  const searchTimeoutRef = useRef<NodeJS.Timeout | null>(null);

  const openModal = useCallback(() => {
    editor.getEditorState().read(() => {
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) return;

      const node = selection.anchor.getNode();
      const parent = node.getParent();
      const linkNode = $isLinkNode(parent)
        ? parent
        : $isLinkNode(node)
        ? node
        : $findMatchingParent(node, $isLinkNode);

      if ($isLinkNode(linkNode)) {
        setIsExistingLink(true);
        setUrl(linkNode.getURL());
        setOpenInNewTab(linkNode.getTarget() === '_blank');
        const rel = linkNode.getRel() || '';
        setIsNofollow(rel.includes('nofollow'));
      } else {
        setIsExistingLink(false);
        setUrl('');
        setOpenInNewTab(false);
        setIsNofollow(false);
      }
      setSearchQuery('');
      setSuggestions([]);
      setIsOpen(true);
    });
  }, [editor]);

  useEffect(() => {
    return editor.registerCommand(
      OPEN_LINK_MODAL_COMMAND,
      () => {
        openModal();
        return true;
      },
      COMMAND_PRIORITY_NORMAL
    );
  }, [editor, openModal]);

  useEffect(() => {
    return editor.registerCommand(
      KEY_DOWN_COMMAND,
      (event: KeyboardEvent) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
          event.preventDefault();
          openModal();
          return true;
        }
        return false;
      },
      COMMAND_PRIORITY_NORMAL
    );
  }, [editor, openModal]);

  // Tìm kiếm bài viết nội bộ khi gõ
  useEffect(() => {
    if (!searchQuery.trim()) {
      setSuggestions([]);
      return;
    }

    if (searchTimeoutRef.current) clearTimeout(searchTimeoutRef.current);

    searchTimeoutRef.current = setTimeout(async () => {
      setIsSearching(true);
      try {
        const res = await get<{ data: SuggestedArticle[] }>('/articles', {
          search: searchQuery.trim(),
          per_page: 5,
        });
        setSuggestions(res.data || []);
      } catch {
        setSuggestions([]);
      } finally {
        setIsSearching(false);
      }
    }, 280);

    return () => {
      if (searchTimeoutRef.current) clearTimeout(searchTimeoutRef.current);
    };
  }, [searchQuery]);

  const handleApply = () => {
    const trimmed = url.trim();
    if (!trimmed) {
      handleRemove();
      return;
    }

    // Tự động thêm http:// nếu là domain thông thường
    let finalUrl = trimmed;
    if (!/^(https?:\/\/|mailto:|tel:|\/|#)/i.test(finalUrl)) {
      finalUrl = `https://${finalUrl}`;
    }

    const relParts: string[] = [];
    if (openInNewTab) {
      relParts.push('noopener', 'noreferrer');
    }
    if (isNofollow) {
      relParts.push('nofollow');
    }

    editor.dispatchCommand(TOGGLE_LINK_COMMAND, {
      url: finalUrl,
      target: openInNewTab ? '_blank' : null,
      rel: relParts.length > 0 ? relParts.join(' ') : null,
    } as any);

    setIsOpen(false);
  };

  const handleRemove = () => {
    editor.dispatchCommand(TOGGLE_LINK_COMMAND, null);
    setIsOpen(false);
  };

  const selectArticle = (article: SuggestedArticle) => {
    const targetUrl = article.wordpress_post_url || `/${article.slug}`;
    setUrl(targetUrl);
    setOpenInNewTab(false);
    setIsNofollow(false);
    setSuggestions([]);
  };

  if (!isOpen) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-[#172B4D]/30 p-4 backdrop-blur-[2px] animate-in fade-in duration-150">
      <div
        className="w-full max-w-md rounded-[16px] border border-[#E8EDF3] bg-white p-5 shadow-[0_12px_32px_rgba(16,24,40,0.12)] transition-all"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between border-b border-[#E8EDF3] pb-3">
          <div className="flex items-center gap-2 text-[#172B4D]">
            <div className="flex h-7 w-7 items-center justify-center rounded-[8px] bg-[#EAF3FF] text-[#2583E9]">
              <Link2 className="h-4 w-4" />
            </div>
            <h3 className="text-sm font-semibold">
              {isExistingLink ? 'Chỉnh sửa liên kết chuẩn SEO' : 'Chèn liên kết chuẩn SEO'}
            </h3>
          </div>
          <button
            type="button"
            onClick={() => setIsOpen(false)}
            className="rounded-[8px] p-1 text-[#98A2B3] hover:bg-[#F1F5F9] hover:text-[#172B4D] cursor-pointer"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <div className="mt-4 space-y-3.5">
          {/* Ô nhập URL */}
          <div>
            <label className="mb-1 block text-xs font-medium text-slate-600">
              Đường dẫn đích (URL)
            </label>
            <div className="relative">
              <Input
                type="text"
                value={url}
                onChange={(e) => setUrl(e.target.value)}
                placeholder="https://... hoặc /duong-dan-noi-bo"
                className="h-9 pr-8 text-xs font-normal"
                autoFocus
                onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), handleApply())}
              />
              {url && (
                <button
                  type="button"
                  onClick={() => setUrl('')}
                  className="absolute right-2 top-2.5 text-slate-300 hover:text-slate-500"
                >
                  <X className="h-4 w-4" />
                </button>
              )}
            </div>
          </div>

          {/* Tìm kiếm bài viết nội bộ (Internal Link Suggestion) */}
          <div className="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <label className="mb-1.5 flex items-center justify-between text-xs font-medium text-slate-600">
              <span className="flex items-center gap-1.5 text-sky-700">
                <Search className="h-3.5 w-3.5" /> Gợi ý bài viết nội bộ (Internal Link)
              </span>
              {isSearching && <span className="text-[10px] text-slate-400 animate-pulse">Đang tìm...</span>}
            </label>
            <Input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Gõ tiêu đề bài viết để tìm và đi link..."
              className="h-8 bg-white text-xs"
            />

            {suggestions.length > 0 && (
              <div className="mt-2 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white max-h-40 overflow-y-auto shadow-xs">
                {suggestions.map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => selectArticle(item)}
                    className="flex w-full items-start gap-2 p-2 text-left text-xs hover:bg-sky-50 transition-colors"
                  >
                    <FileText className="h-3.5 w-3.5 mt-0.5 text-sky-600 shrink-0" />
                    <div className="flex-1 min-w-0">
                      <p className="truncate font-medium text-slate-800">{item.title}</p>
                      <p className="truncate text-[10px] text-slate-400">/{item.slug}</p>
                    </div>
                  </button>
                ))}
              </div>
            )}
          </div>

          {/* Các thuộc tính SEO của Link */}
          <div className="space-y-2 pt-1">
            <label className="flex items-center gap-2 cursor-pointer select-none text-xs text-slate-700">
              <input
                type="checkbox"
                checked={openInNewTab}
                onChange={(e) => setOpenInNewTab(e.target.checked)}
                className="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
              />
              <span>Mở trong tab mới (<code className="text-[10px] text-slate-500">target="_blank" rel="noopener noreferrer"</code>)</span>
            </label>

            <label className="flex items-center gap-2 cursor-pointer select-none text-xs text-slate-700">
              <input
                type="checkbox"
                checked={isNofollow}
                onChange={(e) => setIsNofollow(e.target.checked)}
                className="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
              />
              <span>Thêm <code className="text-[10px] text-slate-500">rel="nofollow"</code> (cho link ngoài hoặc link affiliate)</span>
            </label>
          </div>
        </div>

        {/* Buttons */}
        <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-3">
          <div>
            {isExistingLink && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={handleRemove}
                className="h-8 gap-1.5 text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700"
              >
                <Trash2 className="h-3.5 w-3.5" /> Gỡ liên kết
              </Button>
            )}
          </div>

          <div className="flex gap-2">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setIsOpen(false)}
              className="h-8 text-xs"
            >
              Hủy
            </Button>
            <Button
              type="button"
              size="sm"
              onClick={handleApply}
              className="h-8 gap-1.5 text-xs font-medium"
            >
              <Check className="h-3.5 w-3.5" /> Áp dụng
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
}
