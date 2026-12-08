import { type Cadence, zonedDayStart } from '@qlm/contracts';

/**
 * Stüdyo kuralları. Süreler ve sınırlar koda gömülmez: `seasons.rules` içinden okunur,
 * anahtar yoksa buradaki varsayılan kullanılır. Anahtar adları docs/kararlar.md "Dilim 4"te.
 */
export type StudioRules = {
  reviewTargetHours: number;
  reviewDueHours: number;
  typoFixHours: number;
  /** Haftalık ara hakkı (boş gün). */
  weeklyBreak: number;
  /** Üst üste bu kadar boş gün eseri günlük listeden çıkarır. */
  maxMissedDays: number;
  /** 10-13 yaş hikâyede haftalık bölüm sınırı. */
  childWeeklyParts: number;
  /** Bu yaşın altı "çocuk" sayılır (bölüm sınırı). Bölge kuralıyla uyumlu: 14 (tam oy yaşı). */
  childUntilAge: number;
  participationSerial: number;
  participationSingle: number;
};

const num = (v: unknown, d: number): number => (typeof v === 'number' && v >= 0 ? v : d);

export function studioRules(raw: unknown): StudioRules {
  const r = (raw ?? {}) as Record<string, unknown>;
  return {
    reviewTargetHours: num(r.review_target_hours, 6),
    reviewDueHours: num(r.review_due_hours, 24),
    typoFixHours: num(r.typo_fix_hours, 24),
    weeklyBreak: num(r.weekly_break, 1),
    maxMissedDays: num(r.max_missed_days, 3),
    childWeeklyParts: num(r.child_weekly_parts, 2),
    childUntilAge: num(r.child_until_age, 14),
    participationSerial: num(r.participation_serial, 1),
    participationSingle: num(r.participation_single, 1),
  };
}

// ---------------------------------------------------------------- gün hesabı (YYYY-MM-DD)
const DAY = 86_400_000;
const utc = (day: string) => Date.parse(`${day}T00:00:00Z`);
export const addDays = (day: string, n: number): string =>
  new Date(utc(day) + n * DAY).toISOString().slice(0, 10);
export const diffDays = (a: string, b: string): number => Math.round((utc(a) - utc(b)) / DAY);
/** Haftanın günü: 0 = pazartesi … 6 = pazar. */
export const weekday = (day: string): number => (new Date(utc(day)).getUTCDay() + 6) % 7;
export const weekStart = (day: string): string => addDays(day, -weekday(day));

/** Saat dilimindeki yerel günü (YYYY-MM-DD). */
export const dayIn = (tz: string, d: Date | string): string =>
  new Intl.DateTimeFormat('en-CA', { timeZone: tz, dateStyle: 'short' }).format(new Date(d));

/** Saat dilimindeki günün başlangıç anı (00:00 yerel). */
export const dayStart = zonedDayStart;

// ---------------------------------------------------------------- düzenlilik (B6)
export type CadenceInput = {
  today: string;
  pace: 'daily' | 'alternate';
  /** Gönderim gününden (gönderim saati esastır; denetimdeki bekleme sayılmaz) gelen günler; zamanlananlar dahil. */
  submissionDays: string[];
  /** Kesinti nedeniyle sayılmayan günler. */
  excluded: Set<string>;
  rules: Pick<StudioRules, 'weeklyBreak' | 'maxMissedDays'>;
};

export type CadenceResult = {
  cadence: Cadence | null;
  /** Dönem içinde boş kalan günler (ara hakkına ya da kaçırmaya sayılan). */
  missed: Set<string>;
  startsOn: string | null;
};

/**
 * Bir eserin düzenliliği. Bir gün, o gün (alternatif tempoda önceki gün de) gönderim varsa "kapsanmış"
 * sayılır; kapsanmayan ve kesinti olmayan gün boştur. Bugün henüz bitmediğinden boş sayılmaz.
 * Üst üste `maxMissedDays` boş gün eseri listeden çıkarır; haftalık ara hakkını aşan boş gün
 * süreklilik puanını düşürür (puanı hesaplamak dilim 8'dedir; burada yalnızca uyarı verilir).
 */
export function computeCadence(i: CadenceInput): CadenceResult {
  const pace = i.pace === 'alternate' ? 2 : 1;
  const subs = new Set(i.submissionDays);
  const past = i.submissionDays.filter((d) => d <= i.today).sort();
  const first = [...subs].sort()[0] ?? null;
  const missed = new Set<string>();
  if (!first)
    return {
      cadence: null,
      missed,
      startsOn: null,
    };
  const covered = (d: string) => {
    for (let k = 0; k < pace; k++) if (subs.has(addDays(d, -k))) return true;
    return false;
  };
  for (let d = first; d < i.today; d = addDays(d, 1))
    if (!covered(d) && !i.excluded.has(d)) missed.add(d);

  let streak = 0;
  for (let d = addDays(i.today, -1); d >= first; d = addDays(d, -1)) {
    if (i.excluded.has(d)) continue;
    if (covered(d)) break;
    streak++;
  }
  const ws = weekStart(i.today);
  let breakUsed = 0;
  for (const d of missed) if (d >= ws) breakUsed++;
  const last = past.at(-1) ?? null;
  return {
    cadence: {
      pace: i.pace,
      daysSinceLast: last ? diffDays(i.today, last) : null,
      daysLeft: Math.max(0, i.rules.maxMissedDays - streak),
      delisted: streak >= i.rules.maxMissedDays,
      breakLimit: i.rules.weeklyBreak,
      breakUsed,
      overBreak: breakUsed > i.rules.weeklyBreak,
    },
    missed,
    startsOn: first,
  };
}
