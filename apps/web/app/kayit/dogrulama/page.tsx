import { href } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { resendAction, verifyAction } from '@/lib/actions/account';
import { api } from '@/lib/api';
import { challengeId } from '@/lib/session';

/** H-03 Doğrulama kodu. Kodu gönderilen adres maskeli, kalan süre dakika olarak yazılır. */
export default async function Verify() {
  const id = await challengeId();
  if (!id) redirect(href('H-02'));
  const [t, viewer, info] = await Promise.all([
    getTranslations('account.verify'),
    api.me(),
    api.challenge(id).catch(() => null),
  ]);
  if (!info) redirect(href('H-02'));
  const minutes = Math.max(
    0,
    Math.ceil((new Date(info.expiresAt).getTime() - Date.now()) / 60_000),
  );
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.body}>{t('sent', { target: info.maskedTarget, minutes })}</p>
        <Form
          action={verifyAction}
          submit={t('confirm')}
          secondary={<TextLink href={href('H-02')}>{t('change')}</TextLink>}
        >
          <Field
            name="code"
            label={t('code')}
            inputMode="numeric"
            autoComplete="one-time-code"
            maxLength={7}
            help={t('attempts', { count: info.attemptsLeft })}
            required
          />
        </Form>
        <Form action={resendAction} secondary={<TextLink submit>{t('resend')}</TextLink>}>
          {null}
        </Form>
        <p className={s.note}>{t('lock')}</p>
      </main>
    </>
  );
}
