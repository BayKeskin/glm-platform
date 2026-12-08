import { Injectable, Logger } from '@nestjs/common';
import type {
  ConsentDocument,
  GivenApproval,
  GuardianApprovals,
  GuardianConsentPage,
  GuardianDecisionBody,
  GuardianDecisionResponse,
  GuardianInviteBody,
  GuardianInviteState,
  GuardianPanel,
  GuardianRequest,
  GuardianRequestDecisionBody,
  GuardianRevokeBody,
  GuardianVerification,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { decryptField, encryptField } from '../../core/field-crypto';
import { Mailer } from '../../core/mailer';
import { newToken, sha256 } from '../../core/secrets';
import { grantAnthology, lockAnthology } from '../works/anthology.service';
import { DAY_MS, guardianRules } from './guardian.rules';
import { ageOn, maskTarget, normalizeEmail, normalizePhone } from './identity.util';
import { currentDocuments, pendingDocuments } from './legal';

type Relationship = GuardianInviteBody['relationship'];
const iso = (d: Date | string) => new Date(d).toISOString();
const ageGroup = (birth: Date | string) => (ageOn(new Date(birth)) < 14 ? '10-13' : '14-17');
const channelOf = (contact: string) => (contact.includes('@') ? 'email' : 'phone');
const ADULT_AGE = 18;
const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

@Injectable()
export class GuardianService {
  private readonly log = new Logger('Veli');
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly mailer: Mailer,
  ) {}

  // ---------------------------------------------------------------- H-05, H-06: çocuk tarafı
  private async assertWaiting(childId: string) {
    const a = await this.db
      .selectFrom('accounts')
      .select(['status', 'email', 'phone', 'region_code'])
      .where('id', '=', childId)
      .executeTakeFirstOrThrow();
    if (a.status !== 'pending_guardian')
      throw apiError(
        409,
        'conflict',
        'Hesabınız için veli onayı gerekmiyor. Sayfayı yenileyip devam edin.',
      );
    return a;
  }

  private async latestLink(childId: string) {
    return this.db
      .selectFrom('guardian_links')
      .selectAll()
      .where('child_account_id', '=', childId)
      .orderBy('requested_at', 'desc')
      .limit(1)
      .executeTakeFirst();
  }

  async inviteState(childId: string): Promise<GuardianInviteState> {
    const l = await this.latestLink(childId);
    const base = { inviteDays: guardianRules.inviteDays };
    if (!l)
      return {
        ...base,
        status: 'none',
        maskedContact: null,
        relationship: null,
        sentAt: null,
        expiresAt: null,
        resendAt: null,
      };
    const status =
      l.status === 'pending' && new Date(l.expires_at) <= new Date()
        ? 'expired'
        : l.status === 'revoked'
          ? 'none'
          : l.status;
    return {
      ...base,
      status,
      maskedContact: maskTarget(channelOf(l.guardian_contact), l.guardian_contact),
      relationship: (l.relationship as Relationship | null) ?? null,
      sentAt: iso(l.last_sent_at),
      expiresAt: iso(l.expires_at),
      resendAt: iso(new Date(new Date(l.last_sent_at).getTime() + guardianRules.resendWaitMs)),
    };
  }

  /** H-05: yeni davet. Önceki bekleyen davet iptal olur (adres değişikliği de buradan geçer). */
  async invite(childId: string, body: GuardianInviteBody): Promise<GuardianInviteState> {
    const acc = await this.assertWaiting(childId);
    const raw = body.contact.trim();
    const isMail = raw.includes('@');
    const contact = isMail ? normalizeEmail(raw) : normalizePhone(raw, acc.region_code.trim());
    if (!contact || (isMail && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(contact)))
      throw apiError(
        400,
        'validation',
        'Veli adresi geçerli görünmüyor. Yazımı denetleyip yeniden deneyin.',
        { contact: 'Geçerli bir e-posta ya da telefon yazın.' },
      );
    if (contact === acc.email || contact === acc.phone)
      throw apiError(
        400,
        'same_address',
        'Veli adresi kendi hesap adresinizle aynı olamaz. Velinizin ayrı bir e-posta ya da telefonunu yazın.',
        { contact: 'Bu adres hesabınızla aynı.' },
      );
    // Davet adresi başka bir çocuk hesabına aitse veli olamaz (çocuğun kendi ikinci hesabıyla onay).
    const owner = await this.db
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .select(['accounts.birth_date', 'regions.guardian_until_age'])
      .where(isMail ? 'accounts.email' : 'accounts.phone', '=', contact)
      .executeTakeFirst();
    if (owner && ageOn(new Date(owner.birth_date)) < Math.max(owner.guardian_until_age, ADULT_AGE))
      throw apiError(
        400,
        'guardian_minor',
        'Bu adres bir çocuk hesabına ait; veli olarak kullanılamaz. Velinizin kendi adresini yazın.',
        { contact: 'Velinizin kendi adresini yazın.' },
      );

    const token = newToken();
    const id = await this.db.transaction().execute(async (trx) => {
      // Çocuk hesabı kilitlenir: eşzamanlı iki davet sınırı birlikte aşamaz, tek bekleyen davet kuralı
      // (guardian_links_one_pending) 500 yerine sırayla işlenir.
      await this.lockChild(trx, childId);
      await this.assertSendQuota(trx, childId);
      await trx
        .updateTable('guardian_links')
        .set({ status: 'expired', token_enc: null })
        .where('child_account_id', '=', childId)
        .where('status', '=', 'pending')
        .execute();
      const row = await trx
        .insertInto('guardian_links')
        .values({
          child_account_id: childId,
          guardian_contact: contact,
          relationship: body.relationship,
          token_hash: sha256(token),
          expires_at: new Date(Date.now() + guardianRules.inviteDays * DAY_MS),
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await trx
        .updateTable('guardian_links')
        .set({ token_enc: encryptField(token, row.id) })
        .where('id', '=', row.id)
        .execute();
      await trx
        .insertInto('guardian_invite_sends')
        .values({ child_account_id: childId, link_id: row.id })
        .execute();
      return row.id;
    });
    await this.sendInvite(id, contact, token, 'first');
    return this.inviteState(childId);
  }

  async resend(childId: string): Promise<GuardianInviteState> {
    await this.assertWaiting(childId);
    const sent = await this.db.transaction().execute(async (trx) => {
      await this.lockChild(trx, childId);
      const l = await trx
        .selectFrom('guardian_links')
        .selectAll()
        .where('child_account_id', '=', childId)
        .orderBy('requested_at', 'desc')
        .limit(1)
        .executeTakeFirst();
      if (!l || !['pending', 'expired'].includes(l.status) || !l.token_enc)
        throw apiError(
          409,
          'conflict',
          'Yeniden gönderilecek bir davet yok. Veli bilgisini yazarak yeni davet gönderin.',
        );
      const wait = new Date(l.last_sent_at).getTime() + guardianRules.resendWaitMs - Date.now();
      if (wait > 0)
        throw apiError(
          429,
          'resend_wait',
          `Davet az önce gönderildi. ${Math.ceil(wait / 1000)} saniye sonra yeniden deneyin.`,
        );
      await this.assertSendQuota(trx, childId);
      await trx
        .updateTable('guardian_links')
        .set({
          status: 'pending',
          expires_at: new Date(Date.now() + guardianRules.inviteDays * DAY_MS),
          last_sent_at: new Date(),
        })
        .where('id', '=', l.id)
        .execute();
      await trx
        .insertInto('guardian_invite_sends')
        .values({ child_account_id: childId, link_id: l.id })
        .execute();
      return { id: l.id, contact: l.guardian_contact, token: decryptField(l.token_enc, l.id) };
    });
    await this.sendInvite(sent.id, sent.contact, sent.token, 'resend');
    return this.inviteState(childId);
  }

  private async lockChild(trx: Transaction<DB>, childId: string) {
    const a = await trx
      .selectFrom('accounts')
      .select('status')
      .where('id', '=', childId)
      .forUpdate()
      .executeTakeFirstOrThrow();
    if (a.status !== 'pending_guardian')
      throw apiError(
        409,
        'conflict',
        'Hesabınız için veli onayı gerekmiyor. Sayfayı yenileyip devam edin.',
      );
  }

  /** İlk davet ve yeniden gönderme birlikte sayılır (SMS/e-posta ile adres bombalamayı önler). */
  private async assertSendQuota(trx: Transaction<DB>, childId: string) {
    const recent = await trx
      .selectFrom('guardian_invite_sends')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('child_account_id', '=', childId)
      .where('sent_at', '>', new Date(Date.now() - 3_600_000))
      .executeTakeFirstOrThrow();
    if (Number(recent.n) >= guardianRules.invitesPerHour)
      throw apiError(
        429,
        'too_many_invites',
        'Kısa sürede çok fazla davet gönderildi. Bir saat sonra yeniden deneyin.',
      );
  }

  private async sendInvite(
    linkId: string,
    contact: string,
    token: string,
    kind: 'first' | 'resend' | 'reminder',
  ) {
    const lead =
      kind === 'reminder'
        ? 'Hatırlatma: bir çocuğun qLm hesabı sizin onayınızı bekliyor.'
        : 'Bir çocuk qLm hesabı için sizin onayınızı istiyor.';
    await this.mailer.send({
      channel: channelOf(contact),
      to: contact,
      subject: 'qLm: veli onayı bekleniyor',
      body: `${lead} Neleri onaylayacağınızı okuyup karar verebilirsiniz: ${config.webUrl}/veli-onayi/${token} (bağlantı ${guardianRules.inviteDays} gün geçerlidir)`,
    });
    await this.db
      .updateTable('guardian_links')
      .set({ last_sent_at: new Date() })
      .where('id', '=', linkId)
      .execute();
  }

  /** Veli reddettikten sonra çocuğun bilgilendirmeyi görüp hesabı kapatması. */
  async closeAfterRejection(childId: string): Promise<void> {
    await this.assertWaiting(childId);
    const l = await this.latestLink(childId);
    if (l?.status !== 'rejected')
      throw apiError(409, 'conflict', 'Hesabı kapatmak için velinin reddetmesi gerekir.');
    await this.closeAccount(childId);
  }

  private async closeAccount(childId: string) {
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('accounts')
        .set({ status: 'closed', closed_at: new Date() })
        .where('id', '=', childId)
        .where('status', '=', 'pending_guardian')
        .execute();
      await trx
        .updateTable('sessions')
        .set({ revoked_at: new Date() })
        .where('account_id', '=', childId)
        .where('revoked_at', 'is', null)
        .execute();
    });
  }

  // ---------------------------------------------------------------- H-07: veli onay sayfası
  private async linkByToken(token: string) {
    return this.db
      .selectFrom('guardian_links')
      .innerJoin('accounts', 'accounts.id', 'guardian_links.child_account_id')
      .leftJoin('profiles', 'profiles.account_id', 'guardian_links.child_account_id')
      .select([
        'guardian_links.id',
        'guardian_links.status',
        'guardian_links.expires_at',
        'guardian_links.relationship',
        'guardian_links.child_account_id',
        'guardian_links.guardian_contact',
        'accounts.birth_date',
        'accounts.region_code',
        'profiles.pen_name',
      ])
      .where('guardian_links.token_hash', '=', sha256(token))
      .executeTakeFirst();
  }

  private async consentDocuments(childId: string): Promise<ConsentDocument[]> {
    const acc = await this.db
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .select(['accounts.region_code', 'accounts.ui_language', 'regions.default_language'])
      .where('accounts.id', '=', childId)
      .executeTakeFirstOrThrow();
    const rows = await this.db
      .selectFrom('legal_documents')
      .select(['id', 'kind', 'version', 'title', 'body', 'language_code'])
      .where('kind', 'in', ['guardian_consent', 'contest_rules'])
      .where('language_code', 'in', [acc.ui_language, acc.default_language])
      .where((eb) =>
        eb.or([eb('region_code', 'is', null), eb('region_code', '=', acc.region_code)]),
      )
      .where('effective_from', '<=', new Date())
      .orderBy('effective_from', 'desc')
      .execute();
    const pick = (kind: string) =>
      rows.find((r) => r.kind === kind && r.language_code === acc.ui_language) ??
      rows.find((r) => r.kind === kind);
    const own = await currentDocuments(this.db, childId);
    const out: ConsentDocument[] = [];
    for (const kind of ['guardian_consent', 'privacy_notice', 'terms', 'contest_rules'] as const) {
      const r =
        kind === 'privacy_notice' || kind === 'terms'
          ? own.find((d) => d.kind === kind)
          : pick(kind);
      if (r) out.push({ id: r.id, kind, version: r.version, title: r.title, body: r.body });
    }
    return out;
  }

  async consentPage(token: string, viewerId: string | null): Promise<GuardianConsentPage> {
    const empty = (state: 'expired' | 'used'): GuardianConsentPage => ({
      state,
      childPenName: null,
      ageGroup: null,
      relationship: null,
      documents: [],
      method: null,
      viewerAccount: 'anonymous',
      maskedContact: null,
    });
    const l = await this.linkByToken(token);
    if (!l) return empty('used');
    if (l.status === 'pending' && new Date(l.expires_at) <= new Date()) return empty('expired');
    if (l.status === 'expired') return empty('expired');
    if (l.status !== 'pending') return empty('used');
    return {
      state: 'open',
      childPenName: l.pen_name,
      ageGroup: ageGroup(l.birth_date),
      relationship: (l.relationship as Relationship | null) ?? null,
      documents: await this.consentDocuments(l.child_account_id),
      method: await this.method(l.region_code),
      viewerAccount: !viewerId
        ? 'anonymous'
        : (await this.guardianAccount(viewerId, l.guardian_contact, l.child_account_id))
          ? 'matches'
          : 'other',
      maskedContact: maskTarget(channelOf(l.guardian_contact), l.guardian_contact),
    };
  }

  private async method(regionCode: string): Promise<GuardianVerification> {
    const r = await this.db
      .selectFrom('regions')
      .select('guardian_verification')
      .where('code', '=', regionCode)
      .executeTakeFirstOrThrow();
    return r.guardian_verification as GuardianVerification;
  }

  private async isAdult(accountId: string): Promise<boolean> {
    const a = await this.db
      .selectFrom('accounts')
      .select('birth_date')
      .where('id', '=', accountId)
      .where('status', '=', 'active')
      .executeTakeFirst();
    return !!a && ageOn(new Date(a.birth_date)) >= ADULT_AGE;
  }

  /**
   * Hesap, davetin gittiği adresin sahibi etkin yetişkin hesap mı? Hesaptaki e-posta ve telefon yalnızca
   * doğrulamadan sonra yazılır (kayıt ve adres değişikliği), bu yüzden eşleşme adrese ulaşmayı kanıtlar.
   */
  private async guardianAccount(
    accountId: string,
    contact: string,
    childId: string,
  ): Promise<boolean> {
    if (accountId === childId) return false;
    const a = await this.db
      .selectFrom('accounts')
      .select(['birth_date', 'email', 'phone'])
      .where('id', '=', accountId)
      .where('status', '=', 'active')
      .executeTakeFirst();
    return (
      !!a &&
      ageOn(new Date(a.birth_date)) >= ADULT_AGE &&
      (a.email === contact || a.phone === contact)
    );
  }

  async decide(
    token: string,
    body: GuardianDecisionBody,
    viewerId: string | null,
  ): Promise<GuardianDecisionResponse> {
    const l = await this.linkByToken(token);
    if (l?.status !== 'pending' || new Date(l.expires_at) <= new Date())
      throw apiError(
        410,
        'link_closed',
        'Bu onay bağlantısı artık geçerli değil. Çocuğunuzdan yeni bir davet göndermesini isteyin.',
      );
    if (viewerId === l.child_account_id)
      throw apiError(
        403,
        'forbidden',
        'Çocuk kendi hesabı için onay veremez. Bağlantıyı velisine iletin.',
      );
    const method = await this.method(l.region_code);
    const matches =
      !!viewerId && (await this.guardianAccount(viewerId, l.guardian_contact, l.child_account_id));
    // adult_account: onay yalnızca davet adresinin sahibi yetişkin hesapla verilir (çocuk kendi ikinci
    // adresini veli diye yazıp oturumsuz onaylayamaz). Reddetmek hesapsız da olur: zarar vermez.
    if (body.decision === 'approve' && method === 'adult_account' && !matches)
      throw apiError(
        403,
        'guardian_account_needed',
        'Onay için davetin geldiği adresle açılmış bir qLm hesabıyla giriş yapmanız gerekir. Giriş yapın ya da bu adresle hesap açın, sonra bağlantıyı yeniden açın.',
      );
    const guardianId = matches
      ? viewerId
      : viewerId && (await this.isAdult(viewerId))
        ? viewerId
        : null;

    if (body.decision === 'reject') {
      const r = await this.db
        .updateTable('guardian_links')
        .set({
          status: 'rejected',
          decided_at: new Date(),
          guardian_account_id: guardianId,
          token_enc: null,
        })
        .where('id', '=', l.id)
        .where('status', '=', 'pending')
        .returning('id')
        .executeTakeFirst();
      if (!r) throw apiError(410, 'link_closed', 'Bu onay bağlantısı artık geçerli değil.');
      return { decision: 'rejected' };
    }

    const docs = await this.consentDocuments(l.child_account_id);
    await this.db.transaction().execute(async (trx) => {
      // Davet beklerken kapanan (ya da başka yoldan etkinleşen) hesap onayla yeniden açılmaz.
      const child = await trx
        .selectFrom('accounts')
        .select('status')
        .where('id', '=', l.child_account_id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (child.status !== 'pending_guardian')
        throw apiError(410, 'link_closed', 'Bu onay bağlantısı artık geçerli değil.');
      const claimed = await trx
        .updateTable('guardian_links')
        .set({
          status: 'approved',
          decided_at: new Date(),
          guardian_account_id: guardianId,
          guardian_name: encryptField(body.name, l.id),
          verification_method: method,
          // Karar verildi: hatırlatma için tutulan jeton artık gerekmez.
          token_enc: null,
        })
        .where('id', '=', l.id)
        .where('status', '=', 'pending')
        .returning('id')
        .executeTakeFirst();
      if (!claimed) throw apiError(410, 'link_closed', 'Bu onay bağlantısı artık geçerli değil.');
      for (const d of docs)
        await trx
          .insertInto('consents')
          .values({
            account_id: l.child_account_id,
            document_id: d.id,
            granted_by_account_id: guardianId,
            guardian_link_id: l.id,
          })
          .execute();
      // Profil (rumuz) önceden kurulmuştur; metinleri veli onayladığından çocuk H-09'u yinelemez.
      await trx
        .updateTable('accounts')
        .set({ status: 'active' })
        .where('id', '=', l.child_account_id)
        .where('status', '=', 'pending_guardian')
        .execute();
    });
    return { decision: 'approved' };
  }

  // ---------------------------------------------------------------- veli hesabı
  /** Davet adresiyle kayıtlı yetişkin hesabı, onaylanmış bağlara sahip çıkar (adres kayıtta doğrulanmıştır). */
  async attach(accountId: string): Promise<void> {
    const a = await this.db
      .selectFrom('accounts')
      .select(['email', 'phone', 'birth_date', 'status'])
      .where('id', '=', accountId)
      .executeTakeFirst();
    if (a?.status !== 'active' || ageOn(new Date(a.birth_date)) < ADULT_AGE) return;
    const contacts = [a.email, a.phone].filter((c): c is string => !!c);
    if (!contacts.length) return;
    await this.db
      .updateTable('guardian_links')
      .set({ guardian_account_id: accountId })
      .where('status', '=', 'approved')
      .where('guardian_account_id', 'is', null)
      .where('guardian_contact', 'in', contacts)
      .where('child_account_id', '!=', accountId)
      .execute();
  }

  private async myLinks(accountId: string) {
    await this.attach(accountId);
    return this.db
      .selectFrom('guardian_links')
      .innerJoin('accounts', 'accounts.id', 'guardian_links.child_account_id')
      .innerJoin('profiles', 'profiles.account_id', 'guardian_links.child_account_id')
      .select([
        'guardian_links.id as linkId',
        'guardian_links.child_account_id as childId',
        'guardian_links.decided_at',
        'profiles.pen_name',
        'accounts.birth_date',
        'accounts.status',
        'accounts.timezone',
      ])
      .where('guardian_links.guardian_account_id', '=', accountId)
      .where('guardian_links.status', '=', 'approved')
      .orderBy('guardian_links.decided_at')
      .execute();
  }

  /** Bağ veliye ait mi; çocuk hesabını döner. */
  async ownedLink(accountId: string, linkId: string) {
    await this.attach(accountId);
    const l = await this.db
      .selectFrom('guardian_links')
      .innerJoin('profiles', 'profiles.account_id', 'guardian_links.child_account_id')
      .select([
        'guardian_links.id',
        'guardian_links.child_account_id',
        'guardian_links.status',
        'profiles.pen_name',
      ])
      .where('guardian_links.id', '=', linkId)
      .where('guardian_links.guardian_account_id', '=', accountId)
      .executeTakeFirst();
    if (l?.status !== 'approved')
      throw apiError(
        404,
        'not_found',
        'Bu çocuk hesabı bulunamadı. Veli panelinden yeniden seçin.',
      );
    return l;
  }

  private async termsRequests(links: Awaited<ReturnType<GuardianService['myLinks']>>) {
    const out: (GuardianRequest & { linkId: string })[] = [];
    for (const l of links) {
      if (l.status !== 'active') continue;
      for (const d of await pendingDocuments(this.db, l.childId))
        out.push({
          linkId: l.linkId,
          id: `terms.${l.linkId}.${d.id}`,
          kind: 'terms',
          childPenName: l.pen_name,
          title: `${d.title} (sürüm ${d.version})`,
          detail: d.changeSummary,
          announceName: null,
          dueAt: null,
        });
    }
    return out;
  }

  private async pendingRows(linkIds: string[]) {
    if (!linkIds.length) return [];
    return this.db
      .selectFrom('guardian_requests')
      .selectAll()
      .where('link_id', 'in', linkIds)
      .where('status', '=', 'pending')
      .where('due_at', '>', new Date())
      .orderBy('created_at')
      .execute();
  }

  async panel(accountId: string): Promise<GuardianPanel> {
    const links = await this.myLinks(accountId);
    const terms = await this.termsRequests(links);
    const rows = await this.pendingRows(links.map((l) => l.linkId));
    const children = [];
    for (const l of links) {
      const act = await this.db
        .selectFrom('reader_daily_activity')
        .select([
          sql<string | null>`max(activity_date)::text`.as('last'),
          sql<string>`coalesce(sum(active_seconds) filter (where activity_date >= current_date - 6), 0)`.as(
            'secs',
          ),
          sql<string>`coalesce(sum(parts_read) filter (where activity_date >= current_date - 6), 0)`.as(
            'parts',
          ),
        ])
        .where('account_id', '=', l.childId)
        .executeTakeFirstOrThrow();
      const pending =
        terms.filter((t) => t.linkId === l.linkId).length +
        rows.filter((r) => r.link_id === l.linkId).length;
      children.push({
        linkId: l.linkId,
        penName: l.pen_name,
        ageGroup: ageGroup(l.birth_date),
        status:
          l.status === 'active'
            ? ('active' as const)
            : l.status === 'suspended'
              ? ('suspended' as const)
              : ('setting_up' as const),
        lastActiveOn: act.last,
        minutesLast7Days: Math.round(Number(act.secs) / 60),
        partsReadLast7Days: Number(act.parts),
        pendingRequests: pending,
      });
    }
    return { children, pendingRequests: children.reduce((n, c) => n + c.pendingRequests, 0) };
  }

  async approvals(accountId: string): Promise<GuardianApprovals> {
    const links = await this.myLinks(accountId);
    const names = new Map(links.map((l) => [l.linkId, l.pen_name]));
    const given: GivenApproval[] = links.map((l) => ({
      id: l.linkId,
      type: 'link',
      childPenName: l.pen_name,
      title: 'Hesap açma onayı',
      grantedAt: iso(l.decided_at ?? new Date()),
    }));
    const extra = await this.db
      .selectFrom('consents')
      .innerJoin('legal_documents', 'legal_documents.id', 'consents.document_id')
      .select([
        'consents.id',
        'consents.account_id',
        'consents.granted_at',
        'legal_documents.title',
      ])
      .where('consents.granted_by_account_id', '=', accountId)
      .where('consents.revoked_at', 'is', null)
      .where('legal_documents.kind', 'in', ['anthology_license', 'public_name_consent'])
      .orderBy('consents.granted_at', 'desc')
      .execute();
    const byChild = new Map(links.map((l) => [l.childId, l.pen_name]));
    for (const c of extra)
      given.push({
        id: c.id,
        type: 'consent',
        childPenName: byChild.get(c.account_id) ?? '',
        title: c.title,
        grantedAt: iso(c.granted_at),
      });
    const requests: GuardianRequest[] = (await this.termsRequests(links)).map(
      ({ linkId: _l, ...r }) => r,
    );
    for (const r of await this.pendingRows([...names.keys()]))
      requests.push({
        id: r.id,
        kind: r.kind as GuardianRequest['kind'],
        childPenName: names.get(r.link_id) ?? '',
        title: requestTitle(r.kind),
        detail: r.detail,
        announceName: r.announce_name,
        dueAt: iso(r.due_at),
      });
    return { given, requests };
  }

  async decideRequest(accountId: string, body: GuardianRequestDecisionBody): Promise<void> {
    const parts = body.requestId.split('.');
    if (parts[0] === 'terms' && parts.length === 3) {
      const [, linkId, docId] = parts as [string, string, string];
      if (!UUID_RE.test(linkId) || !UUID_RE.test(docId))
        throw apiError(404, 'not_found', 'Talep bulunamadı. Sayfayı yenileyin.');
      const l = await this.ownedLink(accountId, linkId);
      const pending = await pendingDocuments(this.db, l.child_account_id);
      if (!pending.some((d) => d.id === docId))
        throw apiError(409, 'conflict', 'Bu talep zaten yanıtlanmış. Sayfayı yenileyin.');
      // Reddedilen sürüm onaylanmış sayılmaz; çocuk yalnızca okuyabilir, talep bekler (varsayılan: izin yok).
      if (body.decision === 'approve')
        await this.db
          .insertInto('consents')
          .values({
            account_id: l.child_account_id,
            document_id: docId,
            granted_by_account_id: accountId,
            guardian_link_id: l.id,
          })
          .execute();
      return;
    }
    const r = UUID_RE.test(body.requestId)
      ? await this.db
          .selectFrom('guardian_requests')
          .selectAll()
          .where('id', '=', body.requestId)
          .executeTakeFirst()
      : undefined;
    if (!r) throw apiError(404, 'not_found', 'Talep bulunamadı. Sayfayı yenileyin.');
    const l = await this.ownedLink(accountId, r.link_id);
    if (r.status !== 'pending' || new Date(r.due_at) <= new Date())
      throw apiError(
        409,
        'conflict',
        'Bu talebin yanıt süresi dolmuş ya da talep yanıtlanmış. Sayfayı yenileyin.',
      );
    if (body.decision === 'approve' && r.kind === 'public_name' && !body.announceName)
      throw apiError(
        400,
        'validation',
        'Ödülde ilan edilecek adın yazımını girin. Adı yazıp yeniden onaylayın.',
        { announceName: 'İlan edilecek adı yazın.' },
      );
    await this.db.transaction().execute(async (trx) => {
      // Aynı talebe eşzamanlı iki yanıttan yalnızca biri işlenir (çift onay kaydı olmaz).
      const claimed = await trx
        .updateTable('guardian_requests')
        .set({
          status: body.decision === 'approve' ? 'approved' : 'rejected',
          decided_at: new Date(),
          decided_by: accountId,
          announce_name:
            body.decision === 'approve' ? (body.announceName ?? r.announce_name) : null,
        })
        .where('id', '=', r.id)
        .where('status', '=', 'pending')
        .returning('id')
        .executeTakeFirst();
      if (!claimed)
        throw apiError(409, 'conflict', 'Bu talep zaten yanıtlanmış. Sayfayı yenileyin.');
      const docKind =
        r.kind === 'anthology'
          ? 'anthology_license'
          : r.kind === 'public_name'
            ? 'public_name_consent'
            : null;
      if (body.decision === 'approve' && docKind) {
        const doc = await trx
          .selectFrom('legal_documents')
          .select('id')
          .where('kind', '=', docKind)
          .orderBy('effective_from', 'desc')
          .limit(1)
          .executeTakeFirst();
        const consent = doc
          ? await trx
              .insertInto('consents')
              .values({
                account_id: l.child_account_id,
                document_id: doc.id,
                granted_by_account_id: accountId,
                guardian_link_id: l.id,
                subject_type: r.subject_type,
                subject_id: r.subject_id,
              })
              .returning('id')
              .executeTakeFirst()
          : undefined;
        // Antoloji izni (E7): veli onayı daveti "izin verildi" yapar; çocuğun kitaptaki adı rumuzudur.
        if (r.kind === 'anthology' && r.subject_type === 'anthology_item' && r.subject_id) {
          const item = await trx
            .selectFrom('anthology_items as i')
            .innerJoin('works as w', 'w.id', 'i.work_id')
            .innerJoin('anthologies as a', 'a.id', 'i.anthology_id')
            .select([
              'i.id',
              'i.status',
              'i.work_id',
              'i.anthology_id',
              'a.status as anthology_status',
            ])
            .where('i.id', '=', r.subject_id)
            .where('w.author_account_id', '=', l.child_account_id)
            .forUpdate('i')
            .executeTakeFirst();
          if (item?.status === 'invited' && item.anthology_status !== 'printed') {
            await lockAnthology(trx, item.anthology_id);
            await grantAnthology(trx, {
              itemId: item.id,
              workId: item.work_id,
              accountId: l.child_account_id,
              grantedBy: accountId,
              displayName: l.pen_name,
              contact: null,
              consentId: consent?.id ?? null,
              guardianLinkId: l.id,
            });
          }
        }
        // Ödülde ad ilanı (E5): velinin yazdığı ad, ödülün ilan adı olur
        if (r.kind === 'public_name' && r.subject_type === 'work' && r.subject_id)
          await trx
            .updateTable('awards')
            .set({
              public_name: body.announceName ?? r.announce_name,
              public_name_consent_id: consent?.id ?? null,
            })
            .where('work_id', '=', r.subject_id)
            .where('revoked_at', 'is', null)
            .execute();
      }
      // Veli antoloji iznini vermedi: eser antolojiye girmez, platformdaki yayın etkilenmez.
      if (
        body.decision === 'reject' &&
        r.kind === 'anthology' &&
        r.subject_type === 'anthology_item' &&
        r.subject_id
      )
        await trx
          .updateTable('anthology_items')
          .set({ status: 'declined', responded_at: new Date(), responded_by: accountId })
          .where('id', '=', r.subject_id)
          .where('status', '=', 'invited')
          .execute();
    });
  }

  async revoke(accountId: string, body: GuardianRevokeBody): Promise<void> {
    if (body.type === 'consent') {
      // Yalnızca V-03'te tek tek verilen onaylar (antoloji, ad ilanı) ayrı geri alınır; hesap açılışında
      // verilen metin onayları bağla birlikte geri alınır (çocuk şartsız etkin kalmasın).
      const r = await this.db
        .updateTable('consents')
        .set({ revoked_at: new Date() })
        .where('id', '=', body.id)
        .where('granted_by_account_id', '=', accountId)
        .where('revoked_at', 'is', null)
        .where('document_id', 'in', (eb) =>
          eb
            .selectFrom('legal_documents')
            .select('id')
            .where('kind', 'in', ['anthology_license', 'public_name_consent']),
        )
        .returning('id')
        .executeTakeFirst();
      if (!r) throw apiError(404, 'not_found', 'Onay bulunamadı. Sayfayı yenileyin.');
      return;
    }
    const l = await this.ownedLink(accountId, body.id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('guardian_links')
        .set({ status: 'revoked', decided_at: new Date() })
        .where('id', '=', l.id)
        .execute();
      await trx
        .updateTable('consents')
        .set({ revoked_at: new Date() })
        .where('guardian_link_id', '=', l.id)
        .where('revoked_at', 'is', null)
        .execute();
      // Çocuk yeniden veli adımına döner: yalnızca okur, yazamaz (A2).
      await trx
        .updateTable('accounts')
        .set({ status: 'pending_guardian' })
        .where('id', '=', l.child_account_id)
        .where('status', 'in', ['active', 'suspended'])
        .execute();
      if (body.works === 'remove')
        await trx
          .insertInto('data_requests')
          .values({
            account_id: l.child_account_id,
            requested_by: accountId,
            kind: 'work_removal',
            detail: 'Veli onayı geri alındı; veli yayımlanmış eserlerin kaldırılmasını seçti.',
            due_at: new Date(Date.now() + guardianRules.dataDueDays * DAY_MS),
          })
          .execute();
    });
  }

  // ---------------------------------------------------------------- arka plan: süre, hatırlatma, kapanış
  async tick(): Promise<void> {
    const now = new Date();
    await this.db
      .updateTable('guardian_links')
      .set({ status: 'expired' })
      .where('status', '=', 'pending')
      .where('expires_at', '<=', now)
      .execute();
    await this.db
      .updateTable('guardian_requests')
      .set({ status: 'expired' })
      .where('status', '=', 'pending')
      .where('due_at', '<=', now)
      .execute();
    const pending = await this.db
      .selectFrom('guardian_links')
      .select(['id', 'guardian_contact', 'token_enc', 'reminder_count', 'requested_at'])
      .where('status', '=', 'pending')
      .where('token_enc', 'is not', null)
      .where('reminder_count', '<', guardianRules.reminderDays.length)
      .execute();
    for (const l of pending) {
      const day = guardianRules.reminderDays[l.reminder_count];
      if (day === undefined || new Date(l.requested_at).getTime() + day * DAY_MS > now.getTime())
        continue;
      const claimed = await this.db
        .updateTable('guardian_links')
        .set({ reminder_count: l.reminder_count + 1 })
        .where('id', '=', l.id)
        .where('reminder_count', '=', l.reminder_count)
        .returning('id')
        .executeTakeFirst();
      if (!claimed || !l.token_enc) continue;
      await this.sendInvite(
        l.id,
        l.guardian_contact,
        decryptField(l.token_enc, l.id),
        'reminder',
      ).catch((e) => this.log.error(`Hatırlatma gönderilemedi: ${e}`));
    }
    const stale = await this.db
      .selectFrom('guardian_links')
      .select('child_account_id')
      .where('status', '=', 'rejected')
      .where('decided_at', '<=', new Date(now.getTime() - guardianRules.rejectedCloseDays * DAY_MS))
      .execute();
    for (const l of stale) {
      const newer = await this.latestLink(l.child_account_id);
      if (newer?.status === 'rejected') await this.closeAccount(l.child_account_id);
    }
  }
}

function requestTitle(kind: string): string {
  switch (kind) {
    case 'anthology':
      return 'Antoloji izni';
    case 'public_name':
      return 'Ödülde gerçek adın ilanı';
    default:
      return 'Atölye katılımı';
  }
}
