'use client';
import { UiProvider } from '@qlm/ui';
import Link from 'next/link';
import type { ReactNode } from 'react';

export function Providers({ children }: { children: ReactNode }) {
  return <UiProvider Link={Link}>{children}</UiProvider>;
}
