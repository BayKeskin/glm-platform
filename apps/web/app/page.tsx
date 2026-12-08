import { HomeQuery } from '@qlm/contracts';
import { defaultSelection, type IssueSelection } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import s from '@/components/home/home.module.css';
import { ChildIssue, Columns, Cover, EmptyIssue, Masthead, TopList } from '@/components/home/Issue';
import { SiteHeader } from '@/components/SiteHeader';
import { api } from '@/lib/api';

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('home');
  return { title: t('metaTitle') };
}

/** O-01 Ana sayfa: günün sayısı. Köşe, düzey ve bölüm adres parametrelerindedir (?corner=deneme). */
export default async function HomePage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const parsed = HomeQuery.safeParse({ corner: sp.corner, level: sp.level, section: sp.section });
  const q = parsed.success ? parsed.data : HomeQuery.parse({});
  const selection: IssueSelection = {
    ...defaultSelection,
    corner: q.corner,
    level: q.level,
    section: q.section,
  };

  const [viewer, issue] = await Promise.all([api.me(), api.home(q)]);
  const t = await getTranslations('home');

  return (
    <>
      <SiteHeader
        viewer={viewer}
        big
        selection={selection}
        themeTitle={issue.masthead.themeTitle}
      />
      <div className={s.page}>
        <Masthead issue={issue} />
        {issue.empty ? (
          <EmptyIssue issue={issue} selection={selection} />
        ) : issue.category.childLayout ? (
          <ChildIssue issue={issue} />
        ) : (
          <>
            <main className={s.issue}>
              <Cover issue={issue} selection={selection} />
              <TopList issue={issue} />
            </main>
            <Columns issue={issue} />
          </>
        )}
        <footer className={s.footer}>{t('footer')}</footer>
      </div>
    </>
  );
}
