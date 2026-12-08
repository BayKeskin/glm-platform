import assert from 'node:assert/strict';
import { test } from 'node:test';
import { redactPersonal } from './redact';

test('e-posta, telefon, kimlik no, iban ve bağlantı ayıklanır', () => {
  const r = redactPersonal(
    'Bana ali@ornek.com ya da 0532 123 45 67 ile ulaş. TC 12345678901, TR33 0006 1005 1978 6457 8413 26. https://x.com/a',
  );
  assert.equal(r.redacted, 5);
  assert.ok(!/ornek\.com|0532|12345678901|0006|https/.test(r.text));
  assert.ok(r.text.includes('[e-posta]') && r.text.includes('[telefon]'));
});

test('sıradan metne dokunulmaz', () => {
  const t = 'Deniz bir söz verdi kıyıya, kıyı unutmadı. 1927 yazıydı.';
  assert.deepEqual(redactPersonal(t), { text: t, redacted: 0 });
});
