import { href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { resetConfirmAction, resetRequestAction } from '@/lib/actions/account';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

/** H-11 Şifre sıfırlama: önce bağlantı iste, bağlantıdan gelince yeni şifre. */
export default async function Reset({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, viewer] = await Promise.all([getTranslations('account.reset'), api.me()]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <h1 className={s.title}>{t('title')}</h1>
        {sp.bag ? (
          <Form action={resetConfirmAction} submit={t('save')}>
            <input type="hidden" name="bag" value={sp.bag} />
            <Field
              name="password"
              label={t('newPassword')}
              type="password"
              autoComplete="new-password"
              help={t('passwordHelp')}
              required
            />
            <Field
              name="password2"
              label={t('newPassword2')}
              type="password"
              autoComplete="new-password"
              required
            />
          </Form>
        ) : (
          <>
            <p className={s.small}>{t('lede')}</p>
            <Form
              action={resetRequestAction}
              submit={t('send')}
              secondary={<TextLink href={href('H-10')}>{t('back')}</TextLink>}
            >
              <Field name="identifier" label={t('identifier')} autoComplete="username" required />
            </Form>
          </>
        )}
      </main>
    </>
  );
}
