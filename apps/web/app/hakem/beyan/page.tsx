import { ConflictReason, href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { declarationSignAction } from '@/lib/actions/judging';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('judging.declaration');
  return { title: t('metaTitle') };
}

/** Beş beyan satırı; sabit kimlikler (sıra değişmez). */
const ROWS = [0, 1, 2, 3, 4] as const;

/**
 * J-01 Çıkar çatışması beyanı. Tanınan katılımcılar rumuzla aranır ve nedeniyle yazılır; "başka çatışmam yok" ve
 * gizlilik taahhüdü zorunludur. İmzalanmadan atama görünmez. Beyan sezon içinde yenilenebilir (çatışma eklenir).
 */
export default async function DeclarationPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('judge');
  const [t, f, d] = await Promise.all([
    getTranslations('judging.declaration'),
    getFormatter(),
    api.judgeDeclaration(),
  ]);
  const q = (sp.q ?? '').trim();
  const found = q.length >= 2 ? (await api.judgeDeclarationSearch(q)).items : [];
  const pct = (n: number) => `%${Math.round(n * 100)}`;
  const reasons = ConflictReason.options.map((r) => ({ value: r, label: t(`reason_${r}`) }));
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        {d.signedAt && <Crumbs items={[{ label: t('toWorks'), href: href('J-02') }]} />}
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.lede}>{t('lede')}</p>
        {d.signedAt && (
          <p className={st.warn}>
            {t('signed', {
              at: f.dateTime(new Date(d.signedAt), {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
              }),
            })}
          </p>
        )}
        <section className={st.section}>
          <h2 className={st.heading}>{t('ethicsTitle')}</h2>
          <p className={st.text}>{t('ethics')}</p>
        </section>
        <section className={st.section}>
          <h2 className={st.heading}>{t('criteriaTitle')}</h2>
          <p className={st.text}>
            {t('criteria', {
              themeFit: pct(d.weights.themeFit),
              accuracy: pct(d.weights.accuracy),
              literaryValue: pct(d.weights.literaryValue),
              originality: pct(d.weights.originality),
              readerImpact: pct(d.weights.readerImpact),
            })}
          </p>
        </section>
        <section className={st.section}>
          <h2 className={st.heading}>{t('knownTitle')}</h2>
          {d.conflicts.length > 0 && (
            <ul className={st.list}>
              {d.conflicts.map((c) => (
                <li key={c.penName} className={st.item}>
                  <span className={st.itemMain}>{c.penName}</span>
                  <span className={st.small}>{t(`reason_${c.reason}`)}</span>
                </li>
              ))}
            </ul>
          )}
          <form method="get" className={st.actions}>
            <label className={st.small}>
              {t('search')}
              <input name="q" defaultValue={q} minLength={2} maxLength={60} />
            </label>
            <TextLink submit>{t('searchGo')}</TextLink>
          </form>
          {q.length >= 2 && (
            <p className={st.small}>
              {found.length
                ? t('found', { names: found.map((x) => x.penName).join(', ') })
                : t('notFound')}
            </p>
          )}
        </section>
        <Form action={declarationSignAction} submit={t('sign')}>
          {ROWS.map((i) => (
            <div key={`pen_${i}`} className={st.actions}>
              <Field
                name={`pen_${i}`}
                label={t('penName', { n: i + 1 })}
                defaultValue={i === 0 && found.length === 1 ? found[0]?.penName : undefined}
                maxLength={60}
              />
              <Select name={`reason_${i}`} label={`${t('reason')} *`} options={reasons} />
            </div>
          ))}
          <Check name="noOtherConflict" label={`${t('noOther')} *`} />
          <Check name="confidentiality" label={`${t('confidential')} *`} />
        </Form>
        <p className={st.small}>{t('note')}</p>
      </main>
    </>
  );
}
