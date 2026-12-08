import 'server-only';
import type { GenreCode, LevelCode, Section } from '@qlm/contracts';
import { api } from './api';

/**
 * Hakemlik ve sonuç ekranlarının sezonu: ?sezon=… ya da değerlendirme/sonuç dönemindeki en yeni sezon;
 * o da yoksa programın bugünkü sezonu.
 */
export async function judgingSeason(sezon?: string) {
  const first = await api.adminSeasons(sezon);
  if (sezon || !first.selected) return { page: first, id: first.selected?.id ?? null };
  const pick = first.seasons.find((s) => ['judging', 'results'].includes(s.status));
  if (!pick || pick.id === first.selected.id) return { page: first, id: first.selected.id };
  return { page: await api.adminSeasons(pick.id), id: pick.id };
}

type T = (key: string, v?: Record<string, string | number>) => string;
/** "Hikâye · Lise düzeyi · Herkesin Kalemi" */
export const categoryLabel = (
  t: T,
  c: { genre: GenreCode; level: LevelCode; section?: Section },
  withSection = false,
) =>
  [
    t(`studio.genre.${c.genre}`),
    t(`level.${c.level}`),
    withSection && c.section ? t(`section.${c.section}`) : null,
  ]
    .filter(Boolean)
    .join(' · ');
