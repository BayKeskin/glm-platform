import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Check, Field, Group, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import st from '@/components/studio/studio.module.css';
import { requireAccount } from '@/lib/account';
import {
  littlePenResubmitAction,
  littlePenSubmitAction,
  littlePenWithdrawAction,
} from '@/lib/actions/phase2';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.submit');
  return { title: t('title') };
}

/**
 * V-05 Küçük Kalemler gönderimi (B9). Doğrulanmış öğretmen öğrencisinin, veli kendi çocuğunun yazısını
 * gönderir. Öğretmen gönderiminde veli onayı bağlantıyla istenir; inceleme pedagog editördedir.
 */
export default async function SubmitScreen({ searchParams }: Props) {
  const sp = await searchParams;
  await requireAccount();
  const [t, tg, f, viewer, d] = await Promise.all([
    getTranslations('faz2.submit'),
    getTranslations('genreNoun'),
    getFormatter(),
    api.me(),
    api.littlePensMine(),
  ]);
  const roles = [
    ...(d.teacher ? [{ value: 'teacher', label: t('asTeacher') }] : []),
    ...(d.guardian ? [{ value: 'guardian', label: t('asGuardian') }] : []),
  ];
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <h1 className={st.title}>{t('title')}</h1>
        {sp.gonderildi && (
          <p role="status" className={st.small}>
            {t('sent')}
          </p>
        )}
        {!d.adult ? (
          <p className={st.warn}>{t('minor')}</p>
        ) : (
          !d.teacher && (
            <p className={st.small}>
              {t('notTeacher')} <TextLink href={href('V-04')}>{t('toTeacher')}</TextLink>
            </p>
          )
        )}
        {d.adult && !d.guardian && <p className={st.small}>{t('notGuardian')}</p>}

        {d.entries.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('entriesTitle')}</h2>
            <ul className={s.plain}>
              {d.entries.map((e) => (
                <li key={e.workId} className={s.item}>
                  <span className={st.text}>
                    {e.title}{' '}
                    <StatusLabel
                      kind={
                        e.status === 'published'
                          ? 'green'
                          : e.status === 'changes_requested' || e.status === 'awaiting_guardian'
                            ? 'yellow'
                            : e.status === 'in_review' || e.status === 'withdrawn'
                              ? 'secondary'
                              : 'red'
                      }
                    >
                      {t(`status_${e.status}`)}
                    </StatusLabel>
                  </span>
                  <span className={st.small}>
                    {t('entryLine', {
                      name: e.childPenName,
                      age: e.childAge,
                      date: f.dateTime(new Date(e.createdAt), { day: 'numeric', month: 'long' }),
                    })}
                  </span>
                  {e.note && <span className={st.small}>{e.note}</span>}
                  {e.status !== 'withdrawn' &&
                    e.status !== 'guardian_declined' &&
                    e.status !== 'rejected' && (
                      <ConfirmAction
                        action={littlePenWithdrawAction}
                        label={t('withdraw')}
                        consequence={t('withdrawConsequence')}
                        confirm={t('withdrawConfirm')}
                        cancel={t('cancel')}
                      >
                        <input type="hidden" name="workId" value={e.workId} />
                      </ConfirmAction>
                    )}
                  {e.status === 'changes_requested' && (
                    <Form action={littlePenResubmitAction} submit={t('resubmit')} submitAsLink>
                      <input type="hidden" name="workId" value={e.workId} />
                      <TextArea name="text" label={t('text')} defaultValue={e.text} rows={8} />
                    </Form>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}

        {roles.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('formTitle')}</h2>
            <p className={st.small}>{t('formNote', { max: d.maxAge })}</p>
            <Form action={littlePenSubmitAction} submit={t('submit')}>
              <Group name="as" legend={`${t('as')} *`}>
                {roles.map((r, i) => (
                  <Check
                    key={r.value}
                    type="radio"
                    name="as"
                    value={r.value}
                    label={r.label}
                    defaultChecked={i === 0}
                  />
                ))}
              </Group>
              <Field
                name="childPenName"
                label={`${t('childPenName')} *`}
                help={t('childPenNameHelp')}
              />
              <Field
                name="childAge"
                type="number"
                label={`${t('childAge')} *`}
                min={3}
                max={d.maxAge}
              />
              <Field name="title" label={`${t('workTitle')} *`} />
              <Select
                name="genre"
                label={`${t('genre')} *`}
                options={d.genres.map((g) => ({ value: g, label: tg(g) }))}
              />
              <TextArea name="text" label={`${t('text')} *`} rows={12} />
              <Field name="guardianContact" label={t('guardianContact')} help={t('guardianHelp')} />
              <Check name="ownWork" label={`${t('ownWork')} *`} />
            </Form>
          </section>
        )}
      </main>
    </>
  );
}
