import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';

/**
 * Ortak eser (G2 son satır; senarist ve yönetmen). Karar: bir eser, en çok üç yetişkin katkıcı; rol (dal) ve ödül payı
 * kişi başına. Sorumlu yazar (eser sahibi) davet eder ve payları önerir, her katkıcı kendi payını onaylayarak kabul
 * eder. Paylar ilk gönderimde kilitlenir. Eser tek puan alır; hiçbir katkıcı esere oy ya da yorum puanı veremez.
 * Küçük Kalemler ve çeviri eserlerinde ortak eser yoktur.
 */

export const ContributorRole = z.enum([
  'writer',
  'poet',
  'screenwriter',
  'director',
  'illustrator',
]);
export type ContributorRole = z.infer<typeof ContributorRole>;

export const ContributorStatus = z.enum(['invited', 'accepted', 'declined', 'left']);
export type ContributorStatus = z.infer<typeof ContributorStatus>;

/** 10000 = yüzde yüz. */
export const ShareBp = z.number().int().min(0).max(10000);

export const ContributorInviteBody = z.object({
  /** Davet edilenin rumuzu. */
  penName: z.string().trim().min(1).max(80),
  role: ContributorRole,
  /** Önerilen ödül payı. Sorumlu yazarın payı kalanıdır. */
  shareBp: ShareBp,
  /** Sorumlu yazarın kendi rolü; ilk davette zorunludur. */
  leadRole: ContributorRole.optional(),
});
export type ContributorInviteBody = z.infer<typeof ContributorInviteBody>;

export const ContributorSharesBody = z.object({
  /** Her katkıcı (sorumlu yazar dahil) için pay; toplam 10000. Değişen payı onaylamış katkıcı yeniden onaylar. */
  shares: z
    .array(z.object({ accountId: Uuid, shareBp: ShareBp }))
    .min(2)
    .max(3),
});
export type ContributorSharesBody = z.infer<typeof ContributorSharesBody>;

export const ContributorAcceptBody = z.object({
  /** Kabul edilen pay: görülen payla aynı olmalı (pay arada değiştiyse kabul olmaz). */
  shareBp: ShareBp,
  consent: z.literal(true),
});
export type ContributorAcceptBody = z.infer<typeof ContributorAcceptBody>;

export const ContributorRow = z.object({
  accountId: Uuid,
  penName: z.string(),
  role: ContributorRole,
  isLead: z.boolean(),
  shareBp: ShareBp,
  status: ContributorStatus,
  isMe: z.boolean(),
  invitedAt: IsoDateTime,
  acceptedAt: IsoDateTime.nullable(),
});
export type ContributorRow = z.infer<typeof ContributorRow>;

export const ContributorsPage = z.object({
  workId: Uuid,
  workTitle: z.string(),
  isLead: z.boolean(),
  locked: z.boolean(),
  /** Gönderime hazır: herkes kabul etti ve paylar yüzde yüz. */
  ready: z.boolean(),
  /** Yeni katkıcı davet edilebilir mi (kilitli değil ve üç kişiden az). */
  canInvite: z.boolean(),
  /** Hesabın dalları (rol seçimi için). */
  roles: z.array(ContributorRole),
  rows: z.array(ContributorRow),
});
export type ContributorsPage = z.infer<typeof ContributorsPage>;

export const ContributorInvitation = z.object({
  workId: Uuid,
  workTitle: z.string(),
  leadPenName: z.string(),
  role: ContributorRole,
  shareBp: ShareBp,
  invitedAt: IsoDateTime,
});
export type ContributorInvitation = z.infer<typeof ContributorInvitation>;

export const ContributionsPage = z.object({
  invitations: z.array(ContributorInvitation),
  /** Katkıcı olduğum eserler (kabul ettiklerim). */
  works: z.array(
    z.object({
      workId: Uuid,
      workTitle: z.string(),
      role: ContributorRole,
      shareBp: ShareBp,
      locked: z.boolean(),
    }),
  ),
});
export type ContributionsPage = z.infer<typeof ContributionsPage>;

/** Koordinatörün kilitli payı gerekçeyle değiştirmesi (denetim kaydına yazılır). */
export const ContributorAdjustBody = ContributorSharesBody.extend({
  reason: z.string().trim().min(10).max(1000),
});
export type ContributorAdjustBody = z.infer<typeof ContributorAdjustBody>;

/** Okur görünümü: eser sayfasındaki imza satırı. */
export const CoAuthor = z.object({
  penName: z.string(),
  role: ContributorRole,
  isLead: z.boolean(),
});
export type CoAuthor = z.infer<typeof CoAuthor>;
