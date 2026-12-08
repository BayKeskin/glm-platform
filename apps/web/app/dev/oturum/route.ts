import { type NextRequest, NextResponse } from 'next/server';

/**
 * Yalnızca geliştirme: /dev/oturum?rumuz=serpil geliştirme oturumunu açar, /dev/oturum oturumu kapatır.
 * Canlı ortamda 404 döner. Dilim 2 (H-10 Giriş) gelince kaldırılır.
 */
export function GET(req: NextRequest) {
  if (process.env.NODE_ENV === 'production' || process.env.DEV_AUTH !== '1')
    return new NextResponse(null, { status: 404 });
  const pen = req.nextUrl.searchParams.get('rumuz');
  const res = NextResponse.redirect(new URL('/', req.url));
  if (pen) res.cookies.set('qlm_dev', pen, { httpOnly: true, sameSite: 'lax', path: '/' });
  else res.cookies.delete('qlm_dev');
  return res;
}
