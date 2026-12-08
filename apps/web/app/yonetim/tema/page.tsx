import { href } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  resourceDeleteAction,
  resourceSaveAction,
  themeApproveAction,
  themeReviewAction,
  themeSaveAction,
} from '@/lib/actions/admin';
import { pickSeason, requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.theme');
  return { title: t('metaTitle') };
}

const KINDS = [
  'verse',
  'hadith',
  'writing_guide',
  'sample_text',
  'sample_question',
  'common_mistakes',
] as const;
const GENRES = ['story', 'essay', 'poem', 'letter', 'question'] as const;
const LEVELS = ['primary', 'middle', 'high', 'adult'] as const;

/** K-03 Tema ve kaynaklar: dil bazında tema metni, ilmî onay durumu ve kaynak listesi. */
export default async function ThemeAdminPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad', 'board_member');
  const { page, id } = await pickSeason(sp.sezon);
  const [t, ta, tr] = await Promise.all([
    getTranslations('admin.theme'),
    getTranslations('admin'),
    getTranslations('review'),
  ]);
  const data = id ? await api.adminThemes(id) : null;
  const locked = !!data && !['draft', 'announced'].includes(data.seasonStatus);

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
        <SeasonPicker path={href('K-03')} seasons={page.seasons} selected={id} />
        {!data || !id ? (
          <p className={st.text}>{ta('noSeason')}</p>
        ) : (
          <>
            {locked && <p className={st.small}>{t('locked')}</p>}
            {data.themes.map((th) => (
              <section key={th.language} className={st.section}>
                <h2 className={st.heading}>
                  {t('langTitle', { lang: tr(`language.${th.language}`) })}{' '}
                  <StatusLabel
                    kind={
                      th.status === 'approved'
                        ? 'green'
                        : th.status === 'review'
                          ? 'yellow'
                          : 'secondary'
                    }
                  >
                    {t(`status_${th.status}`)}
                  </StatusLabel>
                </h2>
                {th.language !== data.defaultLanguage && !th.title && (
                  <p className={st.small}>{t('fallback')}</p>
                )}
                {th.status === 'approved' && th.approvedBy && (
                  <p className={st.small}>{t('approvedBy', { who: th.approvedBy })}</p>
                )}
                <Form
                  action={themeSaveAction}
                  submit={data.canEdit && !locked ? t('save') : undefined}
                  submitAsLink
                >
                  <input type="hidden" name="seasonId" value={id} />
                  <input type="hidden" name="language" value={th.language} />
                  <Field
                    name="title"
                    label={`${t('themeTitle')} *`}
                    defaultValue={th.title}
                    disabled={!data.canEdit || locked}
                  />
                  <TextArea
                    name="body"
                    label={`${t('themeBody')} *`}
                    rows={6}
                    defaultValue={th.body}
                  />
                </Form>
                <div className={s.row}>
                  {data.canEdit && th.title && th.status === 'draft' && (
                    <PostLink
                      action={themeReviewAction}
                      fields={{ seasonId: id, language: th.language }}
                    >
                      {t('request')}
                    </PostLink>
                  )}
                  {data.canApprove && th.status === 'review' && (
                    <PostLink
                      action={themeApproveAction}
                      fields={{ seasonId: id, language: th.language }}
                    >
                      {t('approve')}
                    </PostLink>
                  )}
                </div>

                {th.title && (
                  <>
                    <h3 className={st.heading}>{t('resourcesTitle')}</h3>
                    {th.resources.length === 0 && <p className={st.small}>{t('noResources')}</p>}
                    <ul className={s.plain}>
                      {th.resources.map((r) => (
                        <li key={r.id} className={s.item}>
                          <span className={st.text}>
                            {t(`kind_${r.kind}`)} · {r.title}
                            {r.genreCode ? ` · ${tr(`genre.${r.genreCode}`)}` : ''}
                            {r.levelCode ? ` · ${tr(`level.${r.levelCode}`)}` : ''}
                          </span>
                          {data.canEdit && !locked && (
                            <details>
                              <summary>{t('edit')}</summary>
                              <ResourceForm
                                t={t}
                                tr={tr}
                                seasonId={id}
                                language={th.language}
                                r={r}
                              />
                            </details>
                          )}
                          {data.canEdit && !locked && (
                            <PostLink
                              action={resourceDeleteAction}
                              fields={{ seasonId: id, resourceId: r.id }}
                            >
                              {t('delete')}
                            </PostLink>
                          )}
                        </li>
                      ))}
                    </ul>
                    {data.canEdit && !locked && (
                      <details>
                        <summary>{t('addResource')}</summary>
                        <ResourceForm t={t} tr={tr} seasonId={id} language={th.language} />
                      </details>
                    )}
                  </>
                )}
              </section>
            ))}
          </>
        )}
      </main>
    </>
  );
}

type T = Awaited<ReturnType<typeof getTranslations>>;
function ResourceForm(props: {
  t: T;
  tr: T;
  seasonId: string;
  language: string;
  r?: {
    id: string;
    kind: string;
    title: string;
    body: string;
    genreCode: string | null;
    levelCode: string | null;
    sortOrder: number;
  };
}) {
  const { t, tr, r } = props;
  return (
    <Form action={resourceSaveAction} submit={t('saveResource')} submitAsLink>
      <input type="hidden" name="seasonId" value={props.seasonId} />
      <input type="hidden" name="language" value={props.language} />
      {r && <input type="hidden" name="resourceId" value={r.id} />}
      <Select
        name="kind"
        label={`${t('kind')} *`}
        defaultValue={r?.kind}
        options={KINDS.map((k) => ({ value: k, label: t(`kind_${k}`) }))}
      />
      <Field name="title" label={`${t('resTitle')} *`} defaultValue={r?.title} />
      <TextArea name="body" label={`${t('resBody')} *`} rows={4} defaultValue={r?.body} />
      <Select
        name="genreCode"
        label={t('genre')}
        defaultValue={r?.genreCode ?? ''}
        options={[
          { value: '', label: t('any') },
          ...GENRES.map((g) => ({ value: g, label: tr(`genre.${g}`) })),
        ]}
      />
      <Select
        name="levelCode"
        label={t('level')}
        defaultValue={r?.levelCode ?? ''}
        options={[
          { value: '', label: t('any') },
          ...LEVELS.map((l) => ({ value: l, label: tr(`level.${l}`) })),
        ]}
      />
      <Field name="sortOrder" type="number" label={t('sort')} defaultValue={r?.sortOrder ?? 0} />
    </Form>
  );
}
