// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { after, test } from 'node:test';
import {
  DataOverview,
  GuardianApprovals,
  GuardianConsentPage,
  GuardianInviteState,
  GuardianPanel,
  SuspensionInfo,
} from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { Mailer, type Message } from '../../core/mailer';
import { hashPassword } from '../../core/secrets';
import { ReaderBase } from '../reader/reader-base';
import { AuthService } from './auth.service';
import { DataService } from './data.service';
import { GuardianService } from './guardian.service';

class CaptureMailer extends Mailer {
  sent: Message[] = [];
  async send(m: Message) {
    this.sent.push(m);
  }
  /** Son iletideki onay bağlantısının jetonu. */
  token() {
    const m = this.sent.at(-1)?.body.match(/veli-onayi\/([\w-]+)/);
    assert.ok(m, 'iletide bağlantı yok');
    return m[1] as string;
  }
}

const db = createDb(config.databaseUrl);
const mail = new CaptureMailer();
const auth = new AuthService(db, mail);
const guardian = new GuardianService(db, mail);
const data = new DataService(db, auth, guardian);
const base = new ReaderBase(db);
const PASSWORD = 'uzun-bir-sifre-123';
const created: string[] = [];

after(async () => {
  if (created.length) {
    const mine = await ids();
    await db.deleteFrom('data_requests').where('requested_by', 'in', mine).execute();
    await db.deleteFrom('data_requests').where('account_id', 'in', mine).execute();
    await db.deleteFrom('consents').where('granted_by_account_id', 'in', mine).execute();
    await db.deleteFrom('consents').where('account_id', 'in', mine).execute();
    await db.deleteFrom('guardian_links').where('guardian_account_id', 'in', mine).execute();
    await db.deleteFrom('accounts').where('email', 'in', created).execute();
  }
  await db.destroy();
});
const ids = async () =>
  (await db.selectFrom('accounts').select('id').where('email', 'in', created).execute()).map(
    (r) => r.id,
  );

const yearsAgo = (n: number) => {
  const d = new Date();
  d.setUTCFullYear(d.getUTCFullYear() - n);
  d.setUTCDate(d.getUTCDate() - 3);
  return d.toISOString().slice(0, 10);
};
/** Doğrudan veritabanına hesap açar; kayıt akışı auth.test.ts'te sınanır. */
async function account(
  age: number,
  status: 'active' | 'pending_guardian' | 'suspended',
  withProfile = true,
) {
  const email = `v-${randomUUID().slice(0, 8)}@sinama.qlm`;
  created.push(email);
  const a = await db
    .insertInto('accounts')
    .values({
      email,
      status,
      birth_date: yearsAgo(age),
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
      password_hash: await hashPassword(PASSWORD),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  if (withProfile)
    await db
      .insertInto('profiles')
      .values({
        account_id: a.id,
        pen_name: `s${randomUUID().slice(0, 8)}`,
        content_languages: ['tr'],
      })
      .execute();
  return { id: a.id, email };
}

const approve = {
  decision: 'approve',
  name: 'Ayşe Demir',
  declareGuardian: true,
  acceptPrivacy: true,
  acceptTerms: true,
  acceptContest: true,
} as const;

test('rumuzu olmayan çocuk önce profile, sonra veli adımına yönlenir', async () => {
  const child = await account(15, 'pending_guardian', false);
  assert.equal(await auth.nextStep(child.id), 'profile');
  await db
    .insertInto('profiles')
    .values({ account_id: child.id, pen_name: `s${randomUUID().slice(0, 8)}` })
    .execute();
  assert.equal(await auth.nextStep(child.id), 'guardian');
});

test('davet: kendi adresi reddedilir, yeni davet eskisini iptal eder, hatırlatma ve süre', async () => {
  const child = await account(15, 'pending_guardian');
  await assert.rejects(
    guardian.invite(child.id, { contact: child.email, relationship: 'mother' }),
    /aynı olamaz/,
  );
  await assert.rejects(
    guardian.invite(child.id, { contact: 'bu-bir-adres-degil', relationship: 'mother' }),
    /geçerli görünmüyor/,
  );
  const first = `veli-${randomUUID().slice(0, 6)}@sinama.qlm`;
  const s1 = GuardianInviteState.parse(
    await guardian.invite(child.id, { contact: first, relationship: 'mother' }),
  );
  assert.equal(s1.status, 'pending');
  assert.match(s1.maskedContact ?? '', /•/);
  assert.equal(await auth.nextStep(child.id), 'guardian_waiting');
  const oldToken = mail.token();
  // adres değişince eski bağlantı geçersiz olur
  await guardian.invite(child.id, {
    contact: `baska-${randomUUID().slice(0, 6)}@sinama.qlm`,
    relationship: 'father',
  });
  assert.equal((await guardian.consentPage(oldToken, null)).state, 'expired');
  // yeniden gönderme beklemeye bağlı
  await assert.rejects(guardian.resend(child.id), /saniye sonra/);
  await db
    .updateTable('guardian_links')
    .set({ last_sent_at: new Date(Date.now() - 120_000) })
    .where('child_account_id', '=', child.id)
    .where('status', '=', 'pending')
    .execute();
  const sent = mail.sent.length;
  await guardian.resend(child.id);
  assert.equal(mail.sent.length, sent + 1);

  // 3. gün hatırlatması bir kez gider
  await db
    .updateTable('guardian_links')
    .set({ requested_at: new Date(Date.now() - 4 * 86_400_000) })
    .where('child_account_id', '=', child.id)
    .where('status', '=', 'pending')
    .execute();
  await guardian.tick();
  assert.match(mail.sent.at(-1)?.body ?? '', /Hatırlatma/);
  const n = mail.sent.length;
  await guardian.tick();
  assert.equal(mail.sent.length, n);
  // süre dolunca "yeni davet" gerekir
  await db
    .updateTable('guardian_links')
    .set({ expires_at: new Date(Date.now() - 1000) })
    .where('child_account_id', '=', child.id)
    .where('status', '=', 'pending')
    .execute();
  assert.equal((await guardian.inviteState(child.id)).status, 'expired');
});

test('veli onayı: çocuk etkinleşir, onay bir kez kullanılır; çocuk kendi onayını veremez', async () => {
  const child = await account(15, 'pending_guardian');
  const parent = await account(40, 'active');
  await guardian.invite(child.id, { contact: parent.email, relationship: 'legal_guardian' });
  const token = mail.token();
  const page = GuardianConsentPage.parse(await guardian.consentPage(token, null));
  assert.equal(page.state, 'open');
  assert.equal(page.ageGroup, '14-17');
  assert.deepEqual(page.documents.map((d) => d.kind).sort(), [
    'contest_rules',
    'guardian_consent',
    'privacy_notice',
    'terms',
  ]);
  assert.equal((await guardian.consentPage('yok-boyle-bir-jeton', null)).state, 'used');
  await assert.rejects(guardian.decide(token, approve, child.id), /kendi hesabı/);
  // veli hesabı şartı (adult_account): hesapsız ya da başka hesapla onay verilmez
  assert.equal(page.method, 'adult_account');
  assert.equal(page.viewerAccount, 'anonymous');
  assert.match(page.maskedContact ?? '', /•/);
  await assert.rejects(guardian.decide(token, approve, null), /hesabıyla giriş/);
  const stranger = await account(40, 'active');
  assert.equal((await guardian.consentPage(token, stranger.id)).viewerAccount, 'other');
  await assert.rejects(guardian.decide(token, approve, stranger.id), /hesabıyla giriş/);
  assert.equal((await guardian.consentPage(token, parent.id)).viewerAccount, 'matches');
  assert.deepEqual(await guardian.decide(token, approve, parent.id), { decision: 'approved' });
  const acc = await db
    .selectFrom('accounts')
    .select('status')
    .where('id', '=', child.id)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'active');
  assert.equal(await auth.nextStep(child.id), 'home');
  const link = await db
    .selectFrom('guardian_links')
    .select(['guardian_name', 'status', 'guardian_account_id', 'verification_method'])
    .where('child_account_id', '=', child.id)
    .executeTakeFirstOrThrow();
  assert.equal(link.status, 'approved');
  assert.equal(link.guardian_account_id, parent.id);
  assert.equal(link.verification_method, 'adult_account');
  assert.ok(link.guardian_name?.startsWith('enc:'), 'veli adı şifreli saklanır');
  await assert.rejects(guardian.decide(token, approve, parent.id), /geçerli değil/);
  assert.equal((await guardian.consentPage(token, null)).state, 'used');
});

test('veli reddederse çocuk bilgilendirilir ve hesabı kapatabilir', async () => {
  const child = await account(15, 'pending_guardian');
  await guardian.invite(child.id, {
    contact: `veli-${randomUUID().slice(0, 6)}@sinama.qlm`,
    relationship: 'father',
  });
  await guardian.decide(mail.token(), { decision: 'reject' }, null);
  assert.equal((await guardian.inviteState(child.id)).status, 'rejected');
  await guardian.closeAfterRejection(child.id);
  const acc = await db
    .selectFrom('accounts')
    .select('status')
    .where('id', '=', child.id)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'closed');
});

test('veli paneli, onaylar ve onayı geri alma', async () => {
  const child = await account(15, 'pending_guardian');
  const parent = await account(40, 'active');
  await guardian.invite(child.id, { contact: parent.email, relationship: 'mother' });
  await guardian.decide(mail.token(), approve, parent.id);
  const panel = GuardianPanel.parse(await guardian.panel(parent.id));
  assert.equal(panel.children.length, 1);
  assert.equal(panel.children[0]?.ageGroup, '14-17');
  assert.equal(panel.children[0]?.status, 'active');
  const linkId = panel.children[0]?.linkId as string;
  // başka veli bu çocuğu göremez
  const stranger = await account(40, 'active');
  assert.equal((await guardian.panel(stranger.id)).children.length, 0);
  await assert.rejects(data.overview(stranger.id, linkId), /bulunamadı/);

  // bekleyen talep: ödülde ad ilanı; ad yazılmadan onaylanamaz
  const req = await db
    .insertInto('guardian_requests')
    .values({
      link_id: linkId,
      kind: 'public_name',
      due_at: new Date(Date.now() + 5 * 86_400_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  let ap = GuardianApprovals.parse(await guardian.approvals(parent.id));
  assert.equal(ap.requests.length, 1);
  assert.equal(ap.given.length, 1);
  await assert.rejects(
    guardian.decideRequest(parent.id, { requestId: req.id, decision: 'approve' }),
    /yazımını/,
  );
  await guardian.decideRequest(parent.id, {
    requestId: req.id,
    decision: 'approve',
    announceName: 'Defne Kaya',
  });
  ap = await guardian.approvals(parent.id);
  assert.equal(ap.requests.length, 0);
  // yanıt süresi geçen talep yanıtsız sayılır (izin yok)
  const late = await db
    .insertInto('guardian_requests')
    .values({ link_id: linkId, kind: 'anthology', due_at: new Date(Date.now() - 1000) })
    .returning('id')
    .executeTakeFirstOrThrow();
  assert.equal((await guardian.approvals(parent.id)).requests.length, 0);
  await assert.rejects(
    guardian.decideRequest(parent.id, { requestId: late.id, decision: 'approve' }),
    /yanıt süresi/,
  );

  // onayı geri al: çocuk veli adımına döner; eserlerin kaldırılması seçilirse talep düşer
  await guardian.revoke(parent.id, { type: 'link', id: linkId, works: 'remove' });
  const acc = await db
    .selectFrom('accounts')
    .select('status')
    .where('id', '=', child.id)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'pending_guardian');
  assert.equal(await auth.nextStep(child.id), 'guardian');
  const removal = await db
    .selectFrom('data_requests')
    .select('kind')
    .where('account_id', '=', child.id)
    .execute();
  assert.deepEqual(
    removal.map((r) => r.kind),
    ['work_removal'],
  );
  assert.equal((await guardian.panel(parent.id)).children.length, 0);
});

test('verilerim: şifreyle talep, tekrar engeli, vazgeçme; çocuk silme isteyemez', async () => {
  const adult = await account(30, 'active');
  await assert.rejects(
    data.request(adult.id, { kind: 'export', password: 'yanlis-sifre-0' }),
    /Şifre yanlış/,
  );
  await data.request(adult.id, { kind: 'export', password: PASSWORD });
  await assert.rejects(data.request(adult.id, { kind: 'export', password: PASSWORD }), /zaten var/);
  await data.request(adult.id, { kind: 'erase', worksChoice: 'keep_pen_name', password: PASSWORD });
  let ov = DataOverview.parse(await data.overview(adult.id));
  const erase = ov.requests.find((r) => r.kind === 'erase');
  assert.ok(erase?.canWithdraw);
  assert.equal(erase?.worksChoice, 'keep_pen_name');
  assert.ok(ov.holdings.includes('contact'));
  await data.withdraw(adult.id, erase?.id as string);
  ov = await data.overview(adult.id);
  assert.equal(ov.requests.find((r) => r.kind === 'erase')?.status, 'withdrawn');
  await assert.rejects(data.withdraw(adult.id, erase?.id as string), /vazgeçilemiyor/);

  const child = await account(15, 'active');
  const ovChild = await data.overview(child.id);
  assert.ok(ovChild.erasureByGuardianOnly);
  assert.ok(!ovChild.holdings.includes('real_name'));
  await assert.rejects(
    data.request(child.id, { kind: 'erase', worksChoice: 'remove', password: PASSWORD }),
    /velisi gönderir/,
  );
  await assert.rejects(data.revokeConsent(child.id, randomUUID()), /yalnızca veli/);
});

test('askı bilgisi: gerekçe, süre ve itiraz süresi', async () => {
  const acc = await account(30, 'suspended');
  const staff = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', 'serpil@ornek.qlm')
    .executeTakeFirstOrThrow();
  assert.equal((await data.suspension(acc.id)).cause, 'unknown');
  await db
    .insertInto('sanctions')
    .values({
      account_id: acc.id,
      kind: 'suspension',
      reason_code: 'fraud',
      note_to_account: 'Oy kampanyası nedeniyle hesabınız iki hafta askıya alındı.',
      imposed_by: staff.id,
      starts_at: new Date(Date.now() - 2 * 86_400_000),
      ends_at: new Date(Date.now() + 12 * 86_400_000),
    })
    .execute();
  const info = SuspensionInfo.parse(await data.suspension(acc.id));
  assert.match(info.reason ?? '', /iki hafta/);
  assert.ok(info.canAppeal);
  await db
    .updateTable('sanctions')
    .set({ starts_at: new Date(Date.now() - 30 * 86_400_000) })
    .where('account_id', '=', acc.id)
    .execute();
  assert.equal((await data.suspension(acc.id)).canAppeal, false);
  await assert.rejects(data.suspension((await account(30, 'active')).id), /askıda değil/);
  await db.deleteFrom('sanctions').where('account_id', '=', acc.id).execute();
});

test('mola: çocukta günlük sınır dolunca okuma kapanır, yetişkinde sınır yoktur', async () => {
  const child = await account(15, 'active');
  const adult = await account(30, 'active');
  const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul' }).format(new Date());
  const b = await base.readingBreak(child.id);
  assert.deepEqual([b.limited, b.limitMinutes], [false, 90]);
  await db
    .insertInto('reader_daily_activity')
    .values({ account_id: child.id, activity_date: day, active_seconds: 90 * 60 })
    .execute();
  assert.equal((await base.readingBreak(child.id)).limited, true);
  // veli daha kısa süre seçtiyse o geçerlidir
  await db
    .insertInto('notification_settings')
    .values({ account_id: adult.id, daily_read_minutes: 1 })
    .execute();
  await db
    .insertInto('reader_daily_activity')
    .values({ account_id: adult.id, activity_date: day, active_seconds: 5000 })
    .execute();
  assert.equal((await base.readingBreak(adult.id)).limited, false);
  assert.equal((await base.readingBreak(null)).limited, false);
});

// ---------------------------------------------------------------- Dilim 6 güvenlik gözden geçirmesi
test('davet sınırı: yeniden gönderme de saatlik sınıra sayılır', async () => {
  const child = await account(15, 'pending_guardian');
  await guardian.invite(child.id, {
    contact: `veli-${randomUUID().slice(0, 6)}@sinama.qlm`,
    relationship: 'mother',
  });
  const back = async () =>
    db
      .updateTable('guardian_links')
      .set({ last_sent_at: new Date(Date.now() - 120_000) })
      .where('child_account_id', '=', child.id)
      .execute();
  for (let i = 1; i < 5; i++) {
    await back();
    await guardian.resend(child.id);
  }
  await back();
  await assert.rejects(guardian.resend(child.id), /çok fazla davet/);
  await assert.rejects(
    guardian.invite(child.id, {
      contact: `baska-${randomUUID().slice(0, 6)}@sinama.qlm`,
      relationship: 'mother',
    }),
    /çok fazla davet/,
  );
});

test('davet: eşzamanlı iki davette tek bekleyen bağlantı kalır, sunucu hatası olmaz', async () => {
  const child = await account(15, 'pending_guardian');
  const results = await Promise.allSettled(
    [1, 2, 3].map((i) =>
      guardian.invite(child.id, {
        contact: `es-${i}-${randomUUID().slice(0, 6)}@sinama.qlm`,
        relationship: 'father',
      }),
    ),
  );
  for (const r of results) if (r.status === 'rejected') assert.fail(String(r.reason));
  const pending = await db
    .selectFrom('guardian_links')
    .select('id')
    .where('child_account_id', '=', child.id)
    .where('status', '=', 'pending')
    .execute();
  assert.equal(pending.length, 1);
});

test('davet: çocuk hesabına ait adres veli olamaz', async () => {
  const child = await account(15, 'pending_guardian');
  const other = await account(16, 'active');
  await assert.rejects(
    guardian.invite(child.id, { contact: other.email, relationship: 'mother' }),
    /çocuk hesabına ait/,
  );
});

test('onay: kapanmış çocuk hesabı onayla açılmaz; kararla saklanan jeton silinir', async () => {
  const child = await account(15, 'pending_guardian');
  const parent = await account(40, 'active');
  await guardian.invite(child.id, { contact: parent.email, relationship: 'mother' });
  const token = mail.token();
  await db.updateTable('accounts').set({ status: 'closed' }).where('id', '=', child.id).execute();
  await assert.rejects(guardian.decide(token, approve, parent.id), /geçerli değil/);
  const l = await db
    .selectFrom('guardian_links')
    .select(['status'])
    .where('child_account_id', '=', child.id)
    .executeTakeFirstOrThrow();
  assert.equal(l.status, 'pending');

  const child2 = await account(15, 'pending_guardian');
  await guardian.invite(child2.id, { contact: parent.email, relationship: 'mother' });
  await guardian.decide(mail.token(), approve, parent.id);
  const l2 = await db
    .selectFrom('guardian_links')
    .select(['token_enc'])
    .where('child_account_id', '=', child2.id)
    .executeTakeFirstOrThrow();
  assert.equal(l2.token_enc, null);
});

test('veli: hesap açılış onayları tek tek geri alınamaz, bozuk talep kimliği 404', async () => {
  const child = await account(15, 'pending_guardian');
  const parent = await account(40, 'active');
  await guardian.invite(child.id, { contact: parent.email, relationship: 'mother' });
  await guardian.decide(mail.token(), approve, parent.id);
  const c = await db
    .selectFrom('consents')
    .select('id')
    .where('account_id', '=', child.id)
    .where('granted_by_account_id', '=', parent.id)
    .executeTakeFirstOrThrow();
  await assert.rejects(
    guardian.revoke(parent.id, { type: 'consent', id: c.id, works: 'keep' }),
    /bulunamadı/,
  );
  await assert.rejects(
    guardian.decideRequest(parent.id, { requestId: 'yok', decision: 'approve' }),
    /bulunamadı/,
  );
  await assert.rejects(
    guardian.decideRequest(parent.id, { requestId: 'terms.x.y', decision: 'approve' }),
    /bulunamadı/,
  );
  // aynı talebe ikinci yanıt işlenmez
  const linkId = (await guardian.panel(parent.id)).children[0]?.linkId as string;
  const req = await db
    .insertInto('guardian_requests')
    .values({ link_id: linkId, kind: 'anthology', due_at: new Date(Date.now() + 86_400_000) })
    .returning('id')
    .executeTakeFirstOrThrow();
  const both = await Promise.allSettled([
    guardian.decideRequest(parent.id, { requestId: req.id, decision: 'approve' }),
    guardian.decideRequest(parent.id, { requestId: req.id, decision: 'approve' }),
  ]);
  assert.equal(both.filter((r) => r.status === 'fulfilled').length, 1);
  const lic = await db
    .selectFrom('consents')
    .innerJoin('legal_documents', 'legal_documents.id', 'consents.document_id')
    .select('consents.id')
    .where('consents.account_id', '=', child.id)
    .where('legal_documents.kind', '=', 'anthology_license')
    .execute();
  assert.ok(lic.length <= 1);
  await db.deleteFrom('guardian_requests').where('link_id', '=', linkId).execute();
});

test('silme talebi: velinin istediği silmeden çocuk vazgeçemez, veli vazgeçebilir', async () => {
  const child = await account(15, 'pending_guardian');
  const parent = await account(40, 'active');
  await guardian.invite(child.id, { contact: parent.email, relationship: 'father' });
  await guardian.decide(mail.token(), approve, parent.id);
  const linkId = (await guardian.panel(parent.id)).children[0]?.linkId as string;
  await data.request(parent.id, {
    kind: 'erase',
    worksChoice: 'remove',
    password: PASSWORD,
    childLinkId: linkId,
  });
  const childView = await data.overview(child.id);
  const erase = childView.requests.find((r) => r.kind === 'erase');
  assert.ok(erase);
  assert.equal(erase.canWithdraw, false);
  await assert.rejects(data.withdraw(child.id, erase.id), /bulunamadı/);
  assert.ok(
    (await data.overview(parent.id, linkId)).requests.find((r) => r.kind === 'erase')?.canWithdraw,
  );
  await data.withdraw(parent.id, erase.id);
});

test('mola: hesabın saat dilimini değiştirmek sınırı sıfırlamaz', async () => {
  const child = await account(15, 'active');
  const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul' }).format(new Date());
  await db
    .insertInto('reader_daily_activity')
    .values({ account_id: child.id, activity_date: day, active_seconds: 90 * 60 })
    .execute();
  assert.equal((await base.readingBreak(child.id)).limited, true);
  for (const tz of ['Pacific/Kiritimati', 'Pacific/Pago_Pago']) {
    await db.updateTable('accounts').set({ timezone: tz }).where('id', '=', child.id).execute();
    assert.equal((await base.readingBreak(child.id)).limited, true, tz);
  }
});

test('bağlantı yöntemi (contact_link) olan bölgede hesapsız onay sürer', async () => {
  await db
    .updateTable('regions')
    .set({ guardian_verification: 'contact_link' })
    .where('code', '=', 'TR')
    .execute();
  try {
    const child = await account(15, 'pending_guardian');
    await guardian.invite(child.id, {
      contact: `veli-${randomUUID().slice(0, 6)}@sinama.qlm`,
      relationship: 'mother',
    });
    const token = mail.token();
    assert.equal((await guardian.consentPage(token, null)).method, 'contact_link');
    assert.deepEqual(await guardian.decide(token, approve, null), { decision: 'approved' });
  } finally {
    await db
      .updateTable('regions')
      .set({ guardian_verification: 'adult_account' })
      .where('code', '=', 'TR')
      .execute();
  }
});
