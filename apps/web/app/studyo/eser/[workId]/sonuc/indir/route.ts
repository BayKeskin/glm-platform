import { criteria } from '@qlm/contracts';
import { getTranslations } from 'next-intl/server';
import { ApiFailure, api } from '@/lib/api';

const fmt = (n: number | null) => (n == null ? '-' : n.toLocaleString('tr'));

/** S-13 "Dökümü indir": puan dökümünün düz metin sürümü (yazarın kendi kaydı için). */
export async function GET(_: Request, ctx: { params: Promise<{ workId: string }> }) {
  const { workId } = await ctx.params;
  let r: Awaited<ReturnType<typeof api.resultBreakdown>>;
  try {
    r = await api.resultBreakdown(workId);
  } catch (e) {
    if (e instanceof ApiFailure && e.status < 500) return new Response(null, { status: e.status });
    throw e;
  }
  const t = await getTranslations('studio.result');
  const pct = (n: number) => `%${Math.round(n * 100)}`;
  const lines = [r.title, r.seasonYear ? t('season', { year: r.seasonYear }) : '', ''];
  if (!r.published) lines.push(t('pending'));
  else {
    lines.push(
      `${t('reader', { w: pct(r.weights.reader) })}: ${t('readerLine', { score: fmt(r.readerScore), votes: r.voteCount })}`,
      `${t('judge', { w: pct(r.weights.judge) })}: ${fmt(r.judgeScore)}`,
      `${t('bonus', { pct: r.bonusPct })}: ${fmt(r.bonus)}`,
      `${t('combined')}: ${fmt(r.combined)}`,
    );
    if (r.rank && r.total) lines.push(t('rank', { rank: r.rank, total: r.total }));
    if (r.criteria) {
      lines.push('', t('criteriaTitle'));
      for (const c of criteria)
        lines.push(
          `${t('criterion', { name: t(`c_${c}`), w: pct(r.criteriaWeights[c]) })}: ${fmt(r.criteria[c])}`,
        );
    }
    for (const x of r.rationales) lines.push('', x.label, x.text);
  }
  return new Response(`${lines.join('\n')}\n`, {
    headers: {
      'content-type': 'text/plain; charset=utf-8',
      'content-disposition': `attachment; filename="puan-dokumu-${workId}.txt"`,
      'cache-control': 'no-store',
    },
  });
}
