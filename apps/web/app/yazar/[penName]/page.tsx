import { href } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { getTranslations } from 'next-intl/server';
import e from '@/components/reader/engagement.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { blockAction } from '@/lib/actions/engagement';
import { api, orNotFound } from '@/lib/api';

type Props = { params: Promise<{ penName: string }> };
const decode = async (p: Props['params']) => decodeURIComponent((await p).penName);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const a = await orNotFound(api.author(await decode(params)));
  const t = await getTranslations('author');
  return { title: t('metaTitle', { pen: a.penName }) };
}

/**
 * O-12 Yazar profili. 18 yaş altında yalnızca rumuz ve eserler görünür (özgeçmiş API'de zaten boştur;
 * şehir, okul ve fotoğraf hiçbir yanıtta yoktur). Mesaj gönderme düğmesi hiçbir profilde yoktur.
 */
export default async function Author({ params }: Props) {
  const penName = await decode(params);
  const [viewer, a, t, tAll] = await Promise.all([
    api.me(),
    orNotFound(api.author(penName)),
    getTranslations('author'),
    getTranslations(),
  ]);
  const path = href('O-12', { penName: a.penName });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.cover}>{a.penName}</h1>
        {a.titles.length > 0 && (
          <div className={s.options}>
            {a.titles.map((x) => (
              <StatusLabel key={x.craft}>
                {x.rank === 'producer' ? t('tefrikaWriter') : x.title}
              </StatusLabel>
            ))}
          </div>
        )}
        {a.bio && <p className={s.lede}>{a.bio}</p>}

        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('works')}</h2>
          {a.works.length === 0 ? (
            <p className={s.body}>{t('noWorks')}</p>
          ) : (
            <ul className={s.plain}>
              {a.works.map((w) => (
                <li key={w.workId} className={s.card}>
                  <Link href={href('O-05', { workId: w.workId })} className={s.cardTitle}>
                    {w.title}
                  </Link>
                  <div className={s.small}>
                    {[
                      tAll(`corner.${w.corner}`),
                      w.levelName,
                      tAll(`status.${w.status}`),
                      t('parts', { count: w.parts }),
                      w.top10Days > 0 ? t('top10', { days: w.top10Days }) : null,
                    ]
                      .filter(Boolean)
                      .join(' · ')}
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('awards')}</h2>
          {a.awards.length === 0 ? (
            <p className={e.muted}>{t('noAwards')}</p>
          ) : (
            <ul className={s.plain}>
              {a.awards.map((x) => (
                <li key={x.title} className={s.row}>
                  {x.title}
                </li>
              ))}
            </ul>
          )}
        </section>

        {viewer && !a.isSelf && (
          <div className={s.actions}>
            <TextLink href={`${href('O-09')}?tur=profile&id=${a.accountId}`}>
              {t('report')}
            </TextLink>
            <form action={blockAction}>
              <input type="hidden" name="penName" value={a.penName} />
              <input type="hidden" name="on" value={a.hidden ? '0' : '1'} />
              <input type="hidden" name="back" value={path} />
              <TextLink submit>{t(a.hidden ? 'show' : 'hide')}</TextLink>
            </form>
          </div>
        )}
      </main>
    </>
  );
}
