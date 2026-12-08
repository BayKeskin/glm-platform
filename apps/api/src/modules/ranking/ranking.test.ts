import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildLists, type RankInput, scoreCategory } from './ranking';

const P = {
  wReads: 0.35,
  wVotes: 0.35,
  wContinuation: 0.2,
  wConsistency: 0.1,
  bonusPct: 5,
  minVotes: 3,
};
const row = (id: string, o: Partial<RankInput> = {}): RankInput => ({
  workId: id,
  reads: 10,
  voteCount: 5,
  voteAvg: 0.8,
  continuation: 0.5,
  missedDays: 0,
  windowDays: 7,
  serial: true,
  eligible: true,
  submittedAt: 1000,
  firstPublishedAt: null,
  ...o,
});

test('okuma bileşeni kategorideki en yükseğe göre ölçeklenir', () => {
  const [a, b] = scoreCategory([row('a', { reads: 10 }), row('b', { reads: 5 })], P);
  assert.equal(a?.read, 1);
  assert.equal(b?.read, 0.5);
});

test('en az oy şartının altında beğeni bileşeni sıfır sayılır', () => {
  const [a] = scoreCategory([row('a', { voteCount: 2 })], P);
  assert.equal(a?.vote, 0);
});

test('düzenlilik ek puanı yalnızca hiç boş günü olmayan eserde uygulanır', () => {
  const [full, miss] = scoreCategory([row('a'), row('b', { missedDays: 1 })], P);
  assert.ok((full?.total ?? 0) > (miss?.total ?? 0));
  const plain = 0.35 + 0.35 * 0.8 + 0.2 * 0.5 + 0.1;
  assert.equal(full?.total, Math.round(plain * 1.05 * 1e5) / 1e5);
});

test('eşitlikte beğeni, devam, sonra daha erken gönderim sırasını belirler', () => {
  const s = scoreCategory(
    [row('late', { submittedAt: 2000 }), row('early', { submittedAt: 1000 })],
    P,
  );
  const top = buildLists(s, 0).top10.map((x) => x.workId);
  assert.deepEqual(top, ['early', 'late']);
});

test('uygun olmayan eser listeye girmez; 10dan az eser olduğu kadar yayımlanır', () => {
  const s = scoreCategory([row('a'), row('b', { eligible: false })], P);
  assert.deepEqual(
    buildLists(s, 0).top10.map((x) => x.workId),
    ['a'],
  );
});

test('yeni eserler yalnızca ilk 7 gündeki eserleri gösterir', () => {
  const day = Date.parse('2027-03-12T00:00:00Z');
  const s = scoreCategory(
    [
      row('yeni', { firstPublishedAt: day - 2 * 86_400_000 }),
      row('eski', { firstPublishedAt: day - 30 * 86_400_000 }),
    ],
    P,
  );
  assert.deepEqual(
    buildLists(s, day).new_works.map((x) => x.workId),
    ['yeni'],
  );
});
