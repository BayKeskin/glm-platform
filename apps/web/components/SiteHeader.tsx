import {
  type Corner,
  corners,
  href,
  type LevelCode,
  type Section,
  type Viewer,
} from '@qlm/contracts';
import { buildMenu, defaultSelection, defaultStrings, Header, type IssueSelection } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import { api } from '@/lib/api';

/** Pilotta açık düzeyler ve bölümler (Mimari §12 Faz 1). Çocuk hesabında yetişkin düzeyi görünmez. */
const PILOT_LEVELS: LevelCode[] = ['high', 'adult'];
const PILOT_SECTIONS: Section[] = ['everyone', 'authors'];

/** Her ekranın üst çubuğu. Sunucuda menüyü kurar, etkileşimi istemci bileşeni yürütür. */
export async function SiteHeader(props: {
  viewer: Viewer | null;
  big?: boolean;
  selection?: IssueSelection;
  themeTitle?: string | null;
}) {
  const t = await getTranslations();
  const levels = PILOT_LEVELS.filter((l) => !(props.viewer?.isMinor && l === 'adult')).map(
    (code) => ({ code, name: t(`level.${code}`) }),
  );
  const menu = buildMenu({
    viewer: props.viewer,
    selection: props.selection ?? defaultSelection,
    cornerNames: Object.fromEntries(corners.map((c) => [c, t(`corner.${c}`)])) as Record<
      Corner,
      string
    >,
    levels,
    sections: PILOT_SECTIONS,
    themeTitle: props.themeTitle,
    languageName: t('language.tr'),
    strings: defaultStrings,
  });
  // Kitaplık yüzen bloğu: giriş yapmış okurun "okumaya devam" satırları (en çok üç). Hata sayfayı bozmaz.
  const library = props.viewer
    ? await api
        .library()
        .then((l) => ({
          continue: l.continue
            .filter((i) => i.title && i.partNo)
            .slice(0, 3)
            .map((i) => ({
              label: i.title as string,
              href: href('O-06', { workId: i.workId, partNo: i.partNo as number }),
            })),
          newParts: [],
        }))
        .catch(() => undefined)
    : undefined;
  return <Header viewer={props.viewer} menu={menu} library={library} big={props.big} />;
}
