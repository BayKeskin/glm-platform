import assert from 'node:assert/strict';
import { test } from 'node:test';
import { changeStats, diffWords } from './diff.js';

test('aynı metinde fark yoktur', () => {
  const ops = diffWords('Bir gün deniz çekildi.', 'Bir gün deniz çekildi.');
  assert.deepEqual(ops, [{ t: 'same', text: 'Bir gün deniz çekildi.' }]);
  assert.equal(changeStats(ops).ratio, 0);
});

test('tek sözcük değişimi silinen ve eklenen olarak görünür', () => {
  const ops = diffWords('Bir gün deniz çekilmiş.', 'Bir gün deniz çekildi.');
  assert.deepEqual(
    ops.filter((o) => o.t !== 'same'),
    [
      { t: 'del', text: 'çekilmiş.' },
      { t: 'add', text: 'çekildi.' },
    ],
  );
  const s = changeStats(ops);
  assert.equal(s.changed, 1);
  assert.equal(s.ratio, 0.25);
});

test('fark yeniden birleştirilince iki metni de verir', () => {
  const a = 'kıyı unutmadı ama deniz unuttu sanırım';
  const b = 'kıyı hiç unutmadı ama deniz unuttu';
  const ops = diffWords(a, b);
  const join = (skip: 'add' | 'del') =>
    ops
      .filter((o) => o.t !== skip)
      .map((o) => o.text)
      .join('');
  assert.equal(join('del'), b);
  assert.equal(join('add'), a);
});

test('boş eski metinde oran 1 olur', () => {
  assert.equal(changeStats(diffWords('', 'yeni metin')).ratio, 1);
});
