import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import r from '@/components/review/review.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { withdrawAction } from '@/lib/actions/review';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ workId: string; partNo: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.review');
  return { title: t('metaTitle') };
}

const STAGES = ['sent', 'screening', 'review', 'decided'] as const;

/**
 * S-06 Denetim durumu ve editör notu. Editörün kimliği ve yapay zekâ raporunun ham hâli gösterilmez.
 * Tek asıl eylem duruma göre değişir: düzeltme istendiyse "Düzelt ve yeniden gönder".
 */
export default async function ReviewStatusPage({ params }: Props) {
  const { workId, partNo } = await params;
  const no = Number(partNo);
  if (!Number.isInteger(no) || no < 1) notFound();
  const viewer = await requireViewer();
  const [t, tr, f, v] = await Promise.all([
    getTranslations('studio.review'),
    getTranslations('review'),
    getFormatter(),
    orNotFound(api.authorReview(workId, no)),
  ]);
  const date = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });
  const cur = STAGES.indexOf(v.stage);
  const d = v.decision;
  const outcomeKind = d
    ? d.outcome === 'publish' || d.outcome === 'change_level'
      ? 'green'
      : d.outcome === 'request_changes'
        ? 'yellow'
        : d.outcome === 'reject'
          ? 'red'
          : 'secondary'
    : 'secondary';

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('toWork'), href: href('S-03', { workId }) }]} />
        <Kicker>{t('kicker', { no })}</Kicker>
        <h1 className={s.title}>{v.workTitle}</h1>

        <ol className={r.stage} aria-label={t('metaTitle')}>
          {STAGES.map((k, i) => (
            <li key={k} aria-current={i === cur ? 'step' : undefined} data-done={i < cur}>
              {t(`stage_${k}`)}
            </li>
          ))}
        </ol>

        <p className={s.small}>{t('submittedAt', { date: date(v.submittedAt) })}</p>
        {!d && v.estimatedAt && !v.overdue && (
          <p className={s.small}>{t('estimate', { date: date(v.estimatedAt) })}</p>
        )}
        {v.atBoard && <p className={s.warn}>{t('atBoard')}</p>}
        {v.overdue && <p className={s.warn}>{t('overdue')}</p>}

        {d && d.outcome !== 'escalate' && (
          <section className={s.section}>
            <p className={s.text}>
              <StatusLabel kind={outcomeKind}>{tr(`outcome.${d.outcome}`)}</StatusLabel>{' '}
              {t('decided', { outcome: tr(`outcome.${d.outcome}`), date: date(d.decidedAt) })}
            </p>
            {d.newLevel && (
              <p className={s.text}>{t('newLevel', { level: tr(`level.${d.newLevel}`) })}</p>
            )}
            {d.publishedAt && (
              <p className={s.text}>{t('published', { date: date(d.publishedAt) })}</p>
            )}
            {d.note && (
              <>
                <h2 className={s.heading}>
                  {d.outcome === 'change_level' ? t('levelReason') : t('noteTitle')}
                </h2>
                <blockquote className={r.quote}>{d.note}</blockquote>
              </>
            )}
            {d.guide && (
              <p className={s.small}>
                {t('guideTitle')}: {d.guide.code} · {d.guide.title}
              </p>
            )}
            {v.passages.length > 0 && (
              <>
                <h2 className={s.heading}>{t('passagesTitle')}</h2>
                <ul className={r.plain}>
                  {v.passages.map((p) => (
                    <li key={p.excerpt + (p.note ?? '')} className={r.finding}>
                      <blockquote className={r.quote}>{p.excerpt}</blockquote>
                      {p.note && <span className={s.small}>{p.note}</span>}
                    </li>
                  ))}
                </ul>
              </>
            )}
          </section>
        )}
        {v.typoFixUntil && new Date(v.typoFixUntil) > new Date() && (
          <p className={s.small}>{t('typoWindow', { date: date(v.typoFixUntil) })}</p>
        )}
        {v.appealUntil && <p className={s.small}>{t('appeal', { date: date(v.appealUntil) })}</p>}

        {v.canResubmit && (
          <div>
            <PrimaryButton href={href('S-04', { workId, partNo: no })}>
              {t('resubmit')}
            </PrimaryButton>
          </div>
        )}
        <div className={s.actions}>
          {v.typoFixUntil && new Date(v.typoFixUntil) > new Date() && (
            <TextLink href={href('S-07', { workId, partNo: no })}>{t('typoFix')}</TextLink>
          )}
          {v.appealUntil && d && (
            <TextLink href={href('S-11', { decisionId: d.decisionId })}>{t('appealLink')}</TextLink>
          )}
          {v.canWithdraw && (
            <ConfirmAction
              label={t('withdraw')}
              consequence={t('withdrawWarn')}
              confirm={t('withdrawConfirm')}
              cancel={t('withdrawCancel')}
              action={withdrawAction}
            >
              <input type="hidden" name="workId" value={workId} />
              <input type="hidden" name="partNo" value={no} />
            </ConfirmAction>
          )}
        </div>
        {!v.canWithdraw && v.stage === 'review' && !v.atBoard && (
          <p className={s.small}>{t('tooLate')}</p>
        )}
      </main>
    </>
  );
}
