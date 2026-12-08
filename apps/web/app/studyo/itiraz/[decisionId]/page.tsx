import { APPEAL_MIN, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { appealFileAction, appealWithdrawAction } from '@/lib/actions/panel';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ decisionId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.appeal');
  return { title: t('metaTitle') };
}

/**
 * S-11 İtiraz formu. Bağlantıdaki kimlik bir karar ya da yaptırım olabilir (S-06, S-09, H-15); sunucu kimliğin
 * oturum sahibine ait olduğunu ve süreyi her açılışta yeniden denetler. Askıdaki hesap da bu ekranı açabilir.
 */
export default async function AppealPage({ params }: Props) {
  const { decisionId } = await params;
  const viewer = await requireViewer();
  const [t, f, a] = await Promise.all([
    getTranslations('studio.appeal'),
    getFormatter(),
    orNotFound(api.appealForm(decisionId)),
  ]);
  const when = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const back =
    a.subjectType === 'work_result' && a.workId
      ? { label: t('toResult'), href: href('S-13', { workId: a.workId }) }
      : a.workId && a.partNo
        ? { label: t('toPart'), href: href('S-06', { workId: a.workId, partNo: a.partNo }) }
        : { label: t('toStudio'), href: href('S-01') };
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[back]} />
        <h1 className={s.title}>{t('title')}</h1>
        <section className={s.section}>
          <h2 className={s.heading}>{a.title || t(`kind_${a.subjectType}`)}</h2>
          <p className={s.text}>
            {t.has(`outcome_${a.outcome}`) ? t(`outcome_${a.outcome}`) : a.outcome} ·{' '}
            {when(a.decidedAt)}
          </p>
          {a.reasonTitle && <p className={s.small}>{t('guide', { title: a.reasonTitle })}</p>}
          {a.note && <p className={s.text}>{a.note}</p>}
          <p className={s.small}>{t('reviewer')}</p>
        </section>

        {a.state === 'open' && (
          <>
            <p className={s.warn}>{t('daysLeft', { n: a.daysLeft, date: when(a.deadlineAt) })}</p>
            <Form action={appealFileAction} submit={t('submit')}>
              <input type="hidden" name="subjectId" value={a.subjectId} />
              <TextArea
                name="grounds"
                label={`${t('grounds')} *`}
                maxLength={4000}
                rows={6}
                help={t('groundsHelp', { min: APPEAL_MIN })}
              />
              <TextArea name="extra" label={t('extra')} maxLength={4000} rows={3} />
            </Form>
          </>
        )}
        {a.state === 'closed_late' && (
          <p className={s.warn}>{t('closedLate', { date: when(a.deadlineAt) })}</p>
        )}
        {a.state === 'not_appealable' && <p className={s.warn}>{t('notAppealable')}</p>}
        {a.state === 'withdrawn' && <p className={s.warn}>{t('withdrawn')}</p>}
        {a.filed && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('filedTitle')}</h2>
            <p className={s.small}>{t('filedAt', { date: when(a.filed.submittedAt) })}</p>
            <p className={s.text}>{a.filed.grounds}</p>
            {a.filed.extra && <p className={s.small}>{a.filed.extra}</p>}
            {a.state === 'filed' && (
              <>
                <p className={s.actions}>
                  <StatusLabel kind="yellow">{t('inReview')}</StatusLabel>
                </p>
                <form action={appealWithdrawAction} className={s.actions}>
                  <input type="hidden" name="subjectId" value={a.subjectId} />
                  <TextLink submit>{t('withdraw')}</TextLink>
                  <span className={s.small}>{t('withdrawHelp')}</span>
                </form>
              </>
            )}
            {a.state === 'resolved' && a.filed.resultStatus && (
              <>
                <p className={s.actions}>
                  <StatusLabel kind={a.filed.resultStatus === 'upheld' ? 'red' : 'green'}>
                    {t.has(`result_${a.filed.resultStatus}`)
                      ? t(`result_${a.filed.resultStatus}`)
                      : a.filed.resultStatus}
                  </StatusLabel>
                </p>
                {a.filed.resultNote && <p className={s.text}>{a.filed.resultNote}</p>}
              </>
            )}
          </section>
        )}
      </main>
    </>
  );
}
