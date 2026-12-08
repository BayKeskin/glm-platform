import { href, type SafeguardingDetail, type SafeguardingItem } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Check, Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  caseClaimAction,
  caseCloseAction,
  caseContactAction,
  caseFreezeAction,
  caseReferAction,
  caseUpdateAction,
} from '@/lib/actions/protection';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.safeguarding');
  return { title: t('metaTitle') };
}

const kindOf = (sev: SafeguardingItem['severity']) =>
  sev === 'urgent' ? 'red' : sev === 'high' ? 'yellow' : 'secondary';

/**
 * K-12 Koruma vakaları. Yalnızca koruma sorumlusu girer; bu ekrana her erişim denetim kaydına yazılır.
 * Çocuk hesaplarında yalnızca rumuz görünür; notlar yalnızca bu ekranda okunur.
 */
export default async function SafeguardingPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('safeguarding_officer');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.safeguarding'),
    getTranslations('admin'),
    getFormatter(),
    api.safeguarding(sp.vaka),
  ]);
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  const c = d.selected;

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.small}>{t('accessNote')}</p>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('openTitle')}</h2>
          {d.items.length === 0 ? (
            <p className={st.text}>{t('noneOpen')}</p>
          ) : (
            <ul className={s.plain}>
              {d.items.map((i) => (
                <li key={i.id} className={s.item}>
                  <span className={st.text}>
                    <TextLink href={`${href('K-12')}?vaka=${i.id}`}>
                      {t('line', { who: i.penName, concern: t(`concern_${i.concern}`) })}
                    </TextLink>{' '}
                    <StatusLabel kind={kindOf(i.severity)}>
                      {t(`severity_${i.severity}`)}
                    </StatusLabel>
                  </span>
                  <span className={st.small}>
                    {t('meta', {
                      source: t(`source_${i.source}`),
                      at: when(i.openedAt),
                      who: i.assignedTo ?? t('unassigned'),
                    })}
                  </span>
                  {i.minutesLeft !== null && (
                    <span className={st.warn}>
                      {i.minutesLeft > 0
                        ? t('countdown', { minutes: i.minutesLeft })
                        : t('overdue')}
                    </span>
                  )}
                  {i.escalated && <span className={st.warn}>{t('escalated')}</span>}
                </li>
              ))}
            </ul>
          )}
        </section>

        {c && <Detail c={c} t={t} when={when} escalationMinutes={d.escalationMinutes} />}
      </main>
    </>
  );
}

type T = Awaited<ReturnType<typeof getTranslations>>;

function Detail(props: {
  c: SafeguardingDetail;
  t: T;
  when: (iso: string) => string;
  escalationMinutes: number;
}) {
  const { c, t, when } = props;
  const closed = c.status === 'closed';
  const hidden = <input type="hidden" name="caseId" value={c.id} />;
  return (
    <section className={st.section}>
      <h2 className={st.heading}>{t('detailTitle', { who: c.penName })}</h2>
      <dl className={s.evidence}>
        <dt>{t('fConcern')}</dt>
        <dd>{t(`concern_${c.concern}`)}</dd>
        <dt>{t('fSource')}</dt>
        <dd>{t(`source_${c.source}`)}</dd>
        <dt>{t('fSeverity')}</dt>
        <dd>
          <StatusLabel kind={kindOf(c.severity)}>{t(`severity_${c.severity}`)}</StatusLabel>
        </dd>
        <dt>{t('fAge')}</dt>
        <dd>{t(`age_${c.ageGroup}`)}</dd>
        <dt>{t('fGuardian')}</dt>
        <dd>
          {t(`guardian_${c.guardian.status}`)}
          {c.guardian.penName ? ` · ${c.guardian.penName}` : ''}
        </dd>
        <dt>{t('fOpened')}</dt>
        <dd>{when(c.openedAt)}</dd>
        {c.guardianContactedAt && (
          <>
            <dt>{t('fContacted')}</dt>
            <dd>{when(c.guardianContactedAt)}</dd>
          </>
        )}
        {c.authorityReferredAt && (
          <>
            <dt>{t('fReferred')}</dt>
            <dd>{when(c.authorityReferredAt)}</dd>
          </>
        )}
        {c.accountFrozen && (
          <>
            <dt>{t('fAccount')}</dt>
            <dd>
              <StatusLabel kind="yellow">{t('frozen')}</StatusLabel>
            </dd>
          </>
        )}
        {closed && (
          <>
            <dt>{t('fClosure')}</dt>
            <dd>
              {c.closureKind ? t(`closure_${c.closureKind}`) : ''} — {c.closureReason}
            </dd>
          </>
        )}
      </dl>

      {c.content && (
        <div className={s.stack}>
          <h3 className={st.heading}>{t('contentTitle')}</h3>
          <p className={st.small}>{c.content.label}</p>
          {c.content.excerpt && <blockquote className={st.text}>{c.content.excerpt}</blockquote>}
        </div>
      )}

      {c.previous.length > 0 && (
        <div className={s.stack}>
          <h3 className={st.heading}>{t('previousTitle')}</h3>
          <ul className={s.plain}>
            {c.previous.map((p) => (
              <li key={p.id} className={st.small}>
                {t('previousLine', {
                  at: when(p.openedAt),
                  concern: t(`concern_${p.concern}`),
                  status: t(`status_${p.status}`),
                })}
              </li>
            ))}
          </ul>
        </div>
      )}

      {!closed && !c.assignedToMe && (
        <Form action={caseClaimAction} submit={t('claim')}>
          {hidden}
          <p className={st.small}>
            {c.assignedTo ? t('claimedByOther', { who: c.assignedTo }) : t('claimHelp')}
          </p>
        </Form>
      )}

      {!closed && c.assignedToMe && (
        <>
          <Form action={caseUpdateAction} submit={t('save')}>
            {hidden}
            <Select
              name="severity"
              label={`${t('fSeverity')} *`}
              defaultValue={c.severity}
              options={(['low', 'medium', 'high', 'urgent'] as const).map((v) => ({
                value: v,
                label: t(`severity_${v}`),
              }))}
            />
            <TextArea
              name="notes"
              label={t('notes')}
              help={t('notesHelp')}
              rows={6}
              defaultValue={c.notes}
              maxLength={4000}
            />
            <Check
              name="guardianIsConcern"
              label={t('guardianIsConcern')}
              defaultChecked={c.guardianIsConcern}
            />
          </Form>

          {c.guardianIsConcern ? (
            <p className={st.small}>{t('noGuardianContact')}</p>
          ) : (
            <Form action={caseContactAction} submit={t('contact')} submitAsLink>
              {hidden}
              <Field name="at" type="datetime-local" label={t('contactAt')} />
              <Field name="note" label={t('contactNote')} maxLength={1000} />
            </Form>
          )}

          <Form action={caseReferAction} submit={t('refer')} submitAsLink>
            {hidden}
            <Field name="at" type="datetime-local" label={t('referAt')} />
            <Field name="note" label={t('referNote')} maxLength={1000} />
          </Form>

          {!c.accountFrozen && (
            <ConfirmAction
              label={t('freeze')}
              consequence={t('freezeConsequence', { who: c.penName })}
              confirm={t('freezeConfirm')}
              cancel={t('cancel')}
              action={caseFreezeAction}
            >
              {hidden}
              <label className={st.small}>
                {t('freezeReason')}
                <input name="reason" required minLength={5} />
              </label>
            </ConfirmAction>
          )}

          <Form action={caseCloseAction} submit={t('close')} submitAsLink>
            {hidden}
            <Select
              name="kind"
              label={`${t('closeKind')} *`}
              options={(['resolved', 'false_alarm', 'referred'] as const).map((v) => ({
                value: v,
                label: t(`closure_${v}`),
              }))}
            />
            <TextArea name="reason" label={`${t('closeReason')} *`} rows={2} maxLength={500} />
          </Form>
        </>
      )}
      <p className={st.small}>{t('escalationNote', { minutes: props.escalationMinutes })}</p>
    </section>
  );
}
