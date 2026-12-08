import assert from 'node:assert/strict';
import { test } from 'node:test';
import { countWords, docLineCount, docToText, docWordCount, textToDoc } from './text.js';

test('düz metin paragraf, ara başlık, sahne geçişi ve italiğe çevrilir', () => {
  const doc = textToDoc('## Giriş\n\nİlk *satır*\nikinci satır.\n\n***\n\nSon.');
  assert.deepEqual(
    doc.content.map((b) => b.type),
    ['heading', 'paragraph', 'scene_break', 'paragraph'],
  );
  assert.equal(docWordCount(doc), 6);
});

test('çevrim gidiş dönüşte metni korur', () => {
  const t = 'Bir *önce* iki.\n\n***\n\n{{alıntı:|Bakara 2:255|Allah, O’ndan başka ilah yoktur.}}';
  assert.equal(docToText(textToDoc(t)), t);
});

test('ayet bloğu kaynak kimliğini ve elle kaynağı ayırır', () => {
  const [a, b] = textToDoc('{{alıntı:abc|Bakara 2:1|Elif.}}\n\n{{alıntı:|Elle|Metin}}').content;
  assert.equal(a?.type === 'scripture' && a.sourceId, 'abc');
  assert.equal(b?.type === 'scripture' && b.sourceId, null);
});

test('şiirde boş satır kıtayı ayırır ve dizeler sayılır', () => {
  const doc = textToDoc('bir\niki\n\nüç', 'poetry');
  assert.equal(doc.content.length, 2);
  assert.equal(docLineCount(doc), 3);
});

test('kelime sayacı boşlukları yok sayar', () => {
  assert.equal(countWords('  bir   iki\nüç '), 3);
  assert.equal(countWords(''), 0);
});

import { instantToLocal, localToInstant } from './time.js';

test('yerel saat anıya ve geri çevrilir', () => {
  assert.equal(localToInstant('2027-03-12T09:30', 'Europe/Istanbul'), '2027-03-12T06:30:00.000Z');
  assert.equal(instantToLocal('2027-03-12T06:30:00.000Z', 'Europe/Istanbul'), '2027-03-12T09:30');
  assert.equal(localToInstant('bozuk', 'Europe/Istanbul'), null);
});
