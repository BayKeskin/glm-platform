import { criteria, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Fragment } from 'react';
import j from '@/components/judging/judging.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { api, orNotFound } from '@/lib/api';
import { categoryLabel } from '@/lib/judging';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ workId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.result');
  return { title: t('metaTitle') };
}

const fmt = (n: number | null) => (n == null ? '—' : n.toLocaleString('tr'));

/**
 * S-13 Sonuç ve puan dökümü. Okur puanı, hakem ölçütleri (ağırlıklarıyla), düzenlilik katkısı ve birleşik puan;
 * hakemlerin paylaşmayı seçtiği gerekçeler hakem adı olmadan. Çocuk kategorisinde sıra yalnızca ilk 3 için.
 * İtiraz süresi içinde S-11'e bağlantı.
 */
export default async function ResultPage({ params }: Props) {
  const { workId } = await params;
  const viewer = await requireViewer();
  const [t, tr, f, r] = await Promise.all([
    getTranslations('studio.result'),
    getTranslations(),
    getFormatter(),
    orNotFound(api.resultBreakdown(workId)),
  ]);
  const day = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const pct = (n: number) => `%${Math.round(n * 100)}`;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('toWork'), href: href('S-03', { workId }) }]} />
        <p className={s.small}>
          {categoryLabel(tr, r, true)}
          {r.seasonYear && ` · ${t('season', { year: r.seasonYear })}`}
        </p>
        <h1 className={s.title}>{r.title}</h1>
        {!r.published ? (
          <p className={s.lede}>{t('pending')}</p>
        ) : (
          <>
            <p className={s.lede}>
              {r.awards.length > 0
                ? t('awards', { list: r.awards.map((a) => t(`award_${a}`)).join(', ') })
                : !r.eligible && r.reason
                  ? t(`reason_${r.reason}`)
                  : r.rank && r.total
                    ? t('rank', { rank: r.rank, total: r.total })
                    : t('noRank')}
            </p>
            <section className={s.section}>
              <h2 className={s.heading}>{t('numbersTitle')}</h2>
              <dl className={j.numbers}>
                <dt>{t('reader', { w: pct(r.weights.reader) })}</dt>
                <dd>{t('readerLine', { score: fmt(r.readerScore), votes: r.voteCount })}</dd>
                <dt>{t('judge', { w: pct(r.weights.judge) })}</dt>
                <dd>{fmt(r.judgeScore)}</dd>
                <dt>{t('bonus', { pct: r.bonusPct })}</dt>
                <dd>{fmt(r.bonus)}</dd>
                <dt>{t('combined')}</dt>
                <dd>{fmt(r.combined)}</dd>
              </dl>
            </section>
            {r.criteria && (
              <section className={s.section}>
                <h2 className={s.heading}>{t('criteriaTitle')}</h2>
                <dl className={j.numbers}>
                  {criteria.map((c) => (
                    <Fragment key={c}>
                      <dt>{t('criterion', { name: t(`c_${c}`), w: pct(r.criteriaWeights[c]) })}</dt>
                      <dd>{fmt(r.criteria?.[c] ?? null)}</dd>
                    </Fragment>
                  ))}
                </dl>
                <p className={s.small}>{t('criteriaNote')}</p>
              </section>
            )}
            {r.rationales.length > 0 && (
              <section className={s.section}>
                <h2 className={s.heading}>{t('rationalesTitle')}</h2>
                {r.rationales.map((x) => (
                  <div key={x.label}>
                    <p className={s.small}>{x.label}</p>
                    <p className={s.text}>{x.text}</p>
                  </div>
                ))}
              </section>
            )}
            <section className={s.section}>
              <h2 className={s.heading}>{t('appealTitle')}</h2>
              {r.appeal.filed ? (
                <p className={s.text}>
                  <StatusLabel kind="yellow">{t('appealFiled')}</StatusLabel>{' '}
                  <TextLink href={href('S-11', { decisionId: workId })}>{t('appealOpen')}</TextLink>
                </p>
              ) : r.appeal.open && r.appeal.deadlineAt ? (
                <p className={s.text}>
                  {t('appealUntil', { at: day(r.appeal.deadlineAt) })}{' '}
                  <TextLink href={href('S-11', { decisionId: workId })}>{t('appealLink')}</TextLink>
                </p>
              ) : (
                <p className={s.text}>{t('appealClosed')}</p>
              )}
            </section>
            <p className={s.actions}>
              <TextLink href={`${href('S-13', { workId })}/indir`}>{t('download')}</TextLink>
            </p>
          </>
        )}
      </main>
    </>
  );
}
