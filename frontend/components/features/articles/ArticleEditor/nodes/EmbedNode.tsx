'use client';

import React from 'react';
import {
  $applyNodeReplacement,
  $getNodeByKey,
  DecoratorNode,
  type DOMConversionMap,
  type DOMConversionOutput,
  type DOMExportOutput,
  type EditorConfig,
  type LexicalNode,
  type NodeKey,
  type SerializedLexicalNode,
  type Spread,
} from 'lexical';
import { Play, Trash2, ExternalLink } from 'lucide-react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import { useLexicalNodeSelection } from '@lexical/react/useLexicalNodeSelection';
import { cn } from '@/lib/utils';

export interface EmbedPayload {
  src: string;
  provider?: 'youtube' | 'vimeo' | 'iframe';
  title?: string;
  key?: NodeKey;
}

export type SerializedEmbedNode = Spread<
  { src: string; provider: string; title: string },
  SerializedLexicalNode
>;

function convertEmbedElement(domNode: Node): DOMConversionOutput | null {
  const el = domNode as HTMLElement;
  const iframe = el.querySelector('iframe') || (el.tagName === 'IFRAME' ? (el as HTMLIFrameElement) : null);
  const src = iframe?.getAttribute('src');
  if (!src) return null;

  return {
    node: $createEmbedNode({
      src,
      title: iframe?.getAttribute('title') || 'Video Embed',
    }),
  };
}

export class EmbedNode extends DecoratorNode<React.ReactElement> {
  __src: string;
  __provider: string;
  __title: string;

  static getType(): string {
    return 'article-embed';
  }

  static clone(node: EmbedNode): EmbedNode {
    return new EmbedNode(
      { src: node.__src, provider: node.__provider as any, title: node.__title },
      node.__key
    );
  }

  static importJSON(json: SerializedEmbedNode): EmbedNode {
    return $createEmbedNode({
      src: json.src,
      provider: json.provider as 'youtube' | 'vimeo' | 'iframe',
      title: json.title,
    });
  }

  static importDOM(): DOMConversionMap | null {
    return {
      iframe: () => ({ conversion: convertEmbedElement, priority: 1 }),
      figure: (node: Node) =>
        (node as HTMLElement).querySelector('iframe') ? { conversion: convertEmbedElement, priority: 2 } : null,
      div: (node: Node) =>
        (node as HTMLElement).querySelector('iframe') ? { conversion: convertEmbedElement, priority: 1 } : null,
    };
  }

  constructor(payload: EmbedPayload, key?: NodeKey) {
    super(key);
    this.__src = payload.src;
    this.__provider = payload.provider || (payload.src.includes('youtube') ? 'youtube' : payload.src.includes('vimeo') ? 'vimeo' : 'iframe');
    this.__title = payload.title || 'Video Embed';
  }

  exportJSON(): SerializedEmbedNode {
    return {
      ...super.exportJSON(),
      type: 'article-embed',
      version: 1,
      src: this.__src,
      provider: this.__provider,
      title: this.__title,
    };
  }

  exportDOM(): DOMExportOutput {
    const figure = document.createElement('figure');
    figure.className = `wp-block-embed is-type-video is-provider-${this.__provider}`;
    figure.style.cssText = 'margin: 24px auto; width: 100%; max-width: 800px;';

    const wrapper = document.createElement('div');
    wrapper.className = 'wp-block-embed__wrapper';
    wrapper.style.cssText =
      'position: relative; padding-bottom: 56.25%; height: 0; overflow: hidden; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.06);';

    const iframe = document.createElement('iframe');
    iframe.setAttribute('src', this.__src);
    iframe.setAttribute('title', this.__title);
    iframe.setAttribute('allowfullscreen', 'true');
    iframe.setAttribute('loading', 'lazy');
    iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
    iframe.style.cssText = 'position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;';

    wrapper.appendChild(iframe);
    figure.appendChild(wrapper);

    return { element: figure };
  }

  createDOM(config: EditorConfig): HTMLElement {
    const span = document.createElement('span');
    span.className = 'block my-6 w-full';
    return span;
  }

  updateDOM(): false {
    return false;
  }

  getTextContent(): string {
    return `[Video: ${this.__src}]\n`;
  }

  decorate(): React.ReactElement {
    return <EmbedComponent nodeKey={this.getKey()} src={this.__src} title={this.__title} />;
  }
}

export function $createEmbedNode(payload: EmbedPayload): EmbedNode {
  return $applyNodeReplacement(new EmbedNode(payload, payload.key));
}

export function $isEmbedNode(node: LexicalNode | null | undefined): node is EmbedNode {
  return node instanceof EmbedNode;
}

function EmbedComponent({ nodeKey, src, title }: { nodeKey: NodeKey; src: string; title: string }) {
  const [editor] = useLexicalComposerContext();
  const [isSelected, setSelected] = useLexicalNodeSelection(nodeKey);

  const handleDelete = () => {
    editor.update(() => {
      const node = $getNodeByKey(nodeKey);
      node?.remove();
    });
  };

  return (
    <div
      onClick={() => setSelected(true)}
      className={cn(
        'group relative my-6 rounded-2xl overflow-hidden border transition-all duration-200',
        isSelected ? 'ring-2 ring-blue-500 border-blue-500 shadow-md' : 'border-slate-200 hover:border-slate-300 shadow-xs'
      )}
    >
      {/* Top Floating Control Bar */}
      <div className="absolute top-2 right-2 z-10 opacity-0 group-hover:opacity-100 transition-opacity bg-slate-900/80 backdrop-blur-md rounded-xl p-1 flex items-center gap-1 text-white">
        <a
          href={src}
          target="_blank"
          rel="noopener noreferrer"
          className="p-1.5 rounded-lg hover:bg-white/20 text-xs flex items-center gap-1"
          title="Mở link gốc"
        >
          <ExternalLink className="w-3.5 h-3.5" />
        </a>
        <button
          type="button"
          onClick={handleDelete}
          className="p-1.5 rounded-lg hover:bg-rose-500/80 text-rose-300 hover:text-white text-xs"
          title="Xóa Video"
        >
          <Trash2 className="w-3.5 h-3.5" />
        </button>
      </div>

      <div className="relative w-full pb-[56.25%] h-0 bg-slate-900">
        <iframe
          src={src}
          title={title}
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
          allowFullScreen
          className="absolute top-0 left-0 w-full h-full border-0 pointer-events-auto"
        />
      </div>

      <div className="p-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
        <div className="flex items-center gap-2 truncate">
          <Play className="w-3.5 h-3.5 text-blue-500 shrink-0" />
          <span className="font-medium text-slate-700 truncate">{title}</span>
        </div>
        <span className="text-[11px] font-mono text-slate-400 shrink-0">Responsive 16:9</span>
      </div>
    </div>
  );
}
