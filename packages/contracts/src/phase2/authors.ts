import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';

/**
 * Dilim 11 (Faz 2), yazar tarafı: S-12 Yazarlar Bölümü ve terfi başvurusu (B10, B11), Y-13 başvuru
 * değerlendirme, S-14 antoloji izni ve K-11'deki antoloji seçimi (E7).
 */

export const CraftRank = z.enum(['candidate', 'producer', 'master']);
export type CraftRank = z.infer<typeof CraftRank>;
export const ApplicationStatus = z.enum([
  'submitted',
  'under_review',
  'approved',
  'rejected',
  'withdrawn',
]);
export type ApplicationStatus = z.infer<typeof ApplicationStatus>;

export const Publication = z.object({
  name: z.string().trim().min(2).max(200),
  place: z.string().trim().min(2).max(200),
  year: z.number().int().min(1950).max(2100),
});
export type Publication = z.infer<typeof Publication>;

// ------------------------------------------------------------------ S-12
export const PromotionCriterion = z.object({
  key: z.enum(['completed_works', 'award_or_shortlist', 'clean_record']),
  met: z.boolean(),
  /** Sayı içeren kısa açıklama değeri (ör. tamamlanan eser sayısı). */
  value: z.number().int(),
  required: z.number().int(),
});
export const ApplicationPage = z.object({
  adult: z.boolean(),
  openApplicationId: Uuid.nullable(),
  /** Bu sezon ret sonrası ikinci başvuru da yapıldıysa yeni başvuru kapalı (Varsayım, B10). */
  seasonLimitReached: z.boolean(),
  crafts: z.array(
    z.object({
      code: z.string(),
      name: z.string(),
      rank: CraftRank.nullable(),
      rankTitle: z.string().nullable(),
      validUntil: IsoDateTime.nullable(),
      /** Bir sonraki basamak: Yazarlar Bölümü (producer) ya da Usta (master). Üstad başvuruyla olunmaz. */
      target: CraftRank.nullable(),
      criteria: z.array(PromotionCriterion),
      /** Önceki yıl kuralları ihlal etmemiş yazara tek adımlı yenileme. */
      renewalOffered: z.boolean(),
    }),
  ),
  history: z.array(
    z.object({
      id: Uuid,
      craftName: z.string(),
      targetRank: CraftRank,
      renewal: z.boolean(),
      status: ApplicationStatus,
      createdAt: IsoDateTime,
      decidedAt: IsoDateTime.nullable(),
      note: z.string().nullable(),
    }),
  ),
});
export type ApplicationPage = z.infer<typeof ApplicationPage>;

const countWords = (s: string) => s.trim().split(/\s+/).filter(Boolean).length;
export const RESUME_MAX_WORDS = 300;

export const ApplyBody = z
  .object({
    craft: z.string().min(2).max(40),
    target: z.enum(['producer', 'master']),
    renewal: z.boolean(),
    resume: z.string().trim().max(4000).nullable(),
    publications: z.array(Publication).max(10),
    sample: z.string().trim().max(60_000).nullable(),
    truth: z.literal(true),
  })
  .superRefine((b, ctx) => {
    if (b.renewal) return;
    if (!b.resume || countWords(b.resume) < 20)
      ctx.addIssue({
        code: 'custom',
        path: ['resume'],
        message: 'Özgeçmiş en az 20 kelime olmalı.',
      });
    else if (countWords(b.resume) > RESUME_MAX_WORDS)
      ctx.addIssue({
        code: 'custom',
        path: ['resume'],
        message: `Özgeçmiş en fazla ${RESUME_MAX_WORDS} kelime olabilir.`,
      });
    if (!b.publications.length)
      ctx.addIssue({
        code: 'custom',
        path: ['publications'],
        message: 'En az bir yayın ya da eğitim bilgisi girin.',
      });
    if (!b.sample || countWords(b.sample) < 100)
      ctx.addIssue({
        code: 'custom',
        path: ['sample'],
        message: 'Örnek metin en az 100 kelime olmalı.',
      });
  });
export type ApplyBody = z.infer<typeof ApplyBody>;

export const ApplyResponse = z.object({ applicationId: Uuid });
export type ApplyResponse = z.infer<typeof ApplyResponse>;

// ------------------------------------------------------------------ Y-13
export const ApplicationReviewItem = z.object({
  id: Uuid,
  craftName: z.string(),
  targetRank: CraftRank,
  renewal: z.boolean(),
  penName: z.string(),
  createdAt: IsoDateTime,
  resume: z.string().nullable(),
  publications: z.array(Publication),
  sample: z.string().nullable(),
  history: z.object({
    completedWorks: z.number().int(),
    awards: z.number().int(),
    sanctions: z.number().int(),
    /** Yenilemede yalnızca önceki yılın özeti. */
    lastYear: z
      .object({ works: z.number().int(), completed: z.number().int(), sanctions: z.number().int() })
      .nullable(),
  }),
  /** Diğer üyelerin görüşleri, üye kendi görüşünü yazdıktan sonra açılır. */
  opinions: z.array(
    z.object({
      penName: z.string(),
      verdict: z.enum(['approve', 'reject']).nullable(),
      note: z.string().nullable(),
      recused: z.boolean(),
      mine: z.boolean(),
    }),
  ),
  mineDone: z.boolean(),
});
export type ApplicationReviewItem = z.infer<typeof ApplicationReviewItem>;

export const ApplicationsBoard = z.object({
  quorum: z.number().int(),
  items: z.array(ApplicationReviewItem),
});
export type ApplicationsBoard = z.infer<typeof ApplicationsBoard>;

export const ApplicationVerdictBody = z
  .object({
    verdict: z.enum(['approve', 'reject']),
    note: z.string().trim().max(2000).nullable(),
  })
  .refine((b) => b.verdict === 'approve' || (b.note && b.note.length >= 10), {
    path: ['note'],
    message: 'Ret gerekçesi en az 10 karakter olmalı; başvurana iletilir.',
  });
export type ApplicationVerdictBody = z.infer<typeof ApplicationVerdictBody>;

// ------------------------------------------------------------------ S-14
export const AnthologyItemStatus = z.enum(['invited', 'licensed', 'declined', 'no_response']);
export type AnthologyItemStatus = z.infer<typeof AnthologyItemStatus>;

export const AnthologyInvitation = z.object({
  id: Uuid,
  anthologyTitle: z.string(),
  scope: z.string().nullable(),
  workTitle: z.string(),
  respondBy: IsoDateTime.nullable(),
  status: AnthologyItemStatus,
  expired: z.boolean(),
  /** 18 yaş altında yanıtı veli verir (V-03). */
  minor: z.boolean(),
  printed: z.boolean(),
  penName: z.string(),
  /** Gerçek ad yalnızca yetişkinde ve kendisine gösterilir. */
  realName: z.string().nullable(),
  displayName: z.string().nullable(),
});
export type AnthologyInvitation = z.infer<typeof AnthologyInvitation>;

export const AnthologyResponseBody = z
  .object({
    consent: z.boolean(),
    displayName: z.enum(['pen_name', 'real_name']).nullable(),
    contact: z.string().trim().max(500).nullable(),
  })
  .refine((b) => !b.consent || b.displayName, {
    path: ['displayName'],
    message: 'Kitapta görünecek adı seçin.',
  });
export type AnthologyResponseBody = z.infer<typeof AnthologyResponseBody>;

// ------------------------------------------------------------------ K-11 antoloji
export const AnthologyAdmin = z.object({
  anthologies: z.array(
    z.object({
      id: Uuid,
      title: z.string(),
      scope: z.string().nullable(),
      status: z.enum(['selecting', 'licensing', 'exported', 'printed']),
      respondBy: IsoDateTime.nullable(),
      items: z.array(
        z.object({
          itemId: Uuid,
          workTitle: z.string(),
          penName: z.string(),
          status: AnthologyItemStatus,
          displayName: z.string().nullable(),
          minor: z.boolean(),
        }),
      ),
    }),
  ),
  /** Seçilebilir eserler: sezonun ilan edilmiş, geri alınmamış ödülleri. */
  candidates: z.array(
    z.object({ workId: Uuid, title: z.string(), penName: z.string(), kind: z.string() }),
  ),
});
export type AnthologyAdmin = z.infer<typeof AnthologyAdmin>;

export const AnthologyBody = z.object({
  title: z.string().trim().min(3).max(200),
  scope: z.string().trim().max(1000).nullable(),
  respondBy: IsoDateTime,
  workIds: z.array(Uuid).min(1).max(200),
});
export type AnthologyBody = z.infer<typeof AnthologyBody>;
