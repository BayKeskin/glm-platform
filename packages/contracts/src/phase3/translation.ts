import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';

/**
 * Dilim 12 (Faz 3), G1 çeviri: S-16 çeviri yönetimi. Asıl yazar izin verir ve hedef dilleri seçer;
 * çevirmen dalında basamağı olan kullanıcı üstlenir; çeviri asıl esere bağlı ayrı bir eserdir.
 */

export const ClaimStatus = z.enum(['open', 'active', 'lapsed', 'released', 'revoked']);
export type ClaimStatus = z.infer<typeof ClaimStatus>;

export const TranslationGrantBody = z.object({
  /** Çevrilmesine izin verilen hedef diller; en az bir. */
  languages: z.array(z.string().min(2).max(12)).min(1).max(40),
  allowMachine: z.boolean(),
  /** Çeviri izni metnine onay (yazılı onay kaydı). */
  consent: z.literal(true),
});
export type TranslationGrantBody = z.infer<typeof TranslationGrantBody>;

export const TranslationRevokeBody = z.object({
  /** Yayımlanmış çeviriler: kalsın ya da kaldırılsın. Yeni bölüm her durumda çevrilemez. */
  onRevoke: z.enum(['keep', 'remove']),
});
export type TranslationRevokeBody = z.infer<typeof TranslationRevokeBody>;

export const TranslationClaimBody = z.object({
  workId: Uuid,
  language: z.string().min(2).max(12),
  title: z.string().trim().min(1).max(200),
  machine: z.boolean().default(false),
  /** Üstlenme onayı (zorunlu). */
  accept: z.literal(true),
});
export type TranslationClaimBody = z.infer<typeof TranslationClaimBody>;

export const TranslationClaimResponse = z.object({ translationWorkId: Uuid });
export type TranslationClaimResponse = z.infer<typeof TranslationClaimResponse>;

export const TranslationRow = z.object({
  claimId: Uuid.nullable(),
  language: z.string(),
  languageName: z.string(),
  translatorPenName: z.string().nullable(),
  status: ClaimStatus,
  machine: z.boolean(),
  publishedParts: z.number().int(),
  /** Asıl eserde yayımlanmış bölüm sayısı ("4 / 7" gösterimindeki payda). */
  originalParts: z.number().int(),
  /** Üstlenme düşünce yazarın göreceği bilgi (düştüğü gün). */
  endedAt: IsoDateTime.nullable(),
});
export type TranslationRow = z.infer<typeof TranslationRow>;

export const OwnerView = z.object({
  workTitle: z.string(),
  granted: z.boolean(),
  languages: z.array(z.string()),
  allowMachine: z.boolean(),
  revokedAt: IsoDateTime.nullable(),
  /** Seçilebilir hedef diller: içerik gönderimine açık olanlar (asıl dil hariç). */
  options: z.array(z.object({ code: z.string(), name: z.string() })),
  /** Kapalı diller seçilemez; neden bilgisi için listelenir. */
  closed: z.array(z.object({ code: z.string(), name: z.string() })),
  rows: z.array(TranslationRow),
  /** Asıl eser yayımlanmış bölüm sayısı. */
  publishedParts: z.number().int(),
});
export type OwnerView = z.infer<typeof OwnerView>;

export const OpenTranslation = z.object({
  workId: Uuid,
  title: z.string(),
  language: z.string(),
  targetLanguage: z.string(),
  targetName: z.string(),
  machineAllowed: z.boolean(),
  penName: z.string(),
});
export type OpenTranslation = z.infer<typeof OpenTranslation>;

export const TranslatorView = z.object({
  /** Çevirmen dalında basamağı yoksa üstlenemez; açıklama gösterilir. */
  eligible: z.boolean(),
  open: z.array(OpenTranslation),
  mine: z.array(
    z.object({
      claimId: Uuid,
      translationWorkId: Uuid,
      workTitle: z.string(),
      language: z.string(),
      languageName: z.string(),
      status: ClaimStatus,
      machine: z.boolean(),
      publishedParts: z.number().int(),
      /** Üstlenme bu tarihte düşer (son bölümden 30 gün sonra). */
      lapsesAt: IsoDateTime.nullable(),
      endedAt: IsoDateTime.nullable(),
    }),
  ),
});
export type TranslatorView = z.infer<typeof TranslatorView>;

export const TranslationPage = z.object({
  workId: Uuid,
  owner: OwnerView.nullable(),
  translator: TranslatorView.nullable(),
  lapseDays: z.number().int(),
});
export type TranslationPage = z.infer<typeof TranslationPage>;

/** O-05 dil seçeneği: yayımlanmış çeviriler. */
export const WorkTranslation = z.object({
  workId: Uuid,
  language: z.string(),
  languageName: z.string(),
  title: z.string(),
  translatorPenName: z.string(),
  machine: z.boolean(),
  publishedParts: z.number().int(),
});
export type WorkTranslation = z.infer<typeof WorkTranslation>;
export const WorkTranslations = z.array(WorkTranslation);
