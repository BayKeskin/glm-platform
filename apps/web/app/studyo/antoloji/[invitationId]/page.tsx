import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { requireAccount } from '@/lib/account';
import { anthologyRespondAction, anthologyWithdrawAction } from '@/lib/actions/phase2';
import { api, orNotFound } from '@/lib/api';

type Props = {
  params: Promise<{ invitationId: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.anthology');
  return { title: t('title') };
}

/**
 * S-14 Antoloji izni (E7). Yazar kapsamı okur, izin verir ya da vermez. 18 yaş altında yanıtı veli V-03'te
 * verir. Basımdan önce izin geri alınabilir.
 */
export default async function AnthologyScreen({ params, searchParams }: Props) {
  const { invitationId } = await params;
  const sp = await searchParams;
  await requireAccount();
  const [t, ta, f, viewer, d] = await Promise.all([
    getTranslations('faz2.anthology'),
    getTranslations('admin'),
    getFormatter(),
    api.me(),
    orNotFound(api.anthologyInvitation(invitationId)),
  ]);
  const open = d.status === 'invited' && !d.expired && !d.minor;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <h1 className={st.title}>{d.anthologyTitle}</h1>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        <p className={st.text}>
          {t('work', { title: d.workTitle })}{' '}
          <StatusLabel
            kind={
              d.status === 'licensed' ? 'green' : d.status === 'invited' ? 'yellow' : 'secondary'
            }
          >
            {t(`status_${d.expired && d.status === 'invited' ? 'no_response' : d.status}`)}
          </StatusLabel>
        </p>
        {d.scope && <p className={st.text}>{d.scope}</p>}
        {d.respondBy && (
          <p className={st.small}>
            {t('respondBy', {
              at: f.dateTime(new Date(d.respondBy), { day: 'numeric', month: 'long' }),
            })}
          </p>
        )}
        {d.minor && (
          <p className={st.text}>
            {t('minor')} {d.status === 'invited' && <span>{t('minorWait')}</span>}
          </p>
        )}
        {open && (
          <Form action={anthologyRespondAction.bind(null, invitationId)} submit={t('submit')}>
            <Group name="consent" legend={`${t('consent')} *`}>
              <Check type="radio" name="consent" value="yes" label={t('consentYes')} />
              <Check type="radio" name="consent" value="no" label={t('consentNo')} />
            </Group>
            <Group name="displayName" legend={t('displayName')}>
              <Check
                type="radio"
                name="displayName"
                value="pen_name"
                label={t('penName', { name: d.penName })}
                defaultChecked
              />
              {d.realName && (
                <Check
                  type="radio"
                  name="displayName"
                  value="real_name"
                  label={t('realName', { name: d.realName })}
                />
              )}
            </Group>
            <Field name="contact" label={t('contact')} help={t('contactHelp')} />
          </Form>
        )}
        {d.status === 'licensed' && (
          <>
            <p className={st.text}>{t('licensed', { name: d.displayName ?? d.penName })}</p>
            {!d.printed && !d.minor && (
              <ConfirmAction
                label={t('withdraw')}
                consequence={t('withdrawConsequence')}
                confirm={t('withdrawConfirm')}
                cancel={ta('cancel')}
                action={anthologyWithdrawAction}
              >
                <input type="hidden" name="id" value={invitationId} />
              </ConfirmAction>
            )}
          </>
        )}
        {d.minor && (
          <p className={st.small}>
            <TextLink href={href('S-01')}>{t('toStudio')}</TextLink>
          </p>
        )}
      </main>
    </>
  );
}
