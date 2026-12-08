import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';

/**
 * Dilim 9: koruma ve kayıt. K-12 (koruma vakaları), K-13 (veri talepleri ve telif şikâyetleri),
 * K-14 (yaptırımlar), K-15 (denetim kaydı). Çocuk verisi: 18 yaş altında yalnızca rumuz döner.
 */

const Reason = z.string().trim().min(5).max(500);
const Note = z.string().trim().min(3).max(2000);

// ------------------------------------------------------------------ K-12
export const SafeguardingSeverity = z.enum(['low', 'medium', 'high', 'urgent']);
export type SafeguardingSeverity = z.infer<typeof SafeguardingSeverity>;
export const SafeguardingConcern = z.enum(['abuse', 'self_harm', 'bullying', 'grooming', 'other']);
export const SafeguardingSource = z.enum(['ai_flag', 'report', 'editor', 'moderator', 'guardian']);
export const SafeguardingStatus = z.enum(['open', 'in_progress', 'referred', 'closed']);
export const SafeguardingClosure = z.enum(['resolved', 'false_alarm', 'referred']);
export type SafeguardingClosure = z.infer<typeof SafeguardingClosure>;
/** Yaş grubu: bölge kurallarındaki eşiklere göre (rumuz zorunlu yaşı ve veli yaşı). */
export const AgeGroup = z.enum(['under_pen_name_age', 'minor', 'adult']);

export const SafeguardingItem = z.object({
  id: Uuid,
  penName: z.string(),
  source: SafeguardingSource,
  concern: SafeguardingConcern,
  severity: SafeguardingSeverity,
  status: SafeguardingStatus,
  openedAt: IsoDateTime,
  assignedTo: z.string().nullable(),
  assignedToMe: z.boolean(),
  /** Acil vaka belirlenen sürede ele alınmadı: yedek sorumluya ve koordinatöre yükseltildi. */
  escalated: z.boolean(),
  /** Acil vakada ele alınmak için kalan dakika (0 ya da eksi: süre doldu). Diğerlerinde null. */
  minutesLeft: z.number().int().nullable(),
  ageGroup: AgeGroup,
});
export type SafeguardingItem = z.infer<typeof SafeguardingItem>;

export const SafeguardingDetail = SafeguardingItem.extend({
  /** Yalnızca koruma sorumlusuna açık notlar. */
  notes: z.string().nullable(),
  guardianIsConcern: z.boolean(),
  guardianContactedAt: IsoDateTime.nullable(),
  authorityReferredAt: IsoDateTime.nullable(),
  closureKind: SafeguardingClosure.nullable(),
  closureReason: z.string().nullable(),
  accountFrozen: z.boolean(),
  guardian: z.object({
    linked: z.boolean(),
    penName: z.string().nullable(),
    status: z.enum(['none', 'pending', 'approved', 'rejected', 'expired', 'revoked']),
  }),
  content: z
    .object({
      type: z.string(),
      label: z.string(),
      excerpt: z.string().nullable(),
    })
    .nullable(),
  previous: z.array(
    z.object({
      id: Uuid,
      concern: SafeguardingConcern,
      severity: SafeguardingSeverity,
      status: SafeguardingStatus,
      openedAt: IsoDateTime,
      closureKind: SafeguardingClosure.nullable(),
    }),
  ),
});
export type SafeguardingDetail = z.infer<typeof SafeguardingDetail>;

export const SafeguardingPage = z.object({
  items: z.array(SafeguardingItem),
  selected: SafeguardingDetail.nullable(),
  /** Acil vakanın ele alınması için süre (dakika). */
  escalationMinutes: z.number().int(),
});
export type SafeguardingPage = z.infer<typeof SafeguardingPage>;

export const SafeguardingQuery = z.object({ vaka: Uuid.optional() });
export type SafeguardingQuery = z.infer<typeof SafeguardingQuery>;

export const SafeguardingUpdateBody = z.object({
  severity: SafeguardingSeverity,
  notes: z.string().trim().max(4000).nullable(),
  guardianIsConcern: z.boolean(),
});
export type SafeguardingUpdateBody = z.infer<typeof SafeguardingUpdateBody>;

export const SafeguardingContactBody = z.object({
  contactedAt: IsoDateTime,
  note: z.string().trim().max(1000).nullable(),
});
export type SafeguardingContactBody = z.infer<typeof SafeguardingContactBody>;

export const SafeguardingReferBody = z.object({
  referredAt: IsoDateTime,
  note: z.string().trim().max(1000).nullable(),
});
export type SafeguardingReferBody = z.infer<typeof SafeguardingReferBody>;

export const SafeguardingFreezeBody = z.object({ reason: Reason });
export type SafeguardingFreezeBody = z.infer<typeof SafeguardingFreezeBody>;

export const SafeguardingCloseBody = z.object({ kind: SafeguardingClosure, reason: Reason });
export type SafeguardingCloseBody = z.infer<typeof SafeguardingCloseBody>;

// ------------------------------------------------------------------ K-13
export const DataRequestKindAdmin = z.enum([
  'access',
  'export',
  'rectify',
  'erase',
  'work_removal',
]);
export type DataRequestKindAdmin = z.infer<typeof DataRequestKindAdmin>;
export const DataRequestStatusAdmin = z.enum([
  'open',
  'in_progress',
  'completed',
  'rejected',
  'withdrawn',
]);

/** Silme özeti: silinenler ve yasal saklama gereği tutulanlar ayrı gösterilir (A5). */
export const ErasePreview = z.object({
  waitEndsAt: IsoDateTime,
  waitOver: z.boolean(),
  competingWork: z.boolean(),
  worksChoice: z.enum(['remove', 'keep_pen_name']).nullable(),
  works: z.number().int(),
  /** Tutulan kayıtlar: ad, adet. Hesap silinse de kimliksiz saklanır. */
  retained: z.array(z.object({ key: z.string(), count: z.number().int() })),
  /** Açık itiraz, yaptırım ya da koruma vakası var. */
  openMatters: z.boolean(),
});
export type ErasePreview = z.infer<typeof ErasePreview>;

export const DataRequestAdminItem = z.object({
  id: Uuid,
  kind: DataRequestKindAdmin,
  penName: z.string(),
  status: DataRequestStatusAdmin,
  requestedAt: IsoDateTime,
  dueAt: IsoDateTime,
  /** Son tarihe 5 gün ya da daha az kaldı (ya da geçti). */
  urgent: z.boolean(),
  byGuardian: z.boolean(),
  detail: z.string().nullable(),
  workTitle: z.string().nullable(),
  resultNote: z.string().nullable(),
  hasExport: z.boolean(),
  erase: ErasePreview.nullable(),
});
export type DataRequestAdminItem = z.infer<typeof DataRequestAdminItem>;

export const CopyrightClaimStatus = z.enum(['open', 'reviewing', 'upheld', 'rejected']);
export const CopyrightAdminItem = z.object({
  id: Uuid,
  claimantName: z.string(),
  claimantEmail: z.string(),
  workId: Uuid,
  workTitle: z.string(),
  workStatus: z.string(),
  authorPenName: z.string(),
  originalRef: z.string(),
  detail: z.string(),
  status: CopyrightClaimStatus,
  createdAt: IsoDateTime,
  explanationRequestedAt: IsoDateTime.nullable(),
  authorExplanation: z.string().nullable(),
  decisionNote: z.string().nullable(),
  boardCaseId: Uuid.nullable(),
  claimantNotified: z.boolean(),
});
export type CopyrightAdminItem = z.infer<typeof CopyrightAdminItem>;

export const DataRequestsPage = z.object({
  requests: z.array(DataRequestAdminItem),
  claims: z.array(CopyrightAdminItem),
  /** Görüntüleyen işlem yapabilir (veri sorumlusu yalnızca görür). */
  canAct: z.boolean(),
  eraseWaitDays: z.number().int(),
});
export type DataRequestsPage = z.infer<typeof DataRequestsPage>;

export const DataResolveBody = z.object({
  result: z.enum(['completed', 'rejected']),
  note: Note,
});
export type DataResolveBody = z.infer<typeof DataResolveBody>;

export const DataEraseBody = z.object({ note: Note, confirm: z.literal(true) });
export type DataEraseBody = z.infer<typeof DataEraseBody>;

export const DataRemoveWorkBody = z.object({ note: Note });
export type DataRemoveWorkBody = z.infer<typeof DataRemoveWorkBody>;

export const DataExportFile = z.object({ filename: z.string(), content: z.string() });
export type DataExportFile = z.infer<typeof DataExportFile>;

export const CopyrightExplanationBody = z.object({ text: Note });
export type CopyrightExplanationBody = z.infer<typeof CopyrightExplanationBody>;

export const CopyrightDecideBody = z.object({
  decision: z.enum(['upheld', 'rejected']),
  note: Note,
});
export type CopyrightDecideBody = z.infer<typeof CopyrightDecideBody>;

export const CopyrightForwardBody = z.object({ note: Note });
export type CopyrightForwardBody = z.infer<typeof CopyrightForwardBody>;

// ------------------------------------------------------------------ K-14
/** K-14'ten uygulanabilen türler. Bölüm engeli ve yorum silme ilgili kuyruklardan (Y-04, Y-07, Y-08) gelir. */
export const SanctionKindAdmin = z.enum([
  'comment_ban',
  'suspension',
  'disqualification',
  'next_season_ban',
  'award_revoked',
  'votes_invalidated',
]);
export type SanctionKindAdmin = z.infer<typeof SanctionKindAdmin>;
/** Yalnızca sonuçlanmış kurul kararıyla uygulanan türler (C7). */
export const boardOnlySanctions: readonly SanctionKindAdmin[] = [
  'disqualification',
  'next_season_ban',
  'award_revoked',
];

export const SanctionAdminItem = z.object({
  id: Uuid,
  penName: z.string(),
  kind: z.string(),
  reasonCode: z.string(),
  reason: z.string(),
  startsAt: IsoDateTime,
  endsAt: IsoDateTime.nullable(),
  liftedAt: IsoDateTime.nullable(),
  liftReason: z.string().nullable(),
  imposedBy: z.string(),
  subjectLabel: z.string().nullable(),
  boardCaseId: Uuid.nullable(),
  /** İtiraz durumu: yok ise null. */
  appeal: z.string().nullable(),
  active: z.boolean(),
});
export type SanctionAdminItem = z.infer<typeof SanctionAdminItem>;

export const SanctionAccountView = z.object({
  penName: z.string(),
  /** Hesabın eserleri: eser bağlı yaptırımlarda konu seçilir. */
  works: z.array(z.object({ id: Uuid, title: z.string(), status: z.string() })),
  /** Bu hesabı ya da eserlerini konu alan sonuçlanmış kurul dosyaları. */
  boardCases: z.array(
    z.object({
      id: Uuid,
      label: z.string(),
      outcome: z.string().nullable(),
      decidedAt: IsoDateTime,
    }),
  ),
  history: z.array(SanctionAdminItem),
});
export type SanctionAccountView = z.infer<typeof SanctionAccountView>;

export const SanctionsQuery = z.object({ hesap: z.string().trim().max(60).optional() });
export type SanctionsQuery = z.infer<typeof SanctionsQuery>;

export const SanctionsPage = z.object({
  active: z.array(SanctionAdminItem),
  recent: z.array(SanctionAdminItem),
  account: SanctionAccountView.nullable(),
  /** Kurul kararı gerektiren türleri yalnızca koordinatör ve Üstad uygular. */
  canApplyBoard: z.boolean(),
});
export type SanctionsPage = z.infer<typeof SanctionsPage>;

export const SanctionApplyBody = z
  .object({
    penName: z.string().trim().min(2).max(60),
    kind: SanctionKindAdmin,
    reasonCode: z.string().trim().min(2).max(40),
    /** Hesaba bildirilecek gerekçe. */
    reason: Reason,
    workId: Uuid.nullable(),
    boardCaseId: Uuid.nullable(),
    days: z.number().int().min(1).max(3650).nullable(),
  })
  .superRefine((b, ctx) => {
    if (boardOnlySanctions.includes(b.kind) && !b.boardCaseId)
      ctx.addIssue({ code: 'custom', path: ['boardCaseId'], message: 'Kurul kararı seçin.' });
    if (['disqualification', 'award_revoked', 'votes_invalidated'].includes(b.kind) && !b.workId)
      ctx.addIssue({ code: 'custom', path: ['workId'], message: 'Eser seçin.' });
  });
export type SanctionApplyBody = z.infer<typeof SanctionApplyBody>;

export const SanctionLiftBody = z.object({ reason: Reason });
export type SanctionLiftBody = z.infer<typeof SanctionLiftBody>;

// ------------------------------------------------------------------ K-15
export const AuditQuery = z.object({
  kisi: z.string().trim().max(60).optional(),
  islem: z.string().trim().max(60).optional(),
  konu: z.string().trim().max(40).optional(),
  baslangic: z.string().trim().max(10).optional(),
  bitis: z.string().trim().max(10).optional(),
  sayfa: z.coerce.number().int().min(1).max(100000).optional(),
});
export type AuditQuery = z.infer<typeof AuditQuery>;

export const AuditEntry = z.object({
  id: z.string(),
  at: IsoDateTime,
  actor: z.string(),
  role: z.string().nullable(),
  action: z.string(),
  subjectType: z.string(),
  subjectId: z.string().nullable(),
  before: z.string().nullable(),
  after: z.string().nullable(),
  reason: z.string().nullable(),
});
export type AuditEntry = z.infer<typeof AuditEntry>;

export const AuditPage = z.object({
  items: z.array(AuditEntry),
  total: z.number().int(),
  page: z.number().int(),
  pageSize: z.number().int(),
  /** Süzgeç seçenekleri. */
  actions: z.array(z.string()),
  subjectTypes: z.array(z.string()),
});
export type AuditPage = z.infer<typeof AuditPage>;

export const AuditExportFile = z.object({
  filename: z.string(),
  content: z.string(),
  rows: z.number().int(),
  truncated: z.boolean(),
});
export type AuditExportFile = z.infer<typeof AuditExportFile>;
