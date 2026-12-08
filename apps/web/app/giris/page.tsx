import { href } from '@qlm/contracts';
import { Rule, TextLink } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { loginAction, resendAction, verifyAction } from '@/lib/actions/account';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

/** H-10 Giriş. Yeni cihazda ve görevli hesaplarda ikinci adım: e-postaya gelen kod. */
export default async function Login({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, viewer] = await Promise.all([getTranslations('account.login'), api.me()]);
  const codeStep = sp.adim === 'kod';
  const reason = ['new_device', 'second_step', 'unverified'].includes(sp.neden ?? '')
    ? sp.neden
    : 'new_device';
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <h1 className={s.cover}>{t('title')}</h1>
        {sp.sifre === 'yenilendi' && <p className={s.note}>{t('passwordRenewed')}</p>}
        {codeStep ? (
          <>
            <p className={s.body}>{t(`reason_${reason}`)}</p>
            <Form
              action={verifyAction}
              submit={t('confirm')}
              secondary={<TextLink href={href('H-10')}>{t('back')}</TextLink>}
            >
              <Field
                name="code"
                label={t('code')}
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={7}
                required
              />
            </Form>
            <Form action={resendAction} secondary={<TextLink submit>{t('resend')}</TextLink>}>
              {null}
            </Form>
          </>
        ) : (
          <>
            <Form
              action={loginAction}
              submit={t('submit')}
              secondary={
                <>
                  <TextLink href={href('H-11')}>{t('forgot')}</TextLink>
                  <TextLink href={href('H-01')}>{t('create')}</TextLink>
                </>
              }
            >
              <Field name="identifier" label={t('identifier')} autoComplete="username" required />
              <Field
                name="password"
                label={t('password')}
                type="password"
                autoComplete="current-password"
                required
              />
            </Form>
            <Rule />
            <p className={s.small}>{t('newDevice')}</p>
          </>
        )}
      </main>
    </>
  );
}
