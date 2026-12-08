import { href, type InteractionView } from '@qlm/contracts';
import { Kicker, PrimaryButton, Rule, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { oidcAbortAction, oidcConfirmAction, oidcLoginAction } from '@/lib/actions/identity';
import { api } from '@/lib/api';

type Props = {
  params: Promise<{ uid: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('identity.consent');
  return { title: t('metaTitle') };
}

/**
 * H-16 Uygulamayla giriş ve izin (G5). Kimlik sağlayıcısı kullanıcıyı buraya yollar. Oturum yoksa önce giriş (ikinci
 * adım gerekirse H-10'dan sonra buraya dönülür); oturum varsa uygulamanın göreceği bilgiler sade dille sayılır.
 * Gerçek ad, okul, şehir ve doğum tarihi hiçbir kapsamda yoktur. Sağlayıcının etkileşim çerezleri API'ye aktarılır.
 */
export default async function ConsentScreen({ params, searchParams }: Props) {
  const [{ uid }, sp] = await Promise.all([params, searchParams]);
  const [t, ts, viewer] = await Promise.all([
    getTranslations('identity.consent'),
    getTranslations('identity.scope'),
    api.me(),
  ]);

  if (!viewer)
    return (
      <>
        <SiteHeader viewer={viewer} />
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <p className={s.body}>{t('loginLede')}</p>
          <Form
            action={oidcLoginAction.bind(null, uid)}
            submit={t('login')}
            secondary={<TextLink href={href('H-11')}>{t('forgot')}</TextLink>}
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
        </main>
      </>
    );

  // Etkileşim bulunamazsa ya da süresi dolduysa (10 dakika) kullanıcı uygulamaya dönüp yeniden başlar.
  let d: InteractionView | null = null;
  try {
    d = (await api.oidcInteraction()).data;
  } catch {
    d = null;
  }
  if (!d || d.uid !== uid)
    return (
      <>
        <SiteHeader viewer={viewer} />
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <p className={s.body}>{t('expired')}</p>
          <p className={s.actions}>
            <TextLink href={href('O-01')}>{t('toHome')}</TextLink>
          </p>
        </main>
      </>
    );

  const hidden = <input type="hidden" name="uid" value={uid} />;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.cover}>{t('title', { client: d.clientName })}</h1>
        {sp.hata && (
          <p role="alert" className={s.note}>
            {sp.hata}
          </p>
        )}
        {d.blocked ? (
          <>
            <p className={s.body}>{t(`blocked_${d.blocked}`)}</p>
            <form action={oidcAbortAction} className={s.actions}>
              {hidden}
              <PrimaryButton type="submit">{t('back')}</PrimaryButton>
            </form>
          </>
        ) : (
          <>
            <p className={s.body}>{t('willSee', { client: d.clientName })}</p>
            <ul className={s.body}>
              {d.scopes.map((x) => (
                <li key={x.scope}>{ts.has(x.scope) ? ts(x.scope) : x.label}</li>
              ))}
            </ul>
            <Rule />
            <p className={s.small}>
              {t('never')} <TextLink href={href('H-17')}>{t('toConnections')}</TextLink>
            </p>
            <div className={s.actions}>
              <form action={oidcConfirmAction}>
                {hidden}
                <PrimaryButton type="submit">{t('allow')}</PrimaryButton>
              </form>
              <form action={oidcAbortAction}>
                {hidden}
                <TextLink submit>{t('cancel')}</TextLink>
              </form>
            </div>
          </>
        )}
      </main>
    </>
  );
}
