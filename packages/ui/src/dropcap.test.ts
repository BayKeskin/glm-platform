import assert from 'node:assert/strict';
import { test } from 'node:test';
import { splitDropCap } from './dropcap.ts';

test('düz paragraf', () =>
  assert.deepEqual(splitDropCap('Dükkânın kepengini'), { cap: 'D', rest: 'ükkânın kepengini' }));
test('tırnakla başlayan diyalog', () =>
  assert.deepEqual(splitDropCap('“Bunu otuz yıl önce'), { cap: '“B', rest: 'unu otuz yıl önce' }));
test('uzun çizgiyle başlayan diyalog', () =>
  assert.deepEqual(splitDropCap('— Geldin mi?'), { cap: '—G', rest: 'eldin mi?' }));
test('sağdan sola yazıda yok', () => assert.equal(splitDropCap('بسم', 'rtl'), null));
test('boş metin', () => assert.equal(splitDropCap('   '), null));
