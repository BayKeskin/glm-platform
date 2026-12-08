import assert from 'node:assert/strict';
import { test } from 'node:test';
import { href, screens } from './screens.js';

test('99 ekran var', () => assert.equal(Object.keys(screens).length, 99));
test('href parametreleri doldurur', () =>
  assert.equal(href('O-06', { workId: 'a b', partNo: 7 }), '/eser/a%20b/7'));
test('eksik parametre hata verir', () => assert.throws(() => href('O-05')));

import { formatDisplayName } from './titles.js';

test('soyadı Türkçe kurala göre büyür', () =>
  assert.equal(formatDisplayName('Ayşe İnci Şimşek'), 'Ayşe İnci ŞİMŞEK'));
