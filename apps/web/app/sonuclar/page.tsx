import { href, type PublicResults } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import j from '@/components/judging/judging.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';
import { categoryLabel } from '@/lib/judging';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
type Cat = PublicResults['categories'][number];

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('results');
  return { title: t('metaTitle') };
}

const order = { first: 1, second: 2, third: 3, readers_choice: 4 } as const;

/**
 * O-15 Sonuçlar ve ödüller. Sezon ve kategori seçimi bağlantılarla; ilan edilmemiş kategori "değerlendirme
 * sürüyor" der. Çocuk kategorisinde yalnızca ilk 3 ve veli izinli ad (yoksa rumuz). Hesaplama yöntemi ve
 * itiraz süresi sayfada yazar. Oturum açmış yazar kendi puan dökümüne (S-13) gider.
 */
export default async function ResultsPage({ searchParams }: Props) {
  const sp = await searchParams;
  const [viewer, d, t, tr, f] = await Promise.all([
    api.me(),
    api.results({ sezon: sp.sezon, kategori: sp.kategori }),
    getTranslations('results'),
    getTranslations(),
    getFormatter(),
  ]);
  const mine =
    viewer && d.season
      ? (await api.myResults()).items.filter((i) => i.seasonYear === d.season?.year)
      : [];
  const day = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const shown = d.selected ? d.categories.filter((c) => c.categoryId === d.selected) : d.categories;
  const link = (q: { sezon?: number; kategori?: string }) => {
    const p = new URLSearchParams();
    if (q.sezon) p.set('sezon', String(q.sezon));
    if (q.kategori) p.set('kategori', q.kategori);
    const qs = p.toString();
    return `${href('O-15')}${qs ? `?${qs}` : ''}`;
  };

  const awards = (c: Cat) => {
    if (c.state === 'pending') return <p className={s.body}>{t('pending')}</p>;
    if (c.state === 'held') return <p className={s.body}>{t('held')}</p>;
    const list = [...c.awards].sort((a, b) => order[a.kind] - order[b.kind]);
    return (
      <>
        {c.noAward && <p className={s.body}>{t('noAward')}</p>}
        {list.length > 0 && (
          <ol className={j.places}>
            {list.map((a) => (
              <li key={`${a.kind}-${a.workId}`} className={j.place}>
                <span className={j.placeNo}>{t(`short_${a.kind}`)}</span>
                <span>
                  <span className={s.small}>{t(`kind_${a.kind}`)}</span>
                  <br />
                  <TextLink href={href('O-05', { workId: a.workId })}>
                    <span className={j.placeTitle}>{a.title}</span>
                  </TextLink>
                  <br />
                  <span className={s.small}>
                    {a.name}
                    {a.promoted && ` · ${t('promoted')}`}
                  </span>
                </span>
              </li>
            ))}
          </ol>
        )}
        {c.updateNote && <p className={s.note}>{t('updated', { note: c.updateNote })}</p>}
        <p className={s.small}>
          {c.announcedAt && t('announced', { at: day(c.announcedAt) })}
          {c.appealUntil && ` ${t('appealUntil', { at: day(c.appealUntil) })}`}
          {c.childLevel && ` ${t('childNote')}`}
        </p>
      </>
    );
  };

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        {d.season && <Kicker>{t('kicker', { year: d.season.year })}</Kicker>}
        <h1 className={s.cover}>{t('title')}</h1>
        {d.season?.theme && <p className={s.lede}>{t('theme', { theme: d.season.theme })}</p>}
        {d.seasons.length > 1 && (
          <nav className={s.actions} aria-label={t('seasons')}>
            {d.seasons.map((x) =>
              x.year === d.season?.year ? (
                <strong key={x.year}>{x.year}</strong>
              ) : (
                <TextLink key={x.year} href={link({ sezon: x.year })}>
                  {String(x.year)}
                </TextLink>
              ),
            )}
          </nav>
        )}
        {!d.season && <p className={s.body}>{t('none')}</p>}
        {d.categories.length > 1 && (
          <nav className={s.actions} aria-label={t('categories')}>
            {d.selected ? (
              <TextLink href={link({ sezon: d.season?.year })}>{t('allCategories')}</TextLink>
            ) : (
              <strong>{t('allCategories')}</strong>
            )}
            {d.categories.map((c) =>
              c.categoryId === d.selected ? (
                <strong key={c.categoryId}>{categoryLabel(tr, c)}</strong>
              ) : (
                <TextLink
                  key={c.categoryId}
                  href={link({ sezon: d.season?.year, kategori: c.categoryId })}
                >
                  {categoryLabel(tr, c)}
                </TextLink>
              ),
            )}
          </nav>
        )}
        {shown.map((c) => (
          <section key={c.categoryId} className={s.section}>
            <h2 className={s.sectionTitle}>
              {categoryLabel(tr, c, true)}{' '}
              {c.state !== 'announced' && (
                <StatusLabel kind="secondary">{t(`state_${c.state}`)}</StatusLabel>
              )}
            </h2>
            {awards(c)}
          </section>
        ))}
        {d.season && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('methodTitle')}</h2>
            <p className={s.body}>
              {t('method', {
                judge: Math.round((shown[0]?.weights.judge ?? 0.6) * 100),
                reader: Math.round((shown[0]?.weights.reader ?? 0.4) * 100),
                bonus: d.season.bonusPct,
              })}
            </p>
            <p className={s.small}>{t('appealDays', { n: d.season.appealDays })}</p>
          </section>
        )}
        {mine.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('mineTitle')}</h2>
            <ul className={s.plain}>
              {mine.map((m) => (
                <li key={m.workId} className={s.row}>
                  <TextLink href={href('S-13', { workId: m.workId })}>
                    {t('mine', { title: m.title })}
                  </TextLink>
                </li>
              ))}
            </ul>
          </section>
        )}
      </main>
    </>
  );
}
