'use server';
import { href } from '@qlm/contracts';
import { revalidatePath } from 'next/cache';
import { redirect } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { ApiFailure, api } from '@/lib/api';
import { type FormState, failure, text } from '@/lib/form';

/** Oturum yoksa (401) eylem Giriş'e götürür; diğer API hataları form durumuna çevrilir. */
function guest(e: unknown): never | undefined {
  if (e instanceof ApiFailure && e.status === 401) redirect(href('H-10'));
  return undefined;
}
const partPath = (workId: string, partNo: string) =>
  href('O-06', { workId, partNo: Number(partNo) || 1 });
const score = (f: FormData, k: string) => {
  const n = Number(f.get(k));
  return Number.isInteger(n) && n >= 1 && n <= 5 ? n : undefined;
};

// ---------------------------------------------------------------- O-06 okuma sinyali
/** İstemciden her ~15 saniyede çağrılır. Hata sessizce yutulur: okuma kesilmemeli. */
export async function progressAction(
  partId: string,
  scrollPct: number,
  activeSeconds: number,
): Promise<{ verified: boolean; counted: boolean } | null> {
  try {
    return await api.progress(partId, {
      scrollPct: Math.max(0, Math.min(100, Math.round(scrollPct))),
      activeSeconds: Math.max(0, Math.min(120, Math.round(activeSeconds))),
    });
  } catch {
    return null;
  }
}

// ---------------------------------------------------------------- O-07 oy
export async function voteAction(_: FormState, f: FormData): Promise<FormState> {
  const partId = text(f, 'partId');
  const body =
    f.get('like') === 'on'
      ? { like: true }
      : {
          theme: score(f, 'theme'),
          thought: score(f, 'thought'),
          recommend: score(f, 'recommend'),
        };
  try {
    await api.vote(partId, body);
  } catch (e) {
    guest(e);
    return failure(e);
  }
  revalidatePath(partPath(text(f, 'workId'), text(f, 'partNo')));
  return { notice: 'voted' };
}

export async function voteWithdrawAction(f: FormData): Promise<void> {
  try {
    await api.voteWithdraw(text(f, 'partId'));
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(partPath(text(f, 'workId'), text(f, 'partNo')));
  revalidatePath(href('O-11'));
}

// ---------------------------------------------------------------- O-08 yorum
export async function commentAction(_: FormState, f: FormData): Promise<FormState> {
  const values = { liked: text(f, 'liked'), improvable: text(f, 'improvable') };
  try {
    await api.comment(text(f, 'partId'), values);
  } catch (e) {
    guest(e);
    return failure(e, values);
  }
  revalidatePath(partPath(text(f, 'workId'), text(f, 'partNo')));
  return { notice: 'commented' };
}

export async function commentDeleteAction(f: FormData): Promise<void> {
  try {
    await api.commentDelete(text(f, 'partId'));
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(partPath(text(f, 'workId'), text(f, 'partNo')));
}

export async function blockAction(f: FormData): Promise<void> {
  const penName = text(f, 'penName');
  try {
    await api.block(penName, f.get('on') === '1');
  } catch (e) {
    guest(e);
    throw e;
  }
  const back = text(f, 'back');
  // Yalnızca site içi yollara dönülür.
  if (back.startsWith('/') && !back.startsWith('//')) revalidatePath(back);
}

// ---------------------------------------------------------------- O-05 / O-11 takip ve liste
export async function followAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  try {
    await api.follow(workId, f.get('on') === '1');
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('O-05', { workId }));
  revalidatePath(href('O-11'));
}

export async function readingListAction(f: FormData): Promise<void> {
  const workId = text(f, 'workId');
  try {
    await api.readingList(workId, f.get('on') === '1');
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('O-05', { workId }));
  revalidatePath(href('O-11'));
}

// ---------------------------------------------------------------- O-09 şikâyet
export async function reportAction(_: FormState, f: FormData): Promise<FormState> {
  const values = {
    reason: text(f, 'reason'),
    source: text(f, 'source'),
    detail: text(f, 'detail'),
  };
  // İntihalde asıl kaynak zorunludur; API tek bir açıklama alanı taşır, kaynak onun başına yazılır.
  const plagiarism = values.reason === 'plagiarism';
  if (plagiarism && !values.source) {
    const t = await getTranslations('report');
    return { fields: { source: t('sourceRequired') }, values };
  }
  const detail = plagiarism
    ? `${(await getTranslations('report'))('sourcePrefix')} ${values.source}${values.detail ? `\n${values.detail}` : ''}`
    : values.detail;
  try {
    await api.report({
      subjectType: text(f, 'subjectType'),
      subjectId: text(f, 'subjectId'),
      reason: values.reason,
      detail: detail || undefined,
    });
  } catch (e) {
    guest(e);
    return failure(e, values);
  }
  return { notice: 'reported' };
}

// ---------------------------------------------------------------- O-13 bildirimler
export async function readAllAction(): Promise<void> {
  try {
    await api.notificationsReadAll();
  } catch (e) {
    guest(e);
    throw e;
  }
  revalidatePath(href('O-13'));
}
