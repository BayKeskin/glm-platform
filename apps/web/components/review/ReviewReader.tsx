'use client';
import { type DiffOp, type Finding, type Passage } from '@qlm/contracts';
import { PrimaryButton, TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { Fragment, useCallback, useEffect, useRef, useState } from 'react';
import { passagesAction, readEndAction } from '@/lib/actions/review';
import { Diff } from './Diff';
import s from './review.module.css';

type Mark = { start: number; end: number; sev?: string; passage?: boolean };

/** Metni işaret sınırlarından parçalara böler; her parça başlangıç konumunu taşır (seçimi metne çevirmek için). */
function segments(text: string, marks: Mark[]) {
  const cuts = new Set<number>([0, text.length]);
  for (const m of marks) {
    cuts.add(Math.max(0, Math.min(text.length, m.start)));
    cuts.add(Math.max(0, Math.min(text.length, m.end)));
  }
  const pts = [...cuts].sort((a, b) => a - b);
  return pts.slice(0, -1).map((start, i) => {
    const end = pts[i + 1] ?? text.length;
    const on = marks.filter((m) => m.start <= start && m.end >= end);
    return { start, end, on };
  });
}

/**
 * Y-02 metin alanı. Bulgular çizgi biçimiyle işaretlenir; editör pasaj seçip not ekler. Metnin sonu görülünce
 * (ya da yazım düzeltmesinde fark sonuna gelinince) sunucuya bildirilir ve "Karar ver" açılır.
 */
export function ReviewReader(props: {
  submissionId: string;
  text: string | null;
  ops: DiffOp[] | null;
  findings: Finding[];
  passages: Passage[];
  mine: boolean;
  readEnded: boolean;
  decideHref: string;
}) {
  const t = useTranslations('review.inspect');
  const [ended, setEnded] = useState(props.readEnded);
  const [passages, setPassages] = useState(props.passages);
  const [picked, setPicked] = useState<{ start: number; end: number; text: string } | null>(null);
  const [note, setNote] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const sentinel = useRef<HTMLDivElement>(null);
  const root = useRef<HTMLDivElement>(null);
  const sent = useRef(props.readEnded);

  useEffect(() => {
    if (!props.mine || sent.current || !sentinel.current) return;
    const io = new IntersectionObserver((e) => {
      if (e.some((x) => x.isIntersecting) && !sent.current) {
        sent.current = true;
        readEndAction(props.submissionId).then((ok) => {
          if (ok) setEnded(true);
          else sent.current = false;
        });
      }
    });
    io.observe(sentinel.current);
    return () => io.disconnect();
  }, [props.mine, props.submissionId]);

  const save = useCallback(
    async (next: Passage[]) => {
      const ok = await passagesAction(
        props.submissionId,
        next.map((p) => ({ start: p.start, end: p.end, note: p.note })),
      );
      setMsg(ok ? t('saved') : t('saveFailed'));
      return ok;
    },
    [props.submissionId, t],
  );

  /** Seçimi metin konumuna çevirir: her parça data-start taşır. */
  function onSelect() {
    if (!props.mine || props.text === null) return;
    const sel = window.getSelection();
    if (!sel || sel.isCollapsed || !sel.rangeCount || !root.current) return setPicked(null);
    const r = sel.getRangeAt(0);
    const pos = (n: Node, off: number): number | null => {
      const el = (n.nodeType === 3 ? n.parentElement : (n as Element))?.closest('[data-start]');
      if (!el || !root.current?.contains(el)) return null;
      return Number((el as HTMLElement).dataset.start) + off;
    };
    const a = pos(r.startContainer, r.startOffset);
    const b = pos(r.endContainer, r.endOffset);
    if (a === null || b === null || b <= a) return setPicked(null);
    setPicked({ start: a, end: b, text: (props.text ?? '').slice(a, b) });
  }

  async function add() {
    if (!picked) return;
    const p: Passage = {
      id: `n${Date.now()}`,
      start: picked.start,
      end: picked.end,
      excerpt: picked.text,
      note: note.trim() || null,
    };
    const next = [...passages, p].sort((x, y) => x.start - y.start);
    if (await save(next)) {
      setPassages(next);
      setPicked(null);
      setNote('');
    }
  }
  async function remove(id: string) {
    const next = passages.filter((p) => p.id !== id);
    if (await save(next)) setPassages(next);
  }

  const marks: Mark[] = [
    ...props.findings
      .filter((f) => f.start !== null && f.end !== null)
      .map((f) => ({ start: f.start ?? 0, end: f.end ?? 0, sev: f.severity })),
    ...passages.map((p) => ({ start: p.start, end: p.end, passage: true })),
  ];

  return (
    <div className={s.column}>
      {props.text !== null ? (
        <div
          ref={root}
          onMouseUp={onSelect}
          onKeyUp={onSelect}
          // biome-ignore lint/a11y/noNoninteractiveTabindex: klavyeyle metin seçimi için
          tabIndex={0}
          role="document"
          className={s.body}
        >
          {segments(props.text, marks).map((g) => {
            const sev = g.on.find((m) => m.sev)?.sev;
            const passage = g.on.some((m) => m.passage);
            const cls = [sev ? s.mark : '', passage ? s.passage : ''].filter(Boolean).join(' ');
            return (
              <Fragment key={g.start}>
                <span data-start={g.start} data-sev={sev} className={cls || undefined}>
                  {props.text?.slice(g.start, g.end)}
                </span>
              </Fragment>
            );
          })}
        </div>
      ) : (
        props.ops && <Diff ops={props.ops} />
      )}
      <div ref={sentinel} className={s.sentinel} aria-hidden="true" />

      {props.mine && props.text !== null && (
        <>
          <p className={s.small}>{t('markHint')}</p>
          {picked && (
            <div className={s.column}>
              <p className={s.small}>{t('selected', { text: picked.text.slice(0, 120) })}</p>
              <label className={s.small}>
                {t('noteLabel')}
                <input
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  maxLength={500}
                  className={s.noteInput}
                />
              </label>
              <div>
                <TextLink onClick={add}>{t('addPassage')}</TextLink>
              </div>
            </div>
          )}
          {passages.length > 0 && (
            <div className={s.column}>
              <h3 className={s.h3}>{t('passagesTitle')}</h3>
              <ul className={s.plain}>
                {passages.map((p) => (
                  <li key={p.id} className={s.finding}>
                    <blockquote className={s.quote}>{p.excerpt.slice(0, 200)}</blockquote>
                    {p.note && <span className={s.small}>{p.note}</span>}
                    <span>
                      <TextLink onClick={() => remove(p.id)}>{t('removePassage')}</TextLink>
                    </span>
                  </li>
                ))}
              </ul>
            </div>
          )}
          {msg && (
            <p className={s.small} role="status">
              {msg}
            </p>
          )}
        </>
      )}

      {props.mine &&
        (ended ? (
          <div>
            <PrimaryButton href={props.decideHref}>{t('decide')}</PrimaryButton>
          </div>
        ) : (
          <p className={s.small} role="status">
            {t('readMore')}
          </p>
        ))}
    </div>
  );
}
