'use client';
import {
  type CriteriaWeights,
  type Criterion,
  criteria,
  RATIONALE_MIN,
  type ScoreDraftBody,
  weightedTotal,
} from '@qlm/contracts';
import { PrimaryButton, TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { useActionState, useState } from 'react';
import f from '@/components/forms/forms.module.css';
import { scoreAction } from '@/lib/actions/judging';
import s from './judging.module.css';

/**
 * J-03 puanlama formu: beş ölçüt (0-100), ağırlıklı toplam canlı; doğruluk hatası işaretlenince açıklama ve
 * "eser ödül alamayacak" uyarısı. "Taslağı kaydet" ikincil, "Puanı gönder" ekranın tek asıl eylemi.
 */
export function ScoreForm(props: {
  code: string;
  stage: 'preliminary' | 'final';
  weights: CriteriaWeights;
  values: ScoreDraftBody | null;
  readOnly: boolean;
}) {
  const t = useTranslations('judging.score');
  const [state, run] = useActionState(scoreAction, null);
  const v = props.values;
  const [scores, setScores] = useState<Partial<Record<Criterion, number>>>(() =>
    Object.fromEntries(
      criteria.filter((c) => typeof v?.[c] === 'number').map((c) => [c, v?.[c] as number]),
    ),
  );
  const [error, setError] = useState(!!v?.seriousAccuracyError);
  const entered = criteria.filter((c) => typeof scores[c] === 'number').length;
  const total = weightedTotal(scores, props.weights);
  const err = state?.fields ?? {};
  const val = (k: string, d: unknown) => state?.values?.[k] ?? (d == null ? '' : String(d));

  return (
    <form action={run} className={f.form} noValidate>
      {state?.message && (
        <p role="alert" className={f.alert}>
          {state.message}
        </p>
      )}
      <input type="hidden" name="code" value={props.code} />
      <input type="hidden" name="asama" value={props.stage === 'final' ? 'final' : ''} />
      <fieldset className={s.fieldset} disabled={props.readOnly}>
        <legend className={s.legend}>{t('title')}</legend>
        {criteria.map((c) => (
          <div key={c} className={f.field}>
            <label className={f.label} htmlFor={`sc-${c}`}>
              {t(`c_${c}`)} * · {t('weight', { pct: Math.round(props.weights[c] * 100) })}
            </label>
            <input
              id={`sc-${c}`}
              className={f.input}
              name={c}
              type="number"
              inputMode="numeric"
              min={0}
              max={100}
              step={0.5}
              required
              defaultValue={val(c, v?.[c])}
              aria-describedby={`sc-${c}-h`}
              onChange={(e) => {
                const n = e.currentTarget.value === '' ? undefined : Number(e.currentTarget.value);
                setScores((x) => ({ ...x, [c]: n }));
              }}
            />
            <p id={`sc-${c}-h`} className={f.help}>
              {err[c] ? t('rangeError') : t(`h_${c}`)}
            </p>
          </div>
        ))}
        <p className={s.total} aria-live="polite">
          {entered === criteria.length
            ? t('total', { total: total.toLocaleString('tr') })
            : t('totalPartial', { total: total.toLocaleString('tr'), n: entered })}
        </p>
        <label className={f.check}>
          <input
            type="checkbox"
            name="seriousAccuracyError"
            defaultChecked={!!v?.seriousAccuracyError}
            onChange={(e) => setError(e.currentTarget.checked)}
          />
          <span>{t('accuracyError')}</span>
        </label>
        {error && (
          <>
            <p className={s.warn}>{t('accuracyWarning')}</p>
            <div className={f.field}>
              <label className={f.label} htmlFor="sc-note">
                {t('accuracyNote')} *
              </label>
              <textarea
                id="sc-note"
                className={f.input}
                name="accuracyErrorNote"
                rows={3}
                maxLength={2000}
                defaultValue={val('accuracyErrorNote', v?.accuracyErrorNote)}
              />
              {err.accuracyErrorNote && <p className={f.error}>{t('accuracyNoteError')}</p>}
            </div>
          </>
        )}
        <div className={f.field}>
          <label className={f.label} htmlFor="sc-rationale">
            {t('rationale')} *
          </label>
          <textarea
            id="sc-rationale"
            className={f.input}
            name="rationale"
            rows={4}
            maxLength={2000}
            defaultValue={val('rationale', v?.rationale)}
            aria-describedby="sc-rationale-h"
          />
          <p id="sc-rationale-h" className={err.rationale ? f.error : f.help}>
            {t('rationaleHelp', { n: RATIONALE_MIN })}
          </p>
        </div>
        <label className={f.check}>
          <input type="checkbox" name="shareWithAuthor" defaultChecked={!!v?.shareWithAuthor} />
          <span>{t('share')}</span>
        </label>
        {props.stage === 'final' && (
          <div className={f.field}>
            <label className={f.label} htmlFor="sc-committee">
              {t('committeeNote')}
            </label>
            <textarea
              id="sc-committee"
              className={f.input}
              name="committeeNote"
              rows={3}
              maxLength={2000}
              defaultValue={val('committeeNote', v?.committeeNote)}
            />
          </div>
        )}
      </fieldset>
      {!props.readOnly && (
        <div className={f.actions}>
          <PrimaryButton type="submit">{t('submit')}</PrimaryButton>
          <TextLink submit name="intent" value="draft">
            {t('draft')}
          </TextLink>
        </div>
      )}
      <p className={f.help}>{t('lockNote')}</p>
    </form>
  );
}
