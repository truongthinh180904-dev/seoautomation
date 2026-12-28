'use client';

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import {
  $getSelection,
  $isRangeSelection,
  FORMAT_TEXT_COMMAND,
  SELECTION_CHANGE_COMMAND,
  COMMAND_PRIORITY_LOW,
} from 'lexical';
import { $setBlocksType, $patchStyleText } from '@lexical/selection';
import { $createHeadingNode } from '@lexical/rich-text';
import {
  Bold,
  Code,
  Heading2,
  Heading3,
  Highlighter,
  Italic,
  Link2,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { OPEN_LINK_MODAL_COMMAND } from './LinkModalPlugin';

export default function FloatingBubbleMenuPlugin() {
  const [editor] = useLexicalComposerContext();
  const [isVisible, setIsVisible] = useState(false);
  const [position, setPosition] = useState({ top: 0, left: 0 });
  const [isBold, setIsBold] = useState(false);
  const [isItalic, setIsItalic] = useState(false);
  const [isCode, setIsCode] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);

  const updateMenu = useCallback(() => {
    editor.getEditorState().read(() => {
      const selection = $getSelection();
      const nativeSelection = window.getSelection();

      if (
        !$isRangeSelection(selection) ||
        selection.isCollapsed() ||
        !nativeSelection ||
        nativeSelection.isCollapsed ||
        nativeSelection.rangeCount === 0
      ) {
        setIsVisible(false);
        return;
      }

      const text = selection.getTextContent();
      if (!text || text.trim().length === 0) {
        setIsVisible(false);
        return;
      }

      setIsBold(selection.hasFormat('bold'));
      setIsItalic(selection.hasFormat('italic'));
      setIsCode(selection.hasFormat('code'));

      try {
        const range = nativeSelection.getRangeAt(0);
        const rect = range.getBoundingClientRect();

        if (rect.width === 0 && rect.height === 0) {
          setIsVisible(false);
          return;
        }

        // Đặt vị trí nổi ngay phía trên đoạn text được bôi đen
        const top = rect.top - 46;
        const left = rect.left + rect.width / 2;

        setPosition({
          top: Math.max(10, top),
          left: Math.max(10, left),
        });
        setIsVisible(true);
      } catch {
        setIsVisible(false);
      }
    });
  }, [editor]);

  useEffect(() => {
    return editor.registerCommand(
      SELECTION_CHANGE_COMMAND,
      () => {
        updateMenu();
        return false;
      },
      COMMAND_PRIORITY_LOW
    );
  }, [editor, updateMenu]);

  useEffect(() => {
    return editor.registerUpdateListener(({ editorState }) => {
      editorState.read(updateMenu);
    });
  }, [editor, updateMenu]);

  // Lắng nghe scroll để cập nhật vị trí bubble menu
  useEffect(() => {
    const handleScroll = () => {
      if (isVisible) updateMenu();
    };
    window.addEventListener('scroll', handleScroll, { passive: true });
    return () => window.removeEventListener('scroll', handleScroll);
  }, [isVisible, updateMenu]);

  if (!isVisible) return null;

  return (
    <div
      ref={menuRef}
      style={{
        position: 'fixed',
        top: `${position.top}px`,
        left: `${position.left}px`,
        transform: 'translateX(-50%)',
      }}
      className="z-50 flex items-center gap-0.5 rounded-xl border border-slate-700 bg-slate-900/95 p-1 text-white shadow-xl backdrop-blur-md animate-in fade-in zoom-in-95 duration-100"
    >
      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.dispatchCommand(FORMAT_TEXT_COMMAND, 'bold');
        }}
        className={cn(
          'flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 transition-colors',
          isBold && 'bg-blue-600 text-white'
        )}
        title="In đậm (Ctrl+B)"
      >
        <Bold className="h-3.5 w-3.5" />
      </button>

      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.dispatchCommand(FORMAT_TEXT_COMMAND, 'italic');
        }}
        className={cn(
          'flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 transition-colors',
          isItalic && 'bg-blue-600 text-white'
        )}
        title="In nghiêng (Ctrl+I)"
      >
        <Italic className="h-3.5 w-3.5" />
      </button>

      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.dispatchCommand(OPEN_LINK_MODAL_COMMAND, undefined);
        }}
        className="flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 hover:text-white transition-colors"
        title="Chèn liên kết SEO (Ctrl+K)"
      >
        <Link2 className="h-3.5 w-3.5" />
      </button>

      <div className="mx-0.5 h-4 w-px bg-slate-700" />

      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.update(() => {
            const selection = $getSelection();
            if ($isRangeSelection(selection)) {
              $setBlocksType(selection, () => $createHeadingNode('h2'));
            }
          });
        }}
        className="flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 hover:text-white transition-colors"
        title="Đổi thành Tiêu đề H2"
      >
        <Heading2 className="h-3.5 w-3.5" />
      </button>

      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.update(() => {
            const selection = $getSelection();
            if ($isRangeSelection(selection)) {
              $setBlocksType(selection, () => $createHeadingNode('h3'));
            }
          });
        }}
        className="flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 hover:text-white transition-colors"
        title="Đổi thành Tiêu đề H3"
      >
        <Heading3 className="h-3.5 w-3.5" />
      </button>

      <div className="mx-0.5 h-4 w-px bg-slate-700" />

      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.update(() => {
            const selection = $getSelection();
            if ($isRangeSelection(selection)) {
              $patchStyleText(selection, { 'background-color': '#fef08a' });
            }
          });
        }}
        className="flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 hover:text-amber-300 transition-colors"
        title="Tô sáng (Highlight)"
      >
        <Highlighter className="h-3.5 w-3.5" />
      </button>

      <button
        type="button"
        onMouseDown={(e) => {
          e.preventDefault();
          editor.dispatchCommand(FORMAT_TEXT_COMMAND, 'code');
        }}
        className={cn(
          'flex h-7 w-7 items-center justify-center rounded-lg hover:bg-slate-800 text-slate-300 transition-colors',
          isCode && 'bg-blue-600 text-white'
        )}
        title="Mã nội tuyến (Inline Code)"
      >
        <Code className="h-3.5 w-3.5" />
      </button>
    </div>
  );
}
