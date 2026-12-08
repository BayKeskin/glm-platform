import assert from 'node:assert/strict';
import { test } from 'node:test';
import { similarity, wordSpan } from './similarity';

const a =
  'Deniz bir söz verdi kıyıya, kıyı unutmadı. Sabaha kadar dalgalar kapıyı çaldı ve kimse açmadı.';

test('aynı metin 1 oranında benzer', () => {
  assert.equal(similarity(a, a).ratio, 1);
});

test('ilgisiz metin sıfır', () => {
  const r = similarity(a, 'Saatçi dükkânını açtı, camdaki tozu sildi ve ilk müşteriyi bekledi.');
  assert.equal(r.ratio, 0);
  assert.equal(r.run, null);
});

test('kısmi alıntı yakalanır ve konum bulunur', () => {
  const b = `Bambaşka bir giriş. ${a} Bambaşka bir son cümle burada biter.`;
  const r = similarity(a, b);
  assert.ok(r.ratio > 0.9);
  assert.equal(r.otherStart, 3);
  const span = wordSpan(a, r.run?.start ?? 0, r.run?.length ?? 1);
  assert.ok(span && a.slice(span.start, span.end).startsWith('Deniz'));
});

test('büyük küçük harf ve noktalama önemsiz', () => {
  assert.equal(similarity('A b c d e f g.', 'a, B C D E F G!').ratio, 1);
});
