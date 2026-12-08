import { GenreCode, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  workshopAttendanceAction,
  workshopCancelAction,
  workshopCompleteAction,
  workshopCreateAction,
  workshopRecordingAction,
} from '@/lib/actions/phase2';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.workshopsAdmin');
  return { title: t('title') };
}

/**
 * K-18 Atölye yönetimi (F9). Yürütücü mentor ya da Usta olur. Çocukların katılabildiği atölye kayıt
 * yüklenmeden tamamlanmaz; kayıt yalnızca kayıtlılara görünür. İptal kayıtlılara bildirilir.
 */
export default async function WorkshopsAdminScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator');
  const [t, ta, tg, f, d] = await Promise.all([
    getTranslations('faz2.workshopsAdmin'),
    getTranslations('admin'),
    getTranslations('genreNoun'),
    getFormatter(),
    api.adminWorkshops(),
  ]);
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: 'Europe/Istanbul',
    });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        <ul className={s.plain}>
          {d.items.map((w) => (
            <li key={w.id} className={s.item}>
              <span className={st.text}>
                {w.title}{' '}
                <StatusLabel
                  kind={
                    w.status === 'completed'
                      ? 'green'
                      : w.status === 'cancelled'
                        ? 'red'
                        : 'secondary'
                  }
                >
                  {t(`status_${w.status}`)}
                </StatusLabel>
              </span>
              <span className={st.small}>
                {t('line', {
                  host: w.host,
                  when: when(w.startsAt),
                  registered: w.registered,
                  waitlisted: w.waitlisted,
                  capacity: w.capacity ?? 0,
                })}
                {w.childAllowed ? ` · ${t('children')}` : ''}
              </span>
              {w.recordingUrl && (
                <span className={st.small}>
                  <TextLink href={w.recordingUrl}>{t('recording')}</TextLink>
                </span>
              )}
              {w.status === 'scheduled' && (
                <>
                  {w.attendees.length > 0 && (
                    <ul className={s.plain}>
                      {w.attendees.map((a) => (
                        <li key={a.accountId} className={s.row}>
                          <span className={st.small}>
                            {a.penName}
                            {a.attended === null
                              ? ''
                              : ` · ${a.attended ? t('attended') : t('absent')}`}
                          </span>
                          <PostLink
                            action={workshopAttendanceAction}
                            fields={{ id: w.id, accountId: a.accountId, attended: 'yes' }}
                          >
                            {t('markAttended')}
                          </PostLink>
                          <PostLink
                            action={workshopAttendanceAction}
                            fields={{ id: w.id, accountId: a.accountId, attended: 'no' }}
                          >
                            {t('markAbsent')}
                          </PostLink>
                        </li>
                      ))}
                    </ul>
                  )}
                  <Form action={workshopRecordingAction} submit={t('saveRecording')} submitAsLink>
                    <input type="hidden" name="id" value={w.id} />
                    <Field
                      name="url"
                      label={t('recordingUrl')}
                      defaultValue={w.recordingUrl}
                      help={w.childAllowed ? t('recordingRequired') : undefined}
                    />
                  </Form>
                  <span className={s.row}>
                    <PostLink action={workshopCompleteAction} fields={{ id: w.id }}>
                      {t('complete')}
                    </PostLink>
                    <ConfirmAction
                      label={t('cancel')}
                      consequence={t('cancelConsequence', { count: w.registered + w.waitlisted })}
                      confirm={t('cancelConfirm')}
                      cancel={ta('cancel')}
                      action={workshopCancelAction}
                    >
                      <input type="hidden" name="id" value={w.id} />
                      <label className={st.small}>
                        {t('reason')}
                        <input name="reason" required minLength={5} />
                      </label>
                    </ConfirmAction>
                  </span>
                </>
              )}
            </li>
          ))}
        </ul>

        <section className={st.section}>
          <h2 className={st.heading}>{t('newTitle')}</h2>
          {d.hosts.length === 0 ? (
            <p className={st.text}>{t('noHosts')}</p>
          ) : (
            <Form action={workshopCreateAction} submit={t('create')}>
              <Field name="title" label={`${t('name')} *`} />
              <TextArea name="description" label={t('description')} rows={3} />
              <Select
                name="hostId"
                label={`${t('host')} *`}
                options={d.hosts.map((h) => ({ value: h.accountId, label: h.penName }))}
              />
              <Field name="startsAt" type="datetime-local" label={`${t('startsAt')} *`} />
              <Field name="durationMinutes" type="number" label={t('duration')} defaultValue={60} />
              <Select
                name="language"
                label={t('language')}
                options={d.languages.map((l) => ({ value: l.code, label: l.name }))}
              />
              <Select
                name="genre"
                label={t('genre')}
                options={[
                  { value: '', label: t('anyGenre') },
                  ...GenreCode.options.map((g) => ({ value: g, label: tg(g) })),
                ]}
              />
              <Field name="minAge" type="number" label={`${t('minAge')} *`} defaultValue={14} />
              <Field name="maxAge" type="number" label={t('maxAge')} />
              <Field name="capacity" type="number" label={t('capacity')} />
              <Field name="joinUrl" label={`${t('joinUrl')} *`} help={t('joinHelp')} />
            </Form>
          )}
        </section>
      </main>
    </>
  );
}
