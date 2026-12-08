import {
  boardOnlySanctions,
  href,
  type SanctionAdminItem,
  SanctionKindAdmin,
} from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { sanctionApplyAction, sanctionLiftAction } from '@/lib/actions/protection';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
type T = Awaited<ReturnType<typeof getTranslations>>;

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.sanctions');
  return { title: t('metaTitle') };
}

/**
 * K-14 Yaptırımlar. Yarışmadan çıkarma, sonraki yıl yasağı ve ödül geri alma yalnızca sonuçlanmış bir kurul
 * kararı seçilerek uygulanır; veritabanı da bunu ister. Çocuk hesaplarında yalnızca rumuz görünür.
 */
export default async function SanctionsAdmin({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad', 'data_officer', 'legal_officer');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.sanctions'),
    getTranslations('admin'),
    getFormatter(),
    api.sanctions(sp.hesap),
  ]);
  const day = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const canApply = ['coordinator', 'ustad', 'data_officer'].some((r) =>
    (viewer.roles as string[]).includes(r),
  );
  const kinds = SanctionKindAdmin.options.filter(
    (k) => d.canApplyBoard || !boardOnlySanctions.includes(k),
  );
  const a = d.account;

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
          <h2 className={st.heading}>{t('activeTitle')}</h2>
          {d.active.length === 0 ? (
            <p className={st.text}>{t('noneActive')}</p>
          ) : (
            <List items={d.active} t={t} day={day} canLift={canApply} />
          )}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('accountTitle')}</h2>
          <form method="get" className={s.row}>
            <label className={st.small}>
              {t('penName')}
              <input name="hesap" defaultValue={sp.hesap ?? ''} required minLength={2} />
            </label>
            <TextLink submit>{t('lookup')}</TextLink>
          </form>
          {a && (
            <>
              <h3 className={st.heading}>{t('historyTitle', { who: a.penName })}</h3>
              {a.history.length === 0 ? (
                <p className={st.text}>{t('noHistory')}</p>
              ) : (
                <List items={a.history} t={t} day={day} canLift={canApply} />
              )}
              {canApply && (
                <Form action={sanctionApplyAction} submit={t('apply')} submitAsLink>
                  <input type="hidden" name="penName" value={a.penName} />
                  <Select
                    name="kind"
                    label={`${t('kind')} *`}
                    options={kinds.map((k) => ({ value: k, label: t(`kind_${k}`) }))}
                  />
                  <Field
                    name="reasonCode"
                    label={`${t('reasonCode')} *`}
                    help={t('reasonCodeHelp')}
                    maxLength={40}
                  />
                  <Select
                    name="workId"
                    label={t('subjectWork')}
                    help={t('subjectWorkHelp')}
                    options={[
                      { value: '', label: t('noWork') },
                      ...a.works.map((w) => ({ value: w.id, label: w.title })),
                    ]}
                  />
                  <Select
                    name="boardCaseId"
                    label={t('boardCase')}
                    help={t('boardCaseHelp')}
                    options={[
                      { value: '', label: t('noBoardCase') },
                      ...a.boardCases.map((c) => ({
                        value: c.id,
                        label: t('boardCaseLine', { label: c.label, at: day(c.decidedAt) }),
                      })),
                    ]}
                  />
                  <Field
                    name="days"
                    type="number"
                    label={t('days')}
                    help={t('daysHelp')}
                    min={1}
                    max={3650}
                  />
                  <TextArea
                    name="reason"
                    label={`${t('reason')} *`}
                    help={t('reasonHelp')}
                    rows={3}
                    maxLength={500}
                  />
                </Form>
              )}
            </>
          )}
        </section>

        {d.recent.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('recentTitle')}</h2>
            <List items={d.recent} t={t} day={day} canLift={false} />
          </section>
        )}
      </main>
    </>
  );
}

function List(props: {
  items: SanctionAdminItem[];
  t: T;
  day: (iso: string) => string;
  canLift: boolean;
}) {
  const { t, day } = props;
  return (
    <ul className={s.plain}>
      {props.items.map((x) => (
        <li key={x.id} className={s.item}>
          <span className={st.text}>
            {t('line', {
              who: x.penName,
              kind: t(`kind_${x.kind}`, { default: x.kind }),
              at: day(x.startsAt),
            })}{' '}
            <StatusLabel kind={x.active ? 'red' : 'secondary'}>
              {x.active ? t('active') : x.liftedAt ? t('lifted') : t('expired')}
            </StatusLabel>
          </span>
          <span className={st.small}>
            {x.endsAt ? t('until', { at: day(x.endsAt) }) : t('noEnd')}
            {x.subjectLabel ? ` · ${x.subjectLabel}` : ''} · {t('by', { who: x.imposedBy })}
          </span>
          <span className={st.small}>{t('reasonLine', { reason: x.reason })}</span>
          {x.appeal && (
            <span className={st.small}>{t(`appeal_${x.appeal}`, { default: x.appeal })}</span>
          )}
          {x.boardCaseId && <span className={st.small}>{t('boardBased')}</span>}
          {x.liftReason && (
            <span className={st.small}>{t('liftReasonLine', { reason: x.liftReason })}</span>
          )}
          {props.canLift && x.active && (
            <ConfirmAction
              label={t('lift')}
              consequence={t('liftConsequence', { who: x.penName })}
              confirm={t('liftConfirm')}
              cancel={t('cancel')}
              action={sanctionLiftAction}
            >
              <input type="hidden" name="id" value={x.id} />
              <input type="hidden" name="hesap" value={x.penName} />
              <label className={st.small}>
                {t('liftReason')}
                <input name="reason" required minLength={5} />
              </label>
            </ConfirmAction>
          )}
        </li>
      ))}
    </ul>
  );
}
