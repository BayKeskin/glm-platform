import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  critiqueCreateAction,
  critiqueEditAction,
  critiqueSubmitAction,
} from '@/lib/actions/phase3';
import { api } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz3.critique');
  return { title: t('metaTitle') };
}

const kind = (s: string) =>
  s === 'published'
    ? 'green'
    : s === 'rejected' || s === 'removed'
      ? 'red'
      : s === 'in_review'
        ? 'yellow'
        : ('secondary' as const);

/**
 * S-18 Eleştirmen masası (G4). Eleştirmen görevi olan hesap, sonucu ilan
 * edilmiş tamamlanmış bir eser hakkında yazar ve denetime gönderir; yayımlanan yazı rumuzuyla imzalıdır.
 */
export default async function CritiqueDesk() {
  const viewer = await requireViewer();
  const [t, d] = await Promise.all([getTranslations('faz3.critique'), api.critiqueDesk()]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.text}>{t('lede')}</p>

        <section className={st.section}>
          <h2 className={st.heading}>{t('mine')}</h2>
          {d.mine.length === 0 && <p className={st.text}>{t('none')}</p>}
          {d.mine.map((c) => (
            <article key={c.id} className={st.item}>
              <span className={st.itemMain}>
                {c.workTitle} · {c.title}
              </span>
              <StatusLabel kind={kind(c.status)}>{t(`status_${c.status}`)}</StatusLabel>
              {c.reviewNote && <p className={st.warn}>{t('note', { note: c.reviewNote })}</p>}
              {c.replyBody && <p className={st.small}>{t('reply', { text: c.replyBody })}</p>}
              {(c.status === 'draft' || c.status === 'rejected') && (
                <>
                  <Form
                    action={critiqueEditAction.bind(null, c.id)}
                    submit={t('save')}
                    submitAsLink
                  >
                    <Field
                      name="title"
                      label={`${t('titleField')} *`}
                      defaultValue={c.title}
                      maxLength={200}
                    />
                    <TextArea
                      name="body"
                      label={`${t('body')} *`}
                      defaultValue={c.body}
                      maxLength={20000}
                      rows={12}
                    />
                  </Form>
                  {c.status === 'draft' && (
                    <form action={critiqueSubmitAction}>
                      <input type="hidden" name="id" value={c.id} />
                      <TextLink submit>{t('submit')}</TextLink>
                    </form>
                  )}
                </>
              )}
            </article>
          ))}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('new')}</h2>
          {d.eligible.length === 0 ? (
            <p className={st.text}>{t('noEligible')}</p>
          ) : (
            <Form action={critiqueCreateAction} submit={t('create')}>
              <Select
                name="workId"
                label={`${t('work')} *`}
                options={d.eligible.map((w) => ({
                  value: w.workId,
                  label: `${w.title} · ${w.penName}`,
                }))}
              />
              <Field name="title" label={`${t('titleField')} *`} maxLength={200} />
              <TextArea
                name="body"
                label={`${t('body')} *`}
                help={t('bodyHelp')}
                maxLength={20000}
                rows={12}
              />
            </Form>
          )}
        </section>
      </main>
    </>
  );
}
