import { createHash, randomBytes, randomUUID } from 'node:crypto';
import { Injectable, Logger, NotFoundException } from '@nestjs/common';
import {
  DocSchema,
  docPlainText,
  docToText,
  docWordCount,
  type GenreCode,
  type LittlePenBody,
  type LittlePenConsentPage,
  type LittlePenStatus,
  type LittlePensSubmitPage,
  type Ok,
  textToDoc,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { config } from '../../core/config';
import { decryptNullable, encryptField } from '../../core/field-crypto';
import { Mailer } from '../../core/mailer';
import { phase2Rules } from '../../core/phase2-rules';
import { ageOn, normalizeEmail, normalizePhone } from '../identity/identity.util';
import { NotifyService } from '../notify/notify.service';
import { hashDoc } from './draft.service';
import { GONE, OPEN_SUBMISSIONS } from './retire.service';
import { WorksBase } from './works-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const DAY = 86_400_000;
const hashToken = (t: string) => createHash('sha256').update(t).digest('hex');
/** Küçük Kalemler tek parça sergilenir; dizi türü (hikâye) de tek parça kabul edilir. */
const GENRES: GenreCode[] = ['story', 'poem', 'letter', 'essay'];

/**
 * V-05 Küçük Kalemler gönderimi (B9). 10 yaşından küçük çocuğun hesabı yoktur: eser gönderenin (doğrulanmış
 * öğretmen ya da kendi çocuğu için veli) hesabında durur, okura yalnızca çocuğun rumuzu ve yaşı görünür
 * (`reader_little_pens`). Öğretmen gönderirse veliye onay bağlantısı gider; onay gelmeden eser denetime girmez.
 * Toplu gönderimde her eser ayrı kayıt ve ayrı veli onayıdır. Denetim pedagoji uzmanlığı olan editördedir.
 */
@Injectable()
export class LittlePensService {
  private readonly log = new Logger('KüçükKalemler');
  constructor(
    private readonly base: WorksBase,
    private readonly notify: NotifyService,
    private readonly mailer: Mailer,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async teacherOf(me: string) {
    return this.db
      .selectFrom('institution_members')
      .select('institution_id')
      .where('account_id', '=', me)
      .where('member_role', '=', 'teacher')
      .where('approved_at', 'is not', null)
      .where('ended_at', 'is', null)
      .executeTakeFirst();
  }

  /** Hesap en az bir çocuk hesabı için onaylanmış veli mi (V-01). */
  private async provenGuardian(me: string): Promise<boolean> {
    const l = await this.db
      .selectFrom('guardian_links')
      .select('id')
      .where('guardian_account_id', '=', me)
      .where('status', '=', 'approved')
      .executeTakeFirst();
    return !!l;
  }

  private async maxAge(me: string): Promise<number> {
    const r = await this.db
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .select('regions.min_account_age')
      .where('accounts.id', '=', me)
      .executeTakeFirstOrThrow();
    return r.min_account_age - 1;
  }

  /**
   * Öğretmenin yazdığı veli adresi: hesaplardaki biçime çevrilir. Gönderenin kendi adresi olamaz; aksi hâlde öğretmen
   * onayı kendine gönderip kendisi verebilirdi.
   */
  private async guardianContact(me: string, raw: string | null): Promise<string> {
    const a = await this.db
      .selectFrom('accounts')
      .select(['email', 'phone', 'region_code'])
      .where('id', '=', me)
      .executeTakeFirstOrThrow();
    const t = (raw ?? '').trim();
    const c = t.includes('@') ? normalizeEmail(t) : normalizePhone(t, a.region_code);
    if (!c)
      throw apiError(
        400,
        'validation',
        'Velinin adresi okunamadı. Geçerli bir e-posta ya da telefon numarası yazın.',
        { guardianContact: 'Geçerli bir e-posta ya da telefon yazın.' },
      );
    if (c === a.email || c === a.phone)
      throw apiError(
        400,
        'validation',
        'Onay bağlantısı velinin kendi adresine gitmeli. Velinin e-postasını ya da telefonunu yazın.',
        { guardianContact: 'Kendi adresiniz olamaz.' },
      );
    return c;
  }

  /** Süresi dolan veli onayları: eser denetime girmez, gönderene bildirilir. */
  async expireStale(): Promise<void> {
    const rows = await this.db
      .updateTable('little_pen_entries')
      .set({ guardian_status: 'expired', guardian_token_hash: null })
      .where('guardian_status', '=', 'pending')
      .where('guardian_due_at', '<', this.base.now())
      .returning(['submitted_by', 'work_id'])
      .execute();
    for (const r of rows)
      await this.notify.notifyDecision(
        r.submitted_by,
        'little_pens',
        { change: 'guardian_expired' },
        `little_pens:${r.work_id}:expired`,
      );
  }

  async page(me: string): Promise<LittlePensSubmitPage> {
    await this.expireStale();
    const [author, teacher, maxAge] = await Promise.all([
      this.base.author(me),
      this.teacherOf(me),
      this.maxAge(me),
    ]);
    const rows = await this.db
      .selectFrom('little_pen_entries as e')
      .innerJoin('works as w', 'w.id', 'e.work_id')
      .innerJoin('work_parts as p', (j) =>
        j.onRef('p.work_id', '=', 'w.id').on('p.part_no', '=', 1),
      )
      .select([
        'w.id',
        'w.title',
        'e.child_pen_name',
        'e.child_age',
        'e.guardian_status',
        'e.withdrawn_at',
        'e.created_at',
        'p.id as part_id',
        'p.status as part_status',
        'p.draft_body',
      ])
      .where('e.submitted_by', '=', me)
      .orderBy('e.created_at', 'desc')
      .limit(100)
      .execute();
    const entries: LittlePensSubmitPage['entries'] = [];
    for (const r of rows) {
      let status: LittlePenStatus;
      let note: string | null = null;
      let text: string | null = null;
      if (r.withdrawn_at) status = 'withdrawn';
      else if (r.guardian_status === 'pending') status = 'awaiting_guardian';
      else if (r.guardian_status !== 'approved') status = 'guardian_declined';
      else if (r.part_status === 'published') status = 'published';
      else if (r.part_status === 'changes_requested' || r.part_status === 'rejected') {
        status = r.part_status === 'rejected' ? 'rejected' : 'changes_requested';
        const d = await this.db
          .selectFrom('review_decisions as d')
          .innerJoin('submissions as s', 's.id', 'd.submission_id')
          .innerJoin('part_revisions as v', 'v.id', 's.revision_id')
          .select(['d.note_to_author', 'v.body'])
          .where('s.part_id', '=', r.part_id)
          .orderBy('d.created_at', 'desc')
          .limit(1)
          .executeTakeFirst();
        note = d?.note_to_author ?? null;
        const doc = DocSchema.safeParse(d?.body);
        if (status === 'changes_requested' && doc.success) text = docToText(doc.data);
      } else status = 'in_review';
      entries.push({
        workId: r.id,
        title: r.title,
        childPenName: r.child_pen_name,
        childAge: r.child_age,
        status,
        note,
        createdAt: iso(r.created_at),
        text,
      });
    }
    return {
      teacher: !!teacher,
      adult: author.age >= 18,
      guardian: author.age >= 18 && (await this.provenGuardian(me)),
      maxAge,
      genres: GENRES,
      entries,
    };
  }

  async submit(me: string, b: LittlePenBody): Promise<Ok> {
    const author = await this.base.author(me);
    if (author.status !== 'active' || author.age < 18)
      throw apiError(
        403,
        'forbidden',
        'Küçük Kalemler gönderimini yetişkin bir veli ya da doğrulanmış öğretmen yapar.',
      );
    // Velilik beyanla değil, platformda onaylanmış bir veli bağıyla kanıtlanır (Hocam'ın kararı).
    if (b.as === 'guardian' && !(await this.provenGuardian(me)))
      throw apiError(
        403,
        'guardian_unverified',
        'Veli olarak göndermek için hesabınızın onaylanmış bir veli bağı olmalı. Çocuğunuzun yazısını öğretmeni de gönderebilir.',
      );
    const teacher = b.as === 'teacher' ? await this.teacherOf(me) : null;
    if (b.as === 'teacher' && !teacher)
      throw apiError(
        403,
        'teacher_unverified',
        'Öğretmen olarak göndermek için kurum doğrulaması gerekir. Önce kurumunuzu doğrulatın.',
      );
    const maxAge = await this.maxAge(me);
    if (b.childAge > maxAge)
      throw apiError(
        400,
        'validation',
        `Küçük Kalemler ${maxAge + 1} yaşından küçük çocuklar içindir. Daha büyük çocuk kendi hesabını açabilir.`,
        { childAge: `En fazla ${maxAge} yaş.` },
      );
    if (!GENRES.includes(b.genre))
      throw apiError(400, 'validation', 'Bu tür seçilemez. Listeden bir tür seçin.', {
        genre: 'Listeden seçin.',
      });
    // Velinin adresi onay sırasında hesapla eşleştirilir; bu yüzden hesaplardaki biçimle saklanır.
    const contact = b.as === 'teacher' ? await this.guardianContact(me, b.guardianContact) : null;
    const doc = textToDoc(b.text, b.genre === 'poem' ? 'poetry' : 'prose');
    const token = b.as === 'teacher' ? randomBytes(24).toString('base64url') : null;
    const season = await this.base.currentSeason();
    const days = phase2Rules(season?.season.rules).littlePenGuardianDays;
    const workId = await this.db.transaction().execute(async (trx) => {
      const w = await trx
        .insertInto('works')
        .values({
          author_account_id: me,
          submitted_by_account_id: me,
          institution_id: teacher?.institution_id ?? null,
          season_id: null,
          category_id: null,
          genre_code: b.genre,
          level_code: 'primary',
          section: 'little_pens',
          language_code: config.defaultLanguage,
          is_serial: false,
          title: b.title,
          is_noncompeting: true,
          listed: false,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      const part = await trx
        .insertInto('work_parts')
        .values({
          work_id: w.id,
          part_no: 1,
          is_final: true,
          draft_body: JSON.stringify(doc),
          draft_saved_at: new Date(),
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      // Adres satır kimliğiyle şifrelenir; kimlik önceden üretilir ki kayıt tek adımda (CHECK ile) yazılsın.
      const entryId = randomUUID();
      await trx
        .insertInto('little_pen_entries')
        .values({
          id: entryId,
          work_id: w.id,
          child_pen_name: b.childPenName,
          child_age: b.childAge,
          submitted_by: me,
          submitter_kind: b.as,
          institution_id: teacher?.institution_id ?? null,
          guardian_token_hash: token ? hashToken(token) : null,
          guardian_status: b.as === 'guardian' ? 'approved' : 'pending',
          guardian_due_at: token ? new Date(this.base.now().getTime() + days * DAY) : null,
          guardian_decided_at: b.as === 'guardian' ? new Date() : null,
          own_work_declared_at: new Date(),
          guardian_contact_enc: contact ? encryptField(contact, entryId) : null,
        })
        .execute();
      // Veli kendi çocuğu için gönderdiyse onay beyanla verilmiştir; eser hemen denetime girer.
      if (b.as === 'guardian') await this.enqueue(trx, part.id, doc, me, 'new');
      return w.id;
    });
    if (token && contact) {
      const link = `${config.webUrl}/kucuk-kalemler/onay/${token}`;
      await this.mailer
        .send({
          channel: contact.includes('@') ? 'email' : 'phone',
          to: contact,
          subject: 'qLm Küçük Kalemler: çocuğunuzun eseri için onayınız',
          body: `Öğretmeni, çocuğunuzun "${b.title}" adlı eserini Küçük Kalemler sergisine göndermek istiyor. Eser yalnızca rumuz ve yaşla, yoruma ve oylamaya kapalı gösterilir. Onay sayfası: ${link}`,
        })
        .catch((e) => this.log.error(`Veli onay bağlantısı gönderilemedi (${workId}): ${e}`));
    }
    return { ok: true };
  }

  /** Gönderilen sürüm değişmez kayıttır; gönderim ön taramaya ve pedagoji uzmanı editöre gider. */
  private async enqueue(
    trx: Transaction<DB>,
    partId: string,
    doc: ReturnType<typeof textToDoc>,
    me: string,
    kind: 'new' | 'resubmission',
  ) {
    const last = await trx
      .selectFrom('part_revisions')
      .select((eb) => eb.fn.max('revision_no').as('m'))
      .where('part_id', '=', partId)
      .executeTakeFirst();
    const rev = await trx
      .insertInto('part_revisions')
      .values({
        part_id: partId,
        revision_no: Number(last?.m ?? 0) + 1,
        kind: kind === 'new' ? 'original' : 'resubmission',
        body: JSON.stringify(doc),
        body_text: docPlainText(doc),
        word_count: docWordCount(doc),
        content_hash: hashDoc(doc),
        created_by: me,
      })
      .returning('id')
      .executeTakeFirstOrThrow();
    const season = await this.base.currentSeason();
    const at = new Date();
    const h = (n: number) => new Date(at.getTime() + n * 3_600_000);
    await trx
      .insertInto('submissions')
      .values({
        part_id: partId,
        revision_id: rev.id,
        kind,
        language_code: config.defaultLanguage,
        required_specialty: 'pedagogy',
        submitted_at: at,
        target_at: h(season?.rules.reviewTargetHours ?? 6),
        due_at: h(season?.rules.reviewDueHours ?? 24),
      })
      .execute();
    await trx
      .updateTable('work_parts')
      .set({ status: 'submitted', first_submitted_at: at, draft_body: null })
      .where('id', '=', partId)
      .execute();
  }

  async resubmit(me: string, workId: string, text: string): Promise<Ok> {
    await this.db.transaction().execute(async (trx) => {
      const r = await trx
        .selectFrom('little_pen_entries as e')
        .innerJoin('works as w', 'w.id', 'e.work_id')
        .innerJoin('work_parts as p', (j) =>
          j.onRef('p.work_id', '=', 'w.id').on('p.part_no', '=', 1),
        )
        .select(['p.id as part_id', 'p.status', 'w.genre_code'])
        .where('e.work_id', '=', workId)
        .where('e.submitted_by', '=', me)
        .forUpdate('p')
        .executeTakeFirst();
      if (!r) throw new NotFoundException();
      if (r.status !== 'changes_requested')
        throw apiError(
          409,
          'not_editable',
          'Bu eserde düzeltme istenmedi. Durumunu listede görebilirsiniz.',
        );
      const doc = textToDoc(text, r.genre_code === 'poem' ? 'poetry' : 'prose');
      const prev = await trx
        .selectFrom('part_revisions')
        .select('content_hash')
        .where('part_id', '=', r.part_id)
        .orderBy('revision_no', 'desc')
        .limit(1)
        .executeTakeFirst();
      if (prev?.content_hash === hashDoc(doc))
        throw apiError(
          409,
          'same_content',
          'Metin önceki gönderimle aynı. Editörün notuna göre düzeltip yeniden gönderin.',
        );
      await this.enqueue(trx, r.part_id, doc, me, 'resubmission');
    });
    return { ok: true };
  }

  // ---------------------------------------------------------------- velinin onay sayfası
  private async byToken(token: string) {
    await this.expireStale();
    if (!/^[A-Za-z0-9_-]{20,64}$/.test(token)) throw new NotFoundException();
    const r = await this.db
      .selectFrom('little_pen_entries as e')
      .innerJoin('works as w', 'w.id', 'e.work_id')
      .innerJoin('work_parts as p', (j) =>
        j.onRef('p.work_id', '=', 'w.id').on('p.part_no', '=', 1),
      )
      .leftJoin('institutions as i', 'i.id', 'e.institution_id')
      .select([
        'e.id',
        'e.work_id',
        'e.child_pen_name',
        'e.child_age',
        'e.guardian_status',
        'e.guardian_due_at',
        'e.submitted_by',
        'e.guardian_contact_enc',
        'e.guardian_account_id',
        'e.withdrawn_at',
        'w.title',
        'i.name as institution',
        'p.id as part_id',
        'p.draft_body',
      ])
      .where('e.guardian_token_hash', '=', hashToken(token))
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    return r;
  }

  async consentPage(token: string, viewerId: string | null = null): Promise<LittlePenConsentPage> {
    const r = await this.byToken(token);
    const doc = DocSchema.safeParse(r.draft_body);
    const can =
      !!viewerId &&
      !r.withdrawn_at &&
      r.guardian_status === 'approved' &&
      r.guardian_account_id === viewerId;
    return {
      title: r.title,
      childPenName: r.child_pen_name,
      childAge: r.child_age,
      institutionName: r.institution,
      text: doc.success ? docToText(doc.data) : '',
      status: r.withdrawn_at ? 'withdrawn' : (r.guardian_status as LittlePenConsentPage['status']),
      dueOn: r.guardian_due_at ? iso(r.guardian_due_at).slice(0, 10) : null,
      canWithdraw: can,
      workId: can ? r.work_id : null,
    };
  }

  /**
   * Onay, Dilim 6 kararındaki gibi verilir (regions.guardian_verification): `adult_account` bölgede yalnızca bağlantının
   * gittiği adresin sahibi etkin yetişkin hesapla. Gönderen (öğretmen) hiçbir yöntemde onay veremez. Reddetmek
   * oturumsuz da olur: eser denetime girmez, zarar vermez.
   */
  private async canApprove(
    r: { id: string; submitted_by: string; guardian_contact_enc: string | null },
    viewerId: string | null,
  ): Promise<void> {
    if (viewerId === r.submitted_by)
      throw apiError(
        403,
        'forbidden',
        'Eseri gönderen kişi veli onayını veremez. Bağlantı velinin adresine gönderildi.',
      );
    const region = await this.db
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .select('regions.guardian_verification')
      .where('accounts.id', '=', r.submitted_by)
      .executeTakeFirstOrThrow();
    if (region.guardian_verification !== 'adult_account') return;
    const contact = decryptNullable(r.guardian_contact_enc, r.id);
    const a = viewerId
      ? await this.db
          .selectFrom('accounts')
          .select(['birth_date', 'email', 'phone'])
          .where('id', '=', viewerId)
          .where('status', '=', 'active')
          .executeTakeFirst()
      : undefined;
    const matches =
      !!a &&
      !!contact &&
      ageOn(new Date(a.birth_date)) >= 18 &&
      (a.email === contact || a.phone === contact);
    if (!matches)
      throw apiError(
        403,
        'guardian_account_needed',
        'Onay için bağlantının geldiği adresle açılmış bir qLm hesabıyla giriş yapmanız gerekir. Giriş yapın ya da bu adresle hesap açın, sonra bağlantıyı yeniden açın.',
      );
  }

  async decide(token: string, approve: boolean, viewerId: string | null = null): Promise<Ok> {
    const r = await this.byToken(token);
    if (approve) await this.canApprove(r, viewerId);
    await this.db.transaction().execute(async (trx) => {
      const claimed = await trx
        .updateTable('little_pen_entries')
        .set({
          guardian_status: approve ? 'approved' : 'rejected',
          guardian_decided_at: new Date(),
          // Onayda bağlantı geçerli kalır: veli aynı sayfadan eseri sonradan yayından kaldırabilir.
          guardian_token_hash: approve ? hashToken(token) : null,
          guardian_account_id: approve ? viewerId : null,
        })
        .where('id', '=', r.id)
        .where('guardian_status', '=', 'pending')
        .returning('id')
        .executeTakeFirst();
      if (!claimed)
        throw apiError(409, 'already_answered', 'Bu onay zaten yanıtlanmış ya da süresi dolmuş.');
      if (approve) {
        const doc = DocSchema.safeParse(r.draft_body);
        if (!doc.success)
          throw apiError(
            409,
            'missing_text',
            'Eserin metni bulunamadı. Öğretmenle iletişime geçin.',
          );
        await this.enqueue(trx, r.part_id, doc.data, r.submitted_by, 'new');
      }
    });
    await this.notify.notifyDecision(
      r.submitted_by,
      'little_pens',
      { change: approve ? 'guardian_approved' : 'guardian_rejected', title: r.title },
      `little_pens:${r.work_id}:guardian`,
    );
    return { ok: true };
  }

  /**
   * Yayından kaldırma: eseri gönderen ya da onayı veren veli hesabı eseri sergiden kaldırır (veli onayını geri
   * alır). Bekleyen gönderim iptal olur; eser okunamaz, kayıtlar (sürümler, kararlar) değişmeden kalır.
   */
  async withdraw(me: string, workId: string): Promise<Ok> {
    await this.db.transaction().execute(async (trx) => {
      const e = await trx
        .selectFrom('little_pen_entries as e')
        .innerJoin('works as w', 'w.id', 'e.work_id')
        .select(['e.id', 'e.submitted_by', 'e.guardian_account_id', 'e.withdrawn_at', 'w.status'])
        .where('e.work_id', '=', workId)
        .forUpdate('e')
        .executeTakeFirst();
      if (!e || (e.submitted_by !== me && e.guardian_account_id !== me))
        throw new NotFoundException();
      if (e.withdrawn_at || GONE.includes(e.status))
        throw apiError(
          409,
          'already_gone',
          'Bu yazı zaten sergide değil. Yapılacak bir işlem yok.',
        );
      const now = new Date();
      await trx
        .updateTable('little_pen_entries')
        .set({ withdrawn_at: now, withdrawn_by: me })
        .where('id', '=', e.id)
        .execute();
      await trx
        .updateTable('works')
        .set({
          status: 'withdrawn',
          withdrawn_at: now,
          withdraw_reason: 'Küçük Kalemler: yayından kaldırıldı.',
        })
        .where('id', '=', workId)
        .execute();
      const pending = await trx
        .selectFrom('submissions as s')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .select('s.id')
        .where('p.work_id', '=', workId)
        .where('s.status', 'in', OPEN_SUBMISSIONS as never)
        .execute();
      if (pending.length)
        await trx
          .updateTable('submissions')
          .set({ status: 'cancelled' })
          .where(
            'id',
            'in',
            pending.map((x) => x.id),
          )
          .execute();
      await trx
        .updateTable('work_parts')
        .set({ status: 'draft', scheduled_for: null })
        .where('work_id', '=', workId)
        .where('status', 'in', ['scheduled', 'submitted', 'screening', 'in_review', 'at_board'])
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: e.submitted_by === me ? 'author' : 'guardian',
          action: 'little_pens.withdraw',
          subject_type: 'work',
          subject_id: workId,
        })
        .execute();
    });
    return { ok: true };
  }
}
