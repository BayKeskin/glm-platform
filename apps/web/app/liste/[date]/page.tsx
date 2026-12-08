import { href, IsoDate, ListQuery } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api, orNotFound } from '@/lib/api';

type Props = {
  params: Promise<{ date: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

async function load({ params, searchParams }: Props) {
  const date = IsoDate.safeParse((await params).date);
  if (!date.success) notFound();
  const sp = await searchParams;
  const parsed = ListQuery.safeParse({
    corner: sp.corner,
    level: sp.level,
    section: sp.section,
    kind: sp.kind,
  });
  const q = parsed.success ? parsed.data : ListQuery.parse({});
  return { date: date.data, q, page: await orNotFound(api.list(date.data, q)) };
}

export async function generateMetadata(p: Props): Promise<Metadata> {
  const { q } = await load(p);
  const t = await getTranslations();
  return {
    title: t('listPage.metaTitle', {
      title: t(`listPage.kind_${q.kind}`),
      corner: t(`corner.${q.corner}`),
    }),
  };
}

/** O-04 Liste sayfası. Köşe, düzey, bölüm ve liste türü adres parametrelerindedir. */
export default async function ListPage(p: Props) {
  const { date, q, page } = await load(p);
  const [viewer, t, f] = await Promise.all([api.me(), getTranslations(), getFormatter()]);
  const c = page.category;
  const day = (d: string, long = false) =>
    f.dateTime(new Date(`${d}T12:00:00Z`), {
      day: 'numeric',
      month: 'long',
      ...(long ? { year: 'numeric' } : {}),
    });
  const url = (d: string) => {
    const sp = new URLSearchParams({
      corner: q.corner,
      level: q.level,
      section: q.section,
      kind: q.kind,
    });
    return `${href('O-04', { date: d })}?${sp}`;
  };
  const title =
    q.kind === 'top10' && c.childLayout ? t('listPage.kind_top3') : t(`listPage.kind_${q.kind}`);
  const f35 = page.formula;

  return (
    <>
      <SiteHeader
        viewer={viewer}
        selection={{ corner: q.corner, level: q.level, section: q.section }}
      />
      <main className={s.page}>
        <Kicker>
          {t('listPage.kicker', { corner: t(`corner.${q.corner}`), level: c.levelName })}
        </Kicker>
        <h1 className={s.title}>{title}</h1>

        <div className={s.dateNav}>
          {page.previousDate ? (
            <Link href={url(page.previousDate)} className={s.option}>
              {t('listPage.previous', { date: day(page.previousDate) })}
            </Link>
          ) : (
            <span />
          )}
          <span className={s.rowTitle}>
            {t('listPage.issue', { date: day(page.date ?? date, true) })}
          </span>
          {page.nextDate ? (
            <Link href={url(page.nextDate)} className={s.option}>
              {t('listPage.next', { date: day(page.nextDate) })}
            </Link>
          ) : (
            <span />
          )}
        </div>

        {page.date && page.date !== date && (
          <p className={s.note}>
            {t('listPage.fallback', { requested: day(date), date: day(page.date) })}
          </p>
        )}
        {page.entries.length === 0 ? (
          <p className={s.body}>{t('listPage.none')}</p>
        ) : (
          <ol className={s.plain}>
            {page.entries.map((e) => (
              <li key={e.workId} className={s.row}>
                <Link href={href('O-05', { workId: e.workId })} className={s.rowLink}>
                  {!c.childLayout && <span className={s.rank}>{e.rank}</span>}
                  <span className={s.rowTitle}>{e.title}</span>
                  <span className={s.small}>
                    {t('home.partShort', { pen: e.penName, part: e.partNo })}
                  </span>
                </Link>
              </li>
            ))}
          </ol>
        )}

        {q.kind === 'top10' && f35 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('listPage.howTitle')}</h2>
            <p className={s.body}>
              {t('listPage.howBody', {
                reads: f35.verifiedReads,
                votes: f35.votes,
                continuation: f35.continuation,
                consistency: f35.consistency,
                days: f35.lookbackDays,
              })}
            </p>
          </section>
        )}
      </main>
    </>
  );
}
