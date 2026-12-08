import { href } from '@qlm/contracts';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { connectionRevokeAction } from '@/lib/actions/identity';
import { api } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('identity.connections');
  return { title: t('metaTitle') };
}

/**
 * H-17 Bağlı uygulamalar (G5). qLm hesabıyla girilen uygulamalar ve verilen izinler. Bağlantı kaldırılınca izin geri
 * alınır ve uygulamanın jetonları düşer; qLm hesabı etkilenmez.
 */
export default async function ConnectionsScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireViewer();
  const [t, ts, f, d] = await Promise.all([
    getTranslations('identity.connections'),
    getTranslations('identity.scope'),
    getFormatter(),
    api.connections(),
  ]);
  const scopes = (list: string[]) =>
    f.list(
      list.filter((x) => x !== 'openid').map((x) => (ts.has(x) ? ts(x) : x)),
      { type: 'conjunction' },
    );
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('toSettings'), href: href('H-12') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.text}>{t('lede')}</p>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}
        {d.connections.length === 0 ? (
          <p className={st.text}>{t('none')}</p>
        ) : (
          <table className={st.table}>
            <thead>
              <tr>
                <th scope="col">{t('colApp')}</th>
                <th scope="col">{t('colScopes')}</th>
                <th scope="col">{t('colAt')}</th>
                <td />
              </tr>
            </thead>
            <tbody>
              {d.connections.map((c) => (
                <tr key={c.clientId}>
                  <td>{c.name}</td>
                  <td>{scopes(c.scopes)}</td>
                  <td>{f.dateTime(new Date(c.grantedAt), { dateStyle: 'long' })}</td>
                  <td>
                    <ConfirmAction
                      label={t('revoke')}
                      consequence={t('revokeConsequence', { app: c.name })}
                      confirm={t('revokeConfirm')}
                      cancel={t('cancel')}
                      action={connectionRevokeAction}
                    >
                      <input type="hidden" name="clientId" value={c.clientId} />
                    </ConfirmAction>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </main>
    </>
  );
}
