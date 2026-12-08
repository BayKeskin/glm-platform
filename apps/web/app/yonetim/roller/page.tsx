import { href, StaffRole } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { PostLink } from '@/components/admin/PostLink';
import { Check, Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  noncompetingAction,
  roleGrantAction,
  roleRevokeAction,
  verifyAction,
} from '@/lib/actions/admin';
import { teacherDecideAction } from '@/lib/actions/phase2';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.roles');
  return { title: t('metaTitle') };
}

/** K-06 Roller ve görevler: görevliler, bekleyen doğrulamalar, görev verme ve alma. */
export default async function RolesPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad');
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.roles'),
    getTranslations('admin'),
    getFormatter(),
    api.adminRoles(),
  ]);
  // Öğretmen doğrulaması aşağıdaki ayrı bölümde (A6); burada yalnızca kurumlar.
  const pendingInst = d.pending.filter((p) => p.kind !== 'teacher');
  const [tt, teachers] = await Promise.all([
    getTranslations('faz2.teachersAdmin'),
    viewer.roles.includes('coordinator') || viewer.roles.includes('ustad')
      ? api.adminTeachers()
      : Promise.resolve({ items: [] }),
  ]);
  const date = (iso: string) =>
    f.dateTime(new Date(iso), { day: 'numeric', month: 'long', year: 'numeric' });
  const roles = StaffRole.options.filter((r) => r !== 'ustad' || d.canGrantUstad);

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
          <h2 className={st.heading}>{t('listTitle')}</h2>
          <ul className={s.plain}>
            {d.items.map((r) => (
              <li key={r.id} className={s.item}>
                <span className={st.text}>
                  {t('line', { who: r.penName, role: t(`role_${r.role}`) })}
                  {r.languageCode ? ` · ${r.languageCode}` : ''}
                  {r.craftCode ? ` · ${r.craftCode}` : ''}
                  {r.seasonYear ? ` · ${r.seasonYear}` : ''}
                  {r.specialties.length ? ` · ${r.specialties.join(', ')}` : ''}
                </span>
                <span className={st.small}>
                  {t('since', { at: date(r.validFrom) })}
                  {r.validUntil ? ` ${t('until', { at: date(r.validUntil) })}` : ''}{' '}
                  <StatusLabel kind={r.twoFactor ? 'green' : 'yellow'}>
                    {r.twoFactor ? t('twoFactorOn') : t('twoFactorOff')}
                  </StatusLabel>
                </span>
                {(r.role !== 'ustad' || d.canGrantUstad) && (
                  <ConfirmAction
                    label={t('revoke')}
                    consequence={t('revokeConsequence', { who: r.penName })}
                    confirm={t('revokeConfirm')}
                    cancel={ta('cancel')}
                    action={roleRevokeAction}
                  >
                    <input type="hidden" name="roleId" value={r.id} />
                    <label className={st.small}>
                      {t('reason')}
                      <input name="reason" required minLength={5} />
                    </label>
                  </ConfirmAction>
                )}
              </li>
            ))}
          </ul>
        </section>

        {pendingInst.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('pendingTitle')}</h2>
            <ul className={s.plain}>
              {pendingInst.map((p) => (
                <li key={`${p.kind}-${p.id}`} className={s.item}>
                  <span className={st.text}>
                    {t(`pending_${p.kind}`, { name: p.name, who: p.who ?? '' })}
                  </span>
                  <PostLink action={verifyAction} fields={{ kind: p.kind, id: p.id }}>
                    {t('verify')}
                  </PostLink>
                </li>
              ))}
            </ul>
          </section>
        )}

        {teachers.items.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{tt('title')}</h2>
            <ul className={s.plain}>
              {teachers.items.map((m) => (
                <li key={`${m.institutionId}-${m.accountId}`} className={s.item}>
                  <span className={st.text}>
                    {tt('line', {
                      who: m.penName,
                      school: m.institutionName,
                      city: m.city ?? '',
                      position: m.position ?? '',
                    })}{' '}
                    <StatusLabel kind={m.status === 'approved' ? 'green' : 'yellow'}>
                      {tt(`status_${m.status}`)}
                    </StatusLabel>
                  </span>
                  <span className={st.small}>
                    {m.evidenceKind ? tt(`evidence_${m.evidenceKind}`) : ''} {m.evidence}
                    {m.institutionVerified ? '' : ` · ${tt('newSchool')}`}
                    {` · ${date(m.requestedAt)}`}
                  </span>
                  {m.status === 'pending' ? (
                    <span className={s.row}>
                      <PostLink
                        action={teacherDecideAction}
                        fields={{
                          institutionId: m.institutionId,
                          accountId: m.accountId,
                          action: 'approve',
                        }}
                      >
                        {tt('approve')}
                      </PostLink>
                      <ConfirmAction
                        label={tt('reject')}
                        consequence={tt('rejectConsequence', { who: m.penName })}
                        confirm={tt('rejectConfirm')}
                        cancel={ta('cancel')}
                        action={teacherDecideAction}
                      >
                        <input type="hidden" name="institutionId" value={m.institutionId} />
                        <input type="hidden" name="accountId" value={m.accountId} />
                        <input type="hidden" name="action" value="reject" />
                        <label className={st.small}>
                          {t('reason')}
                          <input name="reason" required minLength={5} />
                        </label>
                      </ConfirmAction>
                    </span>
                  ) : (
                    <ConfirmAction
                      label={tt('end')}
                      consequence={tt('endConsequence', { who: m.penName })}
                      confirm={tt('endConfirm')}
                      cancel={ta('cancel')}
                      action={teacherDecideAction}
                    >
                      <input type="hidden" name="institutionId" value={m.institutionId} />
                      <input type="hidden" name="accountId" value={m.accountId} />
                      <input type="hidden" name="action" value="end" />
                      <label className={st.small}>
                        {t('reason')}
                        <input name="reason" required minLength={5} />
                      </label>
                    </ConfirmAction>
                  )}
                </li>
              ))}
            </ul>
          </section>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('grantTitle')}</h2>
          <Form action={roleGrantAction} submit={t('grant')}>
            <Field name="penName" label={`${t('penName')} *`} />
            <Select
              name="role"
              label={`${t('role')} *`}
              options={roles.map((r) => ({ value: r, label: t(`role_${r}`) }))}
            />
            <Field name="languageCode" label={t('language')} defaultValue="tr" />
            <Field name="craftCode" label={t('craft')} help={t('craftHelp')} />
            <Field name="specialties" label={t('specialties')} help={t('specialtiesHelp')} />
            <Check name="seasonScoped" label={t('seasonScoped')} defaultChecked />
            <Field name="validUntil" type="datetime-local" label={t('validUntil')} />
            <Check name="moveWorksOutOfContest" label={t('moveWorks')} />
          </Form>
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('noncompetingTitle')}</h2>
          <Form action={noncompetingAction} submit={t('noncompeting')} submitAsLink>
            <Field name="penName" label={`${t('penName')} *`} />
            <TextArea name="reason" label={`${t('reason')} *`} rows={2} />
          </Form>
        </section>
      </main>
    </>
  );
}
