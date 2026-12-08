import { ApiFailure, api } from '@/lib/api';

/** Y-12 dışa aktarma: API'den CSV alır ve indirme olarak verir. Görev denetimi API'dedir (403 → 404). */
export async function GET(req: Request): Promise<Response> {
  const u = new URL(req.url);
  const q = Object.fromEntries(
    ['from', 'to', 'language', 'level'].map((k) => [k, u.searchParams.get(k) || undefined]),
  );
  try {
    const csv = await api.metricsCsv(q);
    return new Response(csv, {
      headers: {
        'content-type': 'text/csv; charset=utf-8',
        'content-disposition': 'attachment; filename="kuyruk-gostergeleri.csv"',
      },
    });
  } catch (e) {
    if (e instanceof ApiFailure && (e.status === 401 || e.status === 403))
      return new Response(null, { status: 404 });
    throw e;
  }
}
