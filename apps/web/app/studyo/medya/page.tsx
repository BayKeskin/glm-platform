import { href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Select } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { MediaUploader } from '@/components/media/MediaUploader';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import { SiteHeader } from '@/components/SiteHeader';
import { Crumbs } from '@/components/studio/Crumbs';
import st from '@/components/studio/studio.module.css';
import {
  mediaAttachAction,
  mediaDetachAction,
  mediaLinkAction,
  mediaMoveAction,
  mediaRemoveAction,
  mediaResetAction,
} from '@/lib/actions/phase3';
import { api } from '@/lib/api';
import { requireViewer } from '@/lib/studio';

type Props = { searchParams: Promise<Record<string, string | undefined>> };

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz3.media');
  return { title: t('metaTitle') };
}

const mb = (n: number) => Math.max(1, Math.round(n / 1_000_000));

/**
 * S-17 Medya yükleme (G2). Görsel ve video dosyaları parçalı yüklenir, kesilen yükleme sürer; her dosyada
 * açıklama metni (erişilebilirlik), üçüncü kişi telifi ve görünen kişi izni beyanı zorunludur. Dosya bölüme eklenir;
 * gönderimde eklenenler sürümle birlikte denetime girer.
 */
export default async function MediaScreen({ searchParams }: Props) {
  const sp = await searchParams;
  const viewer = await requireViewer();
  const [t, ta, f, p] = await Promise.all([
    getTranslations('faz3.media'),
    getTranslations('admin'),
    getFormatter(),
    api.mediaPage(),
  ]);
  const ids = p.items.map((i) => i.id).join(',');
  const targets = p.works.flatMap((w) =>
    w.parts.map((x) => ({
      value: `${w.workId}:${x.partNo}`,
      label: `${w.title} · ${x.title ?? t('partNo', { no: x.partNo })}`,
    })),
  );
  const status = (s: string) =>
    s === 'ready' ? 'green' : s === 'rejected' || s === 'failed' ? 'red' : ('yellow' as const);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={st.page}>
        <Crumbs items={[{ label: t('toStudio'), href: href('S-01') }]} />
        <h1 className={st.title}>{t('title')}</h1>
        <p className={st.text}>{t('lede')}</p>
        {sp.hata && (
          <p role="alert" className={st.warn}>
            {sp.hata}
          </p>
        )}

        <section className={st.section}>
          <h2 className={st.heading}>{t('rules')}</h2>
          {p.rules.length === 0 ? (
            <p className={st.text}>{t('noRules')}</p>
          ) : (
            <ul className={st.list}>
              {p.rules.map((r) => (
                <li key={r.genre} className={st.item}>
                  <span className={st.itemMain}>{r.genreName}</span>
                  {r.image && (
                    <span className={st.small}>
                      {t('ruleImage', {
                        formats: f.list(
                          r.image.mime.map((m) => m.split('/')[1] ?? m),
                          { type: 'conjunction' },
                        ),
                        mb: mb(r.image.maxBytes),
                      })}
                    </span>
                  )}
                  {r.video && (
                    <span className={st.small}>
                      {t('ruleVideo', {
                        formats: f.list(
                          r.video.mime.map((m) => m.split('/')[1] ?? m),
                          { type: 'conjunction' },
                        ),
                        mb: mb(r.video.maxBytes),
                        seconds: r.video.maxSeconds,
                      })}
                      {r.video.afterScript ? ` ${t('afterScript')}` : ''}
                    </span>
                  )}
                  {r.link && <span className={st.small}>{t('ruleLink')}</span>}
                  {r.reviewTargetHours !== null && r.reviewLimitHours !== null && (
                    <span className={st.small}>
                      {t('review', { target: r.reviewTargetHours, limit: r.reviewLimitHours })}
                    </span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className={st.section}>
          <h2 className={st.heading}>{t('files')}</h2>
          {p.items.length === 0 ? (
            <p className={st.text}>{t('noFiles')}</p>
          ) : (
            <ul className={st.list}>
              {p.items.map((m) => (
                <li key={m.id} className={st.item}>
                  <span className={st.itemMain}>
                    {m.kind === 'link' ? (m.externalUrl ?? '') : (m.fileName ?? '')}
                  </span>
                  <StatusLabel kind={status(m.status)}>{t(`status_${m.status}`)}</StatusLabel>
                  <span className={st.small}>
                    {m.kind === 'link'
                      ? t('kind_link')
                      : t('size', {
                          mb: mb(m.byteSize),
                          type: m.kind === 'image' ? t('kind_image') : t('kind_video'),
                        })}
                  </span>
                  {m.altText && (
                    <span className={st.small}>{t('altShown', { text: m.altText })}</span>
                  )}
                  {m.failureReason && <span className={st.warn}>{m.failureReason}</span>}
                  {m.status === 'receiving' && m.kind !== 'link' && (
                    <>
                      <span className={st.small}>
                        {t('received', { done: mb(m.receivedBytes), all: mb(m.byteSize) })}
                      </span>
                      <MediaUploader
                        works={[]}
                        resume={{ id: m.id, fileName: m.fileName, byteSize: m.byteSize }}
                      />
                    </>
                  )}
                  {(m.status === 'failed' || m.status === 'rejected') && (
                    <form action={mediaResetAction}>
                      <input type="hidden" name="id" value={m.id} />
                      <TextLink submit>{t('reupload')}</TextLink>
                    </form>
                  )}
                  {m.attachedTo.map((a) => (
                    <form key={`${a.workId}-${a.partNo}`} action={mediaDetachAction}>
                      <input type="hidden" name="id" value={m.id} />
                      <input type="hidden" name="workId" value={a.workId} />
                      <input type="hidden" name="partNo" value={a.partNo} />
                      <span className={st.small}>
                        {t('attached', { work: a.workTitle, no: a.partNo })}{' '}
                      </span>
                      <TextLink submit>{t('detach')}</TextLink>
                    </form>
                  ))}
                  <div className={st.actions}>
                    {(['up', 'down'] as const).map((dir) => (
                      <form key={dir} action={mediaMoveAction}>
                        <input type="hidden" name="ids" value={ids} />
                        <input type="hidden" name="id" value={m.id} />
                        <input type="hidden" name="dir" value={dir} />
                        <TextLink submit>{t(dir)}</TextLink>
                      </form>
                    ))}
                    <ConfirmAction
                      label={t('remove')}
                      consequence={t('removeConsequence')}
                      confirm={t('removeConfirm')}
                      cancel={ta('cancel')}
                      action={mediaRemoveAction}
                    >
                      <input type="hidden" name="id" value={m.id} />
                    </ConfirmAction>
                  </div>
                  {m.status === 'ready' && targets.length > 0 && (
                    <form action={mediaAttachAction} className={st.actions}>
                      <input type="hidden" name="id" value={m.id} />
                      <label>
                        <span className={st.small}>{t('attachTo')} </span>
                        <select name="target">
                          {targets.map((x) => (
                            <option key={x.value} value={x.value}>
                              {x.label}
                            </option>
                          ))}
                        </select>
                      </label>
                      <label>
                        <span className={st.small}>{t('caption')} </span>
                        <input name="caption" maxLength={300} />
                      </label>
                      <TextLink submit>{t('attach')}</TextLink>
                    </form>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>

        {p.works.length === 0 ? (
          <p className={st.text}>{t('noWorks')}</p>
        ) : (
          <>
            <section className={st.section}>
              <h2 className={st.heading}>{t('uploadTitle')}</h2>
              <MediaUploader works={p.works.map((w) => ({ workId: w.workId, title: w.title }))} />
            </section>
            <section className={st.section}>
              <h2 className={st.heading}>{t('linkTitle')}</h2>
              <Form action={mediaLinkAction} submit={t('linkSubmit')} submitAsLink>
                <Select
                  name="workId"
                  label={`${t('work')} *`}
                  options={p.works.map((w) => ({ value: w.workId, label: w.title }))}
                />
                <Field name="url" label={`${t('url')} *`} help={t('urlHelp')} />
                <Field name="altText" label={`${t('alt')} *`} help={t('altHelp')} maxLength={500} />
                <Field name="durationSeconds" label={t('duration')} inputMode="numeric" />
                <Check name="thirdParty" label={`${t('thirdParty')} *`} />
                <Check name="persons" label={`${t('persons')} *`} />
              </Form>
            </section>
          </>
        )}
      </main>
    </>
  );
}
