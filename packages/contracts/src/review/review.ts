import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';
import { PartStatus } from '../studio/studio.js';
import { GenreCode, LevelCode } from '../taxonomy.js';

/**
 * Dilim 5: yayın denetimi. Y-01, Y-02, Y-03, Y-10, Y-12 (editör ve yönetim) ile S-06, S-07 (yazar).
 * Yazara dönen yanıtlarda editörün kimliği ve yapay zekâ raporunun ham hâli bulunmaz.
 */

export const ScreeningFlag = z.enum(['green', 'yellow', 'red', 'unscanned']);
export type ScreeningFlag = z.infer<typeof ScreeningFlag>;

export const SubmissionKind = z.enum(['new', 'resubmission', 'typo_fix']);
export type SubmissionKind = z.infer<typeof SubmissionKind>;

export const Specialty = z.enum(['theology', 'pedagogy']);
export type Specialty = z.infer<typeof Specialty>;

export const FindingCategory = z.enum([
  'plagiarism',
  'obscenity',
  'violence',
  'insult',
  'hate',
  'personal_data',
  'scripture',
  'level_fit',
  'language',
  'ai_generated',
  'safeguarding',
  'rejected_resubmitted',
]);
export type FindingCategory = z.infer<typeof FindingCategory>;

export const Finding = z.object({
  category: FindingCategory,
  severity: z.enum(['info', 'low', 'medium', 'high']),
  /** Düz metindeki konum; bulunamadıysa null. */
  start: z.number().int().nullable(),
  end: z.number().int().nullable(),
  excerpt: z.string(),
  explanation: z.string(),
  /** Benzerlikte eşleşen pasaj (yan yana gösterilir). */
  match: z.object({ title: z.string().nullable(), excerpt: z.string() }).nullable(),
});
export type Finding = z.infer<typeof Finding>;

export const DiffOpSchema = z.object({ t: z.enum(['same', 'del', 'add']), text: z.string() });

// ------------------------------------------------------------------ Y-01 kuyruk
export const QueueQuery = z.object({
  language: z.string().optional(),
  level: LevelCode.optional(),
  genre: GenreCode.optional(),
  flag: ScreeningFlag.optional(),
  specialty: Specialty.optional(),
  kind: SubmissionKind.optional(),
});
export type QueueQuery = z.infer<typeof QueueQuery>;

export const QueueItem = z.object({
  submissionId: Uuid,
  workTitle: z.string(),
  partNo: z.number().int(),
  genre: GenreCode,
  level: LevelCode,
  language: z.string(),
  words: z.number().int(),
  flag: ScreeningFlag,
  specialty: Specialty.nullable(),
  kind: SubmissionKind,
  /** Yazarın rumuzu; kimlik görünmez. */
  penName: z.string(),
  submittedAt: IsoDateTime,
  targetAt: IsoDateTime,
  dueAt: IsoDateTime,
  /** Hedef geçti (sarı). */
  pastTarget: z.boolean(),
  /** Sınır geçti ya da 4 saatten az kaldı. */
  nearDue: z.boolean(),
  mine: z.boolean(),
  /** Kilit bu editörde: kalan dakika (yalnızca mine). */
  lockMinutesLeft: z.number().int().nullable(),
});
export type QueueItem = z.infer<typeof QueueItem>;

export const QueuePage = z.object({
  /** Yeni Yayın Rehberi sürümü okunmadıysa true: kuyruk kilitli. */
  guideLocked: z.boolean(),
  stats: z.object({
    size: z.number().int(),
    nearDue: z.number().int(),
    mine: z.number().int(),
  }),
  items: z.array(QueueItem),
});
export type QueuePage = z.infer<typeof QueuePage>;

export const TakeResponse = z.object({ submissionId: Uuid.nullable() });
export type TakeResponse = z.infer<typeof TakeResponse>;

// ------------------------------------------------------------------ Y-02 inceleme
export const ScriptureCheck = z.object({
  ref: z.string().nullable(),
  quoted: z.string(),
  status: z.enum(['matched', 'text_differs', 'unverified']),
});
export type ScriptureCheck = z.infer<typeof ScriptureCheck>;

export const ReviewReport = z.object({
  flag: ScreeningFlag,
  note: z.string().nullable(),
  findings: z.array(Finding),
  similarityMax: z.number().nullable(),
  /** Yalnızca inceleme işareti; karar değildir. */
  aiLikelihood: z.number().nullable(),
  suggestedLevel: LevelCode.nullable(),
  scripture: z.array(ScriptureCheck),
});
export type ReviewReport = z.infer<typeof ReviewReport>;

export const Passage = z.object({
  id: Uuid,
  start: z.number().int(),
  end: z.number().int(),
  excerpt: z.string(),
  note: z.string().nullable(),
});
export type Passage = z.infer<typeof Passage>;

export const PassagesBody = z.object({
  passages: z
    .array(
      z.object({
        start: z.number().int().min(0),
        end: z.number().int().min(1),
        note: z.string().trim().max(500).nullable().default(null),
      }),
    )
    .max(50),
});
export type PassagesBody = z.infer<typeof PassagesBody>;

export const ReviewSubmission = z.object({
  submissionId: Uuid,
  status: z.enum(['queued_review', 'in_review', 'at_board', 'decided', 'cancelled']),
  /** Bu editörde mi: değilse ekran salt okunur ve "İncelemeye al" gösterir. */
  mine: z.boolean(),
  kind: SubmissionKind,
  workId: Uuid,
  workTitle: z.string(),
  /**
   * Bu bölüm yayımlanınca okura görünecek tanıtım. `synopsisNew`: ilk yayın (ad ve tanıtım ilk kez
   * okura çıkar) ya da yazarın yayından sonra değiştirdiği tanıtım; editör bölümle birlikte denetler.
   */
  synopsis: z.string().nullable(),
  synopsisNew: z.boolean(),
  penName: z.string(),
  partNo: z.number().int(),
  partTitle: z.string().nullable(),
  genre: GenreCode,
  level: LevelCode,
  language: z.string(),
  words: z.number().int(),
  specialty: Specialty.nullable(),
  /** Yazım düzeltmesinde null: yalnızca fark gösterilir. */
  text: z.string().nullable(),
  /** Yeniden gönderimde önceki sürümle, yazım düzeltmesinde yayındaki sürümle fark. */
  diff: z.array(DiffOpSchema).nullable(),
  report: ReviewReport.nullable(),
  passages: z.array(Passage),
  ai: z.object({
    none: z.boolean(),
    spellcheck: z.boolean(),
    ideation: z.boolean(),
    other: z.boolean(),
    detail: z.string().nullable(),
  }),
  previousParts: z.array(
    z.object({ partNo: z.number().int(), title: z.string().nullable(), status: PartStatus }),
  ),
  authorHistory: z.array(
    z.object({
      workTitle: z.string(),
      partNo: z.number().int(),
      outcome: z.enum(['publish', 'request_changes', 'change_level', 'reject', 'escalate']),
      decidedAt: IsoDateTime,
    }),
  ),
  submittedAt: IsoDateTime,
  targetAt: IsoDateTime,
  dueAt: IsoDateTime,
  lock: z.object({ minutesLeft: z.number().int(), warn: z.boolean() }).nullable(),
  /** Karar düğmesi: metnin sonuna gelindi mi. */
  readEnded: z.boolean(),
});
export type ReviewSubmission = z.infer<typeof ReviewSubmission>;

export const HandoffBody = z.object({ reason: z.string().trim().min(3).max(500) });
export type HandoffBody = z.infer<typeof HandoffBody>;

export const SafeguardingNoticeBody = z.object({
  concern: z.enum(['abuse', 'self_harm', 'bullying', 'grooming', 'other']),
  severity: z.enum(['low', 'medium', 'high', 'urgent']),
  note: z.string().trim().min(3).max(1000),
});
export type SafeguardingNoticeBody = z.infer<typeof SafeguardingNoticeBody>;

// ------------------------------------------------------------------ Y-03 karar
export const Outcome = z.enum(['publish', 'request_changes', 'change_level', 'reject', 'escalate']);
export type Outcome = z.infer<typeof Outcome>;

export const EscalateReason = z.enum([
  'religious_dispute',
  'borderline',
  'repeat_violation',
  'other',
]);
export type EscalateReason = z.infer<typeof EscalateReason>;

export const DecisionContext = z.object({
  submissionId: Uuid,
  kind: SubmissionKind,
  workTitle: z.string(),
  partNo: z.number().int(),
  level: LevelCode,
  /** Seçilebilen kararlar (yazım düzeltmesinde yalnızca yayınla ve reddet). */
  outcomes: z.array(Outcome),
  levels: z.array(z.object({ code: LevelCode, open: z.boolean() })),
  guide: z.array(z.object({ code: z.string(), title: z.string() })),
  /** Bu yazarın bu sezondaki ret sayısı. */
  rejectsInSeason: z.number().int(),
  /** Bu bölüm için verilmiş düzeltme isteği sayısı. */
  changeRequests: z.number().int(),
  /** Üçüncü ret ya da üçüncü düzeltme isteğinde karar kurula gider. */
  willEscalate: z.boolean(),
  readEnded: z.boolean(),
});
export type DecisionContext = z.infer<typeof DecisionContext>;

const Text = (max: number) => z.string().trim().min(1).max(max);

export const DecisionBody = z
  .object({
    outcome: Outcome,
    /** Yayın Rehberi maddesi (düzeltme ve ret için zorunlu). */
    reasonCode: z.string().trim().min(1).max(40).optional(),
    noteToAuthor: Text(2000).optional(),
    newLevel: LevelCode.optional(),
    levelReason: Text(1000).optional(),
    escalateReason: EscalateReason.optional(),
    urgent: z.boolean().default(false),
    boardNote: Text(2000).optional(),
    internalNote: z.string().trim().max(2000).optional(),
  })
  .superRefine((b, ctx) => {
    const need = (key: keyof typeof b, msg = 'Bu alan zorunlu.') => {
      if (b[key] === undefined || b[key] === '')
        ctx.addIssue({ code: 'custom', path: [key], message: msg });
    };
    if (b.outcome === 'request_changes' || b.outcome === 'reject') {
      need('reasonCode', 'Yayın Rehberi maddesini seçin.');
      need('noteToAuthor', 'Yazara not yazın.');
    }
    if (b.outcome === 'change_level') {
      need('newLevel', 'Yeni düzeyi seçin.');
      need('levelReason', 'Gerekçeyi yazın.');
    }
    if (b.outcome === 'escalate') {
      need('escalateReason', 'Nedeni seçin.');
      need('boardNote', 'Kurula not yazın.');
    }
  });
export type DecisionBody = z.infer<typeof DecisionBody>;

export const DecisionResponse = z.object({
  /** Kaydedilen karar; üçüncü retteki otomatik kurul aktarımında 'escalate'. */
  outcome: Outcome,
  escalatedAutomatically: z.boolean(),
});
export type DecisionResponse = z.infer<typeof DecisionResponse>;

// ------------------------------------------------------------------ Y-10 Yayın Rehberi
export const GuideSection = z.enum(['general', 'level', 'scripture', 'sacred_figures', 'decision']);
export type GuideSection = z.infer<typeof GuideSection>;

export const GuideEntry = z.object({
  id: Uuid,
  code: z.string(),
  section: GuideSection,
  title: z.string(),
  body: z.string(),
  examples: z.array(z.string()),
  version: z.number().int(),
  effectiveFrom: IsoDateTime,
});
export type GuideEntry = z.infer<typeof GuideEntry>;

export const GuidePage = z.object({
  /** Rehberin yürürlükteki sürümü (en yüksek madde sürümü). */
  version: z.number().int(),
  acknowledged: z.boolean(),
  canEdit: z.boolean(),
  /** Editör rolü var: onay düğmesi gösterilir. */
  isEditor: z.boolean(),
  entries: z.array(GuideEntry),
  history: z.array(
    z.object({
      code: z.string(),
      title: z.string(),
      version: z.number().int(),
      effectiveFrom: IsoDateTime,
    }),
  ),
  /** Sezon içindeyiz: ilke değişikliği sonraki sezondan geçerli olur. */
  inSeason: z.boolean(),
});
export type GuidePage = z.infer<typeof GuidePage>;

export const GuideQuery = z.object({ q: z.string().trim().max(100).optional() });
export type GuideQuery = z.infer<typeof GuideQuery>;

export const GuideEntryBody = z.object({
  code: z
    .string()
    .trim()
    .regex(/^[A-Z]{2,4}-\d+(\.\d+)?$/, 'Kod "YR-4.2" biçiminde olmalı.'),
  section: GuideSection,
  title: Text(200),
  body: Text(8000),
  examples: z.array(Text(1000)).max(20).default([]),
  /** Yalnızca açıklayıcı örnek eklenir; ilke değişmez (sezon içinde de serbest). */
  explanatory: z.boolean().default(false),
});
export type GuideEntryBody = z.infer<typeof GuideEntryBody>;

// ------------------------------------------------------------------ Y-12 göstergeler
export const MetricsQuery = z.object({
  from: z.iso.date().optional(),
  to: z.iso.date().optional(),
  language: z.string().optional(),
  level: LevelCode.optional(),
});
export type MetricsQuery = z.infer<typeof MetricsQuery>;

export const Metrics = z.object({
  from: z.iso.date(),
  to: z.iso.date(),
  waiting: z.number().int(),
  avgWaitMinutes: z.number().nullable(),
  maxWaitMinutes: z.number().nullable(),
  /** Hedef süre içinde karara bağlananların oranı (0-1). */
  targetRate: z.number().nullable(),
  overDue: z.number().int(),
  nearDue: z.number().int(),
  perDay: z.array(z.object({ day: z.string(), count: z.number().int() })),
  decisions: z.object({
    publish: z.number().int(),
    request_changes: z.number().int(),
    change_level: z.number().int(),
    reject: z.number().int(),
    escalate: z.number().int(),
  }),
  perEditor: z.array(
    z.object({
      editor: z.string(),
      decisions: z.number().int(),
      avgReadMinutes: z.number().nullable(),
    }),
  ),
  /** Tarama işareti ile editör kararının uyumu: yeşilde yayın, kırmızıda ret/kurul oranı (0-1). */
  flagAgreement: z.number().nullable(),
  commentQueue: z.number().int(),
  /** İkinci inceleme Faz 2'dedir. */
  secondReviewMismatch: z.number().nullable(),
  thresholds: z.object({
    waitingWarn: z.boolean(),
    overDueWarn: z.boolean(),
    targetWarn: z.boolean(),
  }),
});
export type Metrics = z.infer<typeof Metrics>;

// ------------------------------------------------------------------ S-06 denetim durumu (yazar)
export const ReviewStage = z.enum(['sent', 'screening', 'review', 'decided']);
export type ReviewStage = z.infer<typeof ReviewStage>;

export const AuthorReviewStatus = z.object({
  workId: Uuid,
  workTitle: z.string(),
  partNo: z.number().int(),
  partTitle: z.string().nullable(),
  partStatus: PartStatus,
  kind: SubmissionKind,
  stage: ReviewStage,
  submittedAt: IsoDateTime,
  /** Tahmini karar zamanı (hedef süre); kurulda null. */
  estimatedAt: IsoDateTime.nullable(),
  /** Sınır süre aşıldı: özür ve "gönderim saatiniz korunuyor" notu. */
  overdue: z.boolean(),
  atBoard: z.boolean(),
  decision: z
    .object({
      decisionId: Uuid,
      outcome: Outcome,
      decidedAt: IsoDateTime,
      note: z.string().nullable(),
      guide: z.object({ code: z.string(), title: z.string() }).nullable(),
      newLevel: LevelCode.nullable(),
      levelReason: z.string().nullable(),
      publishedAt: IsoDateTime.nullable(),
    })
    .nullable(),
  passages: z.array(z.object({ excerpt: z.string(), note: z.string().nullable() })),
  /** İtiraz için son gün; itiraz edilebilir karar yoksa null. */
  appealUntil: IsoDateTime.nullable(),
  typoFixUntil: IsoDateTime.nullable(),
  canWithdraw: z.boolean(),
  canResubmit: z.boolean(),
});
export type AuthorReviewStatus = z.infer<typeof AuthorReviewStatus>;

// ------------------------------------------------------------------ S-07 yazım düzeltmesi
export const TypoFixBlocker = z.enum([
  'not_published',
  'expired',
  'pending',
  'already_used',
  'suspended',
]);
export type TypoFixBlocker = z.infer<typeof TypoFixBlocker>;

export const TypoFixState = z.object({
  workId: Uuid,
  workTitle: z.string(),
  partNo: z.number().int(),
  /** Yayımlanmış metnin düzenlenebilir düz yazı biçimi (editördeki biçim). */
  publishedText: z.string(),
  until: IsoDateTime.nullable(),
  /** Gönderilebilecek en büyük değişiklik oranı (yüzde). */
  maxChangePct: z.number(),
  blocker: TypoFixBlocker.nullable(),
  /** Reddedildiyse editörün gerekçesi. */
  rejectedNote: z.string().nullable(),
});
export type TypoFixState = z.infer<typeof TypoFixState>;

export const TypoFixBody = z.object({ text: z.string().min(1).max(200_000) });
export type TypoFixBody = z.infer<typeof TypoFixBody>;
