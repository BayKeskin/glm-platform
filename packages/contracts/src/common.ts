import { z } from 'zod';

export const Uuid = z.uuid();
export const IsoDate = z.iso.date(); // 2027-03-12 (programın saat dilimine göre gün)
export const IsoDateTime = z.iso.datetime({ offset: true });

/**
 * Bütün hata yanıtlarının biçimi. Arayüz iki cümle gösterir: ne oldu, ne yapılabilir;
 * olay numarası ikincil renkte yazılır (Tasarım > Ortak bileşenler > Hata).
 */
export const ApiError = z.object({
  error: z.object({
    code: z.string(), // makine için: 'not_found', 'forbidden', 'validation', 'conflict', 'internal'
    message: z.string(), // kullanıcının dilinde, iki cümleyi geçmez
    incident: z.string().optional(), // olay numarası
    fields: z.record(z.string(), z.string()).optional(), // alan altı uyarılar
  }),
});
export type ApiError = z.infer<typeof ApiError>;

export const Page = <T extends z.ZodType>(item: T) =>
  z.object({ items: z.array(item), next: z.string().nullable() });
