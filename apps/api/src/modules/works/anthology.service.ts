import { Injectable, NotFoundException } from '@nestjs/common';
import type { AnthologyInvitation, AnthologyResponseBody, Ok } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { decryptNullable, encryptField } from '../../core/field-crypto';
import { ageOn } from '../identity/identity.util';
import { WorksBase } from './works-base';

type Db = Kysely<DB> | Transaction<DB>;
const iso = (d: Date | string) => new Date(d).toISOString();
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/**
 * Antolojinin baskı durumunu kilitleyerek okur: izin verme ve geri alma, eşzamanlı "basıldı" işlemiyle yarışmaz
 * (basılmış kitaptaki izin geri alınamaz, basıldıktan sonra yeni izin yazılmaz).
 */
export async function lockAnthology(trx: Transaction<DB>, anthologyId: string) {
  const a = await trx
    .selectFrom('anthologies')
    .select(['status', 'respond_by'])
    .where('id', '=', anthologyId)
    .forUpdate()
    .executeTakeFirstOrThrow();
  if (a.status === 'printed')
    throw apiError(
      409,
      'printed',
      'Antoloji basıldı; izin artık değiştirilemez. Sonraki baskılar için geçerli olur.',
    );
  return a;
}

/** Yanıt süresi dolan davetler "yanıt alınamadı" olur (sayfa açılırken ve yönetim ekranında). */
export async function expireAnthologyInvites(db: Db, now = new Date()): Promise<void> {
  await db
    .updateTable('anthology_items')
    .set({ status: 'no_response' })
    .where('status', '=', 'invited')
    .where('anthology_id', 'in', (eb) =>
      eb.selectFrom('anthologies').select('id').where('respond_by', '<', now),
    )
    .execute();
}

/** Antoloji izni: onay kaydı ve içerik lisansı yazılır, davet "izin verildi" olur. Veli onayında da kullanılır. */
export async function grantAnthology(
  trx: Transaction<DB>,
  o: {
    itemId: string;
    workId: string;
    accountId: string;
    grantedBy: string;
    displayName: string;
    contact: string | null;
    consentId?: string | null;
    guardianLinkId?: string | null;
  },
): Promise<void> {
  let consentId = o.consentId ?? null;
  if (!consentId) {
    const doc = await trx
      .selectFrom('legal_documents')
      .select('id')
      .where('kind', '=', 'anthology_license')
      .orderBy('effective_from', 'desc')
      .limit(1)
      .executeTakeFirst();
    if (!doc)
      throw apiError(
        409,
        'license_text_missing',
        'Antoloji izin metni henüz yayımlanmadı. Koordinatöre bildirin; metin yayımlanınca yeniden deneyin.',
      );
    consentId = (
      await trx
        .insertInto('consents')
        .values({
          account_id: o.accountId,
          document_id: doc.id,
          granted_by_account_id: o.grantedBy === o.accountId ? null : o.grantedBy,
          guardian_link_id: o.guardianLinkId ?? null,
          subject_type: 'anthology_item',
          subject_id: o.itemId,
        })
        .returning('id')
        .executeTakeFirstOrThrow()
    ).id;
  }
  const lic = await trx
    .insertInto('content_licenses')
    .values({ work_id: o.workId, kind: 'anthology', consent_id: consentId })
    .returning('id')
    .executeTakeFirstOrThrow();
  await trx
    .updateTable('anthology_items')
    .set({
      status: 'licensed',
      license_id: lic.id,
      responded_at: new Date(),
      responded_by: o.grantedBy,
      display_name: o.displayName,
      contact_enc: o.contact ? encryptField(o.contact, o.itemId) : null,
    })
    .where('id', '=', o.itemId)
    .execute();
}

/**
 * S-14 antoloji izni (E7). İzin münhasır değildir ve yalnızca bu baskı içindir; baskıdan önce geri alınabilir,
 * basılmış antoloji kapsam dışıdır. 18 yaş altında yanıtı veli verir (V-03); çocuğun kitaptaki adı rumuzudur.
 * Yanıtlanmayan davet süre dolunca "yanıt alınamadı" olur ve eser antolojiye girmez; platformdaki yayın etkilenmez.
 */
@Injectable()
export class AnthologyService {
  constructor(private readonly base: WorksBase) {}

  private get db() {
    return this.base.db;
  }

  private async load(me: string, id: string) {
    if (!UUID.test(id)) throw new NotFoundException();
    await expireAnthologyInvites(this.db, this.base.now());
    const r = await this.db
      .selectFrom('anthology_items as i')
      .innerJoin('anthologies as a', 'a.id', 'i.anthology_id')
      .innerJoin('works as w', 'w.id', 'i.work_id')
      .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
      .innerJoin('accounts as ac', 'ac.id', 'w.author_account_id')
      .select([
        'i.id',
        'i.status',
        'i.display_name',
        'i.work_id',
        'i.license_id',
        'i.anthology_id',
        'a.title as anthology_title',
        'a.scope',
        'a.status as anthology_status',
        'a.respond_by',
        'w.title as work_title',
        'p.pen_name',
        'p.real_name',
        'ac.birth_date',
      ])
      .where('i.id', '=', id)
      .where('w.author_account_id', '=', me)
      .where('i.invited_at', 'is not', null)
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    return { ...r, minor: ageOn(new Date(r.birth_date), this.base.now()) < 18 };
  }

  async invitation(me: string, id: string): Promise<AnthologyInvitation> {
    const r = await this.load(me, id);
    return {
      id: r.id,
      anthologyTitle: r.anthology_title,
      scope: r.scope,
      workTitle: r.work_title,
      respondBy: r.respond_by ? iso(r.respond_by) : null,
      status: r.status as AnthologyInvitation['status'],
      expired: r.status === 'no_response',
      minor: r.minor,
      printed: r.anthology_status === 'printed',
      penName: r.pen_name,
      realName: r.minor ? null : decryptNullable(r.real_name, me),
      displayName: r.display_name,
    };
  }

  async respond(me: string, id: string, b: AnthologyResponseBody): Promise<Ok> {
    const r = await this.load(me, id);
    if (r.minor)
      throw apiError(
        403,
        'guardian_responds',
        'Bu izni veliniz verir. Veli panelindeki onaylar sayfasından yanıtlanır.',
      );
    if (r.status !== 'invited')
      throw apiError(
        409,
        r.status === 'no_response' ? 'expired' : 'already_answered',
        r.status === 'no_response'
          ? 'Yanıt süresi doldu; eser bu antolojiye girmedi. Platformdaki yayın etkilenmez.'
          : 'Bu davete zaten yanıt verdiniz. Gerekirse izni baskıdan önce geri alabilirsiniz.',
      );
    if (r.anthology_status === 'printed')
      throw apiError(409, 'printed', 'Antoloji baskıya girdi; yanıt artık kaydedilmiyor.');
    await this.db.transaction().execute(async (trx) => {
      const book = await lockAnthology(trx, r.anthology_id);
      if (book.respond_by && new Date(book.respond_by) <= this.base.now())
        throw apiError(
          409,
          'expired',
          'Yanıt süresi doldu; eser bu antolojiye girmedi. Platformdaki yayın etkilenmez.',
        );
      const claimed = await trx
        .selectFrom('anthology_items')
        .select('status')
        .where('id', '=', r.id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (claimed.status !== 'invited')
        throw apiError(
          409,
          'already_answered',
          'Bu davete zaten yanıt verildi. Sayfayı yenileyin.',
        );
      if (!b.consent) {
        await trx
          .updateTable('anthology_items')
          .set({ status: 'declined', responded_at: new Date(), responded_by: me })
          .where('id', '=', r.id)
          .execute();
        return;
      }
      const real = decryptNullable(r.real_name, me);
      if (b.displayName === 'real_name' && !real)
        throw apiError(
          400,
          'validation',
          'Profilinizde gerçek ad yok. Rumuzunuzu seçin ya da profilinize adınızı ekleyin.',
          {
            displayName: 'Rumuz seçin.',
          },
        );
      await grantAnthology(trx, {
        itemId: r.id,
        workId: r.work_id,
        accountId: me,
        grantedBy: me,
        displayName: b.displayName === 'real_name' && real ? real : r.pen_name,
        contact: b.contact,
      });
    });
    return { ok: true };
  }

  async withdraw(me: string, id: string): Promise<Ok> {
    const r = await this.load(me, id);
    if (r.status !== 'licensed') throw apiError(409, 'not_licensed', 'Geri alınacak bir izin yok.');
    if (r.anthology_status === 'printed')
      throw apiError(
        409,
        'printed',
        'Antoloji basıldı; basılmış kitap için izin geri alınamaz. Sonraki baskılar için geçerli olur.',
      );
    await this.db.transaction().execute(async (trx) => {
      await lockAnthology(trx, r.anthology_id);
      const now = new Date();
      const item = await trx
        .updateTable('anthology_items')
        .set({ status: 'declined', withdrawn_at: now })
        .where('id', '=', r.id)
        .where('status', '=', 'licensed')
        .returning('id')
        .executeTakeFirst();
      if (!item) throw apiError(409, 'not_licensed', 'Geri alınacak bir izin yok.');
      if (r.license_id) {
        const lic = await trx
          .updateTable('content_licenses')
          .set({ revoked_at: now })
          .where('id', '=', r.license_id)
          .where('revoked_at', 'is', null)
          .returning('consent_id')
          .executeTakeFirst();
        if (lic)
          await trx
            .updateTable('consents')
            .set({ revoked_at: now })
            .where('id', '=', lic.consent_id)
            .execute();
      }
    });
    return { ok: true };
  }
}
