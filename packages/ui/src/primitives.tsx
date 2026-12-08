'use client';
import type { ReactNode } from 'react';
import s from './base.module.css';
import { useUi } from './context.tsx';

/** Üst başlık (tür ve düzey, durum, tarih): küçük, açık aralıklı büyük harf. */
export function Kicker({
  children,
  strong,
  as: Tag = 'div',
}: {
  children: ReactNode;
  strong?: boolean;
  as?: 'div' | 'h2' | 'span';
}) {
  return <Tag className={strong ? s.kickerStrong : s.kicker}>{children}</Tag>;
}

/**
 * Ekranın TEK asıl eylemi. Vurgu rengi taşıyan tek öge budur; bir ekranda birden fazla kullanılmaz.
 * Etiketi bir fiildir: "Gönder", "Oku", "Onayla".
 */
export function PrimaryButton(props: {
  children: ReactNode;
  href?: string;
  onClick?: () => void;
  type?: 'button' | 'submit';
}) {
  const { Link } = useUi();
  if (props.href)
    return (
      <Link href={props.href} className={s.primary}>
        {props.children}
      </Link>
    );
  return (
    <button type={props.type ?? 'button'} className={s.primary} onClick={props.onClick}>
      {props.children}
    </button>
  );
}

/** İkincil eylem: altı çizili metin bağlantısı. */
export function TextLink(props: {
  children: ReactNode;
  href?: string;
  onClick?: () => void;
  /** Bir formu gönderir (ikincil eylem olarak, ör. "Kodu yeniden gönder"). */
  submit?: boolean;
  /** Gönderen düğmenin adı ve değeri (aynı formda iki eylem, ör. "Taslağı kaydet"). */
  name?: string;
  value?: string;
}) {
  const { Link } = useUi();
  if (props.href)
    return (
      <Link href={props.href} className={s.textLink}>
        {props.children}
      </Link>
    );
  return (
    <button
      type={props.submit ? 'submit' : 'button'}
      className={s.textLink}
      onClick={props.onClick}
      name={props.name}
      value={props.value}
    >
      {props.children}
    </button>
  );
}

/** Tehlikeli eylem: kırmızı metin bağlantısı. Her zaman sonucu yazan ikinci bir onayla kullanılır. */
export function DangerLink(props: { children: ReactNode; onClick: () => void }) {
  return (
    <button type="button" className={s.danger} onClick={props.onClick}>
      {props.children}
    </button>
  );
}

/** Durum etiketi: renk her zaman sözcükle birlikte; çerçeve ve dolgu yok. */
export function StatusLabel({
  kind = 'secondary',
  children,
}: {
  kind?: 'secondary' | 'green' | 'yellow' | 'red' | 'accent';
  children: ReactNode;
}) {
  return (
    <span className={s.status} data-kind={kind}>
      {children}
    </span>
  );
}

/** Ayırıcı: yalnızca 1 px yatay çizgi. strong: mürekkep renginde bölüm çizgisi. */
export function Rule({ strong }: { strong?: boolean }) {
  return <hr className={strong ? s.ruleStrong : s.rule} />;
}
