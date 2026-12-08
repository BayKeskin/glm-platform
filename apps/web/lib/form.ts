import 'server-only';
import { ApiFailure } from './api';

/** Eylemlerin döndürdüğü form durumu: alan altı uyarılar, genel ileti ve yeniden doldurulacak değerler. */
export type FormState = {
  message?: string;
  fields?: Record<string, string>;
  values?: Record<string, string>;
  notice?: string;
  suggestions?: string[];
  /** Bir kez gösterilen değer (istemci sırrı, dış anahtar): sayfadan ayrılınca bir daha görünmez. */
  reveal?: { label: string; value: string };
} | null;

const text = (f: FormData, k: string) => String(f.get(k) ?? '').trim();

export { text };

/** API hatasını form durumuna çevirir; beklenmeyen hata yeniden fırlatılır (error.tsx gösterir). */
export function failure(e: unknown, values?: Record<string, string>): FormState {
  if (e instanceof ApiFailure && e.body && e.status < 500)
    return { message: e.body.error.message, fields: e.body.error.fields, values };
  throw e;
}
