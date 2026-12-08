import 'server-only';
import { href, type PartStatus } from '@qlm/contracts';
import { redirect } from 'next/navigation';
import { api } from './api';

/** Stüdyo ekranları giriş ister; oturum yoksa Giriş'e gider. */
export async function requireViewer() {
  const v = await api.me();
  if (!v) redirect(href('H-10'));
  return v;
}

type Kind = 'secondary' | 'green' | 'yellow' | 'red' | 'accent';
/** Durum etiketi rengi; anlamı her zaman sözcük taşır (StatusLabel içindeki metin). */
export const partStatusKind = (s: PartStatus): Kind =>
  s === 'published'
    ? 'green'
    : s === 'changes_requested'
      ? 'yellow'
      : s === 'rejected' || s === 'unpublished'
        ? 'red'
        : 'secondary';
