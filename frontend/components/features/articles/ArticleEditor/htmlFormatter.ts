/**
 * HTML Formatter / Beautifier for Article Editor Code View
 * Tự động căn chỉnh thụt dòng mã nguồn HTML sạch sẽ, chuẩn WordPress On-Page.
 */

export function formatHtml(html: string): string {
  if (!html) return '';

  const tab = '  ';
  let formatted = '';
  let indent = 0;

  // Chuẩn hóa khoảng trắng giữa các thẻ nhưng giữ nguyên text content
  const cleanHtml = html
    .replace(/\r\n/g, '\n')
    .replace(/>\s*</g, '><')
    .trim();

  // Tách thẻ HTML, text và comments
  const tokens = cleanHtml.split(/(<!--.*?-->|<[^>]+>)/g).filter(Boolean);

  const voidElements = new Set([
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

  const inlineElements = new Set([
    'a',
    'strong',
    'b',
    'em',
    'i',
    'span',
    'code',
    'u',
    's',
    'small',
    'mark',
    'sub',
    'sup',
  ]);

  for (let i = 0; i < tokens.length; i++) {
    const token = tokens[i].trim();
    if (!token) continue;

    // Comment
    if (token.startsWith('<!--')) {
      formatted += `${tab.repeat(indent)}${token}\n`;
      continue;
    }

    // Thẻ đóng </tag>
    if (token.startsWith('</')) {
      indent = Math.max(0, indent - 1);
      formatted += `${tab.repeat(indent)}${token}\n`;
      continue;
    }

    // Thẻ mở hoặc tự đóng <tag ...>
    if (token.startsWith('<')) {
      const match = token.match(/^<([a-zA-Z0-9-]+)/);
      const tagName = match ? match[1].toLowerCase() : '';
      const isSelfClosing = token.endsWith('/>') || voidElements.has(tagName);

      formatted += `${tab.repeat(indent)}${token}\n`;

      if (!isSelfClosing) {
        indent++;
      }
      continue;
    }

    // Nội dung text
    formatted += `${tab.repeat(indent)}${token}\n`;
  }

  return formatted.trim();
}
