import { cornerGenre, corners, href } from '@qlm/contracts';
import { Kicker, Rule, TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group, Select } from '@/components/forms/Field';
import { Form, Suggestions } from '@/components/forms/Form';
import f from '@/components/forms/forms.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import {
  contactAction,
  contactVerifyAction,
  passwordAction,
  revokeSessionAction,
  settingsAction,
} from '@/lib/actions/account';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

/** H-12 Hesap ayarları. Şifre ve adres değişikliği, ekranın ayrı durumlarıdır (kendi tek düğmeleriyle). */
export default async function Settings({ searchParams }: Props) {
  const sp = await searchParams;
  const [acc, t, tc, fmt, viewer, data] = await Promise.all([
    requireAccount(),
    getTranslations('account.settings'),
    getTranslations('corner'),
    getFormatter(),
    api.me(),
    api.regions(),
  ]);
  const header = <SiteHeader viewer={viewer} />;
  const back = <TextLink href={href('H-12')}>{t('cancel')}</TextLink>;

  if (sp.degistir === 'sifre')
    return (
      <>
        {header}
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t('changePassword')}</h1>
          <Form action={passwordAction} submit={t('savePassword')} secondary={back}>
            <Field
              name="current"
              label={t('currentPassword')}
              type="password"
              autoComplete="current-password"
              required
            />
            <Field
              name="next"
              label={t('newPassword')}
              type="password"
              autoComplete="new-password"
              help={t('passwordHelp')}
              required
            />
            <Field
              name="next2"
              label={t('newPassword2')}
              type="password"
              autoComplete="new-password"
              required
            />
          </Form>
        </main>
      </>
    );
  if (sp.degistir === 'adres')
    return (
      <>
        {header}
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t('changeContact')}</h1>
          <p className={s.small}>{t('changeContactHelp')}</p>
          <Form action={contactAction} submit={t('sendCode')} secondary={back}>
            <Group name="channel" legend={t('channel')}>
              <Check type="radio" name="channel" value="email" label={t('email')} defaultChecked />
              <Check type="radio" name="channel" value="phone" label={t('phone')} />
            </Group>
            <Field name="address" label={t('newAddress')} autoComplete="email" required />
            <Field
              name="password"
              label={t('currentPassword')}
              type="password"
              autoComplete="current-password"
              required
            />
          </Form>
        </main>
      </>
    );
  if (sp.degistir === 'kod')
    return (
      <>
        {header}
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t('verifyTitle')}</h1>
          <Form action={contactVerifyAction} submit={t('verify')} secondary={back}>
            <Field
              name="code"
              label={t('code')}
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={7}
              required
            />
          </Form>
        </main>
      </>
    );

  const zones = Intl.supportedValuesOf('timeZone');
  const date = fmt.dateTime(new Date(`${acc.birthDate}T12:00:00Z`), {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
  const lock = acc.penNameLock;
  const lockText = lock
    ? lock.reason === 'season'
      ? t('lockSeason')
      : t('lockYearly', {
          date: fmt.dateTime(new Date(`${lock.until}T12:00:00Z`), {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
          }),
        })
    : undefined;
  return (
    <>
      {header}
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {sp.kaydedildi && (
          <p className={s.note}>
            {t(`saved_${sp.kaydedildi === 'sifre' ? 'password' : 'contact'}`)}
          </p>
        )}
        <p className={s.small}>
          <TextLink href={href('H-13')}>{t('notifications')}</TextLink> ·{' '}
          <TextLink href={href('H-14')}>{t('myData')}</TextLink> ·{' '}
          <TextLink href={href('H-17')}>{t('connections')}</TextLink>
        </p>
        <Form action={settingsAction} submit={t('save')}>
          <h2 className={s.small}>{t('appearance')}</h2>
          {lock ? (
            <>
              <input type="hidden" name="penName" value={acc.penName ?? ''} />
              <Field
                name="penNameShown"
                label={t('penName')}
                defaultValue={acc.penName}
                disabled
                help={lockText}
              />
            </>
          ) : (
            <Field
              name="penName"
              label={t('penName')}
              defaultValue={acc.penName}
              maxLength={24}
              required
            />
          )}
          <Suggestions label={t('suggestions')} />
          {!acc.isMinor && (
            <>
              <Check name="showRealName" label={t('showName')} defaultChecked={acc.showRealName} />
              <Field
                name="realName"
                label={t('realName')}
                defaultValue={acc.realName}
                maxLength={120}
                autoComplete="name"
              />
            </>
          )}
          <h2 className={s.small}>{t('contact')}</h2>
          <dl className={s.small}>
            <dt>{t('email')}</dt>
            <dd>
              {acc.email ?? t('none')} ·{' '}
              <TextLink href={`${href('H-12')}?degistir=adres`}>{t('change')}</TextLink>
            </dd>
            <dt>{t('phone')}</dt>
            <dd>{acc.phone ?? t('none')}</dd>
            <dt>{t('password')}</dt>
            <dd>
              {acc.passwordChangedAt
                ? t('passwordChanged', { date: fmt.relativeTime(new Date(acc.passwordChangedAt)) })
                : t('passwordNever')}{' '}
              · <TextLink href={`${href('H-12')}?degistir=sifre`}>{t('change')}</TextLink>
            </dd>
            <dt>{t('birth')}</dt>
            <dd>{t('birthReadonly', { date })}</dd>
          </dl>
          <h2 className={s.small}>{t('region')}</h2>
          <Select
            name="uiLanguage"
            label={t('uiLanguage')}
            defaultValue={acc.uiLanguage}
            options={data.languages.map((l) => ({ value: l.code, label: l.name }))}
          />
          <Select
            name="regionCode"
            label={t('country')}
            defaultValue={acc.regionCode}
            options={data.regions
              .filter((r) => r.isOpen || r.code === acc.regionCode)
              .map((r) => ({ value: r.code, label: r.name }))}
          />
          <Select
            name="timezone"
            label={t('timezone')}
            defaultValue={acc.timezone}
            options={zones.map((z) => ({ value: z, label: z.replace(/_/g, ' ') }))}
          />
          <Group name="lang" legend={t('contentLanguages')}>
            {data.languages.map((l) => (
              <Check
                key={l.code}
                name="lang"
                value={l.code}
                label={l.name}
                defaultChecked={acc.contentLanguages.includes(l.code)}
              />
            ))}
          </Group>
          <Group name="genre" legend={t('interests')}>
            {corners.map((c) => (
              <Check
                key={c}
                name="genre"
                value={cornerGenre[c]}
                label={tc(c)}
                defaultChecked={acc.interestGenres.includes(cornerGenre[c])}
              />
            ))}
          </Group>
          {acc.crafts.length > 0 && (
            <>
              <h2 className={s.small}>{t('ranks')}</h2>
              <p className={s.body}>{acc.crafts.map((c) => `${c.name}: ${c.rank}`).join(' · ')}</p>
            </>
          )}
          <h2 className={s.small}>{t('linked')}</h2>
          <p className={s.body}>
            {acc.linked.length
              ? acc.linked.map((l) => t(`linked_${l.relation}`, { label: l.label })).join(' · ')
              : t('noLinked')}
          </p>
        </Form>
        <Rule />
        <h2 className={s.small}>{t('devices')}</h2>
        <table className={f.table}>
          <thead>
            <tr>
              <th scope="col">{t('device')}</th>
              <th scope="col">{t('lastSeen')}</th>
              <th scope="col">
                <span className={f.srOnly}>{t('actions')}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {acc.sessions.map((x) => (
              <tr key={x.id}>
                <td>{x.current ? t('thisBrowser', { label: x.label }) : x.label}</td>
                <td>{fmt.relativeTime(new Date(x.lastSeenAt))}</td>
                <td>
                  {!x.current && (
                    <form action={revokeSessionAction}>
                      <input type="hidden" name="id" value={x.id} />
                      <TextLink submit>{t('revoke')}</TextLink>
                    </form>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </main>
    </>
  );
}
