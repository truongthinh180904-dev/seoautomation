'use client';

import React, { useCallback, useEffect, useState } from 'react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import {
  $getRoot,
  $getSelection,
  $isRangeSelection,
  $isTextNode,
  SELECTION_CHANGE_COMMAND,
  COMMAND_PRIORITY_LOW,
} from 'lexical';
import { $isHeadingNode, $isQuoteNode } from '@lexical/rich-text';
import { $isListNode, $isListItemNode } from '@lexical/list';
import { $isTableCellNode, $isTableNode, $isTableRowNode } from '@lexical/table';
import { $isLinkNode } from '@lexical/link';
import { $isCodeNode } from '@lexical/code';
import { Clock, FileText, Maximize2, Minimize2, Terminal } from 'lucide-react';
import { Button } from '@/components/ui/button';

interface StatusBarPluginProps {
  isFullscreen: boolean;
  onToggleFullscreen: () => void;
  isCodeView?: boolean;
}

export default function StatusBarPlugin({
  isFullscreen,
  onToggleFullscreen,
  isCodeView = false,
}: StatusBarPluginProps) {
  const [editor] = useLexicalComposerContext();
  const [tagPath, setTagPath] = useState<string[]>(['body', 'p']);
  const [wordCount, setWordCount] = useState(0);
  const [charCount, setCharCount] = useState(0);

  const updateStats = useCallback(() => {
    editor.getEditorState().read(() => {
      // 1. Tính toán Word count và Char count
      const root = $getRoot();
      const text = root.getTextContent();
      const trimmed = text.trim();
      const words = trimmed ? trimmed.split(/\s+/).length : 0;
      setWordCount(words);
      setCharCount(text.length);

      // 2. Tính toán Breadcrumb thẻ HTML hiện tại
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) return;

      const path: string[] = ['body'];
      let curr: any = selection.anchor.getNode();

      const collected: string[] = [];

      while (curr && curr.getKey() !== 'root') {
        let tag = '';
        if ($isHeadingNode(curr)) {
          tag = curr.getTag();
        } else if ($isQuoteNode(curr)) {
          tag = 'blockquote';
        } else if ($isCodeNode(curr)) {
          tag = 'pre > code';
        } else if ($isTableCellNode(curr)) {
          tag = curr.getHeaderStyles() ? 'th' : 'td';
        } else if ($isTableRowNode(curr)) {
          tag = 'tr';
        } else if ($isTableNode(curr)) {
          tag = 'table';
        } else if ($isListItemNode(curr)) {
          tag = 'li';
        } else if ($isListNode(curr)) {
          tag = curr.getListType() === 'number' ? 'ol' : 'ul';
        } else if ($isLinkNode(curr)) {
          tag = 'a';
        } else if (curr.getType() === 'article-image') {
          tag = 'figure > img';
        } else if (curr.getType() === 'article-embed') {
          tag = 'figure > iframe';
        } else if (curr.getType() === 'paragraph') {
          tag = 'p';
        } else if ($isTextNode(curr)) {
          if (curr.hasFormat('bold')) collected.unshift('strong');
          if (curr.hasFormat('italic')) collected.unshift('em');
          if (curr.hasFormat('code')) collected.unshift('code');
        }

        if (tag && !collected.includes(tag)) {
          collected.unshift(tag);
        }
        curr = curr.getParent();
      }

      setTagPath([...path, ...(collected.length ? collected : ['p'])]);
    });
  }, [editor]);

  useEffect(() => {
    return editor.registerCommand(
      SELECTION_CHANGE_COMMAND,
      () => {
        updateStats();
        return false;
      },
      COMMAND_PRIORITY_LOW
    );
  }, [editor, updateStats]);

  useEffect(() => {
    return editor.registerUpdateListener(({ editorState }) => {
      editorState.read(updateStats);
    });
  }, [editor, updateStats]);

  const readingTime = Math.max(1, Math.ceil(wordCount / 220));

  return (
    <div className="flex flex-wrap items-center justify-between border-t border-slate-200 bg-slate-50/90 px-4 py-2 text-[11px] text-slate-500 select-none">
      {/* HTML Breadcrumb Path */}
      <div className="flex items-center gap-1.5 overflow-x-auto font-mono text-slate-600">
        <Terminal className="h-3 w-3 text-slate-400 shrink-0" />
        {isCodeView ? (
          <span className="text-emerald-600 font-semibold">HTML Source Mode</span>
        ) : (
          tagPath.map((tag, idx) => (
            <React.Fragment key={`${tag}-${idx}`}>
              {idx > 0 && <span className="text-slate-300">›</span>}
              <span className={idx === tagPath.length - 1 ? 'font-semibold text-sky-700 bg-sky-100/60 px-1 py-0.5 rounded' : ''}>
                {tag}
              </span>
            </React.Fragment>
          ))
        )}
      </div>

      {/* Stats & Actions */}
      <div className="flex items-center gap-4 shrink-0">
        <div className="flex items-center gap-1.5 font-medium text-slate-700">
          <FileText className="h-3.5 w-3.5 text-slate-400" />
          <span>{wordCount.toLocaleString()} từ</span>
          <span className="text-slate-300">•</span>
          <span>{charCount.toLocaleString()} ký tự</span>
        </div>

        <div className="flex items-center gap-1 text-slate-500">
          <Clock className="h-3 w-3 text-slate-400" />
          <span>~{readingTime} phút đọc</span>
        </div>

        <div className="h-3.5 w-px bg-slate-200" />

        <Button
          type="button"
          variant="ghost"
          size="sm"
          onClick={onToggleFullscreen}
          className="h-6 gap-1 px-2 text-[11px] font-medium text-slate-600 hover:text-slate-900 hover:bg-slate-200/60"
          title={isFullscreen ? 'Thu nhỏ cửa sổ (Esc)' : 'Toàn màn hình / Distraction-free mode'}
        >
          {isFullscreen ? <Minimize2 className="h-3 w-3" /> : <Maximize2 className="h-3 w-3" />}
          <span>{isFullscreen ? 'Thu nhỏ' : 'Toàn màn hình'}</span>
        </Button>
      </div>
    </div>
  );
}
