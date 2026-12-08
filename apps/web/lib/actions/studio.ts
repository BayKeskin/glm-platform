'use server';
import { href, localToInstant, type SaveDraftResponse } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';

/** Oturum yoksa (401) eylem Giriş'e götürür. */
function guest(e: unknown): never | undefined {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
  return undefined;
}
const on = (f: FormData, k: string) => f.get(k) === 'on';
const int = (v: string) => (/^\d+$/.test(v) ? Number(v) : null);
const work = (workId: string) => href('S-03', { workId });

// ---------------------------------------------------------------- S-02
export async function createWorkAction(_: FormState, f: FormData): Promise<FormState> {
  const values: Record<string, string> = {};
  for (const [k, v] of f.entries()) if (typeof v === 'string') values[k] = v;
  const body = {
    section: text(f, 'section'),
    genre: text(f, 'genre'),
    level: text(f, 'level'),
    language: text(f, 'language'),
    title: text(f, 'title'),
    synopsis: text(f, 'synopsis'),
    estimatedParts: int(text(f, 'estimatedParts')),
    pace: text(f, 'pace') === 'alternate' ? 'alternate' : 'daily',
    aiSpellcheck: on(f, 'aiSpellcheck'),
    aiIdeation: on(f, 'aiIdeation'),
    aiOther: on(f, 'aiOther'),
    aiGenerated: on(f, 'aiGenerated'),
    aiDetail: text(f, 'aiDetail') || undefined,
    priorAward: text(f, 'priorAward') === 'yes',
    originalConfirmed: on(f, 'originalConfirmed') ? true : undefined,
    licenseConsent: on(f, 'licenseConsent') ? true : undefined,
    rulesConsent: on(f, 'rulesConsent') ? true : undefined,
    questionReuse: on(f, 'questionReuse'),
    noncompeting: on(f, 'noncompeting'),
  };
  let workId: string;
  try {
    workId = (await api.createWork(body)).workId;
  } catch (e) {
    guest(e);
    return failure(e, values);
  }
  revalidatePath(href('S-01'));
  redirect(href('S-04', { workId, partNo: 1 }));
}

// ---------------------------------------------------------------- S-03
export async function patchWorkAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  const estimated = text(f, 'estimatedParts');
  const body: Record<string, unknown> = {
    synopsis: text(f, 'synopsis'),
    aiSpellcheck: on(f, 'aiSpellcheck'),
    aiIdeation: on(f, 'aiIdeation'),
    aiOther: on(f, 'aiOther'),
    aiDetail: text(f, 'aiDetail') || null,
  };
  if (f.has('estimatedParts')) body.estimatedParts = estimated ? int(estimated) : null;
  try {
    await api.patchWork(workId, body);
  } catch (e) {
    guest(e);
    return failure(
      e,
      Object.fromEntries([...f.entries()].filter(([, v]) => typeof v === 'string')) as Record<
        string,
        string
      >,
    );
  }
  revalidatePath(work(workId));
  return { notice: 'saved' };
}

// ---------------------------------------------------------------- S-04
export type SaveResult =
  | ({ ok: true } & SaveDraftResponse)
  | { ok: false; reason: 'conflict' | 'not_editable' | 'invalid' | 'offline'; message?: string };

/** İstemciden otomatik kayıt için çağrılır. Hata form durumuna değil sonuca çevrilir: yazı kaybolmamalı. */
export async function saveDraftAction(
  workId: string,
  partNo: number,
  draft: { title: string | null; text: string; baseVersion: number },
): Promise<SaveResult> {
  try {
    return { ok: true, ...(await api.saveDraft(workId, partNo, draft)) };
  } catch (e) {
    if (e instanceof ApiFailure) {
      if (e.status === 401) redirect(href('H-10'));
      const code = e.body?.error.code;
      if (code === 'draft_conflict') return { ok: false, reason: 'conflict' };
      if (code === 'not_editable' || code === 'work_closed')
        return { ok: false, reason: 'not_editable', message: e.body?.error.message };
      if (e.status < 500) return { ok: false, reason: 'invalid', message: e.body?.error.message };
    }
    return { ok: false, reason: 'offline' };
  }
}

/** Çakışmada sunucudaki taslağı karşılaştırma için getirir. */
export async function loadDraftAction(workId: string, partNo: number) {
  try {
    const s = await api.editor(workId, partNo);
    return { title: s.title, text: s.text, version: s.version, savedAt: s.savedAt };
  } catch {
    return null;
  }
}

export async function scriptureAction(q: string, language: string) {
  try {
    return (await api.scripture(q, language)).items;
  } catch {
    return [];
  }
}

export async function deleteDraftAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  try {
    await api.deleteDraft(workId, Number(text(f, 'partNo')));
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(work(workId));
  redirect(work(workId));
}

// ---------------------------------------------------------------- S-05
export async function submitAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  const partNo = Number(text(f, 'partNo'));
  const schedule = text(f, 'mode') === 'schedule';
  let scheduledFor: string | undefined;
  if (schedule) {
    scheduledFor = localToInstant(text(f, 'scheduledFor'), text(f, 'timezone')) ?? undefined;
    if (!scheduledFor) {
      const t = await getTranslations('studio.errors');
      return {
        message: t('pickTime'),
        fields: { scheduledFor: t('pickTimeField') },
        values: { mode: 'schedule' },
      };
    }
  }
  const body = {
    scheduledFor,
    isFinal: on(f, 'isFinal'),
    confirmFinal: on(f, 'confirmFinal'),
    authorConfirmed: on(f, 'authorConfirmed') ? true : undefined,
  };
  let r: Awaited<ReturnType<typeof api.submit>>;
  try {
    r = await api.submit(workId, partNo, body);
  } catch (e) {
    guest(e);
    return failure(e, { mode: text(f, 'mode'), scheduledFor: text(f, 'scheduledFor') });
  }
  revalidatePath(href('S-01'));
  revalidatePath(work(workId));
  redirect(`${work(workId)}?durum=${r.status === 'scheduled' ? 'zamanlandi' : 'gonderildi'}`);
}

// ---------------------------------------------------------------- S-08
export async function rescheduleAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  const scheduledFor = localToInstant(text(f, 'scheduledFor'), text(f, 'timezone'));
  if (!scheduledFor) {
    const t = await getTranslations('studio.errors');
    return { message: t('pickTime'), fields: { scheduledFor: t('pickTimeField') } };
  }
  try {
    await api.reschedule(workId, Number(text(f, 'partNo')), { scheduledFor });
  } catch (e) {
    guest(e);
    return failure(e, { scheduledFor: text(f, 'scheduledFor') });
  }
  revalidatePath(href('S-08', { workId }));
  return { notice: 'saved' };
}

export async function cancelScheduleAction(_: FormState, f: FormData): Promise<FormState> {
  const workId = text(f, 'workId');
  try {
    await api.cancelSchedule(workId, Number(text(f, 'partNo')));
  } catch (e) {
    guest(e);
    return failure(e);
  }
  revalidatePath(href('S-08', { workId }));
  redirect(href('S-08', { workId }));
}
