import assert from 'node:assert/strict';
import { randomBytes, randomUUID } from 'node:crypto';
import { test } from 'node:test';
import { clientIp } from './client-ip';
import { decryptField, encryptField, isEncrypted, keyVersion, parseKeys } from './field-crypto';

const k = () => randomBytes(32).toString('base64');

test('alan şifreleme: gidiş-dönüş, satıra bağlı, düz metin geçer', () => {
  const ring = parseKeys(`1:${k()}`);
  const id = randomUUID();
  const enc = encryptField('Ayşe Yılmaz', id, ring);
  assert.ok(isEncrypted(enc));
  assert.ok(!enc.includes('Ayşe'));
  assert.notEqual(enc, encryptField('Ayşe Yılmaz', id, ring)); // her yazımda yeni iv
  assert.equal(decryptField(enc, id, ring), 'Ayşe Yılmaz');
  assert.throws(() => decryptField(enc, randomUUID(), ring)); // başka satıra kopyalanamaz
  assert.equal(decryptField('Eski Düz Metin', id, ring), 'Eski Düz Metin');
});

test('alan şifreleme: anahtar döndürme eski kayıtları çözer, yeni yazım yeni sürümle', () => {
  const k1 = k();
  const id = randomUUID();
  const old = encryptField('Ad Soyad', id, parseKeys(`1:${k1}`));
  const ring = parseKeys(`2:${k()},1:${k1}`);
  assert.equal(decryptField(old, id, ring), 'Ad Soyad');
  assert.equal(keyVersion(encryptField('Ad Soyad', id, ring)), '2');
  assert.throws(() => decryptField(old, id, parseKeys(`2:${k()}`)), /sürüm yüklü değil/);
  assert.throws(() => parseKeys('1:kisa'), /32 bayt/);
  assert.throws(() => parseKeys(`x:${k()}`), /biçimi/);
});

test('ziyaretçi IP: iletilen başlığa yalnızca iç anahtarla güvenilir', () => {
  const h = { 'x-qlm-client-ip': '203.0.113.7', 'x-qlm-internal': 'gizli-anahtar' };
  assert.equal(clientIp(h, '10.0.0.2', 'gizli-anahtar'), '203.0.113.7');
  assert.equal(clientIp(h, '10.0.0.2', 'baska'), '10.0.0.2');
  assert.equal(clientIp(h, '10.0.0.2', ''), '10.0.0.2'); // anahtar tanımlı değilse hiç güvenilmez
  assert.equal(
    clientIp({ ...h, 'x-qlm-client-ip': 'uydurma' }, '10.0.0.2', 'gizli-anahtar'),
    '10.0.0.2',
  );
});
