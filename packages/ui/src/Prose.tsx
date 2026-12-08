import { blockText, type Doc, type TextNode } from '@qlm/contracts';
import { splitDropCap } from './dropcap.ts';
import s from './prose.module.css';

/** İlk paragrafı büyük baş harfle dizer. Kapak yazısı ve bölüm açılışı kullanır. */
export function DropCapParagraph({ text, dir = 'ltr' }: { text: string; dir?: 'ltr' | 'rtl' }) {
  const d = splitDropCap(text, dir);
  if (!d) return <p>{text}</p>;
  return (
    <p>
      <span className={s.dropcap} aria-hidden="true">
        {d.cap}
      </span>
      <span className="sr-only">{d.cap}</span>
      {d.rest}
    </p>
  );
}

/** Satır içi metin: italik işaretli parçalar <em> olur. */
function Inline({ nodes }: { nodes?: TextNode[] }) {
  return (
    <>
      {(nodes ?? []).map((n, i) => {
        const key = `${i}-${n.text.length}`;
        return n.marks?.some((m) => m.type === 'italic') ? (
          <em key={key}>{n.text}</em>
        ) : (
          <span key={key}>{n.text}</span>
        );
      })}
    </>
  );
}

/**
 * Yapılandırılmış belgeyi okur görünümünde dizer: paragraf, ara başlık, sahne geçişi, şiir kıtası,
 * ayet ve hadis bloğu. Dipnot Faz 2'de eklenir.
 */
export function Prose({
  doc,
  dropCap = true,
  dir = 'ltr',
}: {
  doc: Doc;
  dropCap?: boolean;
  dir?: 'ltr' | 'rtl';
}) {
  let firstDone = false;
  return (
    <div className={s.prose} dir={dir}>
      {doc.content.map((b, i) => {
        const key = `${b.type}-${i}`;
        if (b.type === 'scene_break')
          return (
            <div key={key} className={s.sceneBreak} aria-hidden="true">
              ***
            </div>
          );
        if (b.type === 'paragraph') {
          const text = blockText(b);
          if (dropCap && !firstDone && text.trim()) {
            firstDone = true;
            return <DropCapParagraph key={key} text={text} dir={dir} />;
          }
          return (
            <p key={key}>
              <Inline nodes={b.content} />
            </p>
          );
        }
        if (b.type === 'heading')
          return (
            <h3 key={key} className={s.heading}>
              <Inline nodes={b.content} />
            </h3>
          );
        if (b.type === 'verse')
          return (
            <div key={key} className={s.verse}>
              {b.lines.map((line, j) => (
                // biome-ignore lint/suspicious/noArrayIndexKey: kıta satırları değişmez, sıra kimliktir
                <div key={`${j}-${line}`}>{line}</div>
              ))}
            </div>
          );
        if (b.type === 'scripture')
          return (
            <blockquote key={key} className={s.scripture}>
              {b.arabic && (
                <p className={s.arabic} dir="rtl" lang="ar">
                  {b.arabic}
                </p>
              )}
              <p>{b.meaning}</p>
              <footer className={s.scriptureRef}>{b.ref}</footer>
            </blockquote>
          );
        return null;
      })}
    </div>
  );
}
