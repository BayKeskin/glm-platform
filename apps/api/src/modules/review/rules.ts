/**
 * Denetim kuralları. Süreler ve eşikler koda gömülmez: `seasons.rules` içinden okunur, anahtar yoksa
 * buradaki varsayılan kullanılır (docs/kararlar.md "Dilim 5"). Hedef ve sınır süreleri stüdyo kurallarında.
 */
export type ReviewRules = {
  /** Editör bu kadar dakika işlem yapmazsa kilit düşer. */
  lockMinutes: number;
  /** Kilit bu kadar dakikadan az kaldıysa editöre uyarı. */
  lockWarnMinutes: number;
  /** Başka eserle benzerlik: bu orandan sonra kırmızı. */
  similarityRed: number;
  similarityYellow: number;
  /** Yapay zekâ üretim ihtimali bu orandan sonra sarı (yalnızca işaret). */
  aiLikelihoodYellow: number;
  /** Sınıra bu kadar saat kala kuyrukta öne alınır. */
  nearDueHours: number;
  /** Yazım düzeltmesinde izin verilen en büyük değişiklik oranı (yüzde). */
  typoFixMaxChangePct: number;
  /** Aynı sezonda bu kadar retten sonra karar kendiliğinden kurula gider. */
  rejectsToBoard: number;
  /** Aynı bölümde bu kadar düzeltme isteğinden sonra kurula gider. */
  changeRequestsToBoard: number;
  /** Göstergeler: bekleyen sayısı ve hedefi tutturma oranı uyarı eşikleri. */
  metricsWaitingWarn: number;
  metricsTargetRateWarn: number;
  /** Yorum kuyruğu bu sayıya ulaşınca uyarı (Y-07). */
  commentQueueWarn: number;
  /** Aynı içeriğe bu kadar açık şikâyet gelince öncelik yükselir (C6). */
  reportPriorityCount: number;
  /** Şikâyet edenin reddedilmiş şikâyeti bu sayıya ulaşınca kötüye kullanım ipucu gösterilir. */
  reportAbuseDismissed: number;
};

const num = (v: unknown, d: number): number => (typeof v === 'number' && v >= 0 ? v : d);

export function reviewRules(raw: unknown): ReviewRules {
  const r = (raw ?? {}) as Record<string, unknown>;
  return {
    lockMinutes: num(r.review_lock_minutes, 60),
    lockWarnMinutes: num(r.review_lock_warn_minutes, 10),
    similarityRed: num(r.similarity_red, 0.5),
    similarityYellow: num(r.similarity_yellow, 0.25),
    aiLikelihoodYellow: num(r.ai_likelihood_yellow, 0.7),
    nearDueHours: num(r.review_near_due_hours, 4),
    typoFixMaxChangePct: num(r.typo_fix_max_change_pct, 3),
    rejectsToBoard: num(r.rejects_to_board, 3),
    changeRequestsToBoard: num(r.change_requests_to_board, 3),
    metricsWaitingWarn: num(r.metrics_waiting_warn, 50),
    metricsTargetRateWarn: num(r.metrics_target_rate_warn, 0.9),
    commentQueueWarn: num(r.comment_queue_warn, 50),
    reportPriorityCount: num(r.report_priority_count, 5),
    reportAbuseDismissed: num(r.report_abuse_dismissed, 3),
  };
}
