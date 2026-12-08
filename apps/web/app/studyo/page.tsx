import { href, type StudioHome } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { api } from '@/lib/api';
import { partStatusKind, requireViewer } from '@/lib/studio';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.home');
  return { title: t('metaTitle') };
}

/** S-01 Stüdyo ana sayfası: eserlerim, yapılacaklar, bu haftanın yayın düzeni. */
export default async function StudioHomePage() {
  const viewer = await requireViewer();
  const [t, tAll, f, home] = await Promise.all([
    getTranslations('studio.home'),
    getTranslations(),
    getFormatter(),
    api.studio(),
  ]);
  const date = (iso: string) => f.dateTime(new Date(iso), { day: 'numeric', month: 'long' });
  const season = seasonLine(home, t, date);
  const rules = home.works.filter((w) => w.cadence);

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs
          items={[
            { label: t('themeLink'), href: href('O-02') },
            { label: t('mediaLink'), href: href('S-17') },
            { label: t('coauthorLink'), href: href('S-20') },
          ]}
        />
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>

        {home.firstVisit && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('firstTitle')}</h2>
            <p className={s.text}>{t('firstBody')}</p>
          </section>
        )}

        <p className={s.lede}>{season}</p>
        {home.theme && <p className={s.small}>{t('theme', { title: home.theme.title })}</p>}

        {home.start.blocked && <p className={s.warn}>{t(`blocked_${home.start.blocked}`)}</p>}
        {home.start.limitFull && !home.start.blocked && <p className={s.warn}>{t('limitFull')}</p>}
        {home.start.allowed && (
          <div className={s.actions}>
            <PrimaryButton href={href('S-02')}>
              {home.start.limitFull ? t('newWorkNc') : t('newWork')}
            </PrimaryButton>
          </div>
        )}

        <section className={s.section}>
          <h2 className={s.heading}>{t('todosTitle')}</h2>
          {home.todos.length ? (
            <ul className={s.list}>
              {home.todos.map((x) => (
                <li key={`${x.kind}-${x.workId}-${x.partNo}`} className={s.item}>
                  <span className={s.itemMain}>
                    {t(`todo_${x.kind}`, { work: x.workTitle, no: x.partNo })}
                  </span>
                  <TextLink href={href('S-04', { workId: x.workId, partNo: x.partNo })}>
                    {t(`todoGo_${x.kind}`)}
                  </TextLink>
                </li>
              ))}
            </ul>
          ) : (
            <p className={s.text}>{t('noTodos')}</p>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('worksTitle')}</h2>
          {home.works.length ? (
            <ul className={s.list}>
              {home.works.map((w) => (
                <li key={w.workId} className={s.item}>
                  <span className={s.itemMain}>
                    <TextLink href={href('S-03', { workId: w.workId })}>{w.title}</TextLink>
                    <br />
                    <span className={s.small}>
                      {tAll(`studio.genre.${w.genre}`)} · {t('parts', { count: w.partCount })}
                    </span>
                  </span>
                  {w.pending && w.pendingPartNo && (
                    <StatusLabel
                      kind={partStatusKind(
                        w.pending === 'changes_requested' ? 'changes_requested' : 'draft',
                      )}
                    >
                      {t(`pending_${w.pending}`, { no: w.pendingPartNo })}
                    </StatusLabel>
                  )}
                  <StatusLabel>{tAll(`studio.workStatus.${w.status}`)}</StatusLabel>
                </li>
              ))}
            </ul>
          ) : (
            <p className={s.text}>{t('noWorks')}</p>
          )}
        </section>

        {rules.length > 0 && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('weekTitle')}</h2>
            <ul className={s.list}>
              {rules.map((w) => {
                const c = w.cadence;
                if (!c) return null;
                return (
                  <li key={w.workId} className={s.item}>
                    <span className={s.itemMain}>
                      {c.delisted
                        ? t('week_delisted', { work: w.title })
                        : c.daysLeft !== null &&
                            c.daysLeft <= 1 &&
                            c.daysSinceLast !== null &&
                            c.daysSinceLast > 0
                          ? t('week_warn', { work: w.title, days: c.daysLeft })
                          : c.overBreak
                            ? t('week_over', { work: w.title })
                            : t('week_ok', {
                                work: w.title,
                                used: c.breakUsed,
                                limit: c.breakLimit,
                              })}
                    </span>
                    <TextLink href={href('S-08', { workId: w.workId })}>{t('calendar')}</TextLink>
                  </li>
                );
              })}
            </ul>
          </section>
        )}

        {home.yesterday.length > 0 && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('yesterdayTitle')}</h2>
            <ul className={s.list}>
              {home.yesterday.map((y) => (
                <li key={y.workId} className={s.item}>
                  <span className={s.itemMain}>
                    {y.rank
                      ? t('yesterday_rank', { work: y.title, rank: y.rank })
                      : y.listed
                        ? t('yesterday_none', { work: y.title })
                        : t('yesterday_unlisted', { work: y.title })}
                  </span>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section className={s.section}>
          <h2 className={s.heading}>{t('ranksTitle')}</h2>
          <p className={s.text}>{home.ranks.map((r) => r.title).join(', ')}</p>
        </section>
      </main>
    </>
  );
}

function seasonLine(
  home: StudioHome,
  t: Awaited<ReturnType<typeof getTranslations>>,
  date: (iso: string) => string,
): string {
  const se = home.season;
  if (!se) return t('noSeason');
  if (se.phase === 'not_open')
    return se.opensAt
      ? t('phase_not_open', { name: se.name, date: date(se.opensAt) })
      : t('phase_not_open_nodate', { name: se.name });
  if (se.phase === 'closed') return t('phase_closed', { name: se.name });
  return t(`phase_${se.phase}`, { name: se.name, days: se.daysLeft ?? 0 });
}
