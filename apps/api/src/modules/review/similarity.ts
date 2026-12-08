/**
 * Benzerlik: 5 kelimelik dizilerin (shingle) örtüşmesi. Yapay zekâ gerektirmez, belirlidir.
 * Oran, gönderilen metnin ne kadarının karşı metinde bulunduğudur (kapsanma), bu yüzden bir
 * eserin yalnızca bir bölümünü alıntılayan metin de yakalanır.
 */
const N = 5;

export const wordsOf = (text: string): string[] =>
  (text.toLocaleLowerCase('tr').match(/[\p{L}\p{N}]+/gu) ?? []).filter(Boolean);

const grams = (w: string[]): string[] => {
  const out: string[] = [];
  for (let i = 0; i + N <= w.length; i++) out.push(w.slice(i, i + N).join(' '));
  return out;
};

export type Similarity = {
  /** 0-1: gönderilen metnin karşı metinde bulunan dizi oranı. */
  ratio: number;
  /** Gönderilen metindeki en uzun ortak pasaj (kelime konumu ve uzunluğu); yoksa null. */
  run: { start: number; length: number } | null;
  /** Aynı pasajın karşı metindeki konumu. */
  otherStart: number | null;
};

export function similarity(a: string, b: string): Similarity {
  const aw = wordsOf(a);
  const bw = wordsOf(b);
  const ag = grams(aw);
  const bg = grams(bw);
  if (ag.length === 0 || bg.length === 0) return { ratio: 0, run: null, otherStart: null };
  const bIndex = new Map<string, number>();
  bg.forEach((g, i) => {
    if (!bIndex.has(g)) bIndex.set(g, i);
  });
  let hits = 0;
  let best = { start: 0, len: 0 };
  let cur = { start: 0, len: 0 };
  let bestOther: number | null = null;
  let curOther: number | null = null;
  for (let i = 0; i < ag.length; i++) {
    const at = bIndex.get(ag[i] as string);
    if (at === undefined) {
      cur = { start: i + 1, len: 0 };
      curOther = null;
      continue;
    }
    hits++;
    if (cur.len === 0) {
      cur = { start: i, len: 1 };
      curOther = at;
    } else cur.len++;
    if (cur.len > best.len) {
      best = { ...cur };
      bestOther = curOther;
    }
  }
  return {
    ratio: hits / ag.length,
    run: best.len ? { start: best.start, length: best.len + N - 1 } : null,
    otherStart: bestOther,
  };
}

/** Kelime konumundan özgün metindeki karakter aralığı (düz metin üzerinde, harf ve rakam dizileri). */
export function wordSpan(
  text: string,
  start: number,
  length: number,
): { start: number; end: number } | null {
  const re = /[\p{L}\p{N}]+/gu;
  let i = 0;
  let s: number | null = null;
  let e = 0;
  for (let m = re.exec(text); m; m = re.exec(text)) {
    if (i === start) s = m.index;
    if (i === start + length - 1) {
      e = m.index + m[0].length;
      break;
    }
    i++;
  }
  return s === null || e <= s ? null : { start: s, end: e };
}
