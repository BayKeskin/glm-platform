import 'server-only';
import { href } from '@qlm/contracts';
import { redirect } from 'next/navigation';
import { ApiFailure, api } from './api';

/** Giriş gerektiren hesap ekranları: oturum yoksa Giriş'e gider. Kaydı süren hesaplar da geçer. */
export async function requireAccount() {
  try {
    return await api.account();
  } catch (e) {
    if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
    throw e;
  }
}
