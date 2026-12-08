import 'server-only';
import { href, type StaffRole } from '@qlm/contracts';
import { notFound, redirect } from 'next/navigation';
import { api } from './api';

/** Yayın paneli ekranları görev ister: oturum yoksa Giriş'e, görev yoksa "bulunamadı"ya gider. */
export async function requireStaff(...roles: StaffRole[]) {
  const v = await api.me();
  if (!v) redirect(href('H-10'));
  if (!v.roles.some((r) => roles.includes(r))) notFound();
  return v;
}
