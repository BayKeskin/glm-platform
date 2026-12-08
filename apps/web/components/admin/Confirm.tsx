'use client';
import { TextLink } from '@qlm/ui';
import { type ReactNode, useState } from 'react';
import s from './admin.module.css';

/**
 * Geri alınması zor ama tehlikeli olmayan eylem (örneğin dönem geçişi): önce bağlantı, sonra sonucu
 * yazan ikinci onay. `action` bir sunucu eylemidir; gizli alanlar children ile gelir.
 */
export function Confirm(props: {
  label: string;
  consequence: string;
  confirm: string;
  cancel: string;
  action: (data: FormData) => Promise<void>;
  children?: ReactNode;
}) {
  const [open, setOpen] = useState(false);
  if (!open) return <TextLink onClick={() => setOpen(true)}>{props.label}</TextLink>;
  return (
    <form action={props.action} className={s.stack}>
      {props.children}
      <p>{props.consequence}</p>
      <div className={s.row}>
        <TextLink submit>{props.confirm}</TextLink>
        <TextLink onClick={() => setOpen(false)}>{props.cancel}</TextLink>
      </div>
    </form>
  );
}
