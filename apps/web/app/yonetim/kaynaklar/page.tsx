import { href, type ScriptureItem } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { scriptureSaveAction, scriptureVerifyAction, suggestionAction } from '@/lib/actions/admin';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.scripture');
  return { title: t('metaTitle') };
}

/** K-19 Ayet ve hadis kaynakları. Doğrulanmamış kaynak yazara sunulmaz; düzeltme yeni sürümdür. */
export default async function ScriptureAdminPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('board_member', 'coordinator', 'ustad');
  const [t, ta, d] = await Promise.all([
    getTranslations('admin.scripture'),
    getTranslations('admin'),
    api.adminScripture({ kind: sp.tur, status: sp.durum }),
  ]);
  const filters = [
    { label: t('all'), q: '' },
    { label: t('kind_quran'), q: '?tur=quran' },
    { label: t('kind_hadith'), q: '?tur=hadith' },
    { label: t('status_unverified'), q: '?durum=unverified' },
    { label: t('status_unusable'), q: '?durum=unusable' },
  ];

  const form = (x?: ScriptureItem) => (
    <Form action={scriptureSaveAction} submit={t('save')} submitAsLink>
      {x && <input type="hidden" name="sourceId" value={x.id} />}
      <Select
        name="kind"
        label={`${t('kind')} *`}
        defaultValue={x?.kind}
        options={[
          { value: 'quran', label: t('kind_quran') },
          { value: 'hadith', label: t('kind_hadith') },
        ]}
      />
      <Field name="refLabel" label={`${t('ref')} *`} defaultValue={x?.refLabel} />
      <Field
        name="languageCode"
        label={`${t('language')} *`}
        defaultValue={x?.languageCode ?? 'tr'}
      />
      <TextArea name="content" label={`${t('content')} *`} rows={3} defaultValue={x?.content} />
      <Field
        name="translationSource"
        label={`${t('translation')} *`}
        defaultValue={x?.translationSource ?? ''}
      />
      <Field
        name="authenticity"
        label={t('authenticity')}
        defaultValue={x?.authenticity ?? ''}
        help={t('authenticityHelp')}
      />
      <Check name="unusable" label={t('unusable')} defaultChecked={!!x?.unusableReason} />
      <Field
        name="unusableReason"
        label={t('unusableReason')}
        defaultValue={x?.unusableReason ?? ''}
      />
    </Form>
  );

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
        {!d.canEdit && <p className={st.small}>{t('readOnly')}</p>}
        <nav className={s.row}>
          {filters.map((x) => (
            <TextLink key={x.q} href={`${href('K-19')}${x.q}`}>
              {x.label}
            </TextLink>
          ))}
        </nav>

        {d.suggestions.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('suggestionsTitle')}</h2>
            <ul className={s.plain}>
              {d.suggestions.map((g) => (
                <li key={g.id} className={s.item}>
                  <span className={st.text}>
                    {t('suggestionLine', { ref: g.citedRef, who: g.suggestedBy })}
                  </span>
                  <blockquote className={st.quote}>{g.quotedText}</blockquote>
                  {d.canEdit && (
                    <>
                      <Form action={suggestionAction} submit={t('accept')} submitAsLink>
                        <input type="hidden" name="suggestionId" value={g.id} />
                        <input type="hidden" name="decision" value="accept" />
                        <Field name="translationSource" label={`${t('translation')} *`} />
                      </Form>
                      <Form action={suggestionAction} submit={t('reject')} submitAsLink>
                        <input type="hidden" name="suggestionId" value={g.id} />
                        <input type="hidden" name="decision" value="reject" />
                      </Form>
                    </>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('listTitle')}</h2>
          {d.items.length === 0 && <p className={st.text}>{t('none')}</p>}
          <ul className={s.plain}>
            {d.items.map((x) => (
              <li key={x.id} className={s.item}>
                <span className={st.text}>
                  {t(`kind_${x.kind}`)} · {x.refLabel} · {x.languageCode}{' '}
                  {x.unusableReason ? (
                    <StatusLabel kind="red">{t('status_unusable')}</StatusLabel>
                  ) : x.verified ? (
                    <StatusLabel kind="green">{t('status_verified')}</StatusLabel>
                  ) : (
                    <StatusLabel kind="yellow">{t('status_unverified')}</StatusLabel>
                  )}
                </span>
                <span className={st.small}>
                  {x.content} — {x.translationSource}
                  {x.authenticity ? ` · ${x.authenticity}` : ''}
                  {x.unusableReason ? ` · ${x.unusableReason}` : ''}
                  {x.verifiedBy ? ` · ${t('verifiedBy', { who: x.verifiedBy })}` : ''}
                  {` · ${t('version', { n: x.version })}`}
                </span>
                {d.canEdit && (
                  <div className={s.row}>
                    {!x.verified && !x.unusableReason && (
                      <PostLink action={scriptureVerifyAction} fields={{ sourceId: x.id }}>
                        {t('verify')}
                      </PostLink>
                    )}
                    <details>
                      <summary>{t('edit')}</summary>
                      {form(x)}
                    </details>
                  </div>
                )}
              </li>
            ))}
          </ul>
        </section>

        {d.canEdit && (
          <section className={st.section}>
            <details>
              <summary>{t('addTitle')}</summary>
              {form()}
            </details>
          </section>
        )}
      </main>
    </>
  );
}
