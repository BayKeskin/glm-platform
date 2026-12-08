import { href } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Field, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { retireAction } from '@/lib/actions/panel';
import { api, orNotFound } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { params: Promise<{ workId: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.retire');
  return { title: t('metaTitle') };
}

/**
 * S-15 Eseri geri çekme. Sonuçlar açıkça yazılır; onay eser adını yazmak ve şifreyle yapılır. Yarışma bittiyse
 * eser hemen kalkmaz, kaldırma talebi olarak veri sorumlusuna gider.
 */
export default async function RetirePage({ params }: Props) {
  const { workId } = await params;
  const viewer = await requireViewer();
  const [t, c] = await Promise.all([
    getTranslations('studio.retire'),
    orNotFound(api.retireContext(workId)),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs items={[{ label: t('back'), href: href('S-03', { workId }) }]} />
        <h1 className={s.title}>{c.title}</h1>
        {c.alreadyGone ? (
          <p className={s.warn}>{t('alreadyGone')}</p>
        ) : (
          <>
            <section className={s.section}>
              <h2 className={s.heading}>
                {c.requestOnly ? t('requestTitle') : t('consequencesTitle')}
              </h2>
              <ul className={s.list}>
                {(c.requestOnly
                  ? ['request_1', 'request_2', 'anthology']
                  : [
                      'gone_reading',
                      'gone_contest',
                      'irreversible',
                      'votes',
                      'pending',
                      'anthology',
                    ]
                ).map((k) => (
                  <li key={k} className={s.item}>
                    <span className={s.itemMain}>{t(`c_${k}`)}</span>
                  </li>
                ))}
              </ul>
              {c.judging && <p className={s.warn}>{t('judging')}</p>}
              {c.awarded && <p className={s.warn}>{t('awarded')}</p>}
            </section>
            <Form
              action={retireAction}
              submit={c.requestOnly ? t('submitRequest') : t('submit')}
              submitAsLink
              secondary={<TextLink href={href('S-03', { workId })}>{t('cancel')}</TextLink>}
            >
              <input type="hidden" name="workId" value={workId} />
              <TextArea name="reason" label={t('reason')} maxLength={1000} rows={3} />
              <Field
                name="titleConfirm"
                label={`${t('titleConfirm', { title: c.title })} *`}
                autoComplete="off"
              />
              <Field
                name="password"
                type="password"
                label={`${t('password')} *`}
                autoComplete="current-password"
              />
            </Form>
          </>
        )}
      </main>
    </>
  );
}
