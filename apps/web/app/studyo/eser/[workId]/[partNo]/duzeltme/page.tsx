import { href } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Form } from '@/components/forms/Form';
import { TypoEditor } from '@/components/review/TypoEditor';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { typoFixAction } from '@/lib/actions/review';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ workId: string; partNo: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.typo');
  return { title: t('metaTitle') };
}

/** S-07 Yazım düzeltmesi: yayımlanmış metin, kalan süre ve canlı fark görünümü. */
export default async function TypoFixPage({ params }: Props) {
  const { workId, partNo } = await params;
  const no = Number(partNo);
  if (!Number.isInteger(no) || no < 1) notFound();
  const viewer = await requireViewer();
  const [t, f, v] = await Promise.all([
    getTranslations('studio.typo'),
    getFormatter(),
    orNotFound(api.typoFix(workId, no)),
  ]);
  const back = href('S-06', { workId, partNo: no });
  const date = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('toReview'), href: back }]} />
        <Kicker>{t('kicker', { no })}</Kicker>
        <h1 className={s.title}>{v.workTitle}</h1>
        <p className={s.text}>{t('rule', { pct: v.maxChangePct })}</p>
        {v.until && !v.blocker && <p className={s.small}>{t('until', { date: date(v.until) })}</p>}
        {v.rejectedNote && (
          <p className={s.warn}>
            {t('rejected')} {t('rejectedNote')} {v.rejectedNote}
          </p>
        )}
        {v.blocker ? (
          <>
            <p className={s.warn} role="alert">
              {t(`blocker_${v.blocker}`)}
            </p>
            {v.blocker === 'pending' && <p className={s.small}>{t('pendingNote')}</p>}
            <div>
              <TextLink href={back}>{t('cancel')}</TextLink>
            </div>
          </>
        ) : (
          <Form
            action={typoFixAction}
            submit={t('send')}
            secondary={<TextLink href={back}>{t('cancel')}</TextLink>}
          >
            <input type="hidden" name="workId" value={workId} />
            <input type="hidden" name="partNo" value={no} />
            <TypoEditor initial={v.publishedText} maxPct={v.maxChangePct} />
          </Form>
        )}
      </main>
    </>
  );
}
