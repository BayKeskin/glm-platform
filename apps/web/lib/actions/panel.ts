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
const orNull = (f: FormData, k: string) => text(f, k) || null;

// ---------------------------------------------------------------- Y-05 kurul
export async function boardVoteAction(_: FormState, f: FormData): Promise<FormState> {
  const caseId = text(f, 'caseId');
  try {
    await api.boardVote(caseId, {
      vote: text(f, 'vote'),
      opinion: text(f, 'opinion'),
      guideExample: f.get('guideExample') === 'on',
      guideText: orNull(f, 'guideText'),
      sanctionProposal: orNull(f, 'sanctionProposal'),
    });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('Y-05', { caseId }));
  redirect(href('Y-05', { caseId }));
}

export async function boardRecuseAction(_: FormState, f: FormData): Promise<FormState> {
  try {
    await api.boardRecuse(text(f, 'caseId'), { reason: text(f, 'reason') });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  redirect(href('Y-04'));
}

export async function boardFinalizeAction(_: FormState, f: FormData): Promise<FormState> {
  try {
    await api.boardFinalize(text(f, 'caseId'), {
      noteToAuthor: orNull(f, 'noteToAuthor'),
      reasonCode: orNull(f, 'reasonCode'),
    });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  redirect(`${href('Y-04')}?karar=1`);
}

// ---------------------------------------------------------------- Y-06 itiraz
export async function appealResultAction(_: FormState, f: FormData): Promise<FormState> {
  try {
    await api.appealResult(text(f, 'appealId'), {
      result: text(f, 'result'),
      reason: text(f, 'reason'),
    });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  redirect(`${href('Y-01')}?itiraz=1`);
}

export async function appealEscalateAction(f: FormData): Promise<void> {
  try {
    await api.appealEscalate(text(f, 'appealId'), { note: orNull(f, 'note') });
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
  }
  redirect(`${href('Y-01')}?itiraz=kurul`);
}

// ---------------------------------------------------------------- Y-07 yorum denetimi
export async function commentDecideAction(f: FormData): Promise<void> {
  const decision = text(f, 'decision');
  try {
    await api.commentDecide(text(f, 'commentId'), {
      decision,
      reason: decision === 'reject' ? text(f, 'reason') || null : null,
      version: Number(text(f, 'version')),
    });
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(`${href('Y-07')}?hata=${encodeURIComponent(e.body?.error.code ?? 'error')}`);
  }
  revalidatePath(href('Y-07'));
  redirect(href('Y-07'));
}

export async function commentBanAction(f: FormData): Promise<void> {
  const raw = text(f, 'days');
  try {
    await api.commentBan(text(f, 'commentId'), { days: raw === '' ? null : Number(raw) });
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
    redirect(`${href('Y-07')}?hata=${encodeURIComponent(e.body?.error.code ?? 'error')}`);
  }
  redirect(`${href('Y-07')}?hak=1`);
}

export async function commentSafeguardingAction(f: FormData): Promise<void> {
  try {
    await api.commentSafeguarding(text(f, 'commentId'), {
      concern: 'other',
      severity: 'medium',
      note: text(f, 'note') || 'Yorumda koruma endişesi var.',
    });
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
  }
  redirect(`${href('Y-07')}?koruma=1`);
}

// ---------------------------------------------------------------- Y-08 şikâyet
export async function reportResolveAction(_: FormState, f: FormData): Promise<FormState> {
  try {
    await api.reportResolve({
      subjectType: text(f, 'subjectType'),
      subjectId: text(f, 'subjectId'),
      outcome: text(f, 'outcome'),
      reason: text(f, 'reason'),
      replyToReporter: orNull(f, 'replyToReporter'),
    });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('Y-08'));
  redirect(`${href('Y-08')}?sonuc=1`);
}

// ---------------------------------------------------------------- S-10 yorumlar
export async function replyAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  try {
    await api.commentReply(text(f, 'commentId'), text(f, 'body'));
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  const back = `${href('S-10')}?workId=${encodeURIComponent(workId)}`;
  revalidatePath(href('S-10'));
  redirect(back);
}

export async function hideCommenterAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  try {
    await api.commentHide(text(f, 'commentId'));
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
  }
  redirect(`${href('S-10')}?workId=${encodeURIComponent(workId)}`);
}

// ---------------------------------------------------------------- S-11 itiraz
export async function appealFileAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'subjectId');
  try {
    await api.appealFile(id, { grounds: text(f, 'grounds'), extra: orNull(f, 'extra') });
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('S-11', { decisionId: id }));
  redirect(href('S-11', { decisionId: id }));
}

export async function appealWithdrawAction(f: FormData): Promise<void> {
  const id = text(f, 'subjectId');
  try {
    await api.appealWithdraw(id);
  } catch (e) {
    guest(e);
    if (!(e instanceof ApiFailure && e.status < 500)) throw e;
  }
  redirect(href('S-11', { decisionId: id }));
}

// ---------------------------------------------------------------- S-15 geri çekme
export async function retireAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  let mode: 'withdrawn' | 'requested';
  try {
    mode = (
      await api.retire(workId, {
        reason: orNull(f, 'reason'),
        titleConfirm: text(f, 'titleConfirm'),
        password: String(f.get('password') ?? ''),
      })
    ).mode;
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  redirect(`${href('S-01')}?durum=${mode === 'withdrawn' ? 'cekildi' : 'talep'}`);
}
