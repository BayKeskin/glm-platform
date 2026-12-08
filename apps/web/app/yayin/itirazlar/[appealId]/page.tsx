import { href } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { CaseText, ReportSummary } from '@/components/panel/CaseParts';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { appealEscalateAction, appealResultAction } from '@/lib/actions/panel';
import { ApiFailure, api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { params: Promise<{ appealId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('panel.appeal');
  return { title: t('metaTitle') };
}

/** Y-06 İtiraz inceleme. İlk kararı veren kişi bu ekranı açamaz (API 403 döner, ekran açıklama gösterir). */
export default async function AppealPage({ params }: Props) {
  const { appealId } = await params;
  const viewer = await requireStaff('editor', 'coordinator');
  const [t, tb, f] = await Promise.all([
    getTranslations('panel.appeal'),
    getTranslations('panel.board'),
    getFormatter(),
  ]);
  const back = [{ label: t('back'), href: href('Y-01') }];
  let a: Awaited<ReturnType<typeof api.reviewAppeal>>;
  try {
    a = await api.reviewAppeal(appealId);
  } catch (e) {
    if (e instanceof ApiFailure && e.status === 403)
      return (
        <>
          <SiteHeader viewer={viewer} />
          <main className={s.page}>
            <Crumbs items={back} />
            <h1 className={s.title}>{t('title')}</h1>
            <p className={s.warn} role="alert">
              {e.body?.error.message ?? t('forbidden')}
            </p>
          </main>
        </>
      );
    throw e;
  }
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={back} />
        <Kicker>{t(`kind_${a.subjectType}`)}</Kicker>
        <h1 className={s.title}>{a.title}</h1>
        <p className={s.actions}>
          <StatusLabel kind={a.closed ? 'green' : 'yellow'}>{t(`status_${a.status}`)}</StatusLabel>
          {a.penName && <span className={s.small}>{a.penName}</span>}
          <span className={s.small}>{t('submitted', { date: when(a.submittedAt) })}</span>
        </p>

        <section className={s.section}>
          <h2 className={s.heading}>{t('decisionTitle')}</h2>
          <p className={s.text}>
            {a.subjectType === 'sanction'
              ? t('sanctionIs', { kind: a.decision.outcome })
              : t('decisionIs', {
                  outcome: tb(`editorOutcome_${a.decision.outcome}`),
                  date: when(a.decision.decidedAt),
                })}
            {a.decision.byBoard && ` ${t('byBoard')}`}
          </p>
          {a.decision.reasonCode && (
            <p className={s.small}>{t('guideCode', { code: a.decision.reasonCode })}</p>
          )}
          {a.decision.note && <p className={s.text}>{a.decision.note}</p>}
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('groundsTitle')}</h2>
          <p className={s.text}>{a.grounds}</p>
          {a.extra && <p className={s.small}>{a.extra}</p>}
        </section>

        {a.report && <ReportSummary report={a.report} />}
        <CaseText text={a.text} />

        {a.result && (
          <p className={s.warn}>
            {t('resultIs', { note: a.result.note, date: when(a.result.decidedAt) })}
          </p>
        )}

        {!a.closed && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('resultTitle')}</h2>
            <Form action={appealResultAction} submit={t('save')}>
              <input type="hidden" name="appealId" value={a.appealId} />
              <Group name="result" legend={`${t('result')} *`}>
                {(['upheld', 'overturned', 'partially_overturned'] as const).map((r) => (
                  <Check key={r} type="radio" name="result" value={r} label={t(`result_${r}`)} />
                ))}
              </Group>
              <p className={s.small}>{t('effects')}</p>
              <TextArea name="reason" label={`${t('reason')} *`} maxLength={2000} rows={4} />
            </Form>
            {a.canEscalate && (
              <form action={appealEscalateAction} className={s.actions}>
                <input type="hidden" name="appealId" value={a.appealId} />
                <TextLink submit>{t('escalate')}</TextLink>
                <span className={s.small}>{t('escalateHelp')}</span>
              </form>
            )}
          </section>
        )}
      </main>
    </>
  );
}
