import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import s from '@/components/studio/studio.module.css';
import { patchWorkAction } from '@/lib/actions/studio';
import { api, orNotFound } from '@/lib/api';
import { partStatusKind, requireViewer } from '@/lib/studio';

type Props = {
  params: Promise<{ workId: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('studio.work');
  return { title: t('metaTitle') };
}

/** S-03 Eser yönetimi. Ad, tür, düzey ve bölüm ilk gönderimden sonra kilitlidir. */
export default async function StudioWorkPage({ params, searchParams }: Props) {
  const [{ workId }, sp] = await Promise.all([params, searchParams]);
  const viewer = await requireViewer();
  const [t, tAll, f, w] = await Promise.all([
    getTranslations('studio.work'),
    getTranslations(),
    getFormatter(),
    orNotFound(api.studioWork(workId)),
  ]);
  const when = (iso: string | null) =>
    iso
      ? f.dateTime(new Date(iso), {
          day: 'numeric',
          month: 'long',
          hour: '2-digit',
          minute: '2-digit',
        })
      : '';
  const aiLine = w.ai.none
    ? t('ai_none')
    : [
        w.ai.spellcheck && t('ai_spellcheck'),
        w.ai.ideation && t('ai_ideation'),
        w.ai.other && t('ai_other'),
      ]
        .filter(Boolean)
        .join(', ');

  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Crumbs
          items={[
            { label: t('toStudio'), href: href('S-01') },
            { label: t('calendar'), href: href('S-08', { workId }) },
            { label: t('stats'), href: href('S-09', { workId }) },
            { label: t('comments'), href: `${href('S-10')}?workId=${workId}` },
            { label: t('translations'), href: href('S-16', { workId }) },
            { label: t('coauthors'), href: href('S-19', { workId }) },
            { label: t('media'), href: href('S-17') },
            { label: t('retire'), href: href('S-15', { workId }) },
          ]}
        />
        <Kicker>
          {tAll(`studio.genre.${w.genre}`)} · {tAll(`level.${w.level}`)} ·{' '}
          {tAll(`section.${w.section}`)}
        </Kicker>
        <h1 className={s.title}>{w.title}</h1>
        {sp.durum === 'gonderildi' && <p className={s.warn}>{t('sent')}</p>}
        {sp.durum === 'zamanlandi' && <p className={s.warn}>{t('scheduled')}</p>}
        <p className={s.actions}>
          <StatusLabel>{tAll(`studio.workStatus.${w.status}`)}</StatusLabel>
          {w.noncompeting && (
            <StatusLabel kind="yellow">{t(`nc_${w.noncompetingReason ?? 'chosen'}`)}</StatusLabel>
          )}
        </p>
        {w.noncompeting && <p className={s.small}>{t('ncNote')}</p>}
        {w.status === 'incomplete' && <p className={s.warn}>{t('incompleteNote')}</p>}
        {w.levelChange && (
          <p className={s.warn}>
            {t('levelChanged', { to: tAll(`level.${w.levelChange.to}`) })}
            {w.levelChange.reason ? ` ${w.levelChange.reason}` : ''}
          </p>
        )}

        <section className={s.section}>
          <h2 className={s.heading}>{t('listTitle')}</h2>
          <p className={s.text}>
            {w.listed
              ? t('listed')
              : w.cadence?.delisted
                ? t('unlisted_three_day')
                : t('unlisted_other')}
          </p>
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('partsTitle')}</h2>
          {w.parts.length ? (
            <table className={s.table}>
              <thead>
                <tr>
                  <th scope="col">{t('col_no')}</th>
                  <th scope="col">{t('col_title')}</th>
                  <th scope="col">{t('col_status')}</th>
                  <th scope="col">{t('col_time')}</th>
                  <th scope="col">{t('col_words')}</th>
                  <th scope="col">{t('col_reads')}</th>
                  <th scope="col">{t('col_likes')}</th>
                </tr>
              </thead>
              <tbody>
                {w.parts.map((p) => (
                  <tr key={p.partNo}>
                    <td>{p.partNo}</td>
                    <td>
                      <TextLink
                        href={
                          ['draft', 'scheduled'].includes(p.status)
                            ? href('S-04', { workId, partNo: p.partNo })
                            : href('S-06', { workId, partNo: p.partNo })
                        }
                      >
                        {p.title ?? t('untitled', { no: p.partNo })}
                      </TextLink>
                    </td>
                    <td>
                      <StatusLabel kind={partStatusKind(p.status)}>
                        {tAll(`studio.partStatus.${p.status}`)}
                      </StatusLabel>
                    </td>
                    <td>{when(p.publishedAt ?? p.scheduledFor ?? p.submittedAt)}</td>
                    <td>{f.number(p.words)}</td>
                    <td>{f.number(p.reads)}</td>
                    <td>{f.number(p.likes)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <p className={s.text}>{t('noParts')}</p>
          )}
          {w.canAddPart ? (
            <div className={s.actions}>
              <PrimaryButton href={href('S-04', { workId, partNo: w.nextPartNo })}>
                {w.parts.some((p) => p.partNo === w.nextPartNo)
                  ? t('continuePart', { no: w.nextPartNo })
                  : t('newPart')}
              </PrimaryButton>
            </div>
          ) : (
            w.status === 'completed' && <p className={s.small}>{t('completedNoPart')}</p>
          )}
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('infoTitle')}</h2>
          <p className={s.small}>{w.locked ? t('locked') : t('unlocked')}</p>
          <Form action={patchWorkAction} submit={t('save')} submitAsLink>
            <input type="hidden" name="workId" value={workId} />
            <TextArea
              name="synopsis"
              label={t('synopsis')}
              defaultValue={w.pendingSynopsis ?? w.synopsis}
              rows={4}
            />
            {w.pendingSynopsis !== null && <p className={s.small}>{t('synopsisPending')}</p>}
            {w.serial && (
              <Field
                name="estimatedParts"
                label={t('estimatedParts')}
                type="number"
                inputMode="numeric"
                min={1}
                max={60}
                defaultValue={w.estimatedParts}
              />
            )}
            <p className={s.small}>{t('aiNow', { list: aiLine, date: when(w.ai.updatedAt) })}</p>
            <Check
              name="aiSpellcheck"
              label={t('ai_spellcheck')}
              defaultChecked={w.ai.spellcheck}
            />
            <Check name="aiIdeation" label={t('ai_ideation')} defaultChecked={w.ai.ideation} />
            <Check name="aiOther" label={t('ai_other')} defaultChecked={w.ai.other} />
            <TextArea
              name="aiDetail"
              label={t('aiDetail')}
              defaultValue={w.ai.detail}
              rows={2}
              maxLength={1000}
            />
            <p className={s.small}>{t('aiHint')}</p>
          </Form>
        </section>

        <section className={s.section}>
          <h2 className={s.heading}>{t('licensesTitle')}</h2>
          <ul className={s.list}>
            {w.licenses.map((l) => (
              <li key={l.kind} className={s.item}>
                <span className={s.itemMain}>
                  {t(`license_${l.kind}`)} · {when(l.grantedAt)}
                </span>
              </li>
            ))}
          </ul>
        </section>
      </main>
    </>
  );
}
