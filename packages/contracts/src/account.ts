import { z } from 'zod';
import { IsoDate, Uuid } from './common.js';

/**
 * Hesap ve giriş sözleşmeleri (dilim 2: H-01 … H-13).
 * Hata iletileri ApiError biçimindedir; kurallara bağlı sayılar (deneme hakkı, bekleme süresi) iletinin içindedir.
 */

export const Channel = z.enum(['email', 'phone']);
export type Channel = z.infer<typeof Channel>;

/** Doğrulama kodundan ya da girişten sonra istemcinin gideceği adım. */
export const AuthNext = z.enum([
  'profile', // H-08
  'terms', // H-09
  'guardian', // H-05 (dilim 6)
  'guardian_waiting', // H-06 (dilim 6)
  'suspended', // H-15 (dilim 6)
  'home', // O-01
]);
export type AuthNext = z.infer<typeof AuthNext>;

// --- H-01 ---
export const RegionInfo = z.object({
  code: z.string().length(2),
  name: z.string(),
  isOpen: z.boolean(),
  defaultLanguage: z.string(),
  channels: z.array(Channel),
});
export const UiLanguage = z.object({ code: z.string(), name: z.string() });
export const RegionsResponse = z.object({
  regions: z.array(RegionInfo),
  languages: z.array(UiLanguage),
  /** Yılın teması (karşılama cümlesi için); yoksa null. */
  themeTitle: z.string().nullable(),
});
export type RegionsResponse = z.infer<typeof RegionsResponse>;

export const WaitlistBody = z.object({ email: z.email().max(254) });
export type WaitlistBody = z.infer<typeof WaitlistBody>;
export const Ok = z.object({ ok: z.literal(true) });
export type Ok = z.infer<typeof Ok>;

// --- H-02 ---
export const PASSWORD_MIN = 10;
const Password = z
  .string()
  .min(PASSWORD_MIN, `Şifre en az ${PASSWORD_MIN} karakter olmalı.`)
  .max(200);
export const RegisterBody = z.object({
  birthDate: IsoDate,
  channel: Channel,
  address: z.string().trim().min(3).max(254),
  password: Password,
  regionCode: z.string().length(2),
  uiLanguage: z.string().min(2).max(8),
});
export type RegisterBody = z.infer<typeof RegisterBody>;

/** Doğum tarihi hiçbir durumda yanıtta ya da kayıtta kalmaz; engelde yalnızca "age_block" döner. */
export const RegisterResponse = z.discriminatedUnion('next', [
  z.object({
    next: z.literal('verify'),
    challengeId: Uuid,
    maskedTarget: z.string(),
    expiresAt: z.iso.datetime({ offset: true }),
    resendAt: z.iso.datetime({ offset: true }),
  }),
  z.object({ next: z.literal('age_block') }), // H-04
  z.object({ next: z.literal('region_closed') }), // H-01 (haber verme kaydı)
]);
export type RegisterResponse = z.infer<typeof RegisterResponse>;

// --- H-03 ---
export const VerifyBody = z.object({
  challengeId: Uuid,
  code: z.string().regex(/^\d{6}$/, 'Kod 6 haneli olmalı.'),
  deviceKey: z.string().min(16).max(100),
});
export type VerifyBody = z.infer<typeof VerifyBody>;
export const VerifyResponse = z.object({
  /** Kayıt ve giriş kodlarında oturum jetonu; iletişim adresi değişikliğinde null. */
  sessionToken: z.string().nullable(),
  next: AuthNext,
});
export type VerifyResponse = z.infer<typeof VerifyResponse>;

export const ChallengeBody = z.object({ challengeId: Uuid });
export const ChallengeInfo = z.object({
  challengeId: Uuid,
  maskedTarget: z.string(),
  expiresAt: z.iso.datetime({ offset: true }),
  resendAt: z.iso.datetime({ offset: true }),
  attemptsLeft: z.number().int().nonnegative(),
});
export type ChallengeInfo = z.infer<typeof ChallengeInfo>;

// --- H-10 ---
export const LoginBody = z.object({
  identifier: z.string().trim().min(3).max(254),
  password: z.string().min(1).max(200),
  deviceKey: z.string().min(16).max(100),
});
export type LoginBody = z.infer<typeof LoginBody>;
export const LoginResponse = z.discriminatedUnion('result', [
  z.object({ result: z.literal('ok'), sessionToken: z.string(), next: AuthNext }),
  z.object({
    result: z.literal('code'), // yeni cihaz, görevli ikinci adımı ya da doğrulanmamış hesap
    reason: z.enum(['new_device', 'second_step', 'unverified']),
    challengeId: Uuid,
    maskedTarget: z.string(),
    expiresAt: z.iso.datetime({ offset: true }),
  }),
]);
export type LoginResponse = z.infer<typeof LoginResponse>;

// --- H-11 ---
export const PasswordResetBody = z.object({ identifier: z.string().trim().min(3).max(254) });
export const PasswordResetConfirmBody = z.object({
  token: z.string().min(20).max(200),
  password: Password,
});
export type PasswordResetConfirmBody = z.infer<typeof PasswordResetConfirmBody>;

// --- H-08 ---
export const PEN_NAME_MIN = 3;
export const PEN_NAME_MAX = 24;
export const PenNameCheckQuery = z.object({ name: z.string().max(60) });
export const PenNameCheck = z.object({
  available: z.boolean(),
  reason: z.enum(['length', 'chars', 'taken', 'blocked']).nullable(),
  suggestions: z.array(z.string()),
});
export type PenNameCheck = z.infer<typeof PenNameCheck>;

export const ProfileBody = z.object({
  penName: z.string().trim(),
  contentLanguages: z.array(z.string().min(2).max(8)).max(10),
  interestGenres: z.array(z.string().min(2).max(20)).max(10).default([]),
  /** 18 yaş altında yok sayılır (her zaman false). */
  showRealName: z.boolean().default(false),
  realName: z.string().trim().max(120).nullable().default(null),
});
export type ProfileBody = z.infer<typeof ProfileBody>;

// --- H-09 ---
export const LegalDocument = z.object({
  id: Uuid,
  kind: z.enum(['terms', 'privacy_notice']),
  version: z.string(),
  title: z.string(),
  body: z.string(),
  effectiveFrom: z.iso.datetime({ offset: true }),
  changeSummary: z.string().nullable(),
});
export type LegalDocument = z.infer<typeof LegalDocument>;
export const PendingConsents = z.object({
  documents: z.array(LegalDocument),
  /** İlk kurulum mu (hesap henüz etkin değil), yoksa yeni sürüm onayı mı. */
  isUpdate: z.boolean(),
  /** Çocuk hesabında yeni sürüm velinin onayını bekler. */
  needsGuardian: z.boolean(),
});
export type PendingConsents = z.infer<typeof PendingConsents>;
export const ConsentBody = z.object({
  documentIds: z.array(Uuid).min(1),
  announcements: z.boolean().default(false),
});
export type ConsentBody = z.infer<typeof ConsentBody>;
export const ConsentResponse = z.object({ next: AuthNext });
export type ConsentResponse = z.infer<typeof ConsentResponse>;

// --- H-12 ---
export const SessionInfo = z.object({
  id: Uuid,
  label: z.string(),
  lastSeenAt: z.iso.datetime({ offset: true }),
  current: z.boolean(),
});
export const AccountSettings = z.object({
  status: z.enum(['pending_verification', 'pending_guardian', 'active', 'suspended', 'closed']),
  hasProfile: z.boolean(),
  isMinor: z.boolean(),
  penName: z.string().nullable(),
  realName: z.string().nullable(), // 18 yaş altında her zaman null
  showRealName: z.boolean(),
  email: z.string().nullable(), // maskeli
  phone: z.string().nullable(), // maskeli
  birthDate: IsoDate,
  regionCode: z.string(),
  uiLanguage: z.string(),
  timezone: z.string(),
  contentLanguages: z.array(z.string()),
  interestGenres: z.array(z.string()),
  penNameLock: z
    .object({ reason: z.enum(['season', 'yearly']), until: IsoDate.nullable() })
    .nullable(),
  crafts: z.array(z.object({ name: z.string(), rank: z.string() })),
  linked: z.array(z.object({ relation: z.enum(['guardian', 'child']), label: z.string() })),
  sessions: z.array(SessionInfo),
  passwordChangedAt: z.iso.datetime({ offset: true }).nullable(),
});
export type AccountSettings = z.infer<typeof AccountSettings>;

export const AccountPatch = z.object({
  uiLanguage: z.string().min(2).max(8).optional(),
  regionCode: z.string().length(2).optional(),
  timezone: z.string().min(3).max(60).optional(),
});
export type AccountPatch = z.infer<typeof AccountPatch>;
export const PasswordChangeBody = z.object({ current: z.string().min(1).max(200), next: Password });
export type PasswordChangeBody = z.infer<typeof PasswordChangeBody>;
export const ContactChangeBody = z.object({
  channel: Channel,
  address: z.string().trim().min(3).max(254),
  /** Geçerli şifre: çalınmış bir oturumla adres değiştirilip hesap ele geçirilemesin. */
  password: z.string().min(1).max(200),
});
export type ContactChangeBody = z.infer<typeof ContactChangeBody>;

// --- H-13 ---
/** Bildirim türleri (H-13 sırası). Kapatılamayanların uygulama içi kanalı her zaman açıktır. */
export const NotificationKind = z.enum([
  'new_part',
  'decision',
  'changes_requested',
  'appeal_result',
  'list_entry',
  'comment_reply',
  'report_result',
  'guardian_request',
  'announcement',
  'result',
  'judging',
  'workshop',
  'application',
  'anthology',
  'little_pens',
  'shift',
  'translation',
  'critique',
  'co_work',
  'connection',
]);
export type NotificationKind = z.infer<typeof NotificationKind>;
export const lockedNotificationKinds: readonly NotificationKind[] = [
  'decision',
  'changes_requested',
  'appeal_result',
  'result',
  'judging',
  'application',
  'anthology',
  'little_pens',
  'shift',
  'translation',
  'co_work',
  'connection',
];
const Time = z.string().regex(/^([01]\d|2[0-3]):[0-5]\d$/, 'Saat SS:DD biçiminde olmalı.');
export const NotificationSettings = z.object({
  kinds: z.array(
    z.object({
      kind: NotificationKind,
      inApp: z.boolean(),
      push: z.boolean(),
      email: z.boolean(),
      locked: z.boolean(),
    }),
  ),
  quietFrom: Time.nullable(),
  quietTo: Time.nullable(),
  dailyPushLimit: z.number().int().min(0).max(50).nullable(),
  /** Çocuk hesabında veli kilidi (dilim 6'da dolar). */
  quietLockedByGuardian: z.boolean(),
});
export type NotificationSettings = z.infer<typeof NotificationSettings>;
export const NotificationSettingsBody = NotificationSettings.omit({ quietLockedByGuardian: true });
export type NotificationSettingsBody = z.infer<typeof NotificationSettingsBody>;
