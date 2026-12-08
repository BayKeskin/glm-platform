import { href, instantToLocal, type LegalKind } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  legalDraftDeleteAction,
  legalDraftSaveAction,
  legalPublishAction,
} from '@/lib/actions/admin';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.legal');
  return { title: t('metaTitle') };
}

const KINDS: LegalKind[] = [
  'terms',
  'privacy_notice',
  'contest_rules',
  'content_license',
  'anthology_license',
  'guardian_consent',
  'public_name_consent',
  'translation_license',
  'data_transfer_notice',
  'conflict_declaration',
];

/** K-17 Hukuki metinler: sürümler, onay oranı, taslak ve yayım. Yayımlanan sürüm değiştirilemez. */
export default async function LegalAdminPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('legal_officer', 'coordinator', 'ustad');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.legal'),
    getTranslations('admin'),
    getFormatter(),
    api.adminLegal(),
  ]);
  const date = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const edit = d.drafts.find((x) => x.id === sp.taslak);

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
        <p className={st.small}>{t('immutable')}</p>
        {d.seasonInProgress && <p className={st.warn}>{t('seasonWarning')}</p>}

        <section className={st.section}>
          <h2 className={st.heading}>{t('docsTitle')}</h2>
          <table className={st.table}>
            <thead>
              <tr>
                <th scope="col">{t('kind')}</th>
                <th scope="col">{t('version')}</th>
                <th scope="col">{t('language')}</th>
                <th scope="col">{t('region')}</th>
                <th scope="col">{t('effective')}</th>
                <th scope="col">{t('accepted')}</th>
              </tr>
            </thead>
            <tbody>
              {d.documents.map((x) => (
                <tr key={x.id}>
                  <td>{t(`kind_${x.kind}`)}</td>
                  <td>{x.version}</td>
                  <td>{x.languageCode}</td>
                  <td>{x.regionCode ?? t('allRegions')}</td>
                  <td>{date(x.effectiveFrom)}</td>
                  <td>{x.acceptedPct === null ? t('notYet') : `%${x.acceptedPct}`}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        {d.drafts.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('draftsTitle')}</h2>
            <ul className={s.plain}>
              {d.drafts.map((x) => (
                <li key={x.id} className={s.item}>
                  <span className={st.text}>
                    {t(`kind_${x.kind}`)} · {x.version} ·{' '}
                    {t('effectiveOn', { at: date(x.effectiveFrom) })}{' '}
                    <StatusLabel kind="yellow">{t('draft')}</StatusLabel>
                  </span>
                  <span className={st.small}>{x.changeSummary}</span>
                  {d.canEdit && (
                    <div className={s.row}>
                      <TextLink href={`${href('K-17')}?taslak=${x.id}`}>{t('editDraft')}</TextLink>
                      <form action={legalPublishAction} className={s.row}>
                        <input type="hidden" name="draftId" value={x.id} />
                        {x.kind === 'contest_rules' && d.seasonInProgress && (
                          <Check name="confirm" label={t('confirmNotAgainst')} />
                        )}
                        <TextLink submit>{t('publish')}</TextLink>
                      </form>
                      <PostLink action={legalDraftDeleteAction} fields={{ draftId: x.id }}>
                        {t('deleteDraft')}
                      </PostLink>
                    </div>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}

        {d.canEdit && (
          <section className={st.section}>
            <h2 className={st.heading}>{edit ? t('editTitle') : t('newTitle')}</h2>
            <Form action={legalDraftSaveAction} submit={t('saveDraft')}>
              {edit && <input type="hidden" name="draftId" value={edit.id} />}
              <Select
                name="kind"
                label={`${t('kind')} *`}
                defaultValue={edit?.kind}
                options={KINDS.map((k) => ({ value: k, label: t(`kind_${k}`) }))}
              />
              <Field name="version" label={`${t('version')} *`} defaultValue={edit?.version} />
              <Field
                name="languageCode"
                label={`${t('language')} *`}
                defaultValue={edit?.languageCode ?? 'tr'}
              />
              <Field
                name="regionCode"
                label={t('region')}
                defaultValue={edit?.regionCode ?? ''}
                maxLength={2}
                help={t('regionHelp')}
              />
              <Field name="title" label={`${t('docTitle')} *`} defaultValue={edit?.title} />
              <TextArea name="body" label={`${t('body')} *`} rows={10} defaultValue={edit?.body} />
              <Field
                name="effectiveFrom"
                type="datetime-local"
                label={`${t('effective')} *`}
                defaultValue={edit ? instantToLocal(edit.effectiveFrom, 'Europe/Istanbul') : ''}
              />
              <TextArea
                name="changeSummary"
                label={`${t('summary')} *`}
                rows={2}
                defaultValue={edit?.changeSummary}
              />
            </Form>
          </section>
        )}
      </main>
    </>
  );
}
