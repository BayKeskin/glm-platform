/**
 * Veli onayı ve veri talebi sabitleri. Yaş eşikleri bölgede (`regions`), günlük okuma sınırı bölgede ve
 * veli ayarında tutulur; burada yalnızca davetin ve talebin süreleri vardır (docs/akislar/A.md).
 */
export const guardianRules = {
  /** Davet 14. günde dolar (A2, Varsayım). */
  inviteDays: 14,
  /** Hatırlatma günleri: 3. ve 7. gün. */
  reminderDays: [3, 7],
  resendWaitMs: 60_000,
  /** Çocuk saatte en çok bu kadar davet gönderebilir (adres değişikliği ve yeniden gönderme dahil;
   * hatırlatmalar sayılmaz). */
  invitesPerHour: 5,
  /** Veli reddettikten sonra çocuk bilgilendirmeyi görmezse hesap bu kadar gün sonra kapanır. */
  rejectedCloseDays: 3,
  /** Veli onayı bekleyen talebin yanıt süresi (V-03: süresi geçen "yanıtsız" sayılır, izin yok). */
  requestDays: 14,
  /** Veri talebi yasal süresi ve silmede bekleme süresi (A5, Varsayım: 30 gün). */
  dataDueDays: 30,
  eraseWaitDays: 30,
} as const;

export const DAY_MS = 86_400_000;
