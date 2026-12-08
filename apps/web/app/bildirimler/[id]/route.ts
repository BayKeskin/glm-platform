import { href, Uuid } from '@qlm/contracts';
import { type NextRequest, NextResponse } from 'next/server';
import { api } from '@/lib/api';

/**
 * Bildirime dokunma: bildirimi okundu sayar ve ilgili ekrana yönlendirir. Ekran bilinmiyorsa
 * bildirim merkezine döner. Oturum yoksa Giriş'e gider.
 */
export async function GET(req: NextRequest, ctx: { params: Promise<{ id: string }> }) {
  const { id } = await ctx.params;
  const go = (path: string) => NextResponse.redirect(new URL(path, req.url));
  if (!Uuid.safeParse(id).success) return go(href('O-13'));
  try {
    const r = await api.notificationOpen(id);
    return go(r.href ?? href('O-13'));
  } catch {
    return go(href('H-10'));
  }
}
