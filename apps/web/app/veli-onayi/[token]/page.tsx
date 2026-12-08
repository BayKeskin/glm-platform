import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, Rule, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import {
  consentDecisionAction,
  consentRejectAction,
  guardianAccountAction,
} from '@/lib/actions/guardian';
import { api } from '@/lib/api';

/** Jeton adres çubuğunda durur: sayfadan çıkan isteklere Referer ile gitmesin. */
export const metadata: Metadata = { referrer: 'no-referrer' };

type Props = {
  params: Promise<{ token: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

/**
 * H-07 Veli onay sayfası. Bölge kuralı `adult_account` ise onay, davet adresiyle açılmış yetişkin hesapla
 * verilir: hesapsız veli önce giriş yapar ya da hesap açar, sonra buraya döner. Reddetmek hesapsız da olur.
 * Ekranın tek asıl eylemi "Onaylıyorum"; "Onaylamıyorum" sonucunu yazan ikinci onayla ikincil eylemdir.
 */
export default async function GuardianConsent({ params, searchParams }: Props) {
  const [{ token }, sp] = await Promise.all([params, searchParams]);
  const [t, viewer, page] = await Promise.all([
    getTranslations('guardian.consent'),
    api.me(),
    api.guardianConsentPage(token),
  ]);
  const header = <SiteHeader viewer={viewer} />;

  if (sp.sonuc === 'onaylandi' || sp.sonuc === 'reddedildi') {
    const ok = sp.sonuc === 'onaylandi';
    return (
      <>
        {header}
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t(ok ? 'doneTitle' : 'rejectedTitle')}</h1>
          <p className={s.body}>{t(ok ? 'doneBody' : 'rejectedBody')}</p>
          {ok && (
            <>
              {!viewer && <p className={s.body}>{t('openAccountBody')}</p>}
              <div className={s.actions}>
                <PrimaryButton href={viewer ? href('V-01') : href('H-01')}>
                  {t('openAccount')}
                </PrimaryButton>
                {!viewer && <TextLink href={href('H-10')}>{t('login')}</TextLink>}
              </div>
            </>
          )}
        </main>
      </>
    );
  }

  if (page.state !== 'open')
    return (
      <>
        {header}
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t(page.state === 'expired' ? 'expiredTitle' : 'usedTitle')}</h1>
          <p className={s.body}>{t(page.state === 'expired' ? 'expiredBody' : 'usedBody')}</p>
        </main>
      </>
    );

  const bound = consentDecisionAction.bind(null, token);
  return (
    <>
      {header}
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title', { child: page.childPenName ?? '' })}</h1>
        <p className={s.lede}>
          {t('who', { child: page.childPenName ?? '', age: page.ageGroup ?? '' })}
        </p>
        <h2 className={s.sectionTitle}>{t('whatTitle')}</h2>
        <p className={s.body}>{t('what')}</p>
        <h2 className={s.sectionTitle}>{t('canTitle')}</h2>
        <p className={s.body}>{t('can')}</p>
        <h2 className={s.sectionTitle}>{t('dataTitle')}</h2>
        <p className={s.body}>{t('data')}</p>
        <h2 className={s.sectionTitle}>{t('safetyTitle')}</h2>
        <p className={s.body}>{t('safety')}</p>
        <h2 className={s.sectionTitle}>{t('rightsTitle')}</h2>
        <p className={s.body}>{t('rights')}</p>
        <Rule />
        {page.documents.map((d) => (
          <section key={d.id} aria-labelledby={`d-${d.id}`}>
            <h2 id={`d-${d.id}`} className={s.sectionTitle}>
              {d.title}
            </h2>
            <p className={s.body}>{d.body}</p>
          </section>
        ))}
        <Rule />
        {page.method === 'adult_account' && page.viewerAccount !== 'matches' ? (
          <>
            <h2 className={s.sectionTitle}>{t('accountTitle')}</h2>
            {page.viewerAccount === 'other' ? (
              <>
                <p className={s.body}>{t('otherAccount', { contact: page.maskedContact ?? '' })}</p>
                <Form
                  action={guardianAccountAction.bind(null, token, 'switch')}
                  submit={t('switchAccount')}
                >
                  {null}
                </Form>
              </>
            ) : (
              <>
                <p className={s.body}>{t('accountBody', { contact: page.maskedContact ?? '' })}</p>
                <Form
                  action={guardianAccountAction.bind(null, token, 'register')}
                  submit={t('createAccount')}
                >
                  {null}
                </Form>
                <Form
                  action={guardianAccountAction.bind(null, token, 'login')}
                  secondary={<TextLink submit>{t('login')}</TextLink>}
                >
                  {null}
                </Form>
              </>
            )}
          </>
        ) : (
          <>
            {page.viewerAccount !== 'anonymous' ? (
              <p className={s.small}>{t('signedIn')}</p>
            ) : (
              <p className={s.small}>
                {t('haveAccount')} <TextLink href={href('H-10')}>{t('login')}</TextLink>
              </p>
            )}
            <p className={s.small}>
              {t(page.method === 'adult_account' ? 'methodAccount' : 'method')}
            </p>
            <Form action={bound} submit={t('approve')}>
              <Field name="name" label={t('name')} autoComplete="name" maxLength={120} required />
              <Group name="consent" legend={t('declarations')}>
                <Check name="declareGuardian" label={t('declareGuardian')} />
                <Check name="acceptPrivacy" label={t('acceptPrivacy')} />
                <Check name="acceptTerms" label={t('acceptTerms')} />
                <Check name="acceptContest" label={t('acceptContest')} />
              </Group>
            </Form>
          </>
        )}
        <ConfirmAction
          label={t('reject')}
          consequence={t('rejectConsequence')}
          confirm={t('rejectConfirm')}
          cancel={t('cancel')}
          action={consentRejectAction.bind(null, token)}
        />
      </main>
    </>
  );
}
