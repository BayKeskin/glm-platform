import { type BlockNode, blockText, type Doc, type TextNode } from '../doc.js';

/**
 * Editörün düz metin biçimi ↔ yapılandırılmış belge. Yazar düz yazı alanına yazar:
 *  - boş satır paragrafı (şiirde kıtayı) ayırır;
 *  - tek başına `***` satırı sahne geçişidir;
 *  - `## ` ile başlayan satır ara başlıktır;
 *  - `*söz*` italiktir;
 *  - `{{alıntı:<kaynak-kimliği>|<künye>|<metin>}}` ayet ya da hadis bloğudur (kimlik boşsa elle kaynak).
 * Aynı çevirici istemcide (önizleme, sayaç) ve sunucuda (kayıt, gönderim) çalışır.
 */
export type EditorMode = 'prose' | 'poetry';

const SCENE = /^(\*\s?\*\s?\*|\*{3,})$/;
const CITE = /^\{\{alıntı:([^|}]*)\|([^|}]*)\|([\s\S]*)\}\}$/;

function inline(line: string): TextNode[] {
  const out: TextNode[] = [];
  const re = /\*([^*\n]+)\*/g;
  let last = 0;
  for (let m = re.exec(line); m; m = re.exec(line)) {
    if (m.index > last) out.push({ type: 'text', text: line.slice(last, m.index) });
    out.push({ type: 'text', text: m[1] ?? '', marks: [{ type: 'italic' }] });
    last = m.index + m[0].length;
  }
  if (last < line.length) out.push({ type: 'text', text: line.slice(last) });
  return out;
}

export function textToDoc(text: string, mode: EditorMode = 'prose'): Doc {
  const blocks = text
    .replace(/\r\n?/g, '\n')
    .split(/\n[ \t]*\n+/)
    .map((b) => b.replace(/^\n+|\n+$/g, ''))
    .filter((b) => b.trim() !== '');
  const content: BlockNode[] = [];
  for (const raw of blocks) {
    const b = raw.trim();
    if (mode === 'poetry') {
      content.push({
        type: 'verse',
        lines: raw
          .split('\n')
          .map((l) => l.trimEnd())
          .filter((l) => l.trim() !== ''),
      });
      continue;
    }
    const cite = CITE.exec(b);
    if (cite) {
      content.push({
        type: 'scripture',
        sourceId: (cite[1] ?? '').trim() || null,
        ref: (cite[2] ?? '').trim(),
        meaning: (cite[3] ?? '').trim(),
      });
    } else if (SCENE.test(b)) content.push({ type: 'scene_break' });
    else if (b.startsWith('## ')) content.push({ type: 'heading', content: inline(b.slice(3)) });
    else content.push({ type: 'paragraph', content: inline(b.replace(/\s*\n\s*/g, ' ')) });
  }
  return { type: 'doc', content };
}

const flat = (nodes?: TextNode[]) =>
  (nodes ?? [])
    .map((n) => (n.marks?.some((m) => m.type === 'italic') ? `*${n.text}*` : n.text))
    .join('');

export function docToText(doc: Doc): string {
  return doc.content
    .map((b) => {
      switch (b.type) {
        case 'paragraph':
          return flat(b.content);
        case 'heading':
          return `## ${flat(b.content)}`;
        case 'scene_break':
          return '***';
        case 'verse':
          return b.lines.join('\n');
        case 'scripture':
          return `{{alıntı:${b.sourceId ?? ''}|${b.ref}|${b.meaning}}}`;
        default:
          return '';
      }
    })
    .join('\n\n');
}

/** Düz metin (arama, tarama, denetim): bloklar iki satır sonuyla ayrılır. */
export const docPlainText = (doc: Doc): string =>
  doc.content
    .map(blockText)
    .filter((t) => t !== '')
    .join('\n\n');

export const countWords = (text: string): number => text.trim().split(/\s+/).filter(Boolean).length;

export const docWordCount = (doc: Doc): number => countWords(docPlainText(doc));

/** Şiirde boş olmayan dize sayısı. */
export const docLineCount = (doc: Doc): number =>
  doc.content.reduce((n, b) => n + (b.type === 'verse' ? b.lines.length : 0), 0);
