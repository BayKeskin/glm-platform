import { href, RecusalReason } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getTranslations } from 'next-intl/server';
import { Select, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import { recuseAction } from '@/lib/actions/judging';
import { api, orNotFound } from '@/lib/api';
import { requireStaff } from '@/lib/review';

type Props = { params: Promise<{ blindCode: string }> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('judging.recuse');
  return { title: t('metaTitle') };
}

/**
 * J-04 Çekilme. Puan verilmediyse eser hemen başka hakeme geçer; verildiyse koordinatör onayı beklenir.
 * Neden yalnızca koordinatöre gider.
 */
export default async function RecusePage({ params }: Props) {
  const { blindCode } = await params;
  const viewer = await requireStaff('judge');
  const code = decodeURIComponent(blindCode);
  const [t, w] = await Promise.all([
    getTranslations('judging.recuse'),
    orNotFound(api.judgeWork(code)),
  ]);
  const back = href('J-03', { blindCode: code });
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('toWork', { code }), href: back }]} />
        <h1 className={st.title}>{t('title', { code })}</h1>
        <p className={st.lede}>{w.state === 'submitted' ? t('ledeSubmitted') : t('lede')}</p>
        <Form
          action={recuseAction}
          submit={t('submit')}
          secondary={<TextLink href={back}>{t('cancel')}</TextLink>}
        >
          <input type="hidden" name="code" value={code} />
          <Select
            name="reason"
            label={`${t('reason')} *`}
            options={RecusalReason.options.map((r) => ({ value: r, label: t(`reason_${r}`) }))}
          />
          <TextArea name="note" label={t('note')} help={t('noteHelp')} rows={3} maxLength={1000} />
        </Form>
      </main>
    </>
  );
}
