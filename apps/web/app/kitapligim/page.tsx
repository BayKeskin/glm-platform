import { href, type LibraryItem } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import e from '@/components/reader/engagement.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { followAction, readingListAction } from '@/lib/actions/engagement';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
const TABS = ['continue', 'following', 'list', 'downloads', 'voted'] as const;
type Tab = (typeof TABS)[number];
const SLUG: Record<Tab, string> = {
  continue: 'devam',
  following: 'takip',
  list: 'liste',
  downloads: 'indirilenler',
  voted: 'oylar',
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('library');
  return { title: t('title') };
}

/** O-11 Kitaplığım: beş sekme. Sekme adres satırındadır (`?sekme=takip`). Giriş gerekir. */
export default async function Library({ searchParams }: Props) {
  const sp = await searchParams;
  const [t, tAll, viewer] = await Promise.all([
    getTranslations('library'),
    getTranslations(),
    api.me(),
  ]);
  if (!viewer) redirect(href('H-10'));
  const lib = await api.library();
  const tab: Tab = TABS.find((x) => SLUG[x] === sp.sekme) ?? 'continue';
  const items: LibraryItem[] = lib[tab];

  const action = (it: LibraryItem) => {
    const hidden = <input type="hidden" name="workId" value={it.workId} />;
    if (tab === 'following')
      return (
        <form action={followAction}>
          {hidden}
          <input type="hidden" name="on" value="0" />
          <TextLink submit>{t('unfollow')}</TextLink>
        </form>
      );
    if (tab === 'list')
      return (
        <form action={readingListAction}>
          {hidden}
          <input type="hidden" name="on" value="0" />
          <TextLink submit>{t('removeFromList')}</TextLink>
        </form>
      );
    return null;
  };

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <nav aria-label={t('tabs')} className={e.tabs}>
          {TABS.map((x) => (
            <Link
              key={x}
              href={`${href('O-11')}?sekme=${SLUG[x]}`}
              className={x === tab ? s.optionOn : s.option}
              aria-current={x === tab ? 'page' : undefined}
            >
              {t(`tab_${x}`)}
            </Link>
          ))}
        </nav>

        {items.length === 0 ? (
          <section className={s.section}>
            <p className={s.body}>{t(`empty_${tab}`)}</p>
            {tab !== 'downloads' && (
              <div>
                <TextLink href={href('O-01')}>{t('toHome')}</TextLink>
              </div>
            )}
          </section>
        ) : (
          <ul className={s.plain}>
            {items.map((it) => (
              <li key={`${it.workId}-${it.partNo ?? ''}`} className={s.card}>
                {it.available && it.title ? (
                  <>
                    <Link
                      href={
                        tab === 'continue' && it.partNo
                          ? href('O-06', { workId: it.workId, partNo: it.partNo })
                          : href('O-05', { workId: it.workId })
                      }
                      className={s.cardTitle}
                    >
                      {it.title}
                    </Link>
                    <div className={s.small}>
                      {[it.corner ? tAll(`corner.${it.corner}`) : null, it.levelName, it.penName]
                        .filter(Boolean)
                        .join(' · ')}
                      {tab === 'continue' && it.partNo
                        ? ` · ${t('continueAt', { no: it.partNo })}`
                        : ''}
                    </div>
                    {tab === 'voted' && it.vote && (
                      <div className={s.small}>
                        {it.vote.like
                          ? t('voteLike')
                          : t('voteScores', {
                              theme: it.vote.theme ?? 0,
                              thought: it.vote.thought ?? 0,
                              recommend: it.vote.recommend ?? 0,
                            })}
                      </div>
                    )}
                  </>
                ) : (
                  <div className={e.gray}>
                    <StatusLabel>{t('unavailable')}</StatusLabel>
                  </div>
                )}
                {action(it)}
              </li>
            ))}
          </ul>
        )}
      </main>
    </>
  );
}
