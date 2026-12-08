import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { api } from '@/lib/api';
import { categoryLabel } from '@/lib/judging';
import { requireStaff } from '@/lib/review';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('judging.home');
  return { title: t('metaTitle') };
}

const kindOf = {
  not_started: 'secondary',
  in_progress: 'yellow',
  submitted: 'green',
  recusal_pending: 'yellow',
} as const;

/**
 * J-02 Atanan eserler. Beyan imzalanmadan atama görünmez (J-01'e gider). Yalnızca kod, tür, düzey, uzunluk
 * ve durum: yazar adı, rumuz, okur puanı, liste geçmişi ve yorumlar hiçbir yerde yoktur.
 */
export default async function JudgeHomePage() {
  const viewer = await requireStaff('judge');
  const d = await api.judgeHome();
  if (!d.signed) redirect(href('J-01'));
  const [t, tr, f] = await Promise.all([
    getTranslations('judging.home'),
    getTranslations(),
    getFormatter(),
  ]);
  const day = (iso: string) => f.dateTime(new Date(iso), { day: 'numeric', month: 'long' });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs
          items={[
            { label: t('toFinal'), href: href('J-05') },
            { label: t('toDeclaration'), href: href('J-01') },
          ]}
        />
        <h1 className={st.title}>{t('title')}</h1>
        {d.rounds.length === 0 && <p className={st.text}>{t('empty')}</p>}
        {d.rounds.map((r) => (
          <section key={r.roundId} className={st.section}>
            <h2 className={st.heading}>
              {t('roundTitle', { category: categoryLabel(tr, r), stage: t(`stage_${r.stage}`) })}
            </h2>
            <p className={st.small}>
              {r.closesAt ? t('closes', { at: day(r.closesAt) }) : t('noClose')}
              {r.readOnly ? ` · ${t('readOnly')}` : ''}
            </p>
            <p className={st.text}>
              {t('progress', { total: r.total, submitted: r.submitted, inProgress: r.inProgress })}
            </p>
            <table className={st.table}>
              <thead>
                <tr>
                  <th scope="col">{t('code')}</th>
                  <th scope="col">{t('category')}</th>
                  <th scope="col">{t('length')}</th>
                  <th scope="col">{t('state')}</th>
                </tr>
              </thead>
              <tbody>
                {r.items.map((i) => (
                  <tr key={i.blindCode}>
                    <td>
                      <TextLink href={href('J-03', { blindCode: i.blindCode })}>
                        {i.blindCode}
                      </TextLink>
                    </td>
                    <td>{categoryLabel(tr, r)}</td>
                    <td>{t('size', { parts: i.parts, words: i.words })}</td>
                    <td>
                      <StatusLabel kind={kindOf[i.state]}>{t(`state_${i.state}`)}</StatusLabel>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </section>
        ))}
        <p className={st.small}>{t('blindNote')}</p>
      </main>
    </>
  );
}
