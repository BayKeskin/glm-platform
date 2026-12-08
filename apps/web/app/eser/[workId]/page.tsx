import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import Link from 'next/link';
import { getFormatter, getTranslations } from 'next-intl/server';
import { TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { ShareButton } from '@/components/reader/ShareButton';
import { SiteHeader } from '@/components/SiteHeader';
import { followAction, readingListAction } from '@/lib/actions/engagement';
import { critiqueReplyAction } from '@/lib/actions/phase3';
import { api, orNotFound } from '@/lib/api';

type Props = { params: Promise<{ workId: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const w = await orNotFound(api.work((await params).workId));
  const t = await getTranslations('workPage');
  return { title: t('metaTitle', { title: w.title, pen: w.penName }) };
}

/** O-05 Eser sayfası. Takip, okuma listesi, paylaş ve şikâyet ikincil eylemlerdir (D5, D6). */
export default async function WorkPage({ params }: Props) {
  const { workId } = await params;
  const [viewer, w, t, f, translations, critiques] = await Promise.all([
    api.me(),
    orNotFound(api.work(workId)),
    getTranslations(),
    getFormatter(),
    api.workTranslations(workId),
    api.workCritiques(workId),
  ]);
  const day = (d: string) =>
    f.dateTime(new Date(`${d}T12:00:00Z`), { day: 'numeric', month: 'long' });
  const first = w.parts[0]?.partNo ?? 1;
  const readHref = href('O-06', { workId, partNo: w.continuePartNo ?? first });
  const ai = w.aiDeclaration;
  const aiUses = ai
    ? (['spellcheck', 'ideation', 'other'] as const)
        .filter((k) => ai[k])
        .map((k) => t(`workPage.ai_${k}`))
    : [];

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>
          {t('workPage.kicker', {
            corner: t(`corner.${w.corner}`),
            level: w.levelName,
            language: t.has(`language.${w.languageCode}`)
              ? t(`language.${w.languageCode}`)
              : w.languageCode,
          })}
        </Kicker>
        <h1 className={s.cover}>{w.title}</h1>
        {w.synopsis && <p className={s.lede}>{w.synopsis}</p>}
        <div className={s.small}>
          {w.coAuthors.length > 1 ? (
            // Ortak eser: imza satırında bütün yazarlar rumuzla ve rolüyle (yalnızca yetişkin hesaplar ortak yazar olur)
            w.coAuthors.map((c, i) => (
              <span key={c.penName}>
                {i > 0 && ' · '}
                <Link href={href('O-12', { penName: c.penName })}>{c.penName}</Link> (
                {t(`workPage.role_${c.role}`)})
              </span>
            ))
          ) : (
            <Link href={href('O-12', { penName: w.penName })}>{w.penName}</Link>
          )}
        </div>
        {w.readTogether && <p className={s.note}>{t('workPage.readTogether')}</p>}
        <div className={s.actions}>
          <PrimaryButton href={readHref}>
            {t(w.continuePartNo ? 'workPage.continue' : 'workPage.read')}
          </PrimaryButton>
          {w.isAuthor && (
            <TextLink href={href('S-03', { workId })}>{t('workPage.openStudio')}</TextLink>
          )}
        </div>
        <div className={s.actions}>
          {viewer ? (
            <>
              <form action={followAction}>
                <input type="hidden" name="workId" value={workId} />
                <input type="hidden" name="on" value={w.following ? '0' : '1'} />
                <TextLink submit>
                  {t(w.following ? 'workPage.unfollow' : 'workPage.follow')}
                </TextLink>
              </form>
              <form action={readingListAction}>
                <input type="hidden" name="workId" value={workId} />
                <input type="hidden" name="on" value={w.inReadingList ? '0' : '1'} />
                <TextLink submit>
                  {t(w.inReadingList ? 'workPage.removeFromList' : 'workPage.addToList')}
                </TextLink>
              </form>
            </>
          ) : (
            <TextLink href={href('H-10')}>{t('workPage.loginToFollow')}</TextLink>
          )}
          <ShareButton
            path={href('O-05', { workId })}
            title={w.title}
            label={t('workPage.share')}
            copied={t('workPage.copied')}
          />
          {viewer && !w.isAuthor && (
            <TextLink href={`${href('O-09')}?tur=work&id=${workId}`}>
              {t('workPage.report')}
            </TextLink>
          )}
        </div>

        <div className={s.small}>
          {[
            t('workPage.stats', {
              status: t(`status.${w.status}`),
              parts: w.parts.length,
              readers: w.stats.readers,
            }),
            w.stats.likedPercent !== null
              ? t('workPage.liked', { percent: w.stats.likedPercent })
              : null,
          ]
            .filter(Boolean)
            .join(' · ')}
        </div>
        {(w.isNoncompeting || w.status === 'incomplete') && (
          <div className={s.options}>
            {w.isNoncompeting && <StatusLabel>{t('workPage.noncompeting')}</StatusLabel>}
            {w.status === 'incomplete' && (
              <StatusLabel kind="yellow">{t('workPage.outOfPrize')}</StatusLabel>
            )}
          </div>
        )}

        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('workPage.parts')}</h2>
          <ol className={s.plain}>
            {w.parts.map((p) => (
              <li key={p.partNo} className={s.row}>
                <Link href={href('O-06', { workId, partNo: p.partNo })} className={s.rowLink}>
                  <span className={s.rank}>{p.partNo}</span>
                  <span className={s.rowTitle}>
                    {p.title ?? t('workPage.partFallback', { no: p.partNo })}
                  </span>
                  <span className={s.small}>
                    {day(p.publishedAt)}
                    {p.read ? ` · ${t('workPage.readMark')}` : ''}
                  </span>
                </Link>
              </li>
            ))}
          </ol>
        </section>

        {translations.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('workPage.translations')}</h2>
            <ul className={s.plain}>
              {translations.map((x) => (
                <li key={x.workId} className={s.row}>
                  <Link href={href('O-05', { workId: x.workId })} className={s.rowLink}>
                    <span className={s.rowTitle}>
                      {x.languageName} · {x.title}
                    </span>
                    <span className={s.small}>
                      {t('workPage.translatedBy', { pen: x.translatorPenName })}
                      {x.machine ? ` · ${t('workPage.machine')}` : ''}
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        )}

        {critiques.items.length > 0 && (
          <section className={s.section}>
            <h2 className={s.sectionTitle}>{t('workPage.critiques')}</h2>
            {critiques.items.map((c) => (
              <article key={c.id}>
                <h3 className={s.rowTitle}>{c.title}</h3>
                {c.body.split(/\n{2,}/).map((para) => (
                  <p key={para.slice(0, 40)} className={s.body}>
                    {para}
                  </p>
                ))}
                <p className={s.small}>
                  {t('workPage.criticSigned', {
                    pen: c.criticPenName,
                    at: c.publishedAt ? day(c.publishedAt.slice(0, 10)) : '',
                  })}
                </p>
                {c.replyBody && (
                  <p className={s.body}>
                    <strong>{t('workPage.authorReply')}. </strong>
                    {c.replyBody}
                  </p>
                )}
                {c.canReply && (
                  <Form
                    action={critiqueReplyAction.bind(null, workId, c.id)}
                    submit={t('workPage.sendReply')}
                    submitAsLink
                  >
                    <TextArea
                      name="body"
                      label={t('workPage.replyLabel')}
                      help={t('workPage.replyHelp')}
                      maxLength={3000}
                      rows={4}
                    />
                  </Form>
                )}
              </article>
            ))}
          </section>
        )}

        <section className={s.section}>
          <h2 className={s.sectionTitle}>{t('workPage.masthead')}</h2>
          {ai && (
            <p className={s.body}>
              <strong>{t('workPage.ai')}. </strong>
              {ai.none || aiUses.length === 0
                ? t('workPage.aiNone')
                : t('workPage.aiUsed', { uses: f.list(aiUses, { type: 'conjunction' }) })}
              {ai.detail ? ` ${ai.detail}` : ''}
            </p>
          )}
          {w.listDates.length > 0 && (
            <p className={s.body}>
              <strong>{t('workPage.listHistory')}. </strong>
              {t('workPage.listHistoryBody', {
                dates: f.list(w.listDates.slice(0, 7).map(day).reverse(), { type: 'conjunction' }),
              })}
            </p>
          )}
        </section>
      </main>
    </>
  );
}
