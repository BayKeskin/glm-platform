import { href } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { DecisionForm } from '@/components/review/DecisionForm';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { api, orNotFound } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { params: Promise<{ submissionId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('review.decide');
  return { title: t('metaTitle') };
}

/** Y-03 Karar formu. Metnin sonu okunmadıysa form yerine uyarı çıkar; kayıt sunucuda da reddedilir. */
export default async function DecidePage({ params }: Props) {
  const { submissionId } = await params;
  const viewer = await requireStaff('editor');
  const [t, ctx] = await Promise.all([
    getTranslations('review.decide'),
    orNotFound(api.decisionContext(submissionId)),
  ]);
  const back = href('Y-02', { submissionId });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('back'), href: back }]} />
        <Kicker>{t('kicker', { no: ctx.partNo })}</Kicker>
        <h1 className={st.title}>{ctx.workTitle}</h1>
        {ctx.readEnded ? (
          <>
            <p className={st.small}>{t('intro')}</p>
            <DecisionForm ctx={ctx} backHref={back} />
          </>
        ) : (
          <p className={st.warn} role="alert">
            {t('readFirst')}
          </p>
        )}
      </main>
    </>
  );
}
