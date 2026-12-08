import { type CopyrightAdminItem, type DataRequestAdminItem, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  copyrightAskAction,
  copyrightDecideAction,
  copyrightExplanationAction,
  copyrightForwardAction,
  dataEraseAction,
  dataPrepareAction,
  dataRemoveWorkAction,
  dataResolveAction,
} from '@/lib/actions/protection';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
type T = Awaited<ReturnType<typeof getTranslations>>;

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.data');
  return { title: t('metaTitle') };
}

/**
 * K-13 Veri talepleri ve telif şikâyetleri. Son tarihi yaklaşanlar üstte. Silme geri alınamaz:
 * bekleme süresi dolmadan uygulanmaz, sonucu yazan ikinci onay ister. Veri sorumlusu yalnızca görür.
 */
export default async function DataRequestsAdmin({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('legal_officer', 'data_officer', 'coordinator', 'ustad');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.data'),
    getTranslations('admin'),
    getFormatter(),
    api.dataRequests(),
  ]);
  const day = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const open = (r: DataRequestAdminItem) => r.status === 'open' || r.status === 'in_progress';
  const live = d.requests.filter(open);
  const done = d.requests.filter((r) => !open(r));

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {!d.canAct && <p className={st.small}>{t('viewOnly')}</p>}
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('requestsTitle')}</h2>
          {live.length === 0 ? (
            <p className={st.text}>{t('noRequests')}</p>
          ) : (
            <ul className={s.plain}>
              {live.map((r) => (
                <Request key={r.id} r={r} t={t} day={day} canAct={d.canAct} />
              ))}
            </ul>
          )}
          {done.length > 0 && (
            <>
              <h3 className={st.heading}>{t('doneTitle')}</h3>
              <ul className={s.plain}>
                {done.slice(0, 20).map((r) => (
                  <li key={r.id} className={st.small}>
                    {t('doneLine', {
                      who: r.penName,
                      kind: t(`kind_${r.kind}`),
                      status: t(`status_${r.status}`),
                      at: day(r.requestedAt),
                    })}
                    {r.resultNote ? ` — ${r.resultNote}` : ''}
                  </li>
                ))}
              </ul>
            </>
          )}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('claimsTitle')}</h2>
          {d.claims.length === 0 ? (
            <p className={st.text}>{t('noClaims')}</p>
          ) : (
            <ul className={s.plain}>
              {d.claims.map((c) => (
                <Claim key={c.id} c={c} t={t} day={day} canAct={d.canAct} />
              ))}
            </ul>
          )}
        </section>
      </main>
    </>
  );
}

function Request(props: {
  r: DataRequestAdminItem;
  t: T;
  day: (iso: string) => string;
  canAct: boolean;
}) {
  const { r, t, day, canAct } = props;
  const hidden = <input type="hidden" name="id" value={r.id} />;
  return (
    <li className={s.item}>
      <span className={st.text}>
        {t('line', { who: r.penName, kind: t(`kind_${r.kind}`), at: day(r.requestedAt) })}{' '}
        <StatusLabel kind={r.urgent ? 'red' : 'secondary'}>
          {r.urgent ? t('urgent', { at: day(r.dueAt) }) : t('due', { at: day(r.dueAt) })}
        </StatusLabel>
      </span>
      {r.byGuardian && <span className={st.small}>{t('byGuardian')}</span>}
      {r.workTitle && <span className={st.small}>{t('work', { title: r.workTitle })}</span>}
      {r.detail && <span className={st.small}>{r.detail}</span>}

      {r.erase && (
        <div className={s.stack}>
          <p className={st.small}>
            {r.erase.worksChoice ? t(`choice_${r.erase.worksChoice}`) : t('choiceNone')}
            {r.erase.competingWork ? ` ${t('competing')}` : ''}
          </p>
          {r.erase.openMatters && <p className={st.warn}>{t('openMatters')}</p>}
          <p className={st.small}>{t('retainedTitle')}</p>
          {r.erase.retained.length === 0 ? (
            <p className={st.small}>{t('retainedNone')}</p>
          ) : (
            <ul className={s.plain}>
              {r.erase.retained.map((x) => (
                <li key={x.key} className={st.small}>
                  {t(`retained_${x.key}`, { n: x.count })}
                </li>
              ))}
            </ul>
          )}
          {!r.erase.waitOver && (
            <p className={st.small}>{t('waitUntil', { at: day(r.erase.waitEndsAt) })}</p>
          )}
        </div>
      )}

      {canAct && (
        <div className={s.stack}>
          {(r.kind === 'access' || r.kind === 'export') && (
            <div className={s.row}>
              <PostLink action={dataPrepareAction} fields={{ id: r.id }}>
                {r.hasExport ? t('prepareAgain') : t('prepare')}
              </PostLink>
              {r.hasExport && (
                <TextLink href={`${href('K-13')}/${r.id}/dosya`}>{t('download')}</TextLink>
              )}
            </div>
          )}
          {r.kind === 'erase' && r.erase?.waitOver && (
            <ConfirmAction
              label={t('erase')}
              consequence={t('eraseConsequence', { who: r.penName })}
              confirm={t('eraseConfirm')}
              cancel={t('cancel')}
              action={dataEraseAction}
            >
              {hidden}
              <label className={st.small}>
                {t('eraseNote')}
                <input name="note" required minLength={3} />
              </label>
            </ConfirmAction>
          )}
          {r.kind === 'work_removal' && (
            <Form action={dataRemoveWorkAction} submit={t('removeWork')} submitAsLink>
              {hidden}
              <TextArea name="note" label={`${t('resultNote')} *`} rows={2} maxLength={2000} />
            </Form>
          )}
          <Form action={dataResolveAction} submit={t('resolve')} submitAsLink>
            {hidden}
            <Select
              name="result"
              label={`${t('result')} *`}
              options={(r.kind === 'erase' || r.kind === 'work_removal'
                ? (['rejected'] as const)
                : (['completed', 'rejected'] as const)
              ).map((v) => ({ value: v, label: t(`result_${v}`) }))}
            />
            <TextArea name="note" label={`${t('resultNote')} *`} rows={2} maxLength={2000} />
          </Form>
        </div>
      )}
    </li>
  );
}

function Claim(props: {
  c: CopyrightAdminItem;
  t: T;
  day: (iso: string) => string;
  canAct: boolean;
}) {
  const { c, t, day, canAct } = props;
  const closed = c.status === 'upheld' || c.status === 'rejected';
  const hidden = <input type="hidden" name="id" value={c.id} />;
  return (
    <li className={s.item}>
      <span className={st.text}>
        {t('claimLine', { who: c.claimantName, work: c.workTitle, author: c.authorPenName })}{' '}
        <StatusLabel kind={closed ? 'secondary' : 'yellow'}>{t(`claim_${c.status}`)}</StatusLabel>
      </span>
      <dl className={s.evidence}>
        <dt>{t('claimant')}</dt>
        <dd>
          {c.claimantName} · {c.claimantEmail}
        </dd>
        <dt>{t('original')}</dt>
        <dd>{c.originalRef}</dd>
        <dt>{t('claimDetail')}</dt>
        <dd>{c.detail}</dd>
        <dt>{t('received')}</dt>
        <dd>{day(c.createdAt)}</dd>
        {c.explanationRequestedAt && (
          <>
            <dt>{t('explanationAsked')}</dt>
            <dd>{day(c.explanationRequestedAt)}</dd>
          </>
        )}
        <dt>{t('authorExplanation')}</dt>
        <dd>{c.authorExplanation ?? t('noExplanation')}</dd>
        {c.decisionNote && (
          <>
            <dt>{t('decisionNote')}</dt>
            <dd>{c.decisionNote}</dd>
          </>
        )}
        {c.boardCaseId && (
          <>
            <dt>{t('board')}</dt>
            <dd>{t('boardOpened')}</dd>
          </>
        )}
      </dl>
      {canAct && !closed && (
        <div className={s.stack}>
          {!c.explanationRequestedAt && (
            <PostLink action={copyrightAskAction} fields={{ id: c.id }}>
              {t('askAuthor')}
            </PostLink>
          )}
          {c.explanationRequestedAt && (
            <Form action={copyrightExplanationAction} submit={t('saveExplanation')} submitAsLink>
              {hidden}
              <TextArea
                name="text"
                label={`${t('authorExplanation')} *`}
                rows={3}
                maxLength={2000}
              />
            </Form>
          )}
          <Form action={copyrightDecideAction} submit={t('decide')} submitAsLink>
            {hidden}
            <Select
              name="decision"
              label={`${t('decision')} *`}
              options={[
                { value: 'upheld', label: t('claim_upheld_option') },
                { value: 'rejected', label: t('claim_rejected_option') },
              ]}
            />
            <TextArea name="note" label={`${t('decisionNote')} *`} rows={2} maxLength={2000} />
          </Form>
          {!c.boardCaseId && (
            <Form action={copyrightForwardAction} submit={t('forward')} submitAsLink>
              {hidden}
              <TextArea name="note" label={`${t('forwardNote')} *`} rows={2} maxLength={2000} />
            </Form>
          )}
        </div>
      )}
    </li>
  );
}
