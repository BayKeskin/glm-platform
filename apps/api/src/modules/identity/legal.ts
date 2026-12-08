import type { LegalDocument } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';

const KINDS = ['terms', 'privacy_notice'] as const;

/**
 * Hesabın onaylaması gereken güncel metinler: her tür için yürürlükteki en yeni sürüm
 * (hesabın bölgesine özel varsa o, yoksa genel; arayüz dilinde yoksa bölgenin varsayılan dilinde).
 * Onayı verilmiş (geri alınmamış) olanlar çıkarılır.
 */
export async function currentDocuments(
  db: Kysely<DB>,
  accountId: string,
): Promise<LegalDocument[]> {
  const acc = await db
    .selectFrom('accounts')
    .innerJoin('regions', 'regions.code', 'accounts.region_code')
    .select(['accounts.region_code', 'accounts.ui_language', 'regions.default_language'])
    .where('accounts.id', '=', accountId)
    .executeTakeFirstOrThrow();
  const rows = await db
    .selectFrom('legal_documents')
    .selectAll()
    .where('kind', 'in', [...KINDS])
    .where('language_code', 'in', [acc.ui_language, acc.default_language])
    .where((eb) => eb.or([eb('region_code', 'is', null), eb('region_code', '=', acc.region_code)]))
    .where('effective_from', '<=', new Date())
    .orderBy('effective_from', 'desc')
    .execute();
  const out: LegalDocument[] = [];
  for (const kind of KINDS) {
    const pick = (lang: string) => rows.find((r) => r.kind === kind && r.language_code === lang);
    const r = pick(acc.ui_language) ?? pick(acc.default_language);
    if (!r) continue;
    out.push({
      id: r.id,
      kind,
      version: r.version,
      title: r.title,
      body: r.body,
      effectiveFrom: new Date(r.effective_from).toISOString(),
      changeSummary: r.change_summary,
    });
  }
  return out;
}

export async function pendingDocuments(
  db: Kysely<DB>,
  accountId: string,
): Promise<LegalDocument[]> {
  const docs = await currentDocuments(db, accountId);
  if (!docs.length) return [];
  const given = await db
    .selectFrom('consents')
    .select('document_id')
    .where('account_id', '=', accountId)
    .where('revoked_at', 'is', null)
    .where(
      'document_id',
      'in',
      docs.map((d) => d.id),
    )
    .execute();
  const ok = new Set(given.map((g) => g.document_id));
  return docs.filter((d) => !ok.has(d.id));
}
