/**
 * Koruma ve kayıt süreleri (F6, F7). Sezon kuralı olmayan, platform genelindeki değerlerdir;
 * sayı değişirse yalnızca burası değişir. (Yaş eşikleri `regions`, sezon süreleri `seasons.rules`'tadır.)
 */
export const protectionRules = {
  /** Acil koruma vakası bu sürede üstlenilmezse yedek sorumluya ve koordinatöre yükseltilir (F6). */
  escalationMinutes: 60,
  /** Veri talebinin son tarihine bu kadar gün kalınca uyarı verilir (F7). */
  dataWarnDays: 5,
  /** Denetim kaydı sayfa boyutu ve dışa aktarma tavanı. */
  auditPageSize: 50,
  auditExportMax: 10_000,
};
export const DAY_MS = 86_400_000;
