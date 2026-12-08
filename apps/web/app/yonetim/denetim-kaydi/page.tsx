import { href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/admin/admin.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { requireAdmin } from '@/lib/admin';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('admin.auditLog');
  return { title: t('metaTitle') };
}

const KEYS = ['kisi', 'islem', 'konu', 'baslangic', 'bitis'] as const;

/** K-15 Denetim kaydı: salt okunur; kayıt silme ya da düzenleme işlevi yoktur. Dışa aktarma da kayda yazılır. */
export default async function AuditLogPage({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireAdmin('coordinator', 'ustad', 'data_officer', 'legal_officer');
  const q = Object.fromEntries(KEYS.map((k) => [k, sp[k] || undefined]));
  const [t, ta, f, d] = await Promise.all([
    getTranslations('admin.auditLog'),
    getTranslations('admin'),
    getFormatter(),
    api.auditLog({ ...q, sayfa: sp.sayfa }),
  ]);
  const at = (iso: string) =>
    f.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    });
  const query = (extra: Record<string, string>) => {
    const p = new URLSearchParams();
    for (const k of KEYS) if (sp[k]) p.set(k, sp[k] as string);
    for (const [k, v] of Object.entries(extra)) p.set(k, v);
    return p.toString();
  };
  const pages = Math.max(1, Math.ceil(d.total / d.pageSize));

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.wide}>
        <Crumbs items={[{ label: ta('toHome'), href: href('K-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.small}>{t('readOnly')}</p>

        <section className={st.section}>
          <form method="get" className={s.grid}>
            <label className={st.small}>
              {t('person')}
              <input name="kisi" defaultValue={sp.kisi ?? ''} />
            </label>
            <label className={st.small}>
              {t('action')}
              <select name="islem" defaultValue={sp.islem ?? ''}>
                <option value="">{t('all')}</option>
                {d.actions.map((a) => (
                  <option key={a} value={a}>
                    {a}
                  </option>
                ))}
              </select>
            </label>
            <label className={st.small}>
              {t('subject')}
              <select name="konu" defaultValue={sp.konu ?? ''}>
                <option value="">{t('all')}</option>
                {d.subjectTypes.map((a) => (
                  <option key={a} value={a}>
                    {a}
                  </option>
                ))}
              </select>
            </label>
            <label className={st.small}>
              {t('from')}
              <input type="date" name="baslangic" defaultValue={sp.baslangic ?? ''} />
            </label>
            <label className={st.small}>
              {t('to')}
              <input type="date" name="bitis" defaultValue={sp.bitis ?? ''} />
            </label>
            <TextLink submit>{t('filter')}</TextLink>
          </form>
          <p className={st.small}>
            {t('count', { n: d.total })}{' '}
            <TextLink href={`${href('K-15')}/disa-aktar?${query({})}`}>{t('export')}</TextLink>
          </p>
        </section>

        <section className={st.section}>
          {d.items.length === 0 ? (
            <p className={st.text}>{t('none')}</p>
          ) : (
            <ul className={s.plain}>
              {d.items.map((e) => (
                <li key={e.id} className={s.item}>
                  <span className={st.text}>
                    {t('line', { at: at(e.at), who: e.actor, action: e.action })}
                    {e.role ? ` (${e.role})` : ''}
                  </span>
                  <span className={st.small}>
                    {t('subjectLine', { type: e.subjectType, id: e.subjectId ?? '—' })}
                  </span>
                  {e.before && <span className={st.small}>{t('before', { v: e.before })}</span>}
                  {e.after && <span className={st.small}>{t('after', { v: e.after })}</span>}
                  {e.reason && <span className={st.small}>{t('reason', { v: e.reason })}</span>}
                </li>
              ))}
            </ul>
          )}
          <p className={st.small}>
            {d.page > 1 && (
              <TextLink href={`${href('K-15')}?${query({ sayfa: String(d.page - 1) })}`}>
                {t('prev')}
              </TextLink>
            )}{' '}
            {t('page', { page: d.page, pages })}{' '}
            {d.page < pages && (
              <TextLink href={`${href('K-15')}?${query({ sayfa: String(d.page + 1) })}`}>
                {t('next')}
              </TextLink>
            )}
          </p>
        </section>
      </main>
    </>
  );
}
