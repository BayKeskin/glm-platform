import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { AnthologySection } from '@/components/admin/AnthologySection';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { SeasonPicker } from '@/components/admin/SeasonPicker';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { deliveryAction, guardianNameAction, revokeAction } from '@/lib/actions/judging';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';
import { categoryLabel, judgingSeason } from '@/lib/judging';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.awards');
  return { title: t('metaTitle') };
}

/**
 * K-11 Ödül ve antoloji. Ödül teslimi ve ilanda görünecek ad (yetişkinde kendi tercihi, çocukta veli izni).
 * Ödül yalnızca sonuçlanmış bir kurul dosyasıyla geri alınır; sıradaki eser kendiliğinden yükselir.
 * Antoloji seçimi ve izin daveti koordinatörün (AnthologySection).
 */
export default async function AwardsAdmin({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad');
  const [t, ta, tr, f, season] = await Promise.all([
    getTranslations('admin.awards'),
    getTranslations('admin'),
    getTranslations(),
    getFormatter(),
    judgingSeason(sp.sezon),
  ]);
  const d = season.id ? await api.adminAwards(season.id) : null;
  const sezon = season.id ?? '';
  const day = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <SeasonPicker path={href('K-11')} seasons={season.page.seasons} selected={season.id} />
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        {(!d || d.items.length === 0) && <p className={st.text}>{t('empty')}</p>}
        {d && d.items.length > 0 && (
          <ul className={s.plain}>
            {d.items.map((a) => (
              <li key={a.awardId} className={s.item}>
                <span>
                  <strong>{t(`kind_${a.kind}`)}</strong> · {categoryLabel(tr, a, true)}
                </span>
                <span>
                  {t('workLine', { title: a.workTitle, pen: a.penName })}
                  {a.promoted && ` · ${t('promoted')}`}
                </span>
                <span className={st.small}>
                  {t(`name_${a.nameStatus}`)}
                  {a.announcedAt && ` · ${t('announced', { at: day(a.announcedAt) })}`}
                </span>
                {a.revokedAt ? (
                  <span>
                    <StatusLabel kind="red">{t('revoked', { at: day(a.revokedAt) })}</StatusLabel>
                    {a.revokeReason && <span className={st.small}> {a.revokeReason}</span>}
                  </span>
                ) : (
                  <>
                    <span>
                      <StatusLabel
                        kind={
                          a.delivery === 'delivered'
                            ? 'green'
                            : a.delivery === 'declined'
                              ? 'secondary'
                              : 'yellow'
                        }
                      >
                        {t(`delivery_${a.delivery}`)}
                      </StatusLabel>
                      {a.contactedAt && ` · ${t('contacted', { at: day(a.contactedAt) })}`}
                      {a.deliveryNote && ` · ${a.deliveryNote}`}
                      {!a.contactable && ` · ${t('notContactable')}`}
                    </span>
                    <form action={deliveryAction} className={s.row}>
                      <input type="hidden" name="sezon" value={sezon} />
                      <input type="hidden" name="awardId" value={a.awardId} />
                      <label className={st.small}>
                        {t('deliveryStatus')}
                        <select
                          name="status"
                          defaultValue={a.delivery === 'pending' ? 'contacted' : a.delivery}
                        >
                          <option value="contacted">{t('delivery_contacted')}</option>
                          <option value="delivered">{t('delivery_delivered')}</option>
                          <option value="declined">{t('delivery_declined')}</option>
                        </select>
                      </label>
                      <label className={st.small}>
                        {t('deliveryNote')}
                        <input name="note" maxLength={1000} />
                      </label>
                      <TextLink submit>{t('deliverySave')}</TextLink>
                    </form>
                    {a.child &&
                      (a.nameStatus === 'guardian_none' ||
                        a.nameStatus === 'guardian_rejected') && (
                        <PostLink
                          action={guardianNameAction}
                          fields={{ awardId: a.awardId, sezon }}
                        >
                          {t('askGuardian')}
                        </PostLink>
                      )}
                    {a.boardCases.length === 0 ? (
                      <span className={st.small}>{t('noBoardCase')}</span>
                    ) : (
                      <ConfirmAction
                        label={t('revoke')}
                        consequence={t('revokeConsequence')}
                        confirm={t('revokeConfirm')}
                        cancel={t('cancel')}
                        action={revokeAction}
                      >
                        <input type="hidden" name="sezon" value={sezon} />
                        <input type="hidden" name="awardId" value={a.awardId} />
                        <label className={st.small}>
                          {t('boardCase')}
                          <select name="boardCaseId">
                            {a.boardCases.map((b) => (
                              <option key={b.id} value={b.id}>
                                {t('boardCaseLine', { label: b.label, at: day(b.decidedAt) })}
                              </option>
                            ))}
                          </select>
                        </label>
                        <label className={st.small}>
                          {t('revokeReason')}
                          <input name="reason" required minLength={10} maxLength={1000} />
                        </label>
                      </ConfirmAction>
                    )}
                  </>
                )}
              </li>
            ))}
          </ul>
        )}
        {season.id && viewer.roles.includes('coordinator') && (
          <AnthologySection seasonId={season.id} />
        )}
      </main>
    </>
  );
}
