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
const on = (f: FormData, k: string) => f.get(k) === 'on';
const num = (f: FormData, k: string) => Number(text(f, k).replace(',', '.'));
const orNull = (f: FormData, k: string) => text(f, k) || null;
const withSeason = (path: string, id: string) => `${path}?sezon=${encodeURIComponent(id)}`;

/** Form eylemi: işlemi çalıştırır, hata varsa alan altı uyarıyla döner, başarıda sayfayı yeniler. */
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

/** Tek düğmeli eylem (form durumu yok): hata olursa sayfa hatayı gösterir. */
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

// ---------------------------------------------------------------- K-02
const DATE_KEYS = [
  'writingStartsAt',
  'writingEndsAt',
  'completionEndsAt',
  'readingEndsAt',
  'judgingEndsAt',
  'resultsAt',
] as const;

/** Tarih alanı: yerel giriş çevrilir; alan çizilmediyse (kilitli sezon) özgün değer korunur. */
function dates(f: FormData, tz: string) {
  const out: Record<string, string | null> = { announceAt: null };
  for (const k of DATE_KEYS) {
    const local = text(f, k);
    out[k] = local ? localToInstant(local, tz) : orNull(f, `orig_${k}`);
  }
  return out;
}

export async function programSaveAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-02'), () =>
    api.adminProgramSave({
      name: { tr: text(f, 'name_tr') },
      organizer: text(f, 'organizer'),
      regionCode: orNull(f, 'regionCode'),
      defaultLanguage: text(f, 'defaultLanguage'),
      timezone: text(f, 'timezone'),
    }),
  );
}

export async function seasonSaveAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  const body = {
    year: num(f, 'year'),
    name: { tr: text(f, 'name_tr') },
    appealDays: num(f, 'appealDays'),
    dates: dates(f, text(f, 'tz')),
  };
  return run(f, withSeason(href('K-02'), id), () => api.adminSeasonSave(id, body));
}

export async function seasonCreateAction(_: FormState, f: FormData): Promise<FormState> {
  let id: string;
  try {
    id = (
      await api.adminSeasonCreate({
        year: num(f, 'year'),
        name: { tr: text(f, 'name_tr') },
        appealDays: 7,
        dates: dates(f, text(f, 'tz')),
      })
    ).id;
  } catch (e) {
    guest(e);
    return failure(e, values(f));
  }
  revalidatePath(href('K-02'));
  redirect(withSeason(href('K-02'), id));
}

export async function announceAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-02'), id), () => api.adminSeasonAnnounce(id));
}
export async function advanceAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-02'), id), () => api.adminSeasonAdvance(id, text(f, 'from')));
}
export async function cancelSeasonAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(
    withSeason(href('K-02'), id),
    () => api.adminSeasonCancel(id, text(f, 'reason')),
    href('K-02'),
  );
}
export async function approveExtensionAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-02'), id), () => api.adminExtensionApprove(text(f, 'extensionId')));
}
export async function extendAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  const at = localToInstant(text(f, 'newValue'), text(f, 'tz'));
  return run(f, withSeason(href('K-02'), id), () =>
    api.adminSeasonExtend(id, {
      field: text(f, 'field'),
      newValue: at ?? '',
      reason: text(f, 'reason'),
    }),
  );
}

// ---------------------------------------------------------------- K-03
export async function themeSaveAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  return run(f, withSeason(href('K-03'), id), () =>
    api.adminThemeSave(id, text(f, 'language'), { title: text(f, 'title'), body: text(f, 'body') }),
  );
}
export async function themeReviewAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-03'), id), () => api.adminThemeReview(id, text(f, 'language')));
}
export async function themeApproveAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-03'), id), () => api.adminThemeApprove(id, text(f, 'language')));
}
const resourceBody = (f: FormData) => ({
  language: text(f, 'language'),
  kind: text(f, 'kind'),
  title: text(f, 'title'),
  body: text(f, 'body'),
  genreCode: orNull(f, 'genreCode'),
  levelCode: orNull(f, 'levelCode'),
  sortOrder: num(f, 'sortOrder') || 0,
});
export async function resourceSaveAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  const rid = text(f, 'resourceId');
  return run(f, withSeason(href('K-03'), id), () =>
    rid
      ? api.adminResourceSave(rid, resourceBody(f))
      : api.adminResourceCreate(id, resourceBody(f)),
  );
}
export async function resourceDeleteAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-03'), id), () => api.adminResourceDelete(text(f, 'resourceId')));
}

// ---------------------------------------------------------------- K-04
export async function categorySaveAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  const max = text(f, 'maxVotesPerReader');
  return run(f, withSeason(href('K-04'), id), () =>
    api.adminCategorySave(text(f, 'categoryId'), {
      isOpen: on(f, 'isOpen'),
      judgeWeight: num(f, 'judgeWeight'),
      readerWeight: num(f, 'readerWeight'),
      minVotes: num(f, 'minVotes'),
      maxVotesPerReader: max ? Number(max) : null,
      publicRanking: on(f, 'publicRanking'),
    }),
  );
}
export async function categoryCreateAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  return run(f, withSeason(href('K-04'), id), () =>
    api.adminCategoryCreate(id, {
      genreCode: text(f, 'genreCode'),
      levelCode: text(f, 'levelCode'),
      section: text(f, 'section'),
      languageCode: text(f, 'languageCode'),
    }),
  );
}

// ---------------------------------------------------------------- K-05
export async function rulesSaveAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'seasonId');
  const n = (k: string) => num(f, k);
  return run(f, withSeason(href('K-05'), id), () =>
    api.adminRulesSave(id, {
      rules: {
        weeklyBreak: n('weeklyBreak'),
        maxMissedDays: n('maxMissedDays'),
        minPartWords: n('minPartWords'),
        childWeeklyParts: n('childWeeklyParts'),
        childUntilAge: n('childUntilAge'),
        typoFixHours: n('typoFixHours'),
        reviewTargetHours: n('reviewTargetHours'),
        reviewDueHours: n('reviewDueHours'),
        participationSerial: n('participationSerial'),
        participationSingle: n('participationSingle'),
        consistencyBonusPct: n('consistencyBonusPct'),
        judgeDivergence: n('judgeDivergence'),
      },
      formula: {
        wVerifiedReads: n('wVerifiedReads'),
        wVotes: n('wVotes'),
        wContinuation: n('wContinuation'),
        wConsistency: n('wConsistency'),
        lookbackDays: n('lookbackDays'),
        likeWeight: n('likeWeight'),
      },
    }),
  );
}
export async function rulesLockAction(f: FormData): Promise<void> {
  const id = text(f, 'seasonId');
  await once(withSeason(href('K-05'), id), () => api.adminRulesLock(id));
}

// ---------------------------------------------------------------- K-06
export async function roleGrantAction(_: FormState, f: FormData): Promise<FormState> {
  const specs = text(f, 'specialties')
    .split(',')
    .map((x) => x.trim())
    .filter(Boolean);
  const until = text(f, 'validUntil');
  return run(f, href('K-06'), () =>
    api.adminRoleGrant({
      penName: text(f, 'penName'),
      role: text(f, 'role'),
      languageCode: orNull(f, 'languageCode'),
      craftCode: orNull(f, 'craftCode'),
      specialties: specs,
      seasonScoped: on(f, 'seasonScoped'),
      validUntil: until ? localToInstant(until, 'Europe/Istanbul') : null,
      moveWorksOutOfContest: on(f, 'moveWorksOutOfContest'),
    }),
  );
}
export async function roleRevokeAction(f: FormData): Promise<void> {
  await once(href('K-06'), () => api.adminRoleRevoke(text(f, 'roleId'), text(f, 'reason')));
}
export async function verifyAction(f: FormData): Promise<void> {
  await once(href('K-06'), () => api.adminVerify({ kind: text(f, 'kind'), id: text(f, 'id') }));
}
export async function noncompetingAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-06'), () =>
    api.adminNoncompeting({ penName: text(f, 'penName'), reason: text(f, 'reason') }),
  );
}

// ---------------------------------------------------------------- K-08
const listPath = (f: FormData) => {
  const d = text(f, 'date');
  return d ? `${href('K-08')}?tarih=${encodeURIComponent(d)}` : href('K-08');
};
export async function flagResultAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, listPath(f), () =>
    api.adminFlagResult(text(f, 'flagId'), {
      result: text(f, 'result'),
      authorInvolved: on(f, 'authorInvolved'),
      note: text(f, 'note'),
    }),
  );
}
export async function flagInvalidateAction(f: FormData): Promise<void> {
  await once(listPath(f), () => api.adminFlagInvalidate(text(f, 'flagId')));
}
export async function flagBoardAction(f: FormData): Promise<void> {
  await once(listPath(f), () => api.adminFlagBoard(text(f, 'flagId')));
}
export async function recomputeAction(f: FormData): Promise<void> {
  await once(listPath(f), () => api.adminListRecompute(text(f, 'listId')));
}
export async function recomputePublishAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, listPath(f), () =>
    api.adminRecomputePublish(text(f, 'recomputeId'), text(f, 'reason')),
  );
}
export async function excludeDayAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, listPath(f), () =>
    api.adminExcludeDay({ date: text(f, 'excludeDate'), reason: text(f, 'reason') }),
  );
}
export async function rerunAction(f: FormData): Promise<void> {
  await once(listPath(f), () => api.adminListRerun(text(f, 'statDate')));
}

// ---------------------------------------------------------------- K-17
export async function legalDraftSaveAction(_: FormState, f: FormData): Promise<FormState> {
  const at = localToInstant(text(f, 'effectiveFrom'), 'Europe/Istanbul');
  return run(f, href('K-17'), () =>
    api.adminLegalDraftSave({
      id: orNull(f, 'draftId'),
      kind: text(f, 'kind'),
      version: text(f, 'version'),
      languageCode: text(f, 'languageCode'),
      regionCode: orNull(f, 'regionCode'),
      title: text(f, 'title'),
      body: text(f, 'body'),
      effectiveFrom: at ?? '',
      changeSummary: text(f, 'changeSummary'),
    }),
  );
}
export async function legalDraftDeleteAction(f: FormData): Promise<void> {
  await once(href('K-17'), () => api.adminLegalDraftDelete(text(f, 'draftId')));
}
export async function legalPublishAction(f: FormData): Promise<void> {
  await once(href('K-17'), () => api.adminLegalPublish(text(f, 'draftId'), on(f, 'confirm')));
}

// ---------------------------------------------------------------- K-19
const scriptureBody = (f: FormData) => ({
  kind: text(f, 'kind'),
  refLabel: text(f, 'refLabel'),
  languageCode: text(f, 'languageCode'),
  content: text(f, 'content'),
  translationSource: text(f, 'translationSource'),
  authenticity: orNull(f, 'authenticity'),
  unusableReason: on(f, 'unusable') ? text(f, 'unusableReason') || 'Kullanılmaz' : null,
});
export async function scriptureSaveAction(_: FormState, f: FormData): Promise<FormState> {
  const id = text(f, 'sourceId');
  return run(f, href('K-19'), () =>
    id ? api.adminScriptureEdit(id, scriptureBody(f)) : api.adminScriptureAdd(scriptureBody(f)),
  );
}
export async function scriptureVerifyAction(f: FormData): Promise<void> {
  await once(href('K-19'), () => api.adminScriptureVerify(text(f, 'sourceId')));
}
export async function suggestionAction(_: FormState, f: FormData): Promise<FormState> {
  return run(f, href('K-19'), () =>
    api.adminSuggestionDecide(text(f, 'suggestionId'), {
      decision: text(f, 'decision'),
      translationSource: orNull(f, 'translationSource'),
    }),
  );
}
