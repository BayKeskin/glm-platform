import { href } from '@qlm/contracts';
import { Kicker, Rule, TextLink } from '@qlm/ui';
import { cookies } from 'next/headers';
import { getTranslations } from 'next-intl/server';
import { Field, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { waitlistAction, welcomeAction } from '@/lib/actions/account';
import { api } from '@/lib/api';

/** H-01 Karşılama ve dil seçimi. */
export default async function Welcome() {
  const [t, viewer, data, jar] = await Promise.all([
    getTranslations('account.welcome'),
    api.me(),
    api.regions(),
    cookies(),
  ]);
  const lang = jar.get('qlm_lang')?.value ?? data.languages[0]?.code;
  const country = jar.get('qlm_region')?.value ?? data.regions.find((r) => r.isOpen)?.code;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker', { year: new Date().getFullYear() })}</Kicker>
        <h1 className={s.cover}>{t('title')}</h1>
        <p className={s.lede}>
          {data.themeTitle ? t('ledeTheme', { theme: data.themeTitle }) : t('lede')}
        </p>
        <Rule />
        <Form
          action={welcomeAction}
          submit={t('create')}
          secondary={
            <>
              <TextLink href={href('H-10')}>{t('login')}</TextLink>
              <TextLink href={href('O-01')}>{t('browse')}</TextLink>
            </>
          }
        >
          <Select
            name="language"
            label={t('language')}
            help={t('languageHelp')}
            defaultValue={lang}
            options={data.languages.map((l) => ({ value: l.code, label: l.name }))}
          />
          <Select
            name="country"
            label={t('country')}
            help={t('countryHelp')}
            defaultValue={country}
            options={data.regions.map((r) => ({ value: r.code, label: r.name }))}
          />
        </Form>
        <section className={s.section}>
          <h2 className={s.small}>{t('closedTitle')}</h2>
          <p className={s.small}>{t('closedBody')}</p>
          <Form action={waitlistAction} secondary={<TextLink submit>{t('notify')}</TextLink>}>
            <Field name="email" type="email" label={t('email')} autoComplete="email" />
          </Form>
        </section>
      </main>
    </>
  );
}
