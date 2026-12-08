import { href } from '@qlm/contracts';
import { Kicker, Rule, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.archive');
  return { title: t('title') };
}

/** O-16 Arşiv: geçmiş sezonlar, temaları, ödülleri ve antolojileri. Herkese açık. */
export default async function ArchiveScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, tg, tl, f, viewer, d] = await Promise.all([
    getTranslations('faz2.archive'),
    getTranslations('genreNoun'),
    getTranslations('level'),
    getFormatter(),
    api.me(),
    api.archive({ sezon: sp.sezon, kategori: sp.kategori }),
  ]);
  const sel = d.selected;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {d.seasons.length === 0 ? (
          <p className={s.body}>{t('empty')}</p>
        ) : (
          <p className={s.inline}>
            {d.seasons.map((x) => (
              <TextLink key={x.id} href={`${href('O-16')}?sezon=${x.id}`}>
                {x.name}
              </TextLink>
            ))}
          </p>
        )}
        {sel && (
          <>
            <Rule />
            <h2 className={s.sectionTitle}>{sel.name}</h2>
            {sel.theme && (
              <p className={s.lede}>
                {t('theme', { title: sel.theme.title })}
                {sel.theme.summary ? ` ${sel.theme.summary}` : ''}
              </p>
            )}
            <section className={s.section}>
              <h3 className={s.sectionTitle}>{t('awards')}</h3>
              {sel.awards.length === 0 ? (
                <p className={s.small}>{t('noAwards')}</p>
              ) : (
                sel.categories
                  .filter((c) => sel.awards.some((a) => a.categoryId === c.id))
                  .map((c) => (
                    <div key={c.id}>
                      <p className={s.small}>
                        {tg(c.genre)} · {tl(c.level)}
                      </p>
                      <ul className={s.plain}>
                        {sel.awards
                          .filter((a) => a.categoryId === c.id)
                          .map((a) => (
                            <li key={a.awardId} className={s.row}>
                              {a.readable ? (
                                <TextLink href={href('O-05', { workId: a.workId })}>
                                  {a.workTitle}
                                </TextLink>
                              ) : (
                                <span>{a.workTitle}</span>
                              )}{' '}
                              <span className={s.small}>
                                {t('awardLine', { name: a.name, kind: a.kind })}
                              </span>
                            </li>
                          ))}
                      </ul>
                    </div>
                  ))
              )}
            </section>
            {sel.anthologies.length > 0 && (
              <section className={s.section}>
                <h3 className={s.sectionTitle}>{t('anthologies')}</h3>
                {sel.anthologies.map((b) => (
                  <div key={b.title}>
                    <p className={s.body}>
                      {b.title}{' '}
                      <span className={s.small}>
                        {b.printed && b.printedAt
                          ? t('printed', {
                              date: f.dateTime(new Date(b.printedAt), {
                                month: 'long',
                                year: 'numeric',
                              }),
                            })
                          : t('notPrinted')}
                      </span>
                    </p>
                    <ul className={s.plain}>
                      {b.works.map((w) => (
                        <li key={`${w.workTitle}-${w.name}`} className={s.small}>
                          {t('bookLine', { title: w.workTitle, name: w.name })}
                        </li>
                      ))}
                    </ul>
                  </div>
                ))}
              </section>
            )}
          </>
        )}
      </main>
    </>
  );
}
