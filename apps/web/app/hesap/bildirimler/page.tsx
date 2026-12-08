import { href } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import { Check, Field } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import f from '@/components/forms/forms.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { notificationsAction } from '@/lib/actions/account';
import { api } from '@/lib/api';

/** H-13 Bildirim ayarları: her tür için kanal, sessiz saatler, günlük üst sınır. */
export default async function Notifications() {
  await requireAccount();
  const [t, viewer, cur] = await Promise.all([
    getTranslations('account.notifications'),
    api.me(),
    api.notificationSettings(),
  ]);
  const channels = [
    ['inApp', t('inApp')],
    ['push', t('push')],
    ['email', t('email')],
  ] as const;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Kicker>
          {t('kicker')} · <TextLink href={href('H-12')}>{t('settings')}</TextLink>
        </Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.small}>{t('lede')}</p>
        <Form action={notificationsAction} submit={t('save')}>
          <input type="hidden" name="kinds" value={cur.kinds.map((k) => k.kind).join(',')} />
          <table className={f.table}>
            <thead>
              <tr>
                <th scope="col">{t('kind')}</th>
                {channels.map(([c, label]) => (
                  <th key={c} scope="col">
                    {label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {cur.kinds.map((k) => (
                <tr key={k.kind}>
                  <th scope="row">{t(`kind_${k.kind}`)}</th>
                  {channels.map(([c, label]) => {
                    const lockedCell = k.locked && c === 'inApp';
                    return (
                      <td key={c}>
                        <Check
                          name={`${k.kind}.${c}`}
                          label={`${t(`kind_${k.kind}`)}: ${label}`}
                          hideLabel
                          defaultChecked={k[c]}
                          disabled={lockedCell}
                        />
                        {lockedCell && <span className={s.small}>{t('locked')}</span>}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
          <h2 className={s.small}>{t('quiet')}</h2>
          <div className={f.row}>
            <Field name="quietFrom" type="time" label={t('from')} defaultValue={cur.quietFrom} />
            <Field name="quietTo" type="time" label={t('to')} defaultValue={cur.quietTo} />
            <Field
              name="limit"
              type="number"
              min={0}
              max={50}
              label={t('limit')}
              defaultValue={cur.dailyPushLimit}
            />
          </div>
          <p className={s.small}>{t('childNote')}</p>
        </Form>
      </main>
    </>
  );
}
