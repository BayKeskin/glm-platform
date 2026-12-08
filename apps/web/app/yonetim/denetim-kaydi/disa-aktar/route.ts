import { ApiFailure, api } from '@/lib/api';

/** K-15 dışa aktarma: süzgeçlerle CSV üretir ve indirme olarak verir. Görev denetimi API'dedir (403 → 404). */
export async function GET(req: Request): Promise<Response> {
  const u = new URL(req.url);
  const q = Object.fromEntries(
    ['kisi', 'islem', 'konu', 'baslangic', 'bitis'].map((k) => [
      k,
      u.searchParams.get(k) || undefined,
    ]),
  );
  try {
    const f = await api.auditLogExport(q);
    return new Response(f.content, {
      headers: {
        'content-type': 'text/csv; charset=utf-8',
        'content-disposition': `attachment; filename="${f.filename}"`,
        'cache-control': 'no-store',
      },
    });
  } catch (e) {
    if (e instanceof ApiFailure && [401, 403].includes(e.status))
      return new Response(null, { status: 404 });
    throw e;
  }
}
