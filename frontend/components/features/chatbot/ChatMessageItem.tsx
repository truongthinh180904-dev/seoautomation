'use client';

import React, { useEffect, useState, useRef } from 'react';
import {
  Bot,
  User,
  Copy,
  Check,
  Sparkles,
  FileText,
  CheckCircle2,
  Clock,
  Wrench,
  ChevronDown,
  ChevronUp,
  Maximize2,
  AlertCircle,
  ExternalLink,
  TrendingUp,
  BarChart3,
  Search,
  Lightbulb,
  RefreshCw,
  Send,
  Loader2,
} from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { toast } from 'sonner';
import apiClient from '@/lib/api/client';
import { SchedulePublishModal } from './SchedulePublishModal';
import { ChatLiveProgressCard } from './ChatLiveProgressCard';

export interface ToolCallInfo {
  id: string;
  tool: string;
  parameters?: Record<string, unknown>;
  status: 'pending' | 'running' | 'completed' | 'failed';
  result?: Record<string, unknown>;
}

export interface UploadedImageInfo {
  id: string;
  previewUrl: string;
  name: string;
  size?: number;
  mimeType?: string;
}

export interface ChatMessage {
  id: string;
  uuid: string;
  role: 'user' | 'assistant' | 'system' | 'tool';
  content: string;
  createdAt: string;
  images?: UploadedImageInfo[];
  toolCalls?: ToolCallInfo[];
  metadata?: {
    actionType?: 'confirmation_needed' | 'task_progress' | 'article_preview' | 'article_queued' | 'article_error' | 'bulk_plan_confirmed' | 'bulk_plan_draft' | string;
    liveProgressType?: 'single_article' | 'bulk_batch';
    batchId?: number;
    batchUuid?: string;
    articleUrl?: string;
    taskId?: string;
    taskProgress?: number;
    taskStep?: string;
    articleId?: number;
    articleTitle?: string;
    seoScore?: number;
    wordCount?: number;
    inlineImageCount?: number;
    lengthTier?: string;
    creditCost?: number;
    targetWebsite?: string;
    skillName?: string;
    skillId?: number | string;
    articleCreatedAt?: string;
    status?: string;
    scheduledAt?: string;
    gscData?: {
      clicks?: number;
      impressions?: number;
      ctr?: number;
      position?: number;
      dateRange?: string;
    };
    rankData?: {
      keyword?: string;
      position?: number | null;
      changeLabel?: string;
      bestPosition?: number | null;
    };
    insightData?: {
      title?: string;
      severity?: 'info' | 'warning' | 'critical';
      opportunityScore?: number;
      suggestedAction?: string;
    };
    diffData?: {
      scoreBefore?: number;
      scoreAfter?: number;
      scoreDelta?: number;
      wordCountDelta?: number;
    };
  };
}

interface ChatMessageItemProps {
  message: ChatMessage;
  userName?: string;
  onApproveAction?: (actionId?: string) => void;
  onRejectAction?: (actionId?: string) => void;
}

// Helper to render inline markdown styles (**bold**, *italic*, `code`, [link](url), ![img](url))
function renderInlineMarkdown(
  text: string,
  onImageClick?: (url: string) => void
): React.ReactNode {
  // Regex to split by markdown tokens
  const parts = text.split(
    /(!\[.*?\]\(.*?\)|\*\*.*?\*\*|\*.*?\*|`.*?`|\[.*?\]\(.*?\))/g
  );

  return parts.map((part, index) => {
    if (!part) return null;

    const imgMatch = part.match(/^!\[(.*?)\]\((.*?)\)$/);
    if (imgMatch) {
      const alt = imgMatch[1] || 'Hình ảnh';
      const src = imgMatch[2];
      return (
        <span
          key={index}
          className="inline-block my-1.5 cursor-pointer overflow-hidden rounded-lg border border-sky-200 shadow-2xs hover:opacity-95 transition-opacity"
          onClick={() => onImageClick?.(src)}
        >
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={src}
            alt={alt}
            className="max-h-64 rounded-lg object-cover"
            loading="lazy"
            onError={(e) => {
              (e.currentTarget as HTMLImageElement).src =
                'https://images.unsplash.com/photo-1629909613654-28e377c37b09?auto=format&fit=crop&w=1200&q=80';
            }}
          />
        </span>
      );
    }

    if (part.startsWith('**') && part.endsWith('**') && part.length >= 4) {
      return (
        <strong key={index} className="font-semibold text-foreground">
          {part.slice(2, -2)}
        </strong>
      );
    }

    if (part.startsWith('*') && part.endsWith('*') && part.length >= 2) {
      return (
        <em key={index} className="italic">
          {part.slice(1, -1)}
        </em>
      );
    }

    if (part.startsWith('`') && part.endsWith('`') && part.length >= 2) {
      return (
        <code
          key={index}
          className="rounded bg-muted px-1.5 py-0.5 font-mono text-[12px] text-primary"
        >
          {part.slice(1, -1)}
        </code>
      );
    }

    const linkMatch = part.match(/^\[(.*?)\]\((.*?)\)$/);
    if (linkMatch) {
      return (
        <a
          key={index}
          href={linkMatch[2]}
          target="_blank"
          rel="noopener noreferrer"
          className="font-medium text-primary underline underline-offset-2 hover:text-primary/80"
        >
          {linkMatch[1]}
        </a>
      );
    }

    return <span key={index}>{part}</span>;
  });
}

function CodeBlock({ code, language }: { code: string; language: string }) {
  const [copied, setCopied] = useState(false);

  const handleCopy = () => {
    navigator.clipboard.writeText(code);
    setCopied(true);
    toast.success('Đã sao chép đoạn mã vào clipboard');
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <div className="relative my-3 overflow-hidden rounded-lg border border-slate-800 bg-slate-950 text-slate-100 shadow-md">
      <div className="flex items-center justify-between border-b border-slate-800 bg-slate-900/90 px-3 py-1.5 text-xs text-slate-400">
        <span className="font-mono uppercase font-semibold text-[11px] tracking-wider text-slate-300">
          {language || 'code'}
        </span>
        <Button
          type="button"
          variant="ghost"
          size="icon-xs"
          onClick={handleCopy}
          className="size-6 text-slate-400 hover:bg-slate-800 hover:text-slate-100"
          title="Sao chép mã"
        >
          {copied ? <Check className="h-3 w-3 text-emerald-400" /> : <Copy className="h-3 w-3" />}
          <span className="sr-only">Copy</span>
        </Button>
      </div>
      <div className="overflow-x-auto p-3 text-xs font-mono leading-relaxed">
        <pre>{code}</pre>
      </div>
    </div>
  );
}

function MarkdownTable({ lines }: { lines: string[] }) {
  if (lines.length < 2) return null;

  const headerLine = lines[0];
  const parseRow = (line: string) =>
    line
      .trim()
      .replace(/^\|/, '')
      .replace(/\|$/, '')
      .split('|')
      .map((c) => c.trim());

  const headers = parseRow(headerLine);
  // Row 1 is divider (|---|---|)
  const dataRows = lines.slice(2).map(parseRow);

  return (
    <div className="my-3 overflow-x-auto rounded-lg border border-border shadow-2xs">
      <table className="w-full text-left text-xs border-collapse">
        <thead className="bg-muted/70 text-foreground font-semibold border-b border-border">
          <tr>
            {headers.map((header, idx) => (
              <th key={idx} className="p-2.5 whitespace-nowrap font-medium text-foreground">
                {renderInlineMarkdown(header)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {dataRows.map((row, rowIdx) => (
            <tr key={rowIdx} className="hover:bg-muted/30 transition-colors">
              {row.map((cell, cellIdx) => (
                <td key={cellIdx} className="p-2.5 text-muted-foreground whitespace-normal">
                  {renderInlineMarkdown(cell)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

const ALLOWED_HTML_TAGS = new Set([
  'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'P', 'BR', 'HR', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'MARK', 'SPAN',
  'UL', 'OL', 'LI', 'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'TH', 'TD', 'CAPTION',
  'BLOCKQUOTE', 'FIGURE', 'FIGCAPTION', 'IMG', 'A', 'DIV', 'SECTION', 'CODE', 'PRE', 'SUP', 'SUB',
]);
const ALLOWED_HTML_ATTRS = new Set(['src', 'alt', 'href', 'title', 'colspan', 'rowspan', 'target', 'rel', 'loading', 'width', 'height']);

/** Lọc HTML an toàn bằng DOMParser: chỉ giữ thẻ/thuộc tính nội dung, loại script, style, event handler, javascript: URL. */
function sanitizeArticleHtml(html: string): string {
  if (typeof window === 'undefined') return '';
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');
  const root = doc.body.firstElementChild;
  if (!root) return '';

  const walk = (el: Element) => {
    Array.from(el.children).forEach((child) => {
      if (!ALLOWED_HTML_TAGS.has(child.tagName)) {
        if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'INPUT', 'BUTTON'].includes(child.tagName)) {
          child.remove();
        } else {
          // Giữ nội dung chữ bên trong, bỏ thẻ lạ
          child.replaceWith(...Array.from(child.childNodes));
        }
        return;
      }
      Array.from(child.attributes).forEach((attr) => {
        const name = attr.name.toLowerCase();
        const value = attr.value.trim().toLowerCase();
        if (!ALLOWED_HTML_ATTRS.has(name) || ((name === 'src' || name === 'href') && value.startsWith('javascript:'))) {
          child.removeAttribute(attr.name);
        }
      });
      if (child.tagName === 'A') {
        child.setAttribute('target', '_blank');
        child.setAttribute('rel', 'noopener noreferrer');
      }
      walk(child);
    });
  };
  walk(root);
  return root.innerHTML;
}

const ARTICLE_HTML_CLASSES =
  'my-2 max-w-none text-xs md:text-sm leading-relaxed text-foreground [&_h1]:text-lg [&_h1]:font-extrabold [&_h1]:mt-4 [&_h1]:mb-2 [&_h2]:text-base [&_h2]:font-bold [&_h2]:mt-5 [&_h2]:mb-2 [&_h2]:border-b [&_h2]:pb-1 [&_h3]:text-sm [&_h3]:font-bold [&_h3]:mt-3 [&_h3]:mb-1 [&_p]:my-2 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:my-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_ol]:my-2 [&_li]:my-1 [&_strong]:font-semibold [&_a]:text-primary [&_a]:underline [&_blockquote]:border-l-4 [&_blockquote]:border-primary/50 [&_blockquote]:pl-3 [&_blockquote]:italic [&_table]:w-full [&_table]:my-3 [&_table]:border-collapse [&_table]:text-xs [&_th]:border [&_th]:border-border [&_th]:bg-muted/70 [&_th]:p-2 [&_th]:text-left [&_th]:font-semibold [&_td]:border [&_td]:border-border [&_td]:p-2 [&_td]:align-top [&_figure]:my-4 [&_figure]:text-center [&_figcaption]:mt-1.5 [&_figcaption]:text-xs [&_figcaption]:italic [&_figcaption]:text-muted-foreground [&_img]:mx-auto [&_img]:w-full [&_img]:max-h-[460px] [&_img]:rounded-xl [&_img]:object-cover [&_img]:shadow-xs [&_img]:cursor-zoom-in';

function ArticleHtmlBlock({ html, onImageClick }: { html: string; onImageClick?: (url: string) => void }) {
  const [safeHtml, setSafeHtml] = useState('');
  const containerRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    setSafeHtml(sanitizeArticleHtml(html));
  }, [html]);

  useEffect(() => {
    if (!containerRef.current) return;
    const imgs = containerRef.current.querySelectorAll('img');
    imgs.forEach((img) => {
      img.onerror = () => {
        img.src = 'https://images.unsplash.com/photo-1588776814546-1ffcf47267a5?auto=format&fit=crop&w=1200&q=80';
      };
    });
  }, [safeHtml]);

  return (
    <div className="overflow-x-auto">
      <div
        ref={containerRef}
        className={ARTICLE_HTML_CLASSES}
        onClick={(e) => {
          const target = e.target as HTMLElement;
          if (target.tagName === 'IMG') onImageClick?.((target as HTMLImageElement).src);
        }}
        dangerouslySetInnerHTML={{ __html: safeHtml }}
      />
    </div>
  );
}

const HTML_BLOCK_TAGS = ['table', 'thead', 'tbody', 'tr', 'ul', 'ol', 'figure', 'div', 'blockquote', 'section', 'p'];

/** Độ sâu thẻ khối còn mở trong một đoạn HTML (để biết khối HTML đã kết thúc chưa). */
function htmlOpenDepth(text: string): number {
  let depth = 0;
  for (const tag of HTML_BLOCK_TAGS) {
    depth += (text.match(new RegExp(`<${tag}(?:\\s[^>]*)?>`, 'gi')) || []).length;
    depth -= (text.match(new RegExp(`</${tag}>`, 'gi')) || []).length;
  }
  return depth;
}

function RichContentRenderer({
  content,
  onImageClick,
}: {
  content: string;
  onImageClick?: (url: string) => void;
}) {
  const lines = content.split('\n');
  const elements: React.ReactNode[] = [];

  let inCodeBlock = false;
  let codeBuffer: string[] = [];
  let codeLanguage = '';

  let inTable = false;
  let tableBuffer: string[] = [];

  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];

    // Gom trọn một khối HTML nhiều dòng (bài viết SEO, bảng giá, figure ảnh) để render một lần, không lộ thẻ
    if (!inCodeBlock && /^\s*<\/?[a-z][a-z0-9]*(?:\s[^>]*)?\/?>/i.test(line)) {
      const htmlLines: string[] = [line];
      let depth = htmlOpenDepth(line);
      while (i + 1 < lines.length) {
        const next = lines[i + 1];
        const nextIsHtml = /^\s*<\/?[a-z][a-z0-9]*(?:\s[^>]*)?\/?>/i.test(next);
        if (depth <= 0 && !nextIsHtml && next.trim() !== '') break;
        if (depth <= 0 && next.trim() === '') {
          // Dòng trống: chỉ tiếp tục nếu dòng kế tiếp vẫn là HTML
          const after = lines[i + 2];
          if (after === undefined || !/^\s*<\/?[a-z]/i.test(after)) break;
        }
        i++;
        htmlLines.push(next);
        depth += htmlOpenDepth(next);
      }
      elements.push(<ArticleHtmlBlock key={`htmlblock-${i}`} html={htmlLines.join('\n')} onImageClick={onImageClick} />);
      continue;
    }

    // Check for fenced code block toggle
    if (line.trim().startsWith('```')) {
      if (inCodeBlock) {
        // End code block
        elements.push(
          <CodeBlock
            key={`code-${i}`}
            code={codeBuffer.join('\n')}
            language={codeLanguage}
          />
        );
        inCodeBlock = false;
        codeBuffer = [];
        codeLanguage = '';
      } else {
        // Start code block
        inCodeBlock = true;
        codeLanguage = line.trim().slice(3).trim();
        codeBuffer = [];
      }
      continue;
    }

    if (inCodeBlock) {
      codeBuffer.push(line);
      continue;
    }

    // Check for markdown table line
    const isTableLine = line.trim().startsWith('|') && line.trim().endsWith('|');
    if (isTableLine) {
      inTable = true;
      tableBuffer.push(line);
      continue;
    } else if (inTable) {
      // End table block
      elements.push(<MarkdownTable key={`table-${i}`} lines={tableBuffer} />);
      inTable = false;
      tableBuffer = [];
    }

    // Empty lines
    if (line.trim() === '') {
      elements.push(<div key={`blank-${i}`} className="h-2" />);
      continue;
    }

    // Horizontal Rule
    if (line.trim() === '---' || line.trim() === '***') {
      elements.push(<hr key={`hr-${i}`} className="my-3 border-border/80" />);
      continue;
    }

    // Markdown Image on its own line: ![alt](url)
    const imgMatch = line.trim().match(/^!\[(.*?)\]\((.*?)\)$/);
    if (imgMatch) {
      const alt = imgMatch[1] || 'Hình ảnh minh họa bài viết';
      const src = imgMatch[2];
      elements.push(
        <div
          key={`img-block-${i}`}
          className="my-3 overflow-hidden rounded-[12px] border border-[#E8EDF3] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.03)]"
        >
          <div
            className="group/article-img relative cursor-pointer overflow-hidden"
            onClick={() => onImageClick?.(src)}
            title="Bấm để phóng to xem hình ảnh sắc nét"
          >
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={src}
              alt={alt}
              className="w-full max-h-[420px] object-cover transition-transform duration-300 group-hover/article-img:scale-[1.02]"
              loading="lazy"
              onError={(e) => {
                (e.currentTarget as HTMLImageElement).src =
                  'https://images.unsplash.com/photo-1629909613654-28e377c37b09?auto=format&fit=crop&w=1200&q=80';
              }}
            />
            <div className="absolute inset-0 bg-slate-900/30 opacity-0 group-hover/article-img:opacity-100 transition-opacity flex items-center justify-center">
              <span className="bg-slate-900/80 text-white text-xs font-semibold px-3.5 py-1.5 rounded-full flex items-center gap-1.5 backdrop-blur-xs shadow-md">
                <Maximize2 className="w-3.5 h-3.5" /> Phóng to xem ảnh gốc
              </span>
            </div>
          </div>
          {alt && (
            <div className="px-3 py-2 text-center text-xs text-muted-foreground bg-muted/20 border-t border-border/40 font-medium">
              📷 {alt}
            </div>
          )}
        </div>
      );
      continue;
    }

    // Headers
    if (line.startsWith('#### ')) {
      elements.push(
        <h4 key={`h4-${i}`} className="mt-3 mb-1 text-xs font-bold tracking-tight text-foreground">
          {renderInlineMarkdown(line.slice(5), onImageClick)}
        </h4>
      );
      continue;
    }
    if (line.startsWith('### ')) {
      elements.push(
        <h3 key={`h3-${i}`} className="mt-3.5 mb-1.5 text-sm font-bold tracking-tight text-foreground">
          {renderInlineMarkdown(line.slice(4), onImageClick)}
        </h3>
      );
      continue;
    }
    if (line.startsWith('## ')) {
      elements.push(
        <h2 key={`h2-${i}`} className="mt-4 mb-2 text-base font-bold tracking-tight text-foreground border-b pb-1">
          {renderInlineMarkdown(line.slice(3), onImageClick)}
        </h2>
      );
      continue;
    }
    if (line.startsWith('# ')) {
      elements.push(
        <h1 key={`h1-${i}`} className="mt-4 mb-2 text-lg font-extrabold tracking-tight text-foreground border-b pb-1">
          {renderInlineMarkdown(line.slice(2), onImageClick)}
        </h1>
      );
      continue;
    }

    // Blockquotes
    if (line.startsWith('> ')) {
      elements.push(
        <blockquote
          key={`quote-${i}`}
          className="my-2 border-l-3 border-primary/60 bg-muted/30 py-1.5 pl-3 pr-2 text-xs italic text-muted-foreground rounded-r"
        >
          {renderInlineMarkdown(line.slice(2), onImageClick)}
        </blockquote>
      );
      continue;
    }

    // Unordered lists
    if (line.trim().startsWith('- ') || line.trim().startsWith('* ')) {
      const bulletText = line.trim().slice(2);
      elements.push(
        <div key={`li-${i}`} className="flex items-start gap-2 my-1 text-xs leading-relaxed text-foreground">
          <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-primary/70" />
          <div className="flex-1">{renderInlineMarkdown(bulletText, onImageClick)}</div>
        </div>
      );
      continue;
    }

    // Numbered lists
    const numMatch = line.trim().match(/^(\d+)\.\s+(.*)$/);
    if (numMatch) {
      elements.push(
        <div key={`numli-${i}`} className="flex items-start gap-2 my-1 text-xs leading-relaxed text-foreground">
          <span className="font-semibold text-primary shrink-0 min-w-[16px] text-right">
            {numMatch[1]}.
          </span>
          <div className="flex-1">{renderInlineMarkdown(numMatch[2], onImageClick)}</div>
        </div>
      );
      continue;
    }

    // Dòng chứa HTML nội tuyến (không bắt đầu bằng thẻ) -> vẫn render an toàn, không lộ thẻ
    if (/<\/?(?:h[1-6]|p|table|thead|tbody|tr|th|td|ul|ol|li|div|blockquote|section|strong|b|em|i|figure|figcaption|img|br)[\s>/]/i.test(line)) {
      elements.push(<ArticleHtmlBlock key={`html-${i}`} html={line} onImageClick={onImageClick} />);
      continue;
    }

    // Default paragraph
    elements.push(
      <p key={`p-${i}`} className="my-1 text-xs md:text-sm leading-relaxed text-foreground">
        {renderInlineMarkdown(line, onImageClick)}
      </p>
    );
  }

  // Close open table if exists at the end
  if (inTable && tableBuffer.length > 0) {
    elements.push(<MarkdownTable key="table-end" lines={tableBuffer} />);
  }

  // Close open code block if exists at the end
  if (inCodeBlock && codeBuffer.length > 0) {
    elements.push(
      <CodeBlock
        key="code-end"
        code={codeBuffer.join('\n')}
        language={codeLanguage}
      />
    );
  }

  return <div className="space-y-1">{elements}</div>;
}

export function ChatMessageItem({
  message,
  userName = 'Bạn',
  onApproveAction,
  onRejectAction,
}: ChatMessageItemProps) {
  const [copied, setCopied] = useState(false);
  const [showToolCalls, setShowToolCalls] = useState(false);
  const [previewImage, setPreviewImage] = useState<string | null>(null);

  const [isPublishing, setIsPublishing] = useState(false);
  const [currentArticleStatus, setCurrentArticleStatus] = useState<string>(
    message.metadata?.status || 'draft'
  );
  const [scheduledTime, setScheduledTime] = useState<string | null>(
    message.metadata?.scheduledAt
      ? (() => {
          try {
            const d = new Date(message.metadata.scheduledAt);
            return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')} • ${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`;
          } catch {
            return message.metadata.scheduledAt;
          }
        })()
      : null
  );
  const [isScheduleModalOpen, setIsScheduleModalOpen] = useState(false);

  const handleApprovePublish = async () => {
    if (!message.metadata?.articleId) return;
    setIsPublishing(true);
    try {
      await apiClient.post(`/articles/${message.metadata.articleId}/approve-publish`);
      setCurrentArticleStatus('published');
      toast.success(`🚀 Bài viết #${message.metadata.articleId} đã được xuất bản thành công lên WordPress!`);
    } catch (err: any) {
      const msg = err?.response?.data?.message || err?.message || 'Không thể xuất bản bài viết lên WordPress.';
      toast.error(msg);
    } finally {
      setIsPublishing(false);
    }
  };

  const formattedArticleCreated = (() => {
    const raw = message.metadata?.articleCreatedAt || message.createdAt;
    if (!raw) return '';
    try {
      const d = new Date(raw);
      if (isNaN(d.getTime())) return raw;
      const hours = String(d.getHours()).padStart(2, '0');
      const mins = String(d.getMinutes()).padStart(2, '0');
      const day = String(d.getDate()).padStart(2, '0');
      const month = String(d.getMonth() + 1).padStart(2, '0');
      const year = d.getFullYear();
      return `${hours}:${mins} • ${day}/${month}/${year}`;
    } catch {
      return raw;
    }
  })();

  const isUser = message.role === 'user';
  const isAssistant = message.role === 'assistant';
  const isTool = message.role === 'tool';
  const isArticleMessage = Boolean(
    message.metadata?.articleTitle || message.metadata?.actionType === 'article_preview'
  );

  const handleCopyMessage = () => {
    navigator.clipboard.writeText(message.content);
    setCopied(true);
    toast.success('Đã sao chép toàn bộ nội dung tin nhắn');
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <div
      className={cn(
        'group relative flex w-full gap-3 py-3 transition-colors',
        isUser ? 'flex-row-reverse' : 'flex-row'
      )}
    >
      {/* Avatar */}
      <div className="shrink-0 pt-0.5">
        {isUser ? (
          <Avatar className="h-8 w-8 border border-primary/20 bg-primary text-primary-foreground shadow-2xs">
            <AvatarFallback className="bg-primary text-primary-foreground text-xs font-semibold">
              <User className="h-4 w-4" />
            </AvatarFallback>
          </Avatar>
        ) : isAssistant ? (
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-sky-200 bg-white shadow-2xs overflow-hidden">
            <img src="/logo.png" alt="Aura Logo" className="h-full w-full object-contain p-0.5" />
          </div>
        ) : (
          <Avatar className="h-8 w-8 border bg-muted text-muted-foreground">
            <AvatarFallback className="text-xs">
              <Wrench className="h-4 w-4" />
            </AvatarFallback>
          </Avatar>
        )}
      </div>

      {/* Message Bubble Body */}
      <div
        className={cn(
          'flex flex-col space-y-1.5 max-w-[85%] md:max-w-[80%]',
          isUser ? 'items-end' : 'items-start'
        )}
      >
        {/* Author & Timestamp Bar */}
        <div className="flex items-center gap-2 text-[11px] text-[#667085] px-1">
          <span className="font-semibold text-[#172B4D]">
            {isUser ? userName : isAssistant ? 'Aura' : 'System Tool'}
          </span>
          <span>•</span>
          <span>{message.createdAt}</span>
          {isAssistant && isArticleMessage && (
            <Badge variant="outline" className="text-[10px] py-0 px-1.5 h-4 border-[#2583E9]/25 text-[#2583E9] bg-[#EAF3FF]">
              Bài viết SEO
            </Badge>
          )}
        </div>

        {/* Message Container: chỉ đóng khung hộp khi là bài viết SEO; tin nhắn trợ lý thông thường hiển thị gọn thoáng không khung */}
        <div
          className={cn(
            'relative text-sm transition-all',
            isUser
              ? 'rounded-[14px] px-4 py-3 bg-[#2583E9] text-white rounded-tr-[4px] selection:bg-white/20'
              : isArticleMessage
                ? 'rounded-[14px] px-4 py-3 bg-white border border-[#E8EDF3] text-[#172B4D] rounded-tl-[4px] shadow-[0_1px_2px_rgba(16,24,40,0.03)]'
                : 'px-1 py-0.5 text-[#172B4D]'
          )}
        >
          {/* Attached Images Grid */}
          {message.images && message.images.length > 0 && (
            <div className="mb-3 flex flex-wrap gap-2">
              {message.images.map((img) => (
                <div
                  key={img.id}
                  className="group/img relative overflow-hidden rounded-lg border border-border/70 bg-black/5 cursor-pointer"
                  onClick={() => setPreviewImage(img.previewUrl)}
                >
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img
                    src={img.previewUrl}
                    alt={img.name}
                    className="h-28 w-28 md:h-36 md:md:w-36 object-cover transition-transform duration-200 group-hover/img:scale-105"
                  />
                  <div className="absolute inset-0 flex items-center justify-center bg-black/40 opacity-0 transition-opacity group-hover/img:opacity-100">
                    <Maximize2 className="h-5 w-5 text-white" />
                  </div>
                </div>
              ))}
            </div>
          )}

          {/* Main Text Content */}
          {isUser ? (
            <p className="whitespace-pre-wrap leading-relaxed text-xs md:text-sm">
              {message.content}
            </p>
          ) : (
            <RichContentRenderer
              content={message.content}
              onImageClick={(url) => setPreviewImage(url)}
            />
          )}

          {/* Tool Calls Summary (Collapsible) */}
          {message.toolCalls && message.toolCalls.length > 0 && (
            <div className="mt-3 border-t border-border/80 pt-2 text-xs">
              <button
                type="button"
                onClick={() => setShowToolCalls(!showToolCalls)}
                className="flex items-center gap-1.5 text-muted-foreground hover:text-foreground font-medium"
              >
                <Wrench className="h-3.5 w-3.5 text-[#2583E9]" />
                <span>
                  {message.toolCalls.length} công cụ SEO đã thực thi
                </span>
                {showToolCalls ? (
                  <ChevronUp className="h-3 w-3" />
                ) : (
                  <ChevronDown className="h-3 w-3" />
                )}
              </button>

              {showToolCalls && (
                <div className="mt-2 space-y-1.5 rounded-lg bg-muted/50 p-2.5">
                  {message.toolCalls.map((tc) => (
                    <div
                      key={tc.id}
                      className="flex items-center justify-between text-[11px]"
                    >
                      <span className="font-mono font-medium text-foreground">
                        {tc.tool}
                      </span>
                      <Badge
                        variant={tc.status === 'completed' ? 'default' : 'secondary'}
                        className="text-[10px] h-4 py-0"
                      >
                        {tc.status === 'completed' ? 'Hoàn thành' : tc.status}
                      </Badge>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}

          {/* Rich Metadata Card: Article Preview (chỉ hiện khi bài đã ở chế độ preview, KHÔNG hiện khi đang queued) */}
          {message.metadata?.articleTitle && message.metadata?.actionType !== 'article_queued' && (
            <div className="mt-3 rounded-[14px] border border-[#E8EDF3] bg-[#F8FAFC] p-4 text-[#172B4D]">
              <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                <div className="space-y-1.5 flex-1">
                  <div className="flex items-center gap-1.5 text-xs font-semibold text-[#2583E9]">
                    <FileText className="h-4 w-4 text-[#2583E9]" />
                    <span>Bài viết SEO đã khởi tạo thành công</span>
                  </div>
                  <h4 className="text-sm font-semibold text-[#172B4D] leading-snug">
                    {message.metadata.articleTitle}
                  </h4>

                  {/* Thời gian tạo & Skill áp dụng */}
                  <div className="flex flex-wrap items-center gap-2 pt-0.5">
                    <span className="inline-flex items-center gap-1 text-[11px] font-medium text-[#667085]">
                      <Clock className="h-3 w-3 text-[#98A2B3]" />
                      <span>Thời gian tạo: <strong className="text-[#172B4D] font-semibold">{formattedArticleCreated}</strong></span>
                    </span>
                    {message.metadata.skillName && (
                      <Badge variant="outline" className="bg-[#EAF3FF] text-[#2583E9] border-[#2583E9]/20 text-[11px] font-medium gap-1 py-0">
                        Skill: {message.metadata.skillName}
                      </Badge>
                    )}
                  </div>
                </div>

                <div className="flex flex-wrap gap-1.5 shrink-0 self-start">
                  {message.metadata.seoScore !== undefined && (
                    <Badge variant="outline" className="bg-[#ECFDF5] text-[#16A36A] border-[#16A36A]/20 text-xs font-semibold">
                      SEO {message.metadata.seoScore}/100
                    </Badge>
                  )}
                  {message.metadata.wordCount !== undefined && (
                    <Badge variant="outline" className="bg-[#EAF3FF] text-[#2583E9] border-[#2583E9]/20 text-xs font-semibold">
                      {message.metadata.wordCount} từ
                    </Badge>
                  )}
                  {message.metadata.inlineImageCount !== undefined && (
                    <Badge variant="outline" className="bg-white text-[#667085] border-[#E8EDF3] text-xs font-medium">
                      1 + {message.metadata.inlineImageCount} ảnh
                    </Badge>
                  )}
                </div>
              </div>

              {/* Action Buttons Row */}
              <div className="mt-3.5 flex flex-wrap items-center gap-2 border-t border-[#E8EDF3] pt-3">
                {message.metadata.articleId ? (
                  <>
                    {/* Nút 1: Đăng ngay lên WordPress */}
                    <Button
                      type="button"
                      size="sm"
                      disabled={isPublishing || currentArticleStatus === 'published'}
                      onClick={handleApprovePublish}
                      className={cn(
                        'h-8 gap-1.5 rounded-[9px] text-xs font-medium transition-all cursor-pointer',
                        currentArticleStatus === 'published'
                          ? 'bg-[#16A36A] text-white cursor-default opacity-90'
                          : 'bg-[#16A36A] hover:bg-[#138A59] text-white'
                      )}
                    >
                      {isPublishing ? (
                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                      ) : currentArticleStatus === 'published' ? (
                        <CheckCircle2 className="h-3.5 w-3.5" />
                      ) : (
                        <Send className="h-3.5 w-3.5" />
                      )}
                      <span>
                        {currentArticleStatus === 'published'
                          ? 'Đã đăng WordPress'
                          : 'Đăng ngay lên WordPress'}
                      </span>
                    </Button>

                    {/* Nút 2: Hẹn giờ đăng (Chọn giờ) */}
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      disabled={currentArticleStatus === 'published'}
                      onClick={() => setIsScheduleModalOpen(true)}
                      className={cn(
                        'h-8 gap-1.5 rounded-[9px] text-xs font-medium transition-colors cursor-pointer',
                        scheduledTime
                          ? 'border-[#2583E9]/35 bg-[#EAF3FF] text-[#2583E9] font-semibold'
                          : 'border-[#E8EDF3] bg-white text-[#172B4D] hover:bg-[#F8FAFC] hover:border-[#2583E9]/40'
                      )}
                    >
                      <Clock className="h-3.5 w-3.5 text-[#2583E9]" />
                      <span>
                        {scheduledTime
                          ? `Đã lên lịch: ${scheduledTime}`
                          : 'Hẹn giờ đăng (Chọn giờ)'}
                      </span>
                    </Button>

                    <a
                      href={`/articles/${message.metadata.articleId}/edit`}
                      className="inline-flex items-center gap-1.5 rounded-[9px] bg-[#2583E9] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#1474D4] transition-colors"
                    >
                      <ExternalLink className="h-3.5 w-3.5" />
                      <span>Mở trong Content Studio (#{message.metadata.articleId})</span>
                    </a>

                    <a
                      href={`/articles/${message.metadata.articleId}`}
                      className="inline-flex items-center gap-1.5 rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1.5 text-xs font-medium text-[#172B4D] hover:bg-[#F8FAFC] transition-colors"
                    >
                      <FileText className="h-3.5 w-3.5 text-[#667085]" />
                      <span>Xem Chi Tiết Bài</span>
                    </a>
                  </>
                ) : null}

                <a
                  href="/articles"
                  className="inline-flex items-center gap-1.5 rounded-[9px] border border-[#E8EDF3] bg-white px-3 py-1.5 text-xs font-medium text-[#667085] hover:text-[#172B4D] hover:bg-[#F8FAFC] transition-colors ml-auto"
                >
                  <FileText className="h-3.5 w-3.5" />
                  <span>Kho Bài Viết</span>
                </a>
              </div>

              {/* Schedule Publish Modal */}
              {message.metadata.articleId && (
                <SchedulePublishModal
                  isOpen={isScheduleModalOpen}
                  onClose={() => setIsScheduleModalOpen(false)}
                  articleId={message.metadata.articleId}
                  articleTitle={message.metadata.articleTitle}
                  onScheduledSuccess={(scheduledAt) => {
                    setCurrentArticleStatus('scheduled');
                    try {
                      const d = new Date(scheduledAt);
                      setScheduledTime(
                        `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')} • ${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`
                      );
                    } catch {
                      setScheduledTime(scheduledAt);
                    }
                  }}
                />
              )}
            </div>
          )}

          {/* Rich Metadata Card: Task Progress */}
          {message.metadata?.taskProgress !== undefined && (
            <div className="mt-3 space-y-2 rounded-[12px] border border-[#E8EDF3] bg-[#F8FAFC] p-3">
              <div className="flex items-center justify-between text-xs">
                <span className="font-medium text-[#172B4D] flex items-center gap-1.5">
                  <Clock className="h-3.5 w-3.5 text-[#2583E9] animate-spin" />
                  {message.metadata.taskStep || 'Đang xử lý tác vụ ngầm...'}
                </span>
                <span className="font-semibold text-[#2583E9]">
                  {message.metadata.taskProgress}%
                </span>
              </div>
              <div className="h-2 w-full overflow-hidden rounded-full bg-[#E8EDF3]">
                <div
                  className="h-full bg-[#2583E9] transition-all duration-300 rounded-full"
                  style={{ width: `${message.metadata.taskProgress}%` }}
                />
              </div>
            </div>
          )}

          {/* Rich Metadata Card: GSC Performance Widget */}
          {message.metadata?.gscData && (
            <div className="mt-3 space-y-2 rounded-[12px] border border-[#2583E9]/20 bg-[#EAF3FF]/50 p-3 text-[#172B4D]">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-1.5 text-xs font-semibold text-[#2583E9]">
                  <BarChart3 className="h-4 w-4" />
                  <span>Google Search Console Data</span>
                </div>
                {message.metadata.gscData.dateRange && (
                  <span className="text-[10px] text-[#667085]">
                    {message.metadata.gscData.dateRange}
                  </span>
                )}
              </div>
              <div className="grid grid-cols-2 gap-2 pt-1 sm:grid-cols-4">
                <div className="rounded-[9px] bg-white p-2 border border-[#E8EDF3]">
                  <div className="text-[10px] text-[#667085]">Clicks</div>
                  <div className="text-sm font-semibold text-[#172B4D]">
                    {message.metadata.gscData.clicks?.toLocaleString() ?? 0}
                  </div>
                </div>
                <div className="rounded-[9px] bg-white p-2 border border-[#E8EDF3]">
                  <div className="text-[10px] text-[#667085]">Impressions</div>
                  <div className="text-sm font-semibold text-[#172B4D]">
                    {message.metadata.gscData.impressions?.toLocaleString() ?? 0}
                  </div>
                </div>
                <div className="rounded-[9px] bg-white p-2 border border-[#E8EDF3]">
                  <div className="text-[10px] text-[#667085]">CTR TB</div>
                  <div className="text-sm font-semibold text-[#172B4D]">
                    {typeof message.metadata.gscData.ctr === 'number'
                      ? `${(message.metadata.gscData.ctr * 100).toFixed(1)}%`
                      : '0%'}
                  </div>
                </div>
                <div className="rounded-[9px] bg-white p-2 border border-[#E8EDF3]">
                  <div className="text-[10px] text-[#667085]">Vị trí TB</div>
                  <div className="text-sm font-semibold text-[#172B4D]">
                    {typeof message.metadata.gscData.position === 'number'
                      ? message.metadata.gscData.position.toFixed(1)
                      : 'N/A'}
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* Rich Metadata Card: Rank Tracker Widget */}
          {message.metadata?.rankData && (
            <div className="mt-3 space-y-2 rounded-[12px] border border-[#3895E8]/25 bg-[#EAF3FF]/50 p-3 text-[#172B4D]">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-1.5 text-xs font-semibold text-[#2583E9]">
                  <TrendingUp className="h-4 w-4" />
                  <span>Xếp hạng từ khóa</span>
                </div>
                {message.metadata.rankData.changeLabel && (
                  <Badge variant="outline" className="text-[10px] border-[#2583E9]/25 bg-white text-[#2583E9]">
                    {message.metadata.rankData.changeLabel}
                  </Badge>
                )}
              </div>
              <div className="flex items-center justify-between rounded-[9px] bg-white p-2.5 border border-[#E8EDF3]">
                <div className="space-y-0.5">
                  <span className="text-[11px] text-[#667085]">Từ khóa theo dõi</span>
                  <div className="text-xs font-semibold text-[#172B4D]">
                    {message.metadata.rankData.keyword || 'Chưa xác định'}
                  </div>
                </div>
                <div className="flex items-center gap-3">
                  <div className="text-right">
                    <span className="text-[10px] text-[#667085]">Hiện tại</span>
                    <div className="text-sm font-bold text-[#2583E9]">
                      {message.metadata.rankData.position ? `#${message.metadata.rankData.position}` : 'N/A'}
                    </div>
                  </div>
                  {message.metadata.rankData.bestPosition && (
                    <div className="text-right border-l pl-3 border-[#E8EDF3]">
                      <span className="text-[10px] text-[#667085]">Tốt nhất</span>
                      <div className="text-xs font-semibold text-[#667085]">
                        #{message.metadata.rankData.bestPosition}
                      </div>
                    </div>
                  )}
                </div>
              </div>
            </div>
          )}

          {/* Rich Metadata Card: SEO Intelligence Widget */}
          {message.metadata?.insightData && (
            <div className="mt-3 space-y-2 rounded-[12px] border border-[#E9A23B]/30 bg-[#FEF6E7] p-3 text-[#172B4D]">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-1.5 text-xs font-semibold text-[#172B4D]">
                  <Lightbulb className="h-4 w-4 text-[#E9A23B]" />
                  <span>Cơ hội SEO thông minh</span>
                </div>
                <div className="flex items-center gap-1.5">
                  {message.metadata.insightData.opportunityScore !== undefined && (
                    <Badge variant="outline" className="text-[10px] bg-white text-[#E9A23B] border-[#E9A23B]/30">
                      Điểm: {message.metadata.insightData.opportunityScore}/100
                    </Badge>
                  )}
                  {message.metadata.insightData.severity && (
                    <Badge
                      variant="outline"
                      className={cn(
                        'text-[10px] uppercase font-semibold',
                        message.metadata.insightData.severity === 'critical'
                          ? 'border-[#E35D5B]/30 bg-[#FEF2F2] text-[#E35D5B]'
                          : message.metadata.insightData.severity === 'warning'
                          ? 'border-[#E9A23B]/30 bg-[#FEF6E7] text-[#E9A23B]'
                          : 'border-[#2583E9]/30 bg-[#EAF3FF] text-[#2583E9]'
                      )}
                    >
                      {message.metadata.insightData.severity}
                    </Badge>
                  )}
                </div>
              </div>
              {message.metadata.insightData.title && (
                <div className="text-xs font-semibold text-[#172B4D]">
                  {message.metadata.insightData.title}
                </div>
              )}
              {message.metadata.insightData.suggestedAction && (
                <p className="text-[11px] leading-relaxed text-[#667085] bg-white p-2 rounded-[9px] border border-[#E9A23B]/20">
                  <strong className="text-[#172B4D]">Đề xuất: </strong>
                  {message.metadata.insightData.suggestedAction}
                </p>
              )}
            </div>
          )}

          {/* Rich Metadata Card: Content Refresh Diff Widget */}
          {message.metadata?.diffData && (
            <div className="mt-3 space-y-2 rounded-[12px] border border-[#16A36A]/25 bg-[#ECFDF5] p-3 text-[#172B4D]">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-1.5 text-xs font-semibold text-[#16A36A]">
                  <RefreshCw className="h-4 w-4" />
                  <span>Kết quả làm mới nội dung (Content Refresh)</span>
                </div>
                {message.metadata.diffData.scoreDelta !== undefined && (
                  <Badge variant="outline" className="text-[10px] bg-white text-[#16A36A] border-[#16A36A]/25 font-semibold">
                    +{message.metadata.diffData.scoreDelta} Điểm SEO
                  </Badge>
                )}
              </div>
              <div className="grid grid-cols-2 gap-2 pt-1">
                <div className="rounded-[9px] bg-white p-2 border border-[#E8EDF3]">
                  <div className="text-[10px] text-[#667085]">Điểm SEO ước tính</div>
                  <div className="text-xs font-semibold text-[#172B4D] flex items-center gap-1 mt-0.5">
                    <span className="text-[#667085]">{message.metadata.diffData.scoreBefore ?? 0}</span>
                    <span>→</span>
                    <span className="text-[#16A36A] font-bold">{message.metadata.diffData.scoreAfter ?? 0}/100</span>
                  </div>
                </div>
                <div className="rounded-[9px] bg-white p-2 border border-[#E8EDF3]">
                  <div className="text-[10px] text-[#667085]">Chênh lệch số từ</div>
                  <div className="text-xs font-semibold text-[#172B4D] mt-0.5">
                    {message.metadata.diffData.wordCountDelta !== undefined
                      ? `${message.metadata.diffData.wordCountDelta >= 0 ? '+' : ''}${message.metadata.diffData.wordCountDelta} từ`
                      : '0 từ'}
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* Rich Metadata Card: Confirmation Needed (Human-in-the-Loop) */}
          {message.metadata?.actionType === 'confirmation_needed' && (
            <div className="mt-3 space-y-3 rounded-[12px] border border-[#E9A23B]/35 bg-[#FEF6E7] p-3">
              <div className="flex items-center gap-2 text-xs font-semibold text-[#172B4D]">
                <AlertCircle className="h-4 w-4 text-[#E9A23B]" />
                <span>Cần bạn xác nhận trước khi thực hiện</span>
              </div>
              <p className="text-xs text-[#667085]">
                Hành động này sẽ tác động lên website đích{' '}
                <strong className="text-[#172B4D]">
                  {message.metadata.targetWebsite || 'Website mặc định'}
                </strong>{' '}
                và tiêu tốn{' '}
                <strong className="text-[#172B4D]">
                  {message.metadata.creditCost ?? 0} Credits
                </strong>
                .
              </p>
              <div className="flex items-center gap-2 pt-1">
                <Button
                  size="sm"
                  className="bg-[#16A36A] hover:bg-[#138A59] text-white gap-1.5 h-7 text-xs rounded-[9px]"
                  onClick={() => onApproveAction?.(message.uuid)}
                >
                  <CheckCircle2 className="h-3.5 w-3.5" />
                  Xác nhận thực hiện
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  className="h-7 text-xs rounded-[9px] border-[#E9A23B]/40 text-[#172B4D] bg-white hover:bg-[#FEF6E7]"
                  onClick={() => onRejectAction?.(message.uuid)}
                >
                  Hủy bỏ
                </Button>
              </div>
            </div>
          )}

          {/* Live real-time progress for queued single article or bulk batch */}
          {!isUser && (message.metadata?.actionType === 'article_queued' || message.metadata?.batchUuid) && (
            <ChatLiveProgressCard
              articleId={message.metadata?.actionType === 'article_queued' ? message.metadata?.articleId : undefined}
              batchUuid={message.metadata?.batchUuid}
              initialTitle={message.metadata?.articleTitle}
            />
          )}
        </div>

        {/* Action Toolbar on Hover */}
        <div
          className={cn(
            'flex items-center gap-1 opacity-0 transition-opacity group-hover:opacity-100 px-1',
            isUser ? 'justify-end' : 'justify-start'
          )}
        >
          <Button
            type="button"
            variant="ghost"
            size="icon-xs"
            className="size-6 text-muted-foreground hover:text-foreground"
            onClick={handleCopyMessage}
            title="Sao chép nội dung"
          >
            {copied ? (
              <Check className="h-3 w-3 text-emerald-500" />
            ) : (
              <Copy className="h-3 w-3" />
            )}
            <span className="sr-only">Copy message</span>
          </Button>
        </div>
      </div>

      {/* Image Preview Modal */}
      {previewImage && (
        <Dialog open={Boolean(previewImage)} onOpenChange={() => setPreviewImage(null)}>
          <DialogContent className="max-w-3xl p-2 bg-background">
            <DialogTitle className="sr-only">Xem ảnh chi tiết</DialogTitle>
            <div className="relative flex items-center justify-center overflow-hidden rounded-lg">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src={previewImage}
                alt="Enlarged Preview"
                className="max-h-[80vh] w-auto object-contain rounded-lg"
              />
            </div>
          </DialogContent>
        </Dialog>
      )}
    </div>
  );
}
