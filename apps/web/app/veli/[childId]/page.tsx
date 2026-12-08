import { href } from '@qlm/contracts';
import { Kicker, Rule, StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import { requireAccount } from '@/lib/account';
import { childFreezeAction, childSettingsAction } from '@/lib/actions/phase2';
import { api, orNotFound } from '@/lib/api';

type Props = {
  params: Promise<{ childId: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.child');
  return { title: t('title') };
}

/**
 * V-02 Çocuk etkinliği. Veli yalnızca gönderilmiş metinleri, yorumları, okuma süresini ve yaptırımları görür;
 * süre sınırı, sessiz saat ve yorum iznini ayarlar; hesabı dondurabilir. Kullanıcılar arası mesaj yoktur.
 */
export default async function ChildScreen({ params, searchParams }: Props) {
  const { childId } = await params;
  const sp = await searchParams;
  await requireAccount();
  const [t, ta, f, viewer, d] = await Promise.all([
    getTranslations('faz2.child'),
    getTranslations('admin'),
    getFormatter(),
    api.me(),
    orNotFound(api.child(childId)),
  ]);
  const date = (iso: string) => f.dateTime(new Date(iso), { day: 'numeric', month: 'long' });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('toPanel'), href: href('V-01') }]} />
        <Kicker>{t('kicker', { group: d.ageGroup })}</Kicker>
        <h1 className={s.title}>
          {d.penName} {d.frozen && <StatusLabel kind="red">{t('frozen')}</StatusLabel>}
        </h1>
        {sp.hata && (
          <p role="alert" className={s.note}>
            {sp.hata}
          </p>
        )}
        {sp.kaydedildi && (
          <p role="status" className={s.small}>
            {t('saved')}
          </p>
        )}
        <p className={s.lede}>
          {t('reading', {
            week: d.reading.minutesLast7Days,
            month: d.reading.minutesLast30Days,
            days: d.reading.daysLast30,
          })}
        </p>

        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('works')}</h2>
          {d.works.length === 0 ? (
            <p className={s.small}>{t('noWorks')}</p>
          ) : (
            <ul className={s.plain}>
              {d.works.map((w) => (
                <li key={w.workId} className={s.card}>
                  <span className={s.cardTitle}>{w.title}</span>
                  {w.parts.map((p) => (
                    <span key={p.partNo} className={s.small}>
                      {t('part', { no: p.partNo, status: p.status })}
                      {p.editorNote ? ` · ${p.editorNote}` : ''}
                    </span>
                  ))}
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('comments')}</h2>
          {d.commentsReceived.length + d.commentsWritten.length === 0 ? (
            <p className={s.small}>{t('noComments')}</p>
          ) : (
            <ul className={s.plain}>
              {d.commentsReceived.map((c) => (
                <li key={`r-${c.createdAt}`} className={s.row}>
                  <span className={s.small}>
                    {t('received', { work: c.workTitle, date: date(c.createdAt) })}
                  </span>{' '}
                  {c.body}
                </li>
              ))}
              {d.commentsWritten.map((c) => (
                <li key={`w-${c.createdAt}`} className={s.row}>
                  <span className={s.small}>
                    {t('written', { work: c.workTitle, date: date(c.createdAt), status: c.status })}
                  </span>{' '}
                  {c.body}
                </li>
              ))}
            </ul>
          )}
        </section>

        {d.workshops.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('workshops')}</h2>
            <ul className={s.plain}>
              {d.workshops.map((w) => (
                <li key={`${w.title}-${w.startsAt}`} className={s.small}>
                  {t('workshop', { title: w.title, date: date(w.startsAt) })}
                </li>
              ))}
            </ul>
          </section>
        )}

        {d.sanctions.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('sanctions')}</h2>
            <ul className={s.plain}>
              {d.sanctions.map((x) => (
                <li key={x.startsAt} className={s.small}>
                  {t('sanction', {
                    from: date(x.startsAt),
                    hasEnd: x.endsAt ? 'yes' : 'no',
                    to: x.endsAt ? date(x.endsAt) : '',
                  })}{' '}
                  {x.note}
                </li>
              ))}
            </ul>
          </section>
        )}

        <Rule />
        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('settings')}</h2>
          <Form action={childSettingsAction.bind(null, childId)} submit={t('save')}>
            <Field
              name="dailyMinutes"
              type="number"
              label={t('dailyMinutes')}
              defaultValue={d.settings.dailyMinutes}
              help={
                d.settings.regionDailyMinutes
                  ? t('dailyHelp', { minutes: d.settings.regionDailyMinutes })
                  : undefined
              }
              min={10}
              max={600}
            />
            <Field
              name="quietFrom"
              type="time"
              label={t('quietFrom')}
              defaultValue={d.settings.quietFrom}
            />
            <Field
              name="quietTo"
              type="time"
              label={t('quietTo')}
              defaultValue={d.settings.quietTo}
            />
            <Check
              name="commentsAllowed"
              label={t('commentsAllowed')}
              defaultChecked={d.settings.commentsAllowed}
            />
          </Form>
        </section>

        <section className={s.section}>
          <ConfirmAction
            label={d.frozen ? t('unfreeze') : t('freeze')}
            consequence={d.frozen ? t('unfreezeConsequence') : t('freezeConsequence')}
            confirm={d.frozen ? t('unfreezeConfirm') : t('freezeConfirm')}
            cancel={ta('cancel')}
            action={childFreezeAction}
          >
            <input type="hidden" name="linkId" value={childId} />
            <input type="hidden" name="frozen" value={d.frozen ? 'no' : 'yes'} />
          </ConfirmAction>
        </section>
      </main>
    </>
  );
}
