// Dilim 8 güvenlik gözden geçirmesi sınamaları. Tohumlanmış geliştirme veritabanı ister.
// Sınama kendi hesaplarını ve 2098 sezonunu açar, siler.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { AuditService } from '../ranking/audit.service';
import { ListService } from '../ranking/list.service';
import { RolesService } from '../roles/roles.service';
import { AdminBase } from './admin-base';
import { SeasonService } from './season.service';
import { ThemeService } from './theme.service';

const db = createDb(config.databaseUrl);
const base = new AdminBase(db);
const seasons = new SeasonService(base, db);
const themes = new ThemeService(base, db);
const roles = new RolesService(base, db);
const audit = new AuditService(base, new ListService(base, db), db);

const made: string[] = [];
let n = 0;
let seasonId = '';
const listIds: string[] = [];
const flagIds: string[] = [];

async function account(pen: string, birth = '1985-01-01') {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `g8-${pen}-${n}-${Date.now()}@ornek.qlm`,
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
      pen_name: `g8${pen}${n}${Date.now() % 100000}`,
      content_languages: ['tr'],
    })
    .execute();
  made.push(a.id);
  return a.id;
}
const pen = async (id: string) =>
  (
    await db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', id)
      .executeTakeFirstOrThrow()
  ).pen_name;
const give = (a: string, r: string, specialties: string[] = []) =>
  sql`INSERT INTO staff_roles (account_id, role, specialties) VALUES (${a}, ${r}::staff_role, ${specialties})`.execute(
    db,
  );
const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException) {
      const r = e.getResponse() as { code?: string };
      return e.getStatus() === 404 ? 'not_found' : (r.code ?? 'forbidden');
    }
    throw e;
  }
  return 'ok';
};
const setStatus = (status: string) =>
  db
    .updateTable('seasons')
    .set({ status: status as 'draft' })
    .where('id', '=', seasonId)
    .execute();

let coord: string;
let coord2: string;
let ustad: string;
let officer: string;
let theo: string;

before(async () => {
  coord = await account('koord');
  coord2 = await account('koord2');
  ustad = await account('ustad');
  officer = await account('veri');
  theo = await account('ilmi');
  await give(coord, 'coordinator');
  await give(coord2, 'coordinator');
  await give(ustad, 'ustad');
  await give(officer, 'data_officer');
  await give(theo, 'board_member', ['theology']);
  await db.deleteFrom('seasons').where('season_year', '=', 2098).execute();
  const s = await seasons.create(coord, {
    year: 2098,
    name: { tr: 'Güvenlik 2098' },
    appealDays: 7,
    dates: {
      announceAt: null,
      writingStartsAt: '2098-02-01T00:00:00+03:00',
      writingEndsAt: '2098-04-30T23:59:59+03:00',
      completionEndsAt: '2098-05-15T23:59:59+03:00',
      readingEndsAt: '2098-06-30T23:59:59+03:00',
      judgingEndsAt: '2098-07-31T23:59:59+03:00',
      resultsAt: '2098-08-15T12:00:00+03:00',
    },
  });
  seasonId = s.id;
});

after(async () => {
  if (listIds.length) await db.deleteFrom('daily_lists').where('id', 'in', listIds).execute();
  if (flagIds.length) await db.deleteFrom('fraud_flags').where('id', 'in', flagIds).execute();
  await db.deleteFrom('staff_roles').where('account_id', 'in', made).execute();
  await db.deleteFrom('works').where('author_account_id', 'in', made).execute();
  await db.deleteFrom('seasons').where('season_year', 'in', [2097, 2098]).execute();
  await db.deleteFrom('sessions').where('account_id', 'in', made).execute();
  await db.deleteFrom('accounts').where('id', 'in', made).execute();
  await db.destroy();
});

test('dönem geçişi: çift tıklama sezonu iki dönem ilerletemez', async () => {
  await setStatus('completion');
  const res = await Promise.all([
    code(seasons.advance(coord, seasonId, { confirm: true, from: 'completion' })),
    code(seasons.advance(coord, seasonId, { confirm: true, from: 'completion' })),
  ]);
  assert.deepEqual(res.sort(), ['ok', 'stale_state']);
  const s = await db
    .selectFrom('seasons')
    .select('status')
    .where('id', '=', seasonId)
    .executeTakeFirstOrThrow();
  assert.equal(s.status, 'reading', 'yalnızca bir dönem ilerledi');
  // Ekranda eski dönemi gören istek de geçirmez
  assert.equal(
    await code(seasons.advance(coord, seasonId, { confirm: true, from: 'completion' })),
    'stale_state',
  );
});

test('süre uzatma: eşzamanlı iki onay tarihleri iki kez kaydırmaz; geçmiş dönem uzatılmaz', async () => {
  await setStatus('writing');
  const before1 = await db
    .selectFrom('seasons')
    .select(['writing_ends_at', 'completion_ends_at'])
    .where('id', '=', seasonId)
    .executeTakeFirstOrThrow();
  await seasons.extend(coord, seasonId, {
    field: 'writing_ends_at',
    newValue: '2098-05-07T23:59:59+03:00',
    reason: 'Kesinti nedeniyle bir hafta.',
  });
  // Bekleyen varken ikinci öneri olmaz (veritabanı da engeller)
  assert.equal(
    await code(
      seasons.extend(coord2, seasonId, {
        field: 'writing_ends_at',
        newValue: '2098-05-10T23:59:59+03:00',
        reason: 'İkinci öneri.',
      }),
    ),
    'conflict',
  );
  await assert.rejects(
    db
      .insertInto('season_extensions')
      .values({
        season_id: seasonId,
        field: 'writing_ends_at',
        old_value: new Date('2098-04-30T23:59:59+03:00'),
        new_value: new Date('2098-05-20T23:59:59+03:00'),
        reason: 'Doğrudan ikinci bekleyen.',
        proposed_by: coord2,
      })
      .execute(),
    /season_extensions_one_pending_idx/,
  );
  const ext = await db
    .selectFrom('season_extensions')
    .select('id')
    .where('season_id', '=', seasonId)
    .where('status', '=', 'pending')
    .executeTakeFirstOrThrow();
  const res = await Promise.all([
    code(seasons.approveExtension(coord2, ext.id)),
    code(seasons.approveExtension(ustad, ext.id)),
  ]);
  assert.deepEqual(res.sort(), ['not_found', 'ok']);
  const after1 = await db
    .selectFrom('seasons')
    .select(['writing_ends_at', 'completion_ends_at'])
    .where('id', '=', seasonId)
    .executeTakeFirstOrThrow();
  const week = 7 * 86_400_000;
  assert.equal(
    new Date(after1.completion_ends_at as Date).getTime() -
      new Date(before1.completion_ends_at as Date).getTime(),
    week,
    'sonraki dönem bir kez kaydı',
  );

  // Okur dönemindeyken yazım bitişi uzatılamaz
  await setStatus('reading');
  assert.equal(
    await code(
      seasons.extend(coord, seasonId, {
        field: 'writing_ends_at',
        newValue: '2098-06-01T23:59:59+03:00',
        reason: 'Geç kalmış uzatma.',
      }),
    ),
    'wrong_state',
  );
});

test('roller: Üstad koordinatör atayamaz ve kaldıramaz', async () => {
  const x = await account('aday');
  const body = {
    penName: await pen(x),
    role: 'coordinator' as const,
    languageCode: null,
    craftCode: null,
    specialties: [],
    seasonScoped: false,
    validUntil: null,
    moveWorksOutOfContest: false,
  };
  assert.equal(await code(roles.grant(ustad, body)), 'forbidden');
  assert.equal(
    await code(roles.grant(ustad, { ...body, penName: await pen(ustad) })),
    'forbidden',
    'Üstad kendine koordinatörlük veremez',
  );
  const r2 = await db
    .selectFrom('staff_roles')
    .select('id')
    .where('account_id', '=', coord2)
    .where('role', '=', 'coordinator')
    .executeTakeFirstOrThrow();
  assert.equal(await code(roles.revoke(ustad, r2.id, { reason: 'Üstad denemesi.' })), 'forbidden');
  // Koordinatör yine atayabilir
  assert.equal(await code(roles.grant(coord, body)), 'ok');
});

test('roller: ilk görev açık oturumları kapatır (ikinci adımla yeniden giriş)', async () => {
  const x = await account('oturum');
  const s = await db
    .insertInto('sessions')
    .values({
      account_id: x,
      token_hash: `g8-${Date.now()}-${Math.random()}`,
      expires_at: new Date(Date.now() + 86_400_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  await roles.grant(coord, {
    penName: await pen(x),
    role: 'editor',
    languageCode: 'tr',
    craftCode: null,
    specialties: [],
    seasonScoped: false,
    validUntil: null,
    moveWorksOutOfContest: false,
  });
  const row = await db
    .selectFrom('sessions')
    .select('revoked_at')
    .where('id', '=', s.id)
    .executeTakeFirstOrThrow();
  assert.ok(row.revoked_at, 'görev öncesi oturum kapandı');
});

test('askıdaki görevli yönetim yetkisi kullanamaz', async () => {
  const x = await account('askida');
  await give(x, 'coordinator');
  assert.equal(await code(seasons.page(x)), 'ok');
  await db.updateTable('accounts').set({ status: 'suspended' }).where('id', '=', x).execute();
  assert.equal(await code(seasons.page(x)), 'forbidden');
  assert.equal(await code(audit.page(x, {})), 'forbidden');
});

test('son koordinatör: eşzamanlı iki kaldırma ikisini birden düşüremez', async () => {
  const a = await account('k-a');
  const b = await account('k-b');
  await give(a, 'coordinator');
  await give(b, 'coordinator');
  const others = await db
    .selectFrom('staff_roles')
    .select('id')
    .where('role', '=', 'coordinator')
    .where('revoked_at', 'is', null)
    .where('account_id', 'not in', [a, b])
    .execute();
  try {
    if (others.length)
      await db
        .updateTable('staff_roles')
        .set({ revoked_at: new Date() })
        .where(
          'id',
          'in',
          others.map((o) => o.id),
        )
        .execute();
    const mine = await db
      .selectFrom('staff_roles')
      .select(['id', 'account_id'])
      .where('role', '=', 'coordinator')
      .where('account_id', 'in', [a, b])
      .execute();
    const ra = mine.find((m) => m.account_id === a)?.id ?? '';
    const rb = mine.find((m) => m.account_id === b)?.id ?? '';
    const res = await Promise.all([
      code(roles.revoke(a, rb, { reason: 'Görev devri tamamlandı.' })),
      code(roles.revoke(b, ra, { reason: 'Görev devri tamamlandı.' })),
    ]);
    assert.deepEqual(res.sort(), ['last_coordinator', 'ok']);
    const live = await db
      .selectFrom('staff_roles')
      .select('id')
      .where('role', '=', 'coordinator')
      .where('revoked_at', 'is', null)
      .execute();
    assert.equal(live.length, 1);
  } finally {
    if (others.length)
      await db
        .updateTable('staff_roles')
        .set({ revoked_at: null })
        .where(
          'id',
          'in',
          others.map((o) => o.id),
        )
        .execute();
  }
});

test('tema kaynağı: yazım başlayınca eklenemez, eklenen kaynak onayı düşürür', async () => {
  await setStatus('announced');
  await themes.save(coord, seasonId, 'tr', {
    title: 'Güvenlik',
    body: 'Bu bir güvenlik sınaması temasının metnidir.',
  });
  await themes.requestReview(coord, seasonId, 'tr');
  await themes.approve(theo, seasonId, 'tr');
  const res = {
    language: 'tr',
    kind: 'verse' as const,
    title: 'Sınama ayeti',
    body: 'Onaysız eklenen kaynak.',
    genreCode: null,
    levelCode: null,
    sortOrder: 1,
  };
  await themes.createResource(coord, seasonId, res);
  const t = await db
    .selectFrom('themes')
    .select('approved_at')
    .where('season_id', '=', seasonId)
    .executeTakeFirstOrThrow();
  assert.equal(t.approved_at, null, 'yeni kaynak ilmî onayı düşürdü');
  await setStatus('writing');
  assert.equal(await code(themes.createResource(coord, seasonId, res)), 'locked');
});

test('hile işareti: temiz çıkan işaretin oyları geçersiz sayılamaz; ikinci karar ezmez', async () => {
  const voter = await account('oycu');
  const f = await db
    .insertInto('fraud_flags')
    .values({ subject_type: 'account', subject_id: voter, signal: 'burst', status: 'cleared' })
    .returning('id')
    .executeTakeFirstOrThrow();
  flagIds.push(f.id);
  assert.equal(await code(audit.invalidateVotes(officer, f.id)), 'wrong_state');

  const g = await db
    .insertInto('fraud_flags')
    .values({ subject_type: 'account', subject_id: voter, signal: 'burst' })
    .returning('id')
    .executeTakeFirstOrThrow();
  flagIds.push(g.id);
  const res = await Promise.all([
    code(
      audit.result(officer, g.id, {
        result: 'confirmed',
        authorInvolved: false,
        note: 'Aynı cihazdan çok hesap.',
      }),
    ),
    code(
      audit.result(officer, g.id, {
        result: 'cleared',
        authorInvolved: false,
        note: 'Okul ağı, başka sinyal yok.',
      }),
    ),
  ]);
  assert.deepEqual(res.sort(), ['ok', 'wrong_state']);
});

test('düzeltilmiş liste: eski yeniden hesap yeni düzeltmeyi geri alamaz', async () => {
  const cat = await db
    .selectFrom('categories as c')
    .innerJoin('seasons as s', 's.id', 'c.season_id')
    .select('c.id')
    .where('s.season_year', '=', 2027)
    .executeTakeFirstOrThrow();
  const l = await db
    .insertInto('daily_lists')
    .values({
      category_id: cat.id,
      list_date: new Date('2027-01-02T00:00:00Z'),
      kind: 'top10',
      published_at: new Date(Date.now() - 3 * 3_600_000),
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  listIds.push(l.id);
  const rec = (createdAt: Date) =>
    db
      .insertInto('daily_list_recomputes')
      .values({
        list_id: l.id,
        entries: JSON.stringify([]),
        differs: true,
        created_by: officer,
        created_at: createdAt,
      })
      .returning('id')
      .executeTakeFirstOrThrow();
  const older = await rec(new Date(Date.now() - 2 * 3_600_000));
  const newer = await rec(new Date(Date.now() - 3_600_000));
  await audit.publishRecompute(officer, newer.id, { reason: 'Yeni girdiyle düzeltme.' });
  assert.equal(
    await code(audit.publishRecompute(officer, older.id, { reason: 'Eski hesabı yayımlama.' })),
    'stale_recompute',
  );
  const after1 = await db
    .selectFrom('daily_lists')
    .select('revision')
    .where('id', '=', l.id)
    .executeTakeFirstOrThrow();
  assert.equal(after1.revision, 2);
});

test('roller: görevli kendine görev veremez, 18 yaş altına görev verilmez', async () => {
  const body = {
    penName: await pen(coord),
    role: 'editor' as const,
    languageCode: null,
    craftCode: null,
    specialties: [],
    seasonScoped: false,
    validUntil: null,
    moveWorksOutOfContest: false,
  };
  assert.equal(await code(roles.grant(coord, body)), 'self_grant');
  const genc = await account('genc', `${new Date().getFullYear() - 16}-01-01`);
  assert.equal(
    await code(roles.grant(coord, { ...body, penName: await pen(genc) })),
    'minor_account',
  );
  const rows = await db
    .selectFrom('staff_roles')
    .select('id')
    .where('account_id', 'in', [coord, genc])
    .where('role', '=', 'editor')
    .execute();
  assert.equal(rows.length, 0);
});

test('sezon iptali: eseri olan sezon iptal edilemez, anlaşılır hata döner', async () => {
  await db.deleteFrom('seasons').where('season_year', '=', 2097).execute();
  const s = await seasons.create(coord, {
    year: 2097,
    name: { tr: 'İptal 2097' },
    appealDays: 7,
    dates: {
      announceAt: null,
      writingStartsAt: '2097-02-01T00:00:00+03:00',
      writingEndsAt: '2097-04-30T23:59:59+03:00',
      completionEndsAt: '2097-05-15T23:59:59+03:00',
      readingEndsAt: '2097-06-30T23:59:59+03:00',
      judgingEndsAt: '2097-07-31T23:59:59+03:00',
      resultsAt: '2097-08-15T12:00:00+03:00',
    },
  });
  const yazar = await account('yazar');
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: yazar,
      season_id: s.id,
      title: 'İptal sınaması',
      genre_code: 'story',
      is_serial: false,
      language_code: 'tr',
      level_code: 'high',
      section: 'everyone',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const body = { reason: 'Vazgeçildi.', confirm: true as const };
  assert.equal(await code(seasons.cancel(coord, s.id, body)), 'season_has_works');
  // Eser sezondan çıkarılınca iptal yapılabilir
  await db.deleteFrom('works').where('id', '=', w.id).execute();
  assert.equal(await code(seasons.cancel(coord, s.id, body)), 'ok');
});
