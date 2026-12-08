// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed). Sınama kendi hesaplarını açar ve siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { decryptField } from '../../core/field-crypto';
import { Mailer, type Message } from '../../core/mailer';
import { NotifyService } from '../notify/notify.service';
import { AdminBase } from '../program/admin-base';
import { ContentActions } from '../review/content-actions';
import { AuditLogService } from './audit-log.service';
import { CopyrightService } from './copyright.service';
import { DataRequestsService } from './data-requests.service';
import { SafeguardingService } from './safeguarding.service';
import { SanctionsService } from './sanctions.service';

const db = createDb(config.databaseUrl);
const base = new AdminBase(db);
const notify = new NotifyService(db);
const actions = new ContentActions(notify);
const sent: Message[] = [];
const mailer = new (class extends Mailer {
  async send(m: Message) {
    sent.push(m);
  }
})();
const sg = new SafeguardingService(base, db);
const data = new DataRequestsService(base, db, actions, notify);
const copyright = new CopyrightService(base, db, data, actions, notify, mailer);
const sanctions = new SanctionsService(base, db, actions);
const audit = new AuditLogService(base, db);

const made: string[] = [];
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
const penOf = async (id: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', id)
      .executeTakeFirstOrThrow()
  ).pen_name;
const give = (a: string, r: string) =>
  sql`INSERT INTO staff_roles (account_id, role) VALUES (${a}, ${r}::staff_role)`.execute(db);
const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException) {
      const r = e.getResponse() as { code?: string };
      return r.code ?? (e.getStatus() === 403 ? 'forbidden' : String(e.getStatus()));
    }
    throw e;
  }
  return 'ok';
};
async function work(author: string, status = 'active', title = 'Koruma Sınaması') {
  return (
    await db
      .insertInto('works')
      .values({
        author_account_id: author,
        genre_code: 'story',
        level_code: 'high',
        section: 'everyone',
        language_code: 'tr',
        is_serial: false,
        is_noncompeting: true,
        title,
        synopsis: 'Sınama.',
        status: status as 'active',
      })
      .returning('id')
      .executeTakeFirstOrThrow()
  ).id;
}
async function boardCase(
  subjectType: string,
  subjectId: string,
  opener: string,
  outcome: string | null,
) {
  return (
    await db
      .insertInto('board_cases')
      .values({
        subject_type: subjectType,
        subject_id: subjectId,
        reason: 'other',
        opened_by: opener,
        status: outcome ? 'decided' : 'open',
        outcome,
        decided_at: outcome ? new Date() : null,
      })
      .returning('id')
      .executeTakeFirstOrThrow()
  ).id;
}

let officerA: string;
let officerB: string;
let legal: string;
let coord: string;
let dataOfficer: string;
let nobody: string;

before(async () => {
  [officerA, officerB, legal, coord, dataOfficer, nobody] = await Promise.all([
    account('kv-sorumlu'),
    account('kv-yedek'),
    account('kv-hukuk'),
    account('kv-koord'),
    account('kv-veri'),
    account('kv-yok'),
  ]);
  await give(officerA, 'safeguarding_officer');
  await give(officerB, 'safeguarding_officer');
  await give(legal, 'legal_officer');
  await give(coord, 'coordinator');
  await give(dataOfficer, 'data_officer');
});

after(async () => {
  const mine = sql`(${sql.join(made)})`;
  const works = sql`(SELECT id FROM works WHERE author_account_id IN ${mine})`;
  await sql`DELETE FROM copyright_claims WHERE work_id IN ${works}`.execute(db);
  await sql`DELETE FROM data_requests WHERE account_id IN ${mine}`.execute(db);
  await sql`DELETE FROM safeguarding_cases WHERE subject_account_id IN ${mine}`.execute(db);
  await sql`DELETE FROM sanctions WHERE account_id IN ${mine}`.execute(db);
  await sql`DELETE FROM board_cases WHERE opened_by IN ${mine}`.execute(db);
  await sql`DELETE FROM awards WHERE work_id IN ${works}`.execute(db);
  await sql`DELETE FROM votes WHERE work_id IN ${works}`.execute(db);
  await sql`DELETE FROM works WHERE author_account_id IN ${mine}`.execute(db);
  await sql`DELETE FROM comments WHERE author_account_id IN ${mine}`.execute(db);
  await sql`DELETE FROM accounts WHERE id IN ${mine}`.execute(db);
  // Sınama yükseltme çalışanını tüm veritabanında çalıştırır; tohumdaki acil vakanın damgası geri alınır.
  await sql`UPDATE safeguarding_cases SET escalated_at = NULL WHERE escalated_at IS NOT NULL`.execute(
    db,
  );
  await db.destroy();
});

// ------------------------------------------------------------------ K-12
test('koruma: yalnızca koruma sorumlusu girer, erişim kayda düşer, notlar şifreli saklanır', async () => {
  const child = await account('kv-cocuk', '2016-03-04');
  const c = await db
    .insertInto('safeguarding_cases')
    .values({
      subject_account_id: child,
      source: 'report',
      concern: 'bullying',
      severity: 'medium',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal(await code(sg.page(nobody)), 'forbidden');
  assert.equal(await code(sg.page(coord)), 'forbidden', 'koordinatör vaka ayrıntısını görmez');

  const before = await db
    .selectFrom('audit_log')
    .select((e) => e.fn.countAll<string>().as('n'))
    .where('action', '=', 'safeguarding.view')
    .executeTakeFirstOrThrow();
  const page = await sg.page(officerA, c.id);
  const after = await db
    .selectFrom('audit_log')
    .select((e) => e.fn.countAll<string>().as('n'))
    .where('action', '=', 'safeguarding.view')
    .executeTakeFirstOrThrow();
  assert.equal(Number(after.n) - Number(before.n), 1);
  assert.equal(page.selected?.penName, await penOf(child), 'çocukta yalnızca rumuz');
  assert.equal(page.selected?.ageGroup, 'under_pen_name_age');

  assert.equal(
    await code(
      sg.update(officerA, c.id, { severity: 'high', notes: 'x', guardianIsConcern: false }),
    ),
    'claim_first',
  );
  await sg.claim(officerA, c.id);
  assert.equal(await code(sg.claim(officerB, c.id)), 'already_claimed');
  await sg.update(officerA, c.id, {
    severity: 'high',
    notes: 'Gizli not metni',
    guardianIsConcern: false,
  });
  const raw = await db
    .selectFrom('safeguarding_cases')
    .select('notes')
    .where('id', '=', c.id)
    .executeTakeFirstOrThrow();
  assert.ok(raw.notes?.startsWith('enc:') || raw.notes?.includes(':'), 'not düz metin değil');
  assert.notEqual(raw.notes, 'Gizli not metni');
  assert.equal(decryptField(raw.notes as string, c.id), 'Gizli not metni');
  assert.equal((await sg.page(officerA, c.id)).selected?.notes, 'Gizli not metni');
  const audited = await db
    .selectFrom('audit_log')
    .select('new_data')
    .where('action', '=', 'safeguarding.update')
    .where('subject_id', '=', c.id)
    .executeTakeFirstOrThrow();
  assert.ok(!JSON.stringify(audited.new_data).includes('Gizli'), 'not kayda yazılmaz');
});

test('koruma: veliyle ilgili endişede veli aranmaz; kapanış gerekçesiz olmaz; dondurma hesabı askıya alır', async () => {
  const child = await account('kv-cocuk2', '2012-05-05');
  const c = await db
    .insertInto('safeguarding_cases')
    .values({ subject_account_id: child, source: 'guardian', concern: 'abuse', severity: 'high' })
    .returning('id')
    .executeTakeFirstOrThrow();
  await sg.claim(officerA, c.id);
  await sg.update(officerA, c.id, { severity: 'high', notes: null, guardianIsConcern: true });
  assert.equal(
    await code(
      sg.guardianContact(officerA, c.id, { contactedAt: new Date().toISOString(), note: null }),
    ),
    'guardian_is_concern',
  );
  await sg.update(officerA, c.id, { severity: 'high', notes: null, guardianIsConcern: false });
  assert.equal(
    await code(
      sg.guardianContact(officerA, c.id, {
        contactedAt: new Date(Date.now() + 86_400_000).toISOString(),
        note: null,
      }),
    ),
    'future_date',
  );
  await sg.guardianContact(officerA, c.id, {
    contactedAt: new Date().toISOString(),
    note: 'Arandı.',
  });
  await sg.refer(officerA, c.id, { referredAt: new Date().toISOString(), note: null });
  await sg.freeze(officerA, c.id, { reason: 'Güvenlik için dondurma.' });
  const acc = await db
    .selectFrom('accounts')
    .select('status')
    .where('id', '=', child)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'suspended');
  assert.equal(
    await code(sg.freeze(officerA, c.id, { reason: 'Yeniden dondurma.' })),
    'already_frozen',
  );
  const s = await db
    .selectFrom('sanctions')
    .select('note_to_account')
    .where('account_id', '=', child)
    .executeTakeFirstOrThrow();
  assert.ok(!/istismar|abuse|vaka/i.test(s.note_to_account), 'hesaba vaka ayrıntısı gitmez');
  await sg.close(officerA, c.id, { kind: 'referred', reason: 'Yetkili kuruma bildirildi.' });
  assert.equal(
    await code(sg.close(officerA, c.id, { kind: 'resolved', reason: 'Tekrar kapatma.' })),
    'case_closed',
  );
  const closed = await db
    .selectFrom('safeguarding_cases')
    .select(['status', 'closure_kind'])
    .where('id', '=', c.id)
    .executeTakeFirstOrThrow();
  assert.equal(closed.status, 'closed');
  assert.equal(closed.closure_kind, 'referred');
  // Karar (Hocam): kapanış dondurmayı kaldırmaz; Yaptırımlar ekranından elle kalkar.
  assert.equal(
    (
      await db
        .selectFrom('accounts')
        .select('status')
        .where('id', '=', child)
        .executeTakeFirstOrThrow()
    ).status,
    'suspended',
  );
  // Veritabanı da gerekçesiz kapanışı reddeder.
  const open = await db
    .insertInto('safeguarding_cases')
    .values({ subject_account_id: child, source: 'editor', concern: 'other', severity: 'low' })
    .returning('id')
    .executeTakeFirstOrThrow();
  await assert.rejects(
    db
      .updateTable('safeguarding_cases')
      .set({ status: 'closed' })
      .where('id', '=', open.id)
      .execute(),
  );
});

test('koruma: üstlenilmeyen acil vaka bir saat sonra yükseltilir, yedek devralabilir', async () => {
  const child = await account('kv-cocuk3', '2013-01-01');
  const c = await db
    .insertInto('safeguarding_cases')
    .values({
      subject_account_id: child,
      source: 'ai_flag',
      concern: 'self_harm',
      severity: 'urgent',
      opened_at: new Date(Date.now() - 61 * 60_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const it = (await sg.page(officerB)).items.find((x) => x.id === c.id);
  assert.ok(it && it.minutesLeft !== null && it.minutesLeft < 0, 'süre geçti');
  await sg.escalateDue();
  const e = await db
    .selectFrom('audit_log')
    .select('id')
    .where('action', '=', 'safeguarding.escalate')
    .where('subject_id', '=', c.id)
    .execute();
  assert.equal(e.length, 1);
  await sg.escalateDue();
  assert.equal(
    (
      await db
        .selectFrom('audit_log')
        .select('id')
        .where('action', '=', 'safeguarding.escalate')
        .where('subject_id', '=', c.id)
        .execute()
    ).length,
    1,
    'ikinci yükseltme yok',
  );
  assert.equal((await sg.page(officerB)).items.find((x) => x.id === c.id)?.escalated, true);
  await sg.claim(officerB, c.id);
});

// ------------------------------------------------------------------ K-13
test('veri talebi: dosya hazırlanmadan tamamlanmaz; indirme kayda düşer; veri sorumlusu işlem yapamaz', async () => {
  const u = await account('kv-kisi');
  const r = await db
    .insertInto('data_requests')
    .values({ account_id: u, kind: 'export', due_at: new Date(Date.now() + 30 * 86_400_000) })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal(await code(data.prepare(dataOfficer, r.id)), 'forbidden');
  assert.equal((await data.list(dataOfficer)).canAct, false);
  assert.equal(
    await code(data.resolve(legal, r.id, { result: 'completed', note: 'Teslim edildi.' })),
    'prepare_first',
  );
  await data.prepare(legal, r.id);
  const f = await data.download(legal, r.id);
  const parsed = JSON.parse(f.content);
  assert.equal(parsed.profil.rumuz, await penOf(u));
  assert.equal(parsed.profil.gercekAd, null);
  assert.equal(
    (
      await db
        .selectFrom('audit_log')
        .select('id')
        .where('action', '=', 'data.export_download')
        .where('subject_id', '=', r.id)
        .execute()
    ).length,
    1,
  );
  await data.resolve(legal, r.id, { result: 'completed', note: 'Dosya kullanıcıya iletildi.' });
  const done = await db
    .selectFrom('data_requests')
    .select(['status', 'export_data'])
    .where('id', '=', r.id)
    .executeTakeFirstOrThrow();
  assert.equal(done.status, 'completed');
  assert.equal(done.export_data, null, 'teslimden sonra kopya tutulmaz');
  assert.equal(
    await code(data.resolve(legal, r.id, { result: 'rejected', note: 'Tekrar.' })),
    'request_closed',
  );
});

test('silme: bekleme dolmadan uygulanmaz; dolunca hesap kimliksizleşir, eserler seçime göre', async () => {
  const u = await account('kv-silinen');
  const wKeep = await work(u, 'active', 'Kalan Eser');
  const wDraft = await work(u, 'draft', 'Taslak Eser');
  await db
    .updateTable('profiles')
    .set({ real_name: 'Gizli Ad', bio: 'Hakkında' })
    .where('account_id', '=', u)
    .execute();
  await db
    .insertInto('devices')
    .values({ account_id: u, fingerprint_hash: `fp-${Date.now()}`, platform: 'web' })
    .execute();
  const r = await db
    .insertInto('data_requests')
    .values({
      account_id: u,
      kind: 'erase',
      works_choice: 'keep_pen_name',
      due_at: new Date(Date.now() + 25 * 86_400_000),
      requested_at: new Date(Date.now() - 5 * 86_400_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal(
    await code(data.erase(legal, r.id, { note: 'Silme.', confirm: true })),
    'wait_not_over',
  );
  assert.equal(
    await code(data.erase(dataOfficer, r.id, { note: 'Silme.', confirm: true })),
    'forbidden',
  );
  await db
    .updateTable('data_requests')
    .set({ requested_at: new Date(Date.now() - 31 * 86_400_000) })
    .where('id', '=', r.id)
    .execute();
  const pen = await penOf(u);
  await data.erase(legal, r.id, { note: 'Bekleme doldu, kimlik doğrulandı.', confirm: true });

  const acc = await db
    .selectFrom('accounts')
    .select(['status', 'email', 'phone', 'password_hash', 'birth_date'])
    .where('id', '=', u)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'closed');
  assert.ok(acc.email?.endsWith('@silindi.invalid'));
  assert.equal(acc.password_hash, null);
  assert.equal(new Date(acc.birth_date).getUTCMonth(), 0);
  const prof = await db
    .selectFrom('profiles')
    .select(['pen_name', 'real_name', 'bio'])
    .where('account_id', '=', u)
    .executeTakeFirstOrThrow();
  assert.equal(prof.real_name, null);
  assert.equal(prof.bio, null);
  assert.equal(prof.pen_name, pen, 'eser rumuzla kaldığı için rumuz korunur');
  assert.equal(
    (await db.selectFrom('devices').select('id').where('account_id', '=', u).execute()).length,
    0,
  );
  const keep = await db
    .selectFrom('works')
    .select(['status', 'is_noncompeting'])
    .where('id', '=', wKeep)
    .executeTakeFirstOrThrow();
  assert.equal(keep.status, 'active');
  assert.equal(keep.is_noncompeting, true);
  assert.equal(
    (
      await db
        .selectFrom('works')
        .select('status')
        .where('id', '=', wDraft)
        .executeTakeFirstOrThrow()
    ).status,
    'withdrawn',
  );
  const req = await db
    .selectFrom('data_requests')
    .select(['status', 'retention_summary'])
    .where('id', '=', r.id)
    .executeTakeFirstOrThrow();
  assert.equal(req.status, 'completed');
  assert.ok(req.retention_summary);
  assert.equal(
    await code(data.erase(legal, r.id, { note: 'Tekrar.', confirm: true })),
    'request_closed',
  );
});

test('silme: eserler kaldırılacaksa rumuz da anonimleşir', async () => {
  const u = await account('kv-silinen2');
  const w = await work(u, 'active', 'Kalkan Eser');
  const r = await db
    .insertInto('data_requests')
    .values({
      account_id: u,
      kind: 'erase',
      works_choice: 'remove',
      due_at: new Date(Date.now() + 1 * 86_400_000),
      requested_at: new Date(Date.now() - 31 * 86_400_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await data.erase(coord, r.id, { note: 'Silme uygulandı.', confirm: true });
  assert.equal(
    (await db.selectFrom('works').select('status').where('id', '=', w).executeTakeFirstOrThrow())
      .status,
    'withdrawn',
  );
  assert.ok((await penOf(u)).startsWith('silinen-'));
});

test('eser kaldırma talebi: hukuk sorumlusu eseri kaldırır ve talebi kapatır', async () => {
  const u = await account('kv-yazar');
  const w = await work(u, 'completed', 'Kaldırılan Eser');
  const r = await db
    .insertInto('data_requests')
    .values({
      account_id: u,
      kind: 'work_removal',
      work_id: w,
      due_at: new Date(Date.now() + 30 * 86_400_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal(
    await code(data.resolve(legal, r.id, { result: 'completed', note: 'Yanlış yol.' })),
    'wrong_kind',
  );
  await data.removeWork(legal, r.id, { note: 'Yarışma bitti, yazar isteği.' });
  assert.equal(
    (await db.selectFrom('works').select('status').where('id', '=', w).executeTakeFirstOrThrow())
      .status,
    'removed',
  );
  assert.equal(
    (
      await db
        .selectFrom('data_requests')
        .select('status')
        .where('id', '=', r.id)
        .executeTakeFirstOrThrow()
    ).status,
    'completed',
  );
});

test('telif: haklı kararı için önce yazardan açıklama istenir; haklıysa eser kalkar, şikâyet edene yazılır', async () => {
  const u = await account('kv-telifli');
  const w = await work(u, 'active', 'Telifli Eser');
  const claim = await db
    .insertInto('copyright_claims')
    .values({
      claimant_name: 'Ali Veli',
      claimant_email: 'ali@ornek.qlm',
      work_id: w,
      original_ref: 'Kitap, 1999',
      detail: 'Birebir alıntı.',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal(
    await code(copyright.decide(legal, claim.id, { decision: 'upheld', note: 'Haklı.' })),
    'ask_author_first',
  );
  assert.equal(
    await code(copyright.explanation(legal, claim.id, { text: 'Özgün.' })),
    'ask_author_first',
  );
  await copyright.askAuthor(legal, claim.id);
  await copyright.explanation(legal, claim.id, { text: 'Metin özgündür, kaynak yok.' });
  sent.length = 0;
  await copyright.decide(legal, claim.id, {
    decision: 'upheld',
    note: 'Birebir alıntı doğrulandı.',
  });
  assert.equal(
    (await db.selectFrom('works').select('status').where('id', '=', w).executeTakeFirstOrThrow())
      .status,
    'removed',
  );
  assert.ok(sent.some((m) => m.to === 'ali@ornek.qlm'));
  assert.equal(
    await code(copyright.decide(legal, claim.id, { decision: 'rejected', note: 'Tekrar karar.' })),
    'claim_closed',
  );

  const w2 = await work(u, 'active', 'Asılsız Şikâyet');
  const c2 = await db
    .insertInto('copyright_claims')
    .values({
      claimant_name: 'B',
      claimant_email: 'b@ornek.qlm',
      work_id: w2,
      original_ref: 'x',
      detail: 'y',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await copyright.decide(legal, c2.id, { decision: 'rejected', note: 'Kaynak gösterilmedi.' });
  assert.equal(
    (await db.selectFrom('works').select('status').where('id', '=', w2).executeTakeFirstOrThrow())
      .status,
    'active',
  );
});

test('telif: intihal şüphesi kurul dosyası açar, ikinci aktarma olmaz', async () => {
  const u = await account('kv-intihal');
  const w = await work(u, 'active', 'İntihal Şüphesi');
  const claim = await db
    .insertInto('copyright_claims')
    .values({
      claimant_name: 'C',
      claimant_email: 'c@ornek.qlm',
      work_id: w,
      original_ref: 'x',
      detail: 'y',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await copyright.forward(legal, claim.id, { note: 'Kurul incelesin.' });
  const c = await db
    .selectFrom('copyright_claims')
    .select('board_case_id')
    .where('id', '=', claim.id)
    .executeTakeFirstOrThrow();
  assert.ok(c.board_case_id);
  assert.equal(
    await code(copyright.forward(legal, claim.id, { note: 'Yine.' })),
    'already_escalated',
  );
});

// ------------------------------------------------------------------ K-14
test('yaptırım: kurul türleri kurul kararı olmadan uygulanmaz (API ve veritabanı)', async () => {
  const u = await account('kv-yaptirim');
  const w = await work(u, 'active', 'Yaptırımlı Eser');
  const pen = await penOf(u);
  const body = {
    penName: pen,
    kind: 'disqualification' as const,
    reasonCode: 'plagiarism',
    reason: 'İntihal kurul kararıyla doğrulandı.',
    workId: w,
    boardCaseId: null,
    days: null,
  };
  assert.equal(
    await code(
      sanctions.apply(dataOfficer, {
        ...body,
        boardCaseId: await boardCase('work', w, coord, 'remove'),
      }),
    ),
    'forbidden',
    'veri sorumlusu kurul türünü uygulayamaz',
  );

  // Açık (sonuçlanmamış) dosya geçersiz
  const open = await boardCase('work', w, coord, null);
  assert.equal(
    await code(sanctions.apply(coord, { ...body, boardCaseId: open })),
    'board_case_invalid',
  );
  // Başka eserin dosyası geçersiz
  const other = await work(u, 'active', 'Başka Eser');
  assert.equal(
    await code(
      sanctions.apply(coord, {
        ...body,
        boardCaseId: await boardCase('work', other, coord, 'remove'),
      }),
    ),
    'board_case_mismatch',
  );
  // Veritabanı doğrudan eklemeyi de reddeder
  await assert.rejects(
    db
      .insertInto('sanctions')
      .values({
        account_id: u,
        kind: 'disqualification',
        reason_code: 'x',
        note_to_account: 'x',
        imposed_by: coord,
      })
      .execute(),
    /kurul kararıyla/,
  );
  const ok = await boardCase('work', w, coord, 'remove');
  await sanctions.apply(coord, { ...body, boardCaseId: ok });
  assert.equal(
    (await db.selectFrom('works').select('status').where('id', '=', w).executeTakeFirstOrThrow())
      .status,
    'disqualified',
  );
  assert.equal(await code(sanctions.apply(coord, { ...body, boardCaseId: ok })), 'conflict');
  const page = await sanctions.page(coord, pen);
  assert.equal(page.account?.history.length, 1);
  assert.equal(page.account?.history[0]?.boardCaseId, ok);
  const s = page.account?.history[0];
  assert.equal(
    await code(sanctions.lift(dataOfficer, s?.id as string, { reason: 'Yetkisiz kaldırma.' })),
    'forbidden',
  );
  await sanctions.lift(coord, s?.id as string, { reason: 'İtiraz kabul edildi.' });
  assert.notEqual(
    (await db.selectFrom('works').select('status').where('id', '=', w).executeTakeFirstOrThrow())
      .status,
    'disqualified',
    'eser geri yüklenir',
  );
  assert.equal(
    await code(sanctions.lift(coord, s?.id as string, { reason: 'Tekrar kaldırma.' })),
    'conflict',
  );
});

test('yaptırım: askı hesabı askıya alır, süresi dolunca çalışan açar; oy geçersiz sayma kurulsuz olur', async () => {
  const u = await account('kv-aski');
  const pen = await penOf(u);
  assert.equal(
    await code(
      sanctions.apply(coord, {
        penName: await penOf(coord),
        kind: 'suspension',
        reasonCode: 'fraud',
        reason: 'Kendi hesabı.',
        workId: null,
        boardCaseId: null,
        days: 3,
      }),
    ),
    'self',
  );
  await sanctions.apply(dataOfficer, {
    penName: pen,
    kind: 'suspension',
    reasonCode: 'fraud',
    reason: 'Oy kampanyasına katıldınız.',
    workId: null,
    boardCaseId: null,
    days: 3,
  });
  assert.equal(
    (await db.selectFrom('accounts').select('status').where('id', '=', u).executeTakeFirstOrThrow())
      .status,
    'suspended',
  );
  await db
    .updateTable('sanctions')
    .set({ ends_at: new Date(Date.now() - 1000) })
    .where('account_id', '=', u)
    .execute();
  await sanctions.expireDue();
  assert.equal(
    (await db.selectFrom('accounts').select('status').where('id', '=', u).executeTakeFirstOrThrow())
      .status,
    'active',
  );

  const w = await work(u, 'active', 'Oy Sınaması');
  assert.equal(
    await code(
      sanctions.apply(legal, {
        penName: pen,
        kind: 'votes_invalidated',
        reasonCode: 'fraud',
        reason: 'Oylar geçersiz.',
        workId: w,
        boardCaseId: null,
        days: null,
      }),
    ),
    'forbidden',
    'hukuk sorumlusu yalnızca görür',
  );
  await sanctions.apply(dataOfficer, {
    penName: pen,
    kind: 'votes_invalidated',
    reasonCode: 'fraud',
    reason: 'Sahte oylar geçersiz sayıldı.',
    workId: w,
    boardCaseId: null,
    days: null,
  });
});

// ------------------------------------------------------------------ K-15
test('denetim kaydı: süzülür, dışa aktarma kayda düşer, tablo formülü çalıştırılamaz, silinemez', async () => {
  const pen = await penOf(coord);
  await base.audit(db, { accountId: coord, role: 'coordinator' }, 'sinama.islem', 'sinama', null, {
    reason: '=HYPERLINK("x")',
  });
  await assert.rejects(audit.page(nobody, {}), (e) => e instanceof HttpException);
  const p = await audit.page(legal, { kisi: pen, islem: 'sinama' });
  assert.ok(p.total >= 1);
  assert.ok(p.items.every((i) => i.actor === pen && i.action.startsWith('sinama')));
  const x = await audit.export(coord, { kisi: pen, islem: 'sinama' });
  assert.ok(x.content.startsWith('﻿'));
  assert.ok(x.content.includes("'=HYPERLINK"), 'formül öneki etkisizleşir');
  const rec = await audit.page(coord, { islem: 'audit.export' });
  assert.ok(
    rec.items.some((i) => i.actor === pen),
    'dışa aktarma kayda yazıldı',
  );
  await assert.rejects(
    sql`DELETE FROM audit_log WHERE action = 'sinama.islem'`.execute(db),
    /değiştirilemez/,
  );
  await assert.rejects(
    sql`UPDATE audit_log SET reason = 'x' WHERE action = 'sinama.islem'`.execute(db),
    /değiştirilemez/,
  );
});
