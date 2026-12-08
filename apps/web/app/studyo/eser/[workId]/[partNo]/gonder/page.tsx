import { href, instantToLocal } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { submitAction } from '@/lib/actions/studio';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = {
  params: Promise<{ workId: string; partNo: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.submit');
  return { title: t('metaTitle') };
}

/** İlk önerilen zamanlama: sonraki hak tarihi ya da yarın, sabah 09.00 (programın saat diliminde). */
function suggest(c: {
  earliest: string | null;
  nextAvailableAt: string | null;
  timezone: string;
}): string {
  const base = c.nextAvailableAt ?? c.earliest ?? new Date().toISOString();
  const day = instantToLocal(base, c.timezone).slice(0, 10);
  const d = new Date(`${day}T00:00:00Z`);
  if (!c.nextAvailableAt) d.setUTCDate(d.getUTCDate() + 1);
  return `${d.toISOString().slice(0, 10)}T09:00`;
}

/** S-05 Gönderim onayı: özet, hak durumu, şimdi gönder ya da zamanla. */
export default async function SubmitPage({ params, searchParams }: Props) {
  const [{ workId, partNo }, sp] = await Promise.all([params, searchParams]);
  const no = Number(partNo);
  if (!Number.isInteger(no) || no < 1) notFound();
  const viewer = await requireViewer();
  const [t, f, c] = await Promise.all([
    getTranslations('studio.submit'),
    getFormatter(),
    orNotFound(api.submitCheck(workId, no)),
  ]);
  const back = href('S-04', { workId, partNo: no });
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: c.timezone,
    });
  const preferSchedule = sp.mod === 'zamanla';

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('toEditor'), href: back }]} />
        <Kicker>{t('kicker', { no })}</Kicker>
        <h1 className={s.title}>{c.workTitle}</h1>

        <section className={s.section}>
          <p className={s.text}>
            {t('summary', { no, words: f.number(c.words) })}{' '}
            {c.serial
              ? c.countsToList
                ? t('countsToList')
                : t('notCounted', { min: c.listMinWords ?? 0 })
              : t('singleCounts')}
          </p>
          <p className={s.small}>
            {t('reviewTime', { target: c.review.targetHours, due: c.review.dueHours })}
          </p>
          <p className={s.small}>{t('rights', { today: c.today.sent ? 'sent' : 'free' })}</p>
          {c.week.limit !== null && (
            <p className={s.small}>{t('weekRights', { used: c.week.used, limit: c.week.limit })}</p>
          )}
        </section>

        <p className={s.warn}>{t('reminder', { hours: c.typoFixHours })}</p>

        {c.blocker ? (
          <>
            <p className={s.warn} role="alert">
              {t(`blocker_${c.blocker}`)}
              {c.nextAvailableAt ? ` ${t('nextRight', { date: when(c.nextAvailableAt) })}` : ''}
            </p>
            <div className={s.actions}>
              <TextLink href={back}>{t('backToEditor')}</TextLink>
              <TextLink href={href('S-03', { workId })}>{t('toWork')}</TextLink>
            </div>
          </>
        ) : (
          <Form
            action={submitAction}
            submit={c.scheduleOnly ? t('scheduleSubmit') : t('send')}
            secondary={<TextLink href={back}>{t('cancel')}</TextLink>}
          >
            <input type="hidden" name="workId" value={workId} />
            <input type="hidden" name="partNo" value={no} />
            <input type="hidden" name="timezone" value={c.timezone} />
            {c.scheduleOnly ? (
              <>
                <p className={s.warn}>{t('scheduleOnly')}</p>
                <input type="hidden" name="mode" value="schedule" />
              </>
            ) : (
              <>
                <Check
                  type="radio"
                  name="mode"
                  value="now"
                  label={t('modeNow')}
                  defaultChecked={!preferSchedule && !c.scheduledFor}
                />
                <Check
                  type="radio"
                  name="mode"
                  value="schedule"
                  label={t('modeSchedule')}
                  defaultChecked={preferSchedule || !!c.scheduledFor}
                />
              </>
            )}
            <Field
              name="scheduledFor"
              type="datetime-local"
              label={t('when', { zone: c.timezone })}
              defaultValue={
                c.scheduledFor ? instantToLocal(c.scheduledFor, c.timezone) : suggest(c)
              }
              help={c.latest ? t('latest', { date: when(c.latest) }) : undefined}
            />
            {c.serial && !c.finalRequired && (
              <>
                <Check name="isFinal" label={t('isFinal')} defaultChecked={c.isFinal} />
                <Check name="confirmFinal" label={t('confirmFinal')} />
              </>
            )}
            {c.serial && c.finalRequired && (
              <>
                <p className={s.warn}>{t('finalRequired')}</p>
                <input type="hidden" name="isFinal" value="on" />
                <Check name="confirmFinal" label={t('confirmFinal')} />
              </>
            )}
            <Check name="authorConfirmed" label={`${t('authorConfirmed')} *`} />
          </Form>
        )}
      </main>
    </>
  );
}
