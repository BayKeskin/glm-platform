// Ortak eser (senarist ve yönetmen) kural sınamaları. Tohumlanmış geliştirme veritabanı ister.
// Sınama kendi kayıtlarını açar ve siler.
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { href } from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { sql } from 'kysely';
import { config } from '../core/config';
import { NotifyService } from './notify/notify.service';
import { ReaderBase } from './reader/reader-base';
import { ContributorsService } from './works/contributors.service';
import { assertContributorsReady } from './works/contributors-guard';
import { WorksBase } from './works/works-base';

const db = createDb(config.databaseUrl);
const base = new WorksBase(db);
const svc = new ContributorsService(base, new NotifyService(db));
const reader = new ReaderBase(db);

const made: string[] = [];
const workIds: string[] = [];
let n = 0;

async function account(pen: string, o: { birth?: string; crafts?: string[] } = {}) {
  n++;
  const a = await db
    .insertInto('accounts')
    .values({
      email: `${pen}-${n}-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: o.birth ?? '1985-01-01',
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  const penName = `${pen}-${n}-${Date.now() % 100000}`;
  await db
    .insertInto('profiles')
    .values({ account_id: a.id, pen_name: penName, content_languages: ['tr'] })
    .execute();
  for (const c of o.crafts ?? ['screenwriter'])
    await db
      .insertInto('account_crafts')
      .values({ account_id: a.id, craft_code: c })
      .onConflict((oc) => oc.doNothing())
      .execute();
  made.push(a.id);
  return { id: a.id, pen: penName };
}
async function work(
  author: string,
  o: { seasonId?: string | null; status?: 'draft' | 'active' } = {},
) {
  const w = await db
    .insertInto('works')
    .values({
      author_account_id: author,
      genre_code: 'short_film',
      level_code: 'adult',
      section: 'everyone',
      language_code: 'tr',
      is_serial: false,
      title: `Ortak sınama ${Date.now() % 100000}`,
      status: o.status ?? 'draft',
      is_noncompeting: o.seasonId === undefined || o.seasonId === null,
      season_id: o.seasonId ?? null,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  workIds.push(w.id);
  return w.id;
}
const code = async (p: Promise<unknown>) => {
  try {
    await p;
    return null;
  } catch (e) {
    if (e instanceof HttpException)
      return (e.getResponse() as { code?: string }).code ?? e.getStatus();
    throw e;
  }
};
const rejects = (p: PromiseLike<unknown>, re: RegExp) => assert.rejects(Promise.resolve(p), re);

after(async () => {
  const mine = made.length ? sql`(${sql.join(made)})` : null;
  if (mine) {
    await sql`DELETE FROM award_recipients WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM awards WHERE work_id IN (SELECT id FROM works WHERE author_account_id IN ${mine})`.execute(
      db,
    );
  }
  if (workIds.length) await sql`DELETE FROM works WHERE id IN (${sql.join(workIds)})`.execute(db);
  if (mine) {
    await sql`DELETE FROM notifications WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM account_crafts WHERE account_id IN ${mine}`.execute(db);
    await sql`DELETE FROM accounts WHERE id IN ${mine}`.execute(db);
  }
  await db.destroy();
});

const invite = (
  lead: { id: string },
  w: string,
  who: { pen: string },
  share: number,
  role = 'director',
) =>
  svc.invite(lead.id, w, {
    penName: who.pen,
    role: role as 'director',
    shareBp: share,
    leadRole: 'screenwriter',
  });

test('ortak eser: davet, pay ve kabul akışı; sorumlu yazarın payı kalandır', async () => {
  const lead = await account('senarist');
  const dir = await account('yonetmen', { crafts: ['director'] });
  const w = await work(lead.id);
  await invite(lead, w, dir, 4000);
  let page = await svc.page(lead.id, w);
  assert.equal(page.isLead, true);
  assert.equal(page.rows.find((r) => r.isLead)?.shareBp, 6000);
  assert.equal(page.ready, false);
  // Davet edilen yalnızca kendi payını kabul eder; pay arada değişirse eski kabul geçmez
  assert.equal(
    await code(svc.accept(dir.id, w, { shareBp: 3000, consent: true })),
    'share_changed',
  );
  await svc.accept(dir.id, w, { shareBp: 4000, consent: true });
  page = await svc.page(dir.id, w);
  assert.equal(page.ready, true);
  // Pay değişince kabul düşer, yeniden onay ister
  await svc.shares(lead.id, w, {
    shares: [
      { accountId: lead.id, shareBp: 5000 },
      { accountId: dir.id, shareBp: 5000 },
    ],
  });
  page = await svc.page(lead.id, w);
  assert.equal(page.rows.find((r) => !r.isLead)?.status, 'invited');
  assert.equal(
    await code(
      svc.shares(lead.id, w, {
        shares: [
          { accountId: lead.id, shareBp: 5000 },
          { accountId: dir.id, shareBp: 4000 },
        ],
      }),
    ),
    'shares',
  );
  // Başkası sayfayı göremez
  const other = await account('baskasi');
  assert.equal((await svc.mine(dir.id)).invitations.length, 1);
  await assert.rejects(svc.page(other.id, w));
});

test('ortak eser: yetişkin, dal ve üç kişi kuralları veritabanında durur', async () => {
  const lead = await account('lead2');
  const w = await work(lead.id);
  const kid = await account('cocuk', { birth: '2015-05-05', crafts: ['director'] });
  const noCraft = await account('dalsiz', { crafts: ['writer'] });
  assert.equal(await code(invite(lead, w, kid, 3000)), 'not_adult');
  assert.equal(await code(invite(lead, w, noCraft, 3000)), 'no_craft');
  assert.equal(await code(invite(lead, w, lead, 3000)), 'self');
  const a = await account('a', { crafts: ['director'] });
  const b = await account('b', { crafts: ['director'] });
  const c = await account('c', { crafts: ['director'] });
  await invite(lead, w, a, 2000);
  await invite(lead, w, b, 2000);
  assert.equal(await code(invite(lead, w, c, 2000)), 'limit');
  // Çocuk (Küçük Kalemler) ve çeviri eserleri ortak olamaz
  const lp = await db
    .insertInto('works')
    .values({
      author_account_id: lead.id,
      genre_code: 'short_film',
      level_code: 'adult',
      section: 'little_pens',
      language_code: 'tr',
      is_serial: false,
      title: 'Kalem',
      status: 'draft',
      is_noncompeting: true,
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  workIds.push(lp.id);
  assert.equal(await code(invite(lead, lp.id, a, 2000)), 'work_kind');
});

test('ortak eser: herkes kabul etmeden gönderilemez; gönderimde paylar kilitlenir', async () => {
  const lead = await account('lead3');
  const dir = await account('dir3', { crafts: ['director'] });
  const w = await work(lead.id);
  await invite(lead, w, dir, 5000);
  const gate = (): Promise<void> =>
    db.transaction().execute((trx) => assertContributorsReady(trx, w, new Date()));
  assert.equal(await code(gate()), 'contributors_pending');
  await svc.accept(dir.id, w, { shareBp: 5000, consent: true });
  await gate();
  assert.equal((await svc.page(lead.id, w)).locked, true);
  await gate(); // ikinci çağrı sorun çıkarmaz
  // Kilitten sonra: davet, pay, ayrılma kapalı
  const extra = await account('extra3', { crafts: ['director'] });
  assert.equal(await code(invite(lead, w, extra, 1000)), 'locked');
  assert.equal(await code(svc.leaveSelf(dir.id, w)), 'locked');
  assert.equal(
    await code(
      svc.shares(lead.id, w, {
        shares: [
          { accountId: lead.id, shareBp: 6000 },
          { accountId: dir.id, shareBp: 4000 },
        ],
      }),
    ),
    'locked',
  );
  // Doğrudan SQL de aşamaz; yalnızca koordinatör ayarı (işlem içinde) açar
  await rejects(
    sql`UPDATE work_contributors SET share_bp = 1 WHERE work_id = ${w} AND account_id = ${dir.id}`.execute(
      db,
    ),
    /contributors_locked/,
  );
  await db.transaction().execute(async (trx) => {
    await sql`select set_config('qlm.allow_contributor_change', 'on', true)`.execute(trx);
    await sql`UPDATE work_contributors SET share_bp = 4000 WHERE work_id = ${w} AND account_id = ${dir.id}`.execute(
      trx,
    );
    await sql`UPDATE work_contributors SET share_bp = 6000 WHERE work_id = ${w} AND is_lead`.execute(
      trx,
    );
  });
  // Okur görünümü: kilitli ortak eserin katkıcıları rumuzla
  const view = await db
    .selectFrom('reader_work_contributors')
    .select(['pen_name', 'role_code', 'is_lead'])
    .where('work_id', '=', w)
    .execute();
  assert.equal(view.length, 2);
  assert.ok(view.some((v) => v.is_lead && v.role_code === 'screenwriter'));
  // Katkıcı eserin yazarı sayılır: kendi eserine oy veremez
  assert.equal(await reader.isContributor(w, dir.id), true);
  assert.equal(await reader.isContributor(w, extra.id), false);
});

test('ortak eser: katılım hakkı dolu katkıcı kabul edemez; ayrılan payı geri verir', async () => {
  const season = await db
    .selectFrom('seasons')
    .select('id')
    .where('status', '=', 'writing')
    .executeTakeFirst()
    .then(
      (s) =>
        s ??
        db
          .selectFrom('seasons')
          .select('id')
          .orderBy('season_year', 'desc')
          .executeTakeFirstOrThrow(),
    );
  const lead = await account('lead4');
  const dir = await account('dir4', { crafts: ['director'] });
  // Katkıcı bu sezonda başka bir yarışma eserinin sorumlu yazarı (tek parça = is_serial false)
  await work(dir.id, { seasonId: season.id, status: 'active' });
  const w = await work(lead.id, { seasonId: season.id });
  await invite(lead, w, dir, 3000);
  assert.equal(
    await code(svc.accept(dir.id, w, { shareBp: 3000, consent: true })),
    'participation',
  );
  // Reddeden ve ayrılan: sorumlu yazara pay döner
  const free = await account('free4', { crafts: ['director'] });
  await invite(lead, w, free, 2500);
  await svc.accept(free.id, w, { shareBp: 2500, consent: true });
  await svc.leaveSelf(free.id, w);
  const page = await svc.page(lead.id, w);
  assert.equal(page.rows.find((r) => r.isLead)?.shareBp, 7000);
});

test('ortak eser: ödül alıcıları paya göre açılır; tek yazarlıda tek satır', async () => {
  const cat = await db
    .selectFrom('categories')
    .select(['id', 'season_id'])
    .executeTakeFirstOrThrow();
  const lead = await account('lead5');
  const dir = await account('dir5', { crafts: ['director'] });
  const w = await work(lead.id);
  await invite(lead, w, dir, 3000);
  await svc.accept(dir.id, w, { shareBp: 3000, consent: true });
  await db.transaction().execute((trx) => assertContributorsReady(trx, w, new Date()));
  const award = await db
    .insertInto('awards')
    .values({ season_id: cat.season_id, category_id: cat.id, kind: 'readers_choice', work_id: w })
    .returning('id')
    .executeTakeFirstOrThrow();
  const recs = await db
    .selectFrom('award_recipients')
    .select(['account_id', 'share_bp'])
    .where('award_id', '=', award.id)
    .execute();
  assert.equal(recs.length, 2);
  assert.equal(recs.find((r) => r.account_id === dir.id)?.share_bp, 3000);
  assert.equal(recs.find((r) => r.account_id === lead.id)?.share_bp, 7000);
  const solo = await work(lead.id);
  const a2 = await db
    .insertInto('awards')
    .values({ season_id: cat.season_id, category_id: cat.id, kind: 'first', work_id: solo })
    .returning('id')
    .executeTakeFirstOrThrow();
  const r2 = await db
    .selectFrom('award_recipients')
    .select(['account_id', 'share_bp'])
    .where('award_id', '=', a2.id)
    .execute();
  assert.deepEqual(
    r2.map((r) => [r.account_id, r.share_bp]),
    [[lead.id, 10000]],
  );
});

test('ortak eser bildirimleri: katkıcıya giden S-20, sorumlu yazara giden S-19 ekranını açar', async () => {
  const notify = new NotifyService(db);
  const lead = await account('bildirim-senarist');
  const dir = await account('bildirim-yonetmen', { crafts: ['director'] });
  const w = await work(lead.id);
  await invite(lead, w, dir, 3000);
  const toDir = (await notify.list(dir.id)).items.find((i) => i.kind === 'co_work');
  assert.equal(toDir?.href, href('S-20'));
  await svc.accept(dir.id, w, { shareBp: 3000, consent: true });
  const toLead = (await notify.list(lead.id)).items.find((i) => i.kind === 'co_work');
  assert.equal(toLead?.href, href('S-19', { workId: w }));
});
