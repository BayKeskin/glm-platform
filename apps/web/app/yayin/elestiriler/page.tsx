import { href } from '@qlm/contracts';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { critiqueDecideAction } from '@/lib/actions/phase3';
import { api } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz3.critiqueQueue');
  return { title: t('metaTitle') };
}

/** Y-14 Eleştiri denetimi (G4). Editör yayımlar ya da gerekçeyle reddeder; kendi yazısını göremez. */
export default async function CritiqueQueue() {
  const viewer = await requireViewer();
  const [t, f, q] = await Promise.all([
    getTranslations('faz3.critiqueQueue'),
    getFormatter(),
    api.critiqueQueue(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('back'), href: href('Y-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {q.items.length === 0 && <p className={st.text}>{t('empty')}</p>}
        {q.items.map((c) => (
          <section key={c.id} className={st.section}>
            <h2 className={st.heading}>
              {c.workTitle} · {c.title}
            </h2>
            <p className={st.small}>
              {t('by', {
                critic: c.critic,
                at: c.submittedAt
                  ? f.dateTime(new Date(c.submittedAt), { day: 'numeric', month: 'long' })
                  : '',
              })}
            </p>
            {c.body.split(/\n{2,}/).map((para) => (
              <p key={para.slice(0, 40)} className={st.text}>
                {para}
              </p>
            ))}
            <Form action={critiqueDecideAction.bind(null, c.id)} submit={t('save')} submitAsLink>
              <Group name="decision" legend={`${t('decision')} *`}>
                <Check
                  type="radio"
                  name="decision"
                  value="publish"
                  label={t('publish')}
                  defaultChecked
                />
                <Check type="radio" name="decision" value="reject" label={t('reject')} />
              </Group>
              <TextArea
                name="note"
                label={t('note')}
                help={t('noteHelp')}
                maxLength={1000}
                rows={3}
              />
            </Form>
          </section>
        ))}
      </main>
    </>
  );
}
