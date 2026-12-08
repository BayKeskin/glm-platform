// Dilim 11 (Faz 2) kural sınamaları. Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
// Sınama kendi hesaplarını ve kayıtlarını açar, sonunda siler.
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../core/config';
import { NotifyService } from './notify/notify.service';
import { AdminBase } from './program/admin-base';
import { AnalyticsService } from './program/analytics.service';
import { LanguagesService, languageEditorCount } from './program/languages.service';
import { WorkshopService } from './program/workshop.service';
import { ApplicationsBoardService } from './review/applications-board.service';
import { ReviewBase } from './review/review-base';
import { ShiftsService } from './review/shifts.service';
import { ApplicationsService } from './works/applications.service';
import { WorksBase } from './works/works-base';

const db = createDb(config.databaseUrl);
const admin = new AdminBase(db);
const notify = new NotifyService(db);
const workshops = new WorkshopService(admin, notify);
const languages = new LanguagesService(admin);
const analytics = new AnalyticsService(admin);
const applications = new ApplicationsService(new WorksBase(db));
const board = new ApplicationsBoardService(new ReviewBase(db), notify);
const shifts = new ShiftsService(new ReviewBase(db), notify);

const made: string[] = [];
const workshopIds: string[] = [];
let n = 0;
async function account(pen: string, birth = '1985-01-01') {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: birth,
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await db
    .insertInto('profiles')
    .values({
      account_id: a.id,
      pen_name: `${pen}-${n}-${Date.now() % 100000}`,
      content_languages: ['tr'],
    })
    .execute();
  made.push(a.id);
  return a.id;
}
const byPen = async (pen: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('account_id')
      .where('pen_name', '=', pen)
      .executeTakeFirstOrThrow()
  ).account_id;
const status = async (p: Promise<unknown>) => {
  try {
    await p;
    return 200;
  } catch (e) {
    if (e instanceof HttpException) return e.getStatus();
    throw e;
  }
};
const code = async (p: Promise<unknown>) => {
  try {
    await p;
    return null;
  } catch (e) {
    if (e instanceof HttpException) return (e.getResponse() as { code?: string }).code;
    throw e;
  }
};

after(async () => {
  if (workshopIds.length)
    await sql`DELETE FROM workshops WHERE id IN (${sql.join(workshopIds)})`.execute(db);
  if (made.length) {
    const mine = sql`(${sql.join(made)})`;
    await sql`DELETE FROM rank_applications WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM account_crafts WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM notifications WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM accounts WHERE id IN ${mine}`.execute(db);
  }
  await db.destroy();
});

// ------------------------------------------------------------------ D8, F9
test('atölye: yürütücü mentor ya da Usta olur; dolunca bekleme listesi, çıkan yerine sıradaki geçer', async () => {
  const serpil = await byPen('serpil');
  const mentor = await byPen('mentor1');
  const plain = await account('atolye-yurutucu');
  const body = {
    title: 'Sınama atölyesi',
    description: null,
    language: 'tr',
    genre: null,
    minAge: 18,
    maxAge: null,
    startsAt: '2030-05-01T17:00:00.000Z',
    durationMinutes: 60,
    capacity: 1,
    joinUrl: 'https://toplanti.ornek.qlm/sinama',
  };
  assert.equal(await status(workshops.create(serpil, { ...body, hostId: plain })), 400);
  assert.equal(await status(workshops.create(mentor, { ...body, hostId: mentor })), 403);
  await workshops.create(serpil, { ...body, hostId: mentor });
  const w = await db
    .selectFrom('workshops')
    .select('id')
    .where('title', '=', 'Sınama atölyesi')
    .orderBy('created_at', 'desc')
    .executeTakeFirstOrThrow();
  workshopIds.push(w.id);

  const a = await account('atolye-a');
  const b = await account('atolye-b');
  const child = await account('atolye-cocuk', '2012-06-01');
  assert.equal((await workshops.register(a, w.id)).status, 'registered');
  assert.equal((await workshops.register(b, w.id)).status, 'waitlisted');
  // Yaş aralığı dışındaki hesap kaydolamaz
  assert.ok((await status(workshops.register(child, w.id))) >= 400);
  // Katılım bağlantısı yalnızca kayıtlıya görünür
  const forB = (await workshops.list(b)).upcoming.find((x) => x.id === w.id);
  assert.equal(forB?.joinUrl, null);
  await workshops.unregister(a, w.id);
  const reg = await db
    .selectFrom('workshop_registrations')
    .select('status')
    .where('workshop_id', '=', w.id)
    .where('account_id', '=', b)
    .executeTakeFirstOrThrow();
  assert.equal(reg.status, 'registered');
});

test('atölye: çocukların katılabildiği atölye kayıt yüklenmeden tamamlanmaz (F9)', async () => {
  const serpil = await byPen('serpil');
  const mentor = await byPen('mentor1');
  await workshops.create(serpil, {
    title: 'Çocuk atölyesi sınaması',
    description: null,
    language: 'tr',
    genre: null,
    minAge: 12,
    maxAge: 17,
    hostId: mentor,
    startsAt: '2030-05-02T17:00:00.000Z',
    durationMinutes: 45,
    capacity: null,
    joinUrl: 'https://toplanti.ornek.qlm/cocuk',
  });
  const w = await db
    .selectFrom('workshops')
    .select('id')
    .where('title', '=', 'Çocuk atölyesi sınaması')
    .executeTakeFirstOrThrow();
  workshopIds.push(w.id);
  // Atölye yapılmış sayılır (tarih geçmiş)
  await sql`UPDATE workshops SET starts_at = now() - interval '2 hours' WHERE id = ${w.id}`.execute(
    db,
  );
  await assert.rejects(
    sql`UPDATE workshops SET status = 'completed' WHERE id = ${w.id}`.execute(db),
    /workshops_child_recording/,
  );
  assert.equal(await code(workshops.complete(serpil, w.id)), 'recording_required');
  // Kayıt yüklenince tamamlanır
  await workshops.recording(serpil, w.id, 'https://kayit.ornek.qlm/x');
  await workshops.complete(serpil, w.id);
});

// ------------------------------------------------------------------ F4
test('dil ve bölge: iki editör olmadan içerik açılmaz, hukuk incelemesiz bölge açılmaz', async () => {
  const serpil = await byPen('serpil');
  assert.ok((await languageEditorCount(db, 'tr')) >= 2);
  assert.equal(await languageEditorCount(db, 'ar'), 0);
  assert.equal(await code(languages.open(serpil, 'ar', { target: 'content' })), 'ui_first');
  await languages.saveRegion(serpil, {
    code: 'ZZ',
    name: 'Sınama Bölgesi',
    timezone: 'Europe/Berlin',
    defaultLanguage: 'tr',
    minAccountAge: 13,
    guardianUntilAge: 16,
    penNameRequiredUntilAge: 16,
    fullVoteMinAge: 16,
    channels: ['email'],
    dataResidency: 'eu',
    legalReviewedAt: null,
  });
  try {
    assert.equal(await code(languages.openRegion(serpil, 'ZZ')), 'legal_review_missing');
    const page = await languages.page(serpil);
    const ar = page.languages.find((l) => l.code === 'ar');
    assert.equal(ar?.contentChecks.find((c) => c.key === 'editors')?.met, false);
    // Koordinatör olmayan görevli giremez
    assert.equal(await status(languages.page(await byPen('ahmet'))), 403);
  } finally {
    await sql`DELETE FROM regions WHERE code = 'ZZ'`.execute(db);
  }
});

// ------------------------------------------------------------------ F10
test('analiz: küçük gruplar gizlenir, kişi bazında veri dönmez', async () => {
  const serpil = await byPen('serpil');
  const p = await analytics.page(serpil, { from: '2020-01-01', to: '2030-01-01', by: 'level' });
  assert.equal(p.minGroup, 5);
  for (const b of p.breakdown)
    for (const v of [b.writers, b.works, b.parts]) assert.ok(v === null || v >= p.minGroup);
  assert.equal(await status(analytics.page(await byPen('ahmet'), {})), 403);
});

// ------------------------------------------------------------------ B10, B11, Y-13
test('başvuru: 18 altı başvuramaz; açıkken ikincisi olmaz; kurul yeter sayıda kabul edince basamak verilir', async () => {
  const minor = await account('basvuru-cocuk', '2011-01-01');
  const adult = await account('basvuru-yetiskin');
  const body = {
    craft: 'writer',
    target: 'producer' as const,
    renewal: false,
    resume: Array.from({ length: 25 }, (_, i) => `kelime${i}`).join(' '),
    publications: [{ name: 'Öykü', place: 'Dergi', year: 2024 }],
    sample: Array.from({ length: 110 }, (_, i) => `söz${i}`).join(' '),
    truth: true as const,
  };
  assert.equal(await code(applications.apply(minor, body)), 'minor');
  const { applicationId } = await applications.apply(adult, body);
  assert.equal(await code(applications.apply(adult, body)), 'open_application');

  const k2 = await byPen('kurul2');
  const k3 = await byPen('kurul3');
  // Kendi görüşünü yazmadan diğer görüşler görünmez
  await board.verdict(k2, applicationId, { verdict: 'approve', note: null });
  const seen = (await board.list(k3)).items.find((i) => i.id === applicationId);
  assert.equal(seen?.mineDone, false);
  assert.ok(seen?.opinions.every((o) => o.verdict === null));
  assert.equal(
    await code(board.verdict(k2, applicationId, { verdict: 'approve', note: null })),
    'already_voted',
  );
  await board.verdict(k3, applicationId, { verdict: 'approve', note: null });
  const app = await db
    .selectFrom('rank_applications')
    .select('status')
    .where('id', '=', applicationId)
    .executeTakeFirstOrThrow();
  assert.equal(app.status, 'approved');
  const craft = await db
    .selectFrom('account_crafts')
    .select(['rank', 'valid_until'])
    .where('account_id', '=', adult)
    .where('craft_code', '=', 'writer')
    .executeTakeFirstOrThrow();
  assert.equal(craft.rank, 'producer');
  assert.ok(craft.valid_until);
  const logged = await db
    .selectFrom('audit_log')
    .select('action')
    .where('subject_id', '=', applicationId)
    .executeTakeFirst();
  assert.equal(logged?.action, 'rank_application.approved');
  // Başvuru kurulunda olmayan editör listeyi göremez
  assert.equal(await status(board.list(await byPen('ahmet'))), 403);
});

// ------------------------------------------------------------------ F3
test('vardiya: koordinatör atar, editör atayamaz; aynı vardiyaya aynı editör iki kez yazılmaz', async () => {
  const serpil = await byPen('serpil');
  const elif = await byPen('elif');
  const b = { date: '2030-06-03', slot: 'evening' as const, accountId: elif, language: 'tr' };
  assert.equal(await status(shifts.assign(elif, b)), 403);
  await shifts.assign(serpil, b);
  try {
    assert.ok((await status(shifts.assign(serpil, b))) >= 400);
    const page = await shifts.page(serpil, '2030-06-03');
    const day = page.days.find((d) => d.date === '2030-06-03');
    assert.equal(day?.slots.find((s) => s.slot === 'evening')?.shifts.length, 1);
  } finally {
    await sql`DELETE FROM editor_shifts WHERE shift_date = '2030-06-03'`.execute(db);
  }
});
