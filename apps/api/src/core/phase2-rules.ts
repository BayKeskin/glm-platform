/**
 * Faz 2 kuralları (dilim 11). Değerler `seasons.rules` içinden okunur (K-05); anahtar yoksa buradaki varsayılan
 * kullanılır. Anahtar adları ve varsayımlar docs/kararlar.md "Dilim 11"de.
 */
export type Phase2Rules = {
  /** B11 terfi önerisi: en az bu kadar tamamlanmış eser. */
  promotionMinCompleted: number;
  /** B11: en az bu kadar ödül ya da kısa liste. */
  promotionMinAwards: number;
  /** B10: bir sezonda en çok bu kadar başvuru (ret sonrası bir kez daha). */
  applicationsPerSeason: number;
  /** Y-13: karar için aynı yöndeki görüş sayısı. */
  applicationQuorum: number;
  /** E7: antoloji izni için yanıt süresi varsayılanı (gün). */
  anthologyResponseDays: number;
  /** B9: öğretmenin gönderdiği eserde veli onayı süresi (gün). */
  littlePenGuardianDays: number;
  /** C8: her hafta ikinci incelemeye alınan kararların yüzdesi. */
  secondReviewPct: number;
  /** C8: kısa okuma süresi eşiği (saniye) ve yeni editör süresi (gün); örneklemde ağırlıklıdır. */
  secondReviewShortReadSeconds: number;
  secondReviewNewEditorDays: number;
  /** F3: vardiya saatleri (programın saat diliminde, SS:DD). */
  shiftMorning: [string, string];
  shiftNoon: [string, string];
  shiftEvening: [string, string];
  /** F3: vardiyada bu kadar dakika işlem yoksa koordinatöre bildirim. */
  shiftNoShowMinutes: number;
  /** G1 (Faz 3): çevirmen bu kadar gün bölüm göndermezse üstlenme düşer. */
  translationLapseDays: number;
};

const num = (v: unknown, d: number) =>
  typeof v === 'number' && Number.isFinite(v) && v >= 0 ? v : d;
const span = (v: unknown, d: [string, string]): [string, string] =>
  Array.isArray(v) &&
  v.length === 2 &&
  v.every((x) => typeof x === 'string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(x))
    ? [v[0] as string, v[1] as string]
    : d;

export function phase2Rules(raw: unknown): Phase2Rules {
  const r = (raw ?? {}) as Record<string, unknown>;
  return {
    promotionMinCompleted: num(r.promotion_min_completed, 2),
    promotionMinAwards: num(r.promotion_min_awards, 1),
    applicationsPerSeason: num(r.applications_per_season, 2),
    applicationQuorum: Math.max(1, num(r.application_quorum, 2)),
    anthologyResponseDays: num(r.anthology_response_days, 30),
    littlePenGuardianDays: num(r.little_pen_guardian_days, 14),
    secondReviewPct: num(r.second_review_pct, 5),
    secondReviewShortReadSeconds: num(r.second_review_short_read_seconds, 120),
    secondReviewNewEditorDays: num(r.second_review_new_editor_days, 60),
    shiftMorning: span(r.shift_morning, ['08:00', '13:00']),
    shiftNoon: span(r.shift_noon, ['13:00', '18:00']),
    shiftEvening: span(r.shift_evening, ['18:00', '23:00']),
    shiftNoShowMinutes: num(r.shift_no_show_minutes, 30),
    translationLapseDays: Math.max(1, num(r.translation_lapse_days, 30)),
  };
}
