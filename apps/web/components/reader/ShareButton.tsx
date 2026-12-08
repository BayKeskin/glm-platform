'use client';
import { TextLink } from '@qlm/ui';
import { useState } from 'react';

/** Paylaş: destekleyen cihazda sistem paylaşım penceresi, yoksa bağlantıyı panoya kopyalar. */
export function ShareButton(props: { path: string; title: string; label: string; copied: string }) {
  const [note, setNote] = useState('');
  const run = async () => {
    const url = new URL(props.path, window.location.origin).toString();
    try {
      if (navigator.share) {
        await navigator.share({ title: props.title, url });
        return;
      }
      await navigator.clipboard.writeText(url);
      setNote(props.copied);
    } catch {
      /* paylaşım penceresi kapatıldı */
    }
  };
  return (
    <>
      <TextLink onClick={run}>{props.label}</TextLink>
      {note && <output>{note}</output>}
    </>
  );
}
