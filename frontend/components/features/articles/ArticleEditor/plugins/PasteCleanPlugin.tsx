'use client';

import { useEffect } from 'react';
import { useLexicalComposerContext } from '@lexical/react/LexicalComposerContext';
import { COMMAND_PRIORITY_HIGH, PASTE_COMMAND, $getSelection, $isRangeSelection, $insertNodes } from 'lexical';
import { $generateNodesFromDOM } from '@lexical/html';

/**
 * Làm sạch HTML từ MS Word, Google Docs và các nguồn paste bên ngoài:
 * - Bỏ Mso classes, XML namespaces, comments
 * - Bỏ attributes rác như id="docs-internal-guid-..."
 * - Chuẩn hóa font/style rác, giữ lại cấu trúc thẻ chuẩn SEO (h1-h6, p, ul, ol, li, table, strong, em, a, blockquote)
 */
export function cleanDirtyHtml(rawHtml: string): string {
  let html = rawHtml;

  // Xóa conditional comments của Office: <!--[if ...]>...<![endif]-->
  html = html.replace(/<!--[\s\S]*?-->/gi, '');

  // Xóa các thẻ rác của Word như <o:p>, <xml>, <w:...>
  html = html.replace(/<\/?\??(o|w|v|x|m|st1):[^>]*>/gi, '');

  // Xóa thuộc tính class mang tiền tố Mso, Apple, docx
  html = html.replace(/\s*class="[^"]*(Mso|Apple|docx)[^"]*"/gi, '');

  // Xóa id Google docs guid
  html = html.replace(/\s*id="docs-internal-guid-[^"]*"/gi, '');

  // Xóa style rác của Word/Google Docs (mso-*, line-height, margin-top...)
  html = html.replace(/\s*style="[^"]*mso-[^"]*"/gi, '');

  return html;
}

export default function PasteCleanPlugin() {
  const [editor] = useLexicalComposerContext();

  useEffect(() => {
    return editor.registerCommand(
      PASTE_COMMAND,
      (event: ClipboardEvent) => {
        const clipboardData = event.clipboardData;
        if (!clipboardData) return false;

        const html = clipboardData.getData('text/html');
        // Nếu là HTML có dấu hiệu từ MS Word hoặc Google Docs, tự động làm sạch
        if (html && (html.includes('urn:schemas-microsoft-com') || html.includes('MsoNormal') || html.includes('docs-internal-guid'))) {
          event.preventDefault();
          const cleaned = cleanDirtyHtml(html);
          editor.update(() => {
            const parser = new DOMParser();
            const dom = parser.parseFromString(cleaned, 'text/html');
            const nodes = $generateNodesFromDOM(editor, dom);
            const selection = $getSelection();
            if ($isRangeSelection(selection)) {
              $insertNodes(nodes);
            }
          });
          return true;
        }

        return false;
      },
      COMMAND_PRIORITY_HIGH
    );
  }, [editor]);

  return null;
}
