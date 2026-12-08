import { href } from '@qlm/contracts';
import { PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Field, Select } from '@/components/forms/Field';
import s from '@/components/review/review.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('review.metrics');
  return { title: t('metaTitle') };
}

/** Y-12 Kuyruk göstergeleri (koordinatör ve Üstad). Eşik aşımları sözcükle vurgulanır. */
export default async function MetricsPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('coordinator', 'ustad');
  const q = {
    from: sp.from || undefined,
    to: sp.to || undefined,
    language: sp.language || undefined,
    level: sp.level || undefined,
  };
  const [t, tr, f, m] = await Promise.all([
    getTranslations('review.metrics'),
    getTranslations('review'),
    getFormatter(),
    api.metrics(q),
  ]);
  const mins = (v: number | null) => (v === null ? t('na') : t('minutes', { m: Math.round(v) }));
  const qs = new URLSearchParams(
    Object.entries(q).filter(([, v]) => v) as [string, string][],
  ).toString();
  const exportHref = `${href('Y-12')}/disa-aktar${qs ? `?${qs}` : ''}`;
  const flag = (warn: boolean) => (
    <StatusLabel kind={warn ? 'yellow' : 'green'}>{warn ? t('warn') : t('ok')}</StatusLabel>
  );
  const none = m.perDay.length === 0 && m.perEditor.length === 0 && m.waiting === 0;

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: t('toQueue'), href: href('Y-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>

        <form method="get" className={s.filters}>
          <Field name="from" label={t('from')} defaultValue={m.from} type="text" />
          <Field name="to" label={t('to')} defaultValue={m.to} type="text" />
          <Select
            name="language"
            label={t('language')}
            defaultValue={q.language ?? ''}
            options={[
              { value: '', label: t('all') },
              { value: 'tr', label: tr('language.tr') },
            ]}
          />
          <Select
            name="level"
            label={t('level')}
            defaultValue={q.level ?? ''}
            options={[
              { value: '', label: t('all') },
              ...(['primary', 'middle', 'high', 'adult'] as const).map((l) => ({
                value: l,
                label: tr(`level.${l}`),
              })),
            ]}
          />
          <TextLink submit>{t('apply')}</TextLink>
        </form>

        <section className={st.section}>
          <p className={st.text}>
            {t('waiting', { n: m.waiting })} {flag(m.thresholds.waitingWarn)}
          </p>
          <p className={st.text}>
            {t('wait', { avg: mins(m.avgWaitMinutes), max: mins(m.maxWaitMinutes) })}
          </p>
          <p className={st.text}>
            {m.targetRate === null ? t('na') : t('target', { pct: Math.round(m.targetRate * 100) })}{' '}
            {flag(m.thresholds.targetWarn)}
          </p>
          <p className={st.text}>
            {t('overDue', { n: m.overDue })} {flag(m.thresholds.overDueWarn)}
          </p>
          <p className={st.text}>{t('nearDue', { n: m.nearDue })}</p>
          {m.flagAgreement !== null && (
            <p className={st.text}>{t('agreement', { pct: Math.round(m.flagAgreement * 100) })}</p>
          )}
          <p className={st.text}>{t('comments', { n: m.commentQueue })}</p>
          <p className={st.small}>{t('second')}</p>
        </section>

        {none && <p className={st.small}>{t('empty')}</p>}

        <section className={st.section}>
          <h2 className={st.heading}>{t('decisionsTitle')}</h2>
          <ul className={s.plain}>
            {(Object.keys(m.decisions) as (keyof typeof m.decisions)[]).map((k) => (
              <li key={k} className={st.text}>
                {tr(`outcome.${k}`)}: {f.number(m.decisions[k])}
              </li>
            ))}
          </ul>
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('perDayTitle')}</h2>
          <table className={st.table}>
            <thead>
              <tr>
                <th scope="col">{t('day')}</th>
                <th scope="col">{t('count')}</th>
              </tr>
            </thead>
            <tbody>
              {m.perDay.map((d) => (
                <tr key={d.day}>
                  <td>{d.day}</td>
                  <td>{f.number(d.count)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('editorsTitle')}</h2>
          <table className={st.table}>
            <thead>
              <tr>
                <th scope="col">{t('editor')}</th>
                <th scope="col">{t('decisions')}</th>
                <th scope="col">{t('avgRead')}</th>
              </tr>
            </thead>
            <tbody>
              {m.perEditor.map((e) => (
                <tr key={e.editor}>
                  <td>{e.editor}</td>
                  <td>{f.number(e.decisions)}</td>
                  <td>{mins(e.avgReadMinutes)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <div>
          <PrimaryButton href={exportHref}>{t('export')}</PrimaryButton>
        </div>
      </main>
    </>
  );
}
