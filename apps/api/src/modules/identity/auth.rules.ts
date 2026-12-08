/** Giriş ve doğrulama sabitleri: tek yerde. Bölgeye bağlı yaş eşikleri veritabanındadır (regions), burada değil. */
export const rules = {
  codeTtlMs: 10 * 60_000,
  codeMaxAttempts: 5,
  resendWaitMs: 60_000,
  /** Aynı adrese aynı amaçla bir saatte en çok bu kadar kod (SMS/e-posta yağdırma ve ikinci adımı kaba kuvvetle deneme sınırı). */
  challengeMaxPerWindow: 5,
  challengeWindowMs: 60 * 60_000,
  resetLinkTtlMs: 30 * 60_000,
  sessionTtlMs: 30 * 24 * 3_600_000,
  /** Hatalı girişte bekleme: ilk 5 hatadan sonra 30 sn, her yeni hatada iki katı; en çok 15 dk. */
  loginFreeFailures: 5,
  loginBaseWaitMs: 30_000,
  loginMaxWaitMs: 15 * 60_000,
  loginWindowMs: 60 * 60_000,
  /** Rumuz değişikliği (Varsayım): sezon dışında yılda bir. */
  penNameChangeIntervalDays: 365,
  /** Çocuk hesabında sessiz saatler varsayılan olarak dolu gelir (Varsayım). */
  childQuietFrom: '22:00',
  childQuietTo: '08:00',
} as const;
