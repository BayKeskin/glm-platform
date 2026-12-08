// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { after, test } from 'node:test';
import {
  AccountSettings,
  LoginResponse,
  NotificationSettings,
  PendingConsents,
  type RegisterBody,
  RegisterResponse,
} from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { Mailer, type Message } from '../../core/mailer';
import { sha256 } from '../../core/secrets';
import { reencryptFields } from '../../scripts/reencrypt';
import { NotifyService } from '../notify/notify.service';
import { AuthService } from './auth.service';
import { ProfileService } from './profile.service';

class CaptureMailer extends Mailer {
  sent: Message[] = [];
  async send(m: Message) {
    this.sent.push(m);
  }
  /** Son iletideki 6 haneli kod. */
  code() {
    const m = this.sent.at(-1)?.body.match(/\b(\d{6})\b/);
    assert.ok(m, 'iletide kod yok');
    return m[1] as string;
  }
}

const db = createDb(config.databaseUrl);
const mail = new CaptureMailer();
const auth = new AuthService(db, mail);
const profile = new ProfileService(db, auth);
const notify = new NotifyService(db);
const created: string[] = [];
const DEV = 'qlm-deneme-2027';
const device = () => `cihaz-${randomUUID()}`;

const startedAt = new Date();
after(async () => {
  // Örnek görevli hesaba giriş kodları saatlik sınıra sayılır; sınamanın açtıkları temizlenir.
  await db
    .deleteFrom('account_verifications')
    .where('target', '=', 'serpil@ornek.qlm')
    .where('created_at', '>=', startedAt)
    .execute();
  if (created.length) await db.deleteFrom('accounts').where('email', 'in', created).execute();
  await db.destroy();
});

const yearsAgo = (n: number) => {
  const d = new Date();
  d.setUTCFullYear(d.getUTCFullYear() - n);
  d.setUTCDate(d.getUTCDate() - 3);
  return d.toISOString().slice(0, 10);
};
const base = (over: Partial<RegisterBody> = {}): RegisterBody => {
  const email = `t-${randomUUID().slice(0, 8)}@sinama.qlm`;
  created.push(email);
  return {
    birthDate: yearsAgo(30),
    channel: 'email',
    address: email,
    password: 'uzun-bir-sifre-123',
    regionCode: 'TR',
    uiLanguage: 'tr',
    ...over,
  };
};
const verifyOk = async (r: Extract<RegisterResponse, { next: 'verify' }>, dk: string) =>
  auth.verify({ challengeId: r.challengeId, code: mail.code(), deviceKey: dk }, null, null);

test('10-13 yaş ve altı hesap açamaz; doğum tarihi saklanmaz', async () => {
  const b = base({ birthDate: yearsAgo(12) });
  const r = RegisterResponse.parse(await auth.register(b));
  assert.equal(r.next, 'age_block');
  const row = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', b.address)
    .executeTakeFirst();
  assert.equal(row, undefined);
});

test('kapalı ülkede kayıt alınmaz, haber verme kaydı tutulur', async () => {
  assert.equal((await auth.register(base({ regionCode: 'ZZ' }))).next, 'region_closed');
  const mailAddr = `bekle-${randomUUID().slice(0, 6)}@sinama.qlm`;
  await auth.waitlist('de', mailAddr);
  await auth.waitlist('DE', mailAddr);
  const n = await db
    .selectFrom('region_waitlist')
    .select('id')
    .where('email', '=', mailAddr)
    .execute();
  assert.equal(n.length, 1);
  await db.deleteFrom('region_waitlist').where('email', '=', mailAddr).execute();
});

test('yetişkin kaydı: doğrulama, profil, sözleşme, etkinleşme', async () => {
  const dk = device();
  const b = base();
  const r = RegisterResponse.parse(await auth.register(b));
  assert.equal(r.next, 'verify');
  if (r.next !== 'verify') return;
  assert.match(r.maskedTarget, /•/);
  assert.ok(!r.maskedTarget.includes(b.address));
  const v = await verifyOk(r, dk);
  assert.equal(v.next, 'profile');
  assert.ok(v.sessionToken);
  const acc = await db
    .selectFrom('accounts')
    .select(['id', 'status'])
    .where('email', '=', b.address)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'pending_verification');

  // sözleşme rumuzdan önce onaylanamaz
  const docs = PendingConsents.parse(await profile.pendingConsents(acc.id));
  assert.equal(docs.documents.length, 2);
  await assert.rejects(
    profile.consent(acc.id, { documentIds: docs.documents.map((d) => d.id), announcements: true }),
    /Önce profil/,
  );

  const pen = `sin${randomUUID().slice(0, 6)}`;
  await profile.saveProfile(acc.id, {
    penName: pen,
    contentLanguages: ['tr'],
    interestGenres: ['poem'],
    showRealName: true,
    realName: 'Deniz Kaya',
  });
  assert.equal(await auth.nextStep(acc.id), 'terms');
  // iki metnin ikisi de gerekir
  await assert.rejects(
    profile.consent(acc.id, {
      documentIds: [docs.documents[0]?.id as string],
      announcements: false,
    }),
    /ikisini de/,
  );
  const done = await profile.consent(acc.id, {
    documentIds: docs.documents.map((d) => d.id),
    announcements: true,
  });
  assert.equal(done.next, 'home');

  const s = AccountSettings.parse(await profile.settings(acc.id, null));
  assert.equal(s.status, 'active');
  assert.equal(s.penName, pen);
  assert.equal(s.realName, 'Deniz Kaya');
  assert.ok(s.email?.includes('•'));
  const n = NotificationSettings.parse(await notify.settings(acc.id));
  assert.equal(n.kinds.find((k) => k.kind === 'announcement')?.email, true);
});

test('14-17 yaş: doğrulamadan sonra veli adımı; gerçek ad saklanmaz', async () => {
  const dk = device();
  const b = base({ birthDate: yearsAgo(15) });
  const r = await auth.register(b);
  if (r.next !== 'verify') return assert.fail('doğrulama bekleniyordu');
  const v = await verifyOk(r, dk);
  // Rumuz önce kurulur (H-07 çocuğun rumuzunu gösterir), sonra veli adımı.
  assert.equal(v.next, 'profile');
  const acc = await db
    .selectFrom('accounts')
    .select(['id', 'status'])
    .where('email', '=', b.address)
    .executeTakeFirstOrThrow();
  assert.equal(acc.status, 'pending_guardian');
  // veli onayı olmadan sözleşme onaylanamaz (hesap bu adıma hazır değil)
  await assert.rejects(
    profile.consent(acc.id, { documentIds: [randomUUID()], announcements: false }),
    /hazır değil/,
  );
});

test('yanlış kod: kalan hak yazılır, beşinci hatada kod iptal olur, yeniden gönderme beklemeye bağlı', async () => {
  const r = await auth.register(base());
  if (r.next !== 'verify') return assert.fail();
  const bad = { challengeId: r.challengeId, code: '000000', deviceKey: device() };
  await assert.rejects(auth.verify(bad, null, null), /4 deneme hakkınız/);
  for (let i = 0; i < 3; i++) await assert.rejects(auth.verify(bad, null, null), /deneme hakkınız/);
  await assert.rejects(auth.verify(bad, null, null), /iptal edildi/);
  await assert.rejects(auth.verify({ ...bad, code: mail.code() }, null, null), /iptal edildi/);
  await assert.rejects(auth.resend(r.challengeId), /saniye beklemeniz/);
});

test('kayıtlı adres: aynı yanıt biçimi, adrese bilgi iletisi, hesap açığa çıkmaz', async () => {
  const b = base();
  const first = await auth.register(b);
  if (first.next !== 'verify') return assert.fail();
  const v = await verifyOk(first, device());
  assert.ok(v.sessionToken);
  const before = mail.sent.length;
  const again = RegisterResponse.parse(
    await auth.register({ ...b, password: 'baska-bir-sifre-987' }),
  );
  assert.equal(again.next, 'verify');
  assert.match(mail.sent[before]?.body ?? '', /zaten bir hesap/);
  if (again.next !== 'verify') return;
  // doğru kod kimseye gitmediği için doğrulanamaz; yanıt gerçek kayıttaki gibi kalan hakkı söyler
  await assert.rejects(
    auth.verify(
      { challengeId: again.challengeId, code: '123456', deviceKey: device() },
      null,
      null,
    ),
    /4 deneme hakkınız/,
  );
});

test('giriş: yeni cihazda kod, tanıdık cihazda doğrudan; hatalı denemede bekleme', async () => {
  const dk = device();
  const b = base();
  const r = await auth.register(b);
  if (r.next !== 'verify') return assert.fail();
  await verifyOk(r, dk);
  const acc = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', b.address)
    .executeTakeFirstOrThrow();
  await profile.saveProfile(acc.id, {
    penName: `giris${randomUUID().slice(0, 6)}`,
    contentLanguages: ['tr'],
    interestGenres: [],
    showRealName: false,
    realName: null,
  });
  const docs = await profile.pendingConsents(acc.id);
  await profile.consent(acc.id, {
    documentIds: docs.documents.map((d) => d.id),
    announcements: false,
  });

  const ok = LoginResponse.parse(
    await auth.login(
      { identifier: b.address.toUpperCase(), password: b.password, deviceKey: dk },
      'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0',
    ),
  );
  assert.equal(ok.result, 'ok');

  const other = device();
  const c = LoginResponse.parse(
    await auth.login({ identifier: b.address, password: b.password, deviceKey: other }, null),
  );
  assert.equal(c.result, 'code');
  if (c.result !== 'code') return;
  assert.equal(c.reason, 'new_device');
  const v = await auth.verify(
    { challengeId: c.challengeId, code: mail.code(), deviceKey: other },
    null,
    null,
  );
  assert.equal(v.next, 'home');
  const again = LoginResponse.parse(
    await auth.login({ identifier: b.address, password: b.password, deviceKey: other }, null),
  );
  assert.equal(again.result, 'ok'); // cihaz artık tanınıyor

  const wrong = { identifier: b.address, password: 'yanlis-sifre-000', deviceKey: other };
  for (let i = 0; i < 5; i++) await assert.rejects(auth.login(wrong, null), /hatalı/);
  await assert.rejects(auth.login(wrong, null), /sonra yeniden deneyin/);
  // bekleme sürecinde doğru şifre de kabul edilmez
  await assert.rejects(
    auth.login({ ...wrong, password: b.password }, null),
    /sonra yeniden deneyin/,
  );
});

test('giriş: görevli hesapta her girişte ikinci adım kodu; hatalı kimlikte genel ileti', async () => {
  const dk = device();
  const r = LoginResponse.parse(
    await auth.login({ identifier: 'serpil@ornek.qlm', password: DEV, deviceKey: dk }, null),
  );
  assert.equal(r.result, 'code');
  if (r.result === 'code') assert.equal(r.reason, 'second_step');
  const ghost = `yok-${randomUUID().slice(0, 6)}@sinama.qlm`;
  await assert.rejects(
    auth.login({ identifier: ghost, password: 'herhangi-bir-sey', deviceKey: dk }, null),
    (e: Error & { getResponse(): { code: string; message: string } }) => {
      return (
        e.getResponse().code === 'bad_credentials' &&
        /E-posta, telefon ya da şifre hatalı/.test(e.getResponse().message)
      );
    },
  );
});

test('şifre sıfırlama: her durumda sessiz, bağlantı tek kullanımlık, oturumlar kapanır', async () => {
  const dk = device();
  const b = base();
  const r = await auth.register(b);
  if (r.next !== 'verify') return assert.fail();
  const v = await verifyOk(r, dk);
  const before = mail.sent.length;
  await auth.requestPasswordReset(`yok-${randomUUID().slice(0, 6)}@sinama.qlm`); // kayıtsız: hata yok, ileti yok
  assert.equal(mail.sent.length, before);
  await auth.requestPasswordReset(b.address);
  const token = mail.sent.at(-1)?.body.match(/bag=([\w-]+)/)?.[1];
  assert.ok(token);
  await auth.confirmPasswordReset(token, 'yepyeni-sifre-2027');
  await assert.rejects(auth.confirmPasswordReset(token, 'yepyeni-sifre-2028'), /süresi doldu/);
  const live = await db
    .selectFrom('sessions')
    .select('id')
    .where('revoked_at', 'is', null)
    .where('token_hash', '=', sha256(v.sessionToken as string))
    .execute();
  assert.equal(live.length, 0);
  const l = LoginResponse.parse(
    await auth.login(
      { identifier: b.address, password: 'yepyeni-sifre-2027', deviceKey: dk },
      null,
    ),
  );
  assert.equal(l.result, 'ok');
});

test('rumuz: alınmışsa öneri, uygunsuzsa ret; sezon içinde yarışan eseri olan değiştiremez', async () => {
  const taken = await profile.checkPenName('Serpil', null);
  assert.equal(taken.reason, 'taken'); // büyük-küçük harf duyarsız
  assert.ok(taken.suggestions.length > 0 && taken.suggestions.every((s) => s.length <= 24));
  assert.equal((await profile.checkPenName('ab', null)).reason, 'length');
  assert.equal((await profile.checkPenName('merhaba dünya', null)).reason, 'chars');
  assert.equal((await profile.checkPenName('benimqlmadim', null)).reason, 'blocked');
  assert.equal((await profile.checkPenName('Çınar_27', null)).available, true);

  const w = await db
    .selectFrom('works')
    .innerJoin('profiles', 'profiles.account_id', 'works.author_account_id')
    .select(['works.author_account_id as id', 'profiles.pen_name'])
    .where('works.season_id', 'is not', null)
    .where('works.is_noncompeting', '=', false)
    .where('works.status', 'in', ['active', 'draft', 'completed'])
    .executeTakeFirstOrThrow();
  const s = await profile.settings(w.id, null);
  assert.equal(s.penNameLock?.reason, 'season');
  await assert.rejects(
    profile.saveProfile(w.id, {
      penName: `yeni${randomUUID().slice(0, 6)}`,
      contentLanguages: ['tr'],
      interestGenres: [],
      showRealName: false,
      realName: null,
    }),
    /Sezon içinde yarışan/,
  );
});

test('bildirim: kapatılamayan türün uygulama içi kanalı hep açık; çocukta sessiz saatler dolu', async () => {
  const ahmet = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', 'ahmet@ornek.qlm')
    .executeTakeFirstOrThrow();
  const cur = await notify.settings(ahmet.id);
  const kinds = cur.kinds.map((k) =>
    k.kind === 'decision' ? { ...k, inApp: false, email: false } : k,
  );
  await notify.save(ahmet.id, { kinds, quietFrom: '23:00', quietTo: '07:30', dailyPushLimit: 3 });
  const after = NotificationSettings.parse(await notify.settings(ahmet.id));
  const d = after.kinds.find((k) => k.kind === 'decision');
  assert.equal(d?.inApp, true);
  assert.equal(d?.locked, true);
  assert.equal(d?.email, false);
  assert.equal(after.quietFrom, '23:00');
  assert.equal(after.dailyPushLimit, 3);
  await db.deleteFrom('notification_settings').where('account_id', '=', ahmet.id).execute();
  await db.deleteFrom('notification_preferences').where('account_id', '=', ahmet.id).execute();

  // çocuk hesabı: kayıtlı değer yokken varsayılan sessiz saatler
  const kid = await db
    .selectFrom('accounts')
    .select('id')
    .where('birth_date', '>', new Date(Date.now() - 18 * 365 * 86_400_000) as never)
    .where('status', '=', 'active')
    .executeTakeFirst();
  if (kid) assert.ok((await notify.settings(kid.id)).quietFrom);
});

// ---------------------------------------------------------------- güvenlik gözden geçirmesi

test('giriş beklemesi telefonun yazım biçimiyle atlatılamaz', async () => {
  const n = `5${String(Math.floor(Math.random() * 1e9)).padStart(9, '0')}`;
  const formats = [
    `0${n}`,
    `+90${n}`,
    n,
    `0 ${n.slice(0, 3)} ${n.slice(3)}`,
    `(${n.slice(0, 3)})${n.slice(3)}`,
  ];
  const dk = device();
  for (const f of formats)
    await assert.rejects(
      auth.login({ identifier: f, password: 'yanlis-sifre-000', deviceKey: dk }, null),
      /hatalı/,
    );
  await assert.rejects(
    auth.login(
      { identifier: `${n.slice(0, 3)}-${n.slice(3)}`, password: 'x', deviceKey: dk },
      null,
    ),
    /sonra yeniden deneyin/,
  );
});

test('eşzamanlı yanlış kodlar beş deneme hakkını aşamaz; kod tek kullanımlık', async () => {
  const r = await auth.register(base());
  if (r.next !== 'verify') return assert.fail();
  const code = mail.code();
  const wrongCode = code === '000000' ? '111111' : '000000';
  await Promise.allSettled(
    Array.from({ length: 20 }, () =>
      auth.verify({ challengeId: r.challengeId, code: wrongCode, deviceKey: device() }, null, null),
    ),
  );
  const row = await db
    .selectFrom('account_verifications')
    .select('attempts')
    .where('id', '=', r.challengeId)
    .executeTakeFirstOrThrow();
  assert.ok(row.attempts <= 5);
  await assert.rejects(
    auth.verify({ challengeId: r.challengeId, code, deviceKey: device() }, null, null),
    /iptal edildi/,
  );

  const r2 = await auth.register(base());
  if (r2.next !== 'verify') return assert.fail();
  const ok = { challengeId: r2.challengeId, code: mail.code(), deviceKey: device() };
  const results = await Promise.allSettled([1, 2, 3].map(() => auth.verify(ok, null, null)));
  assert.equal(results.filter((x) => x.status === 'fulfilled').length, 1);
});

test('kayıtlı adreste yeniden gönderme gerçek kod göndermez; adrese saatlik kod sınırı', async () => {
  const b = base();
  const first = await auth.register(b);
  if (first.next !== 'verify') return assert.fail();
  await verifyOk(first, device());
  const decoy = await auth.register(b);
  if (decoy.next !== 'verify') return assert.fail();
  await db
    .updateTable('account_verifications')
    .set({ created_at: new Date(Date.now() - 120_000) })
    .where('id', '=', decoy.challengeId)
    .execute();
  const before = mail.sent.length;
  await auth.resend(decoy.challengeId);
  assert.equal(mail.sent.length, before);

  // Yeni adres: ilk kayıt ve dört yineleme sınırı doldurur, altıncısı bekletilir.
  const n = base();
  for (let i = 0; i < 5; i++) assert.equal((await auth.register(n)).next, 'verify');
  await assert.rejects(auth.register(n), /bir saat sonra/i);
});

test('şifre değiştirmede geçerli şifre tahmini beklemeye bağlı', async () => {
  const b = base();
  const r = await auth.register(b);
  if (r.next !== 'verify') return assert.fail();
  await verifyOk(r, device());
  const acc = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', b.address)
    .executeTakeFirstOrThrow();
  const wrong = { current: 'yanlis-sifre-000', next: 'yeni-bir-sifre-456' };
  for (let i = 0; i < 5; i++)
    await assert.rejects(profile.changePassword(acc.id, null, wrong), /yanlış/);
  await assert.rejects(
    profile.changePassword(acc.id, null, { ...wrong, current: b.password }),
    /sonra yeniden deneyin/,
  );
});

test('iletişim adresi değişikliği geçerli şifre ister', async () => {
  const b = base();
  const r = await auth.register(b);
  if (r.next !== 'verify') return assert.fail();
  await verifyOk(r, device());
  const acc = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', b.address)
    .executeTakeFirstOrThrow();
  const target = `t-${randomUUID().slice(0, 8)}@sinama.qlm`;
  created.push(target);
  const before = mail.sent.length;
  await assert.rejects(
    profile.changeContact(acc.id, { channel: 'email', address: target, password: 'yanlis-000' }),
    /şifre yanlış/i,
  );
  assert.equal(mail.sent.length, before);
  const c = await profile.changeContact(acc.id, {
    channel: 'email',
    address: target,
    password: b.password,
  });
  assert.ok(c.challengeId);
  assert.equal(mail.sent.at(-1)?.to, target);
});

test('gerçek ad veritabanında şifreli durur; eski düz metin yeniden şifrelenir', async () => {
  const b = base();
  const r = await auth.register(b);
  if (r.next !== 'verify') return assert.fail();
  await verifyOk(r, device());
  const acc = await db
    .selectFrom('accounts')
    .select('id')
    .where('email', '=', b.address)
    .executeTakeFirstOrThrow();
  await profile.saveProfile(acc.id, {
    penName: `ad_${randomUUID().slice(0, 8)}`,
    contentLanguages: ['tr'],
    interestGenres: [],
    showRealName: true,
    realName: 'Deniz Kaya',
  });
  const row = await db
    .selectFrom('profiles')
    .select('real_name')
    .where('account_id', '=', acc.id)
    .executeTakeFirstOrThrow();
  assert.match(row.real_name ?? '', /^enc:/);
  assert.equal((await profile.settings(acc.id, null)).realName, 'Deniz Kaya');

  // Göç öncesinden kalmış düz metin: okunur, betik şifreler.
  await db
    .updateTable('profiles')
    .set({ real_name: 'Deniz Kaya' })
    .where('account_id', '=', acc.id)
    .execute();
  assert.equal((await profile.settings(acc.id, null)).realName, 'Deniz Kaya');
  assert.ok((await reencryptFields(db)) >= 1);
  const after = await db
    .selectFrom('profiles')
    .select('real_name')
    .where('account_id', '=', acc.id)
    .executeTakeFirstOrThrow();
  assert.match(after.real_name ?? '', /^enc:/);
});
