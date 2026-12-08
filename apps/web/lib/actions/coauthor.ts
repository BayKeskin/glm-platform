'use server';
import { href } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';

/** Ortak eser (dilim 13) eylemleri: S-19 katkıcılar ve paylar, S-20 davetler. */

function guest(e: unknown): void {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
}
const values = (f: FormData): Record<string, string> =>
  Object.fromEntries([...f.entries()].filter(([, v]) => typeof v === 'string')) as Record<
    string,
    string
  >;

/** Yüzde (ondalık virgül de olur) → baz puan (10000 = yüzde yüz). Geçersizse NaN; API alan uyarısı verir. */
async function percentToBp(v: string): Promise<number> {
  const n = Number(v.replace('%', '').replace(',', '.').trim());
  return Number.isFinite(n) ? Math.round(n * 100) : Number.NaN;
}

async function run(
  f: FormData,
  path: string,
  job: () => Promise<unknown>,
  after?: string,
): Promise<FormState> {
  try {
    await job();
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(path);
  redirect(after ?? path);
}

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

// ---------------------------------------------------------------- S-19
export async function contributorInviteAction(
  workId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const leadRole = text(f, 'leadRole');
  return run(f, href('S-19', { workId }), async () =>
    api.contributorInvite(workId, {
      penName: text(f, 'penName'),
      role: text(f, 'role'),
      shareBp: await percentToBp(text(f, 'share')),
      ...(leadRole ? { leadRole } : {}),
    }),
  );
}

export async function contributorSharesAction(
  workId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const ids = f.getAll('accountId').map(String);
  const shares = await Promise.all(
    ids.map(async (accountId) => ({
      accountId,
      shareBp: await percentToBp(text(f, `share_${accountId}`)),
    })),
  );
  return run(f, href('S-19', { workId }), () => api.contributorShares(workId, { shares }));
}

export async function contributorRemoveAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  await once(href('S-19', { workId }), () => api.contributorRemove(workId, text(f, 'accountId')));
}

// ---------------------------------------------------------------- S-20
export async function contributionAcceptAction(
  workId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  return run(f, href('S-20'), () =>
    api.contributionAccept(workId, {
      shareBp: Number(text(f, 'shareBp')),
      consent: f.get('consent') === 'on',
    }),
  );
}

export async function contributionDeclineAction(f: FormData): Promise<void> {
  await once(href('S-20'), () => api.contributionDecline(text(f, 'workId')));
}

export async function contributionLeaveAction(f: FormData): Promise<void> {
  await once(href('S-20'), () => api.contributionLeave(text(f, 'workId')));
}
