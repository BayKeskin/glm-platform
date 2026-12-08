import { ApiFailure, api } from '@/lib/api';

/** S-17: yüklemeyi başlatır. Tarayıcı JSON gönderir; oturum ve doğrulama API'dedir. */
export async function POST(req: Request): Promise<Response> {
  try {
    return Response.json(await api.mediaStart(await req.json()));
  } catch (e) {
    return fail(e);
  }
}

export function fail(e: unknown): Response {
  if (e instanceof ApiFailure && e.status < 500)
    return Response.json(e.body ?? { error: { code: 'error', message: '' } }, { status: e.status });
  throw e;
}
