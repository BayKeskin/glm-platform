import { type Doc, href } from '@qlm/contracts';
import { Prose, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/judging/judging.module.css';
import { ScoreForm } from '@/components/judging/ScoreForm';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { api, orNotFound } from '@/lib/api';
import { categoryLabel } from '@/lib/judging';
import { requireStaff } from '@/lib/review';

type Props = {
  params: Promise<{ blindCode: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { blindCode } = await params;
  const t = await getTranslations('judging.work');
  return { title: t('metaTitle', { code: decodeURIComponent(blindCode) }) };
}

/**
 * J-03 Eser okuma ve puanlama. Metin kör: yalnızca kod ve eserin kendi başlığı; yazar, rumuz, okur puanı ve
 * yorumlar yoktur. Kaynak doğrulaması yalnızca sayı olarak. Puan gönderilince kilitlenir.
 */
export default async function JudgeWorkPage({ params, searchParams }: Props) {
  const [{ blindCode }, sp] = await Promise.all([params, searchParams]);
  const viewer = await requireStaff('judge');
  const code = decodeURIComponent(blindCode);
  const asama = sp.asama === 'final' ? 'final' : undefined;
  const [t, tr, f, w] = await Promise.all([
    getTranslations('judging.work'),
    getTranslations(),
    getFormatter(),
    orNotFound(api.judgeWork(code, asama)),
  ]);
  const back = w.stage === 'final' ? href('J-05') : href('J-02');
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs
          items={[{ label: w.stage === 'final' ? t('toFinal') : t('toWorks'), href: back }]}
        />
        <p className={st.small}>
          {t('meta', { code: w.blindCode, category: categoryLabel(tr, w) })}
          {w.closesAt &&
            ` · ${t('closes', { at: f.dateTime(new Date(w.closesAt), { day: 'numeric', month: 'long' }) })}`}
        </p>
        <h1 className={st.title}>{w.title}</h1>
        {sp.kaydedildi && <p className={st.warn}>{t('saved')}</p>}
        {w.state === 'submitted' && w.submittedAt && (
          <p>
            <StatusLabel kind="green">
              {t('submitted', {
                at: f.dateTime(new Date(w.submittedAt), { day: 'numeric', month: 'long' }),
              })}
            </StatusLabel>
          </p>
        )}
        {w.state === 'recusal_pending' && (
          <p>
            <StatusLabel kind="yellow">{t('recusalPending')}</StatusLabel>
          </p>
        )}
        <div className={s.split}>
          <article>
            {w.parts.map((p) => (
              <section key={p.partNo}>
                {w.parts.length > 1 && (
                  <h2 className={s.partTitle}>
                    {p.title
                      ? t('part', { n: p.partNo, title: p.title })
                      : t('partNo', { n: p.partNo })}
                  </h2>
                )}
                <Prose doc={p.body as Doc} dir="ltr" />
              </section>
            ))}
            <section className={st.section}>
              <h2 className={st.heading}>{t('citationsTitle')}</h2>
              <p className={st.text}>
                {w.citations.total === 0
                  ? t('noCitations')
                  : t('citations', { total: w.citations.total, matched: w.citations.matched })}
              </p>
            </section>
          </article>
          <aside className={s.aside}>
            <ScoreForm
              code={w.blindCode}
              stage={w.stage}
              weights={w.weights}
              values={w.values}
              readOnly={w.readOnly || w.state === 'submitted' || w.state === 'recusal_pending'}
            />
            {w.stage === 'preliminary' && w.state !== 'recusal_pending' && !w.readOnly && (
              <p className={st.small}>
                <TextLink href={href('J-04', { blindCode: w.blindCode })}>{t('recuse')}</TextLink>
              </p>
            )}
          </aside>
        </div>
      </main>
    </>
  );
}
