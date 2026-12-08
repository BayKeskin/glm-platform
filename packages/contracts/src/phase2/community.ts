import { z } from 'zod';
import { IsoDateTime, Uuid } from '../common.js';
import { DocSchema } from '../doc.js';
import { GenreCode, LevelCode, Section } from '../taxonomy.js';

/**
 * Dilim 11 (Faz 2), okur tarafı: O-14 rozetler (D7), O-16 arşiv, O-17 atölyeler (D8), O-18 Küçük Kalemler (B9)
 * ve atölye yönetimi K-18 (F9).
 */

// ------------------------------------------------------------------ O-14
export const BadgeItem = z.object({
  code: z.string(),
  name: z.string(),
  tier: z.number().int(),
  requiredDays: z.number().int(),
  voteWeight: z.number(),
  earnedAt: IsoDateTime.nullable(),
});
export type BadgeItem = z.infer<typeof BadgeItem>;

export const BadgesPage = z.object({
  seasonYear: z.number().int().nullable(),
  /** Çocuk hesabında seri ve "kaçırma" dili kullanılmaz; yalnızca toplam gösterilir. */
  child: z.boolean(),
  /** Bu sezon sayılan okuma günü (toplam; kesintisiz seri aranmaz). */
  daysRead: z.number().int(),
  /** Bir günün sayılması için gereken doğrulanmış okuma süresi (dakika). */
  dayMinutes: z.number().int(),
  badges: z.array(BadgeItem),
  next: z.object({ name: z.string(), daysLeft: z.number().int() }).nullable(),
  /** Bundan sonraki oyların ağırlığı (geçmiş oylar değişmez). */
  voteWeight: z.number(),
  /** Hile yaptırımı süren hesapta rozet ağırlığı sayılmaz. */
  weightSuspended: z.boolean(),
});
export type BadgesPage = z.infer<typeof BadgesPage>;

// ------------------------------------------------------------------ O-16
export const ArchiveQuery = z.object({
  sezon: Uuid.optional(),
  kategori: Uuid.optional(),
});
export type ArchiveQuery = z.infer<typeof ArchiveQuery>;

export const ArchiveAward = z.object({
  awardId: Uuid,
  kind: z.string(),
  categoryId: Uuid,
  workId: Uuid,
  workTitle: z.string(),
  name: z.string(),
  /** Eser okura açık mı; yazarının kaldırdığı eser ad ve ödülle kalır, metni açılmaz. */
  readable: z.boolean(),
});
export const ArchivePage = z.object({
  seasons: z.array(z.object({ id: Uuid, year: z.number().int(), name: z.string() })),
  selected: z
    .object({
      id: Uuid,
      year: z.number().int(),
      name: z.string(),
      theme: z.object({ title: z.string(), summary: z.string().nullable() }).nullable(),
      categories: z.array(
        z.object({ id: Uuid, genre: GenreCode, level: LevelCode, section: Section }),
      ),
      awards: z.array(ArchiveAward),
      anthologies: z.array(
        z.object({
          title: z.string(),
          printed: z.boolean(),
          printedAt: IsoDateTime.nullable(),
          works: z.array(z.object({ workTitle: z.string(), name: z.string() })),
        }),
      ),
    })
    .nullable(),
});
export type ArchivePage = z.infer<typeof ArchivePage>;

// ------------------------------------------------------------------ O-17, K-18
export const WorkshopStatus = z.enum(['scheduled', 'cancelled', 'completed']);
export const RegistrationStatus = z.enum(['registered', 'waitlisted']);

export const WorkshopItem = z.object({
  id: Uuid,
  title: z.string(),
  description: z.string().nullable(),
  host: z.string(),
  startsAt: IsoDateTime,
  durationMinutes: z.number().int(),
  genre: GenreCode.nullable(),
  minAge: z.number().int().nullable(),
  maxAge: z.number().int().nullable(),
  capacity: z.number().int().nullable(),
  registered: z.number().int(),
  status: WorkshopStatus,
  mine: RegistrationStatus.nullable(),
  /** Yalnızca kayıtlıya. */
  joinUrl: z.string().nullable(),
  /** Yalnızca kayıtlıya ve kayıt yüklendiyse. */
  recordingUrl: z.string().nullable(),
});
export type WorkshopItem = z.infer<typeof WorkshopItem>;

export const WorkshopsPage = z.object({
  signedIn: z.boolean(),
  child: z.boolean(),
  upcoming: z.array(WorkshopItem),
  past: z.array(WorkshopItem),
});
export type WorkshopsPage = z.infer<typeof WorkshopsPage>;

export const RegisterResult = z.object({ status: RegistrationStatus });
export type RegisterResult = z.infer<typeof RegisterResult>;

const HttpsUrl = z
  .string()
  .trim()
  .max(500)
  .regex(/^https:\/\/\S+$/, 'Bağlantı https:// ile başlamalı.');

export const WorkshopBody = z.object({
  title: z.string().trim().min(3).max(140),
  description: z.string().trim().max(2000).nullable(),
  language: z.string().min(2).max(10),
  genre: GenreCode.nullable(),
  minAge: z.number().int().min(10).max(99),
  maxAge: z.number().int().min(10).max(99).nullable(),
  hostId: Uuid,
  startsAt: IsoDateTime,
  durationMinutes: z.number().int().min(15).max(480),
  capacity: z.number().int().min(1).max(10_000).nullable(),
  joinUrl: HttpsUrl,
});
export type WorkshopBody = z.infer<typeof WorkshopBody>;

export const WorkshopCancelBody = z.object({ reason: z.string().trim().min(5).max(500) });
export type WorkshopCancelBody = z.infer<typeof WorkshopCancelBody>;
export const WorkshopRecordingBody = z.object({ url: HttpsUrl });
export type WorkshopRecordingBody = z.infer<typeof WorkshopRecordingBody>;
export const AttendanceBody = z.object({ accountId: Uuid, attended: z.boolean() });
export type AttendanceBody = z.infer<typeof AttendanceBody>;

export const WorkshopsAdmin = z.object({
  items: z.array(
    z.object({
      id: Uuid,
      title: z.string(),
      host: z.string(),
      startsAt: IsoDateTime,
      status: WorkshopStatus,
      registered: z.number().int(),
      waitlisted: z.number().int(),
      capacity: z.number().int().nullable(),
      childAllowed: z.boolean(),
      recordingUrl: z.string().nullable(),
      attendees: z.array(
        z.object({ accountId: Uuid, penName: z.string(), attended: z.boolean().nullable() }),
      ),
    }),
  ),
  /** Yürütücü olabilecekler: mentor görevi olan ya da bir dalda Usta. */
  hosts: z.array(z.object({ accountId: Uuid, penName: z.string() })),
  languages: z.array(z.object({ code: z.string(), name: z.string() })),
});
export type WorkshopsAdmin = z.infer<typeof WorkshopsAdmin>;

// ------------------------------------------------------------------ O-18
export const LittlePenItem = z.object({
  workId: Uuid,
  title: z.string(),
  genre: GenreCode,
  penName: z.string(),
  age: z.number().int(),
  publishedAt: IsoDateTime,
});
export const LittlePensQuery = z.object({ eser: Uuid.optional() });
export type LittlePensQuery = z.infer<typeof LittlePensQuery>;
export const LittlePensPage = z.object({
  items: z.array(LittlePenItem),
  selected: LittlePenItem.extend({ body: DocSchema }).nullable(),
});
export type LittlePensPage = z.infer<typeof LittlePensPage>;
