import { z } from 'zod';

/**
 * Bölüm metninin yapılandırılmış biçimi (ProseMirror uyumlu, sade alt küme).
 * part_revisions.body ve work_parts.draft_body bu biçimdedir. Sunucu kaydetmeden önce doğrular ve temizler.
 */
export type Mark = { type: 'italic' } | { type: 'footnote'; ref: string };
export type TextNode = { type: 'text'; text: string; marks?: Mark[] };
export type BlockNode =
  | { type: 'paragraph'; content?: TextNode[] }
  | { type: 'heading'; content?: TextNode[] } // ara başlık
  | { type: 'scene_break' } // yazarın boş satırı → ortalı üç yıldız
  | { type: 'verse'; lines: string[] } // şiir kıtası; satırlar yazarın kırdığı yerde
  | { type: 'scripture'; sourceId: string | null; arabic?: string; meaning: string; ref: string }; // ayet, hadis
export type Doc = { type: 'doc'; content: BlockNode[] };

const Text = z.object({
  type: z.literal('text'),
  text: z.string(),
  marks: z
    .array(
      z.union([
        z.object({ type: z.literal('italic') }),
        z.object({ type: z.literal('footnote'), ref: z.string() }),
      ]),
    )
    .optional(),
});
const Block = z.discriminatedUnion('type', [
  z.object({ type: z.literal('paragraph'), content: z.array(Text).optional() }),
  z.object({ type: z.literal('heading'), content: z.array(Text).optional() }),
  z.object({ type: z.literal('scene_break') }),
  z.object({ type: z.literal('verse'), lines: z.array(z.string()) }),
  z.object({
    type: z.literal('scripture'),
    sourceId: z.string().nullable(),
    arabic: z.string().optional(),
    meaning: z.string(),
    ref: z.string(),
  }),
]);
export const DocSchema = z.object({ type: z.literal('doc'), content: z.array(Block) });

/** Bloğun düz metni (arama, önizleme, sayaç için). */
export function blockText(b: BlockNode): string {
  switch (b.type) {
    case 'paragraph':
    case 'heading':
      return (b.content ?? []).map((t) => t.text).join('');
    case 'verse':
      return b.lines.join('\n');
    case 'scripture':
      return b.meaning;
    default:
      return '';
  }
}

/** İlk düzyazı paragrafı: kapak yazısında ve önizlemede "bölümün ilk cümleleri". */
export function firstParagraph(doc: Doc): string {
  const p = doc.content.find((b) => b.type === 'paragraph' && blockText(b).trim());
  return p ? blockText(p) : '';
}
