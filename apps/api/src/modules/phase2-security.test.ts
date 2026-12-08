// Faz 2 güvenlik gözden geçirmesi sınamaları (Küçük Kalemler veli onayı, veli dondurması, öğretmen doğrulama,
// ikinci inceleme ve başvuru kurulunda çıkar çatışması, vardiya devir gerekçesi, antoloji baskı kilidi, veli yorum
// kapatması). Tohumlanmış geliştirme veritabanı ister; kendi kayıtlarını açar, sonunda siler.
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../core/config';
import { Mailer, type Message } from '../core/mailer';
import { reencryptFields } from '../scripts/reencrypt';
import { ChildService } from './identity/child.service';
import { GuardianService } from './identity/guardian.service';
import { NotifyService } from './notify/notify.service';
import { AdminBase } from './program/admin-base';
import { SanctionsService } from './protection/sanctions.service';
import { ApplicationsBoardService } from './review/applications-board.service';
import { ContentActions } from './review/content-actions';
import { ReviewService } from './review/review.service';
import { ReviewBase } from './review/review-base';
import { SecondReviewService } from './review/second-review.service';
import { ShiftsService } from './review/shifts.service';
import { TeachersAdminService } from './roles/teachers.service';
import { lockAnthology } from './works/anthology.service';
import { ApplicationsService } from './works/applications.service';
import { AuthorCommentsService } from './works/author-comments.service';
import { LittlePensService } from './works/little-pens.service';
import { WorksBase } from './works/works-base';

class CaptureMailer extends Mailer {
  sent: Message[] = [];
  async send(m: Message) {
    this.sent.push(m);
  }
  token() {
    const m = this.sent.at(-1)?.body.match(/kucuk-kalemler\/onay\/([\w-]+)/);
    assert.ok(m, 'iletide bağlantı yok');
    return m[1] as string;
  }
}

const db = createDb(config.databaseUrl);
const mail = new CaptureMailer();
const notify = new NotifyService(db);
const admin = new AdminBase(db);
const works = new WorksBase(db);
const reviewBase = new ReviewBase(db);
const littlePens = new LittlePensService(works, notify, mail);
const teachers = new TeachersAdminService(admin, db);
const guardian = new GuardianService(db, mail);
const child = new ChildService(db, guardian);
const sanctions = new SanctionsService(admin, db, new ContentActions(notify));
const second = new SecondReviewService(reviewBase, new ReviewService(reviewBase, db, notify));
const board = new ApplicationsBoardService(reviewBase, notify);
const shifts = new ShiftsService(reviewBase, notify);
const authorComments = new AuthorCommentsService(works, notify, db);
const applications = new ApplicationsService(works);

const made: string[] = [];
const cleanup: (() => Promise<unknown>)[] = [];
let n = 0;
async function account(pen: string, birth = '1985-01-01', email?: string) {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: email ?? `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: birth,
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
    })
    .returning(['id', 'email'])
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
const code = async (p: Promise<unknown>) => {
  try {
    await p;
    return null;
  } catch (e) {
    if (e instanceof HttpException) return (e.getResponse() as { code?: string }).code ?? 'http';
    throw e;
  }
};
const staff = async (accountId: string, role: string, specialties: string[] = []) =>
  db
    .insertInto('staff_roles')
    .values({ account_id: accountId, role: role as never, specialties })
    .execute();
const statusOf = async (id: string) =>
  (await db.selectFrom('accounts').select('status').where('id', '=', id).executeTakeFirstOrThrow())
    .status;

after(async () => {
  for (const f of cleanup.reverse()) await f();
  if (made.length) {
    const mine = sql`(${sql.join(made)})`;
    await sql`DELETE FROM little_pen_entries WHERE submitted_by IN ${mine}`.execute(db);
    await sql`ALTER TABLE review_decisions DISABLE TRIGGER USER`.execute(db);
    await sql`ALTER TABLE part_revisions DISABLE TRIGGER USER`.execute(db);
    await sql`DELETE FROM works WHERE author_account_id IN ${mine}`.execute(db);
    await sql`ALTER TABLE part_revisions ENABLE TRIGGER USER`.execute(db);
    await sql`ALTER TABLE review_decisions ENABLE TRIGGER USER`.execute(db);
    await sql`DELETE FROM institution_members WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM institutions WHERE created_by IN ${mine}`.execute(db);
    await sql`DELETE FROM conflict_declarations WHERE declarer_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM sanctions WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM guardian_links WHERE child_account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM staff_roles WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM editor_shifts WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM notification_settings WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM notifications WHERE account_id IN ${mine}`.execute(db);
    // Değiştirilemez kayıt: yalnızca sınamanın kendi hesaplarının kayıtları, tetikleyici kısa süre kapatılarak silinir.
    await sql`ALTER TABLE audit_log DISABLE TRIGGER USER`.execute(db);
    await sql`DELETE FROM audit_log WHERE actor_account_id IN ${mine} OR subject_id IN ${mine}`.execute(
      db,
    );
    await sql`ALTER TABLE audit_log ENABLE TRIGGER USER`.execute(db);
    await sql`DELETE FROM accounts WHERE id IN ${mine}`.execute(db);
  }
  await db.destroy();
});

async function teacher() {
  const t = await account('ogretmen-sinama');
  const i = await db
    .insertInto('institutions')
    .values({ kind: 'school', name: 'Sınama Okulu', region_code: 'TR', created_by: t })
    .returning('id')
    .executeTakeFirstOrThrow();
  await db
    .insertInto('institution_members')
    .values({
      institution_id: i.id,
      account_id: t,
      member_role: 'teacher',
      approved_at: new Date(),
    })
    .execute();
  return { t, institutionId: i.id };
}

const penBody = (contact: string) => ({
  as: 'teacher' as const,
  childAge: 8,
  childPenName: 'Minik Kalem',
  title: 'Bahçedeki Kedi',
  genre: 'story' as const,
  text: 'Bahçemizde bir kedi var. Her sabah gelip kapının önünde oturuyor ve bizi bekliyor.',
  guardianContact: contact,
  ownWork: true as const,
});

// ------------------------------------------------------------------ B9 Küçük Kalemler
test('Küçük Kalemler: öğretmen gönderimi kaydedilir, kendi adresine onay gönderemez', async () => {
  const { t } = await teacher();
  const me = await db.selectFrom('accounts').select('email').where('id', '=', t).executeTakeFirst();
  assert.equal(await code(littlePens.submit(t, penBody(me?.email as string))), 'validation');
  assert.equal(await code(littlePens.submit(t, penBody('veli-adresi-yok'))), 'validation');
  // Veritabanı kuralı (öğretmen gönderiminde veli adresi zorunlu) tek adımlı kayıtla sağlanır.
  await littlePens.submit(t, penBody(`  Veli.Sinama-${Date.now()}@Ornek.QLM `));
  const e = await db
    .selectFrom('little_pen_entries')
    .select(['guardian_status', 'guardian_contact_enc'])
    .where('submitted_by', '=', t)
    .executeTakeFirstOrThrow();
  assert.equal(e.guardian_status, 'pending');
  assert.ok(e.guardian_contact_enc);
  assert.match(mail.sent.at(-1)?.to ?? '', /^veli\.sinama-\d+@ornek\.qlm$/);
});

test('Küçük Kalemler: onayı yalnızca adresin sahibi yetişkin hesap verir; gönderen ve oturumsuz veremez', async () => {
  const { t } = await teacher();
  const email = `veli-kk-${Date.now()}@ornek.qlm`;
  await littlePens.submit(t, penBody(email));
  const token = mail.token();
  assert.equal(await code(littlePens.decide(token, true, null)), 'guardian_account_needed');
  assert.equal(await code(littlePens.decide(token, true, t)), 'forbidden');
  const stranger = await account('yabanci-yetiskin');
  assert.equal(await code(littlePens.decide(token, true, stranger)), 'guardian_account_needed');
  const minor = await account('cocuk-veli', '2014-01-01', email.replace('veli', 'cocuk'));
  assert.equal(await code(littlePens.decide(token, true, minor)), 'guardian_account_needed');
  const parent = await account('gercek-veli', '1980-05-05', email);
  // Anahtar döndürme betiği velinin adresini de kapsar; yeniden şifrelenen adres okunur kalır.
  await reencryptFields(db);
  await littlePens.decide(token, true, parent);
  const e = await db
    .selectFrom('little_pen_entries as e')
    .innerJoin('work_parts as p', 'p.work_id', 'e.work_id')
    .select(['e.guardian_status', 'p.status'])
    .where('e.submitted_by', '=', t)
    .executeTakeFirstOrThrow();
  assert.equal(e.guardian_status, 'approved');
  assert.equal(e.status, 'submitted');
});

test('Küçük Kalemler: onay vermemek oturumsuz da olur', async () => {
  const { t } = await teacher();
  await littlePens.submit(t, penBody(`veli-red-${Date.now()}@ornek.qlm`));
  await littlePens.decide(mail.token(), false, null);
  const e = await db
    .selectFrom('little_pen_entries')
    .select('guardian_status')
    .where('submitted_by', '=', t)
    .executeTakeFirstOrThrow();
  assert.equal(e.guardian_status, 'rejected');
});

// ------------------------------------------------------------------ A6 öğretmen doğrulama
test('öğretmen doğrulama: koordinatör kendi kaydını onaylayamaz', async () => {
  const c = await account('koord-ogretmen');
  await staff(c, 'coordinator');
  const i = await db
    .insertInto('institutions')
    .values({ kind: 'school', name: 'Kendi Okulu', region_code: 'TR', created_by: c })
    .returning('id')
    .executeTakeFirstOrThrow();
  await db
    .insertInto('institution_members')
    .values({ institution_id: i.id, account_id: c, member_role: 'teacher' })
    .execute();
  assert.equal(
    await code(teachers.decide(c, i.id, c, { action: 'approve', reason: null })),
    'own_record',
  );
  const other = await account('koord-diger');
  await staff(other, 'coordinator');
  await teachers.decide(other, i.id, c, { action: 'approve', reason: null });
});

// ------------------------------------------------------------------ V-02 veli dondurması
async function family() {
  const kid = await account('cocuk-dondur', '2013-03-03');
  const g1 = await account('veli-bir');
  const g2 = await account('veli-iki');
  const link = async (g: string) =>
    (
      await db
        .insertInto('guardian_links')
        .values({
          child_account_id: kid,
          guardian_account_id: g,
          guardian_contact: `${g}@ornek.qlm`,
          status: 'approved',
          token_hash: `x-${g}`,
          expires_at: new Date(Date.now() + 86_400_000),
          decided_at: new Date(),
        })
        .returning('id')
        .executeTakeFirstOrThrow()
    ).id;
  return { kid, g1, g2, l1: await link(g1), l2: await link(g2) };
}

test('veli dondurması: öbür veli açamaz; ikisi de açınca hesap açılır', async () => {
  const f = await family();
  await child.freeze(f.g1, f.l1, true);
  assert.equal(await statusOf(f.kid), 'suspended');
  await child.freeze(f.g2, f.l2, false); // dondurmamış veli
  assert.equal(await statusOf(f.kid), 'suspended');
  await child.freeze(f.g2, f.l2, true);
  await child.freeze(f.g1, f.l1, false);
  assert.equal(await statusOf(f.kid), 'suspended');
  await child.freeze(f.g2, f.l2, false);
  assert.equal(await statusOf(f.kid), 'active');
});

test('veli dondurması: yaptırım süresi bitince dondurulmuş hesap açılmaz', async () => {
  const f = await family();
  await db
    .insertInto('sanctions')
    .values({
      account_id: f.kid,
      kind: 'suspension',
      reason_code: 'other',
      imposed_by: f.g1,
      note_to_account: 'Sınama',
      subject_type: 'account',
      subject_id: f.kid,
      starts_at: new Date(Date.now() - 2 * 86_400_000),
      ends_at: new Date(Date.now() - 86_400_000),
    })
    .execute();
  await child.freeze(f.g1, f.l1, true);
  await sanctions.expireDue();
  assert.equal(await statusOf(f.kid), 'suspended');
  await child.freeze(f.g1, f.l1, false);
  assert.equal(await statusOf(f.kid), 'active');
});

// ------------------------------------------------------------------ V-02 yorum kapatma
test('veli yorumu kapatınca çocuk kendi eserindeki yoruma yanıt da yazamaz', async () => {
  const kid = await account('cocuk-yanit', '2012-02-02');
  await db
    .insertInto('notification_settings')
    .values({ account_id: kid, comments_allowed: false })
    .execute();
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: kid,
      submitted_by_account_id: kid,
      genre_code: 'story',
      level_code: 'high',
      section: 'everyone',
      language_code: 'tr',
      is_serial: false,
      title: 'Yanıt sınaması',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const p = await db
    .insertInto('work_parts')
    .values({ work_id: w.id, part_no: 1 })
    .returning('id')
    .executeTakeFirstOrThrow();
  const reader = await account('okur-yanit');
  const c = await db
    .insertInto('comments')
    .values({
      part_id: p.id,
      author_account_id: reader,
      liked_aspect: 'Güzel başlangıç',
      status: 'published',
      premoderated: false,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  cleanup.push(() => db.deleteFrom('comments').where('part_id', '=', p.id).execute());
  assert.equal(
    await code(authorComments.reply(kid, c.id, { body: 'Teşekkür ederim, sevindim.' })),
    'guardian_off',
  );
});

test('velisi olan çocuk sessiz saatleri kendi ayarından değiştiremez', async () => {
  const f = await family();
  await child.saveSettings(f.g1, f.l1, {
    dailyMinutes: 30,
    quietFrom: '21:00',
    quietTo: '07:00',
    commentsAllowed: true,
  });
  await notify.save(f.kid, { kinds: [], quietFrom: null, quietTo: null, dailyPushLimit: 3 });
  const s = await db
    .selectFrom('notification_settings')
    .select(['quiet_from', 'quiet_to', 'daily_push_limit'])
    .where('account_id', '=', f.kid)
    .executeTakeFirstOrThrow();
  assert.equal(String(s.quiet_from).slice(0, 5), '21:00');
  assert.equal(String(s.quiet_to).slice(0, 5), '07:00');
  assert.equal(s.daily_push_limit, 3);
});

// ------------------------------------------------------------------ C8 ikinci inceleme
test('ikinci inceleme: çatışma beyan edilen yazar ve uzmansız editöre Küçük Kalemler kapalı', async () => {
  const decisions = await db
    .selectFrom('review_decisions as d')
    .innerJoin('submissions as s', 's.id', 'd.submission_id')
    .innerJoin('work_parts as p', 'p.id', 's.part_id')
    .innerJoin('works as w', 'w.id', 'p.work_id')
    .leftJoin('second_reviews as r', 'r.decision_id', 'd.id')
    .select(['d.id', 'w.section', 'w.author_account_id'])
    .where('d.decider_kind', '=', 'editor')
    .where('r.id', 'is', null)
    .execute();
  const lp = decisions.find((d) => d.section === 'little_pens');
  const ev = decisions.find((d) => d.section !== 'little_pens');
  assert.ok(lp && ev, 'tohumda örneklenmemiş karar yok');
  const rows = await db
    .insertInto('second_reviews')
    .values([
      { decision_id: lp.id, origin: 'weekly' },
      { decision_id: ev.id, origin: 'weekly' },
    ])
    .returning(['id', 'decision_id'])
    .execute();
  cleanup.push(() =>
    db
      .deleteFrom('second_reviews')
      .where(
        'id',
        'in',
        rows.map((r) => r.id),
      )
      .execute(),
  );
  const lpId = rows.find((r) => r.decision_id === lp.id)?.id as string;
  const evId = rows.find((r) => r.decision_id === ev.id)?.id as string;

  const ed = await account('editor-ikinci');
  await staff(ed, 'editor');
  let page = await second.page(ed);
  assert.ok(!page.items.some((i) => i.id === lpId));
  assert.ok(page.items.some((i) => i.id === evId));
  assert.equal(await code(second.page(ed, lpId)), 'pedagogy_required');

  await db
    .insertInto('conflict_declarations')
    .values({
      declarer_account_id: ed,
      subject_account_id: ev.author_account_id,
      reason: 'kinship',
    })
    .execute();
  page = await second.page(ed);
  assert.ok(!page.items.some((i) => i.id === evId));
  assert.equal(await code(second.page(ed, evId)), 'conflict_of_interest');
});

// ------------------------------------------------------------------ Y-13 başvuru kurulu
test('başvuru kurulu: başvuranla çatışma beyan eden üye başvuruyu görmez ve oy veremez', async () => {
  const applicant = await account('basvuran-catisma');
  const app = await db
    .insertInto('rank_applications')
    .values({
      account_id: applicant,
      craft_code: (await db.selectFrom('crafts').select('code').executeTakeFirstOrThrow()).code,
      target_rank: 'producer',
      resume_text: 'Özgeçmiş',
      status: 'submitted',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  cleanup.push(() => db.deleteFrom('rank_applications').where('id', '=', app.id).execute());
  const member = await account('kurul-catisma');
  await staff(member, 'applications_board');
  assert.ok((await board.list(member)).items.some((i) => i.id === app.id));
  await db
    .insertInto('conflict_declarations')
    .values({ declarer_account_id: member, subject_account_id: applicant, reason: 'friendship' })
    .execute();
  assert.ok(!(await board.list(member)).items.some((i) => i.id === app.id));
  assert.equal(
    await code(board.verdict(member, app.id, { verdict: 'approve', note: null })),
    'http',
  );
});

// ------------------------------------------------------------------ F3 vardiya
test('vardiya: devir gerekçesini yalnızca koordinatör ve vardiya sahibi görür', async () => {
  const owner = await account('editor-devir');
  const other = await account('editor-diger');
  await staff(owner, 'editor');
  await staff(other, 'editor');
  const serpil = await byPen('serpil');
  const date = '2031-02-03';
  await shifts.assign(serpil, { accountId: owner, language: 'tr', date, slot: 'morning' });
  const s = await db
    .selectFrom('editor_shifts')
    .select('id')
    .where('account_id', '=', owner)
    .executeTakeFirstOrThrow();
  await shifts.handover(owner, s.id, 'Hastayım, doktor raporum var.');
  const find = async (me: string) =>
    (await shifts.page(me, date)).days
      .flatMap((d) => d.slots.flatMap((x) => x.shifts))
      .find((x) => x.id === s.id);
  assert.equal((await find(owner))?.handoverReason, 'Hastayım, doktor raporum var.');
  assert.equal((await find(serpil))?.handoverReason, 'Hastayım, doktor raporum var.');
  assert.equal((await find(other))?.handoverReason, null);
});

// ------------------------------------------------------------------ E7 antoloji
test('antoloji: basılmış kitapta izin kilitli okunur', async () => {
  const printed = await db
    .selectFrom('anthologies')
    .select('id')
    .where('status', '=', 'printed')
    .executeTakeFirstOrThrow();
  assert.equal(
    await code(db.transaction().execute((trx) => lockAnthology(trx, printed.id))),
    'printed',
  );
});

// ------------------------------------------------------------------ Hocam'ın kararları (önerilerle)
test('Küçük Kalemler: veli olarak göndermek onaylı veli bağı ister', async () => {
  const adult = await account('beyanli-veli');
  const body = { ...penBody(''), as: 'guardian' as const, guardianContact: null };
  assert.equal(await code(littlePens.submit(adult, body)), 'guardian_unverified');
  assert.equal((await littlePens.page(adult)).guardian, false);
  const kid = await account('cocuk-bagli', '2013-05-05');
  await db
    .insertInto('guardian_links')
    .values({
      child_account_id: kid,
      guardian_account_id: adult,
      guardian_contact: `${adult}@ornek.qlm`,
      status: 'approved',
      token_hash: `x-${adult}`,
      expires_at: new Date(Date.now() + 86_400_000),
    })
    .execute();
  assert.equal((await littlePens.page(adult)).guardian, true);
  await littlePens.submit(adult, body);
});

test('Küçük Kalemler: onayı veren veli eseri sonradan yayından kaldırabilir', async () => {
  const { t } = await teacher();
  const email = `veli-geri-${Date.now()}@ornek.qlm`;
  await littlePens.submit(t, penBody(email));
  const token = mail.token();
  const parent = await account('geri-alan-veli', '1979-09-09', email);
  await littlePens.decide(token, true, parent);
  const stranger = await account('geri-yabanci');
  assert.equal((await littlePens.consentPage(token, stranger)).canWithdraw, false);
  const page = await littlePens.consentPage(token, parent);
  assert.equal(page.canWithdraw, true);
  assert.ok(page.workId);
  assert.equal(await code(littlePens.withdraw(stranger, page.workId)), 'http');
  await littlePens.withdraw(parent, page.workId);
  assert.equal((await littlePens.consentPage(token, parent)).status, 'withdrawn');
  const w = await db
    .selectFrom('works as w')
    .innerJoin('work_parts as p', 'p.work_id', 'w.id')
    .innerJoin('submissions as s', 's.part_id', 'p.id')
    .select(['w.status', 's.status as sub'])
    .where('w.id', '=', page.workId)
    .executeTakeFirstOrThrow();
  assert.deepEqual({ ...w }, { status: 'withdrawn', sub: 'cancelled' });
  assert.equal(await code(littlePens.withdraw(t, page.workId)), 'already_gone');
  const mine = await littlePens.page(t);
  assert.equal(mine.entries.find((e) => e.workId === page.workId)?.status, 'withdrawn');
});

test('terfi başvurusu: kurul görüşünden sonra geri çekilen başvuru sezon sınırına sayılır', async () => {
  const me = await account('basvuru-sinir');
  const season = await works.currentSeason();
  assert.ok(season);
  const craft = (await db.selectFrom('crafts').select('code').executeTakeFirstOrThrow()).code;
  const member = await account('kurul-sinir');
  const before = (await applications.page(me)).seasonLimitReached;
  assert.equal(before, false);
  const add = async (reviewed: boolean) => {
    const a = await db
      .insertInto('rank_applications')
      .values({
        account_id: me,
        craft_code: craft,
        target_rank: 'producer',
        season_id: season.season.id,
        resume_text: 'Özgeçmiş',
        status: 'withdrawn',
      })
      .returning('id')
      .executeTakeFirstOrThrow();
    if (reviewed)
      await db
        .insertInto('rank_application_reviews')
        .values({ application_id: a.id, reviewer_account_id: member, verdict: 'approve' })
        .execute();
  };
  cleanup.push(() => db.deleteFrom('rank_applications').where('account_id', '=', me).execute());
  await add(false);
  await add(false);
  await add(false);
  assert.equal((await applications.page(me)).seasonLimitReached, false);
  await add(true);
  await add(true);
  assert.equal((await applications.page(me)).seasonLimitReached, true);
});
