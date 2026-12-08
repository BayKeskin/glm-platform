import { cornerGenre, corners, href } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form, Suggestions } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { profileAction } from '@/lib/actions/account';
import { api } from '@/lib/api';

/** H-08 Profil kurulumu. 18 yaş altında gerçek ad alanı hiç gösterilmez. */
export default async function Profile() {
  const acc = await requireAccount();
  if (acc.status === 'active') redirect(href('H-12'));
  const [t, tc, data, viewer] = await Promise.all([
    getTranslations('account.profile'),
    getTranslations('corner'),
    api.regions(),
    api.me(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t(acc.isMinor ? 'kickerTeen' : 'kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.small}>{t(acc.isMinor ? 'publicMinor' : 'public')}</p>
        <Form action={profileAction} submit={t('next')}>
          <Field
            name="penName"
            label={t('penName')}
            defaultValue={acc.penName}
            help={t('penNameHelp')}
            maxLength={24}
            autoComplete="nickname"
            required
          />
          <Suggestions label={t('suggestions')} />
          <Group name="lang" legend={t('languages')}>
            {data.languages.map((l) => (
              <Check
                key={l.code}
                name="lang"
                value={l.code}
                label={l.name}
                defaultChecked={
                  acc.contentLanguages.length
                    ? acc.contentLanguages.includes(l.code)
                    : l.code === acc.uiLanguage
                }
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
          {!acc.isMinor && (
            <>
              <Check name="showRealName" label={t('showName')} defaultChecked={acc.showRealName} />
              <Field
                name="realName"
                label={t('realName')}
                help={t('realNameHelp')}
                defaultValue={acc.realName}
                maxLength={120}
                autoComplete="name"
              />
            </>
          )}
        </Form>
      </main>
    </>
  );
}
