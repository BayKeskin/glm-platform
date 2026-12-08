import { TextLink } from '@qlm/ui';
import s from './studio.module.css';

/** Ekrana özgü ikinci satır: üst çubuğun altında yol ve ekrana özgü bağlantılar. */
export function Crumbs({ items }: { items: { label: string; href: string }[] }) {
  return (
    <nav className={s.crumbs}>
      {items.map((i) => (
        <TextLink key={i.href} href={i.href}>
          {i.label}
        </TextLink>
      ))}
    </nav>
  );
}
