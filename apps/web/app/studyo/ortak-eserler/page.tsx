import { href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  contributionAcceptAction,
  contributionDeclineAction,
  contributionLeaveAction,
} from '@/lib/actions/coauthor';
import { api } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('coauthorInvites');
  return { title: t('metaTitle') };
}

const pct = (bp: number) => (bp / 100).toLocaleString('tr-TR', { maximumFractionDigits: 2 });

/**
 * S-20 Ortak eser davetleri. Davet edilen, sorumlu yazarın önerdiği payı görerek kabul eder ya da reddeder; kabul
 * ettiği eserden ilk gönderime dek ayrılabilir. Kabul, görülen payla yapılır: pay arada değiştiyse kabul olmaz.
 */
export default async function InvitationsScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireViewer();
  const [t, f, p] = await Promise.all([
    getTranslations('coauthorInvites'),
    getFormatter(),
    api.contributions(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        <section className={st.section}>
          {p.invitations.length === 0 && <p className={st.text}>{t('none')}</p>}
          {p.invitations.map((i, k) => (
            <article key={i.workId} className={st.section}>
              <h2 className={st.heading}>
                {t('invitation', { lead: i.leadPenName, title: i.workTitle })}
              </h2>
              <p className={st.text}>
                {t('detail', {
                  role: t(`role_${i.role}`),
                  share: pct(i.shareBp),
                  at: f.dateTime(new Date(i.invitedAt), { day: 'numeric', month: 'long' }),
                })}
              </p>
              <Form
                action={contributionAcceptAction.bind(null, i.workId)}
                submit={t('accept')}
                submitAsLink={k > 0}
              >
                <input type="hidden" name="shareBp" value={i.shareBp} />
                <Check name="consent" label={`${t('consent')} *`} />
              </Form>
              <ConfirmAction
                label={t('decline')}
                consequence={t('declineConsequence')}
                confirm={t('declineConfirm')}
                cancel={t('cancel')}
                action={contributionDeclineAction}
              >
                <input type="hidden" name="workId" value={i.workId} />
              </ConfirmAction>
            </article>
          ))}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('mine')}</h2>
          {p.works.length === 0 && <p className={st.text}>{t('noWorks')}</p>}
          <ul className={st.list}>
            {p.works.map((w) => (
              <li key={w.workId} className={st.item}>
                <span className={st.itemMain}>
                  <TextLink href={href('S-19', { workId: w.workId })}>{w.workTitle}</TextLink>
                </span>
                <span className={st.small}>
                  {t('row', { role: t(`role_${w.role}`), share: pct(w.shareBp) })} ·{' '}
                  {t(w.locked ? 'lockedRow' : 'openRow')}
                </span>
                {!w.locked && (
                  <ConfirmAction
                    label={t('leave')}
                    consequence={t('leaveConsequence')}
                    confirm={t('leaveConfirm')}
                    cancel={t('cancel')}
                    action={contributionLeaveAction}
                  >
                    <input type="hidden" name="workId" value={w.workId} />
                  </ConfirmAction>
                )}
              </li>
            ))}
          </ul>
        </section>
      </main>
    </>
  );
}
