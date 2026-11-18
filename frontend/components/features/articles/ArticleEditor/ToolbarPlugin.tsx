'use client';

import React, { useCallback, useEffect, useState } from 'react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import {
  $createParagraphNode,
  $getRoot,
  $getSelection,
  $insertNodes,
  $isElementNode,
  $isRangeSelection,
  $isTextNode,
  CAN_REDO_COMMAND,
  CAN_UNDO_COMMAND,
  COMMAND_PRIORITY_CRITICAL,
  FORMAT_ELEMENT_COMMAND,
  FORMAT_TEXT_COMMAND,
  INDENT_CONTENT_COMMAND,
  OUTDENT_CONTENT_COMMAND,
  REDO_COMMAND,
  SELECTION_CHANGE_COMMAND,
  UNDO_COMMAND,
  type ElementFormatType,
  type TextFormatType,
} from 'lexical';
import { $getSelectionStyleValueForProperty, $patchStyleText, $setBlocksType } from '@lexical/selection';
import {
  $createHeadingNode,
  $createQuoteNode,
  $isHeadingNode,
  $isQuoteNode,
  type HeadingTagType,
} from '@lexical/rich-text';
import {
  $isListNode,
  INSERT_ORDERED_LIST_COMMAND,
  INSERT_UNORDERED_LIST_COMMAND,
  ListNode,
  REMOVE_LIST_COMMAND,
} from '@lexical/list';
import { $createCodeNode, $isCodeNode } from '@lexical/code';
import { $isLinkNode, TOGGLE_LINK_COMMAND } from '@lexical/link';
import { INSERT_TABLE_COMMAND } from '@lexical/table';
import { INSERT_HORIZONTAL_RULE_COMMAND } from '@lexical/react/LexicalHorizontalRuleNode';
import { $findMatchingParent, $getNearestNodeOfType, mergeRegister } from '@lexical/utils';
import {
  AlignCenter,
  AlignJustify,
  AlignLeft,
  AlignRight,
  Baseline,
  Bold,
  Code,
  Code2,
  Eye,
  Highlighter,
  ImagePlus,
  IndentDecrease,
  IndentIncrease,
  Italic,
  Link2,
  Link2Off,
  List,
  ListOrdered,
  Minus,
  Quote,
  Redo,
  RemoveFormatting,
  Strikethrough,
  Table2,
  Type,
  Underline,
  Undo,
  Video,
} from 'lucide-react';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { $createImageNode } from './nodes/ImageNode';
import { ImageDetailsDialog, type ImageDetails } from './nodes/ImageDetailsDialog';
import { $createEmbedNode } from './nodes/EmbedNode';
import EmbedDialog from './nodes/EmbedDialog';
import { OPEN_LINK_MODAL_COMMAND } from './plugins/LinkModalPlugin';

type BlockType = 'paragraph' | 'h1' | 'h2' | 'h3' | 'h4' | 'h5' | 'h6' | 'quote' | 'code' | 'bullet' | 'number';

const BLOCK_LABELS: Record<BlockType, string> = {
  paragraph: 'Đoạn văn',
  h1: 'Tiêu đề 1 (H1)',
  h2: 'Tiêu đề 2 (H2)',
  h3: 'Tiêu đề 3 (H3)',
  h4: 'Tiêu đề 4 (H4)',
  h5: 'Tiêu đề 5 (H5)',
  h6: 'Tiêu đề 6 (H6)',
  quote: 'Trích dẫn',
  code: 'Khối mã',
  bullet: 'Danh sách chấm',
  number: 'Danh sách số',
};

const FONT_FAMILIES = [
  { label: 'Font mặc định', value: 'inherit' },
  { label: 'Arial', value: 'Arial, Helvetica, sans-serif' },
  { label: 'Georgia', value: 'Georgia, serif' },
  { label: 'Times New Roman', value: '"Times New Roman", Times, serif' },
  { label: 'Roboto', value: '"Roboto", sans-serif' },
  { label: 'Inter', value: '"Inter", sans-serif' },
];

const FONT_SIZES = ['13px', '14px', '16px', '18px', '20px', '24px', '30px'];

const COLORS = ['#0f172a', '#475569', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0284c7', '#2563eb', '#7c3aed', '#db2777'];
const HIGHLIGHTS = ['#fef08a', '#bbf7d0', '#bae6fd', '#fecaca', '#e9d5ff', '#fed7aa'];

function ToolButton({
  active,
  disabled,
  title,
  onClick,
  children,
}: {
  active?: boolean;
  disabled?: boolean;
  title: string;
  onClick?: () => void;
  children: React.ReactNode;
}) {
  return (
    <button
      type="button"
      title={title}
      aria-label={title}
      aria-pressed={active}
      disabled={disabled}
      onMouseDown={(e) => e.preventDefault()}
      onClick={onClick}
      className={cn(
        'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-slate-600 transition-colors hover:bg-slate-200/70 hover:text-slate-900 disabled:pointer-events-none disabled:opacity-35',
        active && 'bg-sky-100 text-sky-700 hover:bg-sky-100'
      )}
    >
      {children}
    </button>
  );
}

const Divider = () => <span className="mx-1 h-6 w-px shrink-0 bg-slate-200" />;

interface ToolbarPluginProps {
  isCodeView?: boolean;
  onToggleCodeView?: (isCode: boolean) => void;
}

export default function ToolbarPlugin({
  isCodeView = false,
  onToggleCodeView,
}: ToolbarPluginProps) {
  const [editor] = useLexicalComposerContext();
  const [canUndo, setCanUndo] = useState(false);
  const [canRedo, setCanRedo] = useState(false);
  const [blockType, setBlockType] = useState<BlockType>('paragraph');
  const [fontFamily, setFontFamily] = useState('inherit');
  const [fontSize, setFontSize] = useState('16px');
  const [formats, setFormats] = useState<Record<string, boolean>>({});
  const [elementFormat, setElementFormat] = useState<ElementFormatType>('left');
  const [isLink, setIsLink] = useState(false);
  const [fontColor, setFontColor] = useState('');
  const [isImageOpen, setImageOpen] = useState(false);
  const [isEmbedOpen, setEmbedOpen] = useState(false);

  const refreshToolbar = useCallback(() => {
    const selection = $getSelection();
    if (!$isRangeSelection(selection)) return;

    setFormats({
      bold: selection.hasFormat('bold'),
      italic: selection.hasFormat('italic'),
      underline: selection.hasFormat('underline'),
      strikethrough: selection.hasFormat('strikethrough'),
      code: selection.hasFormat('code'),
    });
    setFontColor($getSelectionStyleValueForProperty(selection, 'color', ''));
    setFontFamily($getSelectionStyleValueForProperty(selection, 'font-family', 'inherit'));
    setFontSize($getSelectionStyleValueForProperty(selection, 'font-size', '16px'));

    const anchorNode = selection.anchor.getNode();
    const element =
      anchorNode.getKey() === 'root'
        ? anchorNode
        : $findMatchingParent(anchorNode, (n) => {
            const parent = n.getParent();
            return parent !== null && parent.getKey() === 'root';
          }) ?? anchorNode.getTopLevelElementOrThrow();

    const parent = anchorNode.getParent();
    setIsLink($isLinkNode(parent) || $isLinkNode(anchorNode));

    if ($isElementNode(element)) setElementFormat(element.getFormatType() || 'left');

    if ($isListNode(element)) {
      const parentList = $getNearestNodeOfType(anchorNode, ListNode);
      setBlockType((parentList ?? element).getListType() === 'number' ? 'number' : 'bullet');
    } else if ($isHeadingNode(element)) {
      const tag = element.getTag();
      setBlockType((['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].includes(tag) ? tag : 'h4') as BlockType);
    } else if ($isQuoteNode(element)) {
      setBlockType('quote');
    } else if ($isCodeNode(element)) {
      setBlockType('code');
    } else {
      setBlockType('paragraph');
    }
  }, []);

  useEffect(() => {
    return mergeRegister(
      editor.registerUpdateListener(({ editorState }) => editorState.read(refreshToolbar)),
      editor.registerCommand(
        SELECTION_CHANGE_COMMAND,
        () => {
          refreshToolbar();
          return false;
        },
        COMMAND_PRIORITY_CRITICAL
      ),
      editor.registerCommand(CAN_UNDO_COMMAND, (p) => (setCanUndo(p), false), COMMAND_PRIORITY_CRITICAL),
      editor.registerCommand(CAN_REDO_COMMAND, (p) => (setCanRedo(p), false), COMMAND_PRIORITY_CRITICAL)
    );
  }, [editor, refreshToolbar]);

  const changeBlockType = (type: BlockType) => {
    if (type === 'bullet') {
      editor.dispatchCommand(blockType === 'bullet' ? REMOVE_LIST_COMMAND : INSERT_UNORDERED_LIST_COMMAND, undefined);
      return;
    }
    if (type === 'number') {
      editor.dispatchCommand(blockType === 'number' ? REMOVE_LIST_COMMAND : INSERT_ORDERED_LIST_COMMAND, undefined);
      return;
    }
    editor.update(() => {
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) return;
      if (type === 'paragraph') $setBlocksType(selection, () => $createParagraphNode());
      else if (type === 'quote') $setBlocksType(selection, () => $createQuoteNode());
      else if (type === 'code') $setBlocksType(selection, () => $createCodeNode());
      else $setBlocksType(selection, () => $createHeadingNode(type as HeadingTagType));
    });
  };

  const format = (f: TextFormatType) => editor.dispatchCommand(FORMAT_TEXT_COMMAND, f);
  const align = (a: ElementFormatType) => editor.dispatchCommand(FORMAT_ELEMENT_COMMAND, a);

  const applyStyle = (style: Record<string, string | null>) => {
    editor.update(() => {
      const selection = $getSelection();
      if ($isRangeSelection(selection)) $patchStyleText(selection, style);
    });
  };

  const clearFormatting = () => {
    editor.update(() => {
      const selection = $getSelection();
      if (!$isRangeSelection(selection)) return;
      selection.getNodes().forEach((node) => {
        if ($isTextNode(node)) {
          node.setFormat(0);
          node.setStyle('');
        }
      });
    });
  };

  const insertImage = (details: ImageDetails) => {
    editor.update(() => {
      if (!$getSelection()) $getRoot().selectEnd();
      $insertNodes([$createImageNode(details)]);
    });
  };

  const insertEmbed = (embed: { src: string; provider: 'youtube' | 'vimeo' | 'iframe'; title: string }) => {
    editor.update(() => {
      if (!$getSelection()) $getRoot().selectEnd();
      $insertNodes([$createEmbedNode(embed)]);
    });
  };

  const insertTable = (rows: number, columns: number) => {
    editor.dispatchCommand(INSERT_TABLE_COMMAND, {
      rows: String(rows),
      columns: String(columns),
      includeHeaders: { rows: true, columns: false },
    });
  };

  return (
    <div className="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-1 border-b border-slate-200 bg-slate-50/95 p-1.5 backdrop-blur">
      <div className="flex flex-wrap items-center gap-0.5">
        <ToolButton title="Hoàn tác (Ctrl+Z)" disabled={!canUndo || isCodeView} onClick={() => editor.dispatchCommand(UNDO_COMMAND, undefined)}>
          <Undo className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Làm lại (Ctrl+Y)" disabled={!canRedo || isCodeView} onClick={() => editor.dispatchCommand(REDO_COMMAND, undefined)}>
          <Redo className="h-4 w-4" />
        </ToolButton>

        <Divider />

        {/* Heading / Block selector */}
        <select
          aria-label="Kiểu khối văn bản"
          value={blockType}
          disabled={isCodeView}
          onChange={(e) => changeBlockType(e.target.value as BlockType)}
          className="h-8 rounded-md border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500/30 disabled:opacity-50"
        >
          {(Object.keys(BLOCK_LABELS) as BlockType[]).map((t) => (
            <option key={t} value={t}>
              {BLOCK_LABELS[t]}
            </option>
          ))}
        </select>

        {/* Font Family selector */}
        <select
          aria-label="Font chữ"
          value={fontFamily}
          disabled={isCodeView}
          onChange={(e) => {
            const font = e.target.value;
            setFontFamily(font);
            applyStyle({ 'font-family': font === 'inherit' ? null : font });
          }}
          className="h-8 rounded-md border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500/30 disabled:opacity-50"
        >
          {FONT_FAMILIES.map((f) => (
            <option key={f.value} value={f.value}>
              {f.label}
            </option>
          ))}
        </select>

        {/* Font Size selector */}
        <select
          aria-label="Cỡ chữ"
          value={fontSize}
          disabled={isCodeView}
          onChange={(e) => {
            const size = e.target.value;
            setFontSize(size);
            applyStyle({ 'font-size': size });
          }}
          className="h-8 rounded-md border border-slate-200 bg-white px-1.5 text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500/30 disabled:opacity-50"
        >
          {FONT_SIZES.map((sz) => (
            <option key={sz} value={sz}>
              {sz}
            </option>
          ))}
        </select>

        <Divider />

        {/* Basic Formats */}
        <ToolButton title="In đậm (Ctrl+B)" disabled={isCodeView} active={formats.bold} onClick={() => format('bold')}>
          <Bold className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="In nghiêng (Ctrl+I)" disabled={isCodeView} active={formats.italic} onClick={() => format('italic')}>
          <Italic className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Gạch chân (Ctrl+U)" disabled={isCodeView} active={formats.underline} onClick={() => format('underline')}>
          <Underline className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Gạch ngang" disabled={isCodeView} active={formats.strikethrough} onClick={() => format('strikethrough')}>
          <Strikethrough className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Mã nội tuyến" disabled={isCodeView} active={formats.code} onClick={() => format('code')}>
          <Code className="h-4 w-4" />
        </ToolButton>

        {/* Trích dẫn nổi bật <blockquote> */}
        <ToolButton title="Trích dẫn nổi bật (Blockquote)" disabled={isCodeView} active={blockType === 'quote'} onClick={() => changeBlockType('quote')}>
          <Quote className="h-4 w-4" />
        </ToolButton>

        {/* Màu chữ */}
        <Popover>
          <PopoverTrigger
            title="Màu chữ"
            disabled={isCodeView}
            className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-slate-600 transition-colors hover:bg-slate-200/70 hover:text-slate-900 disabled:opacity-35"
          >
            <Baseline className="h-4 w-4" style={{ color: fontColor || undefined }} />
          </PopoverTrigger>
          <PopoverContent className="w-auto p-2">
            <div className="grid grid-cols-5 gap-1.5">
              {COLORS.map((c) => (
                <button
                  key={c}
                  type="button"
                  title={c}
                  onClick={() => applyStyle({ color: c })}
                  className="h-6 w-6 rounded-full border border-slate-200 transition-transform hover:scale-110"
                  style={{ backgroundColor: c }}
                />
              ))}
            </div>
            <Button variant="ghost" size="sm" className="mt-2 w-full text-xs" onClick={() => applyStyle({ color: null })}>
              Màu mặc định
            </Button>
          </PopoverContent>
        </Popover>

        {/* Highlight */}
        <Popover>
          <PopoverTrigger
            title="Tô nền chữ (highlight)"
            disabled={isCodeView}
            className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-slate-600 transition-colors hover:bg-slate-200/70 hover:text-slate-900 disabled:opacity-35"
          >
            <Highlighter className="h-4 w-4" />
          </PopoverTrigger>
          <PopoverContent className="w-auto p-2">
            <div className="grid grid-cols-6 gap-1.5">
              {HIGHLIGHTS.map((c) => (
                <button
                  key={c}
                  type="button"
                  title={c}
                  onClick={() => applyStyle({ 'background-color': c })}
                  className="h-6 w-6 rounded border border-slate-200 transition-transform hover:scale-110"
                  style={{ backgroundColor: c }}
                />
              ))}
            </div>
            <Button variant="ghost" size="sm" className="mt-2 w-full text-xs" onClick={() => applyStyle({ 'background-color': null })}>
              Bỏ tô nền
            </Button>
          </PopoverContent>
        </Popover>

        <Divider />

        {/* SEO Link Button */}
        {isLink ? (
          <ToolButton title="Gỡ liên kết" active onClick={() => editor.dispatchCommand(TOGGLE_LINK_COMMAND, null)}>
            <Link2Off className="h-4 w-4 text-sky-700" />
          </ToolButton>
        ) : (
          <ToolButton
            title="Chèn liên kết chuẩn SEO (Ctrl+K)"
            disabled={isCodeView}
            onClick={() => editor.dispatchCommand(OPEN_LINK_MODAL_COMMAND, undefined)}
          >
            <Link2 className="h-4 w-4" />
          </ToolButton>
        )}

        <Divider />

        {/* Alignment */}
        <ToolButton title="Căn trái" disabled={isCodeView} active={elementFormat === 'left' || elementFormat === ''} onClick={() => align('left')}>
          <AlignLeft className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Căn giữa" disabled={isCodeView} active={elementFormat === 'center'} onClick={() => align('center')}>
          <AlignCenter className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Căn phải" disabled={isCodeView} active={elementFormat === 'right'} onClick={() => align('right')}>
          <AlignRight className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Căn đều hai bên" disabled={isCodeView} active={elementFormat === 'justify'} onClick={() => align('justify')}>
          <AlignJustify className="h-4 w-4" />
        </ToolButton>

        <Divider />

        {/* Lists & Indentation */}
        <ToolButton title="Danh sách chấm" disabled={isCodeView} active={blockType === 'bullet'} onClick={() => changeBlockType('bullet')}>
          <List className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Danh sách số" disabled={isCodeView} active={blockType === 'number'} onClick={() => changeBlockType('number')}>
          <ListOrdered className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Giảm thụt lề" disabled={isCodeView} onClick={() => editor.dispatchCommand(OUTDENT_CONTENT_COMMAND, undefined)}>
          <IndentDecrease className="h-4 w-4" />
        </ToolButton>
        <ToolButton title="Tăng thụt lề" disabled={isCodeView} onClick={() => editor.dispatchCommand(INDENT_CONTENT_COMMAND, undefined)}>
          <IndentIncrease className="h-4 w-4" />
        </ToolButton>

        <Divider />

        {/* Image insertion */}
        <ToolButton title="Chèn hình ảnh chuẩn SEO (Upload / Media / URL)" disabled={isCodeView} onClick={() => setImageOpen(true)}>
          <ImagePlus className="h-4 w-4 text-sky-600" />
          <span className="ml-1 hidden text-xs font-medium xl:inline">Ảnh</span>
        </ToolButton>

        {/* Embed Video / Iframe */}
        <ToolButton title="Nhúng Video YouTube, Vimeo hoặc mã <iframe>" disabled={isCodeView} onClick={() => setEmbedOpen(true)}>
          <Video className="h-4 w-4 text-purple-600" />
          <span className="ml-1 hidden text-xs font-medium xl:inline">Nhúng Video</span>
        </ToolButton>

        {/* Table insertion */}
        <Popover>
          <PopoverTrigger
            title="Chèn bảng"
            disabled={isCodeView}
            className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-slate-600 transition-colors hover:bg-slate-200/70 hover:text-slate-900 disabled:opacity-35"
          >
            <Table2 className="h-4 w-4" />
          </PopoverTrigger>
          <PopoverContent className="w-48 p-2">
            <p className="mb-1.5 px-1 text-xs font-semibold text-slate-600">Chèn bảng (có hàng tiêu đề)</p>
            {[
              [3, 2],
              [3, 3],
              [4, 3],
              [5, 4],
              [6, 4],
            ].map(([r, c]) => (
              <button
                key={`${r}x${c}`}
                type="button"
                onClick={() => insertTable(r, c)}
                className="block w-full rounded px-2 py-1.5 text-left text-xs hover:bg-slate-100"
              >
                {r} hàng × {c} cột
              </button>
            ))}
          </PopoverContent>
        </Popover>

        {/* HR */}
        <ToolButton title="Đường kẻ ngang" disabled={isCodeView} onClick={() => editor.dispatchCommand(INSERT_HORIZONTAL_RULE_COMMAND, undefined)}>
          <Minus className="h-4 w-4" />
        </ToolButton>

        {/* Clear formatting */}
        <ToolButton title="Xóa định dạng" disabled={isCodeView} onClick={clearFormatting}>
          <RemoveFormatting className="h-4 w-4" />
        </ToolButton>
      </div>

      {/* Cụm chuyển đổi chế độ [ Trực quan (Visual) | Mã nguồn HTML ] */}
      {onToggleCodeView && (
        <div className="flex items-center gap-1 shrink-0 pl-2">
          <div className="flex items-center rounded-lg border border-slate-200 bg-white p-0.5 shadow-2xs">
            <button
              type="button"
              onClick={() => onToggleCodeView(false)}
              className={cn(
                'flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium transition-all',
                !isCodeView
                  ? 'bg-sky-50 text-sky-700 font-semibold shadow-2xs'
                  : 'text-slate-600 hover:text-slate-900'
              )}
              title="Chế độ soạn thảo trực quan (Visual Editor)"
            >
              <Eye className="h-3.5 w-3.5 text-sky-600" />
              <span>Trực quan</span>
            </button>
            <button
              type="button"
              onClick={() => onToggleCodeView(true)}
              className={cn(
                'flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium transition-all',
                isCodeView
                  ? 'bg-slate-900 text-white font-semibold shadow-2xs'
                  : 'text-slate-600 hover:text-slate-900'
              )}
              title="Chế độ sửa mã nguồn HTML (Code View)"
            >
              <Code2 className="h-3.5 w-3.5 text-emerald-400" />
              <span>HTML</span>
            </button>
          </div>
        </div>
      )}

      {/* Image Modal */}
      <ImageDetailsDialog
        open={isImageOpen}
        onOpenChange={setImageOpen}
        title="Chèn hình ảnh vào bài viết (Chuẩn SEO)"
        submitLabel="Chèn ảnh"
        onSubmit={insertImage}
      />

      {/* Embed Modal */}
      <EmbedDialog
        open={isEmbedOpen}
        onOpenChange={setEmbedOpen}
        onSubmit={insertEmbed}
      />
    </div>
  );
}
