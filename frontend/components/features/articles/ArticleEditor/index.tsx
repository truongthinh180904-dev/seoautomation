'use client';

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { LexicalComposer } from '@lexical/react/LexicalComposer';
import { RichTextPlugin } from '@lexical/react/LexicalRichTextPlugin';
import { ContentEditable } from '@lexical/react/LexicalContentEditable';
import { HistoryPlugin } from '@lexical/react/LexicalHistoryPlugin';
import { OnChangePlugin } from '@lexical/react/LexicalOnChangePlugin';
import { ListPlugin } from '@lexical/react/LexicalListPlugin';
import { LinkPlugin } from '@lexical/react/LexicalLinkPlugin';
import { TablePlugin } from '@lexical/react/LexicalTablePlugin';
import { HorizontalRuleNode } from '@lexical/react/LexicalHorizontalRuleNode';
import { HorizontalRulePlugin } from '@lexical/react/LexicalHorizontalRulePlugin';
import { LexicalErrorBoundary } from '@lexical/react/LexicalErrorBoundary';
import { HeadingNode, QuoteNode } from '@lexical/rich-text';
import { TableCellNode, TableNode, TableRowNode } from '@lexical/table';
import { ListItemNode, ListNode } from '@lexical/list';
import { CodeHighlightNode, CodeNode } from '@lexical/code';
import { AutoLinkNode, LinkNode } from '@lexical/link';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import { $generateHtmlFromNodes, $generateNodesFromDOM } from '@lexical/html';
import { $getRoot, $insertNodes, EditorState, LexicalEditor } from 'lexical';
import { Check, Copy, FileCode, Loader2, Sparkles, Wand2 } from 'lucide-react';
import { toast } from 'sonner';

import ToolbarPlugin from './ToolbarPlugin';
import SEOScorePanel from './SEOScorePanel';
import { ImageNode } from './nodes/ImageNode';
import { EmbedNode } from './nodes/EmbedNode';
import LinkModalPlugin from './plugins/LinkModalPlugin';
import TableActionMenuPlugin from './plugins/TableActionMenuPlugin';
import FloatingBubbleMenuPlugin from './plugins/FloatingBubbleMenuPlugin';
import PasteCleanPlugin from './plugins/PasteCleanPlugin';
import StatusBarPlugin from './plugins/StatusBarPlugin';
import { compactHtmlForVisual, formatHtml } from './htmlFormatter';
import { ensureRenderableHtml } from '@/lib/utils/html';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const editorConfig = {
  namespace: 'ArticleEditor',
  theme: {
    paragraph: 'mb-4 text-slate-700 leading-relaxed text-[15px]',
    heading: {
      h1: 'text-2xl md:text-3xl font-semibold text-slate-800 mb-5 mt-7 tracking-tight',
      h2: 'text-xl md:text-2xl font-semibold text-slate-800 mb-3.5 mt-6 border-b border-slate-100 pb-2 tracking-tight',
      h3: 'text-lg md:text-xl font-semibold text-slate-800 mb-3 mt-5',
      h4: 'text-base md:text-lg font-semibold text-slate-800 mb-2 mt-4',
      h5: 'text-sm md:text-base font-semibold text-slate-800 mb-2 mt-3',
      h6: 'text-xs md:text-sm font-semibold text-slate-800 mb-1 mt-2 uppercase tracking-wide',
    },
    list: {
      ul: 'list-disc ml-6 mb-4 space-y-1 text-[15px]',
      ol: 'list-decimal ml-6 mb-4 space-y-1 text-[15px]',
      listitem: 'text-slate-700',
    },
    quote: 'border-l-4 border-sky-500 bg-sky-50/40 pl-4 py-2.5 italic my-4 text-slate-700 rounded-r-lg',
    code: 'bg-slate-950 text-slate-100 p-4 rounded-xl font-mono text-xs my-4 block overflow-x-auto shadow-inner',
    codeHighlight: {
      bold: 'font-bold',
      italic: 'italic',
    },
    table: 'w-full my-6 border-collapse text-xs md:text-sm border border-slate-200 rounded-xl overflow-hidden shadow-2xs',
    tableCell: 'border border-slate-200 p-3 text-slate-700 align-top',
    tableCellHeader: 'border border-slate-200 p-3 font-semibold bg-slate-100/80 text-slate-900 text-left',
    tableRow: 'hover:bg-slate-50/50 transition-colors',
    hr: 'my-6 border-t-2 border-slate-200',
    text: {
      bold: 'font-bold text-slate-900',
      italic: 'italic',
      underline: 'underline decoration-sky-500',
      strikethrough: 'line-through text-slate-400',
      code: 'bg-slate-100 text-pink-600 px-1.5 py-0.5 rounded font-mono text-xs border border-slate-200',
    },
    link: 'text-sky-600 underline underline-offset-2 hover:text-sky-800 cursor-pointer font-medium',
  },
  onError(_error: Error) {
    // Unhandled lexical error suppressed for clean runtime
  },
  nodes: [
    HeadingNode,
    ListNode,
    ListItemNode,
    QuoteNode,
    CodeNode,
    CodeHighlightNode,
    TableNode,
    TableCellNode,
    TableRowNode,
    AutoLinkNode,
    LinkNode,
    HorizontalRuleNode,
    ImageNode,
    EmbedNode,
  ],
};

function EditorRefPlugin({ onEditor }: { onEditor: (editor: LexicalEditor) => void }) {
  const [editor] = useLexicalComposerContext();
  useEffect(() => {
    onEditor(editor);
  }, [editor, onEditor]);
  return null;
}

export interface ArticleEditorProps {
  initialContent: string;
  initialTitle: string;
  initialMetaDescription: string;
  keyword?: string;
  onSave: (data: { title: string; content: string; metaDescription: string }) => void;
  isSaving?: boolean;
  hideSeoPanel?: boolean;
  onValuesChange?: (data: { title: string; content: string; metaDescription: string }) => void;
}

export default function ArticleEditor({
  initialContent,
  initialTitle,
  initialMetaDescription,
  keyword = '',
  onSave,
  isSaving = false,
  hideSeoPanel = false,
  onValuesChange,
}: ArticleEditorProps) {
  const normalizedInitialHtml = ensureRenderableHtml(initialContent || '');
  const [content, setContent] = useState(normalizedInitialHtml);
  const [title, setTitle] = useState(initialTitle);
  const [metaDescription, setMetaDescription] = useState(initialMetaDescription);

  // Chế độ Visual ⇄ HTML (Code View)
  const [isCodeView, setIsCodeView] = useState(false);
  const [htmlCode, setHtmlCode] = useState(normalizedInitialHtml);
  const [isFullscreen, setIsFullscreen] = useState(false);
  const [copied, setCopied] = useState(false);

  const editorRef = useRef<LexicalEditor | null>(null);

  const handleEditorReady = useCallback((editor: LexicalEditor) => {
    editorRef.current = editor;
  }, []);

  const onChange = (editorState: EditorState, editor: LexicalEditor) => {
    editorState.read(() => {
      const htmlString = $generateHtmlFromNodes(editor, null);
      setContent(htmlString);
      setHtmlCode(htmlString);
      onValuesChange?.({ title, content: htmlString, metaDescription });
    });
  };

  const handleTitleChange = (val: string) => {
    setTitle(val);
    onValuesChange?.({ title: val, content: isCodeView ? htmlCode : content, metaDescription });
  };

  const handleMetaChange = (val: string) => {
    setMetaDescription(val);
    onValuesChange?.({ title, content: isCodeView ? htmlCode : content, metaDescription: val });
  };

  // Chuyển đổi giữa Visual và HTML Mode với 100% đồng bộ ngược hai chiều
  const handleToggleCodeView = (targetCodeView: boolean) => {
    if (targetCodeView === isCodeView) return;

    if (targetCodeView) {
      // Chuyển sang HTML: Lấy HTML mới nhất từ Lexical và format làm đẹp
      if (editorRef.current) {
        editorRef.current.getEditorState().read(() => {
          const rawHtml = $generateHtmlFromNodes(editorRef.current!, null);
          const beautified = formatHtml(rawHtml);
          setHtmlCode(beautified);
          setContent(rawHtml);
        });
      }
      setIsCodeView(true);
    } else {
      // Chuyển về Visual: chuẩn hóa khoảng trắng/xuống dòng trước khi parse vào Lexical
      if (editorRef.current) {
        const normalizedHtml = compactHtmlForVisual(htmlCode || '');
        editorRef.current.update(() => {
          try {
            const dom = new DOMParser().parseFromString(normalizedHtml, 'text/html');
            const nodes = $generateNodesFromDOM(editorRef.current!, dom);
            const root = $getRoot();
            root.clear();
            const validNodes = nodes.filter((node) => {
              const text = node.getTextContent();
              return node.getType() !== 'text' || text.trim() !== '';
            });
            if (validNodes.length > 0) {
              root.append(...validNodes);
            }
            setContent(normalizedHtml);
            onValuesChange?.({ title, content: normalizedHtml, metaDescription });
          } catch (err) {
            console.error('Lỗi parse HTML về Visual mode:', err);
            toast.error('Có lỗi khi phân tích cú pháp HTML. Vui lòng kiểm tra lại các thẻ đóng mở.');
          }
        });
      }
      setIsCodeView(false);
    }
  };

  const handleFormatCode = () => {
    const formatted = formatHtml(htmlCode);
    setHtmlCode(formatted);
    toast.success('Đã tự động căn chỉnh thụt dòng HTML (Beautify)');
  };

  const handleCopyCode = async () => {
    try {
      await navigator.clipboard.writeText(htmlCode);
      setCopied(true);
      toast.success('Đã sao chép mã nguồn HTML vào bộ nhớ tạm');
      setTimeout(() => setCopied(false), 2000);
    } catch {
      toast.error('Không thể sao chép');
    }
  };

  // Thoát Fullscreen khi nhấn phím Esc
  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && isFullscreen) {
        setIsFullscreen(false);
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isFullscreen]);

  const editorForm = (
    <div className="space-y-6 w-full">
      {/* Title Input */}
      <div className="space-y-1.5">
        <label className="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
          Tiêu đề bài viết (H1)
        </label>
        <input
          type="text"
          value={title}
          onChange={(e) => handleTitleChange(e.target.value)}
          className="w-full text-xl md:text-2xl font-semibold text-slate-800 border-none focus:ring-0 placeholder:text-slate-300 p-0 leading-snug tracking-tight"
          placeholder="Nhập tiêu đề bài viết chuẩn SEO..."
        />
      </div>

      {/* Meta Description Input */}
      <div className="space-y-1.5">
        <label className="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
          Thẻ mô tả Meta Description (SERP Snippet)
        </label>
        <textarea
          value={metaDescription}
          onChange={(e) => handleMetaChange(e.target.value)}
          rows={2}
          className="w-full text-xs md:text-sm font-normal text-slate-600 bg-slate-50/70 border border-slate-200/90 rounded-xl p-3 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 focus:bg-white transition-all resize-none leading-relaxed"
          placeholder="Nhập đoạn mô tả bài viết hiển thị trên Google..."
        />
      </div>

      {/* Rich Text Editor Container */}
      <div
        className={cn(
          'bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden flex flex-col transition-all',
          isFullscreen
            ? 'fixed inset-0 z-50 rounded-none border-none shadow-none h-screen'
            : 'min-h-[680px]'
        )}
      >
        <LexicalComposer
          initialConfig={{
            ...editorConfig,
            editorState: (editor) => {
              try {
                const dom = new DOMParser().parseFromString(compactHtmlForVisual(normalizedInitialHtml), 'text/html');
                const nodes = $generateNodesFromDOM(editor, dom);
                const validNodes = nodes.filter((node) => {
                  const text = node.getTextContent();
                  return node.getType() !== 'text' || text.trim() !== '';
                });
                $getRoot().select();
                if (validNodes.length > 0) {
                  $insertNodes(validNodes);
                }
              } catch (err) {
                console.error('Lỗi khởi tạo nội dung ArticleEditor:', err);
              }
            },
          }}
        >
          <EditorRefPlugin onEditor={handleEditorReady} />

          {/* Sticky Toolbar */}
          <ToolbarPlugin
            isCodeView={isCodeView}
            onToggleCodeView={handleToggleCodeView}
          />

          {/* Table Contextual Actions */}
          {!isCodeView && <TableActionMenuPlugin />}

          {/* Content Area */}
          <div className="relative flex-1 flex flex-col min-h-[560px]">
            {isCodeView ? (
              /* Code View Editor (HTML Source) */
              <div className="flex-1 flex flex-col bg-slate-950 text-slate-200">
                <div className="flex items-center justify-between border-b border-slate-800 bg-slate-900/90 px-4 py-2 text-xs">
                  <div className="flex items-center gap-2 text-slate-400">
                    <FileCode className="h-4 w-4 text-emerald-400" />
                    <span className="font-mono text-emerald-400">Trình soạn thảo mã HTML</span>
                    <span className="text-slate-600">|</span>
                    <span className="text-[11px]">Hỗ trợ thẻ HTML5, mã iframe, inline CSS, thẻ WordPress</span>
                  </div>

                  <div className="flex items-center gap-2">
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={handleFormatCode}
                      className="h-7 gap-1 px-2.5 text-xs text-slate-300 hover:bg-slate-800 hover:text-white"
                      title="Tự động thụt đầu dòng các thẻ HTML"
                    >
                      <Sparkles className="h-3.5 w-3.5 text-amber-400" /> Làm đẹp mã (Format)
                    </Button>

                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={handleCopyCode}
                      className="h-7 gap-1 px-2.5 text-xs text-slate-300 hover:bg-slate-800 hover:text-white"
                    >
                      {copied ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                      <span>{copied ? 'Đã chép' : 'Sao chép HTML'}</span>
                    </Button>
                  </div>
                </div>

                <textarea
                  value={htmlCode}
                  onChange={(e) => {
                    const val = e.target.value;
                    setHtmlCode(val);
                    setContent(val);
                    onValuesChange?.({ title, content: val, metaDescription });
                  }}
                  className="flex-1 w-full bg-slate-950 p-6 font-mono text-xs md:text-sm text-emerald-300 leading-relaxed outline-none border-none resize-none focus:ring-0 selection:bg-sky-900"
                  placeholder="Nhập hoặc dán mã nguồn HTML tại đây..."
                  spellCheck={false}
                />
              </div>
            ) : (
              /* Visual Rich Text Editor */
              <div className="relative flex-1">
                <RichTextPlugin
                  contentEditable={
                    <ContentEditable className="min-h-[550px] p-6 md:p-8 outline-none focus:ring-0 prose prose-slate max-w-none text-slate-800 leading-relaxed" />
                  }
                  placeholder={
                    <div className="absolute top-8 left-8 text-slate-300 pointer-events-none text-sm">
                      Bắt đầu chỉnh sửa hoặc soạn thảo nội dung bài viết chuẩn SEO...
                    </div>
                  }
                  ErrorBoundary={LexicalErrorBoundary}
                />
                <HistoryPlugin />
                <ListPlugin />
                <LinkPlugin />
                <TablePlugin />
                <HorizontalRulePlugin />
                <OnChangePlugin onChange={onChange} />
                <PasteCleanPlugin />
                <FloatingBubbleMenuPlugin />
                <LinkModalPlugin />
              </div>
            )}
          </div>

          {/* Status Bar */}
          <StatusBarPlugin
            isFullscreen={isFullscreen}
            onToggleFullscreen={() => setIsFullscreen(!isFullscreen)}
            isCodeView={isCodeView}
          />
        </LexicalComposer>
      </div>

      <div className="flex justify-end gap-3 pt-2">
        <Button
          type="button"
          disabled={isSaving}
          onClick={() => onSave({ title, content: isCodeView ? htmlCode : content, metaDescription })}
          className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-medium text-xs shadow-xs transition-all flex items-center gap-2 cursor-pointer"
        >
          {isSaving && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
          {isSaving ? 'Đang lưu bài viết...' : 'Lưu thay đổi bài viết'}
        </Button>
      </div>
    </div>
  );

  if (hideSeoPanel) {
    return editorForm;
  }

  return (
    <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
      <div className="lg:col-span-8">{editorForm}</div>

      <div className="lg:col-span-4">
        <SEOScorePanel
          content={isCodeView ? htmlCode : content}
          title={title}
          metaDescription={metaDescription}
          keyword={keyword}
        />
      </div>
    </div>
  );
}
