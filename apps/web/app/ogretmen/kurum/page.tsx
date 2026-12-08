import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import fs from '@/components/forms/forms.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import st from '@/components/studio/studio.module.css';
import { requireAccount } from '@/lib/account';
import { teacherApplyAction } from '@/lib/actions/phase2';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.teacher');
  return { title: t('title') };
}

/**
 * V-04 Öğretmen: kurum doğrulama (A6). Okul aranır ya da eklenir; kurum e-postası ya da görev belgesiyle
 * başvurulur. Koordinatör K-06'da doğrular; doğrulanan öğretmen Küçük Kalemler'e gönderebilir (V-05).
 */
export default async function TeacherScreen({ searchParams }: Props) {
  const sp = await searchParams;
  await requireAccount();
  const q = (sp.q ?? '').trim();
  const [t, f, viewer, d, found] = await Promise.all([
    getTranslations('faz2.teacher'),
    getFormatter(),
    api.me(),
    api.teacher(),
    q.length >= 2 ? api.institutions(q) : Promise.resolve({ items: [] }),
  ]);
  const m = d.membership;
  const canApply = d.adult && (!m || m.status === 'rejected' || m.status === 'ended');
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <h1 className={st.title}>{t('title')}</h1>
        {!d.adult && <p className={st.warn}>{t('minor')}</p>}
        {m && (
          <section className={st.section}>
            <p className={st.text}>
              {m.city ? `${m.institutionName}, ${m.city}` : m.institutionName}{' '}
              <StatusLabel
                kind={
                  m.status === 'approved'
                    ? 'green'
                    : m.status === 'pending'
                      ? 'yellow'
                      : 'secondary'
                }
              >
                {t(`status_${m.status}`)}
              </StatusLabel>
            </p>
            <p className={st.small}>
              {t('requested', {
                at: f.dateTime(new Date(m.requestedAt), { day: 'numeric', month: 'long' }),
              })}
              {m.status === 'pending' && !m.institutionVerified ? ` ${t('newSchool')}` : ''}
            </p>
            {m.rejectReason && <p className={st.small}>{m.rejectReason}</p>}
            {m.status === 'approved' && (
              <p className={st.text}>
                <TextLink href={href('V-05')}>{t('toSubmit')}</TextLink>
              </p>
            )}
          </section>
        )}
        {canApply && (
          <>
            <section className={st.section}>
              <h2 className={st.heading}>{t('searchTitle')}</h2>
              <form method="get" className={fs.row}>
                <label className={fs.label} htmlFor="q">
                  {t('search')}
                </label>
                <input id="q" name="q" defaultValue={q} className={fs.input} minLength={2} />
                <TextLink submit>{t('find')}</TextLink>
              </form>
            </section>
            <section className={st.section}>
              <h2 className={st.heading}>{t('formTitle')}</h2>
              <Form action={teacherApplyAction} submit={t('submit')}>
                <Group name="institutionId" legend={`${t('school')} *`}>
                  {found.items.map((i, n) => (
                    <Check
                      key={i.id}
                      type="radio"
                      name="institutionId"
                      value={i.id}
                      defaultChecked={n === 0}
                      label={`${i.name}${i.city ? `, ${i.city}` : ''}${i.verified ? '' : ` (${t('unverified')})`}`}
                    />
                  ))}
                  <Check
                    type="radio"
                    name="institutionId"
                    value="new"
                    label={t('addNew')}
                    defaultChecked={found.items.length === 0}
                  />
                </Group>
                <Field name="newName" label={t('newName')} />
                <Field name="newCity" label={t('newCity')} />
                <Field name="position" label={`${t('position')} *`} />
                <Group name="evidenceKind" legend={`${t('evidenceKind')} *`}>
                  <Check
                    type="radio"
                    name="evidenceKind"
                    value="email"
                    label={t('evidence_email')}
                    defaultChecked
                  />
                  <Check
                    type="radio"
                    name="evidenceKind"
                    value="document"
                    label={t('evidence_document')}
                  />
                </Group>
                <Field name="evidence" label={`${t('evidence')} *`} help={t('evidenceHelp')} />
              </Form>
            </section>
          </>
        )}
      </main>
    </>
  );
}
