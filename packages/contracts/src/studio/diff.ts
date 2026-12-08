/**
 * Kelime düzeyinde fark. İki yerde kullanılır: S-07'de yazarın canlı fark görünümü ve sunucunun
 * yazım düzeltmesi eşiği (B5); Y-02'de editörün gördüğü fark. Aynı kod iki tarafta çalışır.
 */
export type DiffOp = { t: 'same' | 'del' | 'add'; text: string };

/** Boşluklar korunur: her parça bir sözcük ya da bir boşluk dizisidir. */
const tokens = (s: string): string[] => s.match(/\s+|[^\s]+/g) ?? [];

/** Orta bölüm bu boyutu aşarsa ayrıntılı eşleme yapılmaz; orta bölüm tümden değişmiş sayılır. */
const MAX_CELLS = 4_000_000;

export function diffWords(before: string, after: string): DiffOp[] {
  const a = tokens(before);
  const b = tokens(after);
  let lo = 0;
  while (lo < a.length && lo < b.length && a[lo] === b[lo]) lo++;
  let ea = a.length;
  let eb = b.length;
  while (ea > lo && eb > lo && a[ea - 1] === b[eb - 1]) {
    ea--;
    eb--;
  }
  const midA = a.slice(lo, ea);
  const midB = b.slice(lo, eb);
  const ops: DiffOp[] = [];
  const push = (t: DiffOp['t'], text: string) => {
    if (!text) return;
    const last = ops[ops.length - 1];
    if (last && last.t === t) last.text += text;
    else ops.push({ t, text });
  };
  push('same', a.slice(0, lo).join(''));
  const n = midA.length;
  const m = midB.length;
  if (n * m > MAX_CELLS || n === 0 || m === 0) {
    push('del', midA.join(''));
    push('add', midB.join(''));
  } else {
    // En uzun ortak altdizi (tam tablo, geriye izleme için)
    const w = m + 1;
    const tbl = new Uint32Array((n + 1) * w);
    for (let i = n - 1; i >= 0; i--)
      for (let j = m - 1; j >= 0; j--)
        tbl[i * w + j] =
          midA[i] === midB[j]
            ? (tbl[(i + 1) * w + j + 1] ?? 0) + 1
            : Math.max(tbl[(i + 1) * w + j] ?? 0, tbl[i * w + j + 1] ?? 0);
    let i = 0;
    let j = 0;
    while (i < n && j < m) {
      if (midA[i] === midB[j]) {
        push('same', midA[i] ?? '');
        i++;
        j++;
      } else if ((tbl[(i + 1) * w + j] ?? 0) >= (tbl[i * w + j + 1] ?? 0)) {
        push('del', midA[i] ?? '');
        i++;
      } else {
        push('add', midB[j] ?? '');
        j++;
      }
    }
    while (i < n) push('del', midA[i++] ?? '');
    while (j < m) push('add', midB[j++] ?? '');
  }
  push('same', a.slice(ea).join(''));
  return ops;
}

const words = (s: string) => s.trim().split(/\s+/).filter(Boolean).length;

/**
 * Değişiklik oranı: değişen sözcüklerin (silinen ile eklenenin büyüğü) eski sözcük sayısına oranı.
 * Yazım düzeltmesi eşiği bu orana göre denetlenir.
 */
export function changeStats(ops: DiffOp[]): {
  added: number;
  removed: number;
  changed: number;
  ratio: number;
} {
  let added = 0;
  let removed = 0;
  let old = 0;
  for (const o of ops) {
    const n = words(o.text);
    if (o.t === 'add') added += n;
    else {
      old += n;
      if (o.t === 'del') removed += n;
    }
  }
  const changed = Math.max(added, removed);
  return { added, removed, changed, ratio: old === 0 ? (changed > 0 ? 1 : 0) : changed / old };
}
