// Dilim 1 güvenlik gözden geçirmesi sınamaları: yaşa göre kısıtlı eser ana sayfa ve köşeden sızmaz.
// Tohumlanmış geliştirme veritabanı ister (12 Mart 2027 sayısı).
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { HttpException } from '@nestjs/common';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { moveLevel } from '../review/level-move';
import { DiscoveryService } from './discovery.service';
import { HomeService } from './home.service';
import { ReaderBase } from './reader-base';

const db = createDb(config.databaseUrl);
const base = new ReaderBase(db);
const home = new HomeService(base);
const discovery = new DiscoveryService(base);
after(() => db.destroy());

const code = async (p: Promise<unknown>): Promise<string> => {
  try {
    await p;
  } catch (e) {
    if (e instanceof HttpException) return e.getStatus() === 404 ? 'not_found' : 'error';
    throw e;
  }
  return 'ok';
};

test('ana sayfa: misafir ve 18 altı yetişkin düzeyini adresle de açamaz', async () => {
  const q = { corner: 'tefrika', level: 'adult', section: 'everyone' } as const;
  assert.equal(await code(home.issue(q, null)), 'not_found');
  const teen = await db
    .insertInto('accounts')
    .values({
      email: `g1-genc-${Date.now()}@ornek.qlm`,
      status: 'active',
      birth_date: '2011-01-01',
      region_code: 'TR',
      ui_language: 'tr',
      timezone: 'Europe/Istanbul',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  try {
    assert.equal(await code(home.issue(q, teen.id)), 'not_found');
    assert.equal(await code(home.issue({ ...q, level: 'high' }, teen.id)), 'ok');
  } finally {
    await db.deleteFrom('accounts').where('id', '=', teen.id).execute();
  }
});

test('düzeyi yetişkine çıkan eser lise sayısında, köşede ve listede görünmez', async () => {
  const q = { corner: 'tefrika', level: 'high', section: 'everyone' } as const;
  const before = await home.issue(q, null);
  const target = before.top10[0];
  assert.ok(target, 'tohumda lise listesi dolu');
  const w = await db
    .selectFrom('works')
    .select(['level_code', 'category_id'])
    .where('id', '=', target.workId)
    .executeTakeFirstOrThrow();
  const src = await db
    .selectFrom('categories')
    .selectAll()
    .where('id', '=', w.category_id as string)
    .executeTakeFirstOrThrow();
  const adultCat = await db
    .insertInto('categories')
    .values({
      ...src,
      id: undefined,
      level_code: 'adult',
    })
    .returning('id')
    .executeTakeFirstOrThrow();
  try {
    await moveLevel(db, target.workId, 'adult');
    const moved = await db
      .selectFrom('works')
      .select(['level_code', 'category_id'])
      .where('id', '=', target.workId)
      .executeTakeFirstOrThrow();
    assert.equal(moved.level_code, 'adult');
    assert.equal(moved.category_id, adultCat.id, 'kategori de yeni düzeye taşındı');

    const issue = await home.issue(q, null);
    const shown = [
      ...issue.top10.map((x) => x.workId),
      issue.cover?.workId,
      ...issue.columns.map((c) => c.work?.workId),
    ];
    assert.ok(!shown.includes(target.workId), 'lise sayısında görünmez');
    const corner = await discovery.corner(
      'tefrika',
      { level: 'high', section: 'everyone', sort: 'newest' },
      null,
    );
    assert.ok(!corner.works.some((x) => x.workId === target.workId), 'lise köşesinde görünmez');
    const list = await discovery.list(
      'tefrika',
      before.masthead.date,
      { corner: 'tefrika', kind: 'top10', level: 'high', section: 'everyone' },
      null,
    );
    assert.ok(!list.entries.some((x) => x.workId === target.workId), 'geçmiş listede görünmez');
  } finally {
    await db
      .updateTable('works')
      .set({ level_code: w.level_code, category_id: w.category_id })
      .where('id', '=', target.workId)
      .execute();
    await db.deleteFrom('categories').where('id', '=', adultCat.id).execute();
  }
});
