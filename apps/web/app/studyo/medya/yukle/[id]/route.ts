import { ApiFailure, api } from '@/lib/api';

type Ctx = { params: Promise<{ id: string }> };

const fail = (e: unknown): Response => {
  if (e instanceof ApiFailure && e.status < 500)
    return Response.json(e.body ?? { error: { code: 'error', message: '' } }, { status: e.status });
  throw e;
};

/** S-17: yükleme durumu; kesilen yükleme sunucunun bildiği bayttan sürer. */
export async function GET(_: Request, ctx: Ctx): Promise<Response> {
  try {
    return Response.json(await api.mediaState((await ctx.params).id));
  } catch (e) {
    return fail(e);
  }
}

/** S-17: bir dosya parçası (ham bayt, `?offset=`). Yanıt API'nin durumudur. */
export async function PUT(req: Request, ctx: Ctx): Promise<Response> {
  const { id } = await ctx.params;
  const offset = Number(new URL(req.url).searchParams.get('offset') ?? '0');
  const res = await api.mediaChunk(id, offset, await req.arrayBuffer());
  return new Response(res.body, {
    status: res.status,
    headers: { 'content-type': 'application/json', 'cache-control': 'no-store' },
  });
}
