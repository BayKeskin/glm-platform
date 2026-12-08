import { ApiFailure, api } from '@/lib/api';

/** K-16: analiz özetini CSV olarak indirir. Görev denetimi ve denetim kaydı API'dedir (403 → 404). */
export async function GET(req: Request): Promise<Response> {
  const u = new URL(req.url);
  const q = Object.fromEntries(
    ['sezon', 'from', 'to', 'by'].map((k) => [k, u.searchParams.get(k) ?? undefined]),
  );
  try {
    const f = await api.adminAnalyticsExport(q);
    return new Response(f.content, {
      headers: {
        'content-type': 'text/csv; charset=utf-8',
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
