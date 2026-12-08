import { href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Field } from '@/components/forms/Field';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = {
  params: Promise<{ workId: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.stats');
  return { title: t('metaTitle') };
}

/**
 * S-09 İstatistikler. Yalnızca toplamlar ve ortalamalar; kimin okuduğu ya da oy verdiği gösterilmez.
 * En az oy sayısının altında ortalama yazılmaz, yerine açıklama gelir.
 */
export default async function StatsPage({ params, searchParams }: Props) {
  const [{ workId }, sp] = await Promise.all([params, searchParams]);
  const viewer = await requireViewer();
  const [t, f, w] = await Promise.all([
    getTranslations('studio.stats'),
    getFormatter(),
    orNotFound(api.workStats(workId, { from: sp.from || undefined, to: sp.to || undefined })),
  ]);
  const pct = (v: number | null) => (v === null ? t('none') : f.number(v, { style: 'percent' }));
  const avg = (v: number | null) =>
    v === null ? t('belowMin', { n: w.minVotes }) : f.number(v, { maximumFractionDigits: 1 });
  const day = (d: string) =>
    f.dateTime(new Date(`${d}T12:00:00Z`), { day: 'numeric', month: 'long' });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs items={[{ label: t('back'), href: href('S-03', { workId }) }]} />
        <h1 className={s.title}>{w.title}</h1>
        <p className={s.lede}>{t('range', { from: day(w.from), to: day(w.to) })}</p>
        <form method="get" className={s.actions}>
          <Field name="from" type="date" label={t('from')} defaultValue={w.from} />
          <Field name="to" type="date" label={t('to')} defaultValue={w.to} />
          <TextLink submit>{t('apply')}</TextLink>
        </form>

        <section className={s.section}>
          <h2 className={s.heading}>{t('summary')}</h2>
          <p className={s.text}>
            {t('summaryLine', {
              readers: w.verifiedReaders,
              followers: w.followers,
              votes: w.votes,
            })}
          </p>
          <p className={s.text}>
            {t('rates', {
              completion: pct(w.completionRate),
              continuation: pct(w.continuationRate),
            })}
          </p>
          <p className={s.text}>
            {t('answers', {
              theme: avg(w.theme),
              thought: avg(w.thought),
              recommend: avg(w.recommend),
            })}
          </p>
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('partsTitle')}</h2>
          {w.parts.length ? (
            <table className={s.table}>
              <thead>
                <tr>
                  <th scope="col">{t('col_part')}</th>
                  <th scope="col">{t('col_readers')}</th>
                  <th scope="col">{t('col_completion')}</th>
                  <th scope="col">{t('col_continuation')}</th>
                  <th scope="col">{t('col_votes')}</th>
                  <th scope="col">{t('col_theme')}</th>
                  <th scope="col">{t('col_thought')}</th>
                  <th scope="col">{t('col_recommend')}</th>
                </tr>
              </thead>
              <tbody>
                {w.parts.map((p) => (
                  <tr key={p.partNo}>
                    <td>{p.title ? `${p.partNo}. ${p.title}` : t('partNo', { n: p.partNo })}</td>
                    <td>{f.number(p.verifiedReaders)}</td>
                    <td>{pct(p.completionRate)}</td>
                    <td>{pct(p.continuationRate)}</td>
                    <td>{f.number(p.votes)}</td>
                    <td>
                      {p.votes && p.theme === null
                        ? t('belowMinShort')
                        : p.theme === null
                          ? t('none')
                          : f.number(p.theme, { maximumFractionDigits: 1 })}
                    </td>
                    <td>
                      {p.votes && p.thought === null
                        ? t('belowMinShort')
                        : p.thought === null
                          ? t('none')
                          : f.number(p.thought, { maximumFractionDigits: 1 })}
                    </td>
                    <td>
                      {p.votes && p.recommend === null
                        ? t('belowMinShort')
                        : p.recommend === null
                          ? t('none')
                          : f.number(p.recommend, { maximumFractionDigits: 1 })}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <p className={s.text}>{t('noParts')}</p>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('scoreTitle')}</h2>
          {w.scores.length ? (
            <table className={s.table}>
              <thead>
                <tr>
                  <th scope="col">{t('col_date')}</th>
                  <th scope="col">{t('score_read')}</th>
                  <th scope="col">{t('score_vote')}</th>
                  <th scope="col">{t('score_continuation')}</th>
                  <th scope="col">{t('score_consistency')}</th>
                  <th scope="col">{t('score_total')}</th>
                </tr>
              </thead>
              <tbody>
                {w.scores.map((r) => (
                  <tr key={r.date}>
                    <td>{day(r.date)}</td>
                    <td>{f.number(r.read, { maximumFractionDigits: 2 })}</td>
                    <td>{f.number(r.vote, { maximumFractionDigits: 2 })}</td>
                    <td>{f.number(r.continuation, { maximumFractionDigits: 2 })}</td>
                    <td>{f.number(r.consistency, { maximumFractionDigits: 2 })}</td>
                    <td>{f.number(r.total, { maximumFractionDigits: 2 })}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <p className={s.text}>{t('noScores')}</p>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('listsTitle')}</h2>
          {w.lists.length ? (
            <ul className={s.list}>
              {w.lists.map((l) => (
                <li key={`${l.date}-${l.kind}`} className={s.item}>
                  <span className={s.itemMain}>
                    {t('listLine', { date: day(l.date), kind: t(`list_${l.kind}`), rank: l.rank })}
                  </span>
                </li>
              ))}
            </ul>
          ) : (
            <p className={s.text}>{t('noLists')}</p>
          )}
        </section>

        {w.invalidVotes.count > 0 && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('invalidTitle')}</h2>
            <p className={s.text}>{t('invalid', { n: w.invalidVotes.count })}</p>
            {w.invalidVotes.sanctionId && (
              <TextLink href={href('S-11', { decisionId: w.invalidVotes.sanctionId })}>
                {t('invalidAppeal')}
              </TextLink>
            )}
          </section>
        )}
      </main>
    </>
  );
}
