'use client';

import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  $applyNodeReplacement,
  $getNodeByKey,
  $getSelection,
  $isNodeSelection,
  CLICK_COMMAND,
  COMMAND_PRIORITY_LOW,
  DecoratorNode,
  KEY_BACKSPACE_COMMAND,
  KEY_DELETE_COMMAND,
  type DOMConversionMap,
  type DOMConversionOutput,
  type DOMExportOutput,
  type EditorConfig,
  type LexicalNode,
  type NodeKey,
  type SerializedLexicalNode,
  type Spread,
} from 'lexical';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import { useLexicalNodeSelection } from '@lexical/react/useLexicalNodeSelection';
import { mergeRegister } from '@lexical/utils';
import {
  AlignCenter,
  AlignLeft,
  AlignRight,
  ImageUp,
  Loader2,
  Maximize2,
  Pencil,
  Trash2,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { ImageDetailsDialog, uploadEditorImage, type ImageDetails } from './ImageDetailsDialog';

export type ImageAlign = 'left' | 'center' | 'right' | 'full';

export interface ImagePayload {
  src: string;
  altText?: string;
  title?: string;
  caption?: string;
  width?: number; // phần trăm chiều rộng khung bài viết (25 - 100)
  align?: ImageAlign;
  key?: NodeKey;
}

export type SerializedImageNode = Spread<
  { src: string; altText: string; title: string; caption: string; width: number; align: ImageAlign },
  SerializedLexicalNode
>;

function parseWidth(el: HTMLElement | null): number {
  if (!el) return 100;
  const styleWidth = el.style?.width || '';
  const pct = styleWidth.match(/(\d+(?:\.\d+)?)%/);
  if (pct) return Math.min(100, Math.max(20, Math.round(Number(pct[1]))));
  const dataWidth = Number(el.getAttribute('data-width'));
  return dataWidth >= 20 && dataWidth <= 100 ? dataWidth : 100;
}

function parseAlign(el: HTMLElement | null): ImageAlign {
  const value = (el?.getAttribute('data-align') || el?.style?.textAlign || '').toLowerCase();
  if (value === 'left' || value === 'right' || value === 'full') return value as ImageAlign;
  if (el?.style?.float === 'left') return 'left';
  if (el?.style?.float === 'right') return 'right';
  if (el?.classList?.contains('alignleft')) return 'left';
  if (el?.classList?.contains('alignright')) return 'right';
  if (el?.classList?.contains('alignfull')) return 'full';
  return 'center';
}

function convertImgElement(domNode: Node): DOMConversionOutput | null {
  const img = domNode as HTMLImageElement;
  const src = img.getAttribute('src');
  if (!src || src.startsWith('file:')) return null;
  return {
    node: $createImageNode({
      src,
      altText: img.getAttribute('alt') || '',
      title: img.getAttribute('title') || '',
      width: parseWidth(img),
      align: parseAlign(img),
    }),
  };
}

function convertFigureElement(domNode: Node): DOMConversionOutput | null {
  const figure = domNode as HTMLElement;
  const img = figure.querySelector('img');
  const src = img?.getAttribute('src');
  if (!img || !src) return null;
  const caption = (figure.querySelector('figcaption')?.textContent || '').replace(/^\s*📷\s*/, '').trim();
  return {
    node: $createImageNode({
      src,
      altText: img.getAttribute('alt') || '',
      title: img.getAttribute('title') || '',
      caption,
      width: parseWidth(figure.getAttribute('data-width') ? figure : img),
      align: parseAlign(figure),
    }),
    forChild: () => null,
  };
}

export class ImageNode extends DecoratorNode<React.ReactElement> {
  __src: string;
  __altText: string;
  __title: string;
  __caption: string;
  __width: number;
  __align: ImageAlign;

  static getType(): string {
    return 'article-image';
  }

  static clone(node: ImageNode): ImageNode {
    return new ImageNode(
      {
        src: node.__src,
        altText: node.__altText,
        title: node.__title,
        caption: node.__caption,
        width: node.__width,
        align: node.__align,
      },
      node.__key
    );
  }

  static importJSON(json: SerializedImageNode): ImageNode {
    return $createImageNode(json);
  }

  static importDOM(): DOMConversionMap | null {
    return {
      figure: (node: Node) =>
        (node as HTMLElement).querySelector('img') ? { conversion: convertFigureElement, priority: 2 } : null,
      img: () => ({ conversion: convertImgElement, priority: 1 }),
    };
  }

  constructor(payload: ImagePayload, key?: NodeKey) {
    super(key);
    this.__src = payload.src;
    this.__altText = payload.altText || '';
    this.__title = payload.title || '';
    this.__caption = payload.caption || '';
    this.__width = payload.align === 'full' ? 100 : payload.width || 100;
    this.__align = payload.align || 'center';
  }

  exportJSON(): SerializedImageNode {
    return {
      ...super.exportJSON(),
      type: 'article-image',
      version: 1,
      src: this.__src,
      altText: this.__altText,
      title: this.__title,
      caption: this.__caption,
      width: this.__width,
      align: this.__align,
    };
  }

  /** Xuất HTML chuẩn SEO WordPress (figure.wp-block-image + img alt/title + figcaption) */
  exportDOM(): DOMExportOutput {
    const figure = document.createElement('figure');
    figure.className = cn(
      'wp-block-image',
      this.__align === 'left' && 'alignleft',
      this.__align === 'right' && 'alignright',
      this.__align === 'center' && 'aligncenter',
      this.__align === 'full' && 'alignfull size-full'
    );
    figure.setAttribute('data-align', this.__align);
    figure.setAttribute('data-width', String(this.__width));

    const marginByAlign: Record<ImageAlign, string> = {
      left: '16px auto 16px 0',
      center: '24px auto',
      right: '16px 0 16px auto',
      full: '28px 0',
    };
    figure.style.cssText = `margin: ${marginByAlign[this.__align]}; width: ${this.__width}%; text-align: center;`;

    const img = document.createElement('img');
    img.setAttribute('src', this.__src);
    img.setAttribute('alt', this.__altText);
    if (this.__title) {
      img.setAttribute('title', this.__title);
    }
    img.setAttribute('loading', 'lazy');
    img.style.cssText = 'width: 100%; height: auto; border-radius: 12px; object-fit: cover;';
    figure.appendChild(img);

    if (this.__caption) {
      const figcaption = document.createElement('figcaption');
      figcaption.textContent = this.__caption;
      figcaption.style.cssText = 'font-size: 13px; color: #64748b; font-style: italic; margin-top: 8px;';
      figure.appendChild(figcaption);
    }
    return { element: figure };
  }

  createDOM(config: EditorConfig): HTMLElement {
    const span = document.createElement('span');
    const className = config.theme.image as string | undefined;
    span.className = cn('block w-full', className);
    return span;
  }

  updateDOM(): false {
    return false;
  }

  getTextContent(): string {
    return this.__caption ? `${this.__caption}\n` : '';
  }

  setDetails(details: Partial<ImagePayload>): void {
    const writable = this.getWritable();
    if (details.src !== undefined) writable.__src = details.src;
    if (details.altText !== undefined) writable.__altText = details.altText;
    if (details.title !== undefined) writable.__title = details.title;
    if (details.caption !== undefined) writable.__caption = details.caption;
    if (details.width !== undefined) writable.__width = details.width;
    if (details.align !== undefined) writable.__align = details.align;
  }

  decorate(): React.ReactElement {
    return (
      <ImageComponent
        nodeKey={this.getKey()}
        src={this.__src}
        altText={this.__altText}
        title={this.__title}
        caption={this.__caption}
        width={this.__width}
        align={this.__align}
      />
    );
  }
}

export function $createImageNode(payload: ImagePayload): ImageNode {
  return $applyNodeReplacement(new ImageNode(payload, payload.key));
}

export function $isImageNode(node: LexicalNode | null | undefined): node is ImageNode {
  return node instanceof ImageNode;
}

const WIDTH_PRESETS = [25, 50, 75, 100];

function ImageComponent({
  nodeKey,
  src,
  altText,
  title,
  caption,
  width,
  align,
}: Required<Omit<ImagePayload, 'key'>> & { nodeKey: NodeKey }) {
  const [editor] = useLexicalComposerContext();
  const [isSelected, setSelected, clearSelection] = useLexicalNodeSelection(nodeKey);
  const imageRef = useRef<HTMLImageElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const [isDialogOpen, setDialogOpen] = useState(false);
  const [isUploading, setUploading] = useState(false);
  const [hasError, setHasError] = useState(false);

  const update = useCallback(
    (details: Partial<ImagePayload>) => {
      editor.update(() => {
        const node = $getNodeByKey(nodeKey);
        if ($isImageNode(node)) {
          node.setDetails(details);
        }
      });
    },
    [editor, nodeKey]
  );

  const remove = useCallback(() => {
    editor.update(() => {
      const node = $getNodeByKey(nodeKey);
      if ($isImageNode(node)) {
        node.remove();
      }
    });
  }, [editor, nodeKey]);

  const handleReplaceFile = async (file?: File) => {
    if (!file) return;
    setUploading(true);
    try {
      const url = await uploadEditorImage(file, altText);
      update({ src: url });
      setHasError(false);
    } catch {
      // toast đã báo lỗi
    } finally {
      setUploading(false);
    }
  };

  useEffect(() => {
    return mergeRegister(
      editor.registerCommand(
        CLICK_COMMAND,
        (event: MouseEvent) => {
          if (event.target === imageRef.current) {
            if (event.shiftKey) {
              setSelected(!isSelected);
            } else {
              clearSelection();
              setSelected(true);
            }
            return true;
          }
          return false;
        },
        COMMAND_PRIORITY_LOW
      ),
      editor.registerCommand(
        KEY_DELETE_COMMAND,
        () => {
          if (isSelected && $isNodeSelection($getSelection())) {
            remove();
            return true;
          }
          return false;
        },
        COMMAND_PRIORITY_LOW
      ),
      editor.registerCommand(
        KEY_BACKSPACE_COMMAND,
        () => {
          if (isSelected && $isNodeSelection($getSelection())) {
            remove();
            return true;
          }
          return false;
        },
        COMMAND_PRIORITY_LOW
      )
    );
  }, [clearSelection, editor, isSelected, remove, setSelected]);

  const editable = editor.isEditable();

  const alignStyles: Record<ImageAlign, string> = {
    left: 'mr-auto ml-0 text-left',
    center: 'mx-auto text-center',
    right: 'ml-auto mr-0 text-right',
    full: 'w-full text-center',
  };

  return (
    <span
      className={cn(
        'group relative my-4 block select-none',
        alignStyles[align]
      )}
      style={{ width: align === 'full' ? '100%' : `${width}%` }}
    >
      <span className="relative inline-block w-full">
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          ref={imageRef}
          src={src}
          alt={altText || 'Hình ảnh bài viết'}
          title={title || undefined}
          onError={() => setHasError(true)}
          className={cn(
            'block h-auto w-full rounded-xl object-cover transition-all duration-200',
            isSelected && 'ring-3 ring-sky-500 shadow-md',
            editable && 'cursor-pointer hover:opacity-95',
            hasError && 'border-2 border-dashed border-rose-300 bg-rose-50/50 p-6'
          )}
        />

        {isUploading && (
          <span className="absolute inset-0 flex items-center justify-center rounded-xl bg-slate-900/40 backdrop-blur-xs">
            <Loader2 className="h-7 w-7 animate-spin text-white" />
          </span>
        )}

        {/* Thanh công cụ nổi trên ảnh (Image Bubble Menu) */}
        {editable && isSelected && (
          <span
            className="absolute top-2 left-1/2 -translate-x-1/2 z-30 flex items-center gap-1 rounded-xl border border-slate-200 bg-white/95 px-2 py-1 shadow-lg backdrop-blur"
            onClick={(e) => e.stopPropagation()}
          >
            {/* Căn lề */}
            {(
              [
                ['left', 'Căn trái', AlignLeft],
                ['center', 'Căn giữa', AlignCenter],
                ['right', 'Căn phải', AlignRight],
                ['full', 'Toàn rộng (100%)', Maximize2],
              ] as const
            ).map(([a, label, Icon]) => {
              const active = align === a;
              return (
                <button
                  key={a}
                  type="button"
                  title={label}
                  onClick={() => update({ align: a, width: a === 'full' ? 100 : width })}
                  className={cn(
                    'rounded p-1 text-slate-600 hover:bg-slate-100 transition-colors',
                    active && 'bg-sky-100 text-sky-700 font-medium'
                  )}
                >
                  <Icon className="h-4 w-4" />
                </button>
              );
            })}

            <span className="mx-1 h-5 w-px bg-slate-200" />

            {/* Chiều rộng nhanh */}
            {WIDTH_PRESETS.map((w) => (
              <button
                key={w}
                type="button"
                title={`Chiều rộng ${w}%`}
                onClick={() => update({ width: w, align: w === 100 ? align : (align === 'full' ? 'center' : align) })}
                className={cn(
                  'rounded px-1.5 py-0.5 text-xs font-semibold hover:bg-slate-100 transition-colors',
                  width === w && align !== 'full' && 'bg-sky-100 text-sky-700'
                )}
              >
                {w}%
              </button>
            ))}

            <span className="mx-1 h-5 w-px bg-slate-200" />

            {/* Thay ảnh */}
            <button
              type="button"
              title="Thay ảnh từ máy tính"
              onClick={() => fileInputRef.current?.click()}
              className="flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
            >
              <ImageUp className="h-3.5 w-3.5 text-slate-600" /> Thay ảnh
            </button>

            {/* Chỉnh sửa ALT / Title / Caption */}
            <button
              type="button"
              title="Sửa URL, ALT chuẩn SEO, Tiêu đề và Chú thích"
              onClick={() => setDialogOpen(true)}
              className="flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium text-sky-700 hover:bg-sky-50"
            >
              <Pencil className="h-3.5 w-3.5" /> SEO Ảnh
            </button>

            {/* Xóa ảnh */}
            <button
              type="button"
              title="Xóa ảnh"
              onClick={remove}
              className="rounded p-1 text-rose-600 hover:bg-rose-50"
            >
              <Trash2 className="h-4 w-4" />
            </button>
          </span>
        )}

        {/* Chú thích ảnh (Caption) */}
        {caption ? (
          <span
            className={cn(
              'mt-2 block text-center text-[13px] italic text-slate-500',
              editable && 'cursor-text hover:text-slate-700'
            )}
            onClick={() => editable && setDialogOpen(true)}
          >
            {caption}
          </span>
        ) : (
          editable &&
          isSelected && (
            <button
              type="button"
              onClick={() => setDialogOpen(true)}
              className="mt-2 block w-full text-center text-xs text-slate-400 hover:text-sky-600"
            >
              + Thêm chú thích ảnh (Caption)
            </button>
          )
        )}

        <input
          ref={fileInputRef}
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif"
          className="hidden"
          onChange={(e) => {
            void handleReplaceFile(e.target.files?.[0]);
            e.target.value = '';
          }}
        />
      </span>

      <ImageDetailsDialog
        open={isDialogOpen}
        onOpenChange={setDialogOpen}
        title="Chỉnh sửa thuộc tính hình ảnh (Chuẩn SEO)"
        submitLabel="Cập nhật ảnh"
        initial={{ src, altText, title, caption, width, align }}
        onSubmit={(details: ImageDetails) => update(details)}
      />
    </span>
  );
}
