'use server';
import { href } from '@qlm/contracts';
import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';
import {
  afterAuth,
  ageBlocked,
  challengeId,
  clearChallenge,
  deviceKey,
  setAgeBlock,
  setChallenge,
  setSession,
} from '@/lib/session';

const pad = (n: string) => n.padStart(2, '0');
const jar = async () => cookies();
async function mismatch(field: string): Promise<FormState> {
  const t = await getTranslations('account.errors');
  return { message: t('mismatch'), fields: { [field]: t('mismatchField') } };
}
const region = async () => (await jar()).get('qlm_region')?.value ?? 'TR';

// ---------------------------------------------------------------- H-01
export async function welcomeAction(_: FormState, f: FormData): Promise<FormState> {
  const store = await jar();
  const lang = text(f, 'language');
  const country = text(f, 'country').toUpperCase();
  if (lang) store.set('qlm_lang', lang, { path: '/', maxAge: 365 * 86_400, sameSite: 'lax' });
  store.set('qlm_region', country, {
    path: '/',
    maxAge: 365 * 86_400,
    httpOnly: true,
    sameSite: 'lax',
  });
  const { regions } = await api.regions();
  if (!regions.find((r) => r.code === country)?.isOpen)
    return { notice: 'closed', values: { country } };
  redirect(href('H-02'));
}

export async function waitlistAction(_: FormState, f: FormData): Promise<FormState> {
  const email = text(f, 'email');
  try {
    await api.waitlist(await region(), email);
  } catch (e) {
    return failure(e, { email });
  }
  return { notice: 'saved' };
}

// ---------------------------------------------------------------- H-02
export async function registerAction(_: FormState, f: FormData): Promise<FormState> {
  if (await ageBlocked()) redirect(href('H-04'));
  const values = {
    day: text(f, 'day'),
    month: text(f, 'month'),
    year: text(f, 'year'),
    address: text(f, 'address'),
    channel: text(f, 'channel'),
  };
  const birthDate = `${values.year.padStart(4, '0')}-${pad(values.month)}-${pad(values.day)}`;
  let r: Awaited<ReturnType<typeof api.register>>;
  try {
    r = await api.register({
      birthDate,
      channel: values.channel || 'email',
      address: values.address,
      password: String(f.get('password') ?? ''),
      regionCode: await region(),
      uiLanguage: (await jar()).get('qlm_lang')?.value ?? 'tr',
    });
  } catch (e) {
    const s = failure(e, values);
    // Alan adları sözleşmedeki adlardan ekrandakilere çevrilir.
    if (s?.fields?.birthDate) s.fields = { ...s.fields, day: s.fields.birthDate };
    return s;
  }
  if (r.next === 'age_block') {
    await setAgeBlock();
    redirect(href('H-04'));
  }
  if (r.next === 'region_closed') redirect(href('H-01'));
  await setChallenge(r.challengeId);
  redirect(href('H-03'));
}

// ---------------------------------------------------------------- H-03 ve H-10 kod adımı
export async function verifyAction(_: FormState, f: FormData): Promise<FormState> {
  const id = await challengeId();
  if (!id) redirect(href('H-02'));
  let v: Awaited<ReturnType<typeof api.verify>>;
  try {
    v = await api.verify({
      challengeId: id,
      code: text(f, 'code').replace(/\s/g, ''),
      deviceKey: await deviceKey(),
    });
  } catch (e) {
    return failure(e);
  }
  await clearChallenge();
  if (v.sessionToken) await setSession(v.sessionToken);
  redirect(await afterAuth(v.next));
}

export async function resendAction(_: FormState): Promise<FormState> {
  const id = await challengeId();
  if (!id) redirect(href('H-02'));
  try {
    await api.resend(id);
  } catch (e) {
    return failure(e);
  }
  return { notice: 'resent' };
}

// ---------------------------------------------------------------- H-10
export async function loginAction(_: FormState, f: FormData): Promise<FormState> {
  const identifier = text(f, 'identifier');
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
  redirect(await afterAuth(r.next));
}

// ---------------------------------------------------------------- H-11
export async function resetRequestAction(_: FormState, f: FormData): Promise<FormState> {
  const identifier = text(f, 'identifier');
  try {
    await api.resetRequest(identifier);
  } catch (e) {
    return failure(e, { identifier });
  }
  return { notice: 'sent' };
}

export async function resetConfirmAction(_: FormState, f: FormData): Promise<FormState> {
  const password = String(f.get('password') ?? '');
  if (password !== String(f.get('password2') ?? '')) return mismatch('password2');
  try {
    await api.resetConfirm(text(f, 'bag'), password);
  } catch (e) {
    return failure(e);
  }
  redirect(`${href('H-10')}?sifre=yenilendi`);
}

// ---------------------------------------------------------------- H-08
function profileBody(f: FormData) {
  return {
    penName: text(f, 'penName'),
    contentLanguages: f.getAll('lang').map(String),
    interestGenres: f.getAll('genre').map(String),
    showRealName: f.get('showRealName') === 'on',
    realName: text(f, 'realName') || null,
  };
}
async function savedProfile(f: FormData, then: () => Promise<FormState>): Promise<FormState> {
  const body = profileBody(f);
  try {
    await api.putProfile(body);
  } catch (e) {
    const s = failure(e, { penName: body.penName, realName: body.realName ?? '' });
    if (s?.fields?.penName) {
      const c = await api.penNameCheck(body.penName).catch(() => null);
      if (c) s.suggestions = c.suggestions;
    }
    return s;
  }
  return then();
}
export async function profileAction(_: FormState, f: FormData): Promise<FormState> {
  const r = await savedProfile(f, async () => null);
  if (r) return r;
  // 18 yaş altı hesapta rumuzdan sonra veli adımı gelir; sözleşmeyi veli onaylar.
  const acc = await api.account();
  redirect(acc.status === 'pending_guardian' ? href('H-05') : href('H-09'));
}

// ---------------------------------------------------------------- H-09
export async function consentAction(_: FormState, f: FormData): Promise<FormState> {
  if (f.get('terms') !== 'on' || f.get('privacy') !== 'on')
    return {
      message: (await getTranslations('account.errors'))('consentBoth'),
      fields: {
        ...(f.get('terms') === 'on'
          ? {}
          : { terms: (await getTranslations('account.errors'))('consentField') }),
        ...(f.get('privacy') === 'on'
          ? {}
          : { privacy: (await getTranslations('account.errors'))('consentField') }),
      },
    };
  let r: Awaited<ReturnType<typeof api.consent>>;
  try {
    r = await api.consent({
      documentIds: f.getAll('doc').map(String),
      announcements: f.get('announcements') === 'on',
    });
  } catch (e) {
    return failure(e);
  }
  redirect(await afterAuth(r.next));
}

// ---------------------------------------------------------------- H-12
export async function settingsAction(_: FormState, f: FormData): Promise<FormState> {
  const body = profileBody(f);
  const lang = text(f, 'uiLanguage');
  const store = await jar();
  const r = await savedProfile(f, async () => {
    try {
      await api.patchAccount({
        uiLanguage: lang || undefined,
        regionCode: text(f, 'regionCode') || undefined,
        timezone: text(f, 'timezone') || undefined,
      });
    } catch (e) {
      return failure(e, { penName: body.penName });
    }
    if (lang) store.set('qlm_lang', lang, { path: '/', maxAge: 365 * 86_400, sameSite: 'lax' });
    return { notice: 'saved' };
  });
  return r;
}

export async function passwordAction(_: FormState, f: FormData): Promise<FormState> {
  const next = String(f.get('next') ?? '');
  if (next !== String(f.get('next2') ?? '')) return mismatch('next2');
  try {
    await api.changePassword({ current: String(f.get('current') ?? ''), next });
  } catch (e) {
    return failure(e);
  }
  redirect(`${href('H-12')}?kaydedildi=sifre`);
}

export async function contactAction(_: FormState, f: FormData): Promise<FormState> {
  const channel = text(f, 'channel') || 'email';
  let r: Awaited<ReturnType<typeof api.changeContact>>;
  try {
    r = await api.changeContact({
      channel,
      address: text(f, 'address'),
      password: String(f.get('password') ?? ''),
    });
  } catch (e) {
    return failure(e, { address: text(f, 'address') });
  }
  await setChallenge(r.challengeId);
  redirect(`${href('H-12')}?degistir=kod`);
}

export async function contactVerifyAction(_: FormState, f: FormData): Promise<FormState> {
  const id = await challengeId();
  if (!id) redirect(href('H-12'));
  try {
    await api.verify({
      challengeId: id,
      code: text(f, 'code').replace(/\s/g, ''),
      deviceKey: await deviceKey(),
    });
  } catch (e) {
    return failure(e);
  }
  await clearChallenge();
  redirect(`${href('H-12')}?kaydedildi=adres`);
}

export async function revokeSessionAction(f: FormData): Promise<void> {
  await api.revokeSession(text(f, 'id'));
  redirect(href('H-12'));
}

// ---------------------------------------------------------------- H-13
export async function notificationsAction(_: FormState, f: FormData): Promise<FormState> {
  const kinds = String(f.get('kinds') ?? '')
    .split(',')
    .filter(Boolean);
  const on = (k: string, ch: string) => f.get(`${k}.${ch}`) === 'on';
  const limit = text(f, 'limit');
  try {
    await api.saveNotificationSettings({
      kinds: kinds.map((kind) => ({
        kind,
        inApp: on(kind, 'inApp'),
        push: on(kind, 'push'),
        email: on(kind, 'email'),
        locked: false,
      })),
      quietFrom: text(f, 'quietFrom') || null,
      quietTo: text(f, 'quietTo') || null,
      dailyPushLimit: limit === '' ? null : Number(limit),
    });
  } catch (e) {
    return failure(e);
  }
  return { notice: 'saved' };
}
