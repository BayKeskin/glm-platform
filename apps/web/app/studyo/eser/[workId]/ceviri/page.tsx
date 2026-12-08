import { href, type TranslationRow } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  translationClaimAction,
  translationGrantAction,
  translationReleaseAction,
  translationRevokeAction,
} from '@/lib/actions/phase3';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = {
  params: Promise<{ workId: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz3.translation');
  return { title: t('metaTitle') };
}

const kindOf = (s: TranslationRow['status']) =>
  s === 'active'
    ? 'green'
    : s === 'lapsed'
      ? 'yellow'
      : s === 'revoked'
        ? 'red'
        : ('secondary' as const);

/**
 * S-16 Çeviri yönetimi (G1). Asıl yazar çeviriye izin verir ve hedef dilleri seçer; çevirmen dalında basamağı olan
 * kullanıcı üstlenir. Çeviri asıl esere bağlı ayrı bir eserdir; yarışmaya ve listelere girmez.
 */
export default async function TranslationScreen({ params, searchParams }: Props) {
  const [{ workId }, sp] = await Promise.all([params, searchParams]);
  const viewer = await requireViewer();
  const [t, ta, f, p] = await Promise.all([
    getTranslations('faz3.translation'),
    getTranslations('admin'),
    getFormatter(),
    orNotFound(api.translationPage(workId)),
  ]);
  const o = p.owner;
  const tr = p.translator;
  const day = (iso: string) => f.dateTime(new Date(iso), { day: 'numeric', month: 'long' });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs
          items={[
            o
              ? { label: t('toWork'), href: href('S-03', { workId }) }
              : { label: t('toStudio'), href: href('S-01') },
          ]}
        />
        <h1 className={st.title}>{o ? o.workTitle : t('title')}</h1>
        <p className={st.text}>{t('lede')}</p>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        {o && (
          <>
            <section className={st.section}>
              <h2 className={st.heading}>{t('translations')}</h2>
              {o.rows.length === 0 ? (
                <p className={st.text}>{t('none')}</p>
              ) : (
                <table className={st.table}>
                  <thead>
                    <tr>
                      <th scope="col">{t('colLanguage')}</th>
                      <th scope="col">{t('colTranslator')}</th>
                      <th scope="col">{t('colStatus')}</th>
                      <th scope="col">{t('colPublished')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {o.rows.map((r) => (
                      <tr key={r.language}>
                        <td>{r.languageName}</td>
                        <td>{r.translatorPenName ?? '–'}</td>
                        <td>
                          <StatusLabel kind={kindOf(r.status)}>
                            {t(`status_${r.status}`)}
                          </StatusLabel>
                          {r.machine && <> {t('machine')}</>}
                          {r.status === 'lapsed' && r.endedAt && (
                            <span className={st.small}>
                              {' '}
                              {t('lapsedOn', { at: day(r.endedAt) })}
                            </span>
                          )}
                        </td>
                        <td>
                          {r.claimId
                            ? t('parts', { done: r.publishedParts, all: r.originalParts })
                            : '–'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
              {o.rows.some((r) => r.status === 'lapsed') && (
                <p className={st.small}>{t('lapsedNote', { days: p.lapseDays })}</p>
              )}
            </section>

            <section className={st.section}>
              <h2 className={st.heading}>{t('permission')}</h2>
              {o.granted ? (
                <p className={st.text}>{t('granted')}</p>
              ) : o.revokedAt ? (
                <p className={st.text}>{t('revoked', { at: day(o.revokedAt) })}</p>
              ) : (
                <p className={st.text}>{t('notGranted')}</p>
              )}
              <Form
                action={translationGrantAction.bind(null, workId)}
                submit={o.granted ? t('update') : t('grant')}
              >
                <Group name="languages" legend={t('targets')}>
                  {o.options.map((l) => (
                    <Check
                      key={l.code}
                      name="languages"
                      value={l.code}
                      label={l.name}
                      defaultChecked={o.languages.includes(l.code)}
                    />
                  ))}
                </Group>
                {o.closed.length > 0 && (
                  <p className={st.small}>
                    {t('closed', {
                      names: f.list(
                        o.closed.map((l) => l.name),
                        { type: 'conjunction' },
                      ),
                    })}
                  </p>
                )}
                <Check
                  name="allowMachine"
                  label={t('machineAllow')}
                  defaultChecked={o.allowMachine}
                />
                <Check name="consent" label={`${t('consent')} *`} />
              </Form>
              {o.granted && (
                <ConfirmAction
                  label={t('revoke')}
                  consequence={t('revokeConsequence')}
                  confirm={t('revokeConfirm')}
                  cancel={ta('cancel')}
                  action={translationRevokeAction}
                >
                  <input type="hidden" name="workId" value={workId} />
                  <Group name="onRevoke" legend={t('onRevoke')}>
                    <Check
                      type="radio"
                      name="onRevoke"
                      value="keep"
                      label={t('keep')}
                      defaultChecked
                    />
                    <Check type="radio" name="onRevoke" value="remove" label={t('remove')} />
                  </Group>
                </ConfirmAction>
              )}
            </section>
          </>
        )}

        {tr && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('translatorView')}</h2>
            {!tr.eligible && <p className={st.text}>{t('notEligible')}</p>}
            {tr.mine.length > 0 && (
              <ul className={st.list}>
                {tr.mine.map((c) => (
                  <li key={c.claimId} className={st.item}>
                    <span className={st.itemMain}>
                      {c.workTitle} · {c.languageName}
                    </span>
                    <StatusLabel kind={kindOf(c.status)}>{t(`status_${c.status}`)}</StatusLabel>
                    {c.machine && <span className={st.small}>{t('machine')}</span>}
                    {c.status === 'active' ? (
                      <>
                        {c.lapsesAt && (
                          <span className={st.small}>{t('lapsesAt', { at: day(c.lapsesAt) })}</span>
                        )}
                        <TextLink href={href('S-03', { workId: c.translationWorkId })}>
                          {t('write')}
                        </TextLink>
                        <ConfirmAction
                          label={t('release')}
                          consequence={t('releaseConsequence')}
                          confirm={t('releaseConfirm')}
                          cancel={ta('cancel')}
                          action={translationReleaseAction}
                        >
                          <input type="hidden" name="workId" value={workId} />
                          <input type="hidden" name="claimId" value={c.claimId} />
                        </ConfirmAction>
                      </>
                    ) : c.status === 'lapsed' ? (
                      <span className={st.small}>{t('lapsedNote', { days: p.lapseDays })}</span>
                    ) : null}
                  </li>
                ))}
              </ul>
            )}
            {tr.eligible &&
              (tr.open.length === 0 ? (
                <p className={st.text}>{t('noOpen')}</p>
              ) : (
                <>
                  <h3 className={st.heading}>{t('open')}</h3>
                  {tr.open.map((x) => (
                    <Form
                      key={`${x.workId}-${x.targetLanguage}`}
                      action={translationClaimAction}
                      submit={t('claim')}
                      submitAsLink
                    >
                      <input type="hidden" name="workId" value={x.workId} />
                      <input type="hidden" name="language" value={x.targetLanguage} />
                      <p className={st.text}>
                        {t('openRow', { title: x.title, pen: x.penName, target: x.targetName })}
                      </p>
                      <Field name="title" label={`${t('translatedTitle')} *`} maxLength={200} />
                      {x.machineAllowed && <Check name="machine" label={t('machineClaim')} />}
                      <Check name="accept" label={`${t('accept')} *`} />
                    </Form>
                  ))}
                </>
              ))}
          </section>
        )}
      </main>
    </>
  );
}
