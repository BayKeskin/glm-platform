import type { AwardKind, CriteriaWeights, Ineligible } from '@qlm/contracts';

/**
 * Puan birleştirme ve sıralamanın saf kısmı (E4, E5). Girdi veritabanından toplanır; aynı girdiyle her
 * zaman aynı sonuç çıkar (itiraz sonrası yeniden hesap ve ödül geri alma aynı işlevleri kullanır).
 */

/** Sezon kuralında hakem ölçüt ağırlıkları yoksa kullanılan varsayılan (E4: %20, %20, %25, %20, %15). */
export const DEFAULT_CRITERIA_WEIGHTS: CriteriaWeights = {
  themeFit: 0.2,
  accuracy: 0.2,
  literaryValue: 0.25,
  originality: 0.2,
  readerImpact: 0.15,
};

const KEYS: Record<keyof CriteriaWeights, string> = {
  themeFit: 'theme_fit',
  accuracy: 'accuracy',
  literaryValue: 'literary_value',
  originality: 'originality',
  readerImpact: 'reader_impact',
};

/** `seasons.rules.judge_weights` → ölçüt ağırlıkları. Kurallar koda gömülmez: varsayılan yalnızca boş sezon içindir. */
export function readCriteriaWeights(rules: unknown): CriteriaWeights {
  const raw = ((rules ?? {}) as Record<string, unknown>).judge_weights as
    | Record<string, unknown>
    | undefined;
  if (!raw) return DEFAULT_CRITERIA_WEIGHTS;
  const out = { ...DEFAULT_CRITERIA_WEIGHTS };
  for (const [k, col] of Object.entries(KEYS) as [keyof CriteriaWeights, string][])
    if (typeof raw[col] === 'number') out[k] = raw[col] as number;
  return out;
}

export const r3 = (n: number) => Math.round(n * 1000) / 1000;
export const mean = (xs: number[]) =>
  xs.length ? xs.reduce((a, b) => a + b, 0) / xs.length : Number.NaN;
export const median = (xs: number[]) => {
  const s = [...xs].sort((a, b) => a - b);
  const m = Math.floor(s.length / 2);
  return s.length % 2 ? (s[m] as number) : ((s[m - 1] as number) + (s[m] as number)) / 2;
};

/**
 * Ön elemede birleşik hakem puanı: üç puan varsa (üçüncü hakem) ortanca (E4 varsayımı), değilse ortalama.
 */
export const combineJudges = (xs: number[]): number | null =>
  xs.length === 0 ? null : xs.length >= 3 ? median(xs) : mean(xs);

export type ResultInput = {
  workId: string;
  /** works.status */
  status: string;
  noncompeting: boolean;
  /** İlmî ekibin doğruladığı ciddi doğruluk hatası. */
  accuracyError: boolean;
  judgeScore: number | null;
  /** Hakemlerin içerik doğruluğu ortalaması (eşitlik bozucu). */
  accuracyAvg: number | null;
  /** Yazım dönemindeki günlük liste puanı ortalaması, 0..1. */
  dailyAvg: number | null;
  /** Tamamlandıktan sonraki geçerli okur oylarının ağırlıklı ortalaması, 0..1. */
  voteAvg: number | null;
  voteCount: number;
  serial: boolean;
  /** Yazım döneminde hiç gün kaçırmadı (günlük düzenlilik hep 1). */
  regular: boolean;
  shortlisted: boolean;
};

export type ResultParams = {
  judgeWeight: number;
  readerWeight: number;
  bonusPct: number;
  minVotes: number;
  /** Final turu yapıldıysa ödül yalnızca kısa listedeki eserlere. */
  finalHeld: boolean;
};

export type Computed = {
  workId: string;
  readerScore: number | null;
  voteCount: number;
  judgeScore: number | null;
  accuracyAvg: number | null;
  bonus: number;
  combined: number | null;
  shortlisted: boolean;
  eligible: boolean;
  reason: Ineligible | null;
  rank: number | null;
  tie: boolean;
};

function reasonOf(r: ResultInput, p: ResultParams): Ineligible | null {
  if (r.status === 'disqualified') return 'disqualified';
  if (r.status !== 'completed') return 'incomplete';
  if (r.noncompeting) return 'noncompeting';
  if (r.accuracyError) return 'accuracy_error';
  if (r.judgeScore === null) return 'not_judged';
  if (r.voteCount < p.minVotes) return 'min_votes';
  return null;
}

/**
 * Okur puanı: günlük başarı ve oy ortalamasının ortalaması (0-100). En az oy şartı sağlanmazsa hesaplanmaz.
 * Birleşik puan: kategori ağırlıklarıyla, üstüne düzenlilik ek puanı (bölümlü ve hiç gün kaçırmamış esere yüzde).
 */
export function computeResults(rows: ResultInput[], p: ResultParams): Computed[] {
  const out = rows.map((r): Computed => {
    const reason = reasonOf(r, p);
    const comps = [r.dailyAvg, r.voteAvg]
      .filter((x): x is number => x !== null)
      .map((x) => Math.min(1, Math.max(0, x)));
    const reader = r.voteCount >= p.minVotes && comps.length ? r3(mean(comps) * 100) : null;
    let combined: number | null = null;
    let bonus = 0;
    if (reader !== null && r.judgeScore !== null) {
      const base = p.judgeWeight * r.judgeScore + p.readerWeight * reader;
      bonus = r.serial && r.regular ? r3((base * p.bonusPct) / 100) : 0;
      combined = r3(base + bonus);
    }
    return {
      workId: r.workId,
      readerScore: reader,
      voteCount: r.voteCount,
      judgeScore: r.judgeScore === null ? null : r3(r.judgeScore),
      accuracyAvg: r.accuracyAvg === null ? null : r3(r.accuracyAvg),
      bonus,
      combined,
      shortlisted: r.shortlisted,
      eligible: reason === null && combined !== null,
      reason,
      rank: null,
      tie: false,
    };
  });
  return rankAll(out, p.finalHeld);
}

/** Eşitlik bozma: kısa liste önce (final yapıldıysa), birleşik puan, hakem puanı, içerik doğruluğu. */
const cmp = (finalHeld: boolean) => (a: Computed, b: Computed) =>
  (finalHeld ? Number(b.shortlisted) - Number(a.shortlisted) : 0) ||
  (b.combined ?? 0) - (a.combined ?? 0) ||
  (b.judgeScore ?? 0) - (a.judgeScore ?? 0) ||
  (b.accuracyAvg ?? 0) - (a.accuracyAvg ?? 0);

/** Uygun eserlere yarışma sırası (1, 1, 3): bütün eşitlik bozucular aynıysa sıra paylaşılır. */
export function rankAll(rows: Computed[], finalHeld: boolean): Computed[] {
  const c = cmp(finalHeld);
  const el = rows.filter((r) => r.eligible).sort(c);
  el.forEach((r, i) => {
    const prev = el[i - 1];
    const next = el[i + 1];
    r.rank = prev && c(prev, r) === 0 ? (prev.rank as number) : i + 1;
    r.tie = (!!prev && c(prev, r) === 0) || (!!next && c(r, next) === 0);
  });
  for (const r of rows) if (!r.eligible) r.rank = null;
  return rows;
}

const PLACES: AwardKind[] = ['first', 'second', 'third'];

/**
 * Ödül dağılımı. Sıra 1-3 birincilik, ikincilik, üçüncülük (eşitlikte paylaşılır); final yapıldıysa yalnızca
 * kısa listedekiler. "Okurların Seçimi" yalnızca okur puanıyla (eşitlikte hakem puanı). Kurul "ödüle değer eser
 * yok" dediyse sıralama ödülü verilmez; Okurların Seçimi kurul kararından bağımsızdır (varsayım).
 */
export function placements(
  rows: Computed[],
  o: { finalHeld: boolean; noAward: boolean },
): Map<string, AwardKind[]> {
  const out = new Map<string, AwardKind[]>();
  const add = (id: string, k: AwardKind) => out.set(id, [...(out.get(id) ?? []), k]);
  const el = rows.filter((r) => r.eligible && r.rank !== null);
  if (!o.noAward)
    for (const r of el) {
      if (o.finalHeld && !r.shortlisted) continue;
      const k = PLACES[(r.rank as number) - 1];
      if (k) add(r.workId, k);
    }
  const rc = el.filter((r) => r.readerScore !== null);
  const best = rc.sort(
    (a, b) =>
      (b.readerScore ?? 0) - (a.readerScore ?? 0) || (b.judgeScore ?? 0) - (a.judgeScore ?? 0),
  );
  const top = best[0];
  if (top)
    for (const r of best)
      if (r.readerScore === top.readerScore && r.judgeScore === top.judgeScore)
        add(r.workId, 'readers_choice');
  return out;
}
