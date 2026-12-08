import { href, instantToLocal, type SeasonDetail } from '@qlm/contracts';
import { PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Confirm } from '@/components/admin/Confirm';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  advanceAction,
  announceAction,
  approveExtensionAction,
  cancelSeasonAction,
  extendAction,
  programSaveAction,
  seasonCreateAction,
  seasonSaveAction,
} from '@/lib/actions/admin';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.season');
  return { title: t('metaTitle') };
}

const DATES = [
  'writingStartsAt',
  'writingEndsAt',
  'completionEndsAt',
  'readingEndsAt',
  'judgingEndsAt',
  'resultsAt',
] as const;
const EXT_FIELDS = [
  'writing_ends_at',
  'completion_ends_at',
  'reading_ends_at',
  'judging_ends_at',
  'results_at',
];

/** K-02 Program ve sezon kurulumu: program, sezonlar, dönem çizelgesi, geçiş eksikleri, süre uzatma. */
export default async function SeasonPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad');
  const [t, ta, f, page] = await Promise.all([
    getTranslations('admin.season'),
    getTranslations('admin'),
    getFormatter(),
    api.adminSeasons(sp.sezon),
  ]);
  const p = page.program;
  const sel: SeasonDetail | null = page.selected;
  const tz = p.timezone;
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: tz,
    });
  const editable = page.canEdit && !!sel && ['draft', 'announced'].includes(sel.status);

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

        <SeasonPicker path={href('K-02')} seasons={page.seasons} selected={sel?.id ?? null} />

        {sel ? (
          <>
            <section className={st.section}>
              <h2 className={st.heading}>{t('seasonTitle', { year: sel.year })}</h2>
              <p className={st.text}>
                <StatusLabel kind="secondary">{ta(`status.${sel.status}`)}</StatusLabel>{' '}
                {sel.rulesLocked ? t('locked') : t('unlocked')}
              </p>

              <h3 className={st.heading}>{t('blockersTitle')}</h3>
              {sel.nextStatus === null ? (
                <p className={st.text}>{t('last')}</p>
              ) : sel.blockers.length === 0 ? (
                <p className={st.text}>{t('ready', { to: ta(`status.${sel.nextStatus}`) })}</p>
              ) : (
                <>
                  <p className={st.text}>{t('blocked', { to: ta(`status.${sel.nextStatus}`) })}</p>
                  <ul className={s.plain}>
                    {sel.blockers.map((b) => (
                      <li key={b} className={st.text}>
                        <StatusLabel kind="yellow">{t('missing')}</StatusLabel> {t(`blocker_${b}`)}
                      </li>
                    ))}
                  </ul>
                </>
              )}

              {page.canEdit && sel.nextStatus && sel.blockers.length === 0 && (
                <div className={s.row}>
                  {sel.status === 'draft' ? (
                    <form action={announceAction}>
                      <input type="hidden" name="seasonId" value={sel.id} />
                      <PrimaryButton type="submit">{t('announce')}</PrimaryButton>
                    </form>
                  ) : (
                    <Confirm
                      label={t('advance', { to: ta(`status.${sel.nextStatus}`) })}
                      consequence={t('advanceConsequence', { to: ta(`status.${sel.nextStatus}`) })}
                      confirm={t('advanceConfirm')}
                      cancel={ta('cancel')}
                      action={advanceAction}
                    >
                      <input type="hidden" name="seasonId" value={sel.id} />
                      <input type="hidden" name="from" value={sel.status} />
                    </Confirm>
                  )}
                </div>
              )}
            </section>

            <section className={st.section}>
              <h2 className={st.heading}>{t('datesTitle')}</h2>
              {!editable && <p className={st.small}>{t('datesLocked')}</p>}
              <Form action={seasonSaveAction} submit={page.canEdit ? t('save') : undefined}>
                <input type="hidden" name="seasonId" value={sel.id} />
                <input type="hidden" name="tz" value={tz} />
                <Field
                  name="name_tr"
                  label={`${t('name')} *`}
                  defaultValue={sel.name.tr ?? ''}
                  disabled={!page.canEdit}
                />
                {!editable && <input type="hidden" name="year" value={sel.year} />}
                <Field
                  name="year"
                  type="number"
                  label={`${t('year')} *`}
                  defaultValue={sel.year}
                  disabled={!editable}
                />
                <Field
                  name="appealDays"
                  type="number"
                  label={`${t('appealDays')} *`}
                  defaultValue={sel.appealDays}
                  disabled={!page.canEdit}
                />
                {DATES.map((k) => (
                  <div key={k}>
                    <input type="hidden" name={`orig_${k}`} value={sel.dates[k] ?? ''} />
                    <Field
                      name={k}
                      type="datetime-local"
                      label={`${t(`date_${k}`)} *`}
                      defaultValue={sel.dates[k] ? instantToLocal(sel.dates[k] as string, tz) : ''}
                      disabled={!editable}
                    />
                  </div>
                ))}
              </Form>
            </section>

            {sel.extensions.length > 0 && (
              <section className={st.section}>
                <h2 className={st.heading}>{t('extTitle')}</h2>
                <ul className={s.plain}>
                  {sel.extensions.map((e) => (
                    <li key={e.id} className={s.item}>
                      <span className={st.text}>
                        {t('extLine', {
                          field: t(`ext_${e.field}`),
                          from: when(e.oldValue),
                          to: when(e.newValue),
                          who: e.proposedBy,
                        })}{' '}
                        <StatusLabel kind={e.status === 'approved' ? 'green' : 'yellow'}>
                          {t(`extStatus_${e.status}`)}
                        </StatusLabel>
                      </span>
                      <span className={st.small}>{e.reason}</span>
                      {e.canApprove && (
                        <form action={approveExtensionAction}>
                          <input type="hidden" name="seasonId" value={sel.id} />
                          <input type="hidden" name="extensionId" value={e.id} />
                          <TextLink submit>{t('extApprove')}</TextLink>
                        </form>
                      )}
                    </li>
                  ))}
                </ul>
              </section>
            )}

            {page.canEdit && !editable && sel.status !== 'archived' && (
              <section className={st.section}>
                <h2 className={st.heading}>{t('extendTitle')}</h2>
                <p className={st.small}>{t('extendHelp')}</p>
                <Form action={extendAction} submit={t('extendSubmit')} submitAsLink>
                  <input type="hidden" name="seasonId" value={sel.id} />
                  <input type="hidden" name="tz" value={tz} />
                  <Select
                    name="field"
                    label={t('extField')}
                    options={EXT_FIELDS.map((x) => ({ value: x, label: t(`ext_${x}`) }))}
                  />
                  <Field name="newValue" type="datetime-local" label={`${t('extNew')} *`} />
                  <TextArea name="reason" label={`${t('extReason')} *`} rows={3} />
                </Form>
              </section>
            )}

            {page.canEdit && sel.canCancel && (
              <section className={st.section}>
                <ConfirmAction
                  label={t('cancel')}
                  consequence={t('cancelConsequence')}
                  confirm={t('cancelConfirm')}
                  cancel={ta('cancel')}
                  action={cancelSeasonAction}
                >
                  <input type="hidden" name="seasonId" value={sel.id} />
                  <label className={st.small}>
                    {t('cancelReason')}
                    <input name="reason" required minLength={5} />
                  </label>
                </ConfirmAction>
              </section>
            )}
          </>
        ) : (
          <p className={st.text}>{t('noSeason')}</p>
        )}

        {page.canEdit && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('newTitle')}</h2>
            <Form action={seasonCreateAction} submit={t('newSubmit')} submitAsLink>
              <input type="hidden" name="tz" value={tz} />
              <Field name="year" type="number" label={`${t('year')} *`} />
              <Field name="name_tr" label={`${t('name')} *`} />
              {DATES.map((k) => (
                <Field key={k} name={k} type="datetime-local" label={`${t(`date_${k}`)} *`} />
              ))}
            </Form>
          </section>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('programTitle')}</h2>
          <Form
            action={programSaveAction}
            submit={page.canEdit ? t('programSave') : undefined}
            submitAsLink
          >
            <Field
              name="name_tr"
              label={`${t('programName')} *`}
              defaultValue={p.name.tr ?? ''}
              disabled={!page.canEdit}
            />
            <Field name="shortName" label={t('programShort')} defaultValue={p.slug} disabled />
            <Field
              name="organizer"
              label={`${t('organizer')} *`}
              defaultValue={p.organizer}
              disabled={!page.canEdit}
            />
            <Field
              name="regionCode"
              label={t('region')}
              defaultValue={p.regionCode ?? ''}
              maxLength={2}
              disabled={!page.canEdit}
            />
            <Field
              name="defaultLanguage"
              label={`${t('defaultLanguage')} *`}
              defaultValue={p.defaultLanguage}
              disabled={!page.canEdit}
            />
            <Field
              name="timezone"
              label={`${t('timezone')} *`}
              defaultValue={p.timezone}
              disabled={!page.canEdit}
            />
          </Form>
        </section>
      </main>
    </>
  );
}
