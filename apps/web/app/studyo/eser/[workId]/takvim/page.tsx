import { href, instantToLocal, type WorkCalendar } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { cancelScheduleAction, rescheduleAction } from '@/lib/actions/studio';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ workId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.calendar');
  return { title: t('metaTitle') };
}

/** Takvimi pazartesi başlangıçlı haftalara böler; ilk haftanın ilk günü pazartesiden kaç gün sonra olduğunu `offset` taşır. */
function weeks(
  days: WorkCalendar['days'],
): (WorkCalendar['days'][number][] & { offset: number })[] {
  if (!days.length) return [];
  const first = days[0]?.date ?? '';
  const pad = (new Date(`${first}T00:00:00Z`).getUTCDay() + 6) % 7;
  const out: (WorkCalendar['days'][number][] & { offset: number })[] = [];
  let i = 0;
  while (i < days.length) {
    const take = i === 0 ? 7 - pad : 7;
    const wk = Object.assign(days.slice(i, i + take), { offset: i === 0 ? pad : 0 });
    out.push(wk);
    i += take;
  }
  return out;
}

/** S-08 Bölüm takvimi: yayımlanan, denetimdeki, zamanlanmış ve boş günler; ara hakkı ve üç gün kuralı. */
export default async function CalendarPage({ params }: Props) {
  const { workId } = await params;
  const viewer = await requireViewer();
  const [t, f, c] = await Promise.all([
    getTranslations('studio.calendar'),
    getFormatter(),
    orNotFound(api.calendar(workId)),
  ]);
  const day = (d: string) =>
    f.dateTime(new Date(`${d}T12:00:00Z`), { day: 'numeric', month: 'long', timeZone: 'UTC' });
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: c.timezone,
    });
  const cad = c.cadence;
  const regular = !cad
    ? null
    : cad.delisted
      ? 'red'
      : cad.overBreak ||
          (cad.daysLeft !== null && cad.daysLeft <= 1 && (cad.daysSinceLast ?? 0) > 0)
        ? 'yellow'
        : 'green';

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs items={[{ label: c.title, href: href('S-03', { workId }) }]} />
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{c.title}</h1>

        {!c.days.length ? (
          <p className={s.text}>{t('noPeriod')}</p>
        ) : (
          <>
            <p className={s.lede}>
              {t('period', { from: day(c.startsOn ?? ''), to: day(c.endsOn ?? '') })}
              {c.season?.daysLeft !== null && c.season?.phase === 'writing'
                ? ` ${t('daysLeft', { n: c.season?.daysLeft ?? 0 })}`
                : ''}
            </p>
            {regular && (
              <p className={s.actions}>
                <StatusLabel kind={regular}>{t(`regular_${regular}`)}</StatusLabel>
              </p>
            )}
            {cad && (
              <section className={s.section}>
                <h2 className={s.heading}>{t('weekTitle')}</h2>
                <p className={s.text}>
                  {t('weekLine', {
                    from: day(c.weekStart),
                    to: day(c.weekEnd),
                    used: cad.breakUsed,
                    limit: cad.breakLimit,
                  })}
                </p>
                <p className={s.text}>
                  {cad.delisted
                    ? t('threeDay_delisted')
                    : t('threeDay_left', { n: cad.daysLeft ?? 0 })}
                </p>
                {cad.overBreak && <p className={s.warn}>{t('overBreak')}</p>}
                {cad.pace === 'alternate' && <p className={s.small}>{t('paceAlt')}</p>}
              </section>
            )}
            {c.delistReason && <p className={s.warn}>{t(`delist_${c.delistReason}`)}</p>}

            <ul className={s.weeks} aria-label={t('gridLabel')}>
              {weeks(c.days).map((wk) => (
                <li key={wk[0]?.date}>
                  <ol className={s.week}>
                    {wk.map((d, j) => (
                      <li
                        key={d.date}
                        className={d.today ? s.dayToday : s.day}
                        data-offset={j === 0 ? wk.offset : undefined}
                      >
                        <span className={s.dayNo}>{Number(d.date.slice(8))}</span>
                        <span className={s.dayLabel}>
                          {t(`day_${d.kind}`, { no: d.partNo ?? 0 })}
                          {d.missed ? ` · ${t('day_missed')}` : ''}
                          {d.today ? ` · ${t('day_today')}` : ''}
                        </span>
                      </li>
                    ))}
                  </ol>
                </li>
              ))}
            </ul>

            {c.excluded.length > 0 && (
              <section className={s.section}>
                <h2 className={s.heading}>{t('excludedTitle')}</h2>
                <ul className={s.list}>
                  {c.excluded.map((e) => (
                    <li key={e.date} className={s.item}>
                      <span className={s.itemMain}>
                        {day(e.date)}: {e.reason}
                      </span>
                    </li>
                  ))}
                </ul>
              </section>
            )}

            {c.scheduled.length > 0 && (
              <section className={s.section}>
                <h2 className={s.heading}>{t('scheduledTitle')}</h2>
                {c.scheduled.map((p) => (
                  <div key={p.partNo} className={s.section}>
                    <p className={s.text}>
                      {t('scheduledLine', { no: p.partNo, date: when(p.scheduledFor) })}
                    </p>
                    <Form action={rescheduleAction} submit={t('reschedule')} submitAsLink>
                      <input type="hidden" name="workId" value={workId} />
                      <input type="hidden" name="partNo" value={p.partNo} />
                      <input type="hidden" name="timezone" value={c.timezone} />
                      <Field
                        name="scheduledFor"
                        type="datetime-local"
                        label={t('newTime', { zone: c.timezone })}
                        defaultValue={instantToLocal(p.scheduledFor, c.timezone)}
                      />
                    </Form>
                    <Form action={cancelScheduleAction} submit={t('cancelSchedule')} submitAsLink>
                      <input type="hidden" name="workId" value={workId} />
                      <input type="hidden" name="partNo" value={p.partNo} />
                    </Form>
                  </div>
                ))}
              </section>
            )}
          </>
        )}

        {c.nextPartNo !== null && (
          <div className={s.actions}>
            <PrimaryButton href={href('S-04', { workId, partNo: c.nextPartNo })}>
              {t('writeEmpty', { no: c.nextPartNo })}
            </PrimaryButton>
          </div>
        )}
      </main>
    </>
  );
}
