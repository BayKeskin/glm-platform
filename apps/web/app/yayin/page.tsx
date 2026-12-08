import { href, type QueueItem } from '@qlm/contracts';
import { PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Select } from '@/components/forms/Field';
import s from '@/components/review/review.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { nextAction, takeAction } from '@/lib/actions/review';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('review.queue');
  return { title: t('metaTitle') };
}

const FILTERS = ['language', 'level', 'genre', 'flag', 'specialty', 'kind'] as const;
const flagKind = (f: QueueItem['flag']) =>
  f === 'green' ? 'green' : f === 'yellow' ? 'yellow' : f === 'red' ? 'red' : 'secondary';

/** Y-01 Editör kuyruğu: sınırı en yakın gönderim en üstte. Yazar kimliği yerine rumuz görünür. */
export default async function QueuePage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('editor', 'board_member', 'comment_moderator');
  if (!viewer.roles.includes('editor'))
    redirect(viewer.roles.includes('board_member') ? href('Y-04') : href('Y-07'));
  const q = Object.fromEntries(FILTERS.map((k) => [k, sp[k] || undefined]));
  const [t, tr, f, page] = await Promise.all([
    getTranslations('review.queue'),
    getTranslations('review'),
    getFormatter(),
    api.queue(q),
  ]);
  const left = (iso: string) => {
    const mins = Math.max(0, Math.round((new Date(iso).getTime() - Date.now()) / 60_000));
    return mins >= 60
      ? t('hours', { h: Math.floor(mins / 60), m: mins % 60 })
      : t('minutes', { m: mins });
  };
  const all = { value: '', label: t('all') };
  const opts = (group: 'level' | 'genre' | 'flag' | 'specialty' | 'kind', keys: string[]) => [
    all,
    ...keys.map((k) => ({ value: k, label: tr(`${group}.${k}`) })),
  ];
  const canMetrics = viewer.roles.some((r) => r === 'coordinator' || r === 'ustad');
  const appeals = await api.reviewAppeals().catch(() => ({ items: [] }));
  const err = sp.hata ? t.has(`error_${sp.hata}`) : false;

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs
          items={[
            { label: t('toGuide'), href: href('Y-10') },
            { label: t('toReports'), href: href('Y-08') },
            { label: t('toComments'), href: href('Y-07') },
            ...(viewer.roles.includes('board_member')
              ? [{ label: t('toBoard'), href: href('Y-04') }]
              : []),
            ...(canMetrics ? [{ label: t('toMetrics'), href: href('Y-12') }] : []),
            ...(viewer.roles.includes('editor')
              ? [
                  { label: t('toSecond'), href: href('Y-09') },
                  { label: t('toShifts'), href: href('Y-11') },
                  { label: t('toCritiques'), href: href('Y-14') },
                ]
              : []),
            ...(viewer.roles.some((r) => r === 'applications_board' || r === 'ustad')
              ? [{ label: t('toApplications'), href: href('Y-13') }]
              : []),
          ]}
        />
        <h1 className={st.title}>{t('title')}</h1>

        {sp.karar && (
          <p className={st.small} role="status">
            {t('decided')}
          </p>
        )}
        {sp.bos && (
          <p className={st.small} role="status">
            {t('emptyNext')}
          </p>
        )}
        {sp.itiraz && (
          <p className={st.small} role="status">
            {t(sp.itiraz === 'kurul' ? 'appealEscalated' : 'appealSaved')}
          </p>
        )}
        {sp.hata && (
          <p className={st.warn} role="alert">
            {t(err ? `error_${sp.hata}` : 'error_error')}
          </p>
        )}

        {page.guideLocked ? (
          <>
            <p className={st.warn}>{t('locked')}</p>
            <div>
              <PrimaryButton href={href('Y-10')}>{t('readGuide')}</PrimaryButton>
            </div>
          </>
        ) : (
          <>
            <p className={st.text}>
              {t('stats', {
                size: page.stats.size,
                near: page.stats.nearDue,
                mine: page.stats.mine,
              })}
            </p>
            <form action={nextAction}>
              <PrimaryButton type="submit">{t('next')}</PrimaryButton>
            </form>
            {appeals.items.length > 0 && (
              <section className={st.section}>
                <h2 className={st.heading}>{t('appealsTitle', { n: appeals.items.length })}</h2>
                <ul className={st.list}>
                  {appeals.items.map((a) => (
                    <li key={a.appealId} className={st.item}>
                      <span className={st.itemMain}>
                        <TextLink href={href('Y-06', { appealId: a.appealId })}>{a.title}</TextLink>
                      </span>
                      <span className={st.small}>
                        {t('appealAge', {
                          date: f.dateTime(new Date(a.submittedAt), {
                            day: 'numeric',
                            month: 'long',
                          }),
                        })}
                      </span>
                    </li>
                  ))}
                </ul>
              </section>
            )}

            <form method="get" className={s.filters}>
              <Select
                name="language"
                label={t('filter_language')}
                defaultValue={q.language ?? ''}
                options={[all, { value: 'tr', label: tr('language.tr') }]}
              />
              <Select
                name="level"
                label={t('filter_level')}
                defaultValue={q.level ?? ''}
                options={opts('level', ['primary', 'middle', 'high', 'adult'])}
              />
              <Select
                name="genre"
                label={t('filter_genre')}
                defaultValue={q.genre ?? ''}
                options={opts('genre', ['story', 'essay', 'poem', 'letter', 'question'])}
              />
              <Select
                name="flag"
                label={t('filter_flag')}
                defaultValue={q.flag ?? ''}
                options={opts('flag', ['green', 'yellow', 'red', 'unscanned'])}
              />
              <Select
                name="specialty"
                label={t('filter_specialty')}
                defaultValue={q.specialty ?? ''}
                options={opts('specialty', ['theology', 'pedagogy'])}
              />
              <Select
                name="kind"
                label={t('filter_kind')}
                defaultValue={q.kind ?? ''}
                options={opts('kind', ['new', 'resubmission', 'typo_fix'])}
              />
              <TextLink submit>{t('apply')}</TextLink>
            </form>

            {page.items.length === 0 ? (
              <p className={st.text}>{t('empty')}</p>
            ) : (
              <table className={st.table}>
                <thead>
                  <tr>
                    <th scope="col">{t('col_work')}</th>
                    <th scope="col">{t('col_type')}</th>
                    <th scope="col">{t('col_words')}</th>
                    <th scope="col">{t('col_flag')}</th>
                    <th scope="col">{t('col_specialty')}</th>
                    <th scope="col">{t('col_kind')}</th>
                    <th scope="col">{t('col_time')}</th>
                    <th scope="col">{t('col_action')}</th>
                  </tr>
                </thead>
                <tbody>
                  {page.items.map((i) => (
                    <tr key={i.submissionId}>
                      <td>
                        {i.workTitle}
                        <br />
                        <span className={st.small}>
                          {t('part', { no: i.partNo })} · {t('by', { pen: i.penName })}
                        </span>
                      </td>
                      <td>
                        {tr(`genre.${i.genre}`)}, {tr(`level.${i.level}`)}
                      </td>
                      <td>{f.number(i.words)}</td>
                      <td>
                        <StatusLabel kind={flagKind(i.flag)}>{tr(`flag.${i.flag}`)}</StatusLabel>
                      </td>
                      <td>{tr(`specialty.${i.specialty ?? 'none'}`)}</td>
                      <td>{tr(`kind.${i.kind}`)}</td>
                      <td>
                        <span className={s.cell}>
                          <span>
                            {i.pastTarget
                              ? t('targetPast')
                              : t('target', { time: left(i.targetAt) })}
                          </span>
                          <span className={st.small}>
                            {new Date(i.dueAt) < new Date()
                              ? t('duePast')
                              : i.nearDue
                                ? t('dueNear', { time: left(i.dueAt) })
                                : t('due', { time: left(i.dueAt) })}
                          </span>
                          {i.mine && i.lockMinutesLeft !== null && (
                            <span className={st.small}>
                              {t('mine', { min: i.lockMinutesLeft })}
                            </span>
                          )}
                        </span>
                      </td>
                      <td>
                        {i.mine ? (
                          <TextLink href={href('Y-02', { submissionId: i.submissionId })}>
                            {t('continue')}
                          </TextLink>
                        ) : (
                          <form action={takeAction}>
                            <input type="hidden" name="submissionId" value={i.submissionId} />
                            <TextLink submit>{t('take')}</TextLink>
                          </form>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </>
        )}
      </main>
    </>
  );
}
