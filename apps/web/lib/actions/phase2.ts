'use server';
import { href, localToInstant } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';

/**
 * Faz 2 (dilim 11) ekranlarının eylemleri: atölyeler, terfi başvurusu, antoloji izni, veli ve öğretmen
 * ekranları, Küçük Kalemler, ikinci inceleme, vardiya, başvuru kurulu, dil-bölge ve analiz.
 */

const TZ = 'Europe/Istanbul';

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
const int = (f: FormData, k: string) => {
  const v = text(f, k);
  return v === '' ? null : Number(v);
};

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

// ---------------------------------------------------------------- O-17
export async function workshopRegisterAction(f: FormData): Promise<void> {
  await once(href('O-17'), () => api.workshopRegister(text(f, 'id')));
}
export async function workshopUnregisterAction(f: FormData): Promise<void> {
  await once(href('O-17'), () => api.workshopUnregister(text(f, 'id')));
}

// ---------------------------------------------------------------- K-18
export async function workshopCreateAction(_: FormState, f: FormData): Promise<FormState> {
  const starts = text(f, 'startsAt');
  return run(f, href('K-18'), () =>
    api.adminWorkshopCreate({
      title: text(f, 'title'),
      description: orNull(f, 'description'),
      language: text(f, 'language') || 'tr',
      genre: orNull(f, 'genre'),
      minAge: int(f, 'minAge') ?? 14,
      maxAge: int(f, 'maxAge'),
      hostId: text(f, 'hostId'),
      startsAt: starts ? localToInstant(starts, TZ) : '',
      durationMinutes: int(f, 'durationMinutes') ?? 60,
      capacity: int(f, 'capacity'),
      joinUrl: text(f, 'joinUrl'),
    }),
  );
}
export async function workshopCancelAction(f: FormData): Promise<void> {
  await once(href('K-18'), () => api.adminWorkshopCancel(text(f, 'id'), text(f, 'reason')));
}
export async function workshopRecordingAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-18'), () => api.adminWorkshopRecording(text(f, 'id'), text(f, 'url')));
}
export async function workshopAttendanceAction(f: FormData): Promise<void> {
  await once(href('K-18'), () =>
    api.adminWorkshopAttendance(text(f, 'id'), {
      accountId: text(f, 'accountId'),
      attended: text(f, 'attended') === 'yes',
    }),
  );
}
export async function workshopCompleteAction(f: FormData): Promise<void> {
  await once(href('K-18'), () => api.adminWorkshopComplete(text(f, 'id')));
}

// ---------------------------------------------------------------- S-12
/** Yayın satırları "ad; yer; yıl" biçiminde, her satırda bir yayın. */
function publications(raw: string) {
  return raw
    .split('\n')
    .map((l) => l.trim())
    .filter(Boolean)
    .map((l) => {
      const [name = '', place = '', year = ''] = l.split(';').map((x) => x.trim());
      return { name, place, year: Number(year) };
    });
}
export async function applyAction(_: FormState, f: FormData): Promise<FormState> {
  const [craft = '', target = 'producer'] = text(f, 'craftTarget').split(':');
  const renewal = on(f, 'renewal');
  return run(
    f,
    href('S-12'),
    () =>
      api.apply({
        craft,
        target,
        renewal,
        resume: orNull(f, 'resume'),
        publications: publications(text(f, 'publications')),
        sample: orNull(f, 'sample'),
        truth: on(f, 'truth'),
      }),
    `${href('S-12')}?gonderildi=1`,
  );
}
export async function applicationWithdrawAction(f: FormData): Promise<void> {
  await once(href('S-12'), () => api.applicationWithdraw(text(f, 'id')));
}

// ---------------------------------------------------------------- S-14
export async function anthologyRespondAction(
  id: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const consent = text(f, 'consent') === 'yes';
  const path = href('S-14', { invitationId: id });
  return run(f, path, () =>
    api.anthologyRespond(id, {
      consent,
      displayName: consent ? orNull(f, 'displayName') : null,
      contact: consent ? orNull(f, 'contact') : null,
    }),
  );
}
export async function anthologyWithdrawAction(f: FormData): Promise<void> {
  const id = text(f, 'id');
  await once(href('S-14', { invitationId: id }), () => api.anthologyWithdraw(id));
}

// ---------------------------------------------------------------- V-02
export async function childSettingsAction(
  linkId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  return run(
    f,
    href('V-02', { childId: linkId }),
    () =>
      api.childSettings(linkId, {
        dailyMinutes: int(f, 'dailyMinutes'),
        quietFrom: orNull(f, 'quietFrom'),
        quietTo: orNull(f, 'quietTo'),
        commentsAllowed: on(f, 'commentsAllowed'),
      }),
    `${href('V-02', { childId: linkId })}?kaydedildi=1`,
  );
}
export async function childFreezeAction(f: FormData): Promise<void> {
  const linkId = text(f, 'linkId');
  await once(href('V-02', { childId: linkId }), () =>
    api.childFreeze(linkId, text(f, 'frozen') === 'yes'),
  );
}

// ---------------------------------------------------------------- V-04
export async function teacherApplyAction(_: FormState, f: FormData): Promise<FormState> {
  const inst = text(f, 'institutionId');
  const isNew = inst === 'new' || inst === '';
  return run(f, href('V-04'), () =>
    api.teacherApply({
      institutionId: isNew ? null : inst,
      newInstitution: isNew ? { name: text(f, 'newName'), city: text(f, 'newCity') } : null,
      position: text(f, 'position'),
      evidenceKind: text(f, 'evidenceKind') || 'email',
      evidence: text(f, 'evidence'),
    }),
  );
}

// ---------------------------------------------------------------- K-06 (öğretmen)
export async function teacherDecideAction(f: FormData): Promise<void> {
  await once(href('K-06'), () =>
    api.adminTeacherDecide(text(f, 'institutionId'), text(f, 'accountId'), {
      action: text(f, 'action'),
      reason: orNull(f, 'reason'),
    }),
  );
}

// ---------------------------------------------------------------- V-05
export async function littlePenSubmitAction(_: FormState, f: FormData): Promise<FormState> {
  const as = text(f, 'as') || 'teacher';
  return run(
    f,
    href('V-05'),
    () =>
      api.littlePenSubmit({
        as,
        childAge: int(f, 'childAge') ?? 0,
        childPenName: text(f, 'childPenName'),
        title: text(f, 'title'),
        genre: text(f, 'genre'),
        text: text(f, 'text'),
        guardianContact: as === 'teacher' ? orNull(f, 'guardianContact') : null,
        ownWork: on(f, 'ownWork'),
      }),
    `${href('V-05')}?gonderildi=1`,
  );
}
export async function littlePenResubmitAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('V-05'), () => api.littlePenResubmit(text(f, 'workId'), text(f, 'text')));
}
export async function littlePenWithdrawAction(f: FormData): Promise<void> {
  await once(href('V-05'), () => api.littlePenWithdraw(text(f, 'workId')));
}
/** Onayı veren veli, onay sayfasından eseri yayından kaldırır. */
export async function littlePenConsentWithdrawAction(f: FormData): Promise<void> {
  const path = `/kucuk-kalemler/onay/${encodeURIComponent(text(f, 'token'))}`;
  await once(path, () => api.littlePenWithdraw(text(f, 'workId')));
}
export async function littlePenConsentAction(f: FormData): Promise<void> {
  const token = text(f, 'token');
  const path = `/kucuk-kalemler/onay/${encodeURIComponent(token)}`;
  await once(path, () => api.littlePenConsentDecide(token, text(f, 'approve') === 'yes'));
}

// ---------------------------------------------------------------- K-11 (antoloji)
export async function anthologyCreateAction(
  seasonId: string,
  _: FormState,
  f: FormData,
): Promise<FormState> {
  const due = text(f, 'respondBy');
  return run(
    f,
    href('K-11'),
    () =>
      api.adminAnthologyCreate(seasonId, {
        title: text(f, 'title'),
        scope: orNull(f, 'scope'),
        respondBy: due ? localToInstant(due, TZ) : '',
        workIds: f.getAll('workIds').map(String),
      }),
    `${href('K-11')}?sezon=${encodeURIComponent(seasonId)}`,
  );
}
export async function anthologyPrintedAction(f: FormData): Promise<void> {
  const path = `${href('K-11')}?sezon=${encodeURIComponent(text(f, 'sezon'))}`;
  await once(path, () => api.adminAnthologyPrinted(text(f, 'id')));
}

// ---------------------------------------------------------------- Y-09
export async function secondReviewAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'id');
  const path = `${href('Y-09')}?id=${encodeURIComponent(id)}`;
  return run(
    f,
    href('Y-09'),
    () => api.secondReviewSave(id, { outcome: text(f, 'outcome'), note: orNull(f, 'note') }),
    path,
  );
}
export async function secondSampleAction(): Promise<void> {
  await once(href('Y-09'), () => api.secondReviewSample());
}

// ---------------------------------------------------------------- Y-11
const shiftsPath = (f: FormData) => {
  const w = text(f, 'hafta');
  return w ? `${href('Y-11')}?hafta=${w}` : href('Y-11');
};
export async function shiftAssignAction(_: FormState, f: FormData): Promise<FormState> {
  const [date = '', slot = ''] = text(f, 'dateSlot').split('|');
  return run(
    f,
    href('Y-11'),
    () =>
      api.shiftAssign({
        date,
        slot,
        accountId: text(f, 'accountId'),
        language: text(f, 'language') || 'tr',
      }),
    shiftsPath(f),
  );
}
export async function shiftCancelAction(f: FormData): Promise<void> {
  await once(shiftsPath(f), () => api.shiftCancel(text(f, 'id')));
}
export async function shiftHandoverAction(f: FormData): Promise<void> {
  await once(shiftsPath(f), () => api.shiftHandover(text(f, 'id'), text(f, 'reason')));
}
export async function shiftBackupAction(f: FormData): Promise<void> {
  await once(shiftsPath(f), () => api.shiftBackup(text(f, 'id')));
}

// ---------------------------------------------------------------- Y-13
export async function applicationVerdictAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('Y-13'), () =>
    api.applicationVerdict(text(f, 'id'), {
      verdict: text(f, 'verdict'),
      note: orNull(f, 'note'),
    }),
  );
}
export async function applicationRecuseAction(f: FormData): Promise<void> {
  await once(href('Y-13'), () => api.applicationRecuse(text(f, 'id')));
}

// ---------------------------------------------------------------- K-07
export async function languageSaveAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-07'), () =>
    api.adminLanguageSave({
      code: text(f, 'code'),
      name: text(f, 'name'),
      direction: text(f, 'direction') || 'ltr',
      searchConfig: orNull(f, 'searchConfig'),
      wordCountMode: text(f, 'wordCountMode') || 'space',
    }),
  );
}
export async function languageCheckAction(f: FormData): Promise<void> {
  await once(href('K-07'), () =>
    api.adminLanguageCheck(text(f, 'code'), { check: text(f, 'check'), note: null }),
  );
}
export async function languageOpenAction(f: FormData): Promise<void> {
  await once(href('K-07'), () => api.adminLanguageOpen(text(f, 'code'), text(f, 'target')));
}
export async function regionSaveAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-07'), () =>
    api.adminRegionSave({
      code: text(f, 'code').toUpperCase(),
      name: text(f, 'name'),
      timezone: text(f, 'timezone'),
      defaultLanguage: text(f, 'defaultLanguage') || 'tr',
      minAccountAge: int(f, 'minAccountAge') ?? 0,
      guardianUntilAge: int(f, 'guardianUntilAge') ?? 0,
      penNameRequiredUntilAge: int(f, 'penNameRequiredUntilAge') ?? 0,
      fullVoteMinAge: int(f, 'fullVoteMinAge') ?? 0,
      channels: f.getAll('channels').map(String),
      dataResidency: text(f, 'dataResidency'),
      legalReviewedAt: orNull(f, 'legalReviewedAt'),
    }),
  );
}
export async function regionOpenAction(f: FormData): Promise<void> {
  await once(href('K-07'), () => api.adminRegionOpen(text(f, 'code')));
}
