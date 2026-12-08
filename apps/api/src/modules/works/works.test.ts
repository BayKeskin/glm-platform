// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed). Sınama kendi hesaplarını açar ve siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import {
  CreateWorkBody,
  EditorState,
  StudioHome,
  StudioWork,
  SubmitCheck,
  WizardOptions,
  WorkCalendar,
} from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { CalendarService } from './calendar.service';
import { DraftService } from './draft.service';
import { StudioService } from './studio.service';
import { SubmitService } from './submit.service';
import { WorksBase } from './works-base';

const db = createDb(config.databaseUrl);
const base = new WorksBase(db);
const studio = new StudioService(base, db);
const drafts = new DraftService(base, db);
const submits = new SubmitService(base, db);
const calendars = new CalendarService(base, db);

const at = (s: string) => () => new Date(s);
const WED = '2027-03-10T10:00:00+03:00';
base.now = at(WED);

let adult: string;
let child: string;
const made: string[] = [];

async function account(pen: string, birth: string) {
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}@ornek.qlm`,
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
    .values({ account_id: a.id, pen_name: pen, content_languages: ['tr'] })
    .execute();
  made.push(a.id);
  return a.id;
}

const body = (o: Partial<CreateWorkBody> = {}) =>
  CreateWorkBody.parse({
    section: 'everyone',
    genre: 'story',
    level: 'high',
    language: 'tr',
    title: 'Deneme Eseri',
    synopsis: 'Kısa bir tanıtım.',
    estimatedParts: 10,
    originalConfirmed: true,
    licenseConsent: true,
    rulesConsent: true,
    ...o,
  });

const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException)
      return e.getStatus() === 404 ? 'not_found' : (e.getResponse() as { code: string }).code;
    throw e;
  }
  return 'ok';
};

const clean = async () => {
  if (!made.length) return;
  await db.deleteFrom('works').where('author_account_id', 'in', made).execute();
  await db.deleteFrom('notifications').where('account_id', 'in', made).execute();
  await db.deleteFrom('consents').where('account_id', 'in', made).execute();
  await db.deleteFrom('accounts').where('id', 'in', made).execute();
};

before(async () => {
  await db
    .deleteFrom('accounts')
    .where('email', 'like', 's4-%@ornek.qlm')
    .execute()
    .catch(() => undefined);
  adult = await account('s4-yetiskin', '1990-04-01');
  child = await account('s4-cocuk', '2015-06-01');
});
after(async () => {
  await clean();
  await db.destroy();
});

test('ilk girişte Aday olunur, ikinci girişte karşılama yoktur', async () => {
  const a = StudioHome.parse(await studio.home(adult));
  assert.equal(a.firstVisit, true);
  assert.equal(a.ranks[0]?.title, 'Yazar Adayı');
  assert.equal(a.season?.phase, 'writing');
  assert.equal(StudioHome.parse(await studio.home(adult)).firstVisit, false);
});

test('sihirbaz: yaşa göre düzey, kabulsüz Yazarlar Bölümü, çocukta haftalık sınır', async () => {
  const o = WizardOptions.parse(await studio.options(child));
  assert.equal(o.levels.find((l) => l.code === 'adult')?.allowed, false);
  assert.equal(o.levels.find((l) => l.code === 'middle')?.allowed, true);
  assert.equal(o.weeklyLimit, 2);
  assert.equal(o.paceChoice, false);
  const au = WizardOptions.parse(await studio.options(adult));
  assert.equal(au.sections.find((s) => s.code === 'authors')?.reason, 'no_acceptance');
  assert.equal(au.weeklyLimit, null);
});

test('eser başlatma kuralları', async () => {
  assert.equal(await code(studio.create(adult, body({ aiGenerated: true }))), 'ai_generated');
  assert.equal(await code(studio.create(adult, body({ section: 'authors' }))), 'no_acceptance');
  assert.equal(await code(studio.create(child, body({ level: 'adult' }))), 'validation');
  assert.equal(await code(studio.create(adult, body({ level: 'primary' }))), 'category_closed');
  assert.equal(await code(studio.create(adult, body({ estimatedParts: null }))), 'validation');

  const { workId } = await studio.create(adult, body({ aiSpellcheck: true }));
  const w = StudioWork.parse(await studio.work(adult, workId));
  assert.equal(w.noncompeting, false);
  assert.equal(w.ai.spellcheck, true);
  assert.equal(w.licenses[0]?.kind, 'platform');
  assert.equal(w.nextPartNo, 1);

  // ikinci bölümlü eser: hak dolu; yarışma dışı olarak açılabilir
  assert.equal(await code(studio.create(adult, body({ title: 'İkinci' }))), 'limit_full');
  const nc = await studio.create(adult, body({ title: 'İkinci', noncompeting: true }));
  assert.equal((await studio.work(adult, nc.workId)).noncompetingReason, 'chosen');
  // ödül beyanı "aldı" ise kendiliğinden yarışma dışı
  const prior = await studio.create(
    adult,
    body({ genre: 'essay', priorAward: true, estimatedParts: null }),
  );
  assert.equal((await studio.work(adult, prior.workId)).noncompeting, true);
});

test('taslak kaydı: sürüm çakışması, geri dönüşüm ve silme', async () => {
  const w = await db
    .selectFrom('works')
    .select('id')
    .where('author_account_id', '=', adult)
    .where('title', '=', 'Deneme Eseri')
    .executeTakeFirstOrThrow();
  assert.equal(await code(drafts.state(adult, w.id, 3)), 'not_found'); // sıradaki numara 1
  const e0 = EditorState.parse(await drafts.state(adult, w.id, 1));
  assert.equal(e0.version, 0);
  assert.equal(e0.text, '');
  const s1 = await drafts.save(adult, w.id, 1, {
    title: 'Başlangıç',
    text: 'Bir *iki* üç.\n\n***\n\nDört.',
    baseVersion: 0,
  });
  assert.equal(s1.version, 1);
  assert.equal(s1.words, 4);
  // başka cihaz eski sürümle yazarsa çakışır
  assert.equal(
    await code(drafts.save(adult, w.id, 1, { title: null, text: 'Eski', baseVersion: 0 })),
    'draft_conflict',
  );
  const s2 = await drafts.save(adult, w.id, 1, {
    title: null,
    text: 'Bir iki üç dört beş.',
    baseVersion: 1,
  });
  assert.equal(s2.version, 2);
  assert.equal((await drafts.state(adult, w.id, 1)).canDelete, true);
  await drafts.remove(adult, w.id, 1);
  assert.equal(
    await code(drafts.state(adult, w.id, 1).then((s) => (s.status === null ? 'ok' : 'bad'))),
    'ok',
  );
  // başkası göremez
  assert.equal(await code(drafts.state(child, w.id, 1)), 'not_found');
});

test('kaynaktan seçilen ayet künyesi sunucuda kaynak kaydından alınır', async () => {
  const src = await db
    .selectFrom('scripture_sources')
    .select(['id', 'ref_label'])
    .where('kind', '=', 'quran')
    .executeTakeFirstOrThrow();
  const hits = await drafts.scripture({ q: 'emanet', language: 'tr' });
  assert.ok(hits.items.length >= 2);
  const doc = await drafts.toDoc(
    `{{alıntı:${src.id}|uydurma künye|sahte metin}}\n\n{{alıntı:|Elle|Kendi metnim}}`,
    'prose',
    'tr',
  );
  const [a, b] = doc.content;
  assert.equal(a?.type === 'scripture' && a.ref, src.ref_label);
  assert.equal(b?.type === 'scripture' && b.sourceId, null);
});

const workOf = (title: string, owner = adult) =>
  db
    .selectFrom('works')
    .select('id')
    .where('author_account_id', '=', owner)
    .where('title', '=', title)
    .executeTakeFirstOrThrow();
const ok = { isFinal: false, confirmFinal: false, authorConfirmed: true as const };

test('gönderim: değiştirilemez sürüm, günlük hak, zamanlama ve çalışan', async () => {
  const w = await workOf('Deneme Eseri');
  assert.equal(await code(submits.submit(adult, w.id, 1, ok)), 'not_found'); // bölüm yok
  await drafts.save(adult, w.id, 1, { title: null, text: '', baseVersion: 0 });
  assert.equal((await submits.check(adult, w.id, 1)).blocker, 'empty');
  assert.equal(await code(submits.submit(adult, w.id, 1, ok)), 'empty');
  await drafts.save(adult, w.id, 1, {
    title: 'Bir',
    text: 'Kısa bir bölüm metni.',
    baseVersion: 1,
  });
  const c = SubmitCheck.parse(await submits.check(adult, w.id, 1));
  assert.equal(c.blocker, null);
  assert.equal(c.countsToList, false); // 300 kelimenin altı

  const r = await submits.submit(adult, w.id, 1, ok);
  assert.equal(r.status, 'submitted');
  const part = await db
    .selectFrom('work_parts')
    .selectAll()
    .where('work_id', '=', w.id)
    .where('part_no', '=', 1)
    .executeTakeFirstOrThrow();
  assert.equal(part.status, 'submitted');
  assert.equal(new Date(part.first_submitted_at ?? 0).toISOString(), new Date(WED).toISOString());
  const rev = await db
    .selectFrom('part_revisions')
    .selectAll()
    .where('part_id', '=', part.id)
    .execute();
  assert.equal(rev.length, 1);
  const sub = await db
    .selectFrom('submissions')
    .selectAll()
    .where('part_id', '=', part.id)
    .executeTakeFirstOrThrow();
  assert.equal(sub.status, 'queued_screening');
  assert.equal(
    new Date(sub.due_at).getTime() - new Date(sub.submitted_at).getTime(),
    24 * 3_600_000,
  );
  // gönderilmiş bölüm salt okunur, çift gönderim engelli
  assert.equal(
    await code(drafts.save(adult, w.id, 1, { title: null, text: 'x', baseVersion: 1 })),
    'not_editable',
  );
  assert.equal(await code(submits.submit(adult, w.id, 1, ok)), 'not_editable');

  // aynı gün ikinci bölüm: yalnızca zamanlama
  await drafts.save(adult, w.id, 2, { title: null, text: 'İkinci bölüm.', baseVersion: 0 });
  assert.equal((await submits.check(adult, w.id, 2)).scheduleOnly, true);
  assert.equal(await code(submits.submit(adult, w.id, 2, ok)), 'today_sent');
  assert.equal(
    await code(
      submits.submit(adult, w.id, 2, { ...ok, scheduledFor: '2027-03-10T20:00:00+03:00' }),
    ),
    'day_taken',
  );
  const sch = await submits.submit(adult, w.id, 2, {
    ...ok,
    scheduledFor: '2027-03-11T09:00:00+03:00',
  });
  assert.equal(sch.status, 'scheduled');
  // zamanlama saatini değiştir ve iptal et
  await submits.reschedule(adult, w.id, 2, { scheduledFor: '2027-03-11T12:00:00+03:00' });
  await submits.cancelSchedule(adult, w.id, 2);
  assert.equal(
    (
      await db
        .selectFrom('work_parts')
        .select('status')
        .where('work_id', '=', w.id)
        .where('part_no', '=', 2)
        .executeTakeFirstOrThrow()
    ).status,
    'draft',
  );
  await submits.submit(adult, w.id, 2, { ...ok, scheduledFor: '2027-03-11T09:00:00+03:00' });

  // saat gelince çalışan gönderir; gönderim saati zamanlanan saattir
  base.now = at('2027-03-11T09:30:00+03:00');
  assert.ok((await submits.runDue()) >= 1);
  const p2 = await db
    .selectFrom('work_parts')
    .selectAll()
    .where('work_id', '=', w.id)
    .where('part_no', '=', 2)
    .executeTakeFirstOrThrow();
  assert.equal(p2.status, 'submitted');
  assert.equal(
    new Date(p2.first_submitted_at ?? 0).toISOString(),
    new Date('2027-03-11T09:00:00+03:00').toISOString(),
  );
  base.now = at(WED);
});

test('gönderimi geri alma: ilk gönderimde saat sıfırlanır, inceleme başlayınca alınamaz', async () => {
  const w = await workOf('Deneme Eseri');
  await submits.withdraw(adult, w.id, 1);
  const p = await db
    .selectFrom('work_parts')
    .selectAll()
    .where('work_id', '=', w.id)
    .where('part_no', '=', 1)
    .executeTakeFirstOrThrow();
  assert.equal(p.status, 'draft');
  assert.equal(p.first_submitted_at, null);
  await submits.submit(adult, w.id, 1, ok); // yeniden gönder: sürüm 2
  assert.equal(
    (await db.selectFrom('part_revisions').select('id').where('part_id', '=', p.id).execute())
      .length,
    2,
  );
  await db
    .updateTable('submissions')
    .set({ status: 'in_review' })
    .where('part_id', '=', p.id)
    .where('status', '=', 'queued_screening')
    .execute();
  assert.equal(await code(submits.withdraw(adult, w.id, 1)), 'not_withdrawable');
});

test('dönem kapalıysa gönderim yok; tamamlama döneminde yalnızca son bölüm', async () => {
  const w = await workOf('Deneme Eseri');
  await drafts.save(adult, w.id, 3, { title: null, text: 'Üçüncü.', baseVersion: 0 });
  base.now = at('2027-05-03T10:00:00+03:00'); // yazım bitti
  assert.equal((await submits.check(adult, w.id, 3)).blocker, 'phase_closed');
  base.now = at('2027-02-03T10:00:00+03:00');
  assert.notEqual((await submits.check(adult, w.id, 3)).blocker, 'phase_closed');
  base.now = at(WED);
  await db
    .updateTable('seasons')
    .set({ status: 'completion', completion_ends_at: '2027-06-01T00:00:00+03' })
    .where('season_year', '=', 2027)
    .execute();
  base.now = at('2027-05-03T10:00:00+03:00');
  try {
    assert.equal((await submits.check(adult, w.id, 3)).blocker, 'final_required');
    assert.equal(await code(submits.submit(adult, w.id, 3, ok)), 'final_required');
    assert.equal(
      await code(submits.submit(adult, w.id, 3, { ...ok, isFinal: true })),
      'confirm_final',
    );
    assert.equal(
      (await submits.submit(adult, w.id, 3, { ...ok, isFinal: true, confirmFinal: true })).status,
      'submitted',
    );
  } finally {
    await db
      .updateTable('seasons')
      .set({ status: 'writing', completion_ends_at: null })
      .where('season_year', '=', 2027)
      .execute();
    base.now = at(WED);
  }
});

test('10-13 yaşta haftalık iki bölüm sınırı', async () => {
  const { workId } = await studio.create(
    child,
    body({ level: 'middle', title: 'Çocuk Hikâyesi', noncompeting: true }),
  );
  for (const [no, day] of [
    [1, '2027-03-08'],
    [2, '2027-03-09'],
  ] as const) {
    base.now = at(`${day}T10:00:00+03:00`);
    await drafts.save(child, workId, no, { title: null, text: `Bölüm ${no}.`, baseVersion: 0 });
    await submits.submit(child, workId, no, ok);
  }
  base.now = at(WED);
  await drafts.save(child, workId, 3, { title: null, text: 'Üçüncü.', baseVersion: 0 });
  const c = await submits.check(child, workId, 3);
  assert.equal(c.blocker, 'weekly_limit');
  assert.equal(c.week.limit, 2);
  assert.equal(c.nextAvailableAt, '2027-03-14T21:00:00.000Z'); // pazartesi 00:00 (+03)
  assert.equal(await code(submits.submit(child, workId, 3, ok)), 'weekly_limit');
});

test('takvim ve üç gün kuralı', async () => {
  const w = await workOf('Deneme Eseri');
  base.now = at('2027-03-13T10:00:00+03:00'); // cumartesi; son gönderim 11'i
  const cal = WorkCalendar.parse(await calendars.calendar(adult, w.id));
  assert.equal(cal.today, '2027-03-13');
  assert.equal(cal.cadence?.delisted, false);
  assert.equal(cal.days.find((d) => d.date === '2027-03-10')?.kind, 'review');
  assert.equal(cal.days.find((d) => d.date === '2027-03-12')?.missed, true);
  base.now = at('2027-03-16T10:00:00+03:00'); // 12, 13, 14, 15 boş
  const late = await calendars.calendar(adult, w.id);
  assert.equal(late.cadence?.delisted, true);
  base.now = at(WED);
});

test('yapay zekâ beyanı güncellenir ve denetim kaydına yazılır', async () => {
  const w = await workOf('Deneme Eseri');
  await studio.patch(adult, w.id, { aiIdeation: true, synopsis: 'Yeni tanıtım.' });
  const s = await studio.work(adult, w.id);
  assert.equal(s.ai.ideation, true);
  assert.equal(s.ai.none, false);
  assert.equal(s.synopsis, 'Yeni tanıtım.');
  assert.equal(await code(studio.patch(adult, w.id, { aiGenerated: true })), 'ai_generated');
  const log = await db
    .selectFrom('audit_log')
    .select('action')
    .where('subject_id', '=', w.id)
    .execute();
  assert.equal(log.length, 1);
});
