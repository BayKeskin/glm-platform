'use server';
import { href, localToInstant } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';

/** Oturum yoksa (401) eylem Giriş'e götürür. */
function guest(e: unknown): void {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
}
const values = (f: FormData): Record<string, string> =>
  Object.fromEntries([...f.entries()].filter(([, v]) => typeof v === 'string')) as Record<
    string,
    string
  >;
const orNull = (f: FormData, k: string) => text(f, k) || null;
const instant = (f: FormData, k: string) => {
  const v = text(f, k);
  return v ? localToInstant(v, 'Europe/Istanbul') : new Date().toISOString();
};

/** Form eylemi: işlemi çalıştırır, hata varsa alan altı uyarıyla döner, başarıda sayfayı yeniler. */
async function run(f: FormData, path: string, job: () => Promise<unknown>): Promise<FormState> {
  try {
    await job();
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(path.split('?')[0] ?? path);
  redirect(path);
}

/** Tek düğmeli eylem: hata olursa sayfa hatayı gösterir. */
async function once(path: string, job: () => Promise<unknown>): Promise<void> {
  try {
    await job();
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(
      `${path}${path.includes('?') ? '&' : '?'}hata=${encodeURIComponent(e.body?.error.message ?? '')}`,
    );
  }
  revalidatePath(path.split('?')[0] ?? path);
  redirect(path);
}

// ---------------------------------------------------------------- K-12
const casePath = (f: FormData) => `${href('K-12')}?vaka=${encodeURIComponent(text(f, 'caseId'))}`;

export async function caseClaimAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, casePath(f), () => api.safeguardingAct(text(f, 'caseId'), 'claim'));
}
export async function caseUpdateAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, casePath(f), () =>
    api.safeguardingAct(text(f, 'caseId'), 'update', {
      severity: text(f, 'severity'),
      notes: orNull(f, 'notes'),
      guardianIsConcern: f.get('guardianIsConcern') === 'on',
    }),
  );
}
export async function caseContactAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, casePath(f), () =>
    api.safeguardingAct(text(f, 'caseId'), 'guardian-contact', {
      contactedAt: instant(f, 'at'),
      note: orNull(f, 'note'),
    }),
  );
}
export async function caseReferAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, casePath(f), () =>
    api.safeguardingAct(text(f, 'caseId'), 'refer', {
      referredAt: instant(f, 'at'),
      note: orNull(f, 'note'),
    }),
  );
}
export async function caseFreezeAction(f: FormData): Promise<void> {
  await once(casePath(f), () =>
    api.safeguardingAct(text(f, 'caseId'), 'freeze', { reason: text(f, 'reason') }),
  );
}
export async function caseCloseAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-12'), () =>
    api.safeguardingAct(text(f, 'caseId'), 'close', {
      kind: text(f, 'kind'),
      reason: text(f, 'reason'),
    }),
  );
}

// ---------------------------------------------------------------- K-13
const dataPath = href('K-13');

export async function dataPrepareAction(f: FormData): Promise<void> {
  await once(dataPath, () => api.dataRequestAct(text(f, 'id'), 'prepare'));
}
export async function dataResolveAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, dataPath, () =>
    api.dataRequestAct(text(f, 'id'), 'resolve', {
      result: text(f, 'result'),
      note: text(f, 'note'),
    }),
  );
}
export async function dataEraseAction(f: FormData): Promise<void> {
  await once(dataPath, () =>
    api.dataRequestAct(text(f, 'id'), 'erase', { note: text(f, 'note'), confirm: true }),
  );
}
export async function dataRemoveWorkAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, dataPath, () =>
    api.dataRequestAct(text(f, 'id'), 'remove-work', { note: text(f, 'note') }),
  );
}
export async function copyrightAskAction(f: FormData): Promise<void> {
  await once(dataPath, () => api.copyrightAct(text(f, 'id'), 'ask-author'));
}
export async function copyrightExplanationAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, dataPath, () =>
    api.copyrightAct(text(f, 'id'), 'explanation', { text: text(f, 'text') }),
  );
}
export async function copyrightDecideAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, dataPath, () =>
    api.copyrightAct(text(f, 'id'), 'decide', {
      decision: text(f, 'decision'),
      note: text(f, 'note'),
    }),
  );
}
export async function copyrightForwardAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, dataPath, () =>
    api.copyrightAct(text(f, 'id'), 'forward', { note: text(f, 'note') }),
  );
}

// ---------------------------------------------------------------- K-14
const sanctionPath = (f: FormData) => {
  const h = text(f, 'penName') || text(f, 'hesap');
  return h ? `${href('K-14')}?hesap=${encodeURIComponent(h)}` : href('K-14');
};
export async function sanctionApplyAction(_: FormState, f: FormData): Promise<FormState> {
  const days = text(f, 'days');
  return run(f, sanctionPath(f), () =>
    api.sanctionApply({
      penName: text(f, 'penName'),
      kind: text(f, 'kind'),
      reasonCode: text(f, 'reasonCode'),
      reason: text(f, 'reason'),
      workId: orNull(f, 'workId'),
      boardCaseId: orNull(f, 'boardCaseId'),
      days: days ? Number(days) : null,
    }),
  );
}
export async function sanctionLiftAction(f: FormData): Promise<void> {
  await once(sanctionPath(f), () => api.sanctionLift(text(f, 'id'), text(f, 'reason')));
}
