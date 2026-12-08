/**
 * Günlük liste hesabının saf kısmı (E1). Girdi satırları `work_daily_scores.inputs`'ta saklanır; liste
 * hatalı bulunursa aynı girdilerle bu işlev yeniden çalıştırılır. Ağırlıklar ve eşikler dışarıdan gelir.
 */
export type RankInput = {
  workId: string;
  /** Pencerede rozet ağırlıklı doğrulanmış okur toplamı. */
  reads: number;
  voteCount: number;
  /** 0..1 arası ağırlıklı oy ortalaması; oy yoksa null. */
  voteAvg: number | null;
  /** 0..1 arası devam oranı ortalaması; tanımsızsa null. */
  continuation: number | null;
  missedDays: number;
  windowDays: number;
  /** Bölümlü eser mi (düzenlilik yalnızca bölümlü eserde ölçülür). */
  serial: boolean;
  /** Liste için uygun mu: yarışma dışı, listeden çıkmış, bölümsüz ya da geri çekilmiş değil. */
  eligible: boolean;
  /** Eşitlikte esas: en erken gönderim saati (ms). */
  submittedAt: number;
  firstPublishedAt: number | null;
};

export type RankParams = {
  wReads: number;
  wVotes: number;
  wContinuation: number;
  wConsistency: number;
  /** Düzenlilik ek puanı yüzdesi (K-05). */
  bonusPct: number;
  /** Okur ortalaması için en az oy (kategoriden); altındaysa beğeni bileşeni sıfır. */
  minVotes: number;
};

export type Scored = {
  workId: string;
  read: number;
  vote: number;
  continuation: number;
  consistency: number;
  total: number;
  eligible: boolean;
  submittedAt: number;
  firstPublishedAt: number | null;
  reads: number;
};

const r5 = (n: number) => Math.round(n * 1e5) / 1e5;

export function scoreCategory(rows: RankInput[], p: RankParams): Scored[] {
  const maxReads = Math.max(0, ...rows.map((r) => r.reads));
  return rows.map((r) => {
    const read = maxReads > 0 ? r.reads / maxReads : 0;
    const vote = r.voteAvg !== null && r.voteCount >= p.minVotes ? r.voteAvg : 0;
    const continuation = r.continuation ?? 0;
    const consistency = r.serial ? Math.max(0, 1 - r.missedDays / Math.max(1, r.windowDays)) : 1;
    let total =
      p.wReads * read +
      p.wVotes * vote +
      p.wContinuation * continuation +
      p.wConsistency * consistency;
    if (consistency === 1) total *= 1 + p.bonusPct / 100;
    return {
      workId: r.workId,
      read: r5(read),
      vote: r5(vote),
      continuation: r5(continuation),
      consistency: r5(consistency),
      total: r5(total),
      eligible: r.eligible,
      submittedAt: r.submittedAt,
      firstPublishedAt: r.firstPublishedAt,
      reads: r.reads,
    };
  });
}

/** Eşitlikte sırayla beğeni bileşeni, devam bileşeni, daha erken gönderim saati. */
export const byRank = (a: Scored, b: Scored) =>
  b.total - a.total ||
  b.vote - a.vote ||
  b.continuation - a.continuation ||
  a.submittedAt - b.submittedAt ||
  a.workId.localeCompare(b.workId);

export type ListKindName = 'top10' | 'new_works' | 'readers_discovery';

export function buildLists(
  scored: Scored[],
  listDayStart: number,
  limit = 10,
): Record<ListKindName, Scored[]> {
  const ok = scored.filter((s) => s.eligible);
  const top10 = [...ok].sort(byRank).slice(0, limit);
  const weekAgo = listDayStart - 7 * 86_400_000;
  const fresh = ok
    .filter((s) => s.firstPublishedAt !== null && s.firstPublishedAt >= weekAgo)
    .sort(
      (a, b) =>
        (b.firstPublishedAt ?? 0) - (a.firstPublishedAt ?? 0) || a.workId.localeCompare(b.workId),
    )
    .slice(0, limit);
  const sorted = ok.map((s) => s.reads).sort((a, b) => a - b);
  const median = sorted.length ? (sorted[Math.floor((sorted.length - 1) / 2)] ?? 0) : 0;
  const discovery = ok
    .filter((s) => s.reads <= median && s.vote > 0)
    .sort(
      (a, b) =>
        b.vote - a.vote || a.submittedAt - b.submittedAt || a.workId.localeCompare(b.workId),
    )
    .slice(0, limit);
  return { top10, new_works: fresh, readers_discovery: discovery };
}
