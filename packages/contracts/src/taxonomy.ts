import { z } from 'zod';

/** Veritabanındaki genres.code değerleri. Yeni tür, kod değil kayıt olarak eklenir; bu liste pilotun türleridir. */
export const GenreCode = z.enum(['story', 'essay', 'poem', 'letter', 'question']);
export type GenreCode = z.infer<typeof GenreCode>;

export const LevelCode = z.enum(['primary', 'middle', 'high', 'adult']);
export type LevelCode = z.infer<typeof LevelCode>;

/** works.section: Yazarlar Bölümü, Herkesin Kalemi, Küçük Kalemler. */
export const Section = z.enum(['authors', 'everyone', 'little_pens']);
export type Section = z.infer<typeof Section>;

/**
 * Köşeler: okurun gördüğü dergi bölümleri. Her köşe bir türe karşılık gelir.
 * Varsayım: "Tefrika" köşesi pilotta yalnızca hikâye türünü gösterir (roman Faz 2).
 */
export const Corner = z.enum(['tefrika', 'deneme', 'siir', 'mektup', 'soru']);
export type Corner = z.infer<typeof Corner>;
export const cornerGenre: Record<Corner, GenreCode> = {
  tefrika: 'story',
  deneme: 'essay',
  siir: 'poem',
  mektup: 'letter',
  soru: 'question',
};
export const corners: readonly Corner[] = Corner.options;
