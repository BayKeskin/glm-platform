import { z } from 'zod';

/** Kullanıcının üstlendiği görevler (staff_roles.role) ve basamaklar. Menüdeki "Çalışma" grubu bunlardan kurulur. */
export const StaffRole = z.enum([
  'ustad',
  'coordinator',
  'editor',
  'board_member',
  'applications_board',
  'judge',
  'critic',
  'comment_moderator',
  'data_officer',
  'safeguarding_officer',
  'legal_officer',
  'mentor',
  'translator_reviewer',
]);
export type StaffRole = z.infer<typeof StaffRole>;

/**
 * GET /v1/me yanıtındaki kullanıcı: { viewer }. Giriş yoksa viewer null'dır.
 * displayName: 18 yaş üstünde "Ad SOYAD" (soyadı büyük harf), 18 altında her zaman rumuz.
 * title: en yüksek görev ya da basamak (Üstad, Editör, Hakem, Usta Yazar, Yazar, Yazar Adayı, Okuyucu).
 */
export const Viewer = z.object({
  accountId: z.string(),
  penName: z.string(),
  displayName: z.string(),
  title: z.string(),
  otherTitles: z.array(z.string()),
  isMinor: z.boolean(),
  uiLanguage: z.string(),
  roles: z.array(StaffRole),
  isProducer: z.boolean(), // Stüdyo bağlantısı
  isGuardian: z.boolean(), // Veli paneli bağlantısı
  unreadNotifications: z.number().int().nonnegative(),
});
export type Viewer = z.infer<typeof Viewer>;
export const MeResponse = z.object({ viewer: Viewer.nullable() });
export type MeResponse = z.infer<typeof MeResponse>;
