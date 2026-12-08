import { href } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { applicationRecuseAction, applicationVerdictAction } from '@/lib/actions/phase2';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.board');
  return { title: t('title') };
}

/**
 * Y-13 Başvuru değerlendirme (B10, B11). Başvuru kurulu üyesi ve dalın Üstadı görüş yazar; diğer görüşler
 * kendi görüşünden sonra açılır. Yeter sayıya ulaşınca karar verilir ve yazara bildirilir.
 */
export default async function BoardScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('applications_board', 'ustad');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('faz2.board'),
    getTranslations('faz2.apply'),
    getFormatter(),
    api.reviewApplications(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: t('toPanel'), href: href('Y-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        <p className={st.small}>{t('lede', { quorum: d.quorum })}</p>
        {d.items.length === 0 && <p className={st.text}>{t('empty')}</p>}
        {d.items.map((a) => (
          <section key={a.id} className={st.section}>
            <h2 className={st.heading}>
              {t('heading', {
                who: a.penName,
                craft: a.craftName,
                target: ta(`rank_${a.targetRank}`),
              })}
              {a.renewal ? ` · ${ta('renewalShort')}` : ''}
            </h2>
            <p className={st.small}>
              {f.dateTime(new Date(a.createdAt), { day: 'numeric', month: 'long' })} ·{' '}
              {t('record', {
                completed: a.history.completedWorks,
                awards: a.history.awards,
                sanctions: a.history.sanctions,
              })}
            </p>
            {a.history.lastYear && (
              <p className={st.small}>
                {t('lastYear', {
                  works: a.history.lastYear.works,
                  completed: a.history.lastYear.completed,
                  sanctions: a.history.lastYear.sanctions,
                })}
              </p>
            )}
            {a.resume && <p className={st.text}>{a.resume}</p>}
            {a.publications.length > 0 && (
              <ul className={s.plain}>
                {a.publications.map((p) => (
                  <li key={`${p.name}-${p.year}`} className={st.small}>
                    {p.name}, {p.place}, {p.year}
                  </li>
                ))}
              </ul>
            )}
            {a.sample && <p className={st.quote}>{a.sample}</p>}
            {a.mineDone ? (
              <ul className={s.plain}>
                {a.opinions.map((o) => (
                  <li key={o.penName} className={st.small}>
                    {o.penName}:{' '}
                    {o.recused ? (
                      t('recused')
                    ) : o.verdict ? (
                      <StatusLabel kind={o.verdict === 'approve' ? 'green' : 'red'}>
                        {t(`verdict_${o.verdict}`)}
                      </StatusLabel>
                    ) : (
                      t('waiting')
                    )}
                    {o.note ? ` ${o.note}` : ''}
                  </li>
                ))}
              </ul>
            ) : (
              <>
                <Form action={applicationVerdictAction} submit={t('save')} submitAsLink>
                  <input type="hidden" name="id" value={a.id} />
                  <Group name="verdict" legend={`${t('verdict')} *`}>
                    <Check
                      type="radio"
                      name="verdict"
                      value="approve"
                      label={t('verdict_approve')}
                    />
                    <Check type="radio" name="verdict" value="reject" label={t('verdict_reject')} />
                  </Group>
                  <TextArea name="note" label={t('note')} help={t('noteHelp')} rows={3} />
                </Form>
                <PostLink action={applicationRecuseAction} fields={{ id: a.id }}>
                  {t('recuse')}
                </PostLink>
              </>
            )}
          </section>
        ))}
      </main>
    </>
  );
}
