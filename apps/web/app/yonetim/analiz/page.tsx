import { AnalyticsBy, href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import fs from '@/components/forms/forms.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.analytics');
  return { title: t('title') };
}

/**
 * K-16 Analiz paneli (F10). Yalnızca toplu sayılar; küçük gruplar gizlenir. Dışa aktarma ve Doğru Soru
 * aktarımı denetim kaydına yazılır.
 */
export default async function AnalyticsScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator');
  const q = { sezon: sp.sezon, from: sp.from, to: sp.to, by: sp.by };
  const [t, ta, d] = await Promise.all([
    getTranslations('faz2.analytics'),
    getTranslations('admin'),
    api.adminAnalytics(q),
  ]);
  const n = (v: number | null) => (v === null ? t('hidden') : String(v));
  const pct = (v: number | null) => (v === null ? t('hidden') : `%${v}`);
  const qs = new URLSearchParams(
    Object.entries({ from: d.from, to: d.to, by: d.by, sezon: sp.sezon }).filter(
      (e): e is [string, string] => !!e[1],
    ),
  ).toString();
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <form method="get" className={fs.row}>
          <label className={fs.label}>
            {t('from')} <input type="date" name="from" defaultValue={d.from} className={fs.input} />
          </label>
          <label className={fs.label}>
            {t('to')} <input type="date" name="to" defaultValue={d.to} className={fs.input} />
          </label>
          <label className={fs.label}>
            {t('by')}{' '}
            <select name="by" defaultValue={d.by} className={fs.input}>
              {AnalyticsBy.options.map((b) => (
                <option key={b} value={b}>
                  {t(`by_${b}`)}
                </option>
              ))}
            </select>
          </label>
          <TextLink submit>{t('apply')}</TextLink>
        </form>
        <p className={st.small}>{t('suppression', { min: d.minGroup })}</p>

        <section className={st.section}>
          <h2 className={st.heading}>{t('participation')}</h2>
          <p className={st.text}>
            {t('participationLine', {
              accounts: n(d.participation.accounts),
              writers: n(d.participation.writers),
              readers: n(d.participation.readers),
            })}
          </p>
          {d.followDaysAvg !== null && (
            <p className={st.small}>{t('follow', { days: d.followDaysAvg })}</p>
          )}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('breakdown')}</h2>
          <table className={fs.table}>
            <thead>
              <tr>
                <th scope="col">{t(`by_${d.by}`)}</th>
                <th scope="col">{t('writers')}</th>
                <th scope="col">{t('works')}</th>
                <th scope="col">{t('parts')}</th>
                <th scope="col">{t('completion')}</th>
              </tr>
            </thead>
            <tbody>
              {d.breakdown.map((b) => (
                <tr key={b.key}>
                  <th scope="row">{b.key}</th>
                  <td>{n(b.writers)}</td>
                  <td>{n(b.works)}</td>
                  <td>{n(b.parts)}</td>
                  <td>{pct(b.completionPct)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('review')}</h2>
          <p className={st.text}>
            {t('reviewLine', {
              decisions: n(d.review.decisions),
              hours: d.review.medianHours ?? 0,
              changes: pct(d.review.changesPct),
              reject: pct(d.review.rejectPct),
            })}
          </p>
          <p className={st.small}>
            {t('fraud', { count: n(d.fraudAttempts) })}{' '}
            {d.aiCostPerPartMicros !== null
              ? t('aiCost', { cost: (d.aiCostPerPartMicros / 1_000_000).toFixed(4) })
              : ''}
          </p>
        </section>

        {d.topics.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('topics')}</h2>
            <ul className={s.plain}>
              {d.topics.map((x) => (
                <li key={x.label} className={st.small}>
                  {t('topicLine', { label: x.label, works: x.works })}
                </li>
              ))}
            </ul>
          </section>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('questions')}</h2>
          <p className={st.text}>
            {t('questionsLine', {
              published: n(d.questions.published),
              licensed: d.questions.licensed,
            })}
          </p>
          <p className={s.row}>
            <TextLink href={`/yonetim/analiz/disa-aktar?${qs}`}>{t('export')}</TextLink>
          </p>
          <form method="post" action="/yonetim/analiz/sorular">
            <TextLink submit>{t('exportQuestions')}</TextLink>
          </form>
        </section>
      </main>
    </>
  );
}
