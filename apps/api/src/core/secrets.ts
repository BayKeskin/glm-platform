import { createHash, randomBytes, randomInt, scrypt, timingSafeEqual } from 'node:crypto';

/** Parola özeti: scrypt, "scrypt$<tuz>$<özet>" biçiminde. Seed betiği aynı biçimi üretir. */
export function hashPassword(password: string): Promise<string> {
  const salt = randomBytes(16);
  return new Promise((resolve, reject) =>
    scrypt(password.normalize('NFKC'), salt, 64, (err, key) =>
      err ? reject(err) : resolve(`scrypt$${salt.toString('base64')}$${key.toString('base64')}`),
    ),
  );
}

export function verifyPassword(password: string, stored: string | null): Promise<boolean> {
  const [alg, salt, hash] = (stored ?? '').split('$');
  if (alg !== 'scrypt' || !salt || !hash) return Promise.resolve(false);
  return new Promise((resolve) =>
    scrypt(password.normalize('NFKC'), Buffer.from(salt, 'base64'), 64, (err, key) => {
      const want = Buffer.from(hash, 'base64');
      resolve(!err && key.length === want.length && timingSafeEqual(key, want));
    }),
  );
}

/** Jeton ve kodlar veritabanında yalnızca özet olarak durur. */
export const sha256 = (s: string) => createHash('sha256').update(s).digest('hex');
export const newToken = () => randomBytes(32).toString('base64url');
export const newCode = () => String(randomInt(0, 1_000_000)).padStart(6, '0');
