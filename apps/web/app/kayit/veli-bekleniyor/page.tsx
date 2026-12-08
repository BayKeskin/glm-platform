import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { closeAccountAction, resendInviteAction } from '@/lib/actions/guardian';
import { api } from '@/lib/api';

/**
 * H-06 Veli onayı bekleniyor. Bu sürede yalnızca okunabilir. Asıl eylem okumaya başlamaktır;
 * davet süresi dolduysa ya da veli reddettiyse ekranın işi değişir.
 */
export default async function GuardianWaiting() {
  const acc = await requireAccount();
  if (acc.status !== 'pending_guardian') redirect(href('O-01'));
  const [t, f, viewer, state] = await Promise.all([
    getTranslations('guardian.waiting'),
    getFormatter(),
    api.me(),
    api.guardianInvite(),
  ]);
  if (state.status === 'none') redirect(href('H-05'));
  const date = (d: string | null) =>
    d ? f.dateTime(new Date(d), { day: 'numeric', month: 'long', year: 'numeric' }) : '';
  const days = state.expiresAt
    ? Math.max(0, Math.ceil((new Date(state.expiresAt).getTime() - Date.now()) / 86_400_000))
    : 0;

  if (state.status === 'rejected')
    return (
      <>
        <SiteHeader viewer={viewer} />
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t('rejectedTitle')}</h1>
          <p className={s.body}>{t('rejectedBody')}</p>
          <p className={s.body}>{t('rejectedClosed')}</p>
          <div className={s.actions}>
            <ConfirmAction
              label={t('closeLabel')}
              consequence={t('closeConsequence')}
              confirm={t('closeConfirm')}
              cancel={t('cancel')}
              action={closeAccountAction}
            />
          </div>
        </main>
      </>
    );

  const expired = state.status === 'expired';
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>
          {t('kicker')}{' '}
          <StatusLabel kind={expired ? 'yellow' : 'secondary'}>
            {t(expired ? 'statusExpired' : 'statusWaiting')}
          </StatusLabel>
        </Kicker>
        <h1 className={s.title}>{t(expired ? 'expiredTitle' : 'title')}</h1>
        <p className={s.body}>
          {t(expired ? 'expiredSent' : 'sent', {
            target: state.maskedContact ?? '',
            date: date(state.sentAt),
          })}
        </p>
        {!expired && <p className={s.body}>{t('valid', { days })}</p>}
        <h2 className={s.sectionTitle}>{t('canTitle')}</h2>
        <p className={s.body}>{t('can')}</p>
        <h2 className={s.sectionTitle}>{t('cannotTitle')}</h2>
        <p className={s.body}>{t('cannot')}</p>
        <div className={s.actions}>
          {expired ? (
            <Form action={resendInviteAction} submit={t('resendNew')}>
              {null}
            </Form>
          ) : (
            <PrimaryButton href={href('O-01')}>{t('read')}</PrimaryButton>
          )}
        </div>
        <div className={s.inline}>
          {!expired && (
            <Form action={resendInviteAction} submitAsLink submit={t('resend')}>
              {null}
            </Form>
          )}
          <TextLink href={href('H-05')}>{t('change')}</TextLink>
        </div>
      </main>
    </>
  );
}
