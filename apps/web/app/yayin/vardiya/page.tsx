import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Field, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import fs from '@/components/forms/forms.module.css';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  shiftAssignAction,
  shiftBackupAction,
  shiftCancelAction,
  shiftHandoverAction,
} from '@/lib/actions/phase2';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.shifts');
  return { title: t('metaTitle') };
}

const addDays = (iso: string, n: number) => {
  const d = new Date(`${iso}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
};

/**
 * Y-11 Vardiya çizelgesi (F3). Haftalık sabah, öğle, akşam vardiyaları. Koordinatör atar ve yedek çağırır;
 * editör kendi vardiyasını gerekçeyle devreder. Uzmansız gün ve boş hafta sonu uyarı olarak görünür.
 */
export default async function ShiftsScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('editor', 'coordinator');
  const [t, ta, tr, f, d] = await Promise.all([
    getTranslations('faz2.shifts'),
    getTranslations('admin'),
    getTranslations('review.queue'),
    getFormatter(),
    api.shifts(sp.hafta),
  ]);
  const day = (iso: string) =>
    f.dateTime(new Date(`${iso}T12:00:00Z`), { weekday: 'short', day: 'numeric', month: 'short' });
  const week = d.weekStart;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: tr('title'), href: href('Y-01') }]} />
        <h1 className={st.title}>{t('title', { from: day(week), to: day(addDays(week, 6)) })}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        <p className={s.row}>
          <TextLink href={`${href('Y-11')}?hafta=${addDays(week, -7)}`}>{t('prev')}</TextLink>
          <TextLink href={`${href('Y-11')}?hafta=${addDays(week, 7)}`}>{t('next')}</TextLink>
        </p>
        {d.weekendEmpty && <p className={st.warn}>{t('weekendEmpty')}</p>}
        {d.emptySlots > 0 && <p className={st.small}>{t('emptySlots', { count: d.emptySlots })}</p>}

        <table className={fs.table}>
          <thead>
            <tr>
              <th scope="col">{t('day')}</th>
              {d.slots.map((x) => (
                <th key={x.slot} scope="col">
                  {t(`slot_${x.slot}`, { from: x.from, to: x.to })}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {d.days.map((dd) => (
              <tr key={dd.date}>
                <th scope="row">
                  {day(dd.date)}
                  {dd.noSpecialist && (
                    <>
                      {' '}
                      <StatusLabel kind="yellow">{t('noSpecialist')}</StatusLabel>
                    </>
                  )}
                </th>
                {dd.slots.map((x) => (
                  <td key={x.slot}>
                    {x.shifts.length === 0 && <span className={st.small}>{t('empty')}</span>}
                    {x.shifts.map((sh) => (
                      <div key={sh.id} className={s.stack}>
                        <span>
                          {sh.penName} · {sh.language}
                          {sh.specialties.length ? ` · ${sh.specialties.join(', ')}` : ''}
                        </span>
                        {sh.handoverReason && (
                          <StatusLabel kind="yellow">
                            {t('handover', { reason: sh.handoverReason })}
                          </StatusLabel>
                        )}
                        {sh.backupCalledAt && <span className={st.small}>{t('backupCalled')}</span>}
                        {sh.mine && !sh.handoverReason && (
                          <ConfirmAction
                            label={t('handoverAsk')}
                            consequence={t('handoverConsequence')}
                            confirm={t('handoverConfirm')}
                            cancel={ta('cancel')}
                            action={shiftHandoverAction}
                          >
                            <input type="hidden" name="id" value={sh.id} />
                            <input type="hidden" name="hafta" value={week} />
                            <label className={st.small}>
                              {t('reason')}
                              <input name="reason" required minLength={5} />
                            </label>
                          </ConfirmAction>
                        )}
                        {d.canAssign && (
                          <span className={s.row}>
                            {sh.handoverReason && !sh.backupCalledAt && (
                              <PostLink
                                action={shiftBackupAction}
                                fields={{ id: sh.id, hafta: week }}
                              >
                                {t('backup')}
                              </PostLink>
                            )}
                            <PostLink
                              action={shiftCancelAction}
                              fields={{ id: sh.id, hafta: week }}
                            >
                              {t('cancel')}
                            </PostLink>
                          </span>
                        )}
                      </div>
                    ))}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>

        {d.canAssign && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('assignTitle')}</h2>
            <Form action={shiftAssignAction} submit={t('assign')}>
              <input type="hidden" name="hafta" value={week} />
              <Select
                name="dateSlot"
                label={`${t('when')} *`}
                options={d.days.flatMap((dd) =>
                  d.slots.map((x) => ({
                    value: `${dd.date}|${x.slot}`,
                    label: `${day(dd.date)}, ${t(`slot_${x.slot}`, { from: x.from, to: x.to })}`,
                  })),
                )}
              />
              <Select
                name="accountId"
                label={`${t('editor')} *`}
                options={d.editors.map((e) => ({
                  value: e.accountId,
                  label: `${e.penName} (${e.languages.join(', ')})`,
                }))}
              />
              <Field name="language" label={t('language')} defaultValue="tr" />
            </Form>
          </section>
        )}
      </main>
    </>
  );
}
