import { href, REPLY_MAX } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { hideCommenterAction, replyAction } from '@/lib/actions/panel';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.comments');
  return { title: t('metaTitle') };
}

/** S-10 Yorumlar ve yanıt. Yazar yorum silemez; uygunsuz bulursa şikâyet eder. Yorum başına tek yanıt yazılır. */
export default async function AuthorCommentsPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireViewer();
  const [t, f, data] = await Promise.all([
    getTranslations('studio.comments'),
    getFormatter(),
    orNotFound(api.authorComments(sp.workId || undefined)),
  ]);
  const workId = data.workId;
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <h1 className={s.title}>{t('title')}</h1>
        {data.works.length === 0 || !workId ? (
          <p className={s.text}>{t('noWorks')}</p>
        ) : (
          <>
            <form method="get" className={s.actions}>
              <Select
                name="workId"
                label={t('work')}
                defaultValue={workId}
                options={data.works.map((w) => ({ value: w.workId, label: w.title }))}
              />
              <TextLink submit>{t('show')}</TextLink>
            </form>
            <p className={s.text}>{t('unanswered', { n: data.unanswered })}</p>
            {data.parts.length === 0 && <p className={s.text}>{t('empty')}</p>}
            {data.parts.map((p) => (
              <section key={p.partNo} className={s.section}>
                <h2 className={s.heading}>
                  {p.title ? `${p.partNo}. ${p.title}` : t('partNo', { n: p.partNo })}
                </h2>
                <ul className={s.list}>
                  {p.comments.map((c) => (
                    <li key={c.id} className={s.section}>
                      <p className={s.small}>
                        {t('byline', {
                          pen: c.commenter,
                          date: f.dateTime(new Date(c.createdAt), {
                            day: 'numeric',
                            month: 'long',
                          }),
                        })}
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
                      {c.reply ? (
                        <p className={s.text}>
                          <span className={s.small}>{t('yourReply')}</span> {c.reply.body}{' '}
                          {c.reply.status === 'pending' && (
                            <StatusLabel kind="yellow">{t('pending')}</StatusLabel>
                          )}
                          {c.reply.status === 'rejected' && (
                            <StatusLabel kind="red">{t('rejected')}</StatusLabel>
                          )}
                        </p>
                      ) : (
                        <Form action={replyAction} submit={t('reply')} submitAsLink>
                          <input type="hidden" name="commentId" value={c.id} />
                          <input type="hidden" name="workId" value={workId} />
                          <TextArea
                            name="body"
                            label={t('replyLabel')}
                            maxLength={REPLY_MAX}
                            help={t('replyHelp', { max: REPLY_MAX })}
                          />
                        </Form>
                      )}
                      <div className={s.actions}>
                        <TextLink href={`${href('O-09')}?subjectType=comment&subjectId=${c.id}`}>
                          {t('report')}
                        </TextLink>
                        <form action={hideCommenterAction}>
                          <input type="hidden" name="commentId" value={c.id} />
                          <input type="hidden" name="workId" value={workId} />
                          <TextLink submit>{t('hide')}</TextLink>
                        </form>
                      </div>
                    </li>
                  ))}
                </ul>
              </section>
            ))}
            <p className={s.small}>{t('noDelete')}</p>
          </>
        )}
      </main>
    </>
  );
}
