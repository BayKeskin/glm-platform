import { StatusLabel, TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import st from '@/components/studio/studio.module.css';
import { anthologyCreateAction, anthologyPrintedAction } from '@/lib/actions/phase2';
import { api } from '@/lib/api';
import s from './admin.module.css';
import { PostLink } from './PostLink';

/**
 * K-11 antoloji bölümü (E7). Koordinatör sezonun ödüllü eserlerinden seçer, yazarlara (çocukta veliye) izin
 * daveti gider. İzinli eserlerle dosya hazırlanır; basıldı olarak işaretlenince izin geri alınamaz.
 */
export async function AnthologySection({ seasonId }: { seasonId: string }) {
  const [t, f, d] = await Promise.all([
    getTranslations('faz2.anthologyAdmin'),
    getFormatter(),
    api.adminAnthologies(seasonId),
  ]);
  return (
    <section className={st.section}>
      <h2 className={st.heading}>{t('title')}</h2>
      {d.anthologies.map((a) => (
        <div key={a.id} className={s.stack}>
          <p className={st.text}>
            {a.title}{' '}
            <StatusLabel kind={a.status === 'printed' ? 'green' : 'secondary'}>
              {t(`status_${a.status}`)}
            </StatusLabel>
          </p>
          {a.respondBy && (
            <p className={st.small}>
              {t('respondBy', {
                at: f.dateTime(new Date(a.respondBy), { day: 'numeric', month: 'long' }),
              })}
            </p>
          )}
          <ul className={s.plain}>
            {a.items.map((i) => (
              <li key={i.itemId} className={st.small}>
                {t('itemLine', { title: i.workTitle, who: i.penName })}
                {i.minor ? ` · ${t('minor')}` : ''}{' '}
                <StatusLabel
                  kind={
                    i.status === 'licensed'
                      ? 'green'
                      : i.status === 'invited'
                        ? 'yellow'
                        : 'secondary'
                  }
                >
                  {t(`item_${i.status}`)}
                </StatusLabel>
                {i.displayName ? ` · ${t('bookName', { name: i.displayName })}` : ''}
              </li>
            ))}
          </ul>
          <p className={s.row}>
            <TextLink href={`/yonetim/oduller/antoloji/${a.id}`}>{t('export')}</TextLink>
            {a.status === 'exported' && (
              <PostLink action={anthologyPrintedAction} fields={{ id: a.id, sezon: seasonId }}>
                {t('printed')}
              </PostLink>
            )}
          </p>
        </div>
      ))}
      {d.candidates.length === 0 ? (
        <p className={st.small}>{t('noCandidates')}</p>
      ) : (
        <>
          <h3 className={st.heading}>{t('newTitle')}</h3>
          <Form
            action={anthologyCreateAction.bind(null, seasonId)}
            submit={t('create')}
            submitAsLink
          >
            <Field name="title" label={`${t('name')} *`} />
            <TextArea name="scope" label={t('scope')} help={t('scopeHelp')} rows={3} />
            <Field name="respondBy" type="datetime-local" label={`${t('due')} *`} />
            <Group name="workIds" legend={`${t('works')} *`}>
              {d.candidates.map((c) => (
                <Check
                  key={c.workId}
                  name="workIds"
                  value={c.workId}
                  label={t('candidate', { title: c.title, who: c.penName, kind: c.kind })}
                />
              ))}
            </Group>
          </Form>
        </>
      )}
    </section>
  );
}
