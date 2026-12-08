import { href } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { requireAccount } from '@/lib/account';
import { applicationWithdrawAction, applyAction } from '@/lib/actions/phase2';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.apply');
  return { title: t('title') };
}

/**
 * S-12 Yazarlar Bölümü ve terfi başvurusu (B10, B11). Ölçütler sezon kurallarından gelir; karar başvuru
 * kurulunundur (Y-13). Yenileme önceki yıl kuralları ihlal etmeyen yazar için tek adımdır.
 */
export default async function ApplyScreen({ searchParams }: Props) {
  const sp = await searchParams;
  await requireAccount();
  const [t, f, viewer, d] = await Promise.all([
    getTranslations('faz2.apply'),
    getFormatter(),
    api.me(),
    api.applications(),
  ]);
  const date = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const targets = d.crafts.filter((c) => c.target && c.target !== 'candidate');
  const canApply = d.adult && !d.openApplicationId && !d.seasonLimitReached && targets.length > 0;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.gonderildi && (
          <p className={st.small} role="status">
            {t('sent')}
          </p>
        )}
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        {!d.adult && <p className={st.warn}>{t('minor')}</p>}

        <section className={st.section}>
          <h2 className={st.heading}>{t('craftsTitle')}</h2>
          <ul className={s.plain}>
            {d.crafts.map((c) => (
              <li key={c.code} className={s.item}>
                <span className={st.text}>
                  {c.name}: {c.rankTitle ?? t('noRank')}
                  {c.validUntil ? ` ${t('validUntil', { at: date(c.validUntil) })}` : ''}
                </span>
                {c.target && (
                  <span className={st.small}>
                    {t('nextStep', { target: t(`rank_${c.target}`) })}
                  </span>
                )}
                {c.criteria.map((k) => (
                  <span key={k.key} className={st.small}>
                    <StatusLabel kind={k.met ? 'green' : 'secondary'}>
                      {k.met ? t('met') : t('notMet')}
                    </StatusLabel>{' '}
                    {t(`criterion_${k.key}`, { value: k.value, required: k.required })}
                  </span>
                ))}
                {c.renewalOffered && <span className={st.small}>{t('renewalOffered')}</span>}
              </li>
            ))}
          </ul>
        </section>

        {canApply && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('formTitle')}</h2>
            <p className={st.small}>{t('formNote')}</p>
            <Form action={applyAction} submit={t('submit')}>
              <Select
                name="craftTarget"
                label={`${t('craft')} *`}
                options={targets.map((c) => ({
                  value: `${c.code}:${c.target}`,
                  label: `${c.name}: ${t(`rank_${c.target}`)}`,
                }))}
              />
              {targets.some((c) => c.renewalOffered) && (
                <Check name="renewal" label={t('renewal')} />
              )}
              <TextArea name="resume" label={t('resume')} help={t('resumeHelp')} rows={6} />
              <TextArea
                name="publications"
                label={t('publications')}
                help={t('publicationsHelp')}
                rows={4}
              />
              <TextArea name="sample" label={t('sample')} help={t('sampleHelp')} rows={10} />
              <Check name="truth" label={`${t('truth')} *`} />
            </Form>
          </section>
        )}
        {d.seasonLimitReached && <p className={st.small}>{t('limit')}</p>}

        {d.history.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('historyTitle')}</h2>
            <ul className={s.plain}>
              {d.history.map((h) => (
                <li key={h.id} className={s.item}>
                  <span className={st.text}>
                    {h.craftName}: {t(`rank_${h.targetRank}`)}
                    {h.renewal ? ` · ${t('renewalShort')}` : ''}{' '}
                    <StatusLabel
                      kind={
                        h.status === 'approved'
                          ? 'green'
                          : h.status === 'rejected'
                            ? 'red'
                            : h.status === 'withdrawn'
                              ? 'secondary'
                              : 'yellow'
                      }
                    >
                      {t(`status_${h.status}`)}
                    </StatusLabel>
                  </span>
                  <span className={st.small}>
                    {t('sentOn', { at: date(h.createdAt) })}
                    {h.decidedAt ? ` ${t('decidedOn', { at: date(h.decidedAt) })}` : ''}
                  </span>
                  {h.note && <span className={st.small}>{h.note}</span>}
                  {(h.status === 'submitted' || h.status === 'under_review') && (
                    <PostLink action={applicationWithdrawAction} fields={{ id: h.id }}>
                      {t('withdraw')}
                    </PostLink>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}
      </main>
    </>
  );
}
