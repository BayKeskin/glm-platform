import { FindingCategory } from '@qlm/contracts';
import { z } from 'zod';

export const SCREEN_PROMPT_VERSION = 'screen-1';

/** Sistem yönergesi. Model karar vermez; işaret ve kısa not üretir. */
export const SCREEN_SYSTEM = `Sen bir edebiyat platformunun yayın ön tarama yardımcısısın. Gönderilen bölüm metnini incele ve YALNIZCA aşağıdaki JSON'u döndür, başka metin yazma.
Karar verme; yalnızca editör için işaret ve kısa not üret. Kişisel veriler [e-posta], [telefon] gibi yer tutucularla ayıklanmıştır.
Bakılacaklar: müstehcenlik (obscenity), şiddet (violence), hakaret (insult), nefret söylemi (hate), kişisel bilgi (personal_data), ayet ve hadis alıntısı (scripture), düzeye uygunluk (level_fit), metnin dili beyan edilen dilden farklı mı (language), yapay zekâ ile üretilmiş olma ihtimali (ai_generated; yalnızca ihtimal), koruma işaretleri: istismar, kendine zarar, zorbalık, aldatma (safeguarding).
Biçim:
{"flag":"green"|"yellow"|"red","note":"editör için en çok iki cümle","findings":[{"category":"...","severity":"info"|"low"|"medium"|"high","excerpt":"metinden birebir kısa alıntı","explanation":"bir cümle","concern":"abuse"|"self_harm"|"bullying"|"grooming"|"other"}],"ai_likelihood":0..1,"suggested_level":"primary"|"middle"|"high"|"adult"|null,"language_ok":true|false}
"concern" yalnızca safeguarding bulgusunda yazılır. Emin değilsen bulguyu "low" önemle yaz; sorun yoksa findings boş ve flag "green" olsun.`;

const Category = FindingCategory.exclude(['plagiarism', 'rejected_resubmitted']);

export const AiScreen = z.object({
  flag: z.enum(['green', 'yellow', 'red']),
  note: z.string().max(1000).nullable().optional(),
  findings: z
    .array(
      z.object({
        category: Category,
        severity: z.enum(['info', 'low', 'medium', 'high']),
        excerpt: z.string().max(600),
        explanation: z.string().max(600),
        concern: z.enum(['abuse', 'self_harm', 'bullying', 'grooming', 'other']).optional(),
      }),
    )
    .max(40)
    .default([]),
  ai_likelihood: z.number().min(0).max(1).nullable().optional(),
  suggested_level: z.enum(['primary', 'middle', 'high', 'adult']).nullable().optional(),
  language_ok: z.boolean().optional(),
});
export type AiScreen = z.infer<typeof AiScreen>;

/** Model yanıtından JSON'u çıkarır; geçersizse null (çağıran "taranmadı"ya düşer). */
export function parseScreen(text: string): AiScreen | null {
  const a = text.indexOf('{');
  const b = text.lastIndexOf('}');
  if (a < 0 || b <= a) return null;
  try {
    const r = AiScreen.safeParse(JSON.parse(text.slice(a, b + 1)));
    return r.success ? r.data : null;
  } catch {
    return null;
  }
}

/** Alıntının düz metindeki konumu; bulunamazsa null. */
export function locate(text: string, excerpt: string): { start: number; end: number } | null {
  const e = excerpt.trim();
  if (!e) return null;
  const i = text.indexOf(e);
  return i < 0 ? null : { start: i, end: i + e.length };
}

const rank = { green: 0, unscanned: 1, yellow: 2, red: 3 } as const;
/** İki işaretten ağır olanı. */
export const worst = (
  a: 'green' | 'yellow' | 'red' | 'unscanned',
  b: 'green' | 'yellow' | 'red' | 'unscanned',
) => (rank[a] >= rank[b] ? a : b);
