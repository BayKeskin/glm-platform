import { type AuditedList, type FlagItem, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  excludeDayAction,
  flagBoardAction,
  flagInvalidateAction,
  flagResultAction,
  recomputeAction,
  recomputePublishAction,
  rerunAction,
} from '@/lib/actions/admin';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.lists');
  return { title: t('metaTitle') };
}

/**
 * K-08 Liste denetimi ve hile incelemesi. Listeyi elle sıralamak ya da puan girmek için hiçbir işlev
 * yoktur; düzeltme yalnızca aynı girdilerle yeniden hesap ve gerekçeli yayımdır.
 */
export default async function ListAuditPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('data_officer', 'coordinator', 'ustad');
  const [t, ta, tr, f, a] = await Promise.all([
    getTranslations('admin.lists'),
    getTranslations('admin'),
    getTranslations('review'),
    getFormatter(),
    api.adminLists(sp.tarih || undefined),
  ]);
  const canEdit = viewer.roles.includes('data_officer');
  const num = (n: number | null) =>
    n === null ? t('na') : f.number(n, { maximumFractionDigits: 3 });
  const label = (c: string) => {
    const [g, l] = c.split(':');
    return `${tr(`genre.${g}`)} · ${tr(`level.${l}`)}`;
  };
  const open = a.flags.filter((x) => x.status === 'open');
  const done = a.flags.filter((x) => x.status !== 'open');

  const flag = (x: FlagItem) => (
    <li key={x.id} className={s.item}>
      <h3 className={st.heading}>
        {t(`signal_${x.signal}`)}{' '}
        <StatusLabel
          kind={x.status === 'open' ? 'yellow' : x.status === 'confirmed' ? 'red' : 'green'}
        >
          {t(`flagStatus_${x.status}`)}
        </StatusLabel>
      </h3>
      <p className={st.text}>
        {x.workTitle ? t('flagWork', { title: x.workTitle }) : t('flagNoWork')}
        {x.score !== null ? ` · ${t('flagScore', { score: num(x.score) })}` : ''}
      </p>
      <ul className={s.plain}>
        {Object.entries(x.evidence).map(([k, v]) => (
          <li key={k} className={st.small}>
            {k}: {String(v)}
          </li>
        ))}
      </ul>
      {x.note && <p className={st.small}>{x.note}</p>}
      {canEdit && x.status === 'open' && (
        <>
          <Form action={flagResultAction} submit={t('flagSave')} submitAsLink>
            <input type="hidden" name="flagId" value={x.id} />
            <input type="hidden" name="date" value={a.date} />
            <Select
              name="result"
              label={`${t('flagResult')} *`}
              options={[
                { value: 'cleared', label: t('flagStatus_cleared') },
                { value: 'confirmed', label: t('flagStatus_confirmed') },
              ]}
            />
            <Check name="authorInvolved" label={`${t('authorInvolved')} *`} />
            <TextArea name="note" label={`${t('flagNote')} *`} rows={2} />
          </Form>
          <div className={s.row}>
            {x.subjectType !== 'reading' && (
              <PostLink action={flagInvalidateAction} fields={{ flagId: x.id, date: a.date }}>
                {t('invalidate')}
              </PostLink>
            )}
            {x.workId && (
              <PostLink action={flagBoardAction} fields={{ flagId: x.id, date: a.date }}>
                {t('toBoard')}
              </PostLink>
            )}
          </div>
        </>
      )}
    </li>
  );

  const list = (l: AuditedList) => (
    <section key={l.id} className={st.section}>
      <h3 className={st.heading}>
        {label(l.category)} · {t(`kind_${l.kind}`)}
        {l.revision > 1 ? ` · ${t('revision', { n: l.revision })}` : ''}
      </h3>
      {l.correctionReason && (
        <p className={st.small}>{t('corrected', { reason: l.correctionReason })}</p>
      )}
      {l.entries.length === 0 ? (
        <p className={st.small}>{t('emptyList')}</p>
      ) : (
        <table className={st.table}>
          <thead>
            <tr>
              <th scope="col">{t('rank')}</th>
              <th scope="col">{t('work')}</th>
              <th scope="col">{t('total')}</th>
              <th scope="col">{t('read')}</th>
              <th scope="col">{t('vote')}</th>
              <th scope="col">{t('continuation')}</th>
              <th scope="col">{t('consistency')}</th>
              <th scope="col">{t('inputs')}</th>
            </tr>
          </thead>
          <tbody>
            {l.entries.map((e) => (
              <tr key={e.workId}>
                <td>{e.rank}</td>
                <td>
                  {e.title} ({e.penName})
                </td>
                <td>{num(e.score)}</td>
                <td>{num(e.read)}</td>
                <td>{num(e.vote)}</td>
                <td>{num(e.continuation)}</td>
                <td>{num(e.consistency)}</td>
                <td className={st.small}>
                  {['reads', 'voteCount', 'missedDays']
                    .map((k) => (e.inputs[k] !== undefined ? `${k}: ${String(e.inputs[k])}` : null))
                    .filter(Boolean)
                    .join(' · ')}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {l.recompute && (
        <div className={s.stack}>
          <p className={st.text}>
            {l.recompute.differs ? t('recomputeDiffers') : t('recomputeSame')}
          </p>
          {l.recompute.differs && (
            <>
              <ol>
                {l.recompute.entries.map((e) => (
                  <li key={e.workId}>{e.title}</li>
                ))}
              </ol>
              {canEdit && (
                <Form action={recomputePublishAction} submit={t('publishCorrection')} submitAsLink>
                  <input type="hidden" name="recomputeId" value={l.recompute.id} />
                  <input type="hidden" name="date" value={a.date} />
                  <TextArea name="reason" label={`${t('correctionReason')} *`} rows={2} />
                </Form>
              )}
            </>
          )}
        </div>
      )}
      {canEdit && (
        <PostLink action={recomputeAction} fields={{ listId: l.id, date: a.date }}>
          {t('recompute')}
        </PostLink>
      )}
    </section>
  );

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
        <p className={st.small}>{t('noManual')}</p>

        <form method="get" className={s.row}>
          <Field name="tarih" type="date" label={t('date')} defaultValue={a.date} />
          <TextLink submit>{t('show')}</TextLink>
        </form>
        <p className={st.text}>
          {t('dayLine', { date: a.date })}
          {a.formulaVersion !== null ? ` · ${t('formula', { v: a.formulaVersion })}` : ''}
        </p>
        {a.run?.status === 'failed' && (
          <section className={st.section}>
            <p role="alert" className={st.warn}>
              {t('runFailed', { n: a.run.attempts })}
            </p>
            {a.run.error && <p className={st.small}>{a.run.error}</p>}
            {canEdit && (
              <PostLink action={rerunAction} fields={{ statDate: dayBefore(a.date), date: a.date }}>
                {t('rerun')}
              </PostLink>
            )}
          </section>
        )}
        {a.lists.length === 0 ? <p className={st.text}>{t('noLists')}</p> : a.lists.map(list)}

        <section className={st.section}>
          <h2 className={st.heading}>{t('flagsTitle')}</h2>
          {open.length === 0 ? (
            <p className={st.text}>{t('noFlags')}</p>
          ) : (
            <ul className={s.plain}>{open.map(flag)}</ul>
          )}
          {done.length > 0 && (
            <details>
              <summary>{t('doneFlags', { n: done.length })}</summary>
              <ul className={s.plain}>{done.map(flag)}</ul>
            </details>
          )}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('excludeTitle')}</h2>
          {a.excludedDays.length > 0 && (
            <ul className={s.plain}>
              {a.excludedDays.map((d) => (
                <li key={d.date} className={st.small}>
                  {d.date} — {d.reason}
                </li>
              ))}
            </ul>
          )}
          {canEdit && (
            <Form action={excludeDayAction} submit={t('exclude')} submitAsLink>
              <input type="hidden" name="date" value={a.date} />
              <Field name="excludeDate" type="date" label={`${t('excludeDate')} *`} />
              <TextArea name="reason" label={`${t('excludeReason')} *`} rows={2} />
            </Form>
          )}
        </section>
      </main>
    </>
  );
}

/** Liste tarihinin bir önceki günü (hesaplanan gün). */
function dayBefore(d: string): string {
  return new Date(Date.parse(`${d}T00:00:00Z`) - 86_400_000).toISOString().slice(0, 10);
}
