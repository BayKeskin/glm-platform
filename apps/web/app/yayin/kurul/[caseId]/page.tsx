import { type BoardChoice, href } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Group, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { CaseText, ReportSummary } from '@/components/panel/CaseParts';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { boardFinalizeAction, boardRecuseAction, boardVoteAction } from '@/lib/actions/panel';
import { api, orNotFound } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { params: Promise<{ caseId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('panel.case');
  return { title: t('metaTitle') };
}

/**
 * Y-05 Kurul dosya ayrıntısı. Diğer üyelerin görüşü kendi oyunuz kaydedilene dek gizlidir (sunucu da göndermez).
 * Çoğunluk oluşunca oy veren üye kararı kesinleştirir; üç farklı görüşte belirleyici üye kuralı gösterilir.
 */
export default async function BoardCasePage({ params }: Props) {
  const { caseId } = await params;
  const viewer = await requireStaff('board_member', 'coordinator', 'ustad');
  const [t, tb, f, c] = await Promise.all([
    getTranslations('panel.case'),
    getTranslations('panel.board'),
    getFormatter(),
    orNotFound(api.boardCase(caseId)),
  ]);
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });
  const choice = (x: BoardChoice) => tb(`outcome_${x}`);
  const needsNote =
    c.leading && ['request_changes', 'reject', 'overturned', 'remove'].includes(c.leading);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('back'), href: href('Y-04') }]} />
        <Kicker>
          {tb(`kind_${c.kind}`)} · {tb(`reason_${c.reason}`)}
        </Kicker>
        <h1 className={s.title}>{c.subject}</h1>
        <p className={s.actions}>
          {c.urgent && <StatusLabel kind="red">{tb('urgent')}</StatusLabel>}
          <StatusLabel kind={c.status === 'open' ? 'yellow' : 'green'}>
            {tb(`status_${c.status}`)}
          </StatusLabel>
          {c.penName && <span className={s.small}>{c.penName}</span>}
          {c.dueAt && c.status === 'open' && (
            <span className={s.small}>{tb('due', { date: when(c.dueAt) })}</span>
          )}
        </p>
        {c.status === 'decided' && c.outcome && (
          <p className={s.warn}>{t('decidedAs', { outcome: choice(c.outcome) })}</p>
        )}

        {c.editor && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('editorTitle')}</h2>
            <p className={s.text}>
              {t('editorOutcome', {
                outcome: tb(`editorOutcome_${c.editor.outcome}`),
                date: when(c.editor.decidedAt),
              })}
            </p>
            {c.editor.reasonCode && (
              <p className={s.small}>{t('guideCode', { code: c.editor.reasonCode })}</p>
            )}
            {c.editor.noteToAuthor && <p className={s.text}>{c.editor.noteToAuthor}</p>}
            {c.editor.boardNote && (
              <p className={s.small}>{t('boardNote', { note: c.editor.boardNote })}</p>
            )}
          </section>
        )}
        {c.appeal && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('appealTitle')}</h2>
            <p className={s.text}>{c.appeal.grounds}</p>
            {c.appeal.extra && <p className={s.small}>{c.appeal.extra}</p>}
          </section>
        )}
        {c.reports.length > 0 && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('reportsTitle', { n: c.reports.length })}</h2>
            <ul className={s.list}>
              {c.reports.map((r) => (
                <li key={`${r.reason}-${r.detail}`} className={s.item}>
                  <span className={s.itemMain}>
                    {r.reason}
                    {r.detail ? `: ${r.detail}` : ''}
                  </span>
                </li>
              ))}
            </ul>
          </section>
        )}
        {c.kind !== 'content' || c.report ? <ReportSummary report={c.report} /> : null}
        <CaseText text={c.text} />

        <section className={s.section}>
          <h2 className={s.heading}>{t('guideTitle')}</h2>
          <p className={s.small}>
            {c.guide.length
              ? c.guide.map((g) => `${g.code} · ${g.title}`).join('; ')
              : t('noGuide')}
          </p>
          {c.similar.length > 0 && (
            <>
              <h3 className={s.small}>{t('similarTitle')}</h3>
              <ul className={s.list}>
                {c.similar.map((x) => (
                  <li key={x.caseId} className={s.item}>
                    <span className={s.itemMain}>
                      <TextLink href={href('Y-05', { caseId: x.caseId })}>{x.subject}</TextLink>
                    </span>
                    <span className={s.small}>
                      {x.outcome ? choice(x.outcome) : ''}
                      {x.decidedAt ? ` · ${when(x.decidedAt)}` : ''}
                    </span>
                  </li>
                ))}
              </ul>
            </>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('tallyTitle')}</h2>
          <p className={s.text}>{t('quorum', { eligible: c.eligible, needed: c.needed })}</p>
          {c.tally.length > 0 && (
            <p className={s.small}>
              {c.tally.map((x) => `${choice(x.choice)}: ${x.count}`).join(' · ')}
            </p>
          )}
          {c.tiebreak && (
            <p className={s.warn}>
              {t(`tiebreak_${c.tiebreak}`, { outcome: c.leading ? choice(c.leading) : '' })}
            </p>
          )}
          {c.opinions === null ? (
            <p className={s.small}>{t('opinionsHidden')}</p>
          ) : (
            <ul className={s.list}>
              {c.opinions.map((o) => (
                <li key={`${o.member}-${o.vote}-${o.opinion}`} className={s.item}>
                  <span className={s.itemMain}>
                    <strong>{o.member}</strong>
                    {o.recused ? ` · ${t('recused')}` : o.vote ? ` · ${choice(o.vote)}` : ''}
                    {o.opinion && (
                      <>
                        <br />
                        {o.opinion}
                      </>
                    )}
                    {o.guideExample && (
                      <>
                        <br />
                        <span className={s.small}>
                          {t('guideSuggested')}
                          {o.guideText ? `: ${o.guideText}` : ''}
                        </span>
                      </>
                    )}
                    {o.sanctionProposal && (
                      <>
                        <br />
                        <span className={s.small}>
                          {t('sanctionProposal', { text: o.sanctionProposal })}
                        </span>
                      </>
                    )}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </section>

        {c.canVote && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('voteTitle')}</h2>
            <Form action={boardVoteAction} submit={t('voteSubmit')}>
              <input type="hidden" name="caseId" value={c.caseId} />
              <Group name="vote" legend={`${t('vote')} *`}>
                {c.options.map((o) => (
                  <Check key={o} type="radio" name="vote" value={o} label={choice(o)} />
                ))}
              </Group>
              <TextArea name="opinion" label={`${t('opinion')} *`} maxLength={2000} rows={4} />
              <Check name="guideExample" label={t('guideExample')} />
              <TextArea name="guideText" label={t('guideText')} maxLength={4000} />
              {c.kind === 'content' && (
                <TextArea name="sanctionProposal" label={t('sanctionLabel')} maxLength={1000} />
              )}
            </Form>
            <Form action={boardRecuseAction} submit={t('recuseSubmit')} submitAsLink>
              <input type="hidden" name="caseId" value={c.caseId} />
              <TextArea
                name="reason"
                label={`${t('recuseReason')} *`}
                maxLength={500}
                help={t('recuseHelp')}
              />
            </Form>
          </section>
        )}

        {c.canFinalize && c.leading && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('finalizeTitle')}</h2>
            <p className={s.text}>{t('finalizeLead', { outcome: choice(c.leading) })}</p>
            <p className={s.small}>{t('finalizeWarning')}</p>
            <Form action={boardFinalizeAction} submit={t('finalizeSubmit')}>
              <input type="hidden" name="caseId" value={c.caseId} />
              {c.kind === 'submission' && (
                <Select
                  name="reasonCode"
                  label={t('guideCodeLabel')}
                  options={[
                    { value: '', label: t('pick') },
                    ...c.guide.map((g) => ({ value: g.code, label: `${g.code} · ${g.title}` })),
                  ]}
                />
              )}
              {needsNote && (
                <TextArea
                  name="noteToAuthor"
                  label={`${t('noteToAuthor')} *`}
                  maxLength={2000}
                  rows={4}
                />
              )}
            </Form>
          </section>
        )}
      </main>
    </>
  );
}
