import { type NextRequest, NextResponse } from 'next/server';
import { api } from '@/lib/api';
import { clearSession } from '@/lib/session';

/** Çıkış: API'deki oturum kapatılır, çerezler silinir. Geliştirme oturumu da kapanır. */
export async function GET(req: NextRequest) {
  await api.logout().catch(() => null);
  await clearSession();
  const res = NextResponse.redirect(new URL('/', req.url));
  res.cookies.delete('qlm_dev');
  return res;
}
