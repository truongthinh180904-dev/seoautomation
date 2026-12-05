/**
 * HTML Formatter / Beautifier for Article Editor Code View
 * Chỉ xuống dòng ở các thẻ Block (p, h2, h3, ul, li, table, figure...),
 * GIỮ NGUYÊN các thẻ Inline (strong, em, a, span...) trên cùng một dòng
 * để khi chuyển qua lại Trực quan ⇄ HTML tuyệt đối không bị tách/lệch dòng.
 */

const BLOCK_TAGS = new Set([
  'address',
  'article',
  'aside',
  'blockquote',
  'dd',
  'div',
  'dl',
  'dt',
  'fieldset',
  'figcaption',
  'figure',
  'footer',
  'form',
  'h1',
  'h2',
  'h3',
  'h4',
  'h5',
  'h6',
  'header',
  'hr',
  'li',
  'main',
  'nav',
  'ol',
  'p',
  'pre',
  'section',
  'table',
  'tbody',
  'td',
  'tfoot',
  'th',
  'thead',
  'tr',
  'ul',
]);

const CONTAINER_BLOCK_TAGS = new Set([
  'article',
  'aside',
  'blockquote',
  'div',
  'figure',
  'footer',
  'header',
  'main',
  'nav',
  'ol',
  'section',
  'table',
  'tbody',
  'tfoot',
  'thead',
  'tr',
  'ul',
]);

const VOID_TAGS = new Set([
  'area',
  'base',
  'br',
  'col',
  'embed',
  'hr',
  'img',
  'input',
  'link',
  'meta',
  'param',
  'source',
  'track',
  'wbr',
]);

/**
 * Chuẩn hóa HTML trước khi parse ngược vào Lexical (Visual Mode).
 * Loại bỏ các ký tự xuống dòng/thụt đầu dòng do Beautifier tạo ra
 * để Lexical không hiểu nhầm thành ngắt đoạn hoặc lệch dòng.
 */
export function compactHtmlForVisual(html: string): string {
  if (!html) return '';

  // Bảo vệ nội dung bên trong <pre>...</pre>
  const preBlocks: string[] = [];
  let working = html.replace(/<pre\b[^>]*>[\s\S]*?<\/pre>/gi, (match) => {
    const idx = preBlocks.length;
    preBlocks.push(match);
    return `__PRE_BLOCK_${idx}__`;
  });

  working = working
    .replace(/\r\n/g, '\n')
    // Gộp khoảng trắng + xuống dòng giữa hai thẻ block/adjacent
    .replace(/>\s*\n\s*</g, '><')
    // Biến các dấu xuống dòng + indent nằm trong text thành 1 khoảng trắng duy nhất
    .replace(/\s*\n\s*/g, ' ')
    // Loại bỏ khoảng trắng thừa ngay sau thẻ mở block hoặc trước thẻ đóng block
    .replace(/(<(?:p|h[1-6]|li|td|th|figcaption|blockquote)\b[^>]*>)\s+/gi, '$1')
    .replace(/\s+(<\/(?:p|h[1-6]|li|td|th|figcaption|blockquote)>)/gi, '$1')
    .trim();

  // Khôi phục các khối <pre>
  working = working.replace(/__PRE_BLOCK_(\d+)__/g, (_, i) => preBlocks[Number(i)] ?? '');

  return working;
}

/**
 * Format HTML đẹp cho Code View: chỉ xuống dòng theo thẻ Block,
 * giữ nguyên inline tags (strong, em, a, span...) cùng dòng với đoạn văn.
 */
export function formatHtml(html: string): string {
  if (!html) return '';

  const compact = compactHtmlForVisual(html);
  const tab = '  ';
  const lines: string[] = [];
  let indent = 0;
  let currentLine = '';

  const flushLine = () => {
    const trimmed = currentLine.trim();
    if (trimmed !== '') {
      lines.push(`${tab.repeat(indent)}${trimmed}`);
    }
    currentLine = '';
  };

  const tokens = compact.split(/(<!--[\s\S]*?-->|<[^>]+>)/g).filter((t) => t !== '');

  for (let i = 0; i < tokens.length; i++) {
    const token = tokens[i];

    // Comment
    if (token.startsWith('<!--')) {
      flushLine();
      lines.push(`${tab.repeat(indent)}${token.trim()}`);
      continue;
    }

    // Thẻ đóng </tag>
    if (token.startsWith('</')) {
      const match = token.match(/^<\/([a-zA-Z0-9-]+)/);
      const tagName = match ? match[1].toLowerCase() : '';

      if (CONTAINER_BLOCK_TAGS.has(tagName)) {
        flushLine();
        indent = Math.max(0, indent - 1);
        lines.push(`${tab.repeat(indent)}${token}`);
      } else if (BLOCK_TAGS.has(tagName)) {
        currentLine += token;
        flushLine();
      } else {
        // Inline closing tag (</strong>, </em>, </a>...) — giữ cùng dòng
        currentLine += token;
      }
      continue;
    }

    // Thẻ mở <tag ...>
    if (token.startsWith('<')) {
      const match = token.match(/^<([a-zA-Z0-9-]+)/);
      const tagName = match ? match[1].toLowerCase() : '';
      const isSelfClosing = token.endsWith('/>') || VOID_TAGS.has(tagName);

      if (CONTAINER_BLOCK_TAGS.has(tagName)) {
        flushLine();
        lines.push(`${tab.repeat(indent)}${token}`);
        if (!isSelfClosing) {
          indent++;
        }
      } else if (BLOCK_TAGS.has(tagName) || tagName === 'img') {
        if (tagName === 'img' && currentLine.trim() !== '' && !currentLine.trim().endsWith('>')) {
          currentLine += token;
        } else {
          flushLine();
          currentLine = token;
          if (isSelfClosing) {
            flushLine();
          }
        }
      } else {
        // Inline opening tag (<strong>, <em>, <a>, <span>...) — giữ cùng dòng
        currentLine += token;
      }
      continue;
    }

    // Text node — giữ nguyên khoảng trắng giữa các từ/thẻ inline
    currentLine += token;
  }

  flushLine();

  return lines.join('\n').trim();
}
