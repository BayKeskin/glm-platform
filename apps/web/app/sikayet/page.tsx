import { href, ReportContextQuery, ReportReason } from '@qlm/contracts';
import { Kicker, TextLink } from '@qlm/ui';
import { notFound } from 'next/navigation';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Field, Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { reportAction } from '@/lib/actions/engagement';
import { api, orNotFound } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

/** O-09 Şikâyet formu. `?tur=part|comment|work|profile&id=<kimlik>`. Giriş gerekir; misafir şikâyeti ilerde. */
export default async function Report({ searchParams }: Props) {
  const sp = await searchParams;
  const q = ReportContextQuery.safeParse({ subjectType: sp.tur, subjectId: sp.id });
  if (!q.success) notFound();
  await requireAccount();
  const [t, viewer, ctx, f] = await Promise.all([
    getTranslations('report'),
    api.me(),
    orNotFound(api.reportContext(q.data)),
    getFormatter(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.cover}>{t('title')}</h1>
        <blockquote className={s.quote}>
          <p className={s.body}>
            <strong>{ctx.title}</strong>
            {ctx.excerpt ? `: “${ctx.excerpt}”` : ''}
          </p>
        </blockquote>
        {ctx.previous ? (
          <>
            <p className={s.body}>
              {t('previous', {
                status: t(`status_${ctx.previous.status}`),
                date: f.dateTime(new Date(`${ctx.previous.createdAt}T12:00:00Z`), {
                  day: 'numeric',
                  month: 'long',
                }),
              })}
            </p>
            <div>
              <TextLink href={ctx.returnHref}>{t('back')}</TextLink>
            </div>
          </>
        ) : (
          <>
            <p className={s.small}>{t('intro')}</p>
            <Form
              action={reportAction}
              submit={t('send')}
              secondary={<TextLink href={ctx.returnHref}>{t('cancel')}</TextLink>}
            >
              <input type="hidden" name="subjectType" value={q.data.subjectType} />
              <input type="hidden" name="subjectId" value={q.data.subjectId} />
              <Select
                name="reason"
                label={`${t('reason')} *`}
                options={ReportReason.options.map((r) => ({ value: r, label: t(`reason_${r}`) }))}
              />
              <Field name="source" label={t('source')} help={t('sourceHelp')} />
              <TextArea name="detail" label={t('detail')} maxLength={2000} rows={4} />
            </Form>
            <p className={s.small}>
              <TextLink href={href('O-01')}>{t('home')}</TextLink>
            </p>
          </>
        )}
      </main>
    </>
  );
}
