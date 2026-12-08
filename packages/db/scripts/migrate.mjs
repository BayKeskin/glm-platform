// Sıralı SQL göçlerini uygular. Uygulananlar schema_migrations tablosunda tutulur.
// Kural: uygulanmış bir göç dosyası asla değiştirilmez; değişiklik yeni numaralı dosyayla yapılır.
import { readdir, readFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import pg from 'pg';

const dir = join(dirname(fileURLToPath(import.meta.url)), '..', 'migrations');
const url = process.env.DATABASE_URL ?? 'postgres://qlm:qlm@localhost:5432/qlm';
const client = new pg.Client({ connectionString: url });
await client.connect();
await client.query(
  'CREATE TABLE IF NOT EXISTS schema_migrations (name text PRIMARY KEY, applied_at timestamptz NOT NULL DEFAULT now())',
);
const done = new Set(
  (await client.query('SELECT name FROM schema_migrations')).rows.map((r) => r.name),
);
const files = (await readdir(dir)).filter((f) => f.endsWith('.sql')).sort();
for (const f of files) {
  if (done.has(f)) continue;
  const sql = await readFile(join(dir, f), 'utf8');
  process.stdout.write(`göç: ${f} ... `);
  try {
    await client.query('BEGIN');
    await client.query(sql);
    await client.query('INSERT INTO schema_migrations (name) VALUES ($1)', [f]);
    await client.query('COMMIT');
    console.log('tamam');
  } catch (err) {
    await client.query('ROLLBACK');
    console.log('HATA');
    console.error(err.message);
    process.exitCode = 1;
    break;
  }
}
await client.end();
