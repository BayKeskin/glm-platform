import { TextLink } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

/** Bulunamayan, yayında olmayan ya da okura kapalı düzeydeki sayfa: hangisi olduğunu açık etmez. */
export default async function NotFound() {
  const [t, viewer] = await Promise.all([getTranslations('notFound'), api.me().catch(() => null)]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.body}>{t('body')}</p>
        <div>
          <TextLink href="/">{t('home')}</TextLink>
        </div>
      </main>
    </>
  );
}
