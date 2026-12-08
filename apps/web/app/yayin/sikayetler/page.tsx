import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { ReportResolveForm } from '@/components/panel/ReportResolveForm';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { api } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('panel.reports');
  return { title: t('metaTitle') };
}

/**
 * Y-08 Şikâyet kuyruğu: aynı içeriğe gelen şikâyetler tek dosyada; çocuk güvenliği en üstte. Şikâyet edenin kimliği
 * yoktur. İçerik kendiliğinden kaldırılmaz; sonucu editör yazar, şikâyet edene kısa yanıt gider.
 */
export default async function ReportQueuePage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireStaff('editor', 'coordinator');
  const [t, f, q] = await Promise.all([
    getTranslations('panel.reports'),
    getFormatter(),
    api.reportQueue(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.wide}>
        <Crumbs items={[{ label: t('toQueue'), href: href('Y-01') }]} />
        <h1 className={s.title}>{t('title')}</h1>
        {sp.sonuc && <p className={s.warn}>{t('saved')}</p>}
        {q.items.length === 0 ? (
          <p className={s.text}>{t('empty')}</p>
        ) : (
          <ul className={s.list}>
            {q.items.map((r) => (
              <li key={`${r.subjectType}-${r.subjectId}`} className={s.section}>
                <p className={s.actions}>
                  <strong>{r.subject || t(`type_${r.subjectType}`)}</strong>
                  <StatusLabel
                    kind={
                      r.priority === 'child_safety'
                        ? 'red'
                        : r.priority === 'high'
                          ? 'yellow'
                          : 'secondary'
                    }
                  >
                    {t(`priority_${r.priority}`)}
                  </StatusLabel>
                  <span className={s.small}>
                    {t(`type_${r.subjectType}`)} ·{' '}
                    {t.has(`reason_${r.reason}`) ? t(`reason_${r.reason}`) : r.reason} ·{' '}
                    {t('count', { n: r.count })} ·{' '}
                    {t('first', {
                      date: f.dateTime(new Date(r.firstAt), { day: 'numeric', month: 'long' }),
                    })}
                  </span>
                </p>
                {r.priority === 'child_safety' && (
                  <p className={s.small}>{t('safeguardingCopy')}</p>
                )}
                {r.excerpt && <p className={s.text}>{r.excerpt}</p>}
                {r.details.length > 0 && (
                  <ul className={s.list}>
                    {r.details.map((d) => (
                      <li key={d} className={s.item}>
                        <span className={s.itemMain}>{d}</span>
                      </li>
                    ))}
                  </ul>
                )}
                {r.abuseHint && (
                  <p className={s.warn}>
                    {t('abuse', { n: r.abuseHint.reporters, dismissed: r.abuseHint.dismissed })}
                  </p>
                )}
                {r.submissionId && (
                  <TextLink href={href('Y-02', { submissionId: r.submissionId })}>
                    {t('open')}
                  </TextLink>
                )}
                <ReportResolveForm subjectType={r.subjectType} subjectId={r.subjectId} />
              </li>
            ))}
          </ul>
        )}
      </main>
    </>
  );
}
