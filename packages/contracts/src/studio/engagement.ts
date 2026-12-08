import { z } from 'zod';
import { IsoDate, IsoDateTime, Uuid } from '../common.js';

/**
 * Dilim 7: yazar tarafı. S-09 istatistik, S-10 yorumlar ve yanıt, S-11 itiraz formu, S-15 geri çekme.
 * Kimin oy verdiği ya da hangi okurun okuduğu hiçbir yanıtta yer almaz.
 */

// ------------------------------------------------------------------ S-09 istatistik
export const StatsQuery = z.object({ from: IsoDate.optional(), to: IsoDate.optional() });
export type StatsQuery = z.infer<typeof StatsQuery>;

const Avg = z.number().nullable();

export const PartStats = z.object({
  partNo: z.number().int(),
  title: z.string().nullable(),
  verifiedReaders: z.number().int(),
  /** Okumaya başlayanlardan sonuna kadar okuyanların oranı (0-1); başlayan yoksa null. */
  completionRate: z.number().nullable(),
  /** Önceki bölümü okuyanlardan bu bölümü de okuyanların oranı; ilk bölümde null. */
  continuationRate: z.number().nullable(),
  votes: z.number().int(),
  /** En az oy sayısının altında null. */
  theme: Avg,
  thought: Avg,
  recommend: Avg,
});
export type PartStats = z.infer<typeof PartStats>;

export const WorkStats = z.object({
  workId: Uuid,
  title: z.string(),
  from: IsoDate,
  to: IsoDate,
  followers: z.number().int(),
  verifiedReaders: z.number().int(),
  completionRate: z.number().nullable(),
  continuationRate: z.number().nullable(),
  votes: z.number().int(),
  minVotes: z.number().int(),
  theme: Avg,
  thought: Avg,
  recommend: Avg,
  parts: z.array(PartStats),
  /** Günlük puanın dört bileşeni (sıralama işi çalıştıkça dolar). */
  scores: z.array(
    z.object({
      date: IsoDate,
      read: z.number(),
      vote: z.number(),
      continuation: z.number(),
      consistency: z.number(),
      total: z.number(),
    }),
  ),
  lists: z.array(z.object({ date: IsoDate, kind: z.string(), rank: z.number().int() })),
  invalidVotes: z.object({
    count: z.number().int(),
    /** İtiraz bağlantısı için yaptırım kimliği; yoksa null. */
    sanctionId: Uuid.nullable(),
  }),
});
export type WorkStats = z.infer<typeof WorkStats>;

// ------------------------------------------------------------------ S-10 yorumlar
export const REPLY_MAX = 500;

export const AuthorCommentsQuery = z.object({ workId: Uuid.optional() });
export type AuthorCommentsQuery = z.infer<typeof AuthorCommentsQuery>;

export const AuthorComment = z.object({
  id: Uuid,
  likedAspect: z.string().nullable(),
  improvableAspect: z.string().nullable(),
  commenter: z.string(),
  createdAt: IsoDateTime,
  reply: z
    .object({ body: z.string(), status: z.enum(['published', 'pending', 'rejected']) })
    .nullable(),
});
export type AuthorComment = z.infer<typeof AuthorComment>;

export const AuthorComments = z.object({
  works: z.array(z.object({ workId: Uuid, title: z.string() })),
  workId: Uuid.nullable(),
  unanswered: z.number().int(),
  parts: z.array(
    z.object({
      partNo: z.number().int(),
      title: z.string().nullable(),
      comments: z.array(AuthorComment),
    }),
  ),
});
export type AuthorComments = z.infer<typeof AuthorComments>;

export const ReplyBody = z.object({ body: z.string().trim().min(1).max(REPLY_MAX) });
export type ReplyBody = z.infer<typeof ReplyBody>;

// ------------------------------------------------------------------ S-11 itiraz formu
export const APPEAL_MIN = 50;

export const AppealState = z.enum([
  'open',
  'closed_late',
  'filed',
  'resolved',
  'withdrawn',
  'not_appealable',
]);
export type AppealState = z.infer<typeof AppealState>;

export const AppealForm = z.object({
  /** Karar ya da yaptırım kimliği (bağlantıdaki kimlik). */
  subjectId: Uuid,
  /** work_result: eser kimliği (S-13'ten gelen sonuç itirazı). */
  subjectType: z.enum(['review_decision', 'sanction', 'work_result']),
  state: AppealState,
  title: z.string(),
  outcome: z.string(),
  reasonTitle: z.string().nullable(),
  note: z.string().nullable(),
  decidedAt: IsoDateTime,
  deadlineAt: IsoDateTime,
  daysLeft: z.number().int(),
  workId: Uuid.nullable(),
  partNo: z.number().int().nullable(),
  /** Gönderilmiş itirazın metni ve sonucu. */
  filed: z
    .object({
      grounds: z.string(),
      extra: z.string().nullable(),
      submittedAt: IsoDateTime,
      resultStatus: z.string().nullable(),
      resultNote: z.string().nullable(),
    })
    .nullable(),
});
export type AppealForm = z.infer<typeof AppealForm>;

export const AppealBody = z.object({
  grounds: z.string().trim().min(APPEAL_MIN).max(4000),
  extra: z.string().trim().max(4000).nullable().default(null),
});
export type AppealBody = z.infer<typeof AppealBody>;

// ------------------------------------------------------------------ S-15 geri çekme
export const RetireContext = z.object({
  workId: Uuid,
  title: z.string(),
  /** Hakem değerlendirmesi sürüyor: ek uyarı. */
  judging: z.boolean(),
  /** Ödüllü eserde ödül kaydı ilan sayfasında kalır. */
  awarded: z.boolean(),
  /** Yazım dönemi bitti: geri çekme anında olmaz, kaldırma talebi olarak işlenir. */
  requestOnly: z.boolean(),
  alreadyGone: z.boolean(),
});
export type RetireContext = z.infer<typeof RetireContext>;

export const RetireBody = z.object({
  reason: z.string().trim().max(1000).nullable().default(null),
  titleConfirm: z.string().trim().min(1).max(300),
  password: z.string().min(1).max(200),
});
export type RetireBody = z.infer<typeof RetireBody>;

export const RetireResponse = z.object({ mode: z.enum(['withdrawn', 'requested']) });
export type RetireResponse = z.infer<typeof RetireResponse>;
