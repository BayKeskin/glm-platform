'use client';
import { PrimaryButton, TextLink } from '@qlm/ui';
import { useRouter } from 'next/navigation';
import { useTranslations } from 'next-intl';
import { useId, useRef, useState } from 'react';
import f from '@/components/forms/forms.module.css';

const CHUNK = 4 * 1024 * 1024;
type State = {
  id: string;
  status: string;
  receivedBytes: number;
  byteSize: number;
  failureReason: string | null;
};

/**
 * S-17 dosya yükleme. Dosya 4 MB'lık parçalarla gönderilir; kesilirse sunucunun bildiği bayttan sürer
 * (`resume`: yarım kalan yükleme için aynı dosya yeniden seçilir). Dosya baytları çerezle gelen oturumla web
 * sunucusundan API'ye iletilir; tarayıcı API'yi doğrudan çağırmaz.
 */
export function MediaUploader(props: {
  works: { workId: string; title: string }[];
  resume?: { id: string; fileName: string | null; byteSize: number; workId?: string };
}) {
  const t = useTranslations('faz3.media');
  const router = useRouter();
  const id = useId();
  const file = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [progress, setProgress] = useState<string | null>(null);

  async function send(mediaId: string, blob: File, from: number) {
    let offset = from;
    while (offset < blob.size) {
      const part = blob.slice(offset, offset + CHUNK);
      const res = await fetch(`/studyo/medya/yukle/${mediaId}?offset=${offset}`, {
        method: 'PUT',
        body: part,
        headers: { 'content-type': 'application/octet-stream' },
      });
      const json = await res.json().catch(() => null);
      if (!res.ok) {
        // Sıra kaydıysa sunucunun bildiği bayttan sür.
        if (json?.error?.code === 'offset_mismatch') {
          const st: State = await (await fetch(`/studyo/medya/yukle/${mediaId}`)).json();
          offset = st.receivedBytes;
          continue;
        }
        throw new Error(json?.error?.message ?? t('error'));
      }
      offset = json.receivedBytes;
      setProgress(t('progress', { done: Math.floor((offset / blob.size) * 100) }));
      if (json.status !== 'receiving') {
        if (json.status !== 'ready') throw new Error(json.failureReason ?? t('error'));
        return;
      }
    }
  }

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const blob = file.current?.files?.[0];
    if (!blob) return setMessage(t('pickFile'));
    if (busy) return;
    setBusy(true);
    setMessage(null);
    try {
      if (props.resume) {
        if (blob.size !== props.resume.byteSize) throw new Error(t('resumeMismatch'));
        const st: State = await (await fetch(`/studyo/medya/yukle/${props.resume.id}`)).json();
        await send(props.resume.id, blob, st.receivedBytes);
      } else {
        const d = String(form.get('durationSeconds') ?? '').trim();
        const res = await fetch('/studyo/medya/yukle', {
          method: 'POST',
          headers: { 'content-type': 'application/json' },
          body: JSON.stringify({
            workId: form.get('workId'),
            fileName: blob.name,
            mimeType: blob.type,
            byteSize: blob.size,
            altText: String(form.get('altText') ?? '').trim(),
            thirdPartyDeclared: form.get('thirdParty') === 'on',
            personsDeclared: form.get('persons') === 'on',
            durationSeconds: d ? Number(d) : undefined,
          }),
        });
        const json = await res.json();
        if (!res.ok) throw new Error(json?.error?.message ?? t('error'));
        await send(json.id, blob, 0);
      }
      router.refresh();
      setProgress(null);
    } catch (err) {
      setMessage(err instanceof Error ? err.message : t('error'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} className={f.form} noValidate>
      {message && (
        <p role="alert" className={f.alert}>
          {message}
        </p>
      )}
      {!props.resume && (
        <div className={f.field}>
          <label htmlFor={`${id}-w`} className={f.label}>
            {t('work')} *
          </label>
          <select id={`${id}-w`} name="workId" className={f.input}>
            {props.works.map((w) => (
              <option key={w.workId} value={w.workId}>
                {w.title}
              </option>
            ))}
          </select>
        </div>
      )}
      <div className={f.field}>
        <label htmlFor={`${id}-f`} className={f.label}>
          {props.resume ? t('resumeFile', { name: props.resume.fileName ?? '' }) : `${t('file')} *`}
        </label>
        <input id={`${id}-f`} ref={file} type="file" accept="image/*,video/*" className={f.input} />
      </div>
      {!props.resume && (
        <>
          <div className={f.field}>
            <label htmlFor={`${id}-a`} className={f.label}>
              {t('alt')} *
            </label>
            <input id={`${id}-a`} name="altText" maxLength={500} className={f.input} />
            <p className={f.help}>{t('altHelp')}</p>
          </div>
          <div className={f.field}>
            <label htmlFor={`${id}-d`} className={f.label}>
              {t('duration')}
            </label>
            <input id={`${id}-d`} name="durationSeconds" inputMode="numeric" className={f.input} />
          </div>
          <label className={f.check}>
            <input type="checkbox" name="thirdParty" /> {t('thirdParty')} *
          </label>
          <label className={f.check}>
            <input type="checkbox" name="persons" /> {t('persons')} *
          </label>
        </>
      )}
      {progress && <p className={f.help}>{progress}</p>}
      <div className={f.actions}>
        {props.resume ? (
          <TextLink submit>{t('resume')}</TextLink>
        ) : (
          <PrimaryButton type="submit">{t('upload')}</PrimaryButton>
        )}
        {busy && <span className={f.help}>{t('busy')}</span>}
      </div>
    </form>
  );
}
