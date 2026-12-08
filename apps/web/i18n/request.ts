import { cookies } from 'next/headers';
import { getRequestConfig } from 'next-intl/server';

/**
 * Arayüz dili: hesap ayarından (giriş yapmışsa) ya da çerezden; yoksa Türkçe.
 * Dil adresle değil ayarla seçilir (Mimari §6: arayüz dili ile içerik dili ayrıdır).
 */
export const locales = ['tr'] as const;
export const defaultLocale = 'tr';

export default getRequestConfig(async () => {
  const c = (await cookies()).get('qlm_lang')?.value;
  const locale = (locales as readonly string[]).includes(c ?? '') ? (c as string) : defaultLocale;
  // Pilot Türkiye'de; tarih ve saatler programın saat diliminde gösterilir (yazarın ve sunucunun saati karışmasın).
  return {
    locale,
    timeZone: 'Europe/Istanbul',
    messages: (await import(`../messages/${locale}.json`)).default,
  };
});
