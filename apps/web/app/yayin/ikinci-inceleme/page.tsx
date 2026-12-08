import { type Doc, href } from '@qlm/contracts';
import { Prose, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { secondReviewAction, secondSampleAction } from '@/lib/actions/phase2';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.second');
  return { title: t('title') };
}

/**
 * Y-09 İkinci inceleme (C8). Kaldırma kararlarının tamamı ve haftalık örneklem ikinci editöre gider. İlk
 * editörün kararı, ikinci editör kendi kararını kaydedene kadar gösterilmez; uyuşmazlık kurula gider.
 */
export default async function SecondReviewScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('editor', 'coordinator');
  const [t, tr, f, d] = await Promise.all([
    getTranslations('faz2.second'),
    getTranslations('review.queue'),
    getFormatter(),
    api.secondReviews(sp.id),
  ]);
  const c = d.current;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: tr('title'), href: href('Y-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        <p className={st.small}>{t('lede')}</p>

        {c ? (
          <section className={st.section}>
            <h2 className={st.heading}>{t('partTitle', { title: c.workTitle, no: c.partNo })}</h2>
            <Prose doc={c.text as Doc} dir="ltr" />
            {c.result ? (
              <div className={s.stack}>
                <p className={st.text}>
                  {t('mine', { outcome: t(`outcome_${c.result.mine}`) })}{' '}
                  {t('first', { outcome: c.result.first })}{' '}
                  <StatusLabel kind={c.result.agrees ? 'green' : 'yellow'}>
                    {c.result.agrees ? t('agrees') : t('disagrees')}
                  </StatusLabel>
                </p>
                {c.result.firstNote && <p className={st.small}>{c.result.firstNote}</p>}
                {c.result.boardCaseOpened && <p className={st.small}>{t('boardOpened')}</p>}
              </div>
            ) : (
              <Form action={secondReviewAction} submit={t('save')}>
                <input type="hidden" name="id" value={c.id} />
                <Group name="outcome" legend={`${t('outcome')} *`}>
                  {(['publish', 'request_changes', 'reject'] as const).map((o) => (
                    <Check
                      key={o}
                      type="radio"
                      name="outcome"
                      value={o}
                      label={t(`outcome_${o}`)}
                    />
                  ))}
                </Group>
                <TextArea name="note" label={t('note')} rows={3} />
              </Form>
            )}
            <p className={st.small}>
              <TextLink href={href('Y-09')}>{t('back')}</TextLink>
            </p>
          </section>
        ) : (
          <section className={st.section}>
            {d.items.length === 0 ? (
              <p className={st.text}>{t('empty')}</p>
            ) : (
              <ul className={s.plain}>
                {d.items.map((i) => (
                  <li key={i.id} className={s.item}>
                    <TextLink href={`${href('Y-09')}?id=${i.id}`}>
                      {t('partTitle', { title: i.workTitle, no: i.partNo })}
                    </TextLink>
                    <span className={st.small}>
                      {t(`origin_${i.origin}`)} ·{' '}
                      {f.dateTime(new Date(i.sampledAt), { day: 'numeric', month: 'long' })}
                      {i.mine ? ` · ${t('assignedToMe')}` : ''}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        {d.editors && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('editorsTitle')}</h2>
            <ul className={s.plain}>
              {d.editors.map((e) => (
                <li key={e.penName} className={st.small}>
                  {t('editorLine', { who: e.penName, reviewed: e.reviewed, off: e.disagreements })}
                </li>
              ))}
            </ul>
            <PostLink action={secondSampleAction} fields={{}}>
              {t('sample')}
            </PostLink>
          </section>
        )}
      </main>
    </>
  );
}
