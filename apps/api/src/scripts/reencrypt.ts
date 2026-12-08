import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { currentKeyVersion, decryptField, encryptField, keyVersion } from '../core/field-crypto';

/**
 * Şifreli alanlar: tablo, satır kimliği (şifrede ek doğrulama verisi) ve alan. Yeni şifreli alan buraya eklenir;
 * eklenmezse anahtar döndürülüp eski anahtar kaldırılınca o alan okunamaz hâle gelir.
 */
const FIELDS = [
  { table: 'profiles', id: 'account_id', column: 'real_name' },
  { table: 'little_pen_entries', id: 'id', column: 'guardian_contact_enc' },
  { table: 'anthology_items', id: 'id', column: 'contact_enc' },
  { table: 'oauth_clients', id: 'id', column: 'secret_enc' },
  { table: 'oidc_signing_keys', id: 'kid', column: 'private_enc' },
] as const;

/**
 * Şifreli alanları geçerli anahtarla yeniden yazar: düz metin kalmış kayıtları (göç öncesi, tohum verisi)
 * şifreler, eski anahtar sürümüyle yazılmışları yeni sürüme taşır. Tekrar çalıştırmak güvenlidir.
 * Satır bu arada değiştiyse (eşzamanlı kayıt) dokunulmaz; bir sonraki çalıştırmada ele alınır.
 */
export async function reencryptFields(db: Kysely<DB>, batch = 500): Promise<number> {
  const current = currentKeyVersion();
  let changed = 0;
  for (const f of FIELDS) {
    const t = sql.table(f.table);
    const idc = sql.ref(f.id);
    const col = sql.ref(f.column);
    let after = '00000000-0000-0000-0000-000000000000';
    for (;;) {
      const rows = (
        await sql<{ id: string; v: string }>`
          SELECT ${idc}::text AS id, ${col} AS v FROM ${t}
           WHERE ${col} IS NOT NULL AND ${idc} > ${after}::uuid
           ORDER BY ${idc} LIMIT ${batch}`.execute(db)
      ).rows;
      if (!rows.length) break;
      for (const r of rows) {
        if (keyVersion(r.v) === current) continue;
        const next = encryptField(decryptField(r.v, r.id), r.id);
        const u = await sql`
          UPDATE ${t} SET ${col} = ${next} WHERE ${idc} = ${r.id}::uuid AND ${col} = ${r.v}`.execute(
          db,
        );
        changed += Number(u.numAffectedRows ?? 0);
      }
      after = (rows.at(-1) as { id: string }).id;
    }
  }
  return changed;
}
