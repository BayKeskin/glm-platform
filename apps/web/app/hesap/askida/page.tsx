import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { ApiFailure, api } from '@/lib/api';

/**
 * H-15 Askıya alınmış hesap. Giriş yapılır ama yalnızca gerekçe, süre ve itiraz yolu görünür.
 * İtiraz süresi dolduysa asıl eylem yerine bunu söyleyen bir cümle yazılır (kapalı düğme yok).
 */
export default async function Suspended() {
  await requireAccount();
  const [t, f, viewer] = await Promise.all([
    getTranslations('guardian.suspended'),
    getFormatter(),
    api.me(),
  ]);
  const info = await api.suspension().catch((e) => {
    if (e instanceof ApiFailure && e.status === 404) redirect(href('O-01'));
    throw e;
  });
  const date = (v: string) =>
    f.dateTime(new Date(v), { day: 'numeric', month: 'long', year: 'numeric' });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>
          {t('kicker')} <StatusLabel kind="yellow">{t('status')}</StatusLabel>
        </Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.body}>{info.reason ?? t('noReason')}</p>
        {info.startsAt && (
          <p className={s.body}>
            {info.endsAt
              ? t('period', { from: date(info.startsAt), to: date(info.endsAt) })
              : t('periodOpen', { from: date(info.startsAt) })}
          </p>
        )}
        {info.appealUntil &&
          (info.canAppeal ? (
            <p className={s.body}>{t('appealUntil', { date: date(info.appealUntil) })}</p>
          ) : (
            <p className={s.body}>{t('appealClosed', { date: date(info.appealUntil) })}</p>
          ))}
        <div className={s.actions}>
          {info.canAppeal && info.sanctionId && (
            <PrimaryButton href={href('S-11', { decisionId: info.sanctionId })}>
              {t('appeal')}
            </PrimaryButton>
          )}
          <TextLink href="/cikis">{t('logout')}</TextLink>
        </div>
      </main>
    </>
  );
}
