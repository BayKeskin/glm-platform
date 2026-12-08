'use client';
import {
  countWords,
  type GenreCode,
  href,
  type LevelCode,
  type WizardOptions,
} from '@qlm/contracts';
import { PrimaryButton, TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { useActionState, useEffect, useState } from 'react';
import { createWorkAction } from '@/lib/actions/studio';
import f from '../forms/forms.module.css';
import s from './studio.module.css';

type V = {
  section: string;
  genre: string;
  level: string;
  language: string;
  title: string;
  synopsis: string;
  estimatedParts: string;
  pace: string;
  aiSpellcheck: boolean;
  aiIdeation: boolean;
  aiOther: boolean;
  aiGenerated: boolean;
  aiDetail: string;
  priorAward: 'no' | 'yes';
  originalConfirmed: boolean;
  licenseConsent: boolean;
  rulesConsent: boolean;
  questionReuse: boolean;
  noncompeting: boolean;
};

const EMPTY: V = {
  section: '',
  genre: '',
  level: '',
  language: '',
  title: '',
  synopsis: '',
  estimatedParts: '',
  pace: 'daily',
  aiSpellcheck: false,
  aiIdeation: false,
  aiOther: false,
  aiGenerated: false,
  aiDetail: '',
  priorAward: 'no',
  originalConfirmed: false,
  licenseConsent: false,
  rulesConsent: false,
  questionReuse: false,
  noncompeting: false,
};
const STEPS = [
  'section',
  'genre',
  'level',
  'language',
  'details',
  'declarations',
  'permissions',
] as const;
const FIELD_STEP: Record<string, number> = {
  section: 0,
  genre: 1,
  level: 2,
  language: 3,
  title: 4,
  synopsis: 4,
  estimatedParts: 4,
  pace: 4,
  aiGenerated: 5,
  aiOther: 5,
  aiDetail: 5,
  originalConfirmed: 5,
  priorAward: 5,
  licenseConsent: 6,
  rulesConsent: 6,
  noncompeting: 6,
};
const STORE = 'qlm.studio.sihirbaz';

/** S-02 Eser başlatma sihirbazı: yedi adım, her adımda tek karar. Taslak bu cihazda saklanır. */
export function Wizard({ options }: { options: WizardOptions }) {
  const t = useTranslations('studio.wizard');
  const tl = useTranslations('level');
  const ts = useTranslations('section');
  const tg = useTranslations('studio.genre');
  const [state, run] = useActionState(createWorkAction, null);
  const [v, setV] = useState<V>({ ...EMPTY, language: options.languages[0]?.code ?? 'tr' });
  const [step, setStep] = useState(0);
  const [local, setLocal] = useState<Record<string, string>>({});
  const [saved, setSaved] = useState(false);

  useEffect(() => {
    try {
      const raw = localStorage.getItem(STORE);
      if (raw) setV((cur) => ({ ...cur, ...JSON.parse(raw) }));
    } catch {
      /* saklı taslak okunamazsa boş başlanır */
    }
  }, []);
  // Sunucu bir alanı reddettiyse o alanın adımına dön.
  useEffect(() => {
    const first = Object.keys(state?.fields ?? {})
      .map((k) => FIELD_STEP[k])
      .filter((n): n is number => n !== undefined)
      .sort()[0];
    if (first !== undefined) setStep(first);
  }, [state]);

  const season = options.season;
  const nc = options.accountNoncompeting || !season;
  /** Seçilen birleşim için açık kategori var mı. Program dışıysa kısıt yoktur. */
  const open = (g?: string, l?: string, sec?: string, lang?: string) =>
    nc ||
    options.openCategories.some(
      (c) =>
        (!g || c.genre === g) &&
        (!l || c.level === l) &&
        (!sec || c.section === sec) &&
        (!lang || c.language === lang),
    );
  const genre = options.genres.find((g) => g.code === v.genre);
  const set = <K extends keyof V>(k: K, val: V[K]) => {
    setSaved(false);
    setV((cur) => ({ ...cur, [k]: val }));
  };
  const serverErr = state?.fields ?? {};
  const err = (k: string) => local[k] ?? serverErr[k];

  const needs: Record<number, (keyof V)[]> = {
    0: ['section'],
    1: ['genre'],
    2: ['level'],
    3: ['language'],
    4: genre?.serial ? ['title', 'synopsis', 'estimatedParts'] : ['title', 'synopsis'],
  };
  const next = () => {
    const miss: Record<string, string> = {};
    for (const k of needs[step] ?? []) if (!String(v[k]).trim()) miss[k] = t('required');
    if (step === 4 && countWords(v.synopsis) > options.descriptionMaxWords)
      miss.synopsis = t('synopsisTooLong', { max: options.descriptionMaxWords });
    setLocal(miss);
    if (!Object.keys(miss).length) setStep((n) => Math.min(n + 1, STEPS.length - 1));
  };
  const forcedNc =
    nc ||
    v.priorAward === 'yes' ||
    (genre ? (genre.serial ? options.limits.serialFull : options.limits.singleFull) : false);
  const synWords = countWords(v.synopsis);
  const last = step === STEPS.length - 1;

  const choice = (
    name: keyof V,
    value: string,
    label: string,
    o: { disabled?: boolean; note?: string; extra?: React.ReactNode } = {},
  ) => (
    <div className={s.choice} key={value}>
      <label className={s.choiceHead}>
        <input
          type="radio"
          name={name}
          value={value}
          checked={v[name] === value}
          disabled={o.disabled}
          onChange={() => set(name, value as never)}
        />
        <span>{label}</span>
      </label>
      {o.note && <p className={s.choiceNote}>{o.note}</p>}
      {o.extra}
    </div>
  );

  return (
    <form action={run} className={f.form} noValidate>
      <p className={s.small} aria-live="polite">
        {t('stepOf', { n: step + 1, total: STEPS.length })} · {t(`stepName_${STEPS[step]}`)}
      </p>
      {state?.message && (
        <p role="alert" className={f.alert}>
          {state.message}
        </p>
      )}

      {/* 1. Bölüm */}
      <fieldset className={s.step} hidden={step !== 0}>
        <legend className={f.label}>{t('q_section')}</legend>
        <p className={s.text}>{t('d_section')}</p>
        {options.sections.map((sec) =>
          choice('section', sec.code, ts(sec.code), {
            disabled: !sec.open,
            note: sec.reason ? t(`section_${sec.reason}`) : t(`sectionDesc_${sec.code}`),
            extra:
              sec.reason === 'no_acceptance' ? (
                <span className={s.choiceNote}>
                  <TextLink href={href('S-12')}>{t('apply')}</TextLink>
                </span>
              ) : undefined,
          }),
        )}
        {err('section') && <p className={f.error}>{err('section')}</p>}
      </fieldset>

      {/* 2. Tür */}
      <fieldset className={s.step} hidden={step !== 1}>
        <legend className={f.label}>{t('q_genre')}</legend>
        <p className={s.text}>{t('d_genre')}</p>
        {options.genres.map((g) => {
          const closed = !open(g.code, undefined, v.section);
          const rule = g.serial
            ? t('genreRule_serial', { min: g.minPartWords ?? 0 })
            : g.maxLines
              ? t('genreRule_poem', { lines: g.maxLines, pieces: g.maxPieces ?? 0 })
              : t('genreRule_words', { min: g.minWords ?? 0, max: g.maxWords ?? 0 });
          return choice('genre', g.code, tg(g.code), {
            disabled: closed,
            note: closed ? t('closedYear') : rule,
          });
        })}
        {err('genre') && <p className={f.error}>{err('genre')}</p>}
      </fieldset>

      {/* 3. Düzey */}
      <fieldset className={s.step} hidden={step !== 2}>
        <legend className={f.label}>{t('q_level')}</legend>
        <p className={s.text}>{t('d_level')}</p>
        {options.levels.map((l) => {
          const closed = !open(v.genre || undefined, l.code, v.section);
          return choice('level', l.code, tl(l.code), {
            disabled: !l.allowed || closed,
            note: !l.allowed
              ? t('levelAge')
              : closed
                ? t('closedYear')
                : (l.contentRules ?? t(`levelRule_${l.code}`)),
          });
        })}
        {err('level') && <p className={f.error}>{err('level')}</p>}
      </fieldset>

      {/* 4. Dil */}
      <fieldset className={s.step} hidden={step !== 3}>
        <legend className={f.label}>{t('q_language')}</legend>
        <p className={s.text}>{t('d_language')}</p>
        {options.languages.map((l) =>
          choice('language', l.code, l.name, {
            disabled: !open(
              v.genre || undefined,
              (v.level as LevelCode) || undefined,
              v.section,
              l.code,
            ),
            note: !open(
              v.genre || undefined,
              (v.level as LevelCode) || undefined,
              v.section,
              l.code,
            )
              ? t('closedYear')
              : undefined,
          }),
        )}
        {err('language') && <p className={f.error}>{err('language')}</p>}
      </fieldset>

      {/* 5. Ad, tanıtım, bölüm sayısı, sıklık */}
      <fieldset className={s.step} hidden={step !== 4}>
        <legend className={f.label}>{t('q_details')}</legend>
        <div className={f.field}>
          <label htmlFor="w-title" className={f.label}>
            {t('titleField')} *
          </label>
          <input
            id="w-title"
            name="title"
            className={f.input}
            maxLength={options.titleMaxLength}
            value={v.title}
            onChange={(e) => set('title', e.target.value)}
          />
          <p className={s.counter}>
            {t('titleCount', { n: v.title.length, max: options.titleMaxLength })}
          </p>
          {err('title') && <p className={f.error}>{err('title')}</p>}
        </div>
        <div className={f.field}>
          <label htmlFor="w-syn" className={f.label}>
            {t('synopsis')} *
          </label>
          <textarea
            id="w-syn"
            name="synopsis"
            rows={4}
            className={f.area}
            value={v.synopsis}
            onChange={(e) => set('synopsis', e.target.value)}
          />
          <p className={s.counter} aria-live="polite">
            {t('wordCount', { n: synWords, max: options.descriptionMaxWords })}
          </p>
          {err('synopsis') && <p className={f.error}>{err('synopsis')}</p>}
        </div>
        {genre?.serial && (
          <div className={f.field}>
            <label htmlFor="w-parts" className={f.label}>
              {t('estimatedParts')} *
            </label>
            <input
              id="w-parts"
              name="estimatedParts"
              type="number"
              inputMode="numeric"
              min={1}
              max={60}
              className={f.input}
              value={v.estimatedParts}
              onChange={(e) => set('estimatedParts', e.target.value)}
            />
            {err('estimatedParts') && <p className={f.error}>{err('estimatedParts')}</p>}
          </div>
        )}
        {genre?.serial && options.paceChoice && (
          <>
            <p className={f.label}>{t('pace')}</p>
            {choice('pace', 'daily', t('pace_daily'), { note: t('pace_dailyNote') })}
            {choice('pace', 'alternate', t('pace_alternate'), { note: t('pace_alternateNote') })}
          </>
        )}
        {genre?.serial && options.weeklyLimit !== null && (
          <p className={s.small}>{t('weeklyLimit', { n: options.weeklyLimit })}</p>
        )}
      </fieldset>

      {/* 6. Beyanlar */}
      <fieldset className={s.step} hidden={step !== 5}>
        <legend className={f.label}>{t('q_declarations')}</legend>
        <p className={s.text}>{t('d_ai')}</p>
        {(['aiSpellcheck', 'aiIdeation', 'aiOther', 'aiGenerated'] as const).map((k) => (
          <label key={k} className={f.check}>
            <input
              type="checkbox"
              name={k}
              checked={v[k]}
              onChange={(e) => set(k, e.target.checked)}
            />
            <span>{t(`ai_${k}`)}</span>
          </label>
        ))}
        {err('aiGenerated') && <p className={f.error}>{err('aiGenerated')}</p>}
        {v.aiOther && (
          <div className={f.field}>
            <label htmlFor="w-ai" className={f.label}>
              {t('aiDetail')} *
            </label>
            <textarea
              id="w-ai"
              name="aiDetail"
              rows={3}
              className={f.area}
              value={v.aiDetail}
              onChange={(e) => set('aiDetail', e.target.value)}
            />
            {err('aiDetail') && <p className={f.error}>{err('aiDetail')}</p>}
          </div>
        )}
        <p className={f.label}>{t('award')}</p>
        {choice('priorAward', 'no', t('award_no'))}
        {choice('priorAward', 'yes', t('award_yes'), { note: t('award_yesNote') })}
        <label className={f.check}>
          <input
            type="checkbox"
            name="originalConfirmed"
            checked={v.originalConfirmed}
            onChange={(e) => set('originalConfirmed', e.target.checked)}
          />
          <span>{t('original')} *</span>
        </label>
        {err('originalConfirmed') && <p className={f.error}>{err('originalConfirmed')}</p>}
      </fieldset>

      {/* 7. İzinler */}
      <fieldset className={s.step} hidden={step !== 6}>
        <legend className={f.label}>{t('q_permissions')}</legend>
        <p className={s.text}>{t('d_permissions')}</p>
        <label className={f.check}>
          <input
            type="checkbox"
            name="licenseConsent"
            checked={v.licenseConsent}
            onChange={(e) => set('licenseConsent', e.target.checked)}
          />
          <span>{t('license')} *</span>
        </label>
        {err('licenseConsent') && <p className={f.error}>{err('licenseConsent')}</p>}
        <label className={f.check}>
          <input
            type="checkbox"
            name="rulesConsent"
            checked={v.rulesConsent}
            onChange={(e) => set('rulesConsent', e.target.checked)}
          />
          <span>{t('rules')} *</span>
        </label>
        {err('rulesConsent') && <p className={f.error}>{err('rulesConsent')}</p>}
        {v.genre === 'question' && (
          <label className={f.check}>
            <input
              type="checkbox"
              name="questionReuse"
              checked={v.questionReuse}
              onChange={(e) => set('questionReuse', e.target.checked)}
            />
            <span>{t('questionReuse')}</span>
          </label>
        )}
        {forcedNc ? (
          <>
            <input type="hidden" name="noncompeting" value="on" />
            <p className={s.warn}>
              {options.accountNoncompeting
                ? t('nc_account')
                : !season
                  ? t('nc_outOfProgram')
                  : v.priorAward === 'yes'
                    ? t('nc_award')
                    : t('nc_limit')}
            </p>
          </>
        ) : (
          <label className={f.check}>
            <input
              type="checkbox"
              name="noncompeting"
              checked={v.noncompeting}
              onChange={(e) => set('noncompeting', e.target.checked)}
            />
            <span>{t('nc_choose')}</span>
          </label>
        )}
        {err('noncompeting') && <p className={f.error}>{err('noncompeting')}</p>}
      </fieldset>

      <div className={f.actions}>
        {last ? (
          <PrimaryButton type="submit">{t('create')}</PrimaryButton>
        ) : (
          <PrimaryButton onClick={next}>{t('next')}</PrimaryButton>
        )}
        {step > 0 ? (
          <TextLink onClick={() => setStep((n) => n - 1)}>{t('back')}</TextLink>
        ) : (
          <TextLink href={href('S-01')}>{t('cancel')}</TextLink>
        )}
        <TextLink
          onClick={() => {
            localStorage.setItem(STORE, JSON.stringify(v));
            setSaved(true);
          }}
        >
          {t('saveDraft')}
        </TextLink>
      </div>
      {saved && (
        <p className={s.small} role="status">
          {t('draftSaved')}
        </p>
      )}
    </form>
  );
}

export type { GenreCode };
