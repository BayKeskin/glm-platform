import { href } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { registerAction } from '@/lib/actions/account';
import { api } from '@/lib/api';
import { ageBlocked } from '@/lib/session';

/** H-02 Kayıt: temel bilgiler. */
export default async function Register() {
  if (await ageBlocked()) redirect(href('H-04'));
  const [t, f, viewer, data, jar] = await Promise.all([
    getTranslations('account.register'),
    getFormatter(),
    api.me(),
    api.regions(),
    cookies(),
  ]);
  const code = jar.get('qlm_region')?.value ?? 'TR';
  const channels = data.regions.find((r) => r.code === code)?.channels ?? ['email'];
  const months = Array.from({ length: 12 }, (_, i) => ({
    value: String(i + 1),
    label: f.dateTime(new Date(Date.UTC(2000, i, 15)), { month: 'long', timeZone: 'UTC' }),
  }));
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.small}>{t('why')}</p>
        <Form
          action={registerAction}
          submit={t('next')}
          secondary={<TextLink href={href('H-10')}>{t('haveAccount')}</TextLink>}
        >
          <Field
            name="day"
            label={t('day')}
            inputMode="numeric"
            maxLength={2}
            autoComplete="bday-day"
            required
          />
          <Select name="month" label={t('month')} options={months} />
          <Field
            name="year"
            label={t('year')}
            inputMode="numeric"
            maxLength={4}
            autoComplete="bday-year"
            required
          />
          {channels.length > 1 && (
            <Group name="channel" legend={t('channel')}>
              {channels.map((c, i) => (
                <Check
                  key={c}
                  type="radio"
                  name="channel"
                  value={c}
                  label={t(`channel_${c}`)}
                  defaultChecked={i === 0}
                />
              ))}
            </Group>
          )}
          <Field
            name="address"
            label={channels.length > 1 ? t('addressBoth') : t('email')}
            type="text"
            autoComplete="email"
            required
          />
          <Field
            name="password"
            label={t('password')}
            type="password"
            autoComplete="new-password"
            help={t('passwordHelp')}
            required
          />
        </Form>
        <p className={s.small}>{t('sameMessage')}</p>
      </main>
    </>
  );
}
