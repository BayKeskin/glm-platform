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
const num = (f: FormData, k: string) => {
  const v = text(f, k).replace(',', '.');
  return v === '' ? null : Number(v);
};
const instant = (f: FormData, k: string) => {
  const v = text(f, k);
  return v ? localToInstant(v, 'Europe/Istanbul') : '';
};
const on = (f: FormData, k: string) => f.get(k) === 'on';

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

// ---------------------------------------------------------------- J-01
export async function declarationSignAction(_: FormState, f: FormData): Promise<FormState> {
  const conflicts: { penName: string; reason: string }[] = [];
  for (let i = 0; i < 5; i++) {
    const pen = text(f, `pen_${i}`);
    if (pen) conflicts.push({ penName: pen, reason: text(f, `reason_${i}`) || 'other' });
  }
  return run(f, href('J-02'), () =>
    api.judgeDeclarationSign({
      conflicts,
      noOtherConflict: on(f, 'noOtherConflict'),
      confidentiality: on(f, 'confidentiality'),
    }),
  );
}

// ---------------------------------------------------------------- J-03, J-05
const scoreOf = (f: FormData) => ({
  themeFit: num(f, 'themeFit'),
  accuracy: num(f, 'accuracy'),
  literaryValue: num(f, 'literaryValue'),
  originality: num(f, 'originality'),
  readerImpact: num(f, 'readerImpact'),
  seriousAccuracyError: on(f, 'seriousAccuracyError'),
  accuracyErrorNote: orNull(f, 'accuracyErrorNote'),
  rationale: orNull(f, 'rationale'),
  shareWithAuthor: on(f, 'shareWithAuthor'),
  committeeNote: orNull(f, 'committeeNote'),
});
const workPath = (f: FormData) => {
  const code = text(f, 'code');
  const asama = text(f, 'asama');
  return `${href('J-03', { blindCode: code })}${asama ? `?asama=${asama}` : ''}`;
};

/** Aynı form iki düğme taşır: "Taslağı kaydet" (intent=draft) ve "Puanı gönder". */
export async function scoreAction(_: FormState, f: FormData): Promise<FormState> {
  const code = text(f, 'code');
  const asama = text(f, 'asama') || undefined;
  const body = scoreOf(f);
  if (text(f, 'intent') === 'draft')
    return run(f, `${workPath(f)}${asama ? '&' : '?'}kaydedildi=1`, () =>
      api.judgeDraft(code, asama, body),
    );
  return run(f, asama === 'final' ? href('J-05') : href('J-02'), () =>
    api.judgeSubmit(code, asama, body),
  );
}

export async function recuseAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('J-02'), () =>
    api.judgeRecuse(text(f, 'code'), { reason: text(f, 'reason'), note: orNull(f, 'note') }),
  );
}

export async function minutesAction(f: FormData): Promise<void> {
  return once(href('J-05'), () =>
    api.judgeMinutes(text(f, 'roundId'), { noAward: on(f, 'noAward') }),
  );
}

// ---------------------------------------------------------------- K-09
const roundsPath = (f: FormData) => {
  const s = text(f, 'sezon');
  return `${href('K-09')}${s ? `?sezon=${encodeURIComponent(s)}` : ''}`;
};

export async function roundSaveAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, roundsPath(f), () =>
    api.adminRoundSave({
      categoryId: text(f, 'categoryId'),
      stage: text(f, 'stage'),
      judgesPerWork: num(f, 'judgesPerWork'),
      threshold: num(f, 'threshold'),
      shortlistSize: num(f, 'shortlistSize'),
      opensAt: instant(f, 'opensAt'),
      closesAt: instant(f, 'closesAt'),
    }),
  );
}
export async function panelAction(_: FormState, f: FormData): Promise<FormState> {
  const members = text(f, 'members')
    .split(/[,\n]/)
    .map((x) => x.trim())
    .filter(Boolean);
  return run(f, roundsPath(f), () => api.adminPanel(text(f, 'categoryId'), members));
}
export async function codesAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () => api.adminCodes(text(f, 'categoryId')));
}
export async function distributeAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () => api.adminDistribute(text(f, 'roundId')));
}
export async function roundOpenAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () => api.adminRoundAct(text(f, 'roundId'), 'open'));
}
export async function roundRemindAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () => api.adminRoundAct(text(f, 'roundId'), 'remind'));
}
export async function roundLockAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () =>
    api.adminRoundAct(text(f, 'roundId'), 'lock', { reason: text(f, 'reason') }),
  );
}
export async function reassignAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () =>
    api.adminAssignmentAct(text(f, 'assignmentId'), 'reassign', {
      toPenName: orNull(f, 'toPenName'),
      reason: text(f, 'reason'),
    }),
  );
}
export async function unlockAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () =>
    api.adminAssignmentAct(text(f, 'assignmentId'), 'unlock', { reason: text(f, 'reason') }),
  );
}
export async function recusalDecisionAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () =>
    api.adminAssignmentAct(text(f, 'assignmentId'), 'recusal', {
      approve: text(f, 'approve') === '1',
      reason: text(f, 'reason'),
    }),
  );
}
export async function accuracyAction(f: FormData): Promise<void> {
  return once(roundsPath(f), () =>
    api.adminAssignmentAct(text(f, 'assignmentId'), 'accuracy', {
      verdict: text(f, 'verdict'),
      note: text(f, 'note'),
    }),
  );
}

// ---------------------------------------------------------------- K-10
const resultsPath = (f: FormData) => {
  const s = text(f, 'sezon');
  return `${href('K-10')}${s ? `?sezon=${encodeURIComponent(s)}` : ''}`;
};
export async function computeAction(f: FormData): Promise<void> {
  return once(resultsPath(f), () =>
    api.adminResultsAct(text(f, 'categoryId'), 'compute', { note: orNull(f, 'note') }),
  );
}
export async function approveAction(f: FormData): Promise<void> {
  return once(resultsPath(f), () =>
    api.adminResultsAct(text(f, 'categoryId'), 'approve', {
      as: text(f, 'as'),
      revision: num(f, 'revision') ?? undefined,
    }),
  );
}
export async function announceAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, resultsPath(f), () =>
    api.adminResultsAct(text(f, 'categoryId'), 'announce', {
      announceAt: instant(f, 'announceAt'),
    }),
  );
}
export async function resultAppealAction(f: FormData): Promise<void> {
  return once(resultsPath(f), () =>
    api.adminResultAppeal(text(f, 'appealId'), {
      result: text(f, 'result'),
      note: text(f, 'note'),
    }),
  );
}

// ---------------------------------------------------------------- K-11
const awardsPath = (f: FormData) => {
  const s = text(f, 'sezon');
  return `${href('K-11')}${s ? `?sezon=${encodeURIComponent(s)}` : ''}`;
};
export async function deliveryAction(f: FormData): Promise<void> {
  return once(awardsPath(f), () =>
    api.adminAwardAct(text(f, 'awardId'), 'delivery', {
      status: text(f, 'status'),
      note: orNull(f, 'note'),
    }),
  );
}
export async function guardianNameAction(f: FormData): Promise<void> {
  return once(awardsPath(f), () => api.adminAwardAct(text(f, 'awardId'), 'guardian-name'));
}
export async function revokeAction(f: FormData): Promise<void> {
  return once(awardsPath(f), () =>
    api.adminAwardAct(text(f, 'awardId'), 'revoke', {
      boardCaseId: text(f, 'boardCaseId'),
      reason: text(f, 'reason'),
    }),
  );
}
