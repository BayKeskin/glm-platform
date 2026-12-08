import { type GuideEntry, type GuideSection, href } from '@qlm/contracts';
import { PrimaryButton, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/review/review.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { guideAckAction, guideUpsertAction } from '@/lib/actions/review';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('review.guide');
  return { title: t('metaTitle') };
}

const SECTIONS: GuideSection[] = ['general', 'level', 'scripture', 'sacred_figures', 'decision'];

/** Y-10 Yayın Rehberi: editör, kurul üyesi ve Üstad okur; yetkililer madde ekler. */
export default async function GuidePage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('editor', 'board_member', 'ustad');
  const [t, f, g] = await Promise.all([
    getTranslations('review.guide'),
    getFormatter(),
    api.guide(sp.q || undefined),
  ]);
  const date = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const by = (sec: GuideSection): GuideEntry[] => g.entries.filter((e) => e.section === sec);
  const needAck = g.isEditor && !g.acknowledged;

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        {g.isEditor && <Crumbs items={[{ label: t('toQueue'), href: href('Y-01') }]} />}
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.small}>{t('version', { v: g.version })}</p>
        {g.inSeason && g.canEdit && <p className={st.warn}>{t('inSeason')}</p>}

        {needAck && (
          <>
            <p className={st.warn}>{t('mustAck')}</p>
            <form action={guideAckAction}>
              <PrimaryButton type="submit">{t('ack')}</PrimaryButton>
            </form>
          </>
        )}
        {g.isEditor && g.acknowledged && g.version > 0 && <p className={st.small}>{t('acked')}</p>}

        <form method="get" className={s.filters}>
          <Field name="q" label={t('searchLabel')} defaultValue={sp.q ?? ''} />
          <TextLink submit>{t('searchSubmit')}</TextLink>
        </form>

        {g.entries.length === 0 && <p className={st.text}>{t('none')}</p>}
        {SECTIONS.map((sec) =>
          by(sec).length ? (
            <section key={sec} className={st.section}>
              <h2 className={st.heading}>{t(`section_${sec}`)}</h2>
              {by(sec).map((e) => (
                <article key={e.id} className={s.finding} id={e.code}>
                  <h3 className={s.h3}>
                    {e.code} · {e.title}
                  </h3>
                  <p className={st.text}>{e.body}</p>
                  {e.examples.length > 0 && (
                    <>
                      <span className={st.small}>{t('examples')}</span>
                      <ul className={s.plain}>
                        {e.examples.map((x) => (
                          <li key={x}>
                            <blockquote className={s.quote}>{x}</blockquote>
                          </li>
                        ))}
                      </ul>
                    </>
                  )}
                  <span className={st.small}>
                    {t('effective', { date: date(e.effectiveFrom) })}
                  </span>
                </article>
              ))}
            </section>
          ) : null,
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('historyTitle')}</h2>
          <ul className={s.plain}>
            {g.history.map((h) => (
              <li key={`${h.code}-${h.version}`} className={st.small}>
                {t('historyLine', {
                  code: h.code,
                  title: h.title,
                  v: h.version,
                  date: date(h.effectiveFrom),
                })}
              </li>
            ))}
          </ul>
        </section>

        {g.canEdit && (
          <section className={st.section}>
            <details className={s.details}>
              <summary>{t('editTitle')}</summary>
              <Form action={guideUpsertAction} submit={t('save')} submitAsLink>
                <Field name="code" label={`${t('code')} *`} />
                <Select
                  name="section"
                  label={t('section')}
                  options={SECTIONS.map((x) => ({ value: x, label: t(`section_${x}`) }))}
                />
                <Field name="title" label={`${t('titleField')} *`} maxLength={200} />
                <TextArea name="body" label={`${t('body')} *`} maxLength={8000} rows={6} />
                <TextArea name="examples" label={t('examplesField')} rows={3} />
                <Check name="explanatory" label={t('explanatory')} />
              </Form>
            </details>
          </section>
        )}
      </main>
    </>
  );
}
