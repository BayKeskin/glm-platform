'use client';
import { useRouter } from 'next/navigation';
import { useEffect, useRef } from 'react';
import { progressAction } from '@/lib/actions/engagement';

const EVERY_MS = 15_000;
const IDLE_MS = 60_000;

/**
 * D2: okuma sinyalleri. Yalnızca sekme görünürken ve son bir dakikada kaydırma, dokunma ya da tuş
 * hareketi varken süre sayılır (arka plandaki sekme ve kapalı ekran sayılmaz). Kararı sunucu verir;
 * doğrulama gelince sayfa yenilenir ve oy ile yorum formları açılır.
 */
export function ProgressReporter({
  partId,
  targetId,
  verified,
}: {
  partId: string;
  targetId: string;
  verified: boolean;
}) {
  const router = useRouter();
  const state = useRef({ seconds: 0, scroll: 0, lastMove: Date.now(), sent: 0, done: verified });

  useEffect(() => {
    const s = state.current;
    const measure = () => {
      const el = document.getElementById(targetId);
      if (!el) return;
      const r = el.getBoundingClientRect();
      const seen = ((window.innerHeight - r.top) / Math.max(r.height, 1)) * 100;
      s.scroll = Math.max(s.scroll, Math.min(100, Math.max(0, seen)));
    };
    const move = () => {
      s.lastMove = Date.now();
      measure();
    };
    const tick = setInterval(() => {
      if (document.visibilityState === 'visible' && Date.now() - s.lastMove < IDLE_MS) s.seconds++;
    }, 1000);
    const send = setInterval(async () => {
      if (s.done) return;
      const delta = s.seconds - s.sent;
      if (delta <= 0) return;
      s.sent += delta;
      const r = await progressAction(partId, s.scroll, delta);
      if (!r || !r.counted) {
        s.done = true; // yazar kendi eserinde ya da oturum yok: yeniden denenmez
        return;
      }
      if (r.verified) {
        s.done = true;
        router.refresh();
      }
    }, EVERY_MS);
    measure();
    window.addEventListener('scroll', move, { passive: true });
    window.addEventListener('pointerdown', move);
    window.addEventListener('keydown', move);
    return () => {
      clearInterval(tick);
      clearInterval(send);
      window.removeEventListener('scroll', move);
      window.removeEventListener('pointerdown', move);
      window.removeEventListener('keydown', move);
    };
  }, [partId, targetId, router]);

  return null;
}
