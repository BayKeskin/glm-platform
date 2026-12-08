import 'server-only';
import { randomUUID } from 'node:crypto';
import type { AuthNext } from '@qlm/contracts';
import { href } from '@qlm/contracts';
import { cookies } from 'next/headers';

const DAY = 86_400;
const secure = process.env.NODE_ENV === 'production';
const base = { httpOnly: true, sameSite: 'lax', secure, path: '/' } as const;

/** Oturum jetonu: httpOnly çerez; sayfa betikleri okuyamaz. */
export const sessionToken = async () => (await cookies()).get('qlm_session')?.value ?? null;

export async function setSession(token: string) {
  (await cookies()).set('qlm_session', token, { ...base, maxAge: 30 * DAY });
}
export async function clearSession() {
  (await cookies()).delete('qlm_session');
}

/** Cihaz anahtarı: yeni cihaz doğrulaması için; sunucuda yalnızca özeti saklanır. */
export async function deviceKey(): Promise<string> {
  const jar = await cookies();
  const have = jar.get('qlm_device')?.value;
  if (have) return have;
  const key = randomUUID() + randomUUID();
  jar.set('qlm_device', key, { ...base, maxAge: 5 * 365 * DAY });
  return key;
}

/** Kod bekleyen doğrulama isteğinin kimliği (H-03, H-10 kod adımı, H-12 adres değişikliği). */
export const challengeId = async () => (await cookies()).get('qlm_challenge')?.value ?? null;
export async function setChallenge(id: string) {
  (await cookies()).set('qlm_challenge', id, { ...base, maxAge: 15 * 60 });
}
export async function clearChallenge() {
  (await cookies()).delete('qlm_challenge');
}

/** Yaş engeline takılan cihaz: kısa süre içinde başka doğum tarihiyle yeniden deneme engellenir. */
export const ageBlocked = async () => (await cookies()).get('qlm_age_block')?.value === '1';
export async function setAgeBlock() {
  (await cookies()).set('qlm_age_block', '1', { ...base, maxAge: DAY });
}

/**
 * Veli onay sayfasından girişe ya da kayda giden veli: oturum açılınca onay sayfasına döner. Jeton yalnızca
 * httpOnly çerezde durur (adres çubuğuna ya da başka bir yola yazılmaz).
 */
const TOKEN_RE = /^[\w-]{8,200}$/;
export const guardianReturn = async () => {
  const v = (await cookies()).get('qlm_guardian_return')?.value ?? null;
  return v && TOKEN_RE.test(v) ? v : null;
};
export async function setGuardianReturn(token: string) {
  if (TOKEN_RE.test(token))
    (await cookies()).set('qlm_guardian_return', token, { ...base, maxAge: DAY });
}
export async function clearGuardianReturn() {
  (await cookies()).delete('qlm_guardian_return');
}

/**
 * Uygulamayla giriş (H-16) sırasında oturumu olmayan kullanıcı: girişten sonra etkileşim sayfasına döner. Etkileşim
 * kimliği yalnızca httpOnly çerezde ve 10 dakika durur (sağlayıcının etkileşim süresi).
 */
const UID_RE = /^[\w-]{10,100}$/;
export const oidcReturn = async () => {
  const v = (await cookies()).get('qlm_oidc_return')?.value ?? null;
  return v && UID_RE.test(v) ? v : null;
};
export async function setOidcReturn(uid: string) {
  if (UID_RE.test(uid)) (await cookies()).set('qlm_oidc_return', uid, { ...base, maxAge: 10 * 60 });
}
export async function clearOidcReturn() {
  (await cookies()).delete('qlm_oidc_return');
}

/** Oturumdan sonra gidilecek ekran; kaydı biten veli bekleyen onay sayfasına, uygulamayla giren kullanıcı izin ekranına döner. */
export async function afterAuth(next: AuthNext): Promise<string> {
  if (next === 'home') {
    const token = await guardianReturn();
    if (token) return href('H-07', { token });
    const uid = await oidcReturn();
    if (uid) return href('H-16', { uid });
  }
  return nextHref(next);
}

/** Oturumdan sonra gidilecek ekran. */
export function nextHref(next: AuthNext): string {
  switch (next) {
    case 'profile':
      return href('H-08');
    case 'terms':
      return href('H-09');
    case 'guardian':
      return href('H-05');
    case 'guardian_waiting':
      return href('H-06');
    case 'suspended':
      return href('H-15');
    case 'home':
      return href('O-01');
  }
}
