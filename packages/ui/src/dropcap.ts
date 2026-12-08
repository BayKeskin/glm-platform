/**
 * Büyük baş harf için ilk paragrafı böler (Tasarım §4 Düzyazı > İlk paragraf).
 * Diyalogla başlayan paragrafta (“, ", «, —, –, -) açılış işareti büyük harfle birlikte
 * aynı blokta dizilir; yalnızca işaret büyütülüp harf metinde kalmaz.
 * Sağdan sola yazılarda büyük baş harf uygulanmaz (Arap yazısında karşılığı yoktur).
 */
const OPENING = /^[“„«‘"'—–-]+\s?/u;

export function splitDropCap(
  text: string,
  dir: 'ltr' | 'rtl' = 'ltr',
): { cap: string; rest: string } | null {
  const t = text.trimStart();
  if (!t || dir === 'rtl') return null;
  const m = t.match(OPENING);
  const lead = m ? m[0].replace(/\s$/, '') : '';
  const afterLead = m ? t.slice(m[0].length) : t;
  const first = [...afterLead][0];
  if (!first || !/\p{L}|\p{N}/u.test(first)) return null;
  return { cap: lead + first, rest: afterLead.slice(first.length) };
}
