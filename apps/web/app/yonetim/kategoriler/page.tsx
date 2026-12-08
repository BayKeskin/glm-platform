import { href } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { Check, Field, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { categoryCreateAction, categorySaveAction } from '@/lib/actions/admin';
import { pickSeason, requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.categories');
  return { title: t('metaTitle') };
}

const GENRES = ['story', 'essay', 'poem', 'letter', 'question'] as const;
const LEVELS = ['primary', 'middle', 'high', 'adult'] as const;
const SECTIONS = ['authors', 'everyone', 'little_pens'] as const;

/** K-04 Kategoriler: tür, düzey, bölüm ve dil; açık/kapalı, ağırlıklar ve uzman editör durumu. */
export default async function CategoriesPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad');
  const { page, id } = await pickSeason(sp.sezon);
  const [t, ta, tr] = await Promise.all([
    getTranslations('admin.categories'),
    getTranslations('admin'),
    getTranslations('review'),
  ]);
  const data = id ? await api.adminCategories(id) : null;
  const preStart = !!data && ['draft', 'announced'].includes(data.seasonStatus);

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        <SeasonPicker path={href('K-04')} seasons={page.seasons} selected={id} />
        {!data || !id ? (
          <p className={st.text}>{ta('noSeason')}</p>
        ) : (
          <>
            {!preStart && <p className={st.small}>{t('locked')}</p>}
            {data.items.length === 0 && <p className={st.text}>{t('none')}</p>}
            <ul className={s.plain}>
              {data.items.map((c) => (
                <li key={c.id} className={s.item}>
                  <h2 className={st.heading}>
                    {tr(`genre.${c.genreCode}`)} · {tr(`level.${c.levelCode}`)} ·{' '}
                    {t(`section_${c.section}`)} · {tr(`language.${c.languageCode}`)}{' '}
                    <StatusLabel kind={c.isOpen ? 'green' : 'secondary'}>
                      {c.isOpen ? t('open') : t('closed')}
                    </StatusLabel>
                  </h2>
                  <p className={st.text}>
                    {t('counts', { works: c.workCount, editors: c.editorCount })}
                    {c.missing.map((m) => (
                      <span key={m}>
                        {' '}
                        <StatusLabel kind="yellow">{t(`missing_${m}`)}</StatusLabel>
                      </span>
                    ))}
                  </p>
                  {data.canEdit && (
                    <details>
                      <summary>{t('edit')}</summary>
                      <Form action={categorySaveAction} submit={t('save')} submitAsLink>
                        <input type="hidden" name="seasonId" value={id} />
                        <input type="hidden" name="categoryId" value={c.id} />
                        {c.isOpen && !c.canClose && (
                          <input type="hidden" name="isOpen" value="on" />
                        )}
                        <Check
                          name="isOpen"
                          label={t('isOpen')}
                          defaultChecked={c.isOpen}
                          disabled={c.isOpen && !c.canClose}
                        />
                        <Field
                          name="judgeWeight"
                          type="number"
                          label={`${t('judgeWeight')} *`}
                          defaultValue={c.judgeWeight}
                          help={t('weightHelp')}
                        />
                        <Field
                          name="readerWeight"
                          type="number"
                          label={`${t('readerWeight')} *`}
                          defaultValue={c.readerWeight}
                        />
                        <Field
                          name="minVotes"
                          type="number"
                          label={`${t('minVotes')} *`}
                          defaultValue={c.minVotes}
                        />
                        <Field
                          name="maxVotesPerReader"
                          type="number"
                          label={t('maxVotes')}
                          defaultValue={c.maxVotesPerReader ?? ''}
                        />
                        <Check
                          name="publicRanking"
                          label={t('publicRanking')}
                          defaultChecked={c.publicRanking}
                        />
                      </Form>
                    </details>
                  )}
                </li>
              ))}
            </ul>
            {data.canEdit && preStart && (
              <section className={st.section}>
                <h2 className={st.heading}>{t('addTitle')}</h2>
                <Form action={categoryCreateAction} submit={t('add')} submitAsLink>
                  <input type="hidden" name="seasonId" value={id} />
                  <Select
                    name="genreCode"
                    label={t('genre')}
                    options={GENRES.map((g) => ({ value: g, label: tr(`genre.${g}`) }))}
                  />
                  <Select
                    name="levelCode"
                    label={t('level')}
                    options={LEVELS.map((l) => ({ value: l, label: tr(`level.${l}`) }))}
                  />
                  <Select
                    name="section"
                    label={t('section')}
                    options={SECTIONS.map((x) => ({ value: x, label: t(`section_${x}`) }))}
                  />
                  <Select
                    name="languageCode"
                    label={t('language')}
                    options={[{ value: 'tr', label: tr('language.tr') }]}
                  />
                </Form>
              </section>
            )}
          </>
        )}
      </main>
    </>
  );
}
