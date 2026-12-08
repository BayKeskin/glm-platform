import { type Corner, corners, type HomeIssue, href } from '@qlm/contracts';
import {
  DropCapParagraph,
  type IssueSelection,
  issueHref,
  Kicker,
  PrimaryButton,
  TextLink,
} from '@qlm/ui';
import Link from 'next/link';
import { getFormatter, getTranslations } from 'next-intl/server';
import { HowList } from './HowList';
import s from './home.module.css';

export async function Masthead({ issue }: { issue: HomeIssue }) {
  const t = await getTranslations('home');
  const f = await getFormatter();
  const m = issue.masthead;
  const date = f.dateTime(new Date(`${m.date}T12:00:00Z`), {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    weekday: 'long',
  });
  return (
    <div className={s.masthead}>
      <Kicker>
        {date}
        {m.writingDay ? ` · ${t('writingDay', { day: m.writingDay })}` : ''}
      </Kicker>
      {m.themeTitle && <div className={s.themeLine}>{t('theme', { title: m.themeTitle })}</div>}
      <Kicker>{[m.programName, m.organizer].filter(Boolean).join(' · ')}</Kicker>
    </div>
  );
}

/** Köşeler kutusu: kapak yazısının altındaki boşlukta, sade ve ince çerçeveli. */
export async function CornersBox({
  selection,
  empty,
}: {
  selection: IssueSelection;
  empty?: boolean;
}) {
  const t = await getTranslations();
  return (
    <nav aria-label={t('home.cornersTitle')} className={s.corners}>
      <Kicker>{t('home.cornersTitle')}</Kicker>
      <p className={s.cornersInvite}>
        {t(empty ? 'home.cornersInviteEmpty' : 'home.cornersInvite')}
      </p>
      <div className={s.cornerLinks}>
        {corners.map((c: Corner) => (
          <Link
            key={c}
            href={issueHref({ ...selection, corner: c })}
            className={c === selection.corner ? s.cornerLinkOn : s.cornerLink}
            aria-current={c === selection.corner ? 'page' : undefined}
          >
            {t(`corner.${c}`)}
          </Link>
        ))}
      </div>
    </nav>
  );
}

export async function Cover({ issue, selection }: { issue: HomeIssue; selection: IssueSelection }) {
  const t = await getTranslations('home');
  const tc = await getTranslations();
  const c = issue.cover;
  if (!c) return null;
  const workHref = href('O-05', { workId: c.workId });
  return (
    <article className={s.cover}>
      <Kicker>
        {[tc(`corner.${issue.category.corner}`), issue.category.levelName, t('coverRank')].join(
          ' · ',
        )}
      </Kicker>
      <h1 className={s.coverTitle}>
        <Link href={workHref}>{c.title}</Link>
      </h1>
      {c.synopsis && <p className={s.lede}>{c.synopsis}</p>}
      <div className={s.byline}>
        {t('byline', {
          pen: c.penName,
          part: c.partNo,
          title: c.partTitle ?? 'none',
          minutes: c.readingMinutes,
        })}
      </div>
      {c.opening && (
        <div className={s.opening}>
          <DropCapParagraph text={c.opening} />
        </div>
      )}
      <div className={s.actions}>
        {c.continuePartNo ? (
          <PrimaryButton href={href('O-06', { workId: c.workId, partNo: c.continuePartNo })}>
            {t('continue')}
          </PrimaryButton>
        ) : (
          <PrimaryButton href={workHref}>{t('read')}</PrimaryButton>
        )}
      </div>
      <CornersBox selection={selection} />
    </article>
  );
}

export async function TopList({ issue }: { issue: HomeIssue }) {
  const t = await getTranslations('home');
  return (
    <aside className={s.aside}>
      <h2 className={s.asideTitle}>
        <Kicker as="span" strong>
          {t('top10')}
        </Kicker>
      </h2>
      <ol className={s.list}>
        {issue.top10.map((w) => (
          <li key={w.workId} className={s.listItem}>
            <span className={s.rank}>{w.rank}</span>
            <span className={s.itemText}>
              <Link href={href('O-05', { workId: w.workId })} className={s.itemTitle}>
                {w.title}
              </Link>
              <span className={s.small}>{t('partShort', { pen: w.penName, part: w.partNo })}</span>
            </span>
          </li>
        ))}
      </ol>
      <HowList title={t('howTitle')} body={t('howBody')} />
    </aside>
  );
}

export async function Columns({ issue }: { issue: HomeIssue }) {
  const t = await getTranslations('home');
  return (
    <section className={s.columns}>
      {issue.columns.map((col) => (
        <div key={col.kind} className={s.column}>
          <Kicker as="h2" strong>
            {t(`col_${col.kind}`)}
          </Kicker>
          {col.work ? (
            <>
              <Link href={href('O-05', { workId: col.work.workId })} className={s.columnTitle}>
                {col.work.title}
              </Link>
              {col.work.synopsis && <p className={s.columnLede}>{col.work.synopsis}</p>}
              <div className={s.small}>
                {t('partShort', { pen: col.work.penName, part: col.work.partNo })} ·{' '}
                {t(`colNote_${col.kind}`)}
              </div>
            </>
          ) : (
            <p className={s.small}>{t('colEmpty')}</p>
          )}
        </div>
      ))}
    </section>
  );
}

/** Çocuk kategorileri: kapak ve numaralı liste yok; ilk 3 eser eşit büyüklükte, sırasız. */
export async function ChildIssue({ issue }: { issue: HomeIssue }) {
  return (
    <section className={s.childGrid}>
      {issue.top10.map((w) => (
        <div key={w.workId} className={s.column}>
          <Link href={href('O-05', { workId: w.workId })} className={s.columnTitle}>
            {w.title}
          </Link>
          <div className={s.small}>{w.penName}</div>
        </div>
      ))}
    </section>
  );
}

export async function EmptyIssue({
  issue,
  selection,
}: {
  issue: HomeIssue;
  selection: IssueSelection;
}) {
  const t = await getTranslations();
  const f = await getFormatter();
  const e = issue.empty;
  if (!e) return null;
  return (
    <section className={s.empty}>
      <Kicker>{[issue.category.genreName, issue.category.levelName].join(' · ')}</Kicker>
      <p className={s.emptyText}>{t('home.empty', { noun: t(`genreNoun.${e.genre}`) })}</p>
      {e.writingEndsAt && (
        <p className={s.emptyNote}>
          {t('home.emptyPeriod', {
            date: f.dateTime(new Date(`${e.writingEndsAt}T12:00:00Z`), {
              day: 'numeric',
              month: 'long',
            }),
          })}
        </p>
      )}
      {/* "İlk yazan siz olun" eser başlatma sihirbazına gider (S-02); giriş yoksa dilim 2'deki giriş yönlendirmesi devreye girer. */}
      <div>
        <TextLink href={href('S-02')}>{t('home.emptyCta')}</TextLink>
      </div>
      <CornersBox selection={selection} empty />
    </section>
  );
}
