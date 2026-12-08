import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';
import { LevelCode } from '../taxonomy.js';
import { ReviewReport } from './review.js';

/**
 * Dilim 7: yayın paneli. Y-04, Y-05 (kurul), Y-06 (itiraz), Y-07 (yorum denetimi), Y-08 (şikâyet).
 * Yazarın kimliği yerine rumuz döner; kurul üyeleri birbirinin oyunu kendi oyunu kaydedilene dek görmez.
 */

// ------------------------------------------------------------------ Y-04, Y-05 kurul
export const BoardReason = z.enum([
  'religious_dispute',
  'borderline',
  'repeat_violation',
  'appeal',
  'second_review_mismatch',
  'other',
]);
export type BoardReason = z.infer<typeof BoardReason>;

/** Dosya türü: submission (yayın öncesi), appeal (itiraz), content (şikâyet üzerine yayındaki içerik). */
export const BoardKind = z.enum(['submission', 'appeal', 'content']);
export type BoardKind = z.infer<typeof BoardKind>;

export const BoardChoice = z.enum([
  'publish',
  'request_changes',
  'reject',
  'upheld',
  'overturned',
  'keep',
  'remove',
]);
export type BoardChoice = z.infer<typeof BoardChoice>;

export const BoardListQuery = z.object({
  reason: BoardReason.optional(),
  status: z.enum(['open', 'decided']).optional(),
});
export type BoardListQuery = z.infer<typeof BoardListQuery>;

export const BoardCaseItem = z.object({
  caseId: Uuid,
  kind: BoardKind,
  reason: BoardReason,
  urgent: z.boolean(),
  /** Eser adı ve bölüm; yoksa kısa bir açıklama. */
  subject: z.string(),
  openedAt: IsoDateTime,
  /** Acil dosyada 24 saatlik süre sonu; olağan dosyada null. */
  dueAt: IsoDateTime.nullable(),
  status: z.enum(['open', 'decided']),
  outcome: BoardChoice.nullable(),
  decidedAt: IsoDateTime.nullable(),
  votesCast: z.number().int(),
  votesNeeded: z.number().int(),
  /** Bu üye oy verdi mi (çekilen dosyalar listede zaten yoktur). */
  mineVoted: z.boolean(),
});
export type BoardCaseItem = z.infer<typeof BoardCaseItem>;

export const BoardList = z.object({
  /** Üye oy verebilir; koordinatör ve Üstad yalnızca izler. */
  canVote: z.boolean(),
  open: z.array(BoardCaseItem),
  archive: z.array(BoardCaseItem),
});
export type BoardList = z.infer<typeof BoardList>;

export const BoardOpinion = z.object({
  member: z.string(),
  vote: BoardChoice.nullable(),
  recused: z.boolean(),
  opinion: z.string().nullable(),
  guideExample: z.boolean(),
  guideText: z.string().nullable(),
  sanctionProposal: z.string().nullable(),
  mine: z.boolean(),
});
export type BoardOpinion = z.infer<typeof BoardOpinion>;

export const BoardCase = z.object({
  caseId: Uuid,
  kind: BoardKind,
  reason: BoardReason,
  urgent: z.boolean(),
  dueAt: IsoDateTime.nullable(),
  status: z.enum(['open', 'decided']),
  outcome: BoardChoice.nullable(),
  decidedAt: IsoDateTime.nullable(),
  subject: z.string(),
  penName: z.string().nullable(),
  level: LevelCode.nullable(),
  /** İlgili metin (yayın öncesi gönderim, itiraz ya da şikâyet konusu bölüm); yorumda yorumun metni. */
  text: z.string().nullable(),
  report: ReviewReport.nullable(),
  /** Editörün kararı: sonuç, yazara notu ve kurula notu. */
  editor: z
    .object({
      outcome: z.string(),
      reasonCode: z.string().nullable(),
      noteToAuthor: z.string().nullable(),
      boardNote: z.string().nullable(),
      decidedAt: IsoDateTime,
    })
    .nullable(),
  /** İtirazda: yazarın gerekçesi ve ek açıklaması. */
  appeal: z.object({ grounds: z.string(), extra: z.string().nullable() }).nullable(),
  /** Şikâyet dosyasında: şikâyet sayısı ve gerekçeleri. */
  reports: z.array(z.object({ reason: z.string(), detail: z.string().nullable() })),
  options: z.array(BoardChoice),
  canVote: z.boolean(),
  /** Oy verildikten sonra görünür; önce null. */
  opinions: z.array(BoardOpinion).nullable(),
  mine: BoardOpinion.nullable(),
  tally: z.array(z.object({ choice: BoardChoice, count: z.number().int() })),
  eligible: z.number().int(),
  needed: z.number().int(),
  /** Çoğunluk oluştu: kesinleştirilebilir. */
  canFinalize: z.boolean(),
  /** Üç farklı görüş: hangi kural uygulanır. */
  tiebreak: z.enum(['theology', 'pedagogy', 'default']).nullable(),
  /** Kesinleşecek sonuç (çoğunluk ya da belirleyici üye kuralı); henüz yoksa null. */
  leading: BoardChoice.nullable(),
  guide: z.array(z.object({ code: z.string(), title: z.string() })),
  similar: z.array(
    z.object({
      caseId: Uuid,
      subject: z.string(),
      outcome: BoardChoice.nullable(),
      decidedAt: IsoDateTime.nullable(),
    }),
  ),
});
export type BoardCase = z.infer<typeof BoardCase>;

export const BoardVoteBody = z.object({
  vote: BoardChoice,
  opinion: z.string().trim().min(3).max(2000),
  guideExample: z.boolean().default(false),
  guideText: z.string().trim().max(4000).nullable().default(null),
  sanctionProposal: z.string().trim().max(1000).nullable().default(null),
});
export type BoardVoteBody = z.infer<typeof BoardVoteBody>;

export const BoardRecuseBody = z.object({ reason: z.string().trim().min(3).max(500) });
export type BoardRecuseBody = z.infer<typeof BoardRecuseBody>;

export const BoardFinalizeBody = z.object({
  /** Ret ve düzeltmede yazara gidecek gerekçe; itiraz ve şikâyette ilgiliye gider. */
  noteToAuthor: z.string().trim().max(2000).nullable().default(null),
  reasonCode: z.string().trim().max(60).nullable().default(null),
});
export type BoardFinalizeBody = z.infer<typeof BoardFinalizeBody>;

export const BoardFinalizeResponse = z.object({ outcome: BoardChoice });
export type BoardFinalizeResponse = z.infer<typeof BoardFinalizeResponse>;

// ------------------------------------------------------------------ Y-06 itiraz
export const AppealSubject = z.enum(['review_decision', 'sanction']);
export type AppealSubject = z.infer<typeof AppealSubject>;

export const AppealResult = z.enum(['upheld', 'overturned', 'partially_overturned']);
export type AppealResult = z.infer<typeof AppealResult>;

export const AppealListItem = z.object({
  appealId: Uuid,
  subjectType: AppealSubject,
  title: z.string(),
  submittedAt: IsoDateTime,
  status: z.enum([
    'submitted',
    'under_review',
    'upheld',
    'overturned',
    'partially_overturned',
    'withdrawn',
    'rejected_late',
  ]),
});
export type AppealListItem = z.infer<typeof AppealListItem>;
export const AppealList = z.object({ items: z.array(AppealListItem) });
export type AppealList = z.infer<typeof AppealList>;

export const AppealReview = z.object({
  appealId: Uuid,
  subjectType: AppealSubject,
  status: AppealListItem.shape.status,
  submittedAt: IsoDateTime,
  title: z.string(),
  penName: z.string().nullable(),
  /** İtiraz edilen karar: sonuç, rehber maddesi, gerekçe ve karar tarihi. */
  decision: z.object({
    outcome: z.string(),
    reasonCode: z.string().nullable(),
    note: z.string().nullable(),
    decidedAt: IsoDateTime,
    byBoard: z.boolean(),
  }),
  grounds: z.string(),
  extra: z.string().nullable(),
  text: z.string().nullable(),
  report: ReviewReport.nullable(),
  result: z.object({ note: z.string(), decidedAt: IsoDateTime }).nullable(),
  /** Kurul ilk karar kurulsa itiraz kurula gidebilir mi (kurul kararı kurula aktarılmaz). */
  canEscalate: z.boolean(),
  /** İlk kararı veren incelemeyemez; ekran bu kişiye 403 döner, alan her zaman false. */
  closed: z.boolean(),
});
export type AppealReview = z.infer<typeof AppealReview>;

export const AppealResultBody = z.object({
  result: AppealResult,
  reason: z.string().trim().min(10).max(2000),
});
export type AppealResultBody = z.infer<typeof AppealResultBody>;

export const AppealEscalateBody = z.object({
  note: z.string().trim().max(1000).nullable().default(null),
});
export type AppealEscalateBody = z.infer<typeof AppealEscalateBody>;

// ------------------------------------------------------------------ Y-07 yorum denetimi
export const CommentRejectReason = z.enum([
  'personal_attack',
  'mockery',
  'faith_questioning',
  'personal_data',
  'age_inappropriate',
  'other',
]);
export type CommentRejectReason = z.infer<typeof CommentRejectReason>;

export const CommentQueueItem = z.object({
  commentId: Uuid,
  kind: z.enum(['comment', 'reply']),
  likedAspect: z.string().nullable(),
  improvableAspect: z.string().nullable(),
  replyBody: z.string().nullable(),
  workTitle: z.string(),
  partNo: z.number().int(),
  flag: z.enum(['green', 'yellow', 'red', 'unscanned']),
  commenter: z.string(),
  commenterMinor: z.boolean(),
  authorMinor: z.boolean(),
  /** Yorumcunun reddedilen ve kaldırılan yorumlarının sayısı. */
  priorViolations: z.number().int(),
  createdAt: IsoDateTime,
  /** Moderatörün gördüğü metnin sürümü; karar bu sürümle gönderilir. */
  version: z.number().int().min(1),
});
export type CommentQueueItem = z.infer<typeof CommentQueueItem>;

export const CommentQueue = z.object({
  size: z.number().int(),
  /** Kuyruk eşiği aştı. */
  backlog: z.boolean(),
  items: z.array(CommentQueueItem),
});
export type CommentQueue = z.infer<typeof CommentQueue>;

export const CommentDecisionBody = z
  .object({
    decision: z.enum(['publish', 'reject']),
    reason: CommentRejectReason.nullable().default(null),
    /** Kuyrukta görülen sürüm. Okur bu arada düzenlediyse karar uygulanmaz (409 `comment_edited`). */
    version: z.number().int().min(1),
  })
  .refine((b) => b.decision === 'publish' || b.reason !== null, {
    message: 'Reddederken neden seçilmelidir.',
    path: ['reason'],
  });
export type CommentDecisionBody = z.infer<typeof CommentDecisionBody>;

export const CommentBanBody = z.object({
  /** Gün sayısı; null süresiz. */
  days: z.number().int().min(1).max(3650).nullable(),
});
export type CommentBanBody = z.infer<typeof CommentBanBody>;

// ------------------------------------------------------------------ Y-08 şikâyet
export const ReportOutcome = z.enum([
  'dismissed',
  'removed',
  'changes_requested',
  'board',
  'legal',
]);
export type ReportOutcome = z.infer<typeof ReportOutcome>;

export const ReportSubjectType = z.enum(['part', 'comment', 'work', 'profile', 'critique']);
export type ReportSubjectType = z.infer<typeof ReportSubjectType>;

export const ReportQueueItem = z.object({
  subjectType: ReportSubjectType,
  subjectId: Uuid,
  reason: z.string(),
  /** Aynı içeriğe gelen açık şikâyetler birleştirilir. */
  count: z.number().int(),
  firstAt: IsoDateTime,
  priority: z.enum(['child_safety', 'high', 'normal']),
  subject: z.string(),
  excerpt: z.string().nullable(),
  /** İçeriği aç → Y-02; yayındaki bölümün gönderimi. */
  submissionId: Uuid.nullable(),
  details: z.array(z.string()),
  /** Şikâyet edenlerden birinin reddedilmiş şikâyet sayısı yüksekse (kötüye kullanım şüphesi). */
  abuseHint: z.object({ reporters: z.number().int(), dismissed: z.number().int() }).nullable(),
});
export type ReportQueueItem = z.infer<typeof ReportQueueItem>;

export const ReportQueue = z.object({ items: z.array(ReportQueueItem) });
export type ReportQueue = z.infer<typeof ReportQueue>;

export const ReportResolveBody = z.object({
  subjectType: ReportSubjectType,
  subjectId: Uuid,
  outcome: ReportOutcome,
  reason: z.string().trim().min(3).max(2000),
  replyToReporter: z.string().trim().max(500).nullable().default(null),
});
export type ReportResolveBody = z.infer<typeof ReportResolveBody>;
