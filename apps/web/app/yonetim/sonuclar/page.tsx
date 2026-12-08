import { href, type ResultsPage } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Confirm } from '@/components/admin/Confirm';
import { PostLink } from '@/components/admin/PostLink';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import j from '@/components/judging/judging.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  announceAction,
  approveAction,
  computeAction,
  resultAppealAction,
} from '@/lib/actions/judging';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';
import { categoryLabel, judgingSeason } from '@/lib/judging';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
type Cat = ResultsPage['categories'][number];

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.results');
  return { title: t('metaTitle') };
}

const fmt = (n: number | null) => (n == null ? '—' : n.toLocaleString('tr'));

/**
 * K-10 Sonuç hesaplama ve ilan. Bütün turlar kilitlenince hesaplanır; koordinatör ve veri sorumlusu ayrı
 * kişiler olarak onaylar. Açık hile işareti, sonuç itirazı, telif şikâyeti ya da kurul dosyası varken ilan
 * bekler. Liste ve puan elle değiştirilemez: düzeltme yeniden hesaplamadır.
 */
export default async function ResultsAdmin({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad', 'data_officer');
  const [t, ta, tr, f, season] = await Promise.all([
    getTranslations('admin.results'),
    getTranslations('admin'),
    getTranslations(),
    getFormatter(),
    judgingSeason(sp.sezon),
  ]);
  const d = season.id ? await api.adminResults(season.id) : null;
  const sezon = season.id ?? '';
  const at = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });

  const actions = (c: Cat) => {
    const k = c.computed;
    const announced = !!k?.announcedAt;
    return (
      <div className={s.stack}>
        {d?.isCoordinator && c.ready && (
          <Confirm
            label={k ? t('recompute') : t('compute')}
            consequence={announced ? t('recomputeConsequence') : t('computeConsequence')}
            confirm={t('computeConfirm')}
            cancel={t('cancel')}
            action={computeAction}
          >
            <input type="hidden" name="sezon" value={sezon} />
            <input type="hidden" name="categoryId" value={c.categoryId} />
            {announced && (
              <label className={st.small}>
                {t('updateNote')}
                <input name="note" required minLength={5} maxLength={500} />
              </label>
            )}
          </Confirm>
        )}
        {k && !announced && (
          <div className={s.row}>
            {d?.isCoordinator && !k.coordinatorApproval && (
              <PostLink
                action={approveAction}
                fields={{
                  categoryId: c.categoryId,
                  sezon,
                  as: 'coordinator',
                  revision: String(k.revision),
                }}
              >
                {t('approveCoordinator')}
              </PostLink>
            )}
            {d?.isDataOfficer && !k.dataApproval && (
              <PostLink
                action={approveAction}
                fields={{
                  categoryId: c.categoryId,
                  sezon,
                  as: 'data_officer',
                  revision: String(k.revision),
                }}
              >
                {t('approveData')}
              </PostLink>
            )}
          </div>
        )}
        {d?.isCoordinator && k?.coordinatorApproval && k.dataApproval && !announced && (
          <Form action={announceAction} submit={t('announce')} submitAsLink>
            <input type="hidden" name="sezon" value={sezon} />
            <input type="hidden" name="categoryId" value={c.categoryId} />
            <Field
              name="announceAt"
              type="datetime-local"
              label={`${t('announceAt')} *`}
              help={t('announceHelp')}
            />
          </Form>
        )}
      </div>
    );
  };

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <SeasonPicker path={href('K-10')} seasons={season.page.seasons} selected={season.id} />
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        {!d && <p className={st.text}>{t('noSeason')}</p>}
        {d?.categories.map((c) => {
          const k = c.computed;
          return (
            <section key={c.categoryId} className={st.section}>
              <h2 className={st.heading}>{categoryLabel(tr, c, true)}</h2>
              {!c.ready && <p className={j.warn}>{t('notReady')}</p>}
              {c.holds.length > 0 && (
                <p className={j.warn}>
                  {t('holds', {
                    list: c.holds.map((h) => t(`hold_${h.kind}`, { n: h.count })).join(', '),
                  })}
                </p>
              )}
              {k && (
                <dl className={j.numbers}>
                  <dt>{t('revision')}</dt>
                  <dd>{t('revisionLine', { n: k.revision, at: at(k.computedAt) })}</dd>
                  <dt>{t('coordinatorApproval')}</dt>
                  <dd>
                    {k.coordinatorApproval
                      ? t('approvedBy', {
                          by: k.coordinatorApproval.by,
                          at: at(k.coordinatorApproval.at),
                        })
                      : t('waiting')}
                  </dd>
                  <dt>{t('dataApproval')}</dt>
                  <dd>
                    {k.dataApproval
                      ? t('approvedBy', { by: k.dataApproval.by, at: at(k.dataApproval.at) })
                      : t('waiting')}
                  </dd>
                  <dt>{t('announcement')}</dt>
                  <dd>
                    {k.announcedAt
                      ? t('announcedAt', { at: at(k.announcedAt) })
                      : k.announceAt
                        ? t('scheduled', { at: at(k.announceAt) })
                        : t('notAnnounced')}
                  </dd>
                  {k.noAward && (
                    <>
                      <dt>{t('noAwardTitle')}</dt>
                      <dd>{t('noAward')}</dd>
                    </>
                  )}
                  {k.updateNote && (
                    <>
                      <dt>{t('updateNoteTitle')}</dt>
                      <dd>{k.updateNote}</dd>
                    </>
                  )}
                </dl>
              )}
              {c.rows.length > 0 && (
                <div className={j.scroll}>
                  <table className={st.table}>
                    <thead>
                      <tr>
                        <th scope="col">{t('rank')}</th>
                        <th scope="col">{t('work')}</th>
                        <th scope="col">{t('reader')}</th>
                        <th scope="col">{t('judge')}</th>
                        <th scope="col">{t('bonus')}</th>
                        <th scope="col">{t('combined')}</th>
                        <th scope="col">{t('state')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {c.rows.map((r) => (
                        <tr key={r.workId}>
                          <td>
                            {r.rank ?? '—'}
                            {r.tie && ` ${t('tie')}`}
                          </td>
                          <td>
                            {r.title} · {r.penName}
                          </td>
                          <td>
                            {t('readerCell', { score: fmt(r.readerScore), votes: r.voteCount })}
                          </td>
                          <td>{fmt(r.judgeScore)}</td>
                          <td>{fmt(r.bonus)}</td>
                          <td>{fmt(r.combined)}</td>
                          <td>
                            {r.awards.map((a) => (
                              <StatusLabel key={a} kind="green">
                                {t(`award_${a}`)}
                              </StatusLabel>
                            ))}
                            {!r.eligible && r.reason && (
                              <StatusLabel kind="secondary">{t(`reason_${r.reason}`)}</StatusLabel>
                            )}
                            {r.eligible &&
                              r.shortlisted &&
                              r.awards.length === 0 &&
                              t('shortlisted')}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
              {actions(c)}
              {c.appeals.length > 0 && (
                <>
                  <h3 className={st.heading}>{t('appealsTitle')}</h3>
                  <ul className={s.plain}>
                    {c.appeals.map((a) => (
                      <li key={a.appealId} className={s.item}>
                        <span>
                          {t('appealLine', { title: a.workTitle, at: at(a.submittedAt) })}{' '}
                          <StatusLabel
                            kind={
                              a.status === 'submitted' || a.status === 'under_review'
                                ? 'yellow'
                                : 'secondary'
                            }
                          >
                            {t(`appeal_${a.status}`)}
                          </StatusLabel>
                        </span>
                        <span className={st.small}>{a.grounds}</span>
                        {d.isCoordinator &&
                          (a.status === 'submitted' || a.status === 'under_review') && (
                            <form action={resultAppealAction} className={s.row}>
                              <input type="hidden" name="sezon" value={sezon} />
                              <input type="hidden" name="appealId" value={a.appealId} />
                              <label className={st.small}>
                                {t('appealResult')}
                                <select name="result">
                                  <option value="upheld">{t('appeal_upheld')}</option>
                                  <option value="overturned">{t('appeal_overturned')}</option>
                                </select>
                              </label>
                              <label className={st.small}>
                                {t('appealNote')}
                                <input name="note" required minLength={10} maxLength={2000} />
                              </label>
                              <TextLink submit>{t('appealSave')}</TextLink>
                            </form>
                          )}
                      </li>
                    ))}
                  </ul>
                </>
              )}
            </section>
          );
        })}
        <p className={st.small}>{t('note')}</p>
      </main>
    </>
  );
}
