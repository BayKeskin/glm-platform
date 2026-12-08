import { ConflictException, ForbiddenException, Injectable } from '@nestjs/common';
import type {
  AdvanceBody,
  BlockerCode,
  CancelSeasonBody,
  ExtendBody,
  ProgramBody,
  SeasonBody,
  SeasonCreated,
  SeasonDates,
  SeasonDetail,
  SeasonStatus,
  SeasonsPage,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { AdminBase, boundaryOf, nextOf, SEQUENCE, tr, uuid } from './admin-base';
import { categoryExperts } from './experts';

const iso = (d: Date | null) => (d ? new Date(d).toISOString() : null);
const DATE_COLS = [
  ['announceAt', 'announce_at'],
  ['writingStartsAt', 'writing_starts_at'],
  ['writingEndsAt', 'writing_ends_at'],
  ['completionEndsAt', 'completion_ends_at'],
  ['readingEndsAt', 'reading_ends_at'],
  ['judgingEndsAt', 'judging_ends_at'],
  ['resultsAt', 'results_at'],
] as const;

/** Tarihler sıralı değilse hata alan adlarıyla döner. */
export function checkDates(d: SeasonDates): Record<string, string> {
  const order = DATE_COLS.slice(1).map(([k]) => k);
  const fields: Record<string, string> = {};
  let prev: [string, number] | null = null;
  for (const k of order) {
    const v = d[k];
    if (!v) continue;
    const t = Date.parse(v);
    if (prev && t < prev[1])
      fields[`dates.${k}`] = 'Bu tarih bir önceki dönemin bitişinden önce olamaz.';
    if (k === 'writingEndsAt' && d.writingStartsAt && t <= Date.parse(d.writingStartsAt))
      fields[`dates.${k}`] = 'Yazım bitişi başlangıçtan sonra olmalı.';
    prev = [k, t];
  }
  return fields;
}

/** K-02: program, sezon ve dönem geçişleri (F1). Geçişler denetim kaydına yazılır. */
@Injectable()
export class SeasonService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async staff(accountId: string) {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    return { actor: { accountId, role: r.role }, canEdit: r.has('coordinator'), r };
  }
  private async editor(accountId: string) {
    const s = await this.staff(accountId);
    if (!s.canEdit) throw new ForbiddenException();
    return s.actor;
  }

  /** Bu geçişi engelleyen eksikler. */
  async blockers(season: {
    id: string;
    status: SeasonStatus;
    program_id: string;
  }): Promise<BlockerCode[]> {
    const out: BlockerCode[] = [];
    const to = nextOf(season.status);
    if (!to) return out;
    const s = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('id', '=', season.id)
      .executeTakeFirstOrThrow();
    if (to === 'announced') {
      const th = await this.db
        .selectFrom('themes')
        .select('approved_at')
        .where('season_id', '=', season.id)
        .execute();
      if (!th.length || th.some((t) => !t.approved_at)) out.push('theme_unapproved');
      if (!s.writing_starts_at || !s.writing_ends_at) out.push('dates_missing');
    }
    if (to === 'writing') {
      if (DATE_COLS.slice(1).some(([, c]) => !s[c])) out.push('dates_missing');
      const cats = await this.db
        .selectFrom('categories')
        .select(['id', 'level_code', 'language_code'])
        .where('season_id', '=', season.id)
        .where('is_open', '=', true)
        .execute();
      if (!cats.length) out.push('no_open_category');
      const ex = await categoryExperts(this.db, season.id, cats);
      if ([...ex.values()].some((e) => e.missing.length)) out.push('category_without_editor');
      const guards = await this.db
        .selectFrom('staff_roles')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('role', '=', 'safeguarding_officer')
        .where('revoked_at', 'is', null)
        .executeTakeFirstOrThrow();
      if (Number(guards.n) < 2) out.push('no_backup_safeguarding');
      const active = await this.db
        .selectFrom('seasons')
        .select('id')
        .where('program_id', '=', season.program_id)
        .where('id', '<>', season.id)
        .where('status', 'in', ['writing', 'completion', 'reading', 'judging', 'results'])
        .executeTakeFirst();
      if (active) out.push('previous_season_active');
      const f = await this.db
        .selectFrom('ranking_formulas')
        .select('id')
        .where('season_id', '=', season.id)
        .executeTakeFirst();
      if (!f) out.push('no_formula');
    }
    if (to === 'results') {
      const open = await this.db
        .selectFrom('judging_rounds')
        .select('id')
        .where('season_id', '=', season.id)
        .where('status', 'in', ['planned', 'open'])
        .executeTakeFirst();
      if (open) out.push('judging_round_open');
    }
    return out;
  }

  async page(accountId: string, selected?: string): Promise<SeasonsPage> {
    const { canEdit, r } = await this.staff(accountId);
    void r;
    const p = await this.base.program();
    const seasons = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('program_id', '=', p.id)
      .orderBy('season_year', 'desc')
      .execute();
    const pick =
      (selected && seasons.find((s) => s.id === uuid(selected))) ||
      (await this.base.currentSeason());
    let detail: SeasonDetail | null = null;
    if (pick) {
      const s = seasons.find((x) => x.id === pick.id) ?? pick;
      const ext = await this.db
        .selectFrom('season_extensions as e')
        .innerJoin('profiles as p1', 'p1.account_id', 'e.proposed_by')
        .leftJoin('profiles as p2', 'p2.account_id', 'e.approved_by')
        .select([
          'e.id',
          'e.field',
          'e.old_value',
          'e.new_value',
          'e.reason',
          'e.status',
          'e.proposed_by',
          'p1.pen_name as proposer',
          'p2.pen_name as approver',
        ])
        .where('e.season_id', '=', s.id)
        .orderBy('e.created_at', 'desc')
        .execute();
      detail = {
        id: s.id,
        year: s.season_year,
        name: s.name_i18n as Record<string, string>,
        status: s.status,
        appealDays: s.appeal_days,
        rulesLocked: !!s.rules_locked_at,
        dates: Object.fromEntries(DATE_COLS.map(([k, c]) => [k, iso(s[c])])) as SeasonDates,
        nextStatus: nextOf(s.status),
        blockers: await this.blockers(s),
        extensions: ext.map((e) => ({
          id: e.id,
          field: e.field as SeasonDetail['extensions'][number]['field'],
          oldValue: iso(e.old_value) as string,
          newValue: iso(e.new_value) as string,
          reason: e.reason,
          proposedBy: e.proposer,
          approvedBy: e.approver,
          status: e.status as 'pending' | 'approved' | 'cancelled',
          canApprove: e.status === 'pending' && e.proposed_by !== accountId,
        })),
        canCancel: ['draft', 'announced'].includes(s.status),
      };
    }
    return {
      program: {
        id: p.id,
        slug: p.slug,
        name: p.name_i18n as Record<string, string>,
        organizer: p.organizer,
        regionCode: p.region_code,
        defaultLanguage: p.default_language,
        timezone: p.timezone,
      },
      seasons: seasons.map((s) => ({
        id: s.id,
        year: s.season_year,
        name: tr(s.name_i18n),
        status: s.status,
      })),
      selected: detail,
      canEdit,
    };
  }

  async saveProgram(accountId: string, b: ProgramBody) {
    const actor = await this.editor(accountId);
    const p = await this.base.program();
    try {
      new Intl.DateTimeFormat('en', { timeZone: b.timezone });
    } catch {
      throw apiError(400, 'validation', 'Saat dilimi tanınmadı. Örneğin Europe/Istanbul yazın.', {
        timezone: 'Tanınmayan saat dilimi.',
      });
    }
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('programs')
        .set({
          name_i18n: JSON.stringify(b.name),
          organizer: b.organizer,
          region_code: b.regionCode,
          default_language: b.defaultLanguage,
          timezone: b.timezone,
        })
        .where('id', '=', p.id)
        .execute();
      await this.base.audit(trx, actor, 'program.update', 'program', p.id, {
        old: { organizer: p.organizer, timezone: p.timezone },
        new: { organizer: b.organizer, timezone: b.timezone },
      });
    });
    return { ok: true as const };
  }

  private values(b: SeasonBody) {
    const d = (k: keyof SeasonDates) => (b.dates[k] ? new Date(b.dates[k] as string) : null);
    return {
      season_year: b.year,
      name_i18n: JSON.stringify(b.name),
      appeal_days: b.appealDays,
      announce_at: d('announceAt'),
      writing_starts_at: d('writingStartsAt'),
      writing_ends_at: d('writingEndsAt'),
      completion_ends_at: d('completionEndsAt'),
      reading_ends_at: d('readingEndsAt'),
      judging_ends_at: d('judgingEndsAt'),
      results_at: d('resultsAt'),
    };
  }

  async create(accountId: string, b: SeasonBody): Promise<SeasonCreated> {
    const actor = await this.editor(accountId);
    const fields = checkDates(b.dates);
    if (Object.keys(fields).length)
      throw apiError(400, 'validation', 'Tarihler sıralı değil. Dönemleri sırayla girin.', fields);
    const p = await this.base.program();
    try {
      return await this.db.transaction().execute(async (trx) => {
        const s = await trx
          .insertInto('seasons')
          .values({ ...this.values(b), program_id: p.id })
          .returning('id')
          .executeTakeFirstOrThrow();
        await this.base.audit(trx, actor, 'season.create', 'season', s.id, {
          new: { year: b.year },
        });
        return { id: s.id };
      });
    } catch (e) {
      if (String((e as Error).message).includes('seasons_program_id_season_year_key'))
        throw apiError(409, 'conflict', 'Bu yıl için sezon zaten var. Başka bir yıl seçin.', {
          year: 'Bu yılın sezonu var.',
        });
      throw e;
    }
  }

  async save(accountId: string, seasonId: string, b: SeasonBody) {
    const actor = await this.editor(accountId);
    const s = await this.base.season(seasonId);
    const fields = checkDates(b.dates);
    if (Object.keys(fields).length)
      throw apiError(400, 'validation', 'Tarihler sıralı değil. Dönemleri sırayla girin.', fields);
    const v = this.values(b);
    const free = ['draft', 'announced'].includes(s.status);
    if (!free) {
      // Başlamış sezonda tarih ve yıl değişmez; uzatma ayrı onaylı yoldan yapılır (F1).
      const changed =
        DATE_COLS.slice(1).some(([k, c]) => iso(s[c]) !== (b.dates[k] ?? null)) ||
        s.season_year !== b.year;
      if (changed)
        throw apiError(
          409,
          'use_extension',
          'Başlamış sezonun tarihleri doğrudan değişmez. Süreyi uzatmak için gerekçeli uzatma önerin.',
        );
    }
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('seasons')
        .set(
          free
            ? { ...v, announce_at: s.announce_at }
            : { name_i18n: v.name_i18n, appeal_days: v.appeal_days },
        )
        .where('id', '=', s.id)
        .execute();
      await this.base.audit(trx, actor, 'season.update', 'season', s.id, { new: b });
    });
    return { ok: true as const };
  }

  async announce(accountId: string, seasonId: string, b: AdvanceBody) {
    const s = await this.base.season(seasonId);
    if (s.status !== 'draft' || b.from !== 'draft')
      throw apiError(
        409,
        'wrong_state',
        'Tema yalnızca hazırlıktaki sezonda ilan edilir. Sezonun durumunu denetleyin.',
      );
    return this.move(accountId, s, 'season.announce');
  }

  async advance(accountId: string, seasonId: string, b: AdvanceBody) {
    const s = await this.base.season(seasonId);
    if (s.status !== b.from) throw this.stale();
    if (s.status === 'draft')
      throw apiError(
        409,
        'wrong_state',
        'Önce temayı ilan edin. Sonra yazım dönemine geçebilirsiniz.',
      );
    return this.move(accountId, s, 'season.advance');
  }

  private async move(
    accountId: string,
    s: { id: string; status: SeasonStatus; program_id: string },
    action: string,
  ) {
    const actor = await this.editor(accountId);
    const to = nextOf(s.status);
    if (!to) throw apiError(409, 'wrong_state', 'Sezon arşivde. Daha ileri bir dönem yok.');
    const blockers = await this.blockers(s);
    if (blockers.length)
      throw apiError(
        409,
        'blocked',
        'Geçiş için eksikler var. K-02 ekranındaki eksikler listesini tamamlayın.',
        Object.fromEntries(blockers.map((b) => [b, 'Eksik'])),
      );
    await this.db.transaction().execute(async (trx) => {
      // Sezon satırı kilitlenir; bu arada başka bir istek ya da takvim geçirdiyse ikinci geçiş yapılmaz.
      const cur = await trx
        .selectFrom('seasons')
        .select('status')
        .where('id', '=', s.id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (cur.status !== s.status) throw this.stale();
      await this.apply(trx, s.id, to, actor.accountId);
      await this.base.audit(trx, actor, action, 'season', s.id, {
        old: { status: s.status },
        new: { status: to },
      });
    });
    await this.afterMove(s.id, to);
    return { ok: true as const };
  }

  /** Uzatılmak istenen tarih, sezonun geride bıraktığı bir dönemin bitişi mi. */
  private passed(status: SeasonStatus, field: string): boolean {
    const owner = (Object.entries(boundaryOf) as [SeasonStatus, string][]).find(
      ([, c]) => c === field,
    )?.[0];
    return !owner || SEQUENCE.indexOf(status) > SEQUENCE.indexOf(owner);
  }
  private passedError() {
    return apiError(
      409,
      'wrong_state',
      'Bu dönem sona erdi; bitiş tarihi artık uzatılamaz. Süren dönemin bitişini uzatın.',
    );
  }

  private stale() {
    return apiError(
      409,
      'stale_state',
      'Sezonun dönemi bu arada değişti. Sayfayı yenileyip durumu denetleyin.',
    );
  }

  /** Geçişin etkileri: yazıma geçerken kurallar ve formül kilitlenir, okur dönemine geçerken B7 işler. */
  async apply(trx: Kysely<DB>, seasonId: string, to: SeasonStatus, _by: string | null) {
    const now = new Date();
    if (to === 'announced')
      await trx
        .updateTable('seasons')
        .set({ status: to, announce_at: now })
        .where('id', '=', seasonId)
        .execute();
    else if (to === 'writing') {
      await trx
        .updateTable('seasons')
        .set({ status: to, rules_locked_at: now })
        .where('id', '=', seasonId)
        .where('rules_locked_at', 'is', null)
        .execute();
      await trx.updateTable('seasons').set({ status: to }).where('id', '=', seasonId).execute();
      await trx
        .updateTable('ranking_formulas')
        .set({ locked_at: now })
        .where('season_id', '=', seasonId)
        .where('locked_at', 'is', null)
        .execute();
    } else
      await trx.updateTable('seasons').set({ status: to }).where('id', '=', seasonId).execute();
  }

  private async afterMove(seasonId: string, to: SeasonStatus) {
    if (to === 'reading') await this.sweepIncomplete(seasonId);
  }

  /**
   * B7: tamamlama dönemi bitti, son bölüm yayımlanmamış eser "tamamlanmadı" olur. Son bölümü dönem
   * içinde gönderilip denetimde bekleyen eser sonuçlanana dek korunur (gönderim saati esastır).
   * Kesin ret olan son bölüm eseri tamamlanmadı yapar. Okur döneminde her turda yeniden taranır.
   */
  async sweepIncomplete(seasonId: string): Promise<number> {
    const s = await this.base.season(seasonId);
    const end = s.completion_ends_at ?? s.writing_ends_at;
    const works = await this.db
      .selectFrom('works as w')
      .select(['w.id', 'w.title', 'w.author_account_id'])
      .where('w.season_id', '=', seasonId)
      .where('w.status', '=', 'active')
      .where('w.is_serial', '=', true)
      .where((eb) =>
        eb.not(
          eb.exists(
            eb
              .selectFrom('work_parts as p')
              .select('p.id')
              .whereRef('p.work_id', '=', 'w.id')
              .where('p.is_final', '=', true)
              .where((e2) =>
                e2.or([
                  e2('p.status', '=', 'published'),
                  e2.and([
                    e2('p.status', 'in', [
                      'submitted',
                      'screening',
                      'in_review',
                      'at_board',
                      'changes_requested',
                    ]),
                    ...(end ? [e2('p.first_submitted_at', '<=', end)] : []),
                  ]),
                ]),
              ),
          ),
        ),
      )
      .execute();
    for (const w of works) {
      await this.db.transaction().execute(async (trx) => {
        const r = await trx
          .updateTable('works')
          .set({ status: 'incomplete' })
          .where('id', '=', w.id)
          .where('status', '=', 'active')
          .executeTakeFirst();
        if (!Number(r.numUpdatedRows)) return;
        await trx
          .insertInto('notifications')
          .values({
            account_id: w.author_account_id,
            kind: 'work_ended',
            channel: 'in_app',
            payload: JSON.stringify({ workId: w.id, workTitle: w.title, reason: 'incomplete' }),
            sent_at: new Date(),
            dedupe_key: `incomplete:${w.id}`,
          })
          .onConflict((oc) => oc.doNothing())
          .execute();
        await this.base
          .audit(
            trx,
            { accountId: w.author_account_id, role: 'coordinator' },
            'work.incomplete',
            'work',
            w.id,
            {
              reason: 'Tamamlama dönemi bitti, son bölüm yok (B7)',
            },
          )
          .catch(() => undefined);
      });
    }
    return works.length;
  }

  /** Takvim: sınırı geçen sezonu bir sonraki döneme geçirir (eksik varsa geçmez). Çalışan çağırır. */
  async advanceDue(now = new Date()): Promise<number> {
    const rows = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('status', 'not in', ['draft', 'archived'])
      .execute();
    let n = 0;
    for (const s of rows) {
      const col = boundaryOf[s.status];
      let at = col ? (s[col as keyof typeof s] as Date | null) : null;
      // Sonuç döneminden arşive: ilan tarihinden itiraz süresi sonra.
      if (s.status === 'results' && at)
        at = new Date(new Date(at).getTime() + s.appeal_days * 86_400_000);
      const to = nextOf(s.status);
      if (!at || !to || new Date(at) > now) continue;
      if ((await this.blockers(s)).length) continue;
      const moved = await this.db.transaction().execute(async (trx) => {
        const cur = await trx
          .selectFrom('seasons')
          .select('status')
          .where('id', '=', s.id)
          .forUpdate()
          .executeTakeFirstOrThrow();
        if (cur.status !== s.status) return false;
        await this.apply(trx, s.id, to, null);
        await trx
          .insertInto('audit_log')
          .values({
            actor_account_id: null,
            actor_role: 'system',
            action: 'season.advance_auto',
            subject_type: 'season',
            subject_id: s.id,
            old_data: JSON.stringify({ status: s.status }),
            new_data: JSON.stringify({ status: to }),
          })
          .execute();
        return true;
      });
      if (!moved) continue;
      await this.afterMove(s.id, to);
      n++;
    }
    for (const s of rows.filter((x) => ['reading', 'judging', 'results'].includes(x.status)))
      await this.sweepIncomplete(s.id);
    return n;
  }

  // ------------------------------------------------------------ süre uzatma
  async extend(accountId: string, seasonId: string, b: ExtendBody) {
    const actor = await this.editor(accountId);
    const s = await this.base.season(seasonId);
    const col = b.field as 'writing_ends_at';
    const old = s[col];
    if (!old || ['draft', 'announced'].includes(s.status))
      throw apiError(
        409,
        'wrong_state',
        'Uzatma yalnızca başlamış sezonda yapılır. Hazırlıktaki sezonda tarihi doğrudan değiştirin.',
      );
    if (this.passed(s.status, b.field)) throw this.passedError();
    if (Date.parse(b.newValue) <= new Date(old).getTime())
      throw apiError(
        400,
        'validation',
        'Yeni tarih eskisinden sonra olmalı. Yalnızca süre uzatılabilir.',
        { newValue: 'Süre kısaltılamaz.' },
      );
    const pendingConflict = () =>
      new ConflictException({
        code: 'conflict',
        message: 'Onay bekleyen bir uzatma var. Önce onaylayın ya da bekleyin.',
      });
    const dup = await this.db
      .selectFrom('season_extensions')
      .select('id')
      .where('season_id', '=', s.id)
      .where('status', '=', 'pending')
      .executeTakeFirst();
    if (dup) throw pendingConflict();
    // Eşzamanlı iki öneriyi veritabanı da engeller (göç 0017: sezon başına tek bekleyen uzatma).
    await this.db
      .transaction()
      .execute(async (trx) => {
        const e = await trx
          .insertInto('season_extensions')
          .values({
            season_id: s.id,
            field: b.field,
            old_value: old,
            new_value: new Date(b.newValue),
            reason: b.reason,
            proposed_by: accountId,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        await this.base.audit(trx, actor, 'season.extend_propose', 'season', s.id, {
          new: { field: b.field, newValue: b.newValue, extension: e.id },
          reason: b.reason,
        });
      })
      .catch((err) => {
        if ((err as { code?: string }).code === '23505') throw pendingConflict();
        throw err;
      });
    return { ok: true as const };
  }

  /** İkinci onay: öneren değil; Üstad ya da koordinatör. Sonraki alanlar uzatma kadar kayar. */
  async approveExtension(accountId: string, extensionId: string) {
    const { actor } = await this.staff(accountId);
    const e = await this.db
      .selectFrom('season_extensions')
      .selectAll()
      .where('id', '=', uuid(extensionId))
      .executeTakeFirst();
    if (e?.status !== 'pending')
      throw apiError(
        404,
        'not_found',
        'Bu uzatma bulunamadı ya da karara bağlanmış. Listeyi yenileyin.',
      );
    if (e.proposed_by === accountId)
      throw apiError(
        403,
        'forbidden',
        'Uzatmayı öneren onaylayamaz. Üstadın ya da başka bir koordinatörün onayı gerekir.',
      );
    await this.base.season(e.season_id);
    const shift = new Date(e.new_value).getTime() - new Date(e.old_value).getTime();
    const order = [
      'writing_ends_at',
      'completion_ends_at',
      'reading_ends_at',
      'judging_ends_at',
      'results_at',
    ] as const;
    const from = order.indexOf(e.field as (typeof order)[number]);
    await this.db.transaction().execute(async (trx) => {
      // İki onay aynı anda gelirse tarihler iki kez kaymasın: uzatma ve sezon satırı kilitlenir,
      // tarihler kilitli satırdan yeniden okunur.
      const claimed = await trx
        .updateTable('season_extensions')
        .set({ status: 'approved', approved_by: accountId, approved_at: new Date() })
        .where('id', '=', e.id)
        .where('status', '=', 'pending')
        .executeTakeFirst();
      if (!Number(claimed.numUpdatedRows))
        throw apiError(
          404,
          'not_found',
          'Bu uzatma bulunamadı ya da karara bağlanmış. Listeyi yenileyin.',
        );
      const s = await trx
        .selectFrom('seasons')
        .selectAll()
        .where('id', '=', e.season_id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (this.passed(s.status, e.field)) throw this.passedError();
      const set: Record<string, Date> = {};
      for (const [i, c] of order.entries()) {
        const cur = s[c];
        if (i < from || !cur) continue;
        set[c] = i === from ? new Date(e.new_value) : new Date(new Date(cur).getTime() + shift);
      }
      await trx.updateTable('seasons').set(set).where('id', '=', s.id).execute();
      await this.base.audit(trx, actor, 'season.extend_approve', 'season', s.id, {
        old: { field: e.field, value: e.old_value },
        new: { value: e.new_value },
        reason: e.reason,
      });
      // Herkese duyuru: kullanıcının girişindeki duyuru bildirimi (O-01).
      await sql`INSERT INTO notifications (account_id, kind, channel, payload, sent_at, dedupe_key)
        SELECT a.id, 'announcement', 'in_app', ${JSON.stringify({ reason: 'season_extended', field: e.field })}::jsonb, now(), ${`extend:${e.id}`}
        FROM works w JOIN accounts a ON a.id = w.author_account_id
        WHERE w.season_id = ${s.id} AND w.status IN ('draft', 'active')
        ON CONFLICT DO NOTHING`.execute(trx);
    });
    return { ok: true as const };
  }

  async cancel(accountId: string, seasonId: string, b: CancelSeasonBody) {
    const actor = await this.editor(accountId);
    const s = await this.base.season(seasonId);
    if (!['draft', 'announced'].includes(s.status))
      throw apiError(
        409,
        'wrong_state',
        'Yazım dönemi başlamış sezon iptal edilemez. Erken kapatma için kurul kararı gerekir.',
      );
    await this.db.transaction().execute(async (trx) => {
      // Karar (Hocam): eseri olan sezon iptal edilemez; eserler önce elle kapatılır ya da başka sezona alınır.
      await trx.selectFrom('seasons').select('id').where('id', '=', s.id).forUpdate().execute();
      const works = await trx
        .selectFrom('works')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('season_id', '=', s.id)
        .executeTakeFirstOrThrow();
      if (Number(works.n) > 0)
        throw apiError(
          409,
          'season_has_works',
          `Bu sezona bağlı ${works.n} eser var; eseri olan sezon iptal edilemez. Önce eserleri kapatın ya da sezondan çıkarın.`,
        );
      await this.base.audit(trx, actor, 'season.cancel', 'season', s.id, {
        old: { year: s.season_year },
        reason: b.reason,
      });
      await trx.deleteFrom('seasons').where('id', '=', s.id).execute();
    });
    return { ok: true as const };
  }

  statusOrder = SEQUENCE;
}
