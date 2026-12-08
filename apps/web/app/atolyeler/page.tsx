import { href, type WorkshopItem } from '@qlm/contracts';
import { Kicker, Rule, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { PostLink } from '@/components/admin/PostLink';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { workshopRegisterAction, workshopUnregisterAction } from '@/lib/actions/phase2';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.workshops');
  return { title: t('title') };
}

/**
 * O-17 Atölyeler (D8). Yaklaşan atölyeler ve geçmiş kayıtlar. Katılım bağlantısı ve kayıt yalnızca
 * kayıtlıya görünür; dolu atölyede bekleme listesine girilir.
 */
export default async function WorkshopsScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, tg, f, viewer, d] = await Promise.all([
    getTranslations('faz2.workshops'),
    getTranslations('genreNoun'),
    getFormatter(),
    api.me(),
    api.workshops(),
  ]);
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      weekday: 'long',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: 'Europe/Istanbul',
    });
  const row = (w: WorkshopItem, past: boolean) => (
    <li key={w.id} className={s.card}>
      <span className={s.cardTitle}>
        {w.title}{' '}
        {w.status === 'cancelled' && <StatusLabel kind="red">{t('cancelled')}</StatusLabel>}
        {w.mine === 'registered' && <StatusLabel kind="green">{t('registered')}</StatusLabel>}
        {w.mine === 'waitlisted' && <StatusLabel kind="yellow">{t('waitlisted')}</StatusLabel>}
      </span>
      <span className={s.small}>
        {t('line', { host: w.host, when: when(w.startsAt), minutes: w.durationMinutes })}
        {w.genre ? ` · ${tg(w.genre)}` : ''}
        {w.minAge ? ` · ${t('age', { min: w.minAge, max: w.maxAge ?? 0 })}` : ''}
        {w.capacity ? ` · ${t('seats', { registered: w.registered, capacity: w.capacity })}` : ''}
      </span>
      {w.description && <span className={s.small}>{w.description}</span>}
      {!past && w.mine === 'registered' && w.joinUrl && (
        <span className={s.inline}>
          <TextLink href={w.joinUrl}>{t('join')}</TextLink>
        </span>
      )}
      {past && w.recordingUrl && (
        <span className={s.inline}>
          <TextLink href={w.recordingUrl}>{t('recording')}</TextLink>
        </span>
      )}
      {!past && w.status === 'scheduled' && d.signedIn && (
        <span className={s.inline}>
          {w.mine ? (
            <PostLink action={workshopUnregisterAction} fields={{ id: w.id }}>
              {t('unregister')}
            </PostLink>
          ) : (
            <PostLink action={workshopRegisterAction} fields={{ id: w.id }}>
              {w.capacity && w.registered >= w.capacity ? t('waitlist') : t('register')}
            </PostLink>
          )}
        </span>
      )}
    </li>
  );
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={s.note}>
            {sp.hata}
          </p>
        )}
        {!d.signedIn && (
          <p className={s.lede}>
            {t('guest')} <TextLink href={href('H-10')}>{t('signIn')}</TextLink>
          </p>
        )}
        {d.child && <p className={s.small}>{t('childNote')}</p>}
        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('upcoming')}</h2>
          {d.upcoming.length === 0 ? (
            <p className={s.small}>{t('noUpcoming')}</p>
          ) : (
            <ul className={s.plain}>{d.upcoming.map((w) => row(w, false))}</ul>
          )}
        </section>
        <Rule />
        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('past')}</h2>
          {d.past.length === 0 ? (
            <p className={s.small}>{t('noPast')}</p>
          ) : (
            <ul className={s.plain}>{d.past.map((w) => row(w, true))}</ul>
          )}
        </section>
      </main>
    </>
  );
}
