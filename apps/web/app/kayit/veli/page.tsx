import { href } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { inviteAction } from '@/lib/actions/guardian';
import { api } from '@/lib/api';

/** H-05 Veli bilgisi: 14-17 yaş hesabı veli onayı olmadan açılmaz (A2). */
export default async function GuardianInfo() {
  const acc = await requireAccount();
  if (acc.status !== 'pending_guardian') redirect(href('O-01'));
  const [t, viewer, state] = await Promise.all([
    getTranslations('guardian.info'),
    api.me(),
    api.guardianInvite(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.body}>{t('why')}</p>
        <p className={s.body}>{t('sees')}</p>
        <p className={s.body}>{t('closed')}</p>
        <Form action={inviteAction} submit={t('send')}>
          <Field
            name="contact"
            label={t('contact')}
            help={state.status === 'none' ? t('contactHelp') : t('contactChange')}
            autoComplete="off"
            maxLength={254}
            required
          />
          <Group name="relationship" legend={t('relationship')}>
            <Check type="radio" name="relationship" value="mother" label={t('mother')} />
            <Check type="radio" name="relationship" value="father" label={t('father')} />
            <Check
              type="radio"
              name="relationship"
              value="legal_guardian"
              label={t('legal_guardian')}
              defaultChecked
            />
          </Group>
        </Form>
      </main>
    </>
  );
}
