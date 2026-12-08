import { Injectable, Logger, NotFoundException } from '@nestjs/common';
import {
  type Doc,
  docLineCount,
  docPlainText,
  docWordCount,
  type Ok,
  type ScheduleBody,
  type SubmitBlocker,
  type SubmitBody,
  type SubmitCheck,
  type SubmitResponse,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { assertContributorsReady } from './contributors-guard';
import { EDITABLE, hashDoc } from './draft.service';
import { addDays, dayIn, dayStart, weekStart } from './rules';
import { assertTranslationOpen, touchClaim } from './translation-guard';
import { type Author, type PartRow, type SeasonCtx, type WorkRow, WorksBase } from './works-base';

type Db = Kysely<DB> | Transaction<DB>;

const MESSAGES: Record<SubmitBlocker, string> = {
  not_editable: 'Bu bölüm şu anda gönderilemez. Bölümün durumunu eser yönetiminden görebilirsiniz.',
  empty: 'Bölümde henüz metin yok. Yazdıktan sonra yeniden gönderin.',
  too_short:
    'Metin bu türün alt sınırından kısa. Sayacın gösterdiği sınıra ulaşınca gönderebilirsiniz.',
  too_long:
    'Metin bu türün üst sınırını aşıyor. Sayacın gösterdiği sınıra kadar kısaltıp yeniden deneyin.',
  too_many_lines: 'Şiir dize sınırını aşıyor. Sınıra kadar kısaltıp yeniden deneyin.',
  phase_not_open:
    'Yazım dönemi henüz açılmadı. Açılış tarihinden sonra gönderebilirsiniz; o zamana kadar taslakta kalır.',
  phase_closed:
    'Bu eser için gönderim dönemi kapandı. Eser okunmaya devam eder ama yeni bölüm kabul edilmez.',
  out_of_program:
    'Bu eser bu sezonun programında değil, yalnızca taslak tutulabilir. Sezon açıldığında yeni eser başlatabilirsiniz.',
  suspended:
    'Hesabınız askıda olduğu için gönderim kapalı. Ayrıntıyı bildirimlerinizde bulabilirsiniz.',
  banned: 'Bu sezon için gönderim hakkınız kapalı. Ayrıntıyı bildirimlerinizde bulabilirsiniz.',
  weekly_limit:
    'Bu haftaki bölüm hakkınız doldu. Sonraki hakkınızın tarihinden itibaren gönderebilir ya da o güne zamanlayabilirsiniz.',
  previous_rejected:
    'Önceki bölüm reddedildi. Önce o bölümün sonucunu (düzeltme, itiraz ya da yeniden yazım) tamamlayın.',
  work_closed: 'Bu eser artık bölüm kabul etmiyor. Eser durumunu eser yönetiminden görebilirsiniz.',
  final_required:
    'Yazım dönemi bitti; yalnızca "son bölüm" işaretli bölüm gönderilebilir. Son bölüm olarak işaretleyip gönderin.',
};

type Ctx = {
  me: Author;
  w: WorkRow;
  part: PartRow;
  genre: {
    editor_mode: string;
    min_words: number | null;
    max_words: number | null;
    max_lines: number | null;
    publish_mode: string;
    min_part_words: number | null;
  };
  season: SeasonCtx | null;
  tz: string;
  now: Date;
  doc: Doc;
};

type Evaluation = {
  blocker: SubmitBlocker | null;
  nextAvailableAt: Date | null;
  sentToday: boolean;
  weekUsed: number;
  weekLimit: number | null;
  words: number;
};

@Injectable()
export class SubmitService {
  private readonly log = new Logger('Gönderim');
  constructor(
    private readonly base: WorksBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async load(
    db: Db,
    accountId: string,
    workId: string,
    partNo: number,
    lock = false,
  ): Promise<Ctx> {
    // Hesap satırı önce kilitlenir: 10-13 yaş haftalık sınırı hesap başınadır; iki ayrı eserden aynı anda
    // gelen gönderimler sırayla sayılır (eser satırı kilidi tek başına yetmez).
    if (lock)
      await db
        .selectFrom('accounts')
        .select('id')
        .where('id', '=', accountId)
        .forNoKeyUpdate()
        .execute();
    const wq = db
      .selectFrom('works')
      .selectAll()
      .where('id', '=', workId)
      .where('author_account_id', '=', accountId);
    const w = await (lock ? wq.forUpdate() : wq).executeTakeFirst();
    if (!w) throw new NotFoundException();
    const pq = db
      .selectFrom('work_parts')
      .selectAll()
      .where('work_id', '=', workId)
      .where('part_no', '=', partNo);
    const part = await (lock ? pq.forUpdate() : pq).executeTakeFirst();
    if (!part) throw new NotFoundException();
    const [me, genre, tz, season] = await Promise.all([
      this.base.author(accountId),
      db
        .selectFrom('genres')
        .selectAll()
        .where('code', '=', w.genre_code)
        .executeTakeFirstOrThrow(),
      this.base.timezone(),
      this.base.seasonOf(w.season_id),
    ]);
    const doc = (part.draft_body ?? { type: 'doc', content: [] }) as unknown as Doc;
    return { me, w, part, genre, season, tz, now: this.base.now(), doc };
  }

  private async weekCount(db: Db, c: Ctx, at: Date) {
    const day = dayIn(c.tz, at);
    const from = dayStart(weekStart(day), c.tz);
    const to = dayStart(addDays(weekStart(day), 7), c.tz);
    const r = await db
      .selectFrom('work_parts as p')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select(['p.first_submitted_at', 'p.scheduled_for', 'p.status'])
      .where('w.author_account_id', '=', c.me.id)
      .where('p.id', '!=', c.part.id)
      .execute();
    const used = r.filter((p) => {
      const t = p.first_submitted_at ?? (p.status === 'scheduled' ? p.scheduled_for : null);
      return t && new Date(t) >= from && new Date(t) < to;
    }).length;
    return { used, next: to };
  }

  /** Bir bölümün gönderilebilirliği. `at`: zamanlanan an (yoksa şimdi). Sınırlar seasons.rules'tan gelir. */
  private async evaluate(
    db: Db,
    c: Ctx,
    o: { at?: Date; isFinal: boolean; running?: boolean },
  ): Promise<Evaluation> {
    const words = docWordCount(c.doc);
    const out: Evaluation = {
      blocker: null,
      nextAvailableAt: null,
      sentToday: false,
      weekUsed: 0,
      weekLimit: null,
      words,
    };
    const fail = (b: SubmitBlocker) => {
      out.blocker ??= b;
    };
    const at = o.at ?? c.now;
    const resubmission = c.part.first_submitted_at !== null;

    if (!['draft', 'active'].includes(c.w.status)) return { ...out, blocker: 'work_closed' };
    const okStatus =
      EDITABLE.includes(c.part.status) ||
      (o.running && c.part.status === 'scheduled') ||
      c.part.status === 'scheduled';
    if (!okStatus) return { ...out, blocker: 'not_editable' };
    const block = await this.base.block(c.me.id, c.me.status);
    if (block) return { ...out, blocker: block };

    if (words === 0 || (c.genre.editor_mode === 'poetry' && docLineCount(c.doc) === 0))
      fail('empty');
    else if (c.w.is_serial === false) {
      if (c.genre.min_words !== null && words < c.genre.min_words) fail('too_short');
      if (c.genre.max_words !== null && words > c.genre.max_words) fail('too_long');
    }
    if (
      c.genre.editor_mode === 'poetry' &&
      c.genre.max_lines !== null &&
      docLineCount(c.doc) > c.genre.max_lines
    )
      fail('too_many_lines');

    // Dönem
    if (!c.season) fail('out_of_program');
    else {
      const ph = this.base.phaseOf(c.season.season, at);
      const final = o.isFinal || !c.w.is_serial;
      if (ph === 'not_open') fail('phase_not_open');
      else if (ph === 'closed') fail('phase_closed');
      else if (ph === 'completion' && !final) fail('final_required');
    }

    // Önceki bölüm reddedildiyse engel
    if (c.part.part_no > 1) {
      const prev = await db
        .selectFrom('work_parts')
        .select('status')
        .where('work_id', '=', c.w.id)
        .where('part_no', '=', c.part.part_no - 1)
        .executeTakeFirst();
      if (prev?.status === 'rejected') fail('previous_rejected');
    }

    // Bugünkü hak ve 10-13 yaş haftalık sınır; yeniden gönderim yeni bölüm sayılmaz
    if (!resubmission) {
      const day = dayIn(c.tz, at);
      const others = await db
        .selectFrom('work_parts')
        .select(['first_submitted_at', 'scheduled_for', 'status'])
        .where('work_id', '=', c.w.id)
        .where('id', '!=', c.part.id)
        .execute();
      out.sentToday = others.some((p) => {
        const t = p.first_submitted_at ?? (p.status === 'scheduled' ? p.scheduled_for : null);
        return t && dayIn(c.tz, t) === day;
      });
      const limit =
        c.season && c.me.age < c.season.rules.childUntilAge && c.w.is_serial
          ? c.season.rules.childWeeklyParts
          : null;
      if (limit !== null) {
        const wk = await this.weekCount(db, c, at);
        out.weekUsed = wk.used;
        out.weekLimit = limit;
        if (wk.used >= limit) {
          out.nextAvailableAt = wk.next;
          fail('weekly_limit');
        }
      }
    }
    return out;
  }

  private throwBlocker(b: SubmitBlocker, fields?: Record<string, string>): never {
    throw apiError(b === 'suspended' || b === 'banned' ? 403 : 409, b, MESSAGES[b], fields);
  }

  // ------------------------------------------------------------ S-05 özet
  async check(accountId: string, workId: string, partNo: number): Promise<SubmitCheck> {
    const c = await this.load(this.db, accountId, workId, partNo);
    const isFinal = c.part.is_final || !c.w.is_serial;
    const ev = await this.evaluate(this.db, c, { isFinal });
    const rules = c.season?.rules;
    const ph = c.season ? this.base.phaseOf(c.season.season, c.now) : 'not_open';
    const earliest = new Date(c.now.getTime() + 5 * 60_000);
    const s = c.season?.season;
    const latest = s
      ? isFinal
        ? (s.completion_ends_at ?? s.writing_ends_at)
        : s.writing_ends_at
      : null;
    // Zamanlama için "son bölüm" seçilmemişken yazım bitişi esas alınır; tamamlama döneminde zaten son bölüm.
    return {
      workId,
      workTitle: c.w.title,
      partNo,
      words: ev.words,
      countsToList: c.w.is_serial ? ev.words >= (c.genre.min_part_words ?? 0) : true,
      listMinWords: c.w.is_serial ? c.genre.min_part_words : null,
      serial: c.w.is_serial,
      finalRequired: !c.w.is_serial || ph === 'completion',
      isFinal,
      review: { targetHours: rules?.reviewTargetHours ?? 6, dueHours: rules?.reviewDueHours ?? 24 },
      typoFixHours: rules?.typoFixHours ?? 24,
      blocker: ev.blocker,
      nextAvailableAt: ev.nextAvailableAt ? ev.nextAvailableAt.toISOString() : null,
      scheduleOnly: ev.sentToday && !c.part.first_submitted_at,
      today: { sent: ev.sentToday },
      week: { used: ev.weekUsed, limit: ev.weekLimit },
      earliest: earliest.toISOString(),
      latest: latest ? new Date(latest).toISOString() : null,
      timezone: c.tz,
      scheduledFor: c.part.scheduled_for ? new Date(c.part.scheduled_for).toISOString() : null,
    };
  }

  // ------------------------------------------------------------ gönder / zamanla
  async submit(
    accountId: string,
    workId: string,
    partNo: number,
    b: SubmitBody,
  ): Promise<SubmitResponse> {
    return this.db.transaction().execute(async (trx) => {
      const c = await this.load(trx, accountId, workId, partNo, true);
      await assertTranslationOpen(trx, c.w);
      await assertContributorsReady(trx, c.w.id, c.now);
      const final = !c.w.is_serial || b.isFinal;
      if (c.w.is_serial && b.isFinal && !b.confirmFinal)
        throw apiError(
          422,
          'confirm_final',
          'Son bölüm seçildi: eser tamamlanacak ve sonra bölüm eklenemeyecek. Onaylamak için işaretleyin.',
          { confirmFinal: 'Onay gerekli.' },
        );
      if (c.part.status === 'scheduled' && !b.scheduledFor)
        throw apiError(
          409,
          'not_editable',
          'Bu bölüm zamanlanmış. Zamanlamayı iptal ederek ya da saatini değiştirerek devam edin.',
        );
      const at = b.scheduledFor ? new Date(b.scheduledFor) : undefined;
      if (at) await this.checkScheduleTime(c, at, final);
      const ev = await this.evaluate(trx, c, { at, isFinal: final });
      if (ev.blocker) this.throwBlocker(ev.blocker);
      if (!at && ev.sentToday && !c.part.first_submitted_at)
        throw apiError(
          409,
          'today_sent',
          'Bu eserden bugün zaten bir bölüm gönderildi. Bölümü ertesi güne zamanlayabilirsiniz.',
        );
      if (at && ev.sentToday)
        throw apiError(
          409,
          'day_taken',
          'Seçtiğiniz günde bu eserin bir bölümü zaten var. Başka bir gün seçin.',
          { scheduledFor: 'Bu gün dolu.' },
        );
      if (at) {
        await trx
          .updateTable('work_parts')
          .set({
            status: 'scheduled',
            scheduled_for: at,
            is_final: final,
            schedule_failed_reason: null,
          })
          .where('id', '=', c.part.id)
          .execute();
        return { status: 'scheduled' as const, scheduledFor: at.toISOString() };
      }
      await this.insertSubmission(trx, c, final, c.now);
      return { status: 'submitted' as const, scheduledFor: null };
    });
  }

  private async checkScheduleTime(c: Ctx, at: Date, final: boolean) {
    if (c.part.first_submitted_at)
      throw apiError(
        409,
        'not_schedulable',
        'Düzeltilen bölüm hemen gönderilir, zamanlanamaz. "Şimdi gönder"i seçin.',
      );
    if (at.getTime() < c.now.getTime() + 5 * 60_000)
      throw apiError(
        422,
        'validation',
        'Zamanlama en az beş dakika sonrası olmalı. Daha ileri bir saat seçin.',
        { scheduledFor: 'Daha ileri bir saat seçin.' },
      );
    const s = c.season?.season;
    const end = s
      ? final
        ? (s.completion_ends_at ?? s.writing_ends_at)
        : s.writing_ends_at
      : null;
    if (end && at.getTime() > new Date(end).getTime())
      throw apiError(
        422,
        'validation',
        'Seçtiğiniz zaman gönderim döneminin bitişinden sonra. Dönem bitmeden bir zaman seçin.',
        { scheduledFor: 'Dönem bitişinden önce olmalı.' },
      );
  }

  /** Değiştirilemez sürümü yazar, denetim kaydını açar, bölümü "gönderildi" yapar. */
  async insertSubmission(trx: Db, c: Ctx, final: boolean, at: Date): Promise<void> {
    await assertTranslationOpen(trx, c.w);
    await assertContributorsReady(trx, c.w.id, at);
    const decided = await trx
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .select('d.id')
      .where('s.part_id', '=', c.part.id)
      .limit(1)
      .executeTakeFirst();
    const last = await trx
      .selectFrom('part_revisions')
      .select((eb) => eb.fn.max('revision_no').as('m'))
      .where('part_id', '=', c.part.id)
      .executeTakeFirst();
    const revisionNo = Number(last?.m ?? 0) + 1;
    // B4: düzeltmeden aynı metni göndermek kabul edilmez (içerik özeti aynıysa)
    if (decided && last?.m) {
      const prev = await trx
        .selectFrom('part_revisions')
        .select('content_hash')
        .where('part_id', '=', c.part.id)
        .where('revision_no', '=', Number(last.m))
        .executeTakeFirst();
      if (prev?.content_hash === hashDoc(c.doc))
        throw apiError(
          409,
          'same_content',
          'Metin önceki gönderimle aynı. Editörün notuna göre düzeltip yeniden gönderin.',
        );
    }
    const rev = await trx
      .insertInto('part_revisions')
      .values({
        part_id: c.part.id,
        revision_no: revisionNo,
        kind: decided ? 'resubmission' : 'original',
        body: JSON.stringify(c.doc),
        body_text: docPlainText(c.doc),
        word_count: docWordCount(c.doc),
        line_count: c.genre.editor_mode === 'poetry' ? docLineCount(c.doc) : null,
        content_hash: hashDoc(c.doc),
        created_by: c.me.id,
      })
      .returning('id')
      .executeTakeFirstOrThrow();
    const cites = c.doc.content.flatMap((b) => (b.type === 'scripture' ? [b] : []));
    for (const [i, b] of cites.entries())
      await trx
        .insertInto('scripture_citations')
        .values({
          revision_id: rev.id,
          source_id: b.sourceId,
          quoted_text: b.meaning,
          cited_ref: b.ref || null,
          origin: 'author_block',
          match_status: b.sourceId ? 'matched' : 'unverified',
          position_no: i + 1,
        })
        .execute();
    // G2: taslak aşamasında bölüme eklenen medya, gönderilen sürümün `part_media` satırlarına kopyalanır.
    await sql`INSERT INTO part_media (revision_id, media_id, sort_order, caption)
      SELECT ${rev.id}, media_id, sort_order, caption FROM work_part_media WHERE part_id = ${c.part.id}`.execute(
      trx,
    );
    await touchClaim(trx, c.w.id, at);
    const rules = c.season?.rules;
    const ms = (h: number) => new Date(at.getTime() + h * 3_600_000);
    await trx
      .insertInto('submissions')
      .values({
        part_id: c.part.id,
        revision_id: rev.id,
        kind: decided ? 'resubmission' : 'new',
        language_code: c.w.language_code,
        required_specialty: cites.length
          ? 'theology'
          : ['primary', 'middle'].includes(c.w.level_code)
            ? 'pedagogy'
            : null,
        submitted_at: at,
        target_at: ms(rules?.reviewTargetHours ?? 6),
        due_at: ms(rules?.reviewDueHours ?? 24),
      })
      .execute();
    await trx
      .updateTable('work_parts')
      .set({
        status: 'submitted',
        is_final: final,
        first_submitted_at: c.part.first_submitted_at ?? at,
        scheduled_for: null,
        schedule_failed_reason: null,
      })
      .where('id', '=', c.part.id)
      .execute();
    // C5: itiraz sürerken yazar düzeltip yeniden gönderdiyse itiraz kendiliğinden kapanır.
    const open = await trx
      .updateTable('appeals')
      .set({
        status: 'withdrawn',
        decided_at: at,
        decision_note: 'Yazar düzeltip yeniden gönderdi; itiraz kapandı.',
      })
      .where('subject_type', '=', 'review_decision')
      .where('status', 'in', ['submitted', 'under_review'])
      .where('subject_id', 'in', (eb) =>
        eb
          .selectFrom('review_decisions as d')
          .innerJoin('submissions as s', 's.id', 'd.submission_id')
          .select('d.id')
          .where('s.part_id', '=', c.part.id),
      )
      .returning('id')
      .execute();
    if (open.length)
      await trx
        .updateTable('board_cases')
        .set({
          status: 'decided',
          decided_at: at,
          outcome_note: 'İtiraz kapandı: yazar yeniden gönderdi.',
        })
        .where('subject_type', '=', 'appeal')
        .where(
          'subject_id',
          'in',
          open.map((o) => o.id),
        )
        .where('status', '=', 'open')
        .execute();
  }

  // ------------------------------------------------------------ geri al
  async withdraw(accountId: string, workId: string, partNo: number): Promise<Ok> {
    await this.db.transaction().execute(async (trx) => {
      const c = await this.load(trx, accountId, workId, partNo, true);
      const sub = await trx
        .selectFrom('submissions')
        .select(['id', 'status', 'kind'])
        .where('part_id', '=', c.part.id)
        .orderBy('submitted_at', 'desc')
        .limit(1)
        .forUpdate()
        .executeTakeFirst();
      if (
        !sub ||
        !['queued_screening', 'screening', 'queued_review'].includes(sub.status) ||
        !['submitted', 'screening', 'in_review'].includes(c.part.status)
      )
        throw apiError(
          409,
          'not_withdrawable',
          'Editör incelemeye başladığı için gönderim geri alınamıyor. Sonucu denetim durumu ekranından izleyebilirsiniz.',
        );
      await trx
        .updateTable('submissions')
        .set({ status: 'cancelled' })
        .where('id', '=', sub.id)
        .execute();
      await trx
        .updateTable('work_parts')
        .set({
          status: sub.kind === 'new' ? 'draft' : 'changes_requested',
          // İlk gönderim geri alınınca gönderim saati sıfırlanır; düzeltme gönderimi ilk saati korur.
          first_submitted_at: sub.kind === 'new' ? null : c.part.first_submitted_at,
        })
        .where('id', '=', c.part.id)
        .execute();
    });
    return { ok: true };
  }

  // ------------------------------------------------------------ S-08 zamanlama
  async reschedule(
    accountId: string,
    workId: string,
    partNo: number,
    b: ScheduleBody,
  ): Promise<SubmitResponse> {
    return this.db.transaction().execute(async (trx) => {
      const c = await this.load(trx, accountId, workId, partNo, true);
      if (c.part.status !== 'scheduled')
        throw apiError(
          409,
          'not_scheduled',
          'Bu bölüm zamanlanmış değil. Zamanlamak için gönderim ekranını kullanın.',
        );
      const at = new Date(b.scheduledFor);
      await this.checkScheduleTime(c, at, c.part.is_final);
      const ev = await this.evaluate(trx, c, { at, isFinal: c.part.is_final });
      if (ev.blocker) this.throwBlocker(ev.blocker);
      if (ev.sentToday)
        throw apiError(
          409,
          'day_taken',
          'Seçtiğiniz günde bu eserin bir bölümü zaten var. Başka bir gün seçin.',
          { scheduledFor: 'Bu gün dolu.' },
        );
      await trx
        .updateTable('work_parts')
        .set({ scheduled_for: at })
        .where('id', '=', c.part.id)
        .execute();
      return { status: 'scheduled' as const, scheduledFor: at.toISOString() };
    });
  }

  async cancelSchedule(accountId: string, workId: string, partNo: number): Promise<Ok> {
    await this.db.transaction().execute(async (trx) => {
      const c = await this.load(trx, accountId, workId, partNo, true);
      if (c.part.status !== 'scheduled')
        throw apiError(
          409,
          'not_scheduled',
          'Bu bölüm zamanlanmış değil. Zamanlamak için gönderim ekranını kullanın.',
        );
      await trx
        .updateTable('work_parts')
        .set({ status: 'draft', scheduled_for: null })
        .where('id', '=', c.part.id)
        .execute();
    });
    return { ok: true };
  }

  // ------------------------------------------------------------ zamanlı gönderim çalışanı
  /** Saati gelen zamanlanmış bölümleri gönderir. Gönderim saati zamanlanan saattir (B2). */
  async runDue(limit = 50): Promise<number> {
    const due = await this.db
      .selectFrom('work_parts as p')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select(['p.work_id', 'p.part_no', 'w.author_account_id'])
      .where('p.status', '=', 'scheduled')
      .where('p.scheduled_for', '<=', this.base.now())
      .orderBy('p.scheduled_for')
      .limit(limit)
      .execute();
    let sent = 0;
    for (const d of due) {
      try {
        if (await this.runOne(d.author_account_id, d.work_id, d.part_no)) sent++;
      } catch (e) {
        this.log.error(`Zamanlı gönderim başarısız (${d.work_id}/${d.part_no}): ${e}`);
      }
    }
    return sent;
  }

  private async runOne(accountId: string, workId: string, partNo: number): Promise<boolean> {
    return this.db.transaction().execute(async (trx) => {
      const c = await this.load(trx, accountId, workId, partNo, true);
      if (c.part.status !== 'scheduled' || !c.part.scheduled_for) return false;
      const at = new Date(c.part.scheduled_for);
      // Gönderim anında koşullar yeniden bakılır: dönem kapalı ya da hesap askıdaysa taslağa döner.
      const ev = await this.evaluate(trx, c, { isFinal: c.part.is_final, running: true });
      const blocker = ev.blocker === 'weekly_limit' || ev.blocker === null ? null : ev.blocker;
      if (blocker) {
        await trx
          .updateTable('work_parts')
          .set({ status: 'draft', scheduled_for: null, schedule_failed_reason: blocker })
          .where('id', '=', c.part.id)
          .execute();
        await trx
          .insertInto('notifications')
          .values({
            account_id: accountId,
            kind: 'schedule_failed',
            channel: 'in_app',
            sent_at: this.base.now(),
            payload: JSON.stringify({ workId, workTitle: c.w.title, partNo, reason: blocker }),
          })
          .execute();
        return false;
      }
      await this.insertSubmission(trx, c, c.part.is_final, at);
      return true;
    });
  }
}
