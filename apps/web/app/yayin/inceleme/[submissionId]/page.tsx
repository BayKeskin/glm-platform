import { type Finding, href } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { Diff } from '@/components/review/Diff';
import { ReviewReader } from '@/components/review/ReviewReader';
import s from '@/components/review/review.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { handoffAction, safeguardingAction, takeAction } from '@/lib/actions/review';
import { api, orNotFound } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { params: Promise<{ submissionId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('review.inspect');
  return { title: t('metaTitle') };
}

const flagKind = (f: string) =>
  f === 'green' ? 'green' : f === 'yellow' ? 'yellow' : f === 'red' ? 'red' : 'secondary';

/** Y-02 İnceleme ekranı: sol metin ve işaretler, sağ tarama raporu; altta eser bilgisi ve yazarın geçmişi. */
export default async function InspectPage({ params }: Props) {
  const { submissionId } = await params;
  const viewer = await requireStaff('editor');
  const [t, tr, tAll, f, d] = await Promise.all([
    getTranslations('review.inspect'),
    getTranslations('review'),
    getTranslations(),
    getFormatter(),
    orNotFound(api.submission(submissionId)),
  ]);
  const date = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });
  const findings: Finding[] = d.report?.findings ?? [];
  const aiParts = [
    d.ai.spellcheck && t('ai_spellcheck'),
    d.ai.ideation && t('ai_ideation'),
    d.ai.other && t('ai_other'),
  ].filter(Boolean);

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs
          items={[
            { label: t('toQueue'), href: href('Y-01') },
            { label: t('toGuide'), href: href('Y-10') },
          ]}
        />
        <Kicker>{t('kicker', { kind: tr(`kind.${d.kind}`), no: d.partNo })}</Kicker>
        <h1 className={st.title}>{d.workTitle}</h1>
        <p className={st.small}>
          {t('by', { pen: d.penName })} ·{' '}
          {t('meta', {
            genre: tr(`genre.${d.genre}`),
            level: tr(`level.${d.level}`),
            words: f.number(d.words),
            lang: tr(`language.${d.language}`),
          })}
        </p>

        {!d.mine && d.status === 'queued_review' && (
          <form action={takeAction}>
            <input type="hidden" name="submissionId" value={d.submissionId} />
            <TextLink submit>{t('take')}</TextLink>
          </form>
        )}
        {d.lock && (
          <p className={d.lock.warn ? st.warn : st.small} role={d.lock.warn ? 'alert' : undefined}>
            {t(d.lock.warn ? 'lockWarn' : 'lock', { min: d.lock.minutesLeft })}
          </p>
        )}

        <div className={s.split}>
          <div className={s.column}>
            {d.kind === 'typo_fix' ? (
              <p className={st.small}>{t('typoOnly')}</p>
            ) : (
              <h2 className={st.heading}>{t('textTitle')}</h2>
            )}
            <ReviewReader
              submissionId={d.submissionId}
              text={d.text}
              ops={d.kind === 'typo_fix' ? d.diff : null}
              findings={findings}
              passages={d.passages}
              mine={d.mine}
              readEnded={d.readEnded}
              decideHref={href('Y-03', { submissionId: d.submissionId })}
            />
          </div>

          <aside className={s.column} aria-label={t('reportTitle')}>
            <h2 className={st.heading}>{t('reportTitle')}</h2>
            {d.report ? (
              <>
                <p className={st.text}>
                  {t('flagLine')}:{' '}
                  <StatusLabel kind={flagKind(d.report.flag)}>
                    {tr(`flag.${d.report.flag}`)}
                  </StatusLabel>
                </p>
                {d.report.flag === 'unscanned' && <p className={st.warn}>{t('unscannedWarn')}</p>}
                {d.report.note && <p className={st.text}>{d.report.note}</p>}
                {d.report.suggestedLevel && (
                  <p className={st.small}>
                    {t('suggested', { level: tr(`level.${d.report.suggestedLevel}`) })}
                  </p>
                )}
                {d.report.aiLikelihood !== null && (
                  <p className={st.small}>
                    {t('onlyFlag', { pct: Math.round(d.report.aiLikelihood * 100) })}
                  </p>
                )}
                {findings.length === 0 ? (
                  <p className={st.small}>{t('noFindings')}</p>
                ) : (
                  <ul className={s.plain}>
                    {findings.map((x, i) => (
                      // biome-ignore lint/suspicious/noArrayIndexKey: bulgular sıralıdır
                      <li key={i} className={s.finding}>
                        <span>
                          <strong>{tr(`category.${x.category}`)}</strong> ·{' '}
                          {tr(`severity.${x.severity}`)}
                        </span>
                        <span className={st.small}>{x.explanation}</span>
                        {x.match ? (
                          <div className={s.pair}>
                            <blockquote className={s.quote}>
                              <span className={st.small}>{t('similarThis')}</span>
                              <br />
                              {x.excerpt}
                            </blockquote>
                            <blockquote className={s.quote}>
                              <span className={st.small}>
                                {t('similarOther', { title: x.match.title ?? '' })}
                              </span>
                              <br />
                              {x.match.excerpt}
                            </blockquote>
                          </div>
                        ) : (
                          x.excerpt && <blockquote className={s.quote}>{x.excerpt}</blockquote>
                        )}
                      </li>
                    ))}
                  </ul>
                )}
                {d.report.scripture.length > 0 && (
                  <>
                    <h3 className={s.h3}>{t('scriptureTitle')}</h3>
                    <ul className={s.plain}>
                      {d.report.scripture.map((c, i) => (
                        // biome-ignore lint/suspicious/noArrayIndexKey: alıntılar sıralıdır
                        <li key={i} className={s.finding}>
                          <span className={st.small}>{c.ref ?? ''}</span>
                          <blockquote className={s.quote}>{c.quoted}</blockquote>
                          <StatusLabel kind={c.status === 'matched' ? 'green' : 'yellow'}>
                            {t(`scripture_${c.status}`)}
                          </StatusLabel>
                        </li>
                      ))}
                    </ul>
                  </>
                )}
              </>
            ) : (
              <p className={st.warn}>{t('noReport')}</p>
            )}
          </aside>
        </div>

        {d.kind === 'resubmission' && d.diff && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('diffTitle')}</h2>
            <p className={st.small}>{t('diffHint')}</p>
            <Diff ops={d.diff} />
          </section>
        )}

        {d.synopsisNew && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('synopsisTitle')}</h2>
            <p className={st.small}>{t('synopsisHint')}</p>
            <p className={st.text}>{d.workTitle}</p>
            <p className={st.text}>{d.synopsis ?? t('synopsisEmpty')}</p>
          </section>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('infoTitle')}</h2>
          <p className={st.text}>
            {t('aiTitle')}: {d.ai.none ? t('ai_none') : aiParts.join(', ')}
            {d.ai.detail ? ` — ${d.ai.detail}` : ''}
          </p>
          <h3 className={s.h3}>{t('previousTitle')}</h3>
          {d.previousParts.length === 0 ? (
            <p className={st.small}>{t('noPrevious')}</p>
          ) : (
            <ul className={s.plain}>
              {d.previousParts.map((p) => (
                <li key={p.partNo} className={st.small}>
                  {p.partNo}. {p.title ?? ''} · {tAll(`studio.partStatus.${p.status}`)}
                </li>
              ))}
            </ul>
          )}
          <h3 className={s.h3}>{t('historyTitle')}</h3>
          {d.authorHistory.length === 0 ? (
            <p className={st.small}>{t('noHistory')}</p>
          ) : (
            <ul className={s.plain}>
              {d.authorHistory.map((h) => (
                <li key={`${h.workTitle}-${h.partNo}-${h.decidedAt}`} className={st.small}>
                  {h.workTitle}, {h.partNo}. · {tr(`outcome.${h.outcome}`)} · {date(h.decidedAt)}
                </li>
              ))}
            </ul>
          )}
        </section>

        {d.mine && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('actionsTitle')}</h2>
            <details className={s.details}>
              <summary>{t('handoff')}</summary>
              <Form action={handoffAction} submit={t('handoffSubmit')} submitAsLink>
                <input type="hidden" name="submissionId" value={d.submissionId} />
                <TextArea
                  name="reason"
                  label={`${t('handoffReason')} *`}
                  maxLength={500}
                  rows={2}
                />
              </Form>
            </details>
            <details className={s.details}>
              <summary>{t('safeguarding')}</summary>
              <Form action={safeguardingAction} submit={t('sgSubmit')} submitAsLink>
                <input type="hidden" name="submissionId" value={d.submissionId} />
                <Select
                  name="concern"
                  label={t('concern')}
                  options={(['abuse', 'self_harm', 'bullying', 'grooming', 'other'] as const).map(
                    (c) => ({ value: c, label: t(`concern_${c}`) }),
                  )}
                />
                <Select
                  name="severity"
                  label={t('severity')}
                  options={(['low', 'medium', 'high', 'urgent'] as const).map((c) => ({
                    value: c,
                    label: t(`sev_${c}`),
                  }))}
                />
                <TextArea name="note" label={`${t('sgNote')} *`} maxLength={1000} rows={3} />
              </Form>
            </details>
          </section>
        )}
        {!d.mine && d.status === 'in_review' && <p className={st.warn}>{t('notYours')}</p>}
      </main>
    </>
  );
}
