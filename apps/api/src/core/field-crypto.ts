import { createCipheriv, createDecipheriv, createHash, randomBytes } from 'node:crypto';
import { config } from './config';

/**
 * Hassas alanların (gerçek ad) uygulama katmanında şifrelenmesi: AES-256-GCM.
 * Biçim: "enc:<anahtar sürümü>:<iv>:<etiket>:<şifreli metin>" (base64url). Ek doğrulama verisi olarak satırın
 * kimliği kullanılır; şifreli değer başka bir satıra kopyalanırsa çözülmez.
 *
 * Anahtarlar sürümlüdür (FIELD_KEYS). Döndürme: yeni anahtar listenin başına eklenir, `fields:reencrypt`
 * betiği eski sürümle yazılmış kayıtları yeniden şifreler, sonra eski anahtar listeden çıkarılır.
 * İleride bulut anahtar servisine geçişte yalnızca anahtarların yüklendiği yer (loadKeys) değişir.
 */
type Keyring = { current: string; keys: Map<string, Buffer> };

const PREFIX = 'enc:';
/** Yalnızca geliştirme ve sınama: sabit, gizli olmayan anahtar. Canlıda FIELD_KEYS zorunludur. */
const DEV_KEY = createHash('sha256').update('qlm-gelistirme-alan-anahtari').digest();

export function parseKeys(raw: string): Keyring {
  const keys = new Map<string, Buffer>();
  let current = '';
  for (const part of raw
    .split(',')
    .map((p) => p.trim())
    .filter(Boolean)) {
    const [ver, b64] = part.split(':');
    if (!ver || !/^\d+$/.test(ver) || !b64)
      throw new Error('FIELD_KEYS biçimi hatalı: "2:<base64>,1:<base64>"');
    const key = Buffer.from(b64, 'base64');
    if (key.length !== 32) throw new Error(`FIELD_KEYS ${ver}. anahtar 32 bayt olmalı`);
    if (keys.has(ver)) throw new Error(`FIELD_KEYS ${ver}. sürüm iki kez yazılmış`);
    keys.set(ver, key);
    current ||= ver;
  }
  return { current, keys };
}

let ring: Keyring | null = null;
function loadKeys(): Keyring {
  if (ring) return ring;
  const r = parseKeys(config.fieldKeys);
  if (!r.current) {
    if (config.isProduction) throw new Error('FIELD_KEYS tanımlı değil; gerçek ad şifrelenemez');
    r.current = '0';
    r.keys.set('0', DEV_KEY);
  }
  ring = r;
  return r;
}

export const isEncrypted = (v: string) => v.startsWith(PREFIX);
export const keyVersion = (v: string) => (isEncrypted(v) ? (v.split(':')[1] ?? null) : null);
export const currentKeyVersion = () => loadKeys().current;

export function encryptField(plain: string, rowId: string, keys: Keyring = loadKeys()): string {
  const key = keys.keys.get(keys.current) as Buffer;
  const iv = randomBytes(12);
  const c = createCipheriv('aes-256-gcm', key, iv);
  c.setAAD(Buffer.from(rowId));
  const ct = Buffer.concat([c.update(plain, 'utf8'), c.final()]);
  const enc = (b: Buffer) => b.toString('base64url');
  return `${PREFIX}${keys.current}:${enc(iv)}:${enc(c.getAuthTag())}:${enc(ct)}`;
}

/** Şifreli değeri çözer. Önceki göçten kalan düz metin olduğu gibi döner (yeniden şifreleme betiği temizler). */
export function decryptField(stored: string, rowId: string, keys: Keyring = loadKeys()): string {
  if (!isEncrypted(stored)) return stored;
  const [, ver = '', iv = '', tag = '', ct = ''] = stored.split(':');
  const key = keys.keys.get(ver);
  if (!key) throw new Error(`Alan anahtarı ${ver}. sürüm yüklü değil`);
  const d = createDecipheriv('aes-256-gcm', key, Buffer.from(iv, 'base64url'));
  d.setAAD(Buffer.from(rowId));
  d.setAuthTag(Buffer.from(tag, 'base64url'));
  return Buffer.concat([d.update(Buffer.from(ct, 'base64url')), d.final()]).toString('utf8');
}

export const encryptNullable = (v: string | null, rowId: string) =>
  v === null ? null : encryptField(v, rowId);
export const decryptNullable = (v: string | null, rowId: string) =>
  v === null ? null : decryptField(v, rowId);
