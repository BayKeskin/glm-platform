import { ApiFailure, api } from '@/lib/api';

/**
 * K-16: Doğru Soru aktarımı. Lisanslı yayımlanmış soruların dosyası hazırlanır ve indirilir; aktarım
 * `question_exports` ve denetim kaydına yazılır. POST: yan etkisi olan işlem bağlantıyla tetiklenmez.
 */
export async function POST(req: Request): Promise<Response> {
  // Başka siteden gönderilen form bu işlemi tetikleyemez.
  const origin = req.headers.get('origin');
  if (!origin || new URL(origin).host !== req.headers.get('host'))
    return new Response(null, { status: 403 });
  try {
    const f = await api.adminQuestionsExport();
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
