import { Injectable } from '@nestjs/common';
import type { DataOverview, DataRequestBody, SuspensionInfo } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { appealWindow, sanctionSeasonId } from '../../core/appeal-window';
import { InjectDb } from '../../core/db.module';
import { sha256, verifyPassword } from '../../core/secrets';
import { AuthService } from './auth.service';
import { DAY_MS, guardianRules } from './guardian.rules';
import { GuardianService } from './guardian.service';
import { ageOn } from './identity.util';

const iso = (d: Date | string) => new Date(d).toISOString();
const ADULT_AGE = 18;
type Kind = DataOverview['requests'][number]['kind'];

/** H-14 verilerim ve hesap silme, H-15 askı bilgisi. */
@Injectable()
export class DataService {
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly auth: AuthService,
    private readonly guardian: GuardianService,
  ) {}

  /** Talebin konusu hesap: kendisi ya da (veli) bağlı çocuğu. */
  private async target(me: string, childLinkId?: string) {
    if (!childLinkId) return { id: me, child: null as string | null };
    const l = await this.guardian.ownedLink(me, childLinkId);
    return { id: l.child_account_id, child: l.pen_name };
  }

  async overview(me: string, childLinkId?: string): Promise<DataOverview> {
    const t = await this.target(me, childLinkId);
    const a = await this.db
      .selectFrom('accounts')
      .select(['birth_date'])
      .where('id', '=', t.id)
      .executeTakeFirstOrThrow();
    const minor = ageOn(new Date(a.birth_date)) < ADULT_AGE;
    const prof = await this.db
      .selectFrom('profiles')
      .select(['real_name'])
      .where('account_id', '=', t.id)
      .executeTakeFirst();
    const hasWorks = await this.db
      .selectFrom('works')
      .select('id')
      .where('author_account_id', '=', t.id)
      .limit(1)
      .executeTakeFirst();
    const holdings: DataOverview['holdings'] = ['contact', 'birth_date'];
    if (prof) holdings.push('pen_name');
    if (prof?.real_name && !minor) holdings.push('real_name');
    if (hasWorks) holdings.push('works');
    holdings.push('reading', 'votes_comments', 'devices');
    if (minor) holdings.push('guardian');

    const consents = await this.db
      .selectFrom('consents')
      .innerJoin('legal_documents', 'legal_documents.id', 'consents.document_id')
      .select([
        'consents.id',
        'consents.granted_at',
        'legal_documents.title',
        'legal_documents.version',
        'legal_documents.kind',
      ])
      .where('consents.account_id', '=', t.id)
      .where('consents.revoked_at', 'is', null)
      .orderBy('consents.granted_at', 'desc')
      .execute();
    const reqs = await this.db
      .selectFrom('data_requests')
      .selectAll()
      .where('account_id', '=', t.id)
      .where('kind', 'in', ['access', 'export', 'rectify', 'erase'])
      .orderBy('requested_at', 'desc')
      .limit(20)
      .execute();

    const competing = await this.db
      .selectFrom('works')
      .innerJoin('seasons', 'seasons.id', 'works.season_id')
      .select('works.id')
      .where('works.author_account_id', '=', t.id)
      .where('works.is_noncompeting', '=', false)
      .where('works.status', 'in', ['draft', 'active', 'completed', 'incomplete'])
      .where('seasons.status', 'not in', ['draft', 'archived'])
      .limit(1)
      .executeTakeFirst();
    const sanction = await this.db
      .selectFrom('sanctions')
      .select('id')
      .where('account_id', '=', t.id)
      .where('lifted_at', 'is', null)
      .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', new Date())]))
      .limit(1)
      .executeTakeFirst();
    const waitMs = guardianRules.eraseWaitDays * DAY_MS;
    return {
      forChild: t.child,
      holdings,
      consents: consents.map((c) => ({
        id: c.id,
        title: c.title,
        version: c.version,
        grantedAt: iso(c.granted_at),
        revocable: !t.child && !minor && c.kind !== 'guardian_consent',
      })),
      requests: reqs.map((r) => ({
        id: r.id,
        kind: (r.kind === 'access' ? 'export' : r.kind) as Kind,
        status: r.status as DataOverview['requests'][number]['status'],
        requestedAt: iso(r.requested_at),
        dueAt: iso(r.due_at),
        worksChoice: r.works_choice as 'remove' | 'keep_pen_name' | null,
        canWithdraw:
          r.kind === 'erase' &&
          // Veli istediyse yalnızca veli vazgeçer (çocuk kendi ekranında göremez).
          (t.child ? r.requested_by === me : r.requested_by === null || r.requested_by === me) &&
          r.status === 'open' &&
          new Date(r.requested_at).getTime() + waitMs > Date.now(),
      })),
      notices: { competingWork: !!competing, openCase: !!sanction },
      waitDays: guardianRules.eraseWaitDays,
      erasureByGuardianOnly: minor && !t.child,
    };
  }

  async request(me: string, body: DataRequestBody): Promise<void> {
    const t = await this.target(me, body.childLinkId);
    const self = t.id === me;
    const a = await this.db
      .selectFrom('accounts')
      .select(['birth_date', 'password_hash'])
      .where('id', '=', me)
      .executeTakeFirstOrThrow();
    if (self && body.kind === 'erase' && ageOn(new Date(a.birth_date)) < ADULT_AGE)
      throw apiError(
        403,
        'guardian_needed',
        'Çocuk hesabını silme isteğini velisi gönderir. Velinizden veli panelinden istemesini isteyin.',
      );
    // Ele geçirilmiş oturumdan silme istenmesin: şifre girişteki bekleme kuralıyla yeniden doğrulanır.
    const attempt = await this.auth.beginAttempt(sha256(`password:${me}`));
    if (!(await verifyPassword(body.password, a.password_hash)))
      throw apiError(
        400,
        'bad_credentials',
        'Şifre yanlış. Şifrenizi kontrol edip yeniden deneyin.',
        { password: 'Şifre yanlış.' },
      );
    await this.auth.settleAttempt(attempt);
    const dupe = await this.db
      .selectFrom('data_requests')
      .select('id')
      .where('account_id', '=', t.id)
      .where('kind', '=', body.kind)
      .where('status', 'in', ['open', 'in_progress'])
      .executeTakeFirst();
    if (dupe)
      throw apiError(
        409,
        'conflict',
        'Aynı türde açık bir talebiniz zaten var. Sonuçlanmasını bekleyin.',
      );
    await this.db
      .insertInto('data_requests')
      .values({
        account_id: t.id,
        requested_by: self ? null : me,
        kind: body.kind,
        detail: body.detail ?? null,
        works_choice: body.kind === 'erase' ? (body.worksChoice ?? null) : null,
        due_at: new Date(Date.now() + guardianRules.dataDueDays * DAY_MS),
      })
      .execute();
  }

  async withdraw(me: string, id: string): Promise<void> {
    await this.guardian.attach(me);
    const r = await this.db
      .selectFrom('data_requests')
      .select(['id', 'account_id', 'requested_by', 'kind', 'status', 'requested_at'])
      .where('id', '=', id)
      .executeTakeFirst();
    // Talepten yalnızca isteyen vazgeçer: velinin çocuk adına istediği silmeyi çocuk geri çeviremez;
    // veli de bağı geri alındıktan sonra çocuğun talebine dokunamaz.
    const own = r && r.account_id === me && (r.requested_by === null || r.requested_by === me);
    const forChild =
      r &&
      r.account_id !== me &&
      r.requested_by === me &&
      !!(await this.db
        .selectFrom('guardian_links')
        .select('id')
        .where('guardian_account_id', '=', me)
        .where('child_account_id', '=', r.account_id)
        .where('status', '=', 'approved')
        .executeTakeFirst());
    if (!r || !(own || forChild))
      throw apiError(404, 'not_found', 'Talep bulunamadı. Sayfayı yenileyin.');
    if (
      r.kind !== 'erase' ||
      r.status !== 'open' ||
      new Date(r.requested_at).getTime() + guardianRules.eraseWaitDays * DAY_MS <= Date.now()
    )
      throw apiError(
        409,
        'conflict',
        'Bu talepten artık vazgeçilemiyor. Bekleme süresi dolmuş ya da talep işleme alınmış.',
      );
    await this.db
      .updateTable('data_requests')
      .set({ status: 'withdrawn' })
      .where('id', '=', id)
      .where('status', '=', 'open')
      .execute();
  }

  async revokeConsent(me: string, id: string): Promise<void> {
    const a = await this.db
      .selectFrom('accounts')
      .select('birth_date')
      .where('id', '=', me)
      .executeTakeFirstOrThrow();
    if (ageOn(new Date(a.birth_date)) < ADULT_AGE)
      throw apiError(
        403,
        'guardian_needed',
        'Çocuk hesabında onayı yalnızca veli geri alır. Velinizden veli panelinden istemesini isteyin.',
      );
    const r = await this.db
      .updateTable('consents')
      .set({ revoked_at: new Date() })
      .where('id', '=', id)
      .where('account_id', '=', me)
      .where('revoked_at', 'is', null)
      .returning('id')
      .executeTakeFirst();
    if (!r) throw apiError(404, 'not_found', 'Onay bulunamadı. Sayfayı yenileyin.');
  }

  // ---------------------------------------------------------------- H-15
  async suspension(me: string): Promise<SuspensionInfo> {
    const a = await this.db
      .selectFrom('accounts')
      .select('status')
      .where('id', '=', me)
      .executeTakeFirstOrThrow();
    if (a.status !== 'suspended')
      throw apiError(404, 'not_found', 'Hesabınız askıda değil. Ana sayfaya dönebilirsiniz.');
    const s = await this.db
      .selectFrom('sanctions')
      .select(['id', 'note_to_account', 'starts_at', 'ends_at', 'subject_type', 'subject_id'])
      .where('account_id', '=', me)
      .where('kind', '=', 'suspension')
      .where('lifted_at', 'is', null)
      .orderBy('starts_at', 'desc')
      .limit(1)
      .executeTakeFirst();
    if (!s)
      return {
        cause: 'unknown',
        sanctionId: null,
        reason: null,
        startsAt: null,
        endsAt: null,
        appealUntil: null,
        canAppeal: false,
      };
    const { until } = await appealWindow(
      this.db,
      await sanctionSeasonId(this.db, s),
      new Date(s.starts_at),
    );
    return {
      cause: 'suspension',
      sanctionId: s.id,
      reason: s.note_to_account,
      startsAt: iso(s.starts_at),
      endsAt: s.ends_at ? iso(s.ends_at) : null,
      appealUntil: iso(until),
      canAppeal: until.getTime() > Date.now(),
    };
  }
}
