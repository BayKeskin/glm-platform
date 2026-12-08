import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Confirm } from '@/components/admin/Confirm';
import s from '@/components/judging/judging.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { minutesAction } from '@/lib/actions/judging';
import { api } from '@/lib/api';
import { categoryLabel } from '@/lib/judging';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('judging.final');
  return { title: t('metaTitle') };
}

const fmt = (n: number | null) => (n == null ? '—' : n.toLocaleString('tr'));

/**
 * J-05 Final kurul ekranı. Kısa listedeki eserler kodla; ön tur ortalaması ve kendi puanınız. Diğer üyelerin
 * puanları ancak kendi puanınızı verdikten sonra görünür. Tutanak bütün üyelerin onayıyla kesinleşir;
 * "ödül verilmesin" kararı oybirliği ister.
 */
export default async function FinalPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('judge');
  const [t, tr, d] = await Promise.all([
    getTranslations('judging.final'),
    getTranslations(),
    api.judgeFinal(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: t('toWorks'), href: href('J-02') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        {d.rounds.length === 0 && <p className={st.text}>{t('empty')}</p>}
        {d.rounds.map((r) => {
          const mineDone = r.items.every((i) => i.mine != null);
          return (
            <section key={r.roundId} className={st.section}>
              <h2 className={st.heading}>{categoryLabel(tr, r)}</h2>
              <p className={st.small}>
                <StatusLabel kind={r.status === 'locked' ? 'green' : 'secondary'}>
                  {t(`status_${r.status}`)}
                </StatusLabel>
              </p>
              {r.waitingPedagogue && <p className={s.warn}>{t('waitingPedagogue')}</p>}
              <div className={s.scroll}>
                <table className={st.table}>
                  <thead>
                    <tr>
                      <th scope="col">{t('code')}</th>
                      <th scope="col">{t('prelim')}</th>
                      <th scope="col">{t('mine')}</th>
                      <th scope="col">{t('others')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {r.items.map((i) => (
                      <tr key={i.blindCode}>
                        <td>
                          <TextLink
                            href={`${href('J-03', { blindCode: i.blindCode })}?asama=final`}
                          >
                            {i.blindCode}
                          </TextLink>
                        </td>
                        <td>{fmt(i.prelimAvg)}</td>
                        <td>{i.mine == null ? t('notYet') : fmt(i.mine)}</td>
                        <td>
                          {i.others == null ? t('hidden') : i.others.map(fmt).join(', ') || '—'}
                          {i.bigGap && (
                            <>
                              {' '}
                              <StatusLabel kind="yellow">
                                {t('bigGap', { pts: r.divergence })}
                              </StatusLabel>
                            </>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <p className={st.text}>
                {t('approvals', { members: r.members, approvals: r.approvals })}
                {r.noAwardVotes > 0 && ` ${t('noAwardVotes', { n: r.noAwardVotes })}`}
              </p>
              {r.approvedByMe ? (
                <p className={st.small}>{t('approvedByMe')}</p>
              ) : r.readOnly || r.status === 'locked' ? null : !mineDone ? (
                <p className={st.small}>{t('scoreFirst')}</p>
              ) : (
                <div className={st.actions}>
                  <Confirm
                    label={t('approve')}
                    consequence={t('approveConsequence')}
                    confirm={t('approveConfirm')}
                    cancel={t('cancel')}
                    action={minutesAction}
                  >
                    <input type="hidden" name="roundId" value={r.roundId} />
                  </Confirm>
                  <Confirm
                    label={t('noAward')}
                    consequence={t('noAwardConsequence')}
                    confirm={t('noAwardConfirm')}
                    cancel={t('cancel')}
                    action={minutesAction}
                  >
                    <input type="hidden" name="roundId" value={r.roundId} />
                    <input type="hidden" name="noAward" value="on" />
                  </Confirm>
                </div>
              )}
            </section>
          );
        })}
        <p className={st.small}>{t('note')}</p>
      </main>
    </>
  );
}
