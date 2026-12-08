import { ApiKeyScope, href, OidcScope } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { Check, Field, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  apiKeyCreateAction,
  apiKeyRevokeAction,
  oauthClientCreateAction,
  oauthClientStatusAction,
} from '@/lib/actions/identity';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('identity.clients');
  return { title: t('metaTitle') };
}

/**
 * K-20 Uygulamalar ve dış anahtarlar (G5). Yalnızca Üstad: OIDC istemcisi kaydı, askıya alma, kapsamı sınırlı dış
 * anahtar üretme ve iptal. Sır ve anahtar bir kez gösterilir; her işlem denetim kaydına yazılır (API).
 */
export default async function ClientsScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('ustad');
  const [t, ts, f, d] = await Promise.all([
    getTranslations('identity.clients'),
    getTranslations('identity.scope'),
    getFormatter(),
    api.oauthClients(),
  ]);
  const day = (iso: string) => f.dateTime(new Date(iso), { dateStyle: 'long' });
  const scopeName = (x: string) => (ts.has(x) ? ts(x) : x);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: t('back'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.small}>
          {t('discovery', { url: `${d.issuer}/.well-known/openid-configuration` })}
        </p>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        {d.clients.length === 0 ? (
          <p className={st.text}>{t('none')}</p>
        ) : (
          <table className={st.table}>
            <thead>
              <tr>
                <th scope="col">{t('colApp')}</th>
                <th scope="col">{t('colType')}</th>
                <th scope="col">{t('colScopes')}</th>
                <th scope="col">{t('colMinors')}</th>
                <th scope="col">{t('colGrants')}</th>
                <th scope="col">{t('colStatus')}</th>
              </tr>
            </thead>
            <tbody>
              {d.clients.map((c) => (
                <tr key={c.id}>
                  <td>{c.name}</td>
                  <td>{t(`type_${c.type}`)}</td>
                  <td>{c.scopes.map(scopeName).join(', ') || '–'}</td>
                  <td>{c.allowsMinors ? t('minorsOpen') : t('minorsClosed')}</td>
                  <td>{c.type === 'service' ? '–' : f.number(c.grants)}</td>
                  <td>
                    <StatusLabel kind={c.status === 'active' ? 'green' : 'red'}>
                      {t(`status_${c.status}`)}
                    </StatusLabel>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}

        {d.clients.map((c) => (
          <section key={c.id} className={st.section}>
            <h2 className={st.heading}>{t('keysTitle', { app: c.name })}</h2>
            <p className={st.small}>{t('clientId', { id: c.id })}</p>
            {c.redirectUris.length > 0 && (
              <p className={st.small}>{t('redirects', { list: c.redirectUris.join(', ') })}</p>
            )}
            {c.keys.length === 0 ? (
              <p className={st.text}>{t('noKeys')}</p>
            ) : (
              <table className={st.table}>
                <thead>
                  <tr>
                    <th scope="col">{t('colPrefix')}</th>
                    <th scope="col">{t('colKeyScopes')}</th>
                    <th scope="col">{t('colExpires')}</th>
                    <th scope="col">{t('colLastUsed')}</th>
                    <td />
                  </tr>
                </thead>
                <tbody>
                  {c.keys.map((k) => (
                    <tr key={k.id}>
                      <td>{k.prefix}…</td>
                      <td>{k.scopes.map((x) => t(`keyScope_${x}`)).join(', ')}</td>
                      <td>{day(k.expiresAt)}</td>
                      <td>{k.lastUsedAt ? day(k.lastUsedAt) : t('never')}</td>
                      <td>
                        {k.revokedAt ? (
                          <StatusLabel kind="secondary">{t('revoked')}</StatusLabel>
                        ) : (
                          <ConfirmAction
                            label={t('keyRevoke', { prefix: k.prefix })}
                            consequence={t('keyRevokeConsequence')}
                            confirm={t('keyRevokeConfirm')}
                            cancel={t('cancel')}
                            action={apiKeyRevokeAction}
                          >
                            <input type="hidden" name="keyId" value={k.id} />
                          </ConfirmAction>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
            {c.status === 'active' && (
              <Form
                action={apiKeyCreateAction.bind(null, c.id)}
                submit={t('keyCreate')}
                submitAsLink
              >
                <Group name="keyScopes" legend={`${t('keyScopes')} *`}>
                  {ApiKeyScope.options.map((x) => (
                    <Check key={x} name="keyScopes" value={x} label={t(`keyScope_${x}`)} />
                  ))}
                </Group>
                <Field
                  name="days"
                  label={`${t('days')} *`}
                  type="number"
                  min={1}
                  max={365}
                  defaultValue={365}
                  help={t('daysHelp')}
                />
              </Form>
            )}
            <div className={s.stack}>
              <Form
                action={oauthClientStatusAction.bind(null, c.id)}
                submit={c.status === 'active' ? t('suspend') : t('activate')}
                submitAsLink
              >
                <input
                  type="hidden"
                  name="status"
                  value={c.status === 'active' ? 'suspended' : 'active'}
                />
                <Field name="reason" label={`${t('reason')} *`} help={t('reasonHelp')} />
                {c.status === 'active' && <p className={st.small}>{t('suspendNote')}</p>}
              </Form>
            </div>
          </section>
        ))}

        <section className={st.section}>
          <h2 className={st.heading}>{t('newTitle')}</h2>
          <Form action={oauthClientCreateAction} submit={t('create')}>
            <Field name="name" label={`${t('name')} *`} maxLength={80} />
            <Group name="type" legend={`${t('type')} *`}>
              {(['web', 'native', 'service'] as const).map((x, i) => (
                <Check
                  key={x}
                  type="radio"
                  name="type"
                  value={x}
                  label={t(`typeLabel_${x}`)}
                  defaultChecked={i === 0}
                />
              ))}
            </Group>
            <TextArea
              name="redirectUris"
              label={t('redirectUris')}
              help={t('redirectHelp')}
              rows={3}
              maxLength={5000}
            />
            <Group name="scopes" legend={`${t('scopes')} *`}>
              {OidcScope.options.map((x) => (
                <Check
                  key={x}
                  name="scopes"
                  value={x}
                  label={scopeName(x)}
                  defaultChecked={x === 'openid' || x === 'nickname' || x === 'age_band'}
                />
              ))}
            </Group>
            <Check name="allowsMinors" label={t('allowsMinors')} />
            <p className={st.small}>{t('minorsHelp')}</p>
          </Form>
          <p className={st.small}>{t('footer')}</p>
        </section>
      </main>
    </>
  );
}
