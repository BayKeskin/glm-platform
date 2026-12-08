import { type Doc, href } from '@qlm/contracts';
import { Kicker, PrimaryButton, Prose, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { CommentsSection } from '@/components/reader/CommentsSection';
import { ProgressReporter } from '@/components/reader/ProgressReporter';
import { ReadingShell } from '@/components/reader/ReadingShell';
import s from '@/components/reader/reader.module.css';
import r from '@/components/reader/reading.module.css';
import { VoteSection } from '@/components/reader/VoteSection';
import { SiteHeader } from '@/components/SiteHeader';
import { ApiFailure, api, orNotFound } from '@/lib/api';

type Props = { params: Promise<{ workId: string; partNo: string }> };

/** Çocuk hesabında günlük okuma süresi dolduysa API 403 daily_limit döner: metin yerine mola ekranı. */
const isBreak = (e: unknown) =>
  e instanceof ApiFailure && e.status === 403 && e.body?.error.code === 'daily_limit';

async function load({ params }: Props) {
  const { workId, partNo } = await params;
  const n = Number(partNo);
  if (!Number.isInteger(n) || n < 1) notFound();
  try {
    return await orNotFound(api.part(workId, n));
  } catch (e) {
    if (isBreak(e)) return null;
    throw e;
  }
}

export async function generateMetadata(p: Props): Promise<Metadata> {
  const part = await load(p);
  if (!part) return { title: (await getTranslations('guardian.break'))('metaTitle') };
  const t = await getTranslations('partPage');
  return { title: t('metaTitle', { work: part.workTitle, no: part.partNo }) };
}

/**
 * O-06 Bölüm okuma. Üst çubuk yoktur (tuval tutarsızlığı 1, docs/kararlar.md). Bölüm sonunda oy (O-07, #oy)
 * ve yorumlar (O-08, #yorumlar) açılır; ikisi de okuma sunucuca doğrulanana dek kapalıdır.
 */
export default async function PartPage(p: Props) {
  const part = await load(p);
  if (!part) return <ReadingBreakScreen />;
  const [t, f, viewer, vote, comments, media] = await Promise.all([
    getTranslations(),
    getFormatter(),
    api.me(),
    api.voteState(part.partId),
    api.comments(part.partId),
    api.partMedia(part.workId, part.partNo),
  ]);
  const group = (key: 'font' | 'size' | 'line' | 'theme', values: string[]) => ({
    key,
    label: t(`partPage.${key}`),
    options: values.map((v) => ({ value: v, label: t(`partPage.${key}_${v}`) })),
  });
  const date = f.dateTime(new Date(`${part.publishedAt}T12:00:00Z`), {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
  const workHref = href('O-05', { workId: part.workId });
  // Ekranın tek asıl eylemi: oy formu açıkken "Oyu gönder", değilse "Sonraki bölüm".
  const votePrimary = vote.gate === 'open' && !vote.mine;
  const unverified = comments.gate === 'needs_read';
  const done = part.nextPartNo === null && (part.isFinal || part.workStatus === 'completed');

  return (
    <ReadingShell
      labels={{
        settings: t('partPage.settings'),
        settingsTitle: t('partPage.settingsTitle'),
        progress: t('partPage.progress'),
        groups: [
          group('font', ['serif', 'sans']),
          group('size', ['s', 'm', 'l']),
          group('line', ['s', 'm', 'l']),
          group('theme', ['light', 'dark', 'sepia']),
        ],
      }}
    >
      {viewer && !part.isAuthor && (
        <ProgressReporter partId={part.partId} targetId="okuma-metni" verified={!unverified} />
      )}
      <article id="okuma-metni">
        <header className={r.head}>
          <Kicker>
            {t('partPage.kicker', { corner: t(`corner.${part.corner}`), level: part.levelName })}
          </Kicker>
          <h1>{part.workTitle}</h1>
          <h2>
            {t('partPage.partNo', { no: part.partNo })}
            {part.partTitle ? `: ${part.partTitle}` : ''}
          </h2>
          <div className={s.small}>
            {t('partPage.byline', {
              pen: part.penName,
              date,
              minutes: part.readingMinutes,
            })}
          </div>
        </header>
        <Prose doc={part.body as Doc} dir="ltr" />
        {media.items.map((m) => (
          <figure key={m.id} className={s.figure}>
            {m.kind === 'image' ? (
              // biome-ignore lint/performance/noImgElement: dosya API'den akar; boyut ve açıklama kayıtlıdır
              <img
                src={`/medya/${m.id}`}
                alt={m.altText}
                width={m.width ?? undefined}
                height={m.height ?? undefined}
                className={s.figureImg}
              />
            ) : (
              <p className={s.body}>
                <TextLink href={m.externalUrl ?? `/medya/${m.id}`}>
                  {t('partPage.openVideo')}
                </TextLink>
                {' · '}
                {m.altText}
              </p>
            )}
            {m.caption && <figcaption className={s.small}>{m.caption}</figcaption>}
          </figure>
        ))}
      </article>
      <VoteSection vote={vote} partId={part.partId} workId={part.workId} partNo={part.partNo} />
      <CommentsSection
        page={comments}
        partId={part.partId}
        workId={part.workId}
        partNo={part.partNo}
      />
      <footer className={r.foot}>
        {part.nextPartNo ? (
          votePrimary ? (
            <TextLink href={href('O-06', { workId: part.workId, partNo: part.nextPartNo })}>
              {t('partPage.next')}
            </TextLink>
          ) : (
            <PrimaryButton href={href('O-06', { workId: part.workId, partNo: part.nextPartNo })}>
              {t('partPage.next')}
            </PrimaryButton>
          )
        ) : (
          <p className={r.finished}>{t(done ? 'partPage.finished' : 'partPage.noNext')}</p>
        )}
        {part.previousPartNo && (
          <TextLink href={href('O-06', { workId: part.workId, partNo: part.previousPartNo })}>
            {t('partPage.previous')}
          </TextLink>
        )}
        <TextLink href={workHref}>{t('partPage.toWork')}</TextLink>
        <TextLink href={`${href('O-09')}?tur=part&id=${part.partId}`}>
          {t('partPage.report')}
        </TextLink>
      </footer>
    </ReadingShell>
  );
}

/** Çocuk mola ekranı: suçlama ve sayaç yok; ne kadar okunduğu ve yarın ne olacağı cümleyle söylenir. */
async function ReadingBreakScreen() {
  const [t, viewer, br] = await Promise.all([
    getTranslations('guardian.break'),
    api.me(),
    api.readingBreak(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        <p className={s.body}>{t('body', { minutes: br.limitMinutes ?? br.usedMinutes })}</p>
        <p className={s.body}>{t('tomorrow')}</p>
        <div className={s.actions}>
          <PrimaryButton href={href('O-01')}>{t('home')}</PrimaryButton>
        </div>
      </main>
    </>
  );
}
