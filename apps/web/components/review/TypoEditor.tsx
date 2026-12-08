'use client';
import { changeStats, diffWords } from '@qlm/contracts';
import { useTranslations } from 'next-intl';
import { useMemo, useState } from 'react';
import { Diff } from './Diff';
import s from './review.module.css';

/** S-07 yazım düzeltmesi: yazarın düzenlediği metin ve canlı fark görünümü. Gönderim eşiği sunucuda da denetlenir. */
export function TypoEditor(props: { initial: string; maxPct: number }) {
  const t = useTranslations('studio.typo');
  const [text, setText] = useState(props.initial);
  const ops = useMemo(() => diffWords(props.initial, text), [props.initial, text]);
  const st = useMemo(() => changeStats(ops), [ops]);
  const pct = Math.round(st.ratio * 1000) / 10;
  const changed = ops.some((o) => o.t !== 'same');
  return (
    <div className={s.column}>
      <label className={s.h3} htmlFor="typo-text">
        {t('textLabel')}
      </label>
      <textarea
        id="typo-text"
        name="text"
        value={text}
        onChange={(e) => setText(e.target.value)}
        rows={18}
        className={s.area}
      />
      <h2 className={s.h3}>{t('diffTitle')}</h2>
      <p className={s.small}>{t('diffHint')}</p>
      {changed ? (
        <>
          <Diff ops={ops} />
          <p className={s.small}>{t('stats', { n: st.changed, pct })}</p>
          {pct > props.maxPct && (
            <p className={s.warn} role="alert">
              {t('over')}
            </p>
          )}
        </>
      ) : (
        <p className={s.small}>{t('noChange')}</p>
      )}
    </div>
  );
}
