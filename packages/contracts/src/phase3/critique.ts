import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';

/**
 * Dilim 12 (Faz 3), G4 eleştirmen yazısı. Eleştirmen sonucu ilan edilmiş (ya da yarışma dışı) tamamlanmış bir eser
 * hakkında yazar; yazı editör denetiminden geçer, imzalı yayımlanır; eser yazarının tek bir yanıt hakkı vardır.
 */

export const CritiqueStatus = z.enum(['draft', 'in_review', 'published', 'rejected', 'removed']);
export type CritiqueStatus = z.infer<typeof CritiqueStatus>;

export const CritiqueBody = z.object({
  workId: Uuid,
  title: z.string().trim().min(3).max(200),
  body: z.string().trim().min(100).max(20_000),
});
export type CritiqueBody = z.infer<typeof CritiqueBody>;
export const CritiqueEditBody = CritiqueBody.omit({ workId: true });
export type CritiqueEditBody = z.infer<typeof CritiqueEditBody>;

export const CritiqueReplyBody = z.object({ body: z.string().trim().min(5).max(3_000) });
export type CritiqueReplyBody = z.infer<typeof CritiqueReplyBody>;

export const CritiqueDecisionBody = z.object({
  decision: z.enum(['publish', 'reject']),
  note: z.string().trim().max(1_000).nullable().default(null),
});
export type CritiqueDecisionBody = z.infer<typeof CritiqueDecisionBody>;

export const CritiqueRow = z.object({
  id: Uuid,
  workId: Uuid,
  workTitle: z.string(),
  title: z.string(),
  body: z.string(),
  status: CritiqueStatus,
  reviewNote: z.string().nullable(),
  replyBody: z.string().nullable(),
  updatedAt: IsoDateTime,
});
export type CritiqueRow = z.infer<typeof CritiqueRow>;

export const CritiqueDesk = z.object({
  /** Eleştirmen görevi yoksa 403 döner; bu yüzden burada yalnızca görevli görünümü vardır. */
  mine: z.array(CritiqueRow),
  eligible: z.array(z.object({ workId: Uuid, title: z.string(), penName: z.string() })),
});
export type CritiqueDesk = z.infer<typeof CritiqueDesk>;

export const CritiqueQueue = z.object({
  items: z.array(
    z.object({
      id: Uuid,
      workTitle: z.string(),
      critic: z.string(),
      title: z.string(),
      body: z.string(),
      submittedAt: IsoDateTime.nullable(),
    }),
  ),
});
export type CritiqueQueue = z.infer<typeof CritiqueQueue>;

/** O-05 eleştiriler sekmesi. */
export const WorkCritiques = z.object({
  items: z.array(
    z.object({
      id: Uuid,
      title: z.string(),
      body: z.string(),
      criticPenName: z.string(),
      publishedAt: IsoDateTime.nullable(),
      replyBody: z.string().nullable(),
      repliedAt: IsoDateTime.nullable(),
      /** Yanıt hakkı: yalnızca eserin yazarı ve henüz yanıtlamadıysa. */
      canReply: z.boolean(),
    }),
  ),
});
export type WorkCritiques = z.infer<typeof WorkCritiques>;
