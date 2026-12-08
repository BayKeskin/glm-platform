'use server';
import { href } from '@qlm/contracts';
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
const on = (f: FormData, k: string) => f.get(k) === 'on';

// ---------------------------------------------------------------- S-06
export async function withdrawAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  const partNo = Number(text(f, 'partNo'));
  try {
    await api.withdraw(workId, partNo);
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status === 409)) throw e;
  }
  revalidatePath(href('S-03', { workId }));
  redirect(href('S-03', { workId }));
}

// ---------------------------------------------------------------- S-07
export async function typoFixAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  const partNo = Number(text(f, 'partNo'));
  try {
    await api.submitTypoFix(workId, partNo, String(f.get('text') ?? ''));
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('S-03', { workId }));
  redirect(href('S-03', { workId }));
}

// ---------------------------------------------------------------- Y-01
export async function takeAction(f: FormData): Promise<void> {
  const id = text(f, 'submissionId');
  try {
    await api.take(id);
  } catch (e) {
    guest(e);
    if (e instanceof ApiFailure && e.body?.error.code === 'guide_unread') redirect(href('Y-10'));
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(`${href('Y-01')}?hata=${encodeURIComponent(e.body?.error.code ?? 'error')}`);
  }
  redirect(href('Y-02', { submissionId: id }));
}

export async function nextAction(): Promise<void> {
  let id: string | null;
  try {
    id = (await api.queueNext()).submissionId;
  } catch (e) {
    guest(e);
    if (e instanceof ApiFailure && e.body?.error.code === 'guide_unread') redirect(href('Y-10'));
    throw e;
  }
  redirect(id ? href('Y-02', { submissionId: id }) : `${href('Y-01')}?bos=1`);
}

// ---------------------------------------------------------------- Y-02 (istemciden çağrılır)
export async function readEndAction(submissionId: string): Promise<boolean> {
  try {
    await api.readEnd(submissionId);
    return true;
  } catch {
    return false;
  }
}

export async function passagesAction(
  submissionId: string,
  passages: { start: number; end: number; note: string | null }[],
): Promise<boolean> {
  try {
    await api.passages(submissionId, { passages });
    return true;
  } catch {
    return false;
  }
}

export async function handoffAction(_: FormState, f: FormData): Promise<FormState> {
  try {
    await api.handoff(text(f, 'submissionId'), text(f, 'reason'));
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  redirect(href('Y-01'));
}

export async function safeguardingAction(_: FormState, f: FormData): Promise<FormState> {
  try {
    await api.safeguardingNotice(text(f, 'submissionId'), {
      concern: text(f, 'concern'),
      severity: text(f, 'severity'),
      note: text(f, 'note'),
    });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  return { notice: 'saved' };
}

// ---------------------------------------------------------------- Y-03
export async function decideAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'submissionId');
  const opt = (k: string) => text(f, k) || undefined;
  const body = {
    outcome: text(f, 'outcome'),
    reasonCode: opt('reasonCode'),
    noteToAuthor: opt('noteToAuthor'),
    newLevel: opt('newLevel'),
    levelReason: opt('levelReason'),
    escalateReason: opt('escalateReason'),
    urgent: on(f, 'urgent'),
    boardNote: opt('boardNote'),
    internalNote: opt('internalNote'),
  };
  try {
    await api.decide(id, body);
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('Y-01'));
  redirect(`${href('Y-01')}?karar=1`);
}

// ---------------------------------------------------------------- Y-10
export async function guideAckAction(): Promise<void> {
  try {
    await api.guideAcknowledge();
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('Y-10'));
  redirect(href('Y-10'));
}

export async function guideUpsertAction(_: FormState, f: FormData): Promise<FormState> {
  const examples = text(f, 'examples')
    .split('\n')
    .map((x) => x.trim())
    .filter(Boolean);
  try {
    await api.guideUpsert({
      code: text(f, 'code'),
      section: text(f, 'section'),
      title: text(f, 'title'),
      body: text(f, 'body'),
      examples,
      explanatory: on(f, 'explanatory'),
    });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('Y-10'));
  return { notice: 'saved' };
}
