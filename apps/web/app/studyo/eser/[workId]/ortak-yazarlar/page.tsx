import { ContributorRole, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Field, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  contributorInviteAction,
  contributorRemoveAction,
  contributorSharesAction,
} from '@/lib/actions/coauthor';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = {
  params: Promise<{ workId: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('coauthor');
  return { title: t('metaTitle') };
}

const kindOf = (s: string) =>
  s === 'accepted'
    ? 'green'
    : s === 'invited'
      ? 'yellow'
      : s === 'declined'
        ? 'red'
        : ('secondary' as const);

/** Baz puan (10000 = yüzde yüz) → yüzde metni: 3333 → "33,33". */
const pct = (bp: number) => (bp / 100).toLocaleString('tr-TR', { maximumFractionDigits: 2 });

/**
 * S-19 Ortak yazarlar ve paylar (ortak eser). Sorumlu yazar rumuzla davet eder ve ödül paylarını önerir; katkıcı payını
 * S-20'de onaylayarak kabul eder. İlk gönderimde paylar kilitlenir; sonra yalnızca koordinatör değiştirir.
 */
export default async function ContributorsScreen({ params, searchParams }: Props) {
  const [{ workId }, sp] = await Promise.all([params, searchParams]);
  const viewer = await requireViewer();
  const [t, p] = await Promise.all([
    getTranslations('coauthor'),
    orNotFound(api.contributors(workId)),
  ]);
  const active = p.rows.filter((r) => r.status === 'invited' || r.status === 'accepted');
  const others = active.filter((r) => !r.isLead);
  const lead = p.rows.find((r) => r.isLead);
  // Sorumlu yazar kendi dallarından birini seçer; davet edilenin rolü onun dalıyla API'de denetlenir.
  const leadRoles = p.roles.map((r) => ({ value: r, label: t(`role_${r}`) }));
  const roleOptions = ContributorRole.options.map((r) => ({ value: r, label: t(`role_${r}`) }));
  const editable = p.isLead && !p.locked;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs
          items={[
            p.isLead
              ? { label: t('toWork'), href: href('S-03', { workId }) }
              : { label: t('toStudio'), href: href('S-01') },
          ]}
        />
        <h1 className={st.title}>{p.workTitle}</h1>
        <p className={st.lede}>{t('lede')}</p>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('title')}</h2>
          {p.rows.length === 0 ? (
            <p className={st.text}>{t('solo')}</p>
          ) : (
            <table className={st.table}>
              <thead>
                <tr>
                  <th scope="col">{t('colPen')}</th>
                  <th scope="col">{t('colRole')}</th>
                  <th scope="col">{t('colShare')}</th>
                  <th scope="col">{t('colStatus')}</th>
                </tr>
              </thead>
              <tbody>
                {p.rows.map((r) => (
                  <tr key={r.accountId}>
                    <td>
                      {r.isMe ? t('you', { pen: r.penName }) : r.penName}
                      {r.isLead && <span className={st.small}> · {t('lead')}</span>}
                    </td>
                    <td>{t(`role_${r.role}`)}</td>
                    <td>{t('share', { value: pct(r.shareBp) })}</td>
                    <td>
                      <StatusLabel kind={kindOf(r.status)}>{t(`status_${r.status}`)}</StatusLabel>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          {p.locked ? (
            <p className={st.text}>{t('locked')}</p>
          ) : (
            others.length > 0 && <p className={st.small}>{t(p.ready ? 'ready' : 'notReady')}</p>
          )}
          {!p.isLead && (
            <p className={st.text}>
              {t('notLead')} <TextLink href={href('S-20')}>{t('toInvitations')}</TextLink>
            </p>
          )}
        </section>

        {editable && others.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('sharesTitle')}</h2>
            <Form
              action={contributorSharesAction.bind(null, workId)}
              submit={t('sharesSave')}
              submitAsLink={p.canInvite}
            >
              {lead && <input type="hidden" name="accountId" value={lead.accountId} />}
              {lead && (
                <Field
                  name={`share_${lead.accountId}`}
                  label={t('shareField', { pen: lead.penName })}
                  defaultValue={pct(lead.shareBp)}
                  inputMode="text"
                  maxLength={6}
                  help={t('leadShare', { value: pct(lead.shareBp) })}
                />
              )}
              {others.map((r) => (
                <div key={r.accountId}>
                  <input type="hidden" name="accountId" value={r.accountId} />
                  <Field
                    name={`share_${r.accountId}`}
                    label={t('shareField', { pen: r.penName })}
                    defaultValue={pct(r.shareBp)}
                    inputMode="text"
                    maxLength={6}
                  />
                </div>
              ))}
              <p className={st.small}>{t('sharesHelp')}</p>
            </Form>
            {others.map((r) => (
              <ConfirmAction
                key={r.accountId}
                label={t('remove', { pen: r.penName })}
                consequence={t('removeConsequence', { pen: r.penName })}
                confirm={t('removeConfirm')}
                cancel={t('cancel')}
                action={contributorRemoveAction}
              >
                <input type="hidden" name="workId" value={workId} />
                <input type="hidden" name="accountId" value={r.accountId} />
              </ConfirmAction>
            ))}
          </section>
        )}

        {editable && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('inviteTitle')}</h2>
            {!p.canInvite ? (
              <p className={st.text}>{t('full')}</p>
            ) : (
              <Form action={contributorInviteAction.bind(null, workId)} submit={t('invite')}>
                <Field name="penName" label={`${t('penName')} *`} maxLength={80} />
                <Select name="role" label={`${t('role')} *`} options={roleOptions} />
                <Field
                  name="share"
                  label={`${t('shareInvite')} *`}
                  inputMode="text"
                  maxLength={6}
                />
                {!lead && (
                  <Select name="leadRole" label={`${t('leadRole')} *`} options={leadRoles} />
                )}
                <p className={st.small}>{t('inviteHelp')}</p>
              </Form>
            )}
          </section>
        )}
      </main>
    </>
  );
}
