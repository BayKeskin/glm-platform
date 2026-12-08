import { api } from '@/lib/api';

/**
 * Medya dosyası (O-06, S-17). Yayımlanmış bölümün dosyası herkese, diğerleri yalnızca sahibine açılır; denetim
 * API'dedir. Tür yalnızca API'nin bildirdiği izinli biçimlerden gelir; `nosniff` ve kum havuzu başlığı eklenir.
 */
export async function GET(_: Request, ctx: { params: Promise<{ id: string }> }): Promise<Response> {
  const { id } = await ctx.params;
  const res = await api.mediaFile(id);
  if (!res.ok) return new Response(null, { status: 404 });
  return new Response(res.body, {
    headers: {
      'content-type': res.headers.get('content-type') ?? 'application/octet-stream',
      'content-length': res.headers.get('content-length') ?? '',
      'x-content-type-options': 'nosniff',
      'content-security-policy': "default-src 'none'; sandbox",
      'cache-control': 'private, max-age=300',
    },
  });
}
