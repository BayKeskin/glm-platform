import { href } from '@qlm/contracts';
import { StatusLabel } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { ModerationRow } from '@/components/panel/ModerationRow';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('panel.comments');
  return { title: t('metaTitle') };
}

/** Y-07 Yorum denetim kuyruğu: çocukla ilgili yorumlar üstte; ret için neden zorunlu; hak kaldırma ve koruma bildirimi. */
export default async function CommentQueuePage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('comment_moderator', 'editor');
  const [t, f, q] = await Promise.all([
    getTranslations('panel.comments'),
    getFormatter(),
    api.commentQueue(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs
          items={
            viewer.roles.includes('editor') ? [{ label: t('toQueue'), href: href('Y-01') }] : []
          }
        />
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.text}>{t('size', { n: q.size })}</p>
        {q.backlog && (
          <p className={s.warn} role="alert">
            {t('backlog')}
          </p>
        )}
        {sp.hak && <p className={s.warn}>{t('banned')}</p>}
        {sp.koruma && <p className={s.warn}>{t('safeguarded')}</p>}
        {sp.hata && (
          <p className={s.warn}>
            {t(t.has(`error_${sp.hata}`) ? `error_${sp.hata}` : 'error_error')}
          </p>
        )}
        {q.items.length === 0 ? (
          <p className={s.text}>{t('empty')}</p>
        ) : (
          <ul className={s.list}>
            {q.items.map((c) => (
              <li key={c.commentId} className={s.section}>
                <p className={s.actions}>
                  <strong>
                    {c.workTitle} · {c.partNo}
                  </strong>
                  <StatusLabel kind={c.kind === 'reply' ? 'secondary' : 'accent'}>
                    {t(`kind_${c.kind}`)}
                  </StatusLabel>
                  <StatusLabel
                    kind={
                      c.flag === 'green'
                        ? 'green'
                        : c.flag === 'yellow'
                          ? 'yellow'
                          : c.flag === 'red'
                            ? 'red'
                            : 'secondary'
                    }
                  >
                    {t(`flag_${c.flag}`)}
                  </StatusLabel>
                  {(c.commenterMinor || c.authorMinor) && (
                    <StatusLabel kind="yellow">{t('child')}</StatusLabel>
                  )}
                </p>
                <p className={s.small}>
                  {t('byline', {
                    pen: c.commenter,
                    date: f.dateTime(new Date(c.createdAt), {
                      day: 'numeric',
                      month: 'long',
                      hour: '2-digit',
                      minute: '2-digit',
                    }),
                  })}
                  {c.priorViolations > 0 && ` · ${t('prior', { n: c.priorViolations })}`}
                  {c.commenterMinor && ` · ${t('commenterMinor')}`}
                  {c.authorMinor && ` · ${t('authorMinor')}`}
                </p>
                {c.likedAspect && (
                  <p className={s.text}>
                    <span className={s.small}>{t('liked')}</span> {c.likedAspect}
                  </p>
                )}
                {c.improvableAspect && (
                  <p className={s.text}>
                    <span className={s.small}>{t('improvable')}</span> {c.improvableAspect}
                  </p>
                )}
                {c.replyBody && <p className={s.text}>{c.replyBody}</p>}
                <ModerationRow commentId={c.commentId} version={c.version} />
              </li>
            ))}
          </ul>
        )}
      </main>
    </>
  );
}
