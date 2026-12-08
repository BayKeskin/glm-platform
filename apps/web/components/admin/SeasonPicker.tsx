import { TextLink } from '@qlm/ui';
import { getTranslations } from 'next-intl/server';
import s from './admin.module.css';

/** Sezon seçimi: birden çok sezon varsa sezon adları bağlantı olarak, seçili olan sözcükle işaretli. */
export async function SeasonPicker(props: {
  path: string;
  seasons: { id: string; year: number; name: string; status: string }[];
  selected: string | null;
}) {
  const t = await getTranslations('admin');
  if (props.seasons.length < 2) return null;
  return (
    <nav className={s.row} aria-label={t('picker')}>
      {props.seasons.map((x) =>
        x.id === props.selected ? (
          <strong key={x.id}>{t('pickerCurrent', { name: x.name })}</strong>
        ) : (
          <TextLink key={x.id} href={`${props.path}?sezon=${x.id}`}>
            {x.name}
          </TextLink>
        ),
      )}
    </nav>
  );
}
