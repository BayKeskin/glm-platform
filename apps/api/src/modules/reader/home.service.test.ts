// Tohumlanmış geliştirme veritabanı ister (pnpm db:migrate && pnpm db:seed).
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { HomeIssue } from '@qlm/contracts';
import { createDb } from '@qlm/db';
import { config } from '../../core/config';
import { HomeService } from './home.service';
import { ReaderBase } from './reader-base';

const db = createDb(config.databaseUrl);
const svc = new HomeService(new ReaderBase(db));
after(() => db.destroy());

test('kapak her zaman günün listesinin birincisidir', async () => {
  const issue = HomeIssue.parse(
    await svc.issue({ corner: 'tefrika', level: 'high', section: 'everyone' }, null),
  );
  assert.equal(issue.top10.length, 10);
  assert.equal(issue.cover?.workId, issue.top10[0]?.workId);
  assert.equal(issue.cover?.continuePartNo, null);
  assert.equal(issue.empty, null);
});

test('onaylanmış içerik yoksa boş durum döner', async () => {
  const issue = await svc.issue({ corner: 'siir', level: 'high', section: 'everyone' }, null);
  assert.equal(issue.cover, null);
  assert.deepEqual(issue.empty?.genre, 'poem');
});

test('rastgele öneri listedeki eserlerden seçilmez ve gün içinde sabittir', async () => {
  const q = { corner: 'tefrika', level: 'high', section: 'everyone' } as const;
  const a = await svc.issue(q, null);
  const b = await svc.issue(q, null);
  const ra = a.columns.find((c) => c.kind === 'random')?.work;
  assert.ok(ra);
  assert.ok(!a.top10.some((w) => w.workId === ra.workId));
  assert.equal(ra.workId, b.columns.find((c) => c.kind === 'random')?.work?.workId);
});
