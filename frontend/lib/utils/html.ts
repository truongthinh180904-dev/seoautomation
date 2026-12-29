/**
 * Shared HTML sanitization and Markdown-to-HTML fallback utilities.
 * Prevents XSS when rendering AI-generated or user-edited HTML and ensures
 * legacy Markdown articles render cleanly as structured HTML.
 */

export function sanitizeHtml(html: string): string {
  if (!html) return '';

  return html
    .replace(/<(script|iframe|object|embed|form|style)\b[^>]*>[\s\S]*?<\/\1>/gi, '')
    .replace(/<(script|iframe|object|embed|form)\b[^>]*\/?>/gi, '')
    .replace(/\s+on[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
    .replace(/(href|src)\s*=\s*(['"]?)\s*(?:javascript|vbscript|data:text\/html):[^"'>\s]*\2/gi, '$1="#"');
}

function escapeHtml(text: string): string {
  return text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function formatInlineMarkdown(text: string): string {
  return escapeHtml(text)
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/g, '<em>$1</em>')
    .replace(/`([^`]+)`/g, '<code>$1</code>');
}

export function looksLikeMarkdown(content: string): boolean {
  if (!content) return false;
  if (/<(h[1-6]|p|table|ul|ol|div|section|article|figure)\b/i.test(content)) {
    return false;
  }
  return /(^|\n)\s*(#{1,6}\s+|\|.*\|.*\n\s*\|[\s:\-|]+\|)/m.test(content) || content.includes('**');
}

export function markdownToHtml(markdown: string): string {
  const lines = markdown.replace(/\r\n?/g, '\n').split('\n');
  const out: string[] = [];
  let inUl = false;
  let inOl = false;

  const closeLists = () => {
    if (inUl) {
      out.push('</ul>');
      inUl = false;
    }
    if (inOl) {
      out.push('</ol>');
      inOl = false;
    }
  };

  let i = 0;
  while (i < lines.length) {
    const line = lines[i].trim();
    if (!line) {
      closeLists();
      i++;
      continue;
    }

    // Markdown table
    if (
      line.includes('|') &&
      i + 1 < lines.length &&
      /^\|?[\s:\-|]+\|[\s:\-|]*$/.test(lines[i + 1].trim())
    ) {
      closeLists();
      const headers = line
        .replace(/^\|/, '')
        .replace(/\|$/, '')
        .split('|')
        .map((c) => c.trim());
      i += 2;
      const rows: string[][] = [];
      while (i < lines.length && lines[i].trim().includes('|')) {
        const cells = lines[i]
          .trim()
          .replace(/^\|/, '')
          .replace(/\|$/, '')
          .split('|')
          .map((c) => c.trim());
        rows.push(cells);
        i++;
      }
      const thead = `<thead><tr>${headers.map((h) => `<th>${formatInlineMarkdown(h)}</th>`).join('')}</tr></thead>`;
      const tbody = `<tbody>${rows
        .map((r) => `<tr>${r.map((c) => `<td>${formatInlineMarkdown(c)}</td>`).join('')}</tr>`)
        .join('')}</tbody>`;
      out.push(`<table>${thead}${tbody}</table>`);
      continue;
    }

    // Headings
    const headingMatch = line.match(/^(#{1,6})\s+(.+)$/);
    if (headingMatch) {
      closeLists();
      const level = Math.min(6, Math.max(2, headingMatch[1].length));
      out.push(`<h${level}>${formatInlineMarkdown(headingMatch[2].trim())}</h${level}>`);
      i++;
      continue;
    }

    // Unordered list
    const ulMatch = line.match(/^[-*•]\s+(.+)$/);
    if (ulMatch) {
      if (inOl) {
        out.push('</ol>');
        inOl = false;
      }
      if (!inUl) {
        out.push('<ul>');
        inUl = true;
      }
      out.push(`<li>${formatInlineMarkdown(ulMatch[1])}</li>`);
      i++;
      continue;
    }

    // Ordered list
    const olMatch = line.match(/^\d+[.)]\s+(.+)$/);
    if (olMatch) {
      if (inUl) {
        out.push('</ul>');
        inUl = false;
      }
      if (!inOl) {
        out.push('<ol>');
        inOl = true;
      }
      out.push(`<li>${formatInlineMarkdown(olMatch[1])}</li>`);
      i++;
      continue;
    }

    closeLists();
    out.push(`<p>${formatInlineMarkdown(line)}</p>`);
    i++;
  }

  closeLists();
  return out.join('\n');
}

function getBackendOrigin(): string {
  const apiUrl = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000/api/v1';
  return apiUrl.replace(/\/api\/v\d+\/?$/i, '').replace(/\/+$/, '');
}

/**
 * Resolve relative Laravel public storage URLs ("/storage/...") against the backend origin
 * so images load reliably on both Next.js (:3000) and reverse-proxied deployments.
 */
export function resolveStorageUrl(url: string | null | undefined): string {
  if (!url) return '';
  const trimmed = url.trim();
  if (trimmed.startsWith('/storage/')) {
    return `${getBackendOrigin()}${trimmed}`;
  }
  return trimmed;
}

export function resolveBackendStorageUrls(html: string): string {
  if (!html || !html.includes('/storage/')) return html;
  const origin = getBackendOrigin();
  return html.replace(
    /(\bsrc\s*=\s*)(["'])(\/storage\/[^"']+)\2/gi,
    (_match, attr, quote, path) => `${attr}${quote}${origin}${path}${quote}`
  );
}

export function ensureRenderableHtml(raw: string): string {
  if (!raw) return '';
  const html = looksLikeMarkdown(raw) ? markdownToHtml(raw) : raw;
  return resolveBackendStorageUrls(sanitizeHtml(html));
}
