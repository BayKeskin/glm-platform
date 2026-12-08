'use server';
import { href } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';
import { clearOidcReturn, deviceKey, setChallenge, setOidcReturn, setSession } from '@/lib/session';

/** Ortak kimlik (dilim 13) eylemleri: H-16 giriş ve izin, H-17 bağlı uygulamalar, K-20 uygulamalar ve anahtarlar. */

function guest(e: unknown): void {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
}
const values = (f: FormData): Record<string, string> =>
  Object.fromEntries([...f.entries()].filter(([, v]) => typeof v === 'string')) as Record<
    string,
    string
  >;

async function once(path: string, job: () => Promise<unknown>): Promise<void> {
  try {
    await job();
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(`${path}?hata=${encodeURIComponent(e.body?.error.message ?? '')}`);
  }
  revalidatePath(path);
  redirect(path);
}

// ---------------------------------------------------------------- H-16
/**
 * API'nin `Set-Cookie` satırlarını tarayıcıya aktarır. Yalnızca sağlayıcının çerezleri (`_interaction…`, `_session…`);
 * qLm'in kendi çerezlerine API dokunamaz.
 */
async function forwardCookies(lines: string[]): Promise<void> {
  const jar = await cookies();
  for (const line of lines) {
    const [pair = '', ...attrs] = line.split(';').map((x) => x.trim());
    const eq = pair.indexOf('=');
    if (eq < 1) continue;
    const name = pair.slice(0, eq);
    if (!/^_(interaction|session)/.test(name)) continue;
    const opt: Parameters<typeof jar.set>[2] = {};
    for (const a of attrs) {
      const [k = '', ...rest] = a.split('=');
      const v = rest.join('=');
      switch (k.toLowerCase()) {
        case 'path':
          opt.path = v;
          break;
        case 'expires':
          opt.expires = new Date(v);
          break;
        case 'max-age':
          opt.maxAge = Number(v);
          break;
        case 'httponly':
          opt.httpOnly = true;
          break;
        case 'secure':
          opt.secure = true;
          break;
        case 'samesite':
          opt.sameSite = v.toLowerCase() as 'lax' | 'strict' | 'none';
          break;
      }
    }
    jar.set(name, pair.slice(eq + 1), opt);
  }
}

/** Sağlayıcının döndürdüğü adres: yalnızca http(s); başka şemaya (javascript: vb.) gidilmez. */
function safeRedirect(to: string): string {
  return /^(https?:\/\/|\/(?!\/))/.test(to) ? to : href('O-01');
}

/** Oturumu olmayan kullanıcı H-16'da giriş yapar; ikinci adım gerekirse H-10 kod adımından sonra buraya döner. */
export async function oidcLoginAction(uid: string, _: FormState, f: FormData): Promise<FormState> {
  const identifier = text(f, 'identifier');
  await setOidcReturn(uid);
  let r: Awaited<ReturnType<typeof api.login>>;
  try {
    r = await api.login({
      identifier,
      password: String(f.get('password') ?? ''),
      deviceKey: await deviceKey(),
    });
  } catch (e) {
    return failure(e, { identifier });
  }
  if (r.result === 'code') {
    await setChallenge(r.challengeId);
    redirect(`${href('H-10')}?adim=kod&neden=${r.reason}`);
  }
  await setSession(r.sessionToken);
  redirect(href('H-16', { uid }));
}

async function finish(uid: string, job: () => ReturnType<typeof api.oidcConfirm>): Promise<void> {
  let to: string;
  try {
    const r = await job();
    await forwardCookies(r.setCookies);
    to = r.data.redirectTo;
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(`${href('H-16', { uid })}?hata=${encodeURIComponent(e.body?.error.message ?? '')}`);
  }
  await clearOidcReturn();
  redirect(safeRedirect(to));
}

export async function oidcConfirmAction(f: FormData): Promise<void> {
  await finish(text(f, 'uid'), api.oidcConfirm);
}
export async function oidcAbortAction(f: FormData): Promise<void> {
  await finish(text(f, 'uid'), api.oidcAbort);
}

// ---------------------------------------------------------------- H-17
export async function connectionRevokeAction(f: FormData): Promise<void> {
  await once(href('H-17'), () => api.connectionRevoke(text(f, 'clientId')));
}

// ---------------------------------------------------------------- K-20
const lines = (v: string) =>
  v
    .split(/\r?\n/)
    .map((x) => x.trim())
    .filter(Boolean);

export async function oauthClientCreateAction(_: FormState, f: FormData): Promise<FormState> {
  const t = await getTranslations('identity.clients');
  try {
    const r = await api.oauthClientCreate({
      name: text(f, 'name'),
      type: text(f, 'type'),
      redirectUris: lines(text(f, 'redirectUris')),
      scopes: f.getAll('scopes').map(String),
      allowsMinors: f.get('allowsMinors') === 'on',
    });
    revalidatePath(href('K-20'));
    return r.secret
      ? { reveal: { label: t('secretOnce'), value: r.secret } }
      : { reveal: { label: t('createdNoSecret'), value: r.id } };
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
}

export async function oauthClientStatusAction(
  clientId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  try {
    await api.oauthClientStatus(clientId, { status: text(f, 'status'), reason: text(f, 'reason') });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('K-20'));
  redirect(href('K-20'));
}

export async function apiKeyCreateAction(
  clientId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const t = await getTranslations('identity.clients');
  try {
    const r = await api.apiKeyCreate(clientId, {
      scopes: f.getAll('keyScopes').map(String),
      days: Number(text(f, 'days')),
    });
    revalidatePath(href('K-20'));
    return { reveal: { label: t('keyOnce'), value: r.key } };
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
}

export async function apiKeyRevokeAction(f: FormData): Promise<void> {
  await once(href('K-20'), () => api.apiKeyRevoke(text(f, 'keyId')));
}
