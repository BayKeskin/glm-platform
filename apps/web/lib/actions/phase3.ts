'use server';
import { href } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';

/** Faz 3 (dilim 12) eylemleri: S-16 çeviri, S-17 medya, eleştirmen yazısı (G4). */

function guest(e: unknown): void {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
}
const values = (f: FormData): Record<string, string> =>
  Object.fromEntries([...f.entries()].filter(([, v]) => typeof v === 'string')) as Record<
    string,
    string
  >;
const on = (f: FormData, k: string) => f.get(k) === 'on';
const orNull = (f: FormData, k: string) => text(f, k) || null;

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

async function once(path: string, job: () => Promise<unknown>, after?: string): Promise<void> {
  try {
    await job();
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(
      `${path}${path.includes('?') ? '&' : '?'}hata=${encodeURIComponent(e.body?.error.message ?? '')}`,
    );
  }
  revalidatePath(path);
  redirect(after ?? path);
}

// ---------------------------------------------------------------- S-16
export async function translationGrantAction(
  workId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const path = href('S-16', { workId });
  return run(f, path, () =>
    api.translationGrant(workId, {
      languages: f.getAll('languages').map(String),
      allowMachine: on(f, 'allowMachine'),
      consent: on(f, 'consent'),
    }),
  );
}
export async function translationRevokeAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  await once(href('S-16', { workId }), () =>
    api.translationRevoke(workId, {
      onRevoke: text(f, 'onRevoke') === 'remove' ? 'remove' : 'keep',
    }),
  );
}
export async function translationClaimAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  const path = href('S-16', { workId });
  let created = '';
  try {
    created = (
      await api.translationClaim({
        workId,
        language: text(f, 'language'),
        title: text(f, 'title'),
        machine: on(f, 'machine'),
        accept: on(f, 'accept'),
      })
    ).translationWorkId;
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(path);
  redirect(href('S-03', { workId: created }));
}
export async function translationReleaseAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  await once(href('S-16', { workId }), () => api.translationRelease(text(f, 'claimId')));
}

// ---------------------------------------------------------------- S-17
const MEDIA = href('S-17');
export async function mediaLinkAction(_: FormState, f: FormData): Promise<FormState> {
  const d = text(f, 'durationSeconds');
  return run(f, MEDIA, () =>
    api.mediaLink({
      workId: text(f, 'workId'),
      url: text(f, 'url'),
      altText: text(f, 'altText'),
      thirdPartyDeclared: on(f, 'thirdParty'),
      personsDeclared: on(f, 'persons'),
      durationSeconds: d ? Number(d) : undefined,
    }),
  );
}
export async function mediaMoveAction(f: FormData): Promise<void> {
  const ids = text(f, 'ids').split(',').filter(Boolean);
  const i = ids.indexOf(text(f, 'id'));
  const j = text(f, 'dir') === 'up' ? i - 1 : i + 1;
  if (i < 0 || j < 0 || j >= ids.length) return redirect(MEDIA);
  const a = ids[i] as string;
  ids[i] = ids[j] as string;
  ids[j] = a;
  await once(MEDIA, () => api.mediaOrder(ids));
}
export async function mediaRemoveAction(f: FormData): Promise<void> {
  await once(MEDIA, () => api.mediaRemove(text(f, 'id')));
}
export async function mediaResetAction(f: FormData): Promise<void> {
  await once(MEDIA, () => api.mediaReset(text(f, 'id')));
}
export async function mediaAttachAction(f: FormData): Promise<void> {
  const [workId, partNo] = text(f, 'target').split(':');
  await once(MEDIA, () =>
    api.mediaAttach(text(f, 'id'), {
      workId,
      partNo: Number(partNo),
      caption: orNull(f, 'caption'),
    }),
  );
}
export async function mediaDetachAction(f: FormData): Promise<void> {
  await once(MEDIA, () =>
    api.mediaDetach(text(f, 'id'), {
      workId: text(f, 'workId'),
      partNo: Number(text(f, 'partNo')),
      caption: null,
    }),
  );
}

// ---------------------------------------------------------------- G4
export async function critiqueCreateAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('S-18'), () =>
    api.critiqueCreate({
      workId: text(f, 'workId'),
      title: text(f, 'title'),
      body: text(f, 'body'),
    }),
  );
}
export async function critiqueEditAction(
  id: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  return run(f, href('S-18'), () =>
    api.critiqueEdit(id, { title: text(f, 'title'), body: text(f, 'body') }),
  );
}
export async function critiqueSubmitAction(f: FormData): Promise<void> {
  await once(href('S-18'), () => api.critiqueSubmit(text(f, 'id')));
}
export async function critiqueReplyAction(
  workId: string,
  id: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  return run(f, href('O-05', { workId }), () => api.critiqueReply(id, { body: text(f, 'body') }));
}
export async function critiqueDecideAction(
  id: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const publish = text(f, 'decision') === 'publish';
  return run(f, href('Y-14'), () =>
    api.critiqueDecide(id, { decision: publish ? 'publish' : 'reject', note: orNull(f, 'note') }),
  );
}
