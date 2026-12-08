import { type AdminRound, href, instantToLocal } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Confirm } from '@/components/admin/Confirm';
import { PostLink } from '@/components/admin/PostLink';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { Field, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import j from '@/components/judging/judging.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  accuracyAction,
  codesAction,
  distributeAction,
  panelAction,
  reassignAction,
  recusalDecisionAction,
  roundLockAction,
  roundOpenAction,
  roundRemindAction,
  roundSaveAction,
  unlockAction,
} from '@/lib/actions/judging';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';
import { categoryLabel, judgingSeason } from '@/lib/judging';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
type T = Awaited<ReturnType<typeof getTranslations>>;

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.rounds');
  return { title: t('metaTitle') };
}

const TZ = 'Europe/Istanbul';
const local = (iso: string | null) => (iso ? instantToLocal(iso, TZ) : undefined);

/** Gerekçe alanı: kilit, kilit açma, yeniden atama ve kararlar gerekçesiz yapılmaz (denetim kaydına gider). */
function Reason({ t, name = 'reason' }: { t: T; name?: string }) {
  return (
    <label className={st.small}>
      {t('reason')}
      <input name={name} required minLength={5} maxLength={1000} />
    </label>
  );
}

/**
 * K-09 Hakem turu yönetimi. Kategori başına kör kodlama, final kurulu, ön tur ve final turu; dağıtım, açma,
 * hatırlatma ve kilit. Kod-eser eşleşmesi ve kimlik taraması yalnızca koordinatöre. İlmî ekip üyesi doğruluk
 * hatası işaretlerini burada doğrular.
 */
export default async function RoundsAdmin({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad', 'board_member');
  const [t, ta, tr, season] = await Promise.all([
    getTranslations('admin.rounds'),
    getTranslations('admin'),
    getTranslations(),
    judgingSeason(sp.sezon),
  ]);
  const d = season.id ? await api.adminRounds(season.id) : null;
  const sezon = season.id ?? '';
  const hidden = <input type="hidden" name="sezon" value={sezon} />;

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <SeasonPicker path={href('K-09')} seasons={season.page.seasons} selected={season.id} />
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        {!d && <p className={st.text}>{t('noSeason')}</p>}

        {d && d.accuracyFlags.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('accuracyTitle')}</h2>
            <ul className={s.plain}>
              {d.accuracyFlags.map((a) => (
                <li key={a.assignmentId} className={s.item}>
                  <span>
                    <strong>{a.blindCode}</strong> · {a.note}
                  </span>
                  {a.verdict ? (
                    <StatusLabel kind={a.verdict === 'confirmed' ? 'red' : 'green'}>
                      {t(`verdict_${a.verdict}`)}
                    </StatusLabel>
                  ) : d.isTheology ? (
                    <form action={accuracyAction} className={s.row}>
                      {hidden}
                      <input type="hidden" name="assignmentId" value={a.assignmentId} />
                      <label className={st.small}>
                        {t('verdict')}
                        <select name="verdict">
                          <option value="confirmed">{t('verdict_confirmed')}</option>
                          <option value="dismissed">{t('verdict_dismissed')}</option>
                        </select>
                      </label>
                      <label className={st.small}>
                        {t('verdictNote')}
                        <input name="note" required minLength={5} maxLength={1000} />
                      </label>
                      <TextLink submit>{t('verdictSave')}</TextLink>
                    </form>
                  ) : (
                    <StatusLabel kind="yellow">{t('verdictPending')}</StatusLabel>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}

        {d?.categories.map((c) => (
          <section key={c.categoryId} className={st.section}>
            <h2 className={st.heading}>{categoryLabel(tr, c, true)}</h2>
            <p className={st.text}>
              {t('categoryLine', { works: c.eligibleWorks, codes: c.codes })}
              {c.childLevel && ` ${t('childNote')}`}
            </p>
            <p className={st.small}>
              {c.panel.length === 0
                ? t('noPanel')
                : t('panel', {
                    names: c.panel
                      .map((p) => (p.pedagogue ? t('pedagogue', { name: p.penName }) : p.penName))
                      .join(', '),
                  })}
            </p>
            {d.isCoordinator && (
              <div className={s.row}>
                <PostLink action={codesAction} fields={{ categoryId: c.categoryId, sezon }}>
                  {c.codes ? t('codesAgain') : t('codes')}
                </PostLink>
              </div>
            )}
            {d.isCoordinator && (
              <Form action={panelAction} submit={t('panelSave')} submitAsLink>
                {hidden}
                <input type="hidden" name="categoryId" value={c.categoryId} />
                <TextArea
                  name="members"
                  label={t('panelMembers')}
                  help={c.childLevel ? t('panelHelpChild') : t('panelHelp')}
                  defaultValue={c.panel.map((p) => p.penName).join(', ')}
                  rows={2}
                  maxLength={400}
                />
              </Form>
            )}
            {c.codeMap && c.codeMap.length > 0 && (
              <details>
                <summary className={st.small}>{t('codeMap', { n: c.codeMap.length })}</summary>
                <table className={st.table}>
                  <thead>
                    <tr>
                      <th scope="col">{t('code')}</th>
                      <th scope="col">{t('work')}</th>
                      <th scope="col">{t('identity')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {c.codeMap.map((m) => (
                      <tr key={m.blindCode}>
                        <td>{m.blindCode}</td>
                        <td>{m.title}</td>
                        <td>
                          {m.identityHits > 0 ? (
                            <StatusLabel kind="yellow">
                              {t('identityHits', { n: m.identityHits })}
                            </StatusLabel>
                          ) : (
                            t('identityNone')
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </details>
            )}
            {c.rounds.map((r) => (
              <Round
                key={r.roundId}
                r={r}
                t={t}
                sezon={sezon}
                categoryId={c.categoryId}
                coordinator={d.isCoordinator}
              />
            ))}
            {d.isCoordinator &&
              (['preliminary', 'final'] as const)
                .filter((stage) => !c.rounds.some((r) => r.stage === stage))
                .map((stage) => (
                  <details key={stage}>
                    <summary className={st.small}>{t(`create_${stage}`)}</summary>
                    <RoundForm t={t} sezon={sezon} categoryId={c.categoryId} stage={stage} />
                  </details>
                ))}
          </section>
        ))}

        {d && d.judges.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('judgesTitle')}</h2>
            <ul className={s.plain}>
              {d.judges.map((x) => (
                <li key={x.penName} className={s.item}>
                  <span>
                    {x.penName} · {t('load', { n: x.load })}{' '}
                    <StatusLabel kind={x.signed ? 'green' : 'yellow'}>
                      {x.signed ? t('signed') : t('unsigned')}
                    </StatusLabel>
                  </span>
                </li>
              ))}
            </ul>
          </section>
        )}
      </main>
    </>
  );
}

function RoundForm(props: {
  t: T;
  sezon: string;
  categoryId: string;
  stage: 'preliminary' | 'final';
  r?: AdminRound;
}) {
  const { t, r } = props;
  return (
    <Form action={roundSaveAction} submit={t('roundSave')} submitAsLink>
      <input type="hidden" name="sezon" value={props.sezon} />
      <input type="hidden" name="categoryId" value={props.categoryId} />
      <input type="hidden" name="stage" value={props.stage} />
      <Field
        name="judgesPerWork"
        type="number"
        label={`${t('judgesPerWork')} *`}
        help={props.stage === 'final' ? t('judgesPerWorkFinal') : undefined}
        min={1}
        max={5}
        defaultValue={r?.judgesPerWork ?? 3}
      />
      <Field
        name="threshold"
        type="number"
        label={`${t('threshold')} *`}
        help={t('thresholdHelp')}
        min={1}
        max={100}
        defaultValue={r?.threshold ?? 15}
      />
      <Field
        name="shortlistSize"
        type="number"
        label={`${t('shortlistSize')} *`}
        min={1}
        max={50}
        defaultValue={r?.shortlistSize ?? 10}
      />
      <Field
        name="opensAt"
        type="datetime-local"
        label={`${t('opensAt')} *`}
        defaultValue={local(r?.opensAt ?? null)}
      />
      <Field
        name="closesAt"
        type="datetime-local"
        label={`${t('closesAt')} *`}
        defaultValue={local(r?.closesAt ?? null)}
      />
    </Form>
  );
}

function Round(props: {
  r: AdminRound;
  t: T;
  sezon: string;
  categoryId: string;
  coordinator: boolean;
}) {
  const { r, t, sezon } = props;
  const can = props.coordinator && r.status !== 'locked';
  const hidden = (
    <>
      <input type="hidden" name="sezon" value={sezon} />
      <input type="hidden" name="roundId" value={r.roundId} />
    </>
  );
  return (
    <div className={s.item}>
      <h3 className={st.heading}>
        {t(`stage_${r.stage}`)}{' '}
        <StatusLabel
          kind={r.status === 'locked' ? 'green' : r.status === 'open' ? 'accent' : 'secondary'}
        >
          {t(`status_${r.status}`)}
        </StatusLabel>
      </h3>
      <dl className={j.numbers}>
        <dt>{t('n_works')}</dt>
        <dd>{r.works}</dd>
        <dt>{t('n_judges')}</dt>
        <dd>{t('judgesSigned', { judges: r.judges, signed: r.signed })}</dd>
        <dt>{t('n_assignments')}</dt>
        <dd>
          {t('assignmentsLine', {
            total: r.assignments,
            submitted: r.submitted,
            pct: r.completionPct,
          })}
        </dd>
        <dt>{t('n_rules')}</dt>
        <dd>
          {t('rulesLine', {
            per: r.judgesPerWork,
            threshold: r.threshold,
            shortlist: r.shortlistSize ?? 0,
          })}
        </dd>
        {(r.tiebreaks > 0 || r.recusals > 0) && (
          <>
            <dt>{t('n_events')}</dt>
            <dd>{t('eventsLine', { tiebreaks: r.tiebreaks, recusals: r.recusals })}</dd>
          </>
        )}
      </dl>
      {r.blockers.length > 0 && (
        <ul className={s.plain}>
          {r.blockers.map((b) => (
            <li key={b} className={st.small}>
              <StatusLabel kind="yellow">{t(`blocker_${b}`)}</StatusLabel>
            </li>
          ))}
        </ul>
      )}
      {can && (
        <div className={s.row}>
          {r.status === 'planned' && (
            <PostLink action={distributeAction} fields={{ roundId: r.roundId, sezon }}>
              {t('distribute')}
            </PostLink>
          )}
          {r.status === 'planned' && (
            <Confirm
              label={t('open')}
              consequence={t('openConsequence')}
              confirm={t('openConfirm')}
              cancel={t('cancel')}
              action={roundOpenAction}
            >
              {hidden}
            </Confirm>
          )}
          {r.status === 'open' && (
            <PostLink action={roundRemindAction} fields={{ roundId: r.roundId, sezon }}>
              {t('remind')}
            </PostLink>
          )}
          {r.status !== 'planned' && (
            <Confirm
              label={t('lock')}
              consequence={r.stage === 'final' ? t('lockConsequenceFinal') : t('lockConsequence')}
              confirm={t('lockConfirm')}
              cancel={t('cancel')}
              action={roundLockAction}
            >
              {hidden}
              <Reason t={t} />
            </Confirm>
          )}
        </div>
      )}
      {can && r.status === 'planned' && (
        <details>
          <summary className={st.small}>{t('edit')}</summary>
          <RoundForm t={t} sezon={sezon} categoryId={props.categoryId} stage={r.stage} r={r} />
        </details>
      )}
      {r.assignmentList.length > 0 && (
        <details>
          <summary className={st.small}>{t('assignments', { n: r.assignmentList.length })}</summary>
          <ul className={s.plain}>
            {r.assignmentList.map((a) => (
              <li key={a.assignmentId} className={s.item}>
                <span>
                  {t('assignmentLine', { code: a.blindCode, judge: a.judge })}{' '}
                  <StatusLabel
                    kind={
                      a.state === 'submitted'
                        ? 'green'
                        : a.state === 'recusal_pending'
                          ? 'yellow'
                          : 'secondary'
                    }
                  >
                    {t(`state_${a.state}`)}
                  </StatusLabel>
                  {a.tiebreak && ` · ${t('tiebreak')}`}
                </span>
                {a.recusalReason && (
                  <span className={st.small}>
                    {t('recusalLine', { reason: a.recusalReason, note: a.recusalNote ?? '' })}
                  </span>
                )}
                {props.coordinator && (
                  <div className={s.row}>
                    {a.state === 'recusal_pending' && (
                      <>
                        <Confirm
                          label={t('recusalApprove')}
                          consequence={t('recusalApproveConsequence')}
                          confirm={t('recusalApproveConfirm')}
                          cancel={t('cancel')}
                          action={recusalDecisionAction}
                        >
                          <input type="hidden" name="sezon" value={sezon} />
                          <input type="hidden" name="assignmentId" value={a.assignmentId} />
                          <input type="hidden" name="approve" value="1" />
                          <Reason t={t} />
                        </Confirm>
                        <Confirm
                          label={t('recusalReject')}
                          consequence={t('recusalRejectConsequence')}
                          confirm={t('recusalRejectConfirm')}
                          cancel={t('cancel')}
                          action={recusalDecisionAction}
                        >
                          <input type="hidden" name="sezon" value={sezon} />
                          <input type="hidden" name="assignmentId" value={a.assignmentId} />
                          <input type="hidden" name="approve" value="0" />
                          <Reason t={t} />
                        </Confirm>
                      </>
                    )}
                    {a.state !== 'submitted' &&
                      a.state !== 'recusal_pending' &&
                      r.status !== 'locked' && (
                        <Confirm
                          label={t('reassign')}
                          consequence={t('reassignConsequence')}
                          confirm={t('reassignConfirm')}
                          cancel={t('cancel')}
                          action={reassignAction}
                        >
                          <input type="hidden" name="sezon" value={sezon} />
                          <input type="hidden" name="assignmentId" value={a.assignmentId} />
                          <label className={st.small}>
                            {t('reassignTo')}
                            <input name="toPenName" maxLength={60} />
                          </label>
                          <Reason t={t} />
                        </Confirm>
                      )}
                    {a.locked && r.status !== 'locked' && (
                      <Confirm
                        label={t('unlock')}
                        consequence={t('unlockConsequence')}
                        confirm={t('unlockConfirm')}
                        cancel={t('cancel')}
                        action={unlockAction}
                      >
                        <input type="hidden" name="sezon" value={sezon} />
                        <input type="hidden" name="assignmentId" value={a.assignmentId} />
                        <Reason t={t} />
                      </Confirm>
                    )}
                  </div>
                )}
              </li>
            ))}
          </ul>
        </details>
      )}
    </div>
  );
}
