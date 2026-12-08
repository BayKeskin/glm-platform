/**
 * Okur katılımı kuralları. Değerler `seasons.rules` içinden okunur (yönetim ekranı K-05 değiştirir);
 * burada yalnızca anahtar eksikse kullanılan varsayılanlar durur.
 */
export type EngagementRules = {
  /** Okuma doğrulaması: bölümde en az bu kadar yüzde ilerlenmiş olmalı. */
  readMinScrollPct: number;
  /** Okuma doğrulaması: beklenen okuma süresinin en az bu oranı etkin süre olmalı. */
  readMinTimeRatio: number;
  /** Çok kısa bölümlerde de en az bu kadar saniye. */
  readMinSeconds: number;
  /** Oyu değiştirme süresi (saat). */
  voteChangeHours: number;
  /** 10-13 yaş "beğendim" oyunun ağırlığı. */
  voteChildWeight: number;
  /** Bu kadar oy bu kadar dakika içinde atılırsa "şüpheli" işaretlenir. */
  voteBurstCount: number;
  voteBurstMinutes: number;
  /** Aynı yorum (düzenlemeleriyle) saatte en çok bu kadar kez ön taramaya gider; fazlası moderatöre düşer. */
  commentScreensPerHour: number;
  /** Bir hesabın saatte açabileceği şikâyet sayısı (toplu şikâyet ve koruma kuyruğunu doldurmaya karşı). */
  reportsPerHour: number;
  /** Düzenli okur rozeti (D7): bir günün sayılması için gereken doğrulanmış okuma süresi (dakika). */
  badgeDayMinutes: number;
};

export const defaultEngagementRules: EngagementRules = {
  readMinScrollPct: 90,
  readMinTimeRatio: 0.35,
  readMinSeconds: 10,
  voteChangeHours: 24,
  voteChildWeight: 0.5,
  voteBurstCount: 8,
  voteBurstMinutes: 10,
  commentScreensPerHour: 3,
  reportsPerHour: 20,
  badgeDayMinutes: 10,
};

const keys: Record<keyof EngagementRules, string> = {
  readMinScrollPct: 'read_min_scroll_pct',
  readMinTimeRatio: 'read_min_time_ratio',
  readMinSeconds: 'read_min_seconds',
  voteChangeHours: 'vote_change_hours',
  voteChildWeight: 'vote_child_weight',
  voteBurstCount: 'vote_burst_count',
  voteBurstMinutes: 'vote_burst_minutes',
  commentScreensPerHour: 'comment_screens_per_hour',
  reportsPerHour: 'reports_per_hour',
  badgeDayMinutes: 'badge_day_minutes',
};

export function engagementRules(raw: unknown): EngagementRules {
  const src = (raw ?? {}) as Record<string, unknown>;
  const out = { ...defaultEngagementRules };
  for (const k of Object.keys(keys) as (keyof EngagementRules)[]) {
    const v = src[keys[k]];
    if (typeof v === 'number' && Number.isFinite(v) && v >= 0) out[k] = v;
  }
  return out;
}
