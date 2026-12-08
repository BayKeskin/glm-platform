'use client';
import { useState } from 'react';
import s from './home.module.css';

/** "Bu liste nasıl hesaplanır?" açıklaması: istekle açılır (Tasarım ilkesi 4). */
export function HowList({ title, body }: { title: string; body: string }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" className={s.how} aria-expanded={open} onClick={() => setOpen(!open)}>
        {title}
      </button>
      {open && <p className={s.small}>{body}</p>}
    </>
  );
}
