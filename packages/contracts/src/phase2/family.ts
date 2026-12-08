import { z } from 'zod';
import { IsoDate, IsoDateTime, Uuid } from '../common.js';
import { GenreCode } from '../taxonomy.js';

/**
 * Dilim 11 (Faz 2), veli ve öğretmen: V-02 çocuk etkinliği, V-04 kurum doğrulama (A6), V-05 Küçük Kalemler
 * gönderimi (B9), K-06'daki öğretmen doğrulaması ve öğretmenin gönderdiği eser için veli onayı.
 */

// ------------------------------------------------------------------ V-02
const Time = z.string().regex(/^([01]\d|2[0-3]):[0-5]\d$/, 'Saat SS:DD biçiminde olmalı.');

export const ChildPage = z.object({
  linkId: Uuid,
  penName: z.string(),
  ageGroup: z.string(),
  status: z.enum(['active', 'suspended', 'setting_up']),
  frozen: z.boolean(),
  /** Yalnızca gönderilmiş metinler; taslak görünmez (Varsayım). */
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      parts: z.array(
        z.object({
          partNo: z.number().int(),
          status: z.string(),
          editorNote: z.string().nullable(),
        }),
      ),
    }),
  ),
  commentsReceived: z.array(
    z.object({ workTitle: z.string(), body: z.string(), createdAt: IsoDateTime }),
  ),
  commentsWritten: z.array(
    z.object({
      workTitle: z.string(),
      body: z.string(),
      status: z.string(),
      createdAt: IsoDateTime,
    }),
  ),
  reading: z.object({
    minutesLast7Days: z.number().int(),
    minutesLast30Days: z.number().int(),
    daysLast30: z.number().int(),
  }),
  workshops: z.array(z.object({ title: z.string(), startsAt: IsoDateTime, status: z.string() })),
  sanctions: z.array(
    z.object({
      kind: z.string(),
      note: z.string(),
      startsAt: IsoDateTime,
      endsAt: IsoDateTime.nullable(),
    }),
  ),
  settings: z.object({
    dailyMinutes: z.number().int().nullable(),
    regionDailyMinutes: z.number().int().nullable(),
    quietFrom: z.string().nullable(),
    quietTo: z.string().nullable(),
    commentsAllowed: z.boolean(),
  }),
});
export type ChildPage = z.infer<typeof ChildPage>;

export const ChildSettingsBody = z
  .object({
    dailyMinutes: z.number().int().min(10).max(600).nullable(),
    quietFrom: Time.nullable(),
    quietTo: Time.nullable(),
    commentsAllowed: z.boolean(),
  })
  .refine((b) => (b.quietFrom === null) === (b.quietTo === null), {
    path: ['quietTo'],
    message: 'Sessiz saatlerin başlangıcını ve bitişini birlikte girin.',
  });
export type ChildSettingsBody = z.infer<typeof ChildSettingsBody>;

export const ChildFreezeBody = z.object({ frozen: z.boolean() });
export type ChildFreezeBody = z.infer<typeof ChildFreezeBody>;

// ------------------------------------------------------------------ V-04
export const MembershipStatus = z.enum(['pending', 'approved', 'rejected', 'ended']);
export type MembershipStatus = z.infer<typeof MembershipStatus>;

export const TeacherPage = z.object({
  adult: z.boolean(),
  membership: z
    .object({
      institutionName: z.string(),
      city: z.string().nullable(),
      institutionVerified: z.boolean(),
      position: z.string().nullable(),
      status: MembershipStatus,
      rejectReason: z.string().nullable(),
      requestedAt: IsoDateTime,
    })
    .nullable(),
});
export type TeacherPage = z.infer<typeof TeacherPage>;

export const InstitutionQuery = z.object({ q: z.string().trim().min(2).max(100) });
export type InstitutionQuery = z.infer<typeof InstitutionQuery>;
export const InstitutionResults = z.object({
  items: z.array(
    z.object({ id: Uuid, name: z.string(), city: z.string().nullable(), verified: z.boolean() }),
  ),
});
export type InstitutionResults = z.infer<typeof InstitutionResults>;

export const TeacherApplyBody = z
  .object({
    institutionId: Uuid.nullable(),
    newInstitution: z
      .object({
        name: z.string().trim().min(3).max(200),
        city: z.string().trim().min(2).max(100),
      })
      .nullable(),
    position: z.string().trim().min(2).max(100),
    evidenceKind: z.enum(['email', 'document']),
    evidence: z.string().trim().min(5).max(500),
  })
  .refine((b) => (b.institutionId === null) !== (b.newInstitution === null), {
    path: ['institutionId'],
    message: 'Listeden bir okul seçin ya da yeni okul ekleyin.',
  })
  .refine((b) => b.evidenceKind !== 'email' || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(b.evidence), {
    path: ['evidence'],
    message: 'Kurum e-postasını adres biçiminde yazın.',
  });
export type TeacherApplyBody = z.infer<typeof TeacherApplyBody>;

// ------------------------------------------------------------------ K-06 öğretmen doğrulaması
export const TeachersAdmin = z.object({
  items: z.array(
    z.object({
      institutionId: Uuid,
      accountId: Uuid,
      penName: z.string(),
      institutionName: z.string(),
      city: z.string().nullable(),
      institutionVerified: z.boolean(),
      position: z.string().nullable(),
      evidenceKind: z.enum(['email', 'document']).nullable(),
      evidence: z.string().nullable(),
      status: MembershipStatus,
      requestedAt: IsoDateTime,
    }),
  ),
});
export type TeachersAdmin = z.infer<typeof TeachersAdmin>;

export const TeacherDecisionBody = z
  .object({
    action: z.enum(['approve', 'reject', 'end']),
    reason: z.string().trim().max(500).nullable(),
  })
  .refine((b) => b.action === 'approve' || (b.reason && b.reason.length >= 5), {
    path: ['reason'],
    message: 'Gerekçe yazın; başvurana iletilir.',
  });
export type TeacherDecisionBody = z.infer<typeof TeacherDecisionBody>;

// ------------------------------------------------------------------ V-05
export const LittlePenStatus = z.enum([
  'awaiting_guardian',
  'guardian_declined',
  'in_review',
  'changes_requested',
  'published',
  'rejected',
  'withdrawn',
]);
export type LittlePenStatus = z.infer<typeof LittlePenStatus>;

export const LittlePensSubmitPage = z.object({
  /** Doğrulanmış öğretmen ya da (kendi çocuğu için) veli olarak gönderebilir mi. */
  teacher: z.boolean(),
  adult: z.boolean(),
  /** Hesabın onaylanmış veli bağı var: kendi çocuğunun yazısını veli olarak gönderebilir. */
  guardian: z.boolean(),
  /** Bölgenin en küçük hesap yaşından bir eksik: bu yaşa kadar Küçük Kalemler. */
  maxAge: z.number().int(),
  genres: z.array(GenreCode),
  entries: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      childPenName: z.string(),
      childAge: z.number().int(),
      status: LittlePenStatus,
      note: z.string().nullable(),
      createdAt: IsoDateTime,
      text: z.string().nullable(),
    }),
  ),
});
export type LittlePensSubmitPage = z.infer<typeof LittlePensSubmitPage>;

export const LittlePenBody = z
  .object({
    as: z.enum(['teacher', 'guardian']),
    childAge: z.number().int().min(3).max(17),
    childPenName: z.string().trim().min(2).max(40),
    title: z.string().trim().min(1).max(120),
    genre: GenreCode,
    text: z.string().trim().min(20).max(20_000),
    guardianContact: z.string().trim().max(200).nullable(),
    ownWork: z.literal(true),
  })
  .refine((b) => b.as === 'guardian' || (b.guardianContact && b.guardianContact.length >= 5), {
    path: ['guardianContact'],
    message: 'Velinin e-postasını ya da telefonunu girin; onay bağlantısı oraya gider.',
  });
export type LittlePenBody = z.infer<typeof LittlePenBody>;

export const LittlePenResubmitBody = z.object({ text: z.string().trim().min(20).max(20_000) });
export type LittlePenResubmitBody = z.infer<typeof LittlePenResubmitBody>;

/** Öğretmenin gönderdiği eser için velinin onay sayfası (bağlantı veliye gider). */
export const LittlePenConsentPage = z.object({
  title: z.string(),
  childPenName: z.string(),
  childAge: z.number().int(),
  institutionName: z.string().nullable(),
  text: z.string(),
  status: z.enum(['pending', 'approved', 'rejected', 'expired', 'withdrawn']),
  dueOn: IsoDate.nullable(),
  /** Oturumdaki hesap onayı veren veli mi: eseri yayından kaldırabilir. */
  canWithdraw: z.boolean(),
  /** Yalnızca canWithdraw ise dolu. */
  workId: Uuid.nullable(),
});
export type LittlePenConsentPage = z.infer<typeof LittlePenConsentPage>;

export const LittlePenConsentBody = z.object({ approve: z.boolean() });
export type LittlePenConsentBody = z.infer<typeof LittlePenConsentBody>;
