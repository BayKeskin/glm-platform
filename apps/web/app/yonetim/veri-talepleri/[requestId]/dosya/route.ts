import { ApiFailure, api } from '@/lib/api';

/** K-13: hazırlanan veri dosyasını indirme olarak verir. Görev denetimi ve kayıt API'dedir (403 → 404). */
export async function GET(
  _: Request,
  ctx: { params: Promise<{ requestId: string }> },
): Promise<Response> {
  const { requestId } = await ctx.params;
  try {
    const f = await api.dataRequestExport(requestId);
    return new Response(f.content, {
      headers: {
        'content-type': 'application/json; charset=utf-8',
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
