import { z } from 'zod';
import { Corner, GenreCode, LevelCode, Section } from '../taxonomy.js';

/** GET /v1/home: O-01 "günün sayısı". */
export const HomeQuery = z.object({
  corner: Corner.default('tefrika'),
  level: LevelCode.default('high'),
  section: Section.default('everyone'),
  date: z.iso.date().optional(), // geçmiş sayılar (O-04); boşsa yayımlanmış son liste günü
});
export type HomeQuery = z.infer<typeof HomeQuery>;

export const WorkRef = z.object({
  workId: z.string(),
  title: z.string(),
  penName: z.string(),
  partNo: z.number().int(),
});
export type WorkRef = z.infer<typeof WorkRef>;

export const ShortColumn = z.object({
  kind: z.enum(['new_works', 'readers_discovery', 'random']),
  work: WorkRef.extend({ synopsis: z.string().nullable() }).nullable(),
});

export const HomeIssue = z.object({
  /** Künye satırı */
  masthead: z.object({
    date: z.iso.date(),
    writingDay: z.number().int().nullable(), // "Yazım döneminin 40. günü"; dönem dışında null
    themeTitle: z.string().nullable(),
    programName: z.string(),
    organizer: z.string(),
  }),
  category: z.object({
    corner: Corner,
    genreName: z.string(),
    levelName: z.string(),
    section: Section,
    /** Çocuk kategorilerinde kapak ve numaralı liste yoktur; ilk 3 eşit büyüklükte dizilir. */
    childLayout: z.boolean(),
  }),
  /** Kapak yazısı: her zaman günün listesinin birincisi. Elle seçilemez. */
  cover: z
    .object({
      workId: z.string(),
      title: z.string(),
      synopsis: z.string().nullable(),
      penName: z.string(),
      partNo: z.number().int(),
      partTitle: z.string().nullable(),
      readingMinutes: z.number().int(),
      opening: z.string(), // bölümün ilk paragrafı
      /** Okurun bu eserde kaldığı yer; varsa düğme "Okumaya devam et", yoksa "Oku". */
      continuePartNo: z.number().int().nullable(),
    })
    .nullable(),
  top10: z.array(WorkRef.extend({ rank: z.number().int() })),
  columns: z.array(ShortColumn),
  /** Onaylanmış içerik yoksa boş durum; metni web katmanı türe göre yerelleştirir. */
  empty: z.object({ genre: GenreCode, writingEndsAt: z.iso.date().nullable() }).nullable(),
});
export type HomeIssue = z.infer<typeof HomeIssue>;
