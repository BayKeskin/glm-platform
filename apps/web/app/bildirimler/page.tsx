import { href } from '@qlm/contracts';
import { Kicker, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { redirect } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import e from '@/components/reader/engagement.module.css';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { readAllAction } from '@/lib/actions/engagement';
import { api } from '@/lib/api';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('notifications');
  return { title: t('title') };
}

/** O-13 Bildirimler. Bir bildirime dokunmak onu okundu sayar ve ilgili ekrana götürür. */
export default async function Notifications() {
  const [t, f, viewer] = await Promise.all([
    getTranslations('notifications'),
    getFormatter(),
    api.me(),
  ]);
  if (!viewer) redirect(href('H-10'));
  const page = await api.notifications();
  const text = (kind: string, params: Record<string, string>) =>
    t.has(`kind_${kind}`) ? t(`kind_${kind}`, params) : t('kind_other');
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.small}>
          {page.unread > 0 ? t('unread', { count: page.unread }) : t('allRead')}
        </p>
        <div className={s.actions}>
          {page.unread > 0 && (
            <form action={readAllAction}>
              <TextLink submit>{t('readAll')}</TextLink>
            </form>
          )}
          <TextLink href={href('H-13')}>{t('settings')}</TextLink>
        </div>

        {page.items.length === 0 ? (
          <p className={s.body}>{t('empty')}</p>
        ) : (
          <ul className={s.plain}>
            {page.items.map((n) => {
              const body = (
                <>
                  <span className={n.read ? e.text : s.rowTitle}>{text(n.kind, n.params)}</span>
                  <span className={s.small}>
                    {f.relativeTime(new Date(n.createdAt))}
                    {!n.read && ' · '}
                  </span>
                  {!n.read && <StatusLabel kind="accent">{t('unreadMark')}</StatusLabel>}
                </>
              );
              return (
                <li key={n.id} className={s.row}>
                  <Link href={`${href('O-13')}/${n.id}`} className={s.rowLink} prefetch={false}>
                    {body}
                  </Link>
                </li>
              );
            })}
          </ul>
        )}
      </main>
    </>
  );
}
