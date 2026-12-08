import { corners, href, type ThemeResource } from '@qlm/contracts';
import { Kicker, PrimaryButton, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('theme');
  return { title: t('metaTitle') };
}

/** O-02 Tema sayfası. */
export default async function ThemePage() {
  const [viewer, theme, t, f] = await Promise.all([
    api.me(),
    api.theme(),
    getTranslations('theme'),
    getFormatter(),
  ]);
  const tc = await getTranslations();
  const day = (d: string | null) =>
    d ? f.dateTime(new Date(`${d}T12:00:00Z`), { day: 'numeric', month: 'long' }) : '';
  const c = theme.calendar;
  const of = (...k: ThemeResource['kind'][]) => theme.resources.filter((r) => k.includes(r.kind));
  const scripture = of('verse', 'hadith');
  const questions = of('sample_question');
  const guides = of('writing_guide', 'sample_text', 'common_mistakes');
  const openCorners = corners.filter((k) => theme.openCategories.some((o) => o.corner === k));

  return (
    <>
      <SiteHeader viewer={viewer} themeTitle={theme.title} />
      <main className={s.page}>
        <Kicker>{t('kicker', { year: theme.seasonYear })}</Kicker>
        <h1 className={s.cover}>{theme.title}</h1>
        {theme.isFallbackLanguage && <p className={s.note}>{t('fallback')}</p>}
        <p className={s.lede}>{theme.body}</p>
        <div className={s.actions}>
          <PrimaryButton href={href('S-02')}>{t('start')}</PrimaryButton>
          <TextLink href={href('O-03', { corner: 'tefrika' })}>{t('readWorks')}</TextLink>
        </div>

        {scripture.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('scripture')}</h2>
            {scripture.map((r) => (
              <blockquote key={r.id} className={s.quote}>
                <p className={s.body}>{r.body}</p>
                <footer className={s.quoteRef}>{r.title}</footer>
              </blockquote>
            ))}
          </section>
        )}
        {questions.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('questions')}</h2>
            <ul className={s.plain}>
              {questions.map((r) => (
                <li key={r.id} className={s.row}>
                  {r.body}
                </li>
              ))}
            </ul>
          </section>
        )}
        {guides.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('guides')}</h2>
            {guides.map((r) => (
              <div key={r.id} className={s.card}>
                <span className={s.rowTitle}>
                  {r.kind === 'writing_guide' ? r.title : t(`kind_${r.kind}`)}
                </span>
                <span className={s.small}>{r.body}</span>
              </div>
            ))}
          </section>
        )}
        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('calendar')}</h2>
          <ul className={s.plain}>
            {c.writingStartsAt && c.writingEndsAt && (
              <li className={s.row}>
                {t('writing', { start: day(c.writingStartsAt), end: day(c.writingEndsAt) })}
              </li>
            )}
            {c.completionEndsAt && (
              <li className={s.row}>{t('completion', { end: day(c.completionEndsAt) })}</li>
            )}
            {c.readingEndsAt && (
              <li className={s.row}>{t('reading', { end: day(c.readingEndsAt) })}</li>
            )}
            {c.resultsAt && <li className={s.row}>{t('results', { date: day(c.resultsAt) })}</li>}
          </ul>
        </section>
        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('categories')}</h2>
          <div className={s.options}>
            {openCorners.map((k) => (
              <TextLink key={k} href={href('O-03', { corner: k })}>
                {tc(`corner.${k}`)}
              </TextLink>
            ))}
          </div>
          <p className={s.small}>{t('prizes')}</p>
        </section>
      </main>
    </>
  );
}
