import { type Doc, href } from '@qlm/contracts';
import { Kicker, Prose, Rule, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.littlePens');
  return { title: t('title') };
}

/**
 * O-18 Küçük Kalemler (B9). Öğretmen ya da velinin gönderdiği, pedagog editörün onayladığı çocuk yazıları.
 * Yalnızca çocuğun rumuzu ve yaşı görünür; oy, yorum ve liste yoktur.
 */
export default async function LittlePensScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, tg, viewer, d] = await Promise.all([
    getTranslations('faz2.littlePens'),
    getTranslations('genreNoun'),
    api.me(),
    api.littlePens(sp.eser),
  ]);
  const sel = d.selected;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        {sel ? (
          <>
            <h1 className={s.title}>{sel.title}</h1>
            <p className={s.small}>
              {t('byline', { name: sel.penName, age: sel.age, genre: tg(sel.genre) })}
            </p>
            <Prose doc={sel.body as Doc} dir="ltr" />
            <Rule />
            <p className={s.inline}>
              <TextLink href={href('O-18')}>{t('back')}</TextLink>
            </p>
          </>
        ) : (
          <>
            <h1 className={s.title}>{t('title')}</h1>
            <p className={s.lede}>{t('lede')}</p>
            {d.items.length === 0 ? (
              <p className={s.body}>{t('empty')}</p>
            ) : (
              <ul className={s.plain}>
                {d.items.map((i) => (
                  <li key={i.workId} className={s.row}>
                    <TextLink href={`${href('O-18')}?eser=${i.workId}`}>{i.title}</TextLink>{' '}
                    <span className={s.small}>
                      {t('byline', { name: i.penName, age: i.age, genre: tg(i.genre) })}
                    </span>
                  </li>
                ))}
              </ul>
            )}
            <Rule />
            <p className={s.small}>
              {t('howTo')} <TextLink href={href('V-05')}>{t('submit')}</TextLink>
            </p>
          </>
        )}
      </main>
    </>
  );
}
