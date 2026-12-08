import { href, type RulesBody } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { rulesLockAction, rulesSaveAction } from '@/lib/actions/admin';
import { pickSeason, requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.rules');
  return { title: t('metaTitle') };
}

const RULE_KEYS: (keyof RulesBody)[] = [
  'weeklyBreak',
  'maxMissedDays',
  'minPartWords',
  'childWeeklyParts',
  'childUntilAge',
  'typoFixHours',
  'reviewTargetHours',
  'reviewDueHours',
  'participationSerial',
  'participationSingle',
  'consistencyBonusPct',
  'judgeDivergence',
];
const FORMULA_KEYS = [
  'wVerifiedReads',
  'wVotes',
  'wContinuation',
  'wConsistency',
  'lookbackDays',
  'likeWeight',
] as const;

/** K-05 Kurallar ve formül: sezon kuralları, günlük liste ağırlıkları, kilit. Kilitliyse salt okunur. */
export default async function RulesPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad');
  const { page, id } = await pickSeason(sp.sezon);
  const [t, ta, f] = await Promise.all([
    getTranslations('admin.rules'),
    getTranslations('admin'),
    getFormatter(),
  ]);
  const data = id ? await api.adminRules(id) : null;
  const preview = id && data && sp.onizle ? await api.adminRulesPreview(id) : null;
  const prev = (v: number | undefined) => (v === undefined ? undefined : t('previous', { v }));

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
        <SeasonPicker path={href('K-05')} seasons={page.seasons} selected={id} />
        {!data || !id ? (
          <p className={st.text}>{ta('noSeason')}</p>
        ) : (
          <>
            <p className={st.text}>
              <StatusLabel kind={data.locked ? 'secondary' : 'yellow'}>
                {data.locked ? t('lockedLabel') : t('openLabel')}
              </StatusLabel>{' '}
              {data.locked && data.lockedAt
                ? t('lockedNote', {
                    at: f.dateTime(new Date(data.lockedAt), {
                      day: 'numeric',
                      month: 'long',
                      year: 'numeric',
                    }),
                  })
                : t('openNote')}
            </p>
            <Form action={rulesSaveAction} submit={data.canEdit ? t('save') : undefined}>
              <input type="hidden" name="seasonId" value={id} />
              <h2 className={st.heading}>{t('rulesTitle')}</h2>
              <div className={s.grid}>
                {RULE_KEYS.map((k) => (
                  <Field
                    key={k}
                    name={k}
                    type="number"
                    label={`${t(`rule_${k}`)} *`}
                    defaultValue={data.rules[k]}
                    help={prev(data.previous?.rules[k])}
                    disabled={!data.canEdit}
                  />
                ))}
              </div>
              <h2 className={st.heading}>{t('formulaTitle')}</h2>
              <p className={st.small}>{t('formulaHelp')}</p>
              <div className={s.grid}>
                {FORMULA_KEYS.map((k) => (
                  <Field
                    key={k}
                    name={k}
                    type="number"
                    label={`${t(`formula_${k}`)} *`}
                    defaultValue={data.formula[k]}
                    help={prev(data.previous?.formula[k])}
                    disabled={!data.canEdit}
                  />
                ))}
              </div>
            </Form>
            {!data.locked && data.canEdit && (
              <section className={st.section}>
                <ConfirmAction
                  label={t('lock')}
                  consequence={t('lockConsequence')}
                  confirm={t('lockConfirm')}
                  cancel={ta('cancel')}
                  action={rulesLockAction}
                >
                  <input type="hidden" name="seasonId" value={id} />
                </ConfirmAction>
              </section>
            )}
            <section className={st.section}>
              <TextLink href={`${href('K-05')}?sezon=${id}&onizle=1`}>{t('preview')}</TextLink>
              {preview && (
                <ul className={s.plain}>
                  {preview.lines.map((l) => (
                    <li key={l} className={st.text}>
                      {l}
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </>
        )}
      </main>
    </>
  );
}
