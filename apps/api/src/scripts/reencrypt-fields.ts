// Kullanım: pnpm --filter @qlm/api fields:reencrypt  (anahtar ekledikten ya da göçten sonra)
import { createDb } from '@qlm/db';
import { config } from '../core/config';
import { reencryptFields } from './reencrypt';

async function main() {
  const db = createDb(config.databaseUrl);
  try {
    const n = await reencryptFields(db);
    console.log(`Yeniden şifrelenen kayıt: ${n}`);
  } finally {
    await db.destroy();
  }
}
void main().catch((e) => {
  console.error(e instanceof Error ? e.message : e);
  process.exit(1);
});
