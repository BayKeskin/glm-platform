import { z } from 'zod';
import { IsoDate, IsoDateTime, Uuid } from '../common.js';
import { DocSchema } from '../doc.js';
import { ReviewReport } from '../review/review.js';
import { GenreCode, LevelCode } from '../taxonomy.js';

/**
 * Dilim 11 (Faz 2), yayın ve yönetim: Y-09 ikinci inceleme (C8), Y-11 vardiya çizelgesi (F3),
 * K-07 dil ve bölge (F4), K-16 analiz (F10).
 */

// ------------------------------------------------------------------ Y-09
export const SecondOutcome = z.enum(['publish', 'request_changes', 'reject']);
export type SecondOutcome = z.infer<typeof SecondOutcome>;

export const SecondReviewQuery = z.object({ id: Uuid.optional() });
export type SecondReviewQuery = z.infer<typeof SecondReviewQuery>;

export const SecondReviewPage = z.object({
  items: z.array(
    z.object({
      id: Uuid,
      workTitle: z.string(),
      partNo: z.number().int(),
      origin: z.enum(['removal', 'weekly']),
      sampledAt: IsoDateTime,
      mine: z.boolean(),
    }),
  ),
  /** İlk editörün kararı, kendi karar kaydedilmeden gösterilmez. */
  current: z
    .object({
      id: Uuid,
      workTitle: z.string(),
      partNo: z.number().int(),
      genre: GenreCode,
      level: LevelCode,
      text: DocSchema,
      report: ReviewReport.nullable(),
      result: z
        .object({
          mine: SecondOutcome,
          myNote: z.string().nullable(),
          first: z.string(),
          firstNote: z.string().nullable(),
          agrees: z.boolean(),
          boardCaseOpened: z.boolean(),
        })
        .nullable(),
    })
    .nullable(),
  /** Koordinatöre: editör başına uyuşmazlık (yalnızca sonuçlanmış ikinci incelemeler). */
  editors: z
    .array(
      z.object({
        penName: z.string(),
        reviewed: z.number().int(),
        disagreements: z.number().int(),
      }),
    )
    .nullable(),
});
export type SecondReviewPage = z.infer<typeof SecondReviewPage>;

export const SecondReviewBody = z.object({
  outcome: SecondOutcome,
  note: z.string().trim().max(2000).nullable(),
});
export type SecondReviewBody = z.infer<typeof SecondReviewBody>;

export const SampleResult = z.object({ sampled: z.number().int() });
export type SampleResult = z.infer<typeof SampleResult>;

// ------------------------------------------------------------------ Y-11
export const ShiftSlot = z.enum(['morning', 'noon', 'evening']);
export type ShiftSlot = z.infer<typeof ShiftSlot>;

export const ShiftsQuery = z.object({ hafta: IsoDate.optional() });
export type ShiftsQuery = z.infer<typeof ShiftsQuery>;

export const ShiftsPage = z.object({
  weekStart: IsoDate,
  canAssign: z.boolean(),
  slots: z.array(z.object({ slot: ShiftSlot, from: z.string(), to: z.string() })),
  days: z.array(
    z.object({
      date: IsoDate,
      weekend: z.boolean(),
      /** O gün vardiyadaki editörlerden hiçbirinde pedagoji uzmanlığı yok (çocuk düzeyleri). */
      noSpecialist: z.boolean(),
      slots: z.array(
        z.object({
          slot: ShiftSlot,
          shifts: z.array(
            z.object({
              id: Uuid,
              penName: z.string(),
              language: z.string(),
              specialties: z.array(z.string()),
              handoverReason: z.string().nullable(),
              backupCalledAt: IsoDateTime.nullable(),
              mine: z.boolean(),
            }),
          ),
        }),
      ),
    }),
  ),
  weekendEmpty: z.boolean(),
  emptySlots: z.number().int(),
  editors: z.array(
    z.object({ accountId: Uuid, penName: z.string(), languages: z.array(z.string()) }),
  ),
});
export type ShiftsPage = z.infer<typeof ShiftsPage>;

export const AssignShiftBody = z.object({
  date: IsoDate,
  slot: ShiftSlot,
  accountId: Uuid,
  language: z.string().min(2).max(10),
});
export type AssignShiftBody = z.infer<typeof AssignShiftBody>;

export const HandoverBody = z.object({ reason: z.string().trim().min(5).max(500) });
export type HandoverBody = z.infer<typeof HandoverBody>;

// ------------------------------------------------------------------ K-07
export const LanguageCheck = z.object({
  key: z.enum([
    'ui_translation',
    'ui_legal',
    'editors',
    'guide',
    'screening_test',
    'content_legal',
    'search',
  ]),
  met: z.boolean(),
  value: z.number().int().nullable(),
});
export type LanguageCheck = z.infer<typeof LanguageCheck>;

export const LanguagesPage = z.object({
  languages: z.array(
    z.object({
      code: z.string(),
      name: z.string(),
      direction: z.enum(['ltr', 'rtl']),
      uiEnabled: z.boolean(),
      contentEnabled: z.boolean(),
      searchConfig: z.string().nullable(),
      wordCountMode: z.enum(['space', 'segmenter']),
      uiChecks: z.array(LanguageCheck),
      contentChecks: z.array(LanguageCheck),
      /** İçeriğe açık dilde etkin editör sayısı ikinin altına düştü: yeni eser başlatma durur. */
      lowEditors: z.boolean(),
    }),
  ),
  regions: z.array(
    z.object({
      code: z.string(),
      name: z.string(),
      timezone: z.string(),
      defaultLanguage: z.string(),
      minAccountAge: z.number().int(),
      guardianUntilAge: z.number().int(),
      penNameRequiredUntilAge: z.number().int(),
      fullVoteMinAge: z.number().int(),
      channels: z.array(z.string()),
      dataResidency: z.string(),
      legalReviewedAt: IsoDateTime.nullable(),
      isOpen: z.boolean(),
    }),
  ),
});
export type LanguagesPage = z.infer<typeof LanguagesPage>;

export const LanguageBody = z.object({
  code: z
    .string()
    .trim()
    .regex(/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/, 'Dil kodu BCP-47 biçiminde olmalı (ör. en, ar).'),
  name: z.string().trim().min(2).max(60),
  direction: z.enum(['ltr', 'rtl']),
  searchConfig: z.string().trim().max(60).nullable(),
  wordCountMode: z.enum(['space', 'segmenter']),
});
export type LanguageBody = z.infer<typeof LanguageBody>;

export const LanguageCheckBody = z.object({
  check: z.enum(['ui_translation', 'guide', 'screening_test']),
  note: z.string().trim().max(500).nullable(),
});
export type LanguageCheckBody = z.infer<typeof LanguageCheckBody>;

export const LanguageOpenBody = z.object({ target: z.enum(['ui', 'content']) });
export type LanguageOpenBody = z.infer<typeof LanguageOpenBody>;

const Age = z.number().int().min(6).max(21);
export const RegionBody = z
  .object({
    code: z
      .string()
      .trim()
      .regex(/^[A-Z]{2}$/, 'Bölge kodu iki büyük harf olmalı (ISO 3166-1, ör. DE).'),
    name: z.string().trim().min(2).max(80),
    timezone: z.string().trim().min(3).max(60),
    defaultLanguage: z.string().min(2).max(10),
    minAccountAge: Age,
    guardianUntilAge: Age,
    penNameRequiredUntilAge: Age,
    fullVoteMinAge: Age,
    channels: z.array(z.enum(['email', 'phone'])).min(1),
    dataResidency: z.string().trim().min(2).max(40),
    legalReviewedAt: IsoDate.nullable(),
  })
  .refine((b) => b.minAccountAge <= b.guardianUntilAge, {
    path: ['guardianUntilAge'],
    message: 'Veli onayı yaşı en küçük hesap yaşından küçük olamaz.',
  });
export type RegionBody = z.infer<typeof RegionBody>;

// ------------------------------------------------------------------ K-16
export const AnalyticsBy = z.enum(['level', 'genre', 'region', 'language']);
export type AnalyticsBy = z.infer<typeof AnalyticsBy>;

export const AnalyticsQuery = z.object({
  sezon: Uuid.optional(),
  from: IsoDate.optional(),
  to: IsoDate.optional(),
  by: AnalyticsBy.optional(),
});
export type AnalyticsQuery = z.infer<typeof AnalyticsQuery>;

const Count = z.number().int().nullable();
export const AnalyticsPage = z.object({
  seasonId: Uuid.nullable(),
  from: IsoDate,
  to: IsoDate,
  by: AnalyticsBy,
  /** Bu sayının altındaki gruplar gizlenir (null). */
  minGroup: z.number().int(),
  participation: z.object({ accounts: Count, writers: Count, readers: Count }),
  breakdown: z.array(
    z.object({
      key: z.string(),
      writers: Count,
      works: Count,
      parts: Count,
      completionPct: z.number().nullable(),
    }),
  ),
  followDaysAvg: z.number().nullable(),
  review: z.object({
    decisions: Count,
    medianHours: z.number().nullable(),
    changesPct: z.number().nullable(),
    rejectPct: z.number().nullable(),
  }),
  fraudAttempts: Count,
  aiCostPerPartMicros: z.number().nullable(),
  topics: z.array(z.object({ label: z.string(), works: z.number().int() })),
  questions: z.object({ published: Count, licensed: z.number().int() }),
});
export type AnalyticsPage = z.infer<typeof AnalyticsPage>;
