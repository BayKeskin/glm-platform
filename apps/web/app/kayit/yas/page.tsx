import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, TextLink } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

/**
 * H-04 Yaş engeli. Doğum tarihi saklanmaz; aynı cihazdan kısa süre içinde yeniden denemede kayıt
 * doğrudan buraya gelir (qlm_age_block çerezi). Ekranın asıl eylemi okumaya devam etmektir.
 */
export default async function AgeBlock() {
  const [t, viewer] = await Promise.all([getTranslations('guardian.age'), api.me()]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.body}>{t('body')}</p>
        <h2 className={s.sectionTitle}>{t('pathTitle')}</h2>
        <p className={s.body}>{t('path')}</p>
        <h2 className={s.sectionTitle}>{t('showTitle')}</h2>
        <p className={s.body}>{t('show')}</p>
        <div className={s.actions}>
          <PrimaryButton href={href('O-01')}>{t('read')}</PrimaryButton>
          <TextLink href={href('H-02')}>{t('guardian')}</TextLink>
        </div>
      </main>
    </>
  );
}
