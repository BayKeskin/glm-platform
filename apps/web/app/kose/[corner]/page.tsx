import { Corner, CornerQuery, cornerGenre, href, type WorkCard } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api, orNotFound } from '@/lib/api';

type Props = {
  params: Promise<{ corner: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

async function load({ params, searchParams }: Props) {
  const corner = Corner.safeParse((await params).corner);
  if (!corner.success) notFound();
  const sp = await searchParams;
  const parsed = CornerQuery.safeParse({ level: sp.level, section: sp.section, sort: sp.sort });
  const q = parsed.success ? parsed.data : CornerQuery.parse({});
  return { corner: corner.data, q, page: await orNotFound(api.corner(corner.data, q)) };
}

export async function generateMetadata(p: Props): Promise<Metadata> {
  const { corner, page } = await load(p);
  const t = await getTranslations();
  return {
    title: t('cornerPage.metaTitle', {
      corner: t(`corner.${corner}`),
      level: page.category.levelName,
    }),
  };
}

/** O-03 Kategori sayfası. Köşe yolda; düzey, bölüm ve sıralama adres parametrelerindedir. */
export default async function CornerPage(p: Props) {
  const { corner, q, page } = await load(p);
  const [viewer, t, f] = await Promise.all([api.me(), getTranslations(), getFormatter()]);
  const c = page.category;
  const url = (over: Record<string, string>) => {
    const sp = new URLSearchParams({
      level: q.level,
      section: q.section,
      sort: page.sort,
      ...over,
    });
    return `${href('O-03', { corner })}?${sp}`;
  };
  const noun = t(`genreNoun.${cornerGenre[corner]}`);
  const date = (d: string) =>
    f.dateTime(new Date(`${d}T12:00:00Z`), { day: 'numeric', month: 'long' });

  return (
    <>
      <SiteHeader viewer={viewer} selection={{ corner, level: q.level, section: q.section }} />
      <main className={s.page}>
        <Kicker>{[t('cornerPage.kicker'), t(`corner.${corner}`), c.levelName].join(' · ')}</Kicker>
        <h1 className={s.title}>
          {t(`corner.${corner}`)} · {c.levelName}
        </h1>
        <p className={s.lede}>
          {c.readerMaxAge
            ? t('cornerPage.ageNote', { min: c.readerMinAge, max: c.readerMaxAge - 1, noun })
            : t('cornerPage.ageNoteOpen', { min: c.readerMinAge, noun })}
        </p>
        {c.readTogether && <p className={s.note}>{t('cornerPage.readTogether')}</p>}

        <nav className={s.options} aria-label={t('cornerPage.kicker')}>
          {(['everyone', 'authors'] as const).map((sec) => (
            <Link
              key={sec}
              href={url({ section: sec })}
              className={sec === q.section ? s.optionOn : s.option}
              aria-current={sec === q.section ? 'page' : undefined}
            >
              {t(`section.${sec}`)}
            </Link>
          ))}
        </nav>
        {!c.childLayout && (
          <nav className={s.options} aria-label={t('cornerPage.sort')}>
            <span className={s.optionLabel}>{t('cornerPage.sort')}</span>
            {(['newest', 'today', 'completed'] as const).map((k) => (
              <Link
                key={k}
                href={url({ sort: k })}
                className={k === page.sort ? s.optionOn : s.option}
                aria-current={k === page.sort ? 'page' : undefined}
              >
                {t(`cornerPage.sort_${k}`)}
              </Link>
            ))}
          </nav>
        )}

        {page.empty ? (
          <section className={s.section}>
            <p className={s.body}>{t('home.empty', { noun })}</p>
            {page.empty.writingEndsAt && (
              <p className={s.note}>
                {t('home.emptyPeriod', { date: date(page.empty.writingEndsAt) })}
              </p>
            )}
          </section>
        ) : (
          <section>
            {c.childLayout && <p className={s.note}>{t('cornerPage.childNote')}</p>}
            {page.works.map((w) => (
              <Card key={w.workId} w={w} childLayout={c.childLayout} date={date} t={t} />
            ))}
          </section>
        )}
      </main>
    </>
  );
}

function Card({
  w,
  childLayout,
  date,
  t,
}: {
  w: WorkCard;
  childLayout: boolean;
  date: (d: string) => string;
  t: Awaited<ReturnType<typeof getTranslations>>;
}) {
  const meta = [
    w.penName,
    ...(childLayout ? [] : [t('cornerPage.parts', { count: w.partCount })]),
    t(`status.${w.status}`),
    ...(childLayout ? [] : [t('cornerPage.lastPart', { date: date(w.lastPartDate) })]),
    ...(w.inTop10 && !childLayout ? [t('cornerPage.top10Badge')] : []),
  ];
  return (
    <article className={s.card}>
      <Link href={href('O-05', { workId: w.workId })} className={s.cardTitle}>
        {w.title}
      </Link>
      {w.synopsis && <p className={s.body}>{w.synopsis}</p>}
      <div className={s.small}>{meta.join(' · ')}</div>
    </article>
  );
}
