import { href } from '@qlm/contracts';
import { Kicker, Rule, TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { requestDecisionAction, revokeApprovalAction } from '@/lib/actions/guardian';
import { api } from '@/lib/api';

/**
 * V-03 Onaylar. Bekleyen talepler ve verilmiş onaylar. Her talep için onay ve ret ikincil eylemdir; ekranda
 * vurgu renkli düğme yoktur. Süresi geçen talep listeden düşer ve "yanıtsız" sayılır (izin yok).
 */
export default async function Approvals() {
  await requireAccount();
  const [t, f, viewer, a] = await Promise.all([
    getTranslations('guardian.approvals'),
    getFormatter(),
    api.me(),
    api.guardianApprovals(),
  ]);
  const date = (v: string) =>
    f.dateTime(new Date(v), { day: 'numeric', month: 'long', year: 'numeric' });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>
          {t('kicker')} · <TextLink href={href('V-01')}>{t('panel')}</TextLink>
        </Kicker>
        <h1 className={s.title}>{t('title')}</h1>

        <h2 className={s.sectionTitle}>{t('pendingTitle')}</h2>
        {a.requests.length === 0 ? (
          <p className={s.small}>{t('noPending')}</p>
        ) : (
          <ul className={s.plain}>
            {a.requests.map((r) => (
              <li key={r.id} className={s.card}>
                <span className={s.cardTitle}>{r.title}</span>
                <span className={s.small}>
                  {t('forChild', { child: r.childPenName })}
                  {r.dueAt ? ` · ${t('due', { date: date(r.dueAt) })}` : ''}
                </span>
                {r.detail && <span className={s.small}>{r.detail}</span>}
                <div className={s.inline}>
                  <Form action={requestDecisionAction} submitAsLink submit={t('approve')}>
                    <input type="hidden" name="requestId" value={r.id} />
                    <input type="hidden" name="decision" value="approve" />
                    {r.kind === 'public_name' && (
                      <Field
                        name="announceName"
                        label={t('announceName')}
                        help={t('announceHelp')}
                        defaultValue={r.announceName}
                        maxLength={120}
                      />
                    )}
                  </Form>
                  <Form action={requestDecisionAction} submitAsLink submit={t('reject')}>
                    <input type="hidden" name="requestId" value={r.id} />
                    <input type="hidden" name="decision" value="reject" />
                  </Form>
                </div>
              </li>
            ))}
          </ul>
        )}
        <p className={s.small}>{t('defaultNote')}</p>
        <Rule />

        <h2 className={s.sectionTitle}>{t('givenTitle')}</h2>
        {a.given.length === 0 ? (
          <p className={s.small}>{t('noGiven')}</p>
        ) : (
          <ul className={s.plain}>
            {a.given.map((g) => (
              <li key={`${g.type}-${g.id}`} className={s.card}>
                <span className={s.cardTitle}>{g.title}</span>
                <span className={s.small}>
                  {t('givenMeta', { child: g.childPenName, date: date(g.grantedAt) })}
                </span>
                <ConfirmAction
                  label={t('revoke')}
                  consequence={t(
                    g.type === 'link' ? 'revokeLinkConsequence' : 'revokeConsequence',
                    {
                      child: g.childPenName,
                    },
                  )}
                  confirm={t('revokeConfirm')}
                  cancel={t('cancel')}
                  action={revokeApprovalAction}
                >
                  <input type="hidden" name="type" value={g.type} />
                  <input type="hidden" name="id" value={g.id} />
                  {g.type === 'link' && (
                    <fieldset className={s.confirm}>
                      <legend className={s.small}>{t('worksChoice')}</legend>
                      <Check
                        type="radio"
                        name="works"
                        value="keep"
                        label={t('keepWorks')}
                        defaultChecked
                      />
                      <Check type="radio" name="works" value="remove" label={t('removeWorks')} />
                    </fieldset>
                  )}
                </ConfirmAction>
              </li>
            ))}
          </ul>
        )}
      </main>
    </>
  );
}
