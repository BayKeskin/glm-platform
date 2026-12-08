import { href } from '@qlm/contracts';
import { Kicker } from '@qlm/ui';
import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import { Editor } from '@/components/studio/Editor';
import s from '@/components/studio/studio.module.css';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ workId: string; partNo: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.editor');
  return { title: t('metaTitle') };
}

/** S-04 Bölüm editörü. Gönderilmiş bölüm salt okunur açılır. */
export default async function PartEditor({ params }: Props) {
  const { workId, partNo } = await params;
  const no = Number(partNo);
  if (!Number.isInteger(no) || no < 1) notFound();
  const viewer = await requireViewer();
  const [t, state] = await Promise.all([
    getTranslations('studio.editor'),
    orNotFound(api.editor(workId, no)),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs
          items={[
            { label: state.workTitle, href: href('S-03', { workId }) },
            { label: t('calendar'), href: href('S-08', { workId }) },
          ]}
        />
        <Kicker>{t('kicker', { no })}</Kicker>
        <h1 className={s.title}>{state.workTitle}</h1>
        <Editor initial={state} />
      </main>
    </>
  );
}
