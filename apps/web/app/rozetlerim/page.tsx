import { Kicker, Rule, StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { api } from '@/lib/api';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.badges');
  return { title: t('title') };
}

/**
 * O-14 Rozetlerim (D7). Okuma günü toplam sayılır; seri, sayaç ve "kaçırma" dili yok. Rozet yalnızca
 * bundan sonraki oyların ağırlığını değiştirir.
 */
export default async function BadgesScreen() {
  await requireAccount();
  const [t, f, viewer, d] = await Promise.all([
    getTranslations('faz2.badges'),
    getFormatter(),
    api.me(),
    api.badges(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{d.seasonYear ? t('kicker', { year: d.seasonYear }) : t('kickerNone')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.lede}>
          {t('days', { days: d.daysRead, minutes: d.dayMinutes })}{' '}
          {d.next && !d.child ? t('next', { name: d.next.name, days: d.next.daysLeft }) : ''}
        </p>
        <ul className={s.plain}>
          {d.badges.map((b) => (
            <li key={b.code} className={s.card}>
              <span className={s.cardTitle}>
                {b.name}{' '}
                {b.earnedAt ? (
                  <StatusLabel kind="green">{t('earned')}</StatusLabel>
                ) : (
                  <StatusLabel kind="secondary">{t('notYet')}</StatusLabel>
                )}
              </span>
              <span className={s.small}>
                {t('rule', { days: b.requiredDays, weight: b.voteWeight })}
                {b.earnedAt
                  ? ` ${t('earnedOn', { date: f.dateTime(new Date(b.earnedAt), { day: 'numeric', month: 'long' }) })}`
                  : ''}
              </span>
            </li>
          ))}
        </ul>
        <Rule />
        <p className={s.small}>
          {d.weightSuspended ? t('suspended') : t('weight', { weight: d.voteWeight })}
        </p>
        <p className={s.small}>{t('note')}</p>
      </main>
    </>
  );
}
