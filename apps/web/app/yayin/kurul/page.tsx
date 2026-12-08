import { type BoardCaseItem, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Select } from '@/components/forms/Field';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('panel.board');
  return { title: t('metaTitle') };
}

const REASONS = [
  'religious_dispute',
  'borderline',
  'repeat_violation',
  'appeal',
  'second_review_mismatch',
  'other',
] as const;

/** Y-04 Kurul dosyaları: açık dosyalar (acil olanlar önce), karara bağlananların arşivi. Çekilen üyeye dosya görünmez. */
export default async function BoardPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('board_member', 'coordinator', 'ustad');
  const [t, f, list] = await Promise.all([
    getTranslations('panel.board'),
    getFormatter(),
    api.boardList({ reason: sp.neden || undefined, status: sp.durum || undefined }),
  ]);
  const date = (iso: string) => f.dateTime(new Date(iso), { day: 'numeric', month: 'long' });
  const row = (c: BoardCaseItem) => (
    <li key={c.caseId} className={s.item}>
      <span className={s.itemMain}>
        <TextLink href={href('Y-05', { caseId: c.caseId })}>{c.subject}</TextLink>
        <br />
        <span className={s.small}>
          {t(`kind_${c.kind}`)} · {t(`reason_${c.reason}`)} ·{' '}
          {t('opened', { date: date(c.openedAt) })}
          {c.dueAt && ` · ${t('due', { date: date(c.dueAt) })}`}
        </span>
      </span>
      {c.urgent && <StatusLabel kind="red">{t('urgent')}</StatusLabel>}
      {c.status === 'open' ? (
        <>
          <span className={s.small}>
            {t('votes', { cast: c.votesCast, needed: c.votesNeeded })}
          </span>
          {list.canVote && (
            <StatusLabel kind={c.mineVoted ? 'green' : 'yellow'}>
              {c.mineVoted ? t('mineVoted') : t('mineWaiting')}
            </StatusLabel>
          )}
        </>
      ) : (
        <span className={s.small}>
          {c.outcome ? t(`outcome_${c.outcome}`) : t('closedNoOutcome')}
          {c.decidedAt && ` · ${date(c.decidedAt)}`}
        </span>
      )}
    </li>
  );
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs items={[{ label: t('toQueue'), href: href('Y-01') }]} />
        <h1 className={s.title}>{t('title')}</h1>
        {sp.karar && <p className={s.warn}>{t('decided')}</p>}
        {!list.canVote && <p className={s.small}>{t('readOnly')}</p>}
        <form method="get" className={s.actions}>
          <Select
            name="neden"
            label={t('filterReason')}
            defaultValue={sp.neden ?? ''}
            options={[
              { value: '', label: t('all') },
              ...REASONS.map((r) => ({ value: r, label: t(`reason_${r}`) })),
            ]}
          />
          <Select
            name="durum"
            label={t('filterStatus')}
            defaultValue={sp.durum ?? ''}
            options={[
              { value: '', label: t('all') },
              { value: 'open', label: t('status_open') },
              { value: 'decided', label: t('status_decided') },
            ]}
          />
          <TextLink submit>{t('filter')}</TextLink>
        </form>
        <section className={s.section}>
          <h2 className={s.heading}>{t('openTitle')}</h2>
          {list.open.length ? (
            <ul className={s.list}>{list.open.map(row)}</ul>
          ) : (
            <p className={s.text}>{t('empty')}</p>
          )}
        </section>
        <section className={s.section}>
          <h2 className={s.heading}>{t('archiveTitle')}</h2>
          {list.archive.length ? (
            <ul className={s.list}>{list.archive.map(row)}</ul>
          ) : (
            <p className={s.text}>{t('emptyArchive')}</p>
          )}
        </section>
      </main>
    </>
  );
}
