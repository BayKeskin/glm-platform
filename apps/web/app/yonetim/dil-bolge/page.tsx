import { href, type LanguageCheck } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Field, Group, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  languageCheckAction,
  languageOpenAction,
  languageSaveAction,
  regionOpenAction,
  regionSaveAction,
} from '@/lib/actions/phase2';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.languages');
  return { title: t('title') };
}

const RECORDABLE = new Set(['ui_translation', 'guide', 'screening_test']);

/**
 * K-07 Dil ve bölge yönetimi (F4). Dil önce arayüze, sonra içeriğe açılır; her açılış ölçütleri ister. Bölge
 * kuralları hukuk incelemesi tarihi girilmeden açılmaz; açık bölge değiştirilmez (Varsayım).
 */
export default async function LanguagesScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('faz2.languages'),
    getTranslations('admin'),
    getFormatter(),
    api.adminLanguages(),
  ]);
  const checks = (code: string, list: LanguageCheck[]) =>
    list.map((c) => (
      <span key={c.key} className={st.small}>
        <StatusLabel kind={c.met ? 'green' : 'secondary'}>
          {c.met ? t('met') : t('notMet')}
        </StatusLabel>{' '}
        {t(`check_${c.key}`, { value: c.value ?? 0 })}
        {!c.met && RECORDABLE.has(c.key) && (
          <>
            {' '}
            <PostLink action={languageCheckAction} fields={{ code, check: c.key }}>
              {t('record')}
            </PostLink>
          </>
        )}
      </span>
    ));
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

        <section className={st.section}>
          <h2 className={st.heading}>{t('languagesTitle')}</h2>
          <ul className={s.plain}>
            {d.languages.map((l) => (
              <li key={l.code} className={s.item}>
                <span className={st.text}>
                  {l.name} ({l.code}, {l.direction}){' '}
                  <StatusLabel
                    kind={l.contentEnabled ? 'green' : l.uiEnabled ? 'yellow' : 'secondary'}
                  >
                    {l.contentEnabled ? t('content') : l.uiEnabled ? t('uiOnly') : t('closed')}
                  </StatusLabel>
                </span>
                {l.lowEditors && <span className={st.warn}>{t('lowEditors')}</span>}
                {!l.uiEnabled && (
                  <>
                    {checks(l.code, l.uiChecks)}
                    {l.uiChecks.every((c) => c.met) && (
                      <PostLink action={languageOpenAction} fields={{ code: l.code, target: 'ui' }}>
                        {t('openUi')}
                      </PostLink>
                    )}
                  </>
                )}
                {l.uiEnabled && !l.contentEnabled && (
                  <>
                    {checks(l.code, l.contentChecks)}
                    {l.contentChecks.every((c) => c.met) && (
                      <PostLink
                        action={languageOpenAction}
                        fields={{ code: l.code, target: 'content' }}
                      >
                        {t('openContent')}
                      </PostLink>
                    )}
                  </>
                )}
              </li>
            ))}
          </ul>
          <h3 className={st.heading}>{t('addLanguage')}</h3>
          <Form action={languageSaveAction} submit={t('saveLanguage')} submitAsLink>
            <Field name="code" label={`${t('code')} *`} help={t('codeHelp')} />
            <Field name="name" label={`${t('name')} *`} />
            <Select
              name="direction"
              label={t('direction')}
              options={[
                { value: 'ltr', label: t('ltr') },
                { value: 'rtl', label: t('rtl') },
              ]}
            />
            <Field name="searchConfig" label={t('searchConfig')} help={t('searchHelp')} />
            <Select
              name="wordCountMode"
              label={t('wordCount')}
              options={[
                { value: 'space', label: t('wc_space') },
                { value: 'segmenter', label: t('wc_segmenter') },
              ]}
            />
          </Form>
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('regionsTitle')}</h2>
          <ul className={s.plain}>
            {d.regions.map((r) => (
              <li key={r.code} className={s.item}>
                <span className={st.text}>
                  {r.name} ({r.code}){' '}
                  <StatusLabel kind={r.isOpen ? 'green' : 'secondary'}>
                    {r.isOpen ? t('regionOpen') : t('regionClosed')}
                  </StatusLabel>
                </span>
                <span className={st.small}>
                  {t('regionLine', {
                    tz: r.timezone,
                    lang: r.defaultLanguage,
                    min: r.minAccountAge,
                    guardian: r.guardianUntilAge,
                    pen: r.penNameRequiredUntilAge,
                    vote: r.fullVoteMinAge,
                    residency: r.dataResidency,
                  })}
                </span>
                <span className={st.small}>
                  {r.legalReviewedAt
                    ? t('legalOn', {
                        at: f.dateTime(new Date(r.legalReviewedAt), {
                          day: 'numeric',
                          month: 'long',
                          year: 'numeric',
                        }),
                      })
                    : t('legalMissing')}
                </span>
                {!r.isOpen && r.legalReviewedAt && (
                  <PostLink action={regionOpenAction} fields={{ code: r.code }}>
                    {t('openRegion')}
                  </PostLink>
                )}
              </li>
            ))}
          </ul>
          <h3 className={st.heading}>{t('addRegion')}</h3>
          <Form action={regionSaveAction} submit={t('saveRegion')} submitAsLink>
            <Field name="code" label={`${t('regionCode')} *`} />
            <Field name="name" label={`${t('name')} *`} />
            <Field name="timezone" label={`${t('timezone')} *`} defaultValue="Europe/Istanbul" />
            <Field name="defaultLanguage" label={t('defaultLanguage')} defaultValue="tr" />
            <Field
              name="minAccountAge"
              type="number"
              label={`${t('minAccountAge')} *`}
              defaultValue={13}
            />
            <Field
              name="guardianUntilAge"
              type="number"
              label={`${t('guardianUntilAge')} *`}
              defaultValue={18}
            />
            <Field
              name="penNameRequiredUntilAge"
              type="number"
              label={`${t('penNameUntil')} *`}
              defaultValue={18}
            />
            <Field
              name="fullVoteMinAge"
              type="number"
              label={`${t('fullVoteAge')} *`}
              defaultValue={16}
            />
            <Group name="channels" legend={`${t('channels')} *`}>
              <Check name="channels" value="email" label={t('ch_email')} defaultChecked />
              <Check name="channels" value="phone" label={t('ch_phone')} />
            </Group>
            <Field name="dataResidency" label={`${t('residency')} *`} />
            <Field name="legalReviewedAt" type="date" label={t('legalReviewedAt')} />
          </Form>
        </section>
      </main>
    </>
  );
}
