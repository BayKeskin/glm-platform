import { type AlertKind, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import st from '@/components/studio/studio.module.css';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.home');
  return { title: t('metaTitle') };
}

/** Uyarının gideceği ekran; ekranı henüz olmayan uyarı bağlantısız, yalnızca sayıyla verilir. */
const target: Partial<Record<AlertKind, string>> = {
  overdue: href('Y-12'),
  empty_category: href('K-04'),
  fraud: href('K-08'),
  list_failed: href('K-08'),
  data_deadline: href('K-13'),
};

/** K-01 Yönetim ana sayfası. Görünüm göreve göre sınırlıdır: koruma vakalarının yalnızca sayısı görünür. */
export default async function AdminHome() {
  const viewer = await requireAdmin(
    'coordinator',
    'ustad',
    'data_officer',
    'safeguarding_officer',
    'legal_officer',
  );
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.home'),
    getTranslations('admin'),
    getFormatter(),
    api.adminDashboard(),
  ]);
  const when = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  const links: { code: Parameters<typeof href>[0]; roles: string[] }[] = [
    { code: 'K-02', roles: ['coordinator', 'ustad'] },
    { code: 'K-03', roles: ['coordinator', 'ustad', 'board_member'] },
    { code: 'K-04', roles: ['coordinator', 'ustad'] },
    { code: 'K-05', roles: ['coordinator', 'ustad'] },
    { code: 'K-06', roles: ['coordinator', 'ustad'] },
    { code: 'K-08', roles: ['coordinator', 'ustad', 'data_officer'] },
    { code: 'K-09', roles: ['coordinator', 'ustad', 'board_member'] },
    { code: 'K-10', roles: ['coordinator', 'ustad', 'data_officer'] },
    { code: 'K-11', roles: ['coordinator', 'ustad'] },
    { code: 'K-12', roles: ['safeguarding_officer'] },
    { code: 'K-13', roles: ['coordinator', 'ustad', 'legal_officer', 'data_officer'] },
    { code: 'K-14', roles: ['coordinator', 'ustad', 'data_officer', 'legal_officer'] },
    { code: 'K-15', roles: ['coordinator', 'ustad', 'data_officer', 'legal_officer'] },
    { code: 'K-17', roles: ['coordinator', 'ustad', 'legal_officer'] },
    { code: 'K-19', roles: ['coordinator', 'ustad', 'board_member'] },
    { code: 'K-20', roles: ['ustad'] },
    { code: 'K-07', roles: ['coordinator'] },
    { code: 'K-16', roles: ['coordinator'] },
    { code: 'K-18', roles: ['coordinator'] },
  ];
  const mine = links.filter((l) => l.roles.some((r) => (viewer.roles as string[]).includes(r)));

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <h1 className={st.title}>{t('title')}</h1>

        {d.season ? (
          <section className={st.section}>
            <p className={st.text}>
              {t('season', { name: d.season.name })}{' '}
              <StatusLabel kind="secondary">{ta(`status.${d.season.status}`)}</StatusLabel>
            </p>
            {d.season.nextStatus && (
              <p className={st.text}>
                {d.season.nextAt
                  ? t('next', {
                      to: ta(`status.${d.season.nextStatus}`),
                      at: when(d.season.nextAt),
                    })
                  : t('nextNoDate', { to: ta(`status.${d.season.nextStatus}`) })}
              </p>
            )}
          </section>
        ) : (
          <p className={st.text}>{t('noSeason')}</p>
        )}

        {d.today && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('todayTitle')}</h2>
            <p className={st.text}>
              {t('today', {
                accounts: d.today.newAccounts,
                incoming: d.today.incomingParts,
                published: d.today.publishedParts,
                readers: d.today.activeReaders,
              })}
            </p>
            {d.queue && (
              <p className={st.text}>
                {t('queue', { waiting: d.queue.waiting, overdue: d.queue.overdue })}
              </p>
            )}
          </section>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('alertsTitle')}</h2>
          {d.alerts.length === 0 ? (
            <p className={st.text}>{t('noAlerts')}</p>
          ) : (
            <ul className={s.plain}>
              {d.alerts.map((a) => {
                // Koruma vakaları yalnızca koruma sorumlusuna açıktır; diğer görevlilere sayı gösterilir.
                const to =
                  a.kind === 'safeguarding' &&
                  (viewer.roles as string[]).includes('safeguarding_officer')
                    ? href('K-12')
                    : target[a.kind];
                return (
                  <li key={a.kind} className={s.item}>
                    <span className={st.text}>{t(`alert_${a.kind}`, { n: a.count })}</span>
                    {to && <TextLink href={to}>{t('open')}</TextLink>}
                  </li>
                );
              })}
            </ul>
          )}
          {d.limited && <p className={st.small}>{t('limited')}</p>}
          {!d.limited && d.safeguardingOpen > 0 && (
            <p className={st.small}>{t('safeguardingNote')}</p>
          )}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('screensTitle')}</h2>
          <ul className={s.plain}>
            {mine.map((l) => (
              <li key={l.code}>
                <TextLink href={href(l.code)}>{ta(`screen_${l.code}`)}</TextLink>
              </li>
            ))}
          </ul>
        </section>

        {d.recent.length > 0 && (
          <section className={st.section}>
            <h2 className={st.heading}>{t('recentTitle')}</h2>
            <ul className={s.plain}>
              {d.recent.map((r) => (
                <li key={`${r.at}-${r.action}`} className={st.small}>
                  {t('recentLine', { at: when(r.at), actor: r.actor, action: r.action })}
                  {r.reason ? ` — ${r.reason}` : ''}
                </li>
              ))}
            </ul>
          </section>
        )}
      </main>
    </>
  );
}
