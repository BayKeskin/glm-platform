import assert from 'node:assert/strict';
import { test } from 'node:test';
import { locate, parseScreen, worst } from './screening-ai';

test('model yanıtı kod çitiyle gelse de ayrıştırılır', () => {
  const r = parseScreen(
    '```json\n{"flag":"yellow","note":"Küçük bir sorun.","findings":[{"category":"insult","severity":"low","excerpt":"aptal","explanation":"Hakaret."}],"ai_likelihood":0.2}\n```',
  );
  assert.equal(r?.flag, 'yellow');
  assert.equal(r?.findings[0]?.category, 'insult');
});

test('geçersiz yanıt null döner', () => {
  assert.equal(parseScreen('olmaz'), null);
  assert.equal(parseScreen('{"flag":"mavi"}'), null);
  // intihal bulgusunu model üretemez: benzerlik belirli hesaplanır
  assert.equal(
    parseScreen(
      '{"flag":"red","findings":[{"category":"plagiarism","severity":"high","excerpt":"x","explanation":"y"}]}',
    ),
    null,
  );
});

test('alıntı konumu ve ağır işaret', () => {
  assert.deepEqual(locate('bir iki üç', 'iki'), { start: 4, end: 7 });
  assert.equal(locate('bir iki üç', 'dört'), null);
  assert.equal(worst('yellow', 'red'), 'red');
  assert.equal(worst('green', 'unscanned'), 'unscanned');
});
