import { z } from 'zod';
import { IsoDate, Uuid } from './common.js';

/**
 * Yaş ve veli sözleşmeleri (dilim 6: H-05 … H-07, H-14, H-15, V-01, V-03, çocuk mola ekranı).
 * Çocuğun gerçek adı, okulu ve şehri hiçbir yanıtta yoktur; veliye de yalnızca rumuz gider.
 */

export const Relationship = z.enum(['mother', 'father', 'legal_guardian']);
export type Relationship = z.infer<typeof Relationship>;

// --- H-05, H-06: çocuk tarafı ---
export const GuardianInviteBody = z.object({
  contact: z.string().trim().min(3).max(254),
  relationship: Relationship,
});
export type GuardianInviteBody = z.infer<typeof GuardianInviteBody>;

export const GuardianInviteState = z.object({
  /** none: davet yok; pending: yanıt bekleniyor; expired: süre doldu; rejected: veli reddetti; approved: onaylandı */
  status: z.enum(['none', 'pending', 'expired', 'rejected', 'approved']),
  maskedContact: z.string().nullable(),
  relationship: Relationship.nullable(),
  sentAt: z.iso.datetime({ offset: true }).nullable(),
  expiresAt: z.iso.datetime({ offset: true }).nullable(),
  /** Daveti yeniden göndermek için beklenmesi gereken an; geçmişse gönderilebilir. */
  resendAt: z.iso.datetime({ offset: true }).nullable(),
  inviteDays: z.number().int().positive(),
});
export type GuardianInviteState = z.infer<typeof GuardianInviteState>;

// --- H-07: veli onay sayfası (bağlantı jetonuyla; onay için bölge kuralına göre veli hesabı gerekir) ---
export const GuardianVerification = z.enum(['contact_link', 'adult_account']);
export type GuardianVerification = z.infer<typeof GuardianVerification>;
export const ConsentDocument = z.object({
  id: Uuid,
  kind: z.enum(['guardian_consent', 'privacy_notice', 'terms', 'contest_rules']),
  version: z.string(),
  title: z.string(),
  body: z.string(),
});
export type ConsentDocument = z.infer<typeof ConsentDocument>;

export const GuardianConsentPage = z.object({
  /** open: onaylanabilir; expired: süre dolmuş; used: karar verilmiş ya da bağlantı geçersiz */
  state: z.enum(['open', 'expired', 'used']),
  childPenName: z.string().nullable(),
  ageGroup: z.string().nullable(),
  relationship: Relationship.nullable(),
  documents: z.array(ConsentDocument),
  /**
   * Bölge kuralındaki kimlik doğrulama yöntemi. adult_account: onay, davetin gittiği adresle doğrulanmış
   * yetişkin hesapla verilir; contact_link: bağlantıya ulaşmak yeterlidir.
   */
  method: GuardianVerification.nullable(),
  /**
   * Bu isteğin hesabı: anonymous (giriş yok), matches (davet adresinin sahibi yetişkin hesap),
   * other (başka bir hesapla giriş yapılmış; onay için çıkıp davet adresiyle girilmeli).
   */
  viewerAccount: z.enum(['anonymous', 'matches', 'other']),
  /** Davetin gittiği adres (maskeli): velinin hangi adresle hesap açacağını bilmesi için. */
  maskedContact: z.string().nullable(),
});
export type GuardianConsentPage = z.infer<typeof GuardianConsentPage>;

export const GuardianDecisionBody = z.discriminatedUnion('decision', [
  z.object({
    decision: z.literal('approve'),
    name: z.string().trim().min(3).max(120),
    declareGuardian: z.literal(true),
    acceptPrivacy: z.literal(true),
    acceptTerms: z.literal(true),
    acceptContest: z.literal(true),
  }),
  z.object({ decision: z.literal('reject') }),
]);
export type GuardianDecisionBody = z.infer<typeof GuardianDecisionBody>;
export const GuardianDecisionResponse = z.object({
  decision: z.enum(['approved', 'rejected']),
});
export type GuardianDecisionResponse = z.infer<typeof GuardianDecisionResponse>;

// --- V-01 ---
export const ChildSummary = z.object({
  linkId: Uuid,
  penName: z.string(),
  ageGroup: z.string(),
  /** active: etkin; setting_up: profil ya da sözleşme adımında; suspended: askıda */
  status: z.enum(['active', 'setting_up', 'suspended']),
  lastActiveOn: IsoDate.nullable(),
  minutesLast7Days: z.number().int().nonnegative(),
  partsReadLast7Days: z.number().int().nonnegative(),
  pendingRequests: z.number().int().nonnegative(),
});
export type ChildSummary = z.infer<typeof ChildSummary>;
export const GuardianPanel = z.object({
  children: z.array(ChildSummary),
  pendingRequests: z.number().int().nonnegative(),
});
export type GuardianPanel = z.infer<typeof GuardianPanel>;

// --- V-03 ---
export const GuardianRequest = z.object({
  /** Sözleşme sürümü talepleri `terms.<linkId>.<documentId>` biçimindedir; diğerleri talep kimliği. */
  id: z.string(),
  kind: z.enum(['terms', 'anthology', 'public_name', 'workshop']),
  childPenName: z.string(),
  title: z.string(),
  detail: z.string().nullable(),
  /** Ödülde ilan edilecek ad; velinin yazımıyla onaylanır. */
  announceName: z.string().nullable(),
  dueAt: z.iso.datetime({ offset: true }).nullable(),
});
export type GuardianRequest = z.infer<typeof GuardianRequest>;
export const GivenApproval = z.object({
  id: Uuid,
  type: z.enum(['link', 'consent']),
  childPenName: z.string(),
  title: z.string(),
  grantedAt: z.iso.datetime({ offset: true }),
});
export type GivenApproval = z.infer<typeof GivenApproval>;
export const GuardianApprovals = z.object({
  given: z.array(GivenApproval),
  requests: z.array(GuardianRequest),
});
export type GuardianApprovals = z.infer<typeof GuardianApprovals>;
export const GuardianRequestDecisionBody = z.object({
  requestId: z.string().min(1).max(200),
  decision: z.enum(['approve', 'reject']),
  announceName: z.string().trim().min(1).max(120).optional(),
});
export type GuardianRequestDecisionBody = z.infer<typeof GuardianRequestDecisionBody>;
export const GuardianRevokeBody = z.object({
  type: z.enum(['link', 'consent']),
  id: Uuid,
  /** Yayımlanmış eserler için seçim (yalnızca veli bağı geri alınırken). */
  works: z.enum(['keep', 'remove']).default('keep'),
});
export type GuardianRevokeBody = z.infer<typeof GuardianRevokeBody>;

// --- H-14 ---
export const DataRequestKind = z.enum(['export', 'rectify', 'erase']);
export type DataRequestKind = z.infer<typeof DataRequestKind>;
export const DataOverview = z.object({
  /** Çocuk adına bakılıyorsa çocuğun rumuzu; kendi hesabı için null. */
  forChild: z.string().nullable(),
  /** Tutulan veri grupları (kodlar; metinleri arayüzde). */
  holdings: z.array(
    z.enum([
      'contact',
      'birth_date',
      'pen_name',
      'real_name',
      'works',
      'reading',
      'votes_comments',
      'devices',
      'guardian',
    ]),
  ),
  consents: z.array(
    z.object({
      id: Uuid,
      title: z.string(),
      version: z.string(),
      grantedAt: z.iso.datetime({ offset: true }),
      /** Çocuk hesabında onayı yalnızca veli geri alır. */
      revocable: z.boolean(),
    }),
  ),
  requests: z.array(
    z.object({
      id: Uuid,
      kind: DataRequestKind,
      status: z.enum(['open', 'in_progress', 'completed', 'rejected', 'withdrawn']),
      requestedAt: z.iso.datetime({ offset: true }),
      dueAt: z.iso.datetime({ offset: true }),
      worksChoice: z.enum(['remove', 'keep_pen_name']).nullable(),
      canWithdraw: z.boolean(),
    }),
  ),
  notices: z.object({
    competingWork: z.boolean(),
    openCase: z.boolean(),
  }),
  waitDays: z.number().int().positive(),
  /** Silme talebini bu hesap kendisi gönderemez (çocuk): veli ister. */
  erasureByGuardianOnly: z.boolean(),
});
export type DataOverview = z.infer<typeof DataOverview>;
export const DataOverviewQuery = z.object({ child: Uuid.optional() });
export type DataOverviewQuery = z.infer<typeof DataOverviewQuery>;
export const DataRequestBody = z
  .object({
    kind: DataRequestKind,
    detail: z.string().trim().max(2000).optional(),
    worksChoice: z.enum(['remove', 'keep_pen_name']).optional(),
    password: z.string().min(1).max(200),
    childLinkId: Uuid.optional(),
  })
  .refine((b) => b.kind !== 'erase' || !!b.worksChoice, {
    path: ['worksChoice'],
    message: 'Silmede eserler için bir seçim gerekir.',
  })
  .refine((b) => b.kind !== 'rectify' || !!b.detail, {
    path: ['detail'],
    message: 'Düzeltilmesini istediğiniz bilgiyi yazın.',
  });
export type DataRequestBody = z.infer<typeof DataRequestBody>;

// --- H-15 ---
export const SuspensionInfo = z.object({
  /** suspension: yaptırım kaydı var; unknown: askıda ama kayıt bulunamadı */
  cause: z.enum(['suspension', 'unknown']),
  /** İtiraz formuna (S-11) verilecek kayıt; dilim 7 bu kimliği kararın yerine alır. */
  sanctionId: Uuid.nullable(),
  /** Yaptırım gerekçesi (kullanıcıya bildirilen not); kayıt yoksa null. */
  reason: z.string().nullable(),
  startsAt: z.iso.datetime({ offset: true }).nullable(),
  endsAt: z.iso.datetime({ offset: true }).nullable(),
  /** İtiraz için son gün; süre dolduysa geçmişte. */
  appealUntil: z.iso.datetime({ offset: true }).nullable(),
  canAppeal: z.boolean(),
});
export type SuspensionInfo = z.infer<typeof SuspensionInfo>;

// --- çocuk mola ekranı ---
export const ReadingBreak = z.object({
  limited: z.boolean(),
  limitMinutes: z.number().int().positive().nullable(),
  usedMinutes: z.number().int().nonnegative(),
});
export type ReadingBreak = z.infer<typeof ReadingBreak>;
