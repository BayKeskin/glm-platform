'use client';
import { DangerLink, TextLink } from '@qlm/ui';
import { type ReactNode, useState } from 'react';
import s from './reader.module.css';

/**
 * Tehlikeli eylem: önce kırmızı bağlantı, sonra sonucu yazan ikinci onay. `action` bir sunucu eylemidir;
 * gizli alanlar children ile gelir.
 */
export function ConfirmAction(props: {
  label: string;
  consequence: string;
  confirm: string;
  cancel: string;
  action: (data: FormData) => Promise<void>;
  children?: ReactNode;
}) {
  const [open, setOpen] = useState(false);
  if (!open) return <DangerLink onClick={() => setOpen(true)}>{props.label}</DangerLink>;
  return (
    <form action={props.action} className={s.confirm}>
      {props.children}
      <p className={s.small}>{props.consequence}</p>
      <div className={s.inline}>
        <TextLink submit>{props.confirm}</TextLink>
        <TextLink onClick={() => setOpen(false)}>{props.cancel}</TextLink>
      </div>
    </form>
  );
}
