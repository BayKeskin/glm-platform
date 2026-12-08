import 'server-only';
import { href, type StaffRole } from '@qlm/contracts';
import { notFound } from 'next/navigation';
import { api } from './api';
import { requireStaff } from './review';

/** Yönetim ekranları görev ister. Oturum yoksa Giriş'e, görev yoksa "bulunamadı"ya gider. */
export const requireAdmin = (...roles: StaffRole[]) => requireStaff(...roles);

/** Sayfanın sezonu: ?sezon=… ya da programın bugünkü sezonu. Sezon yoksa K-02'ye gönderilir. */
export async function pickSeason(sezon?: string) {
  const page = await api.adminSeasons(sezon);
  if (!page.selected) return { page, id: null as string | null, back: href('K-02') };
  return { page, id: page.selected.id, back: href('K-02') };
}

/** Kayıt bulunamadığında ekran notFound gösterir. */
export const missing = () => notFound();
