import { ApiFailure, api } from '@/lib/api';

/** K-11: antoloji dosyası (izinli eserler, kitapta görünecek adlarla). Görev denetimi API'dedir. */
export async function GET(
  _: Request,
  ctx: { params: Promise<{ anthologyId: string }> },
): Promise<Response> {
  const { anthologyId } = await ctx.params;
  try {
    const f = await api.adminAnthologyExport(anthologyId);
    return new Response(f.content, {
      headers: {
        'content-type': 'text/markdown; charset=utf-8',
        'content-disposition': `attachment; filename="${f.filename}"`,
        'cache-control': 'no-store',
      },
    });
  } catch (e) {
    if (e instanceof ApiFailure && [401, 403, 404].includes(e.status))
      return new Response(null, { status: 404 });
    throw e;
  }
}
