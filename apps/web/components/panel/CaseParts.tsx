import type { ReviewReport } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import s from '@/components/studio/studio.module.css';

const flagKind = (f: ReviewReport['flag']) =>
  f === 'green' ? 'green' : f === 'yellow' ? 'yellow' : f === 'red' ? 'red' : 'secondary';

/** İlgili metin: boş satırla ayrılan paragraflar. Yazar kimliği yoktur, yalnızca rumuz. */
export async function CaseText({ text }: { text: string | null }) {
  const t = await getTranslations('panel.common');
  if (!text) return null;
  return (
    <section className={s.section}>
      <h2 className={s.heading}>{t('text')}</h2>
      {text.split(/\n{2,}/).map((p) => (
        <p key={p.slice(0, 40) + p.length} className={s.text}>
          {p}
        </p>
      ))}
    </section>
  );
}

/** Tarama raporu özeti: işaret sözcükle, bulgular, benzerlik ve yapay zekâ ihtimali ("yalnızca inceleme işareti"). */
export async function ReportSummary({ report }: { report: ReviewReport | null }) {
  const [t, tr] = await Promise.all([getTranslations('panel.common'), getTranslations('review')]);
  return (
    <section className={s.section}>
      <h2 className={s.heading}>{t('report')}</h2>
      {!report ? (
        <p className={s.warn}>{t('noReport')}</p>
      ) : (
        <>
          <p className={s.actions}>
            <StatusLabel kind={flagKind(report.flag)}>{tr(`flag.${report.flag}`)}</StatusLabel>
            {report.note && <span className={s.small}>{report.note}</span>}
          </p>
          {report.findings.length > 0 && (
            <ul className={s.list}>
              {report.findings.map((f) => (
                <li key={`${f.category}-${f.start}-${f.excerpt.slice(0, 20)}`} className={s.item}>
                  <span className={s.itemMain}>
                    {tr(`category.${f.category}`)} · {tr(`severity.${f.severity}`)}: {f.explanation}
                  </span>
                </li>
              ))}
            </ul>
          )}
          {report.similarityMax !== null && (
            <p className={s.small}>
              {t('similarity', { pct: Math.round(report.similarityMax * 100) })}
            </p>
          )}
          {report.aiLikelihood !== null && (
            <p className={s.small}>
              {t('aiLikelihood', { pct: Math.round(report.aiLikelihood * 100) })}
            </p>
          )}
        </>
      )}
    </section>
  );
}
