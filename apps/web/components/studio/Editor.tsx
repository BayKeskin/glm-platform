'use client';
import {
  countWords,
  docLineCount,
  docWordCount,
  type EditorState,
  href,
  textToDoc,
} from '@qlm/contracts';
import { DangerLink, PrimaryButton, Prose, StatusLabel, TextLink } from '@qlm/ui';
import { useRouter } from 'next/navigation';
import { useFormatter, useTranslations } from 'next-intl';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  deleteDraftAction,
  loadDraftAction,
  saveDraftAction,
  scriptureAction,
} from '@/lib/actions/studio';
import f from '../forms/forms.module.css';
import s from './studio.module.css';

type Hit = {
  id: string;
  kind: 'quran' | 'hadith';
  ref: string;
  text: string;
  translation: string | null;
};
type Saved = { text: string; title: string; baseVersion: number };
type Conflict = {
  local: { title: string; text: string };
  server: { title: string; text: string; version: number };
};
type Net = 'idle' | 'saving' | 'saved' | 'offline' | 'error';

const AUTOSAVE_MS = 1500;
const key = (e: EditorState) => `qlm.taslak.${e.workId}.${e.partNo}`;

/**
 * S-04 Bölüm editörü. Düz yazı alanı: boş satır paragrafı ayırır, `***` sahne geçişidir, `*söz*` italiktir.
 * Her değişiklik önce bu cihazda saklanır, sonra sunucuya otomatik kaydedilir; bağlantı kesilirse
 * yazı kaybolmaz. İki cihazda farklı taslak varsa ikisi gösterilir ve yazar birini seçer.
 */
export function Editor({ initial }: { initial: EditorState }) {
  const t = useTranslations('studio.editor');
  const f$ = useFormatter();
  const router = useRouter();
  const [text, setText] = useState(initial.text);
  const [title, setTitle] = useState(initial.title ?? '');
  const [net, setNet] = useState<Net>('idle');
  const [savedAt, setSavedAt] = useState<string | null>(initial.savedAt);
  const [readOnly, setReadOnly] = useState(initial.readOnly);
  const [message, setMessage] = useState<string | null>(null);
  const [conflict, setConflict] = useState<Conflict | null>(null);
  const [preview, setPreview] = useState(false);
  const [confirmDelete, setConfirmDelete] = useState(false);
  const version = useRef(initial.version);
  const latest = useRef({ text: initial.text, title: initial.title ?? '' });
  const dirty = useRef(false);
  const busy = useRef(false);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const area = useRef<HTMLTextAreaElement>(null);
  const deleteForm = useRef<HTMLFormElement>(null);

  const doc = useMemo(() => textToDoc(text, initial.mode), [text, initial.mode]);
  const words = docWordCount(doc);
  const lines = docLineCount(doc);
  const L = initial.limits;
  const over =
    (L.maxWords !== null && words > L.maxWords) ||
    (L.maxLines !== null && initial.mode === 'poetry' && lines > L.maxLines);
  const belowList = L.listMinWords !== null && words > 0 && words < L.listMinWords;

  const persistLocal = useCallback(() => {
    try {
      const v: Saved = { ...latest.current, baseVersion: version.current };
      localStorage.setItem(key(initial), JSON.stringify(v));
    } catch {
      /* depolama doluysa yalnızca sunucu kaydı kalır */
    }
  }, [initial]);

  const flush = useCallback(async (): Promise<boolean> => {
    if (readOnly || conflict) return false;
    if (busy.current) return false;
    if (!dirty.current && version.current > 0) return true;
    busy.current = true;
    setNet('saving');
    const sent = { ...latest.current };
    const r = await saveDraftAction(initial.workId, initial.partNo, {
      title: sent.title.trim() ? sent.title.trim() : null,
      text: sent.text,
      baseVersion: version.current,
    });
    busy.current = false;
    if (r.ok) {
      version.current = r.version;
      setSavedAt(r.savedAt);
      const changed = latest.current.text !== sent.text || latest.current.title !== sent.title;
      dirty.current = changed;
      if (changed) {
        persistLocal();
        timer.current = setTimeout(() => void flush(), AUTOSAVE_MS);
      } else {
        persistLocal();
        setNet('saved');
      }
      return !changed;
    }
    if (r.reason === 'conflict') {
      const server = await loadDraftAction(initial.workId, initial.partNo);
      if (server)
        setConflict({
          local: { title: sent.title, text: sent.text },
          server: { title: server.title ?? '', text: server.text, version: server.version },
        });
      setNet('error');
    } else if (r.reason === 'not_editable') {
      setReadOnly(true);
      setMessage(r.message ?? t('notEditable'));
      setNet('error');
    } else if (r.reason === 'invalid') {
      setMessage(r.message ?? t('invalid'));
      setNet('error');
    } else setNet('offline');
    return false;
  }, [conflict, initial.partNo, initial.workId, persistLocal, readOnly, t]);

  const touch = (nextText: string, nextTitle: string) => {
    latest.current = { text: nextText, title: nextTitle };
    dirty.current = true;
    persistLocal();
    if (timer.current) clearTimeout(timer.current);
    if (typeof navigator !== 'undefined' && !navigator.onLine) {
      setNet('offline');
      return;
    }
    timer.current = setTimeout(() => void flush(), AUTOSAVE_MS);
  };

  // Açılışta bu cihazdaki kayıt sunucudakiyle karşılaştırılır; yalnızca bir kez çalışır.
  // biome-ignore lint/correctness/useExhaustiveDependencies: açılışta bir kez
  useEffect(() => {
    if (initial.readOnly) return;
    try {
      const raw = localStorage.getItem(key(initial));
      if (!raw) return;
      const st = JSON.parse(raw) as Saved;
      if (st.text === initial.text && st.title === (initial.title ?? '')) return;
      if (st.baseVersion === initial.version) {
        setText(st.text);
        setTitle(st.title);
        touch(st.text, st.title);
        setMessage(t('restored'));
      } else if (st.baseVersion < initial.version)
        setConflict({
          local: { title: st.title, text: st.text },
          server: { title: initial.title ?? '', text: initial.text, version: initial.version },
        });
    } catch {
      /* bozuk kayıt yok sayılır */
    }
  }, []);

  useEffect(() => {
    const on = () => {
      if (dirty.current) void flush();
      else setNet((n) => (n === 'offline' ? 'idle' : n));
    };
    const off = () => setNet('offline');
    const leave = (e: BeforeUnloadEvent) => {
      if (dirty.current) e.preventDefault();
    };
    window.addEventListener('online', on);
    window.addEventListener('offline', off);
    window.addEventListener('beforeunload', leave);
    return () => {
      window.removeEventListener('online', on);
      window.removeEventListener('offline', off);
      window.removeEventListener('beforeunload', leave);
    };
  }, [flush]);

  const go = async (mode?: 'zamanla') => {
    if (timer.current) clearTimeout(timer.current);
    const ok = await flush();
    if (ok || !dirty.current)
      router.push(
        `${href('S-05', { workId: initial.workId, partNo: initial.partNo })}${mode ? '?mod=zamanla' : ''}`,
      );
  };

  const insert = (token: string) => {
    const el = area.current;
    const at = el ? el.selectionStart : text.length;
    const next = `${text.slice(0, at)}${at > 0 ? '\n\n' : ''}${token}\n\n${text.slice(at)}`;
    setText(next);
    touch(next, title);
    el?.focus();
  };

  const keepLocalDraft = () => {
    if (!conflict) return;
    version.current = conflict.server.version;
    latest.current = conflict.local;
    setConflict(null);
    dirty.current = true;
    setNet('idle');
    timer.current = setTimeout(() => void flush(), 100);
  };
  const keepServerDraft = () => {
    if (!conflict) return;
    version.current = conflict.server.version;
    setText(conflict.server.text);
    setTitle(conflict.server.title);
    latest.current = { text: conflict.server.text, title: conflict.server.title };
    dirty.current = false;
    persistLocal();
    setConflict(null);
    setNet('saved');
  };

  const when = (iso: string) =>
    f$.dateTime(new Date(iso), {
      day: 'numeric',
      month: 'long',
      hour: '2-digit',
      minute: '2-digit',
    });
  const state =
    net === 'saving'
      ? t('saving')
      : net === 'offline'
        ? t('offline')
        : net === 'error'
          ? t('saveError')
          : savedAt
            ? t('savedAt', { time: when(savedAt) })
            : t('notSaved');

  if (conflict)
    return (
      <div className={s.canvas}>
        <h2 className={s.heading}>{t('conflictTitle')}</h2>
        <p className={s.text}>{t('conflictBody')}</p>
        <div className={s.compare}>
          <div>
            <h3 className={s.heading}>{t('conflictLocal')}</h3>
            <p className={s.small}>{t('wordCount', { n: countWords(conflict.local.text) })}</p>
            <blockquote className={s.quote}>{conflict.local.text}</blockquote>
          </div>
          <div>
            <h3 className={s.heading}>{t('conflictServer')}</h3>
            <p className={s.small}>{t('wordCount', { n: countWords(conflict.server.text) })}</p>
            <blockquote className={s.quote}>{conflict.server.text}</blockquote>
          </div>
        </div>
        <div className={s.actions}>
          <PrimaryButton onClick={keepLocalDraft}>{t('keepLocal')}</PrimaryButton>
          <TextLink onClick={keepServerDraft}>{t('keepServer')}</TextLink>
        </div>
      </div>
    );

  return (
    <div className={s.editor}>
      <div className={s.canvas}>
        {initial.editorNote && (
          <section className={s.section}>
            <h2 className={s.heading}>{t('editorNote')}</h2>
            <blockquote className={s.quote}>{initial.editorNote}</blockquote>
          </section>
        )}
        {readOnly && <p className={s.warn}>{t('readOnly')}</p>}
        {message && (
          <p className={s.warn} role="status">
            {message}
          </p>
        )}

        <div className={f.field}>
          <label htmlFor="e-title" className={f.label}>
            {t('titleLabel')}
          </label>
          <input
            id="e-title"
            className={f.input}
            maxLength={initial.titleMaxLength}
            value={title}
            readOnly={readOnly}
            onChange={(e) => {
              setTitle(e.target.value);
              touch(text, e.target.value);
            }}
          />
        </div>

        {preview ? (
          <div className={s.canvas} aria-live="polite">
            <p className={s.small}>{t('previewNote')}</p>
            {title.trim() && <h2 className={s.heading}>{title}</h2>}
            <Prose doc={doc} />
          </div>
        ) : (
          <>
            <label htmlFor="e-text" className="sr-only">
              {t('textLabel')}
            </label>
            <textarea
              id="e-text"
              ref={area}
              className={s.area}
              value={text}
              readOnly={readOnly}
              spellCheck
              lang="tr"
              placeholder={t('placeholder')}
              onChange={(e) => {
                setText(e.target.value);
                touch(e.target.value, title);
              }}
            />
          </>
        )}

        <div className={s.statusRow} aria-live="polite">
          <span>
            {initial.mode === 'poetry'
              ? t('lineCount', { n: lines, max: L.maxLines ?? 0 })
              : t('wordCount', { n: words })}
            {L.maxWords !== null
              ? ` · ${t('limitWords', { min: L.minWords ?? 0, max: L.maxWords })}`
              : ''}
          </span>
          <span>{state}</span>
        </div>
        {belowList && <p className={s.warn}>{t('belowList', { min: L.listMinWords ?? 0 })}</p>}
        {over && <p className={s.warn}>{t('over')}</p>}
        {net === 'offline' && <p className={s.warn}>{t('offlineNote')}</p>}
        <p className={s.small}>{t('noAi')}</p>

        {!readOnly && (
          <div className={s.actions}>
            {over || words === 0 ? (
              <span className={s.small}>{t('sendClosed')}</span>
            ) : (
              <PrimaryButton onClick={() => void go()}>{t('send')}</PrimaryButton>
            )}
            {!over && words > 0 && (
              <TextLink onClick={() => void go('zamanla')}>{t('schedule')}</TextLink>
            )}
            <TextLink onClick={() => setPreview((p) => !p)}>
              {preview ? t('edit') : t('preview')}
            </TextLink>
            {initial.canDelete && (
              <DangerLink onClick={() => setConfirmDelete(true)}>{t('delete')}</DangerLink>
            )}
          </div>
        )}
        {readOnly && (
          <div className={s.actions}>
            <TextLink href={href('S-03', { workId: initial.workId })}>{t('toWork')}</TextLink>
            <TextLink onClick={() => setPreview((p) => !p)}>
              {preview ? t('edit') : t('preview')}
            </TextLink>
          </div>
        )}
        {confirmDelete && (
          <form ref={deleteForm} action={deleteDraftAction} className={s.confirm}>
            <input type="hidden" name="workId" value={initial.workId} />
            <input type="hidden" name="partNo" value={initial.partNo} />
            <p className={s.text}>{t('deleteConfirm', { no: initial.partNo })}</p>
            <div className={s.actions}>
              <DangerLink onClick={() => deleteForm.current?.requestSubmit()}>
                {t('deleteYes')}
              </DangerLink>
              <TextLink onClick={() => setConfirmDelete(false)}>{t('deleteNo')}</TextLink>
            </div>
          </form>
        )}
      </div>

      <aside className={s.side} aria-label={t('sideLabel')}>
        {initial.side.theme && (
          <details>
            <summary>{t('theme')}</summary>
            <p className={s.heading}>{initial.side.theme.title}</p>
            <p className={s.small}>{initial.side.theme.body}</p>
          </details>
        )}
        {initial.side.guide.length > 0 && (
          <details>
            <summary>{t('guide')}</summary>
            {initial.side.guide.map((g) => (
              <div key={g.title + g.body.slice(0, 12)}>
                <p className={s.heading}>{g.title}</p>
                <p className={s.small}>{g.body}</p>
              </div>
            ))}
          </details>
        )}
        {initial.side.previousEnd && (
          <details>
            <summary>{t('previousEnd', { no: initial.partNo - 1 })}</summary>
            <blockquote className={s.quote}>{initial.side.previousEnd}</blockquote>
          </details>
        )}
        {!readOnly && initial.mode === 'prose' && <ScripturePanel onInsert={insert} />}
        <details>
          <summary>{t('history')}</summary>
          {initial.revisions.length ? (
            <ul className={s.list}>
              {initial.revisions.map((r) => (
                <li key={r.revisionNo} className={s.item}>
                  <span className={s.itemMain}>
                    {t('revision', { no: r.revisionNo })} · {when(r.createdAt)} ·{' '}
                    {t('wordCount', { n: r.wordCount })}
                  </span>
                  <StatusLabel>{t(`revKind_${r.kind}`)}</StatusLabel>
                </li>
              ))}
            </ul>
          ) : (
            <p className={s.small}>{t('noHistory')}</p>
          )}
        </details>
        <details>
          <summary>{t('formatHelp')}</summary>
          <p className={s.small}>{t('formatBody')}</p>
        </details>
      </aside>
    </div>
  );
}

/** Ayet ve hadis bloğu: kaynak arama ile seçilir; kaynakta yoksa elle yazılır ve "doğrulanmadı" olarak editöre gider. */
function ScripturePanel({ onInsert }: { onInsert: (token: string) => void }) {
  const t = useTranslations('studio.editor');
  const [q, setQ] = useState('');
  const [hits, setHits] = useState<Hit[] | null>(null);
  const [ref, setRef] = useState('');
  const [body, setBody] = useState('');
  const clean = (v: string) => v.replace(/[|{}]/g, ' ').replace(/\s+/g, ' ').trim();
  return (
    <details>
      <summary>{t('scripture')}</summary>
      <div className={f.field}>
        <label htmlFor="sc-q" className={f.label}>
          {t('scriptureSearch')}
        </label>
        <input id="sc-q" className={f.input} value={q} onChange={(e) => setQ(e.target.value)} />
        <TextLink
          onClick={async () =>
            setHits(q.trim().length >= 2 ? await scriptureAction(q.trim(), 'tr') : [])
          }
        >
          {t('scriptureFind')}
        </TextLink>
      </div>
      {hits && !hits.length && <p className={s.small}>{t('scriptureNone')}</p>}
      {hits?.map((h) => (
        <div key={h.id}>
          <p className={s.small}>
            <strong>{h.ref}</strong> · {h.text}
          </p>
          <TextLink onClick={() => onInsert(`{{alıntı:${h.id}|${clean(h.ref)}|${clean(h.text)}}}`)}>
            {t('scriptureAdd')}
          </TextLink>
        </div>
      ))}
      <p className={s.small}>{t('scriptureManual')}</p>
      <div className={f.field}>
        <label htmlFor="sc-ref" className={f.label}>
          {t('scriptureRef')}
        </label>
        <input
          id="sc-ref"
          className={f.input}
          value={ref}
          onChange={(e) => setRef(e.target.value)}
        />
      </div>
      <div className={f.field}>
        <label htmlFor="sc-body" className={f.label}>
          {t('scriptureText')}
        </label>
        <textarea
          id="sc-body"
          className={f.area}
          rows={3}
          value={body}
          onChange={(e) => setBody(e.target.value)}
        />
      </div>
      <TextLink
        onClick={() => {
          if (!clean(ref) || !clean(body)) return;
          onInsert(`{{alıntı:|${clean(ref)}|${clean(body)}}}`);
          setRef('');
          setBody('');
        }}
      >
        {t('scriptureAddManual')}
      </TextLink>
    </details>
  );
}
