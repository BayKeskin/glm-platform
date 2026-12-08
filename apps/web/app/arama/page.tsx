import { corners, href, SearchQuery } from '@qlm/contracts';
import { Kicker, PrimaryButton, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { getTranslations } from 'next-intl/server';
import f from '@/components/forms/forms.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('search');
  return { title: t('metaTitle') };
}

const LEVELS = ['primary', 'middle', 'high', 'adult'] as const;
const SECTIONS = ['authors', 'everyone', 'little_pens'] as const;
const STATUSES = ['ongoing', 'completed', 'incomplete'] as const;

/** O-10 Arama. Süzgeçler adres satırındadır; yayımlanmamış içerik hiçbir zaman aranmaz. */
export default async function Search({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, tAll, viewer] = await Promise.all([
    getTranslations('search'),
    getTranslations(),
    api.me(),
  ]);
  const text = (sp.q ?? '').trim();
  const parsed = SearchQuery.safeParse({
    q: text,
    corner: sp.tur || undefined,
    level: sp.duzey || undefined,
    language: sp.dil || undefined,
    section: sp.bolum || undefined,
    status: sp.durum || undefined,
    season: sp.sezon || undefined,
  });
  const result = parsed.success ? await api.search(parsed.data) : null;
  // Çocuk hesabında yetişkin düzeyi seçenek olarak da gösterilmez.
  const levels = LEVELS.filter((l) => !(viewer?.isMinor && l === 'adult'));

  const select = (name: string, label: string, options: { value: string; label: string }[]) => (
    <div className={f.field}>
      <label htmlFor={`f-${name}`} className={f.label}>
        {label}
      </label>
      <select id={`f-${name}`} name={name} defaultValue={sp[name] ?? ''} className={f.input}>
        <option value="">{t('any')}</option>
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </div>
  );

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <search>
          <form action={href('O-10')} method="get" className={f.form}>
            <div className={f.field}>
              <label htmlFor="q" className={f.label}>
                {t('query')}
              </label>
              <input
                id="q"
                name="q"
                type="search"
                defaultValue={text}
                minLength={2}
                maxLength={100}
                className={f.input}
                aria-describedby="q-yardim"
              />
              <p id="q-yardim" className={f.help}>
                {text.length === 1 || (sp.q !== undefined && text.length === 0)
                  ? t('tooShort')
                  : t('hint')}
              </p>
            </div>
            <div className={s.options}>
              {select(
                'tur',
                t('corner'),
                corners.map((c) => ({ value: c, label: tAll(`corner.${c}`) })),
              )}
              {select(
                'duzey',
                t('level'),
                levels.map((l) => ({ value: l, label: tAll(`level.${l}`) })),
              )}
              {select('dil', t('language'), [{ value: 'tr', label: tAll('language.tr') }])}
              {select(
                'bolum',
                t('section'),
                SECTIONS.map((x) => ({ value: x, label: tAll(`section.${x}`) })),
              )}
              {select(
                'durum',
                t('status'),
                STATUSES.map((x) => ({ value: x, label: tAll(`status.${x}`) })),
              )}
              {select(
                'sezon',
                t('season'),
                (result?.seasons ?? []).map((x) => ({ value: String(x.year), label: x.name })),
              )}
            </div>
            <div>
              <PrimaryButton type="submit">{t('submit')}</PrimaryButton>
            </div>
          </form>
        </search>

        {result && (
          <>
            {result.works.length > 0 && (
              <section className={s.section}>
                <h2 className={s.sectionTitle}>{t('works')}</h2>
                <ul className={s.plain}>
                  {result.works.map((w) => (
                    <li key={w.workId} className={s.card}>
                      <Link href={href('O-05', { workId: w.workId })} className={s.cardTitle}>
                        {w.title}
                      </Link>
                      <div className={s.small}>
                        {[tAll(`corner.${w.corner}`), w.levelName, tAll(`status.${w.status}`)].join(
                          ' · ',
                        )}{' '}
                        · <Link href={href('O-12', { penName: w.penName })}>{w.penName}</Link>
                      </div>
                      {w.synopsis && <p className={s.body}>{w.synopsis}</p>}
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {result.authors.length > 0 && (
              <section className={s.section}>
                <h2 className={s.sectionTitle}>{t('authors')}</h2>
                <ul className={s.plain}>
                  {result.authors.map((a) => (
                    <li key={a.penName} className={s.row}>
                      <Link href={href('O-12', { penName: a.penName })} className={s.rowLink}>
                        <span className={s.rowTitle}>{a.penName}</span>
                        <span className={s.small}>{t('authorWorks', { count: a.works })}</span>
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {result.resources.length > 0 && (
              <section className={s.section}>
                <h2 className={s.sectionTitle}>{t('resources')}</h2>
                <ul className={s.plain}>
                  {result.resources.map((r) => (
                    <li key={r.id} className={s.card}>
                      <Link href={href('O-02')} className={s.cardTitle}>
                        {r.title}
                      </Link>
                      <p className={s.body}>{r.excerpt}</p>
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {result.works.length === 0 &&
              result.authors.length === 0 &&
              result.resources.length === 0 && (
                <section className={s.section}>
                  <p className={s.body}>{t('none', { q: text })}</p>
                  {result.suggestions.length > 0 && (
                    <>
                      <p className={s.small}>{t('suggest')}</p>
                      <ul className={s.plain}>
                        {result.suggestions.map((w) => (
                          <li key={w.workId} className={s.row}>
                            <Link href={href('O-05', { workId: w.workId })} className={s.rowLink}>
                              <span className={s.rowTitle}>{w.title}</span>
                              <span className={s.small}>{w.penName}</span>
                            </Link>
                          </li>
                        ))}
                      </ul>
                    </>
                  )}
                </section>
              )}
          </>
        )}
        <p className={s.small}>
          <TextLink href={href('O-01')}>{t('home')}</TextLink>
        </p>
      </main>
    </>
  );
}
