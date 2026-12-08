import { z } from 'zod';
import { CoAuthor } from '../phase3/coauthor.js';
import { Corner, GenreCode, LevelCode, Section } from '../taxonomy.js';

/** Kategori seçimi: O-03 ve O-04 aynı üçlüyü kullanır. Boş bırakılırsa pilot varsayılanı. */
export const CategoryQuery = z.object({
  level: LevelCode.default('high'),
  section: Section.default('everyone'),
});

const Category = z.object({
  corner: Corner,
  genreName: z.string(),
  levelCode: LevelCode,
  levelName: z.string(),
  /** Düzey okur yaşıdır, yazarın yaşı değil: "14-17 yaş okurlar". Üst sınır yoksa null. */
  readerMinAge: z.number().int(),
  readerMaxAge: z.number().int().nullable(),
  section: Section,
  /** Çocuk kategorileri: sıralama seçeneği yok, liste yalnızca ilk 3. */
  childLayout: z.boolean(),
  /** İlkokul düzeyi: "çocuğunuzla birlikte okuyun" notu. */
  readTogether: z.boolean(),
});

export const WorkStatus = z.enum(['ongoing', 'completed', 'incomplete']);
export type WorkStatus = z.infer<typeof WorkStatus>;

/** Eser kartı: kategori sayfası ve liste sayfası. */
export const WorkCard = z.object({
  workId: z.string(),
  title: z.string(),
  penName: z.string(),
  synopsis: z.string().nullable(),
  partCount: z.number().int(),
  status: WorkStatus,
  lastPartDate: z.iso.date(),
  /** Bugünün ilk 10 listesinde mi ("Günün İlk 10'u" rozeti). */
  inTop10: z.boolean(),
});
export type WorkCard = z.infer<typeof WorkCard>;

// --- O-02 ---
export const ThemeResource = z.object({
  id: z.string(),
  kind: z.enum([
    'verse',
    'hadith',
    'writing_guide',
    'sample_text',
    'sample_question',
    'common_mistakes',
  ]),
  genre: GenreCode.nullable(),
  level: LevelCode.nullable(),
  title: z.string(), // ayet ve hadiste kaynak
  body: z.string(),
});
export type ThemeResource = z.infer<typeof ThemeResource>;

export const ThemePage = z.object({
  seasonYear: z.number().int(),
  seasonName: z.string(),
  title: z.string(),
  body: z.string(),
  /** Tema seçilen dilde yoksa varsayılan dilde gösterilir ve not düşülür. */
  language: z.string(),
  isFallbackLanguage: z.boolean(),
  resources: z.array(ThemeResource),
  calendar: z.object({
    writingStartsAt: z.iso.date().nullable(),
    writingEndsAt: z.iso.date().nullable(),
    completionEndsAt: z.iso.date().nullable(),
    readingEndsAt: z.iso.date().nullable(),
    resultsAt: z.iso.date().nullable(),
  }),
  openCategories: z.array(z.object({ corner: Corner, level: LevelCode, section: Section })),
});
export type ThemePage = z.infer<typeof ThemePage>;

// --- O-03 ---
export const CornerQuery = CategoryQuery.extend({
  sort: z.enum(['newest', 'today', 'completed']).default('newest'),
});
export type CornerQuery = z.infer<typeof CornerQuery>;

export const CornerPage = z.object({
  category: Category,
  sort: z.enum(['newest', 'today', 'completed']),
  works: z.array(WorkCard),
  /** Onaylanmış eser yoksa boş durum; metni web türe göre yerelleştirir. */
  empty: z.object({ genre: GenreCode, writingEndsAt: z.iso.date().nullable() }).nullable(),
});
export type CornerPage = z.infer<typeof CornerPage>;

// --- O-04 ---
export const ListKind = z.enum(['top10', 'new_works', 'readers_discovery']);
export type ListKind = z.infer<typeof ListKind>;

export const ListQuery = CategoryQuery.extend({
  corner: Corner.default('tefrika'),
  kind: ListKind.default('top10'),
});
export type ListQuery = z.infer<typeof ListQuery>;

export const ListPage = z.object({
  kind: ListKind,
  category: Category,
  requestedDate: z.iso.date(),
  /** Gösterilen listenin günü; istenen gün hazır değilse bir önceki yayımlanmış gün. */
  date: z.iso.date().nullable(),
  previousDate: z.iso.date().nullable(),
  nextDate: z.iso.date().nullable(),
  entries: z.array(
    z.object({
      rank: z.number().int(),
      workId: z.string(),
      title: z.string(),
      penName: z.string(),
      partNo: z.number().int(),
    }),
  ),
  /** "Bu liste nasıl hesaplanır": ağırlıklar ranking_formulas tablosundan gelir (yüzde). */
  formula: z
    .object({
      verifiedReads: z.number(),
      votes: z.number(),
      continuation: z.number(),
      consistency: z.number(),
      lookbackDays: z.number().int(),
    })
    .nullable(),
});
export type ListPage = z.infer<typeof ListPage>;

// --- O-05 ---
export const WorkPage = z.object({
  workId: z.string(),
  title: z.string(),
  penName: z.string(),
  synopsis: z.string().nullable(),
  corner: Corner,
  genreName: z.string(),
  levelCode: LevelCode,
  levelName: z.string(),
  languageCode: z.string(),
  status: WorkStatus,
  /** Yarışma dışı eser: etiket gösterilir. */
  isNoncompeting: z.boolean(),
  parts: z.array(
    z.object({
      partNo: z.number().int(),
      title: z.string().nullable(),
      publishedAt: z.iso.date(),
      /** Okurun bu bölümde okuma kaydı var mı (giriş yoksa hep false). */
      read: z.boolean(),
    }),
  ),
  /** Okurun kaldığı yerden devam bölümü; yoksa "Oku" ilk bölüme gider. */
  continuePartNo: z.number().int().nullable(),
  stats: z.object({
    readers: z.number().int(),
    /** Üç soruluk oyda "başkasına öneririm" 4-5 verenlerin yüzdesi; oy yoksa null. */
    likedPercent: z.number().int().nullable(),
  }),
  /** Günün İlk 10'unda bulunduğu günler (yeniden eskiye). */
  listDates: z.array(z.iso.date()),
  aiDeclaration: z
    .object({
      none: z.boolean(),
      spellcheck: z.boolean(),
      ideation: z.boolean(),
      other: z.boolean(),
      detail: z.string().nullable(),
    })
    .nullable(),
  /** Yazar kendi eserinde "Stüdyo'da aç" bağlantısını görür. */
  isAuthor: z.boolean(),
  /** Ortak eserde imza satırı (rumuzla, rolle); tek yazarlı eserde boş. */
  coAuthors: z.array(CoAuthor).default([]),
  /** İlkokul düzeyi eser: "birlikte okuyun" notu. */
  readTogether: z.boolean(),
  /** Giriş yapmış okurun takip ve okuma listesi durumu (misafirde false). */
  following: z.boolean(),
  inReadingList: z.boolean(),
});
export type WorkPage = z.infer<typeof WorkPage>;

// --- O-06 ---
export const PartPage = z.object({
  /** Oy, yorum ve okuma sinyalleri bölüm kimliğiyle gider (dilim 3). */
  partId: z.string(),
  workId: z.string(),
  workTitle: z.string(),
  penName: z.string(),
  corner: Corner,
  levelCode: LevelCode,
  levelName: z.string(),
  languageCode: z.string(),
  partNo: z.number().int(),
  partTitle: z.string().nullable(),
  publishedAt: z.iso.date(),
  readingMinutes: z.number().int(),
  /** Belge: Doc şeması web katmanında Prose ile dizilir. */
  body: z.unknown(),
  isFinal: z.boolean(),
  /** Tamamlandı notu için eserin durumu. */
  workStatus: WorkStatus,
  previousPartNo: z.number().int().nullable(),
  nextPartNo: z.number().int().nullable(),
  isAuthor: z.boolean(),
});
export type PartPage = z.infer<typeof PartPage>;
