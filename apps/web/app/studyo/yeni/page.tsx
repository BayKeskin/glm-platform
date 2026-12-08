import { href } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { Wizard } from '@/components/studio/Wizard';
import { api } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.wizard');
  return { title: t('metaTitle') };
}

/** S-02 Eser başlatma sihirbazı. */
export default async function NewWork() {
  const viewer = await requireViewer();
  const [t, options] = await Promise.all([getTranslations('studio.wizard'), api.wizard()]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {!options.season && <p className={s.warn}>{t('noSeason')}</p>}
        {options.season?.phase === 'not_open' && <p className={s.warn}>{t('notOpen')}</p>}
        {options.accountNoncompeting && <p className={s.warn}>{t('nc_account')}</p>}
        <Wizard options={options} />
      </main>
    </>
  );
}
