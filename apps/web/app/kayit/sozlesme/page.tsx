import { href } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { consentAction } from '@/lib/actions/account';
import { api } from '@/lib/api';
import { afterAuth } from '@/lib/session';

/** H-09 Sözleşme onayı: ilk kayıtta ve yeni sürüm yayımlandığında. */
export default async function Terms() {
  await requireAccount();
  const [t, f, viewer, pending] = await Promise.all([
    getTranslations('account.terms'),
    getFormatter(),
    api.me(),
    api.pendingConsents(),
  ]);
  if (!pending.documents.length) redirect(await afterAuth('home'));
  const date = (d: string) =>
    f.dateTime(new Date(d), { day: 'numeric', month: 'long', year: 'numeric' });
  const kindKey = (k: string) => (k === 'terms' ? 'terms' : 'privacy');
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{pending.isUpdate ? t('titleUpdate') : t('title')}</h1>
        {pending.documents.map((d) => (
          <section key={d.id} className={s.section}>
            <h2 className={s.small}>{d.title}</h2>
            <p className={s.small}>
              {t('version', { version: d.version, date: date(d.effectiveFrom) })}
            </p>
            <p className={s.body}>{d.body.split(/\n\s*\n/)[0]}</p>
            {d.changeSummary && pending.isUpdate && (
              <p className={s.note}>{t('changes', { text: d.changeSummary })}</p>
            )}
            <details>
              <summary>{t('full')}</summary>
              <p className={s.body}>{d.body}</p>
            </details>
          </section>
        ))}
        {pending.needsGuardian ? (
          <p className={s.body}>{t('waitingGuardian')}</p>
        ) : (
          <Form
            action={consentAction}
            submit={t('accept')}
            secondary={<TextLink href={href('O-01')}>{t('decline')}</TextLink>}
          >
            {pending.documents.map((d) => (
              <input key={d.id} type="hidden" name="doc" value={d.id} />
            ))}
            {pending.documents.map((d) => (
              <Check key={d.kind} name={kindKey(d.kind)} label={t(`accept_${kindKey(d.kind)}`)} />
            ))}
            {!pending.isUpdate && <Check name="announcements" label={t('announcements')} />}
          </Form>
        )}
      </main>
    </>
  );
}
