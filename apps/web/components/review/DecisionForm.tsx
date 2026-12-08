'use client';
import type { DecisionContext, Outcome } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { useState } from 'react';
import { Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { decideAction } from '@/lib/actions/review';
import s from './review.module.css';

/** Y-03 karar formu: seçilen karara göre ilgili alanlar açılır; zorunlu alan boşsa kayıt yapılmaz. */
export function DecisionForm(props: { ctx: DecisionContext; backHref: string }) {
  const t = useTranslations('review.decide');
  const tOut = useTranslations('review.outcome');
  const tLevel = useTranslations('review.level');
  const [outcome, setOutcome] = useState<Outcome | ''>('');
  const [note, setNote] = useState('');
  const c = props.ctx;
  const needsNote = outcome === 'request_changes' || outcome === 'reject';
  return (
    <Form
      action={decideAction}
      submit={t('submit')}
      secondary={<TextLink href={props.backHref}>{t('cancel')}</TextLink>}
    >
      <input type="hidden" name="submissionId" value={c.submissionId} />
      <fieldset className={s.details}>
        <legend className={s.h3}>{t('decision')}</legend>
        {c.outcomes.map((o) => (
          <label key={o} className={s.cell}>
            <span>
              <input
                type="radio"
                name="outcome"
                value={o}
                checked={outcome === o}
                onChange={() => setOutcome(o)}
              />{' '}
              {tOut(o)}
            </span>
            {outcome === o && <span className={s.small}>{t(`outcomeHint_${o}`)}</span>}
          </label>
        ))}
      </fieldset>
      {outcome === 'reject' && (
        <p className={s.small}>
          {c.willEscalate
            ? t('willEscalate', { n: c.rejectsInSeason + 1 })
            : t('rejects', { n: c.rejectsInSeason })}
        </p>
      )}
      {outcome === 'request_changes' && c.changeRequests > 0 && (
        <p className={s.small}>{t('changeCount', { n: c.changeRequests })}</p>
      )}
      {needsNote && (
        <>
          <Select
            name="reasonCode"
            label={`${t('guideCode')} *`}
            options={[
              { value: '', label: t('pick') },
              ...c.guide.map((g) => ({ value: g.code, label: `${g.code} · ${g.title}` })),
            ]}
          />
          <div className={s.templates}>
            <span className={s.small}>{t('templates')}</span>
            <TextLink
              onClick={() => setNote(t(outcome === 'reject' ? 'tpl_reject' : 'tpl_changes'))}
            >
              {outcome === 'reject' ? t('tpl_reject') : t('tpl_changes')}
            </TextLink>
          </div>
          <label className={s.cell}>
            <span className={s.h3}>{t('noteToAuthor')} *</span>
            <textarea
              name="noteToAuthor"
              value={note}
              onChange={(e) => setNote(e.target.value)}
              rows={5}
              maxLength={2000}
              className={s.area}
            />
          </label>
        </>
      )}
      {outcome === 'change_level' && (
        <>
          <Select
            name="newLevel"
            label={`${t('newLevel')} *`}
            options={[
              { value: '', label: t('pick') },
              ...c.levels
                .filter((l) => l.code !== c.level)
                .map((l) => ({
                  value: l.code,
                  label: `${tLevel(l.code)}${l.open ? '' : ` ${t('levelClosed')}`}`,
                })),
            ]}
          />
          <TextArea name="levelReason" label={`${t('levelReason')} *`} maxLength={1000} />
        </>
      )}
      {outcome === 'escalate' && (
        <>
          <Select
            name="escalateReason"
            label={`${t('escalateReason')} *`}
            options={[
              { value: '', label: t('pick') },
              ...(['religious_dispute', 'borderline', 'repeat_violation', 'other'] as const).map(
                (r) => ({ value: r, label: t(`er_${r}`) }),
              ),
            ]}
          />
          <label className={s.cell}>
            <span>
              <input type="checkbox" name="urgent" /> {t('urgent')}
            </span>
          </label>
          <TextArea name="boardNote" label={`${t('boardNote')} *`} maxLength={2000} />
        </>
      )}
      <TextArea name="internalNote" label={t('internalNote')} maxLength={2000} rows={2} />
    </Form>
  );
}
