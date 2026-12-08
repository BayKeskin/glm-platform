'use server';
import { href } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';
import { clearGuardianReturn, clearSession, setGuardianReturn } from '@/lib/session';

/** Oturum yoksa (401) eylem Giriş'e götürür. */
function guest(e: unknown): void {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
}

// ---------------------------------------------------------------- H-05, H-06 (çocuk)
export async function inviteAction(_: FormState, f: FormData): Promise<FormState> {
  const values = { contact: text(f, 'contact'), relationship: text(f, 'relationship') };
  try {
    await api.guardianInviteSend({
      contact: values.contact,
      relationship: values.relationship || 'legal_guardian',
    });
  } catch (e) {
    guest(e);
    return failure(e, values);
  }
  redirect(href('H-06'));
}

export async function resendInviteAction(_: FormState): Promise<FormState> {
  try {
    await api.guardianInviteResend();
  } catch (e) {
    guest(e);
    return failure(e);
  }
  return { notice: 'inviteResent' };
}

export async function closeAccountAction(): Promise<void> {
  try {
    await api.guardianCloseAccount();
  } catch (e) {
    guest(e);
    throw e;
  }
  await clearSession();
  redirect(href('O-01'));
}

// ---------------------------------------------------------------- H-07 (veli)
export async function consentDecisionAction(
  token: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const t = await getTranslations('guardian.consent.errors');
  const name = text(f, 'name');
  const checks = ['declareGuardian', 'acceptPrivacy', 'acceptTerms', 'acceptContest'] as const;
  const missing = checks.filter((c) => f.get(c) !== 'on');
  if (missing.length || name.length < 3)
    return {
      message: t('incomplete'),
      values: { name },
      fields: {
        ...(name.length < 3 ? { name: t('name') } : {}),
        ...(missing.length ? { consent: t('check') } : {}),
      },
    };
  try {
    await api.guardianConsentDecide(token, {
      decision: 'approve',
      name,
      declareGuardian: true,
      acceptPrivacy: true,
      acceptTerms: true,
      acceptContest: true,
    });
  } catch (e) {
    return failure(e, { name });
  }
  await clearGuardianReturn();
  redirect(`${href('H-07', { token })}?sonuc=onaylandi`);
}

/**
 * Onay için veli hesabı gerekir: veli girişe ya da kayda gider, oturum açılınca bu sayfaya döner.
 * Başka bir hesapla girilmişse önce o oturum kapanır.
 */
export async function guardianAccountAction(
  token: string,
  target: 'login' | 'register' | 'switch',
): Promise<FormState> {
  await setGuardianReturn(token);
  if (target === 'switch') {
    await api.logout().catch(() => null);
    await clearSession();
  }
  redirect(target === 'register' ? href('H-01') : href('H-10'));
}

export async function consentRejectAction(token: string): Promise<void> {
  await api.guardianConsentDecide(token, { decision: 'reject' });
  await clearGuardianReturn();
  redirect(`${href('H-07', { token })}?sonuc=reddedildi`);
}

// ---------------------------------------------------------------- V-03
export async function requestDecisionAction(_: FormState, f: FormData): Promise<FormState> {
  const decision = text(f, 'decision') === 'approve' ? 'approve' : 'reject';
  try {
    await api.guardianRequestDecide({
      requestId: text(f, 'requestId'),
      decision,
      announceName: text(f, 'announceName') || undefined,
    });
  } catch (e) {
    guest(e);
    return failure(e, { announceName: text(f, 'announceName') });
  }
  revalidatePath(href('V-03'));
  return { notice: decision === 'approve' ? 'approved' : 'rejected' };
}

export async function revokeApprovalAction(f: FormData): Promise<void> {
  try {
    await api.guardianRevoke({
      type: text(f, 'type') === 'consent' ? 'consent' : 'link',
      id: text(f, 'id'),
      works: text(f, 'works') === 'remove' ? 'remove' : 'keep',
    });
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('V-03'));
  revalidatePath(href('V-01'));
}

// ---------------------------------------------------------------- H-14
export async function dataRequestAction(_: FormState, f: FormData): Promise<FormState> {
  const kind = text(f, 'kind') || 'export';
  const child = text(f, 'child') || undefined;
  const values = { kind, detail: text(f, 'detail'), worksChoice: text(f, 'worksChoice') };
  try {
    await api.dataRequest({
      kind,
      detail: values.detail || undefined,
      worksChoice: values.worksChoice || undefined,
      password: String(f.get('password') ?? ''),
      childLinkId: child,
    });
  } catch (e) {
    guest(e);
    return failure(e, values);
  }
  revalidatePath(href('H-14'));
  redirect(`${href('H-14')}${child ? `?cocuk=${child}&` : '?'}talep=${kind}`);
}

export async function withdrawRequestAction(f: FormData): Promise<void> {
  try {
    await api.dataRequestWithdraw(text(f, 'id'));
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('H-14'));
}

export async function revokeConsentAction(f: FormData): Promise<void> {
  try {
    await api.consentRevoke(text(f, 'id'));
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('H-14'));
}
