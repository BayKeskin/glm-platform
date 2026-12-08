import { Injectable, Logger } from '@nestjs/common';
import type {
  DataEraseBody,
  DataExportFile,
  DataRemoveWorkBody,
  DataRequestAdminItem,
  DataRequestsPage,
  DataResolveBody,
  ErasePreview,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { decryptNullable } from '../../core/field-crypto';
import { guardianRules } from '../identity/guardian.rules';
import { ageOn } from '../identity/identity.util';
import { NotifyService } from '../notify/notify.service';
import { type Actor, AdminBase, uuid } from '../program/admin-base';
import { ContentActions } from '../review/content-actions';
import { DAY_MS, protectionRules } from './rules';

const iso = (d: Date | string) => new Date(d).toISOString();
type Trx = Transaction<DB>;
const ADULT = 18;

/** K-13 (veri tarafı): erişim ve dışa aktarma, düzeltme, silme (A5) ve eser kaldırma talepleri (B8). */
@Injectable()
export class DataRequestsService {
  private readonly log = new Logger('VeriTalebi');
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly actions: ContentActions,
    private readonly notify: NotifyService,
  ) {}

  /** Görüntüleme: hukuk, veri, koordinatör, Üstad. İşlem: veri sorumlusu hariç. */
  async access(me: string) {
    const r = await this.base.need(me, 'legal_officer', 'data_officer', 'coordinator', 'ustad');
    const act = ['legal_officer', 'coordinator', 'ustad'].some((x) => r.has(x as never));
    return { actor: { accountId: me, role: r.role } as Actor, canAct: act };
  }
  async actor(me: string): Promise<Actor> {
    const a = await this.access(me);
    if (!a.canAct)
      throw apiError(403, 'forbidden', 'Bu işlem için yetkiniz yok. Hukuk sorumlusuna başvurun.');
    return a.actor;
  }

  // ---------------------------------------------------------------- liste
  async preview(
    r: { id: string; account_id: string; works_choice: string | null; requested_at: Date },
    now: Date,
  ): Promise<ErasePreview> {
    const count = async (q: Promise<{ n: string } | undefined>) => Number((await q)?.n ?? 0);
    const c = (t: keyof DB, col: string, id: string) =>
      count(
        this.db
          .selectFrom(t as 'sanctions')
          .select((eb) => eb.fn.countAll<string>().as('n'))
          .where(col as 'account_id', '=', id)
          .executeTakeFirst(),
      );
    const id = r.account_id;
    const [works, awards, sanctions, appeals, cases, decisions, revisions, audit, competing, open] =
      await Promise.all([
        c('works', 'author_account_id', id),
        count(
          this.db
            .selectFrom('awards as a')
            .innerJoin('works as w', 'w.id', 'a.work_id')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('w.author_account_id', '=', id)
            .executeTakeFirst(),
        ),
        c('sanctions', 'account_id', id),
        c('appeals', 'appellant_account_id', id),
        c('safeguarding_cases', 'subject_account_id', id),
        count(
          this.db
            .selectFrom('review_decisions as d')
            .innerJoin('submissions as s', 's.id', 'd.submission_id')
            .innerJoin('work_parts as p', 'p.id', 's.part_id')
            .innerJoin('works as w', 'w.id', 'p.work_id')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('w.author_account_id', '=', id)
            .executeTakeFirst(),
        ),
        c('part_revisions', 'created_by', id),
        count(
          this.db
            .selectFrom('audit_log')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('actor_account_id', '=', id)
            .executeTakeFirst(),
        ),
        this.db
          .selectFrom('works as w')
          .innerJoin('seasons as s', 's.id', 'w.season_id')
          .select('w.id')
          .where('w.author_account_id', '=', id)
          .where('w.is_noncompeting', '=', false)
          .where('w.status', 'in', ['draft', 'active', 'completed', 'incomplete'])
          .where('s.status', 'not in', ['draft', 'archived'])
          .limit(1)
          .executeTakeFirst(),
        this.openMatters(id),
      ]);
    const waitEnds = new Date(
      new Date(r.requested_at).getTime() + guardianRules.eraseWaitDays * DAY_MS,
    );
    return {
      waitEndsAt: iso(waitEnds),
      waitOver: waitEnds.getTime() <= now.getTime(),
      competingWork: !!competing,
      worksChoice: r.works_choice as ErasePreview['worksChoice'],
      works,
      retained: [
        { key: 'revisions', count: revisions },
        { key: 'decisions', count: decisions },
        { key: 'sanctions', count: sanctions },
        { key: 'appeals', count: appeals },
        { key: 'safeguarding', count: cases },
        { key: 'awards', count: awards },
        { key: 'audit', count: audit },
      ].filter((x) => x.count > 0),
      openMatters: open,
    };
  }

  /** Açık itiraz, geçerli yaptırım ya da koruma vakası. */
  private async openMatters(accountId: string): Promise<boolean> {
    const now = new Date();
    const [a, s, c] = await Promise.all([
      this.db
        .selectFrom('appeals')
        .select('id')
        .where('appellant_account_id', '=', accountId)
        .where('status', 'in', ['submitted', 'under_review'])
        .limit(1)
        .executeTakeFirst(),
      this.db
        .selectFrom('sanctions')
        .select('id')
        .where('account_id', '=', accountId)
        .where('lifted_at', 'is', null)
        .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
        .limit(1)
        .executeTakeFirst(),
      this.db
        .selectFrom('safeguarding_cases')
        .select('id')
        .where('subject_account_id', '=', accountId)
        .where('status', '!=', 'closed')
        .limit(1)
        .executeTakeFirst(),
    ]);
    return !!(a || s || c);
  }

  async list(me: string): Promise<Pick<DataRequestsPage, 'requests' | 'canAct' | 'eraseWaitDays'>> {
    const { canAct } = await this.access(me);
    const now = this.base.now();
    const rows = await this.db
      .selectFrom('data_requests as d')
      .innerJoin('profiles as p', 'p.account_id', 'd.account_id')
      .leftJoin('works as w', 'w.id', 'd.work_id')
      .select([
        'd.id',
        'd.account_id',
        'd.kind',
        'd.status',
        'd.requested_at',
        'd.due_at',
        'd.requested_by',
        'd.detail',
        'd.result_note',
        'd.works_choice',
        'd.export_prepared_at',
        'p.pen_name',
        'w.title as work_title',
      ])
      // Çözülmemiş olanlar son tarihe göre; sonuçlananlar arkada, yakın tarihli.
      .orderBy(sql`(d.status in ('completed','rejected','withdrawn'))`)
      .orderBy('d.due_at')
      .limit(200)
      .execute();
    const items: DataRequestAdminItem[] = [];
    for (const r of rows) {
      const open = r.status === 'open' || r.status === 'in_progress';
      items.push({
        id: r.id,
        kind: r.kind as DataRequestAdminItem['kind'],
        penName: r.pen_name,
        status: r.status as DataRequestAdminItem['status'],
        requestedAt: iso(r.requested_at),
        dueAt: iso(r.due_at),
        urgent:
          open &&
          new Date(r.due_at).getTime() - now.getTime() <= protectionRules.dataWarnDays * DAY_MS,
        byGuardian: r.requested_by !== null,
        detail: r.detail,
        workTitle: r.work_title,
        resultNote: r.result_note,
        hasExport: r.export_prepared_at !== null,
        erase: r.kind === 'erase' && open ? await this.preview({ ...r, id: r.id }, now) : null,
      });
    }
    return { requests: items, canAct, eraseWaitDays: guardianRules.eraseWaitDays };
  }

  private async open(id: string, kinds: string[]) {
    const r = await this.db
      .selectFrom('data_requests')
      .selectAll()
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!r)
      throw apiError(404, 'not_found', 'Talep bulunamadı. Listeyi yenileyip yeniden deneyin.');
    if (!kinds.includes(r.kind))
      throw apiError(
        409,
        'wrong_kind',
        'Bu işlem bu tür talep için geçerli değil. Talebin türünü kontrol edin.',
      );
    if (r.status !== 'open' && r.status !== 'in_progress')
      throw apiError(
        409,
        'request_closed',
        'Bu talep sonuçlandı ya da geri çekildi. Listeyi yenileyin.',
      );
    return r;
  }

  // ---------------------------------------------------------------- veri dosyası (erişim, dışa aktarma)
  /** Hesabın verilerini toplar. 18 yaş altında gerçek ad yoktur (kural 4); şifre ve doğrulama gizleri dışarıda. */
  private async collect(accountId: string) {
    const a = await this.db
      .selectFrom('accounts')
      .select([
        'id',
        'email',
        'phone',
        'birth_date',
        'region_code',
        'ui_language',
        'timezone',
        'created_at',
      ])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    const minor = ageOn(new Date(a.birth_date)) < ADULT;
    const prof = await this.db
      .selectFrom('profiles')
      .select(['pen_name', 'real_name', 'bio', 'content_languages'])
      .where('account_id', '=', accountId)
      .executeTakeFirst();
    const [
      works,
      consents,
      comments,
      votes,
      follows,
      list,
      progress,
      devices,
      sanctions,
      guardian,
    ] = await Promise.all([
      this.db
        .selectFrom('works')
        .select([
          'id',
          'title',
          'synopsis',
          'status',
          'genre_code',
          'level_code',
          'language_code',
          'created_at',
        ])
        .where('author_account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('consents')
        .innerJoin('legal_documents', 'legal_documents.id', 'consents.document_id')
        .select([
          'legal_documents.kind',
          'legal_documents.version',
          'consents.granted_at',
          'consents.revoked_at',
        ])
        .where('consents.account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('comments')
        .select([
          'id',
          'part_id',
          'liked_aspect',
          'improvable_aspect',
          'reply_body',
          'status',
          'created_at',
        ])
        .where('author_account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('votes')
        .select([
          'work_id',
          'part_id',
          'kind',
          'q_theme',
          'q_thought',
          'q_recommend',
          'status',
          'created_at',
        ])
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('follows')
        .select(['work_id', 'notify', 'created_at'])
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('reading_list_items')
        .select(['work_id', 'added_at'])
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('reading_progress')
        .select(['part_id', 'max_scroll_pct', 'active_seconds', 'verified_read', 'updated_at'])
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('devices')
        .select(['platform', 'first_seen_at', 'last_seen_at'])
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('sanctions')
        .select(['kind', 'reason_code', 'note_to_account', 'starts_at', 'ends_at', 'lifted_at'])
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('guardian_links')
        .select(['status', 'relationship', 'requested_at', 'decided_at'])
        .where('child_account_id', '=', accountId)
        .execute(),
    ]);
    // Eserlerin güncel metni: yazarın kendi içeriği; her bölümün son sürümü.
    const parts = works.length
      ? await this.db
          .selectFrom('work_parts as p')
          .innerJoin('part_revisions as v', (j) =>
            j
              .onRef('v.part_id', '=', 'p.id')
              .on(
                'v.revision_no',
                '=',
                sql<number>`(select max(revision_no) from part_revisions where part_id = p.id)`,
              ),
          )
          .select(['p.work_id', 'p.part_no', 'p.title', 'p.status', 'v.body_text', 'v.created_at'])
          .where(
            'p.work_id',
            'in',
            works.map((w) => w.id),
          )
          .orderBy('p.work_id')
          .orderBy('p.part_no')
          .execute()
      : [];
    return {
      hazirlanma: new Date().toISOString(),
      hesap: {
        eposta: a.email,
        telefon: a.phone,
        dogumTarihi: a.birth_date,
        bolge: a.region_code,
        dil: a.ui_language,
        saatDilimi: a.timezone,
        olusturulma: a.created_at,
      },
      profil: prof && {
        rumuz: prof.pen_name,
        gercekAd: minor ? null : decryptNullable(prof.real_name, accountId),
        hakkinda: prof.bio,
        icerikDilleri: prof.content_languages,
      },
      eserler: works.map((w) => ({
        ...w,
        bolumler: parts.filter((p) => p.work_id === w.id).map(({ work_id: _w, ...p }) => p),
      })),
      onaylar: consents,
      yorumlar: comments,
      oylar: votes,
      takipler: follows,
      okumaListesi: list,
      okumaIlerlemesi: progress,
      cihazlar: devices,
      yaptirimlar: sanctions,
      veliBagi: guardian,
    };
  }

  async prepare(me: string, id: string): Promise<Ok> {
    const actor = await this.actor(me);
    const r = await this.open(id, ['access', 'export']);
    const data = await this.collect(r.account_id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('data_requests')
        .set({
          export_data: JSON.stringify(data),
          export_prepared_at: this.base.now(),
          status: 'in_progress',
          handled_by: me,
        })
        .where('id', '=', r.id)
        .execute();
      await this.base.audit(trx, actor, 'data.export_prepare', 'data_request', r.id);
    });
    return { ok: true };
  }

  async download(me: string, id: string): Promise<DataExportFile> {
    const actor = await this.actor(me);
    const r = await this.db
      .selectFrom('data_requests')
      .select(['id', 'export_data', 'kind'])
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!r?.export_data)
      throw apiError(
        404,
        'not_found',
        'Bu talep için hazırlanmış dosya yok. Önce veri dosyasını hazırlayın.',
      );
    // Kişisel verinin kendisi: her indirme kayda düşer.
    await this.base.audit(this.db, actor, 'data.export_download', 'data_request', r.id);
    return {
      filename: `veri-${r.id.slice(0, 8)}.json`,
      content: JSON.stringify(r.export_data, null, 2),
    };
  }

  // ---------------------------------------------------------------- sonuç
  /** Erişim, dışa aktarma ve düzeltme talebini sonuçlandırır. Silme ve eser kaldırma kendi yolundan geçer. */
  async resolve(me: string, id: string, b: DataResolveBody): Promise<Ok> {
    const actor = await this.actor(me);
    const r = await this.open(id, ['access', 'export', 'rectify', 'erase', 'work_removal']);
    // Silme ve eser kaldırma yalnızca kendi yolundan tamamlanır; burada yalnızca reddedilebilir.
    if (b.result === 'completed' && (r.kind === 'erase' || r.kind === 'work_removal'))
      throw apiError(
        409,
        'wrong_kind',
        'Bu talep kendi işlem düğmesiyle tamamlanır. Silmeyi ya da eser kaldırmayı oradan uygulayın.',
      );
    if (b.result === 'completed' && r.kind !== 'rectify' && !r.export_prepared_at)
      throw apiError(
        409,
        'prepare_first',
        'Teslimden önce veri dosyasını hazırlayın. Dosya olmadan talep tamamlanmış sayılmaz.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('data_requests')
        .set({
          status: b.result,
          completed_at: this.base.now(),
          handled_by: me,
          result_note: b.note,
          // Teslimden sonra kişisel veri kopyası tutulmaz.
          export_data: null,
        })
        .where('id', '=', r.id)
        .execute();
      await this.base.audit(trx, actor, `data.${b.result}`, 'data_request', r.id, {
        old: { status: r.status },
        new: { status: b.result, kind: r.kind },
        reason: b.note,
      });
    });
    return { ok: true };
  }

  // ---------------------------------------------------------------- eser kaldırma (B8)
  async removeWork(me: string, id: string, b: DataRemoveWorkBody): Promise<Ok> {
    const actor = await this.actor(me);
    const r = await this.open(id, ['work_removal']);
    if (!r.work_id)
      throw apiError(409, 'no_work', 'Talepte eser yok. Talebi reddedip nedenini yazın.');
    const w = await this.db
      .selectFrom('works')
      .select(['id', 'title', 'status'])
      .where('id', '=', r.work_id)
      .executeTakeFirstOrThrow();
    await this.db.transaction().execute(async (trx) => {
      if (['active', 'completed', 'incomplete'].includes(w.status))
        await this.actions.removeWork(trx, w.id, b.note, me);
      await trx
        .updateTable('data_requests')
        .set({
          status: 'completed',
          completed_at: this.base.now(),
          handled_by: me,
          result_note: b.note,
        })
        .where('id', '=', r.id)
        .execute();
      await this.base.audit(trx, actor, 'data.work_removal', 'data_request', r.id, {
        new: { workId: w.id },
        reason: b.note,
      });
    });
    await this.notify.closeFollows(w.id, w.title, 'removed');
    return { ok: true };
  }

  // ---------------------------------------------------------------- silme (A5)
  async erase(me: string, id: string, b: DataEraseBody): Promise<Ok> {
    const actor = await this.actor(me);
    const r = await this.open(id, ['erase']);
    const now = this.base.now();
    const waitEnds = new Date(r.requested_at).getTime() + guardianRules.eraseWaitDays * DAY_MS;
    if (waitEnds > now.getTime())
      throw apiError(
        409,
        'wait_not_over',
        `Bekleme süresi dolmadı. Kullanıcı ${guardianRules.eraseWaitDays} gün içinde vazgeçebilir; süre dolunca yeniden deneyin.`,
      );
    const retained = await this.preview(r, now);
    const ended: { id: string; title: string }[] = [];
    await this.db.transaction().execute(async (trx) => {
      // Aynı anda iki işlem yapılmasın: talep satırı kilitlenir ve durum yeniden bakılır.
      const lock = await trx
        .selectFrom('data_requests')
        .select('status')
        .where('id', '=', r.id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (lock.status !== 'open' && lock.status !== 'in_progress')
        throw apiError(
          409,
          'request_closed',
          'Bu talep başka biri tarafından sonuçlandırıldı. Listeyi yenileyin.',
        );
      await this.eraseAccount(trx, r.account_id, r.works_choice === 'keep_pen_name', now, ended);
      await trx
        .updateTable('data_requests')
        .set({
          status: 'completed',
          completed_at: now,
          handled_by: me,
          result_note: b.note,
          retention_summary: JSON.stringify(retained.retained),
          export_data: null,
        })
        .where('id', '=', r.id)
        .execute();
      // Kayıtta kimlik yok: hesap kimliği yerine talep kimliği.
      await this.base.audit(trx, actor, 'data.erase', 'data_request', r.id, {
        new: { works: retained.works, worksChoice: r.works_choice, retained: retained.retained },
        reason: b.note,
      });
    });
    for (const w of ended) await this.notify.closeFollows(w.id, w.title, 'withdrawn');
    this.log.log(`Silme tamamlandı: talep ${r.id}`);
    return { ok: true };
  }

  /**
   * Hesabı kişisel verilerden arındırır; satır kalır (değiştirilemez kayıtlar ona bağlıdır) ama kimliksizdir.
   * Eserler seçime göre: kaldır (geri çekilir, bölümler yayından kalkar) ya da rumuzla yayında kalır;
   * sezon sürerken kalan eser yarışma dışına alınır. Oy ve okuma kayıtları anonim hesaba bağlı kalır.
   */
  private async eraseAccount(
    trx: Trx,
    id: string,
    keepWorks: boolean,
    now: Date,
    ended: { id: string; title: string }[],
  ) {
    const works = await trx
      .selectFrom('works')
      .select(['id', 'title', 'status', 'season_id'])
      .where('author_account_id', '=', id)
      .forUpdate()
      .execute();
    let keptAny = false;
    for (const w of works) {
      const gone = ['withdrawn', 'removed', 'disqualified'].includes(w.status);
      if (gone) continue;
      if (keepWorks && w.status !== 'draft') {
        keptAny = true;
        await trx
          .updateTable('works')
          .set({ is_noncompeting: true })
          .where('id', '=', w.id)
          .execute();
        continue;
      }
      await trx
        .updateTable('works')
        .set({
          status: 'withdrawn',
          withdrawn_at: now,
          withdraw_reason: 'Hesap silindi',
          listed: false,
        })
        .where('id', '=', w.id)
        .execute();
      await trx
        .updateTable('work_parts')
        .set({ status: 'unpublished', unpublished_at: now, unpublish_reason: 'Hesap silindi' })
        .where('work_id', '=', w.id)
        .where('status', '=', 'published')
        .execute();
      await trx
        .updateTable('work_parts')
        .set({ status: 'draft', scheduled_for: null })
        .where('work_id', '=', w.id)
        .where('status', 'in', ['scheduled', 'submitted', 'screening', 'in_review', 'at_board'])
        .execute();
      ended.push({ id: w.id, title: w.title });
    }
    const awarded = await trx
      .selectFrom('awards as a')
      .innerJoin('works as w', 'w.id', 'a.work_id')
      .select('a.id')
      .where('w.author_account_id', '=', id)
      .limit(1)
      .executeTakeFirst();

    // Kişisel veriler
    await trx
      .updateTable('comments')
      .set({
        status: 'removed',
        moderated_at: now,
        moderation_reason: 'account_erased',
        liked_aspect: null,
        improvable_aspect: null,
        reply_body: null,
      })
      .where('author_account_id', '=', id)
      .where('status', '!=', 'removed')
      .execute();
    for (const t of [
      'devices',
      'sessions',
      'account_verifications',
      'password_resets',
      'notifications',
      'notification_preferences',
      'notification_settings',
      'follows',
      'reading_list_items',
      'account_blocks',
      'author_hidden_commenters',
    ] as const) {
      await sql`DELETE FROM ${sql.table(t)} WHERE ${sql.ref(
        t === 'account_blocks'
          ? 'blocker_account_id'
          : t === 'author_hidden_commenters'
            ? 'author_account_id'
            : 'account_id',
      )} = ${id}`.execute(trx);
    }
    await trx
      .updateTable('guardian_links')
      .set({ guardian_contact: 'silindi', guardian_name: null, token_enc: null })
      .where('child_account_id', '=', id)
      .execute();
    await trx
      .updateTable('staff_roles')
      .set({ revoked_at: now })
      .where('account_id', '=', id)
      .where('revoked_at', 'is', null)
      .execute();
    // Rumuz yalnızca yayında kalan eser ya da ödül varsa korunur (A5: sonuç kaydı rumuzla saklanır).
    const keepPen = keptAny || !!awarded;
    await trx
      .updateTable('profiles')
      .set({
        real_name: null,
        bio: null,
        avatar_media_id: null,
        show_real_name: false,
        ...(keepPen ? {} : { pen_name: `silinen-${id.slice(0, 8)}` }),
      })
      .where('account_id', '=', id)
      .execute();
    await trx
      .updateTable('accounts')
      .set({
        email: `silindi-${id}@silindi.invalid`,
        phone: null,
        password_hash: null,
        status: 'closed',
        closed_at: now,
        two_factor_enabled: false,
        // Yalnızca doğum yılı kalır (yaş grubu istatistiği için).
        birth_date: sql`make_date(extract(year from birth_date)::int, 1, 1)`,
      })
      .where('id', '=', id)
      .execute();
  }
}
