import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  Ok,
  OpenTranslation,
  OwnerView,
  TranslationClaimBody,
  TranslationClaimResponse,
  TranslationGrantBody,
  TranslationPage,
  TranslationRevokeBody,
  TranslationRow,
  TranslatorView,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { phase2Rules } from '../../core/phase2-rules';
import { NotifyService } from '../notify/notify.service';
import { WorksBase } from './works-base';

type Db = Kysely<DB> | Transaction<DB>;
const iso = (d: Date | string | null) => (d ? new Date(d).toISOString() : null);
const DAY = 86_400_000;
/** Okura açık eser durumları: çeviri bunlardan birindeki eser için üstlenilir. */
const PUBLIC = ['active', 'completed', 'incomplete'] as const;

/**
 * S-16 çeviri yönetimi (G1). Asıl yazar izin verir ve hedef dilleri seçer; çevirmen dalında basamağı olan kullanıcı
 * üstlenir; çeviri asıl esere bağlı ayrı bir `works` satırıdır ve bölüm bölüm normal yayın hattından geçer.
 * Çeviri yarışmaya ve listelere girmez (yarışma dışı, `listed = false`); sıralamaya yalnızca asıl dildeki eser girer.
 */
@Injectable()
export class TranslationService {
  constructor(
    private readonly base: WorksBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async lapseDays(): Promise<number> {
    const s = await this.base.currentSeason();
    return phase2Rules(s?.season.rules).translationLapseDays;
  }

  private async langName(code: string): Promise<string> {
    const l = await this.db
      .selectFrom('languages')
      .select('name_native')
      .where('code', '=', code)
      .executeTakeFirst();
    return l?.name_native ?? code;
  }

  /** Süresi dolan üstlenmeleri düşürür (çalışan ve sayfa açılışı). Çevirmene ve asıl yazara bildirim gider. */
  async lapseDue(now = this.base.now()): Promise<number> {
    const days = await this.lapseDays();
    const cutoff = new Date(now.getTime() - days * DAY);
    const due = await this.db
      .selectFrom('translation_claims as c')
      .innerJoin('works as o', 'o.id', 'c.original_work_id')
      .select([
        'c.id',
        'c.translator_account_id',
        'c.translation_work_id',
        'c.language_code',
        'o.author_account_id',
        'o.title',
      ])
      .where('c.status', '=', 'active')
      .where(sql<boolean>`coalesce(c.last_part_at, c.claimed_at) < ${cutoff}`)
      .execute();
    for (const c of due) {
      const r = await this.db
        .updateTable('translation_claims')
        .set({ status: 'lapsed', ended_at: now })
        .where('id', '=', c.id)
        .where('status', '=', 'active')
        .returning('id')
        .executeTakeFirst();
      if (!r) continue;
      await this.closeEmptyWork(this.db, c.translation_work_id, now);
      const lang = await this.langName(c.language_code);
      const p = { workId: c.translation_work_id, title: c.title, language: lang, event: 'lapsed' };
      await this.notify.notifyDecision(
        c.translator_account_id,
        'translation',
        p,
        `tr-lapse-${c.id}`,
      );
      await this.notify.notifyDecision(c.author_account_id, 'translation', p, `tr-lapse-o-${c.id}`);
    }
    return due.length;
  }

  /** Yayımlanmış bölümü olmayan çeviri eseri geri çekilir; yayımlanmış bölümü olan kalır. */
  private async closeEmptyWork(db: Db, translationWorkId: string, now: Date): Promise<void> {
    const published = await db
      .selectFrom('work_parts')
      .select('id')
      .where('work_id', '=', translationWorkId)
      .where('status', '=', 'published')
      .limit(1)
      .executeTakeFirst();
    if (!published)
      await db
        .updateTable('works')
        .set({ status: 'withdrawn', withdrawn_at: now })
        .where('id', '=', translationWorkId)
        .where('status', 'in', ['draft', 'active'])
        .execute();
  }

  private async publishedParts(workId: string): Promise<number> {
    const r = await this.db
      .selectFrom('work_parts')
      .select((eb) => eb.fn.countAll<number>().as('n'))
      .where('work_id', '=', workId)
      .where('status', '=', 'published')
      .executeTakeFirstOrThrow();
    return Number(r.n);
  }

  private async isTranslator(accountId: string): Promise<boolean> {
    const c = await this.db
      .selectFrom('account_crafts')
      .select('rank')
      .where('account_id', '=', accountId)
      .where('craft_code', '=', 'translator')
      .executeTakeFirst();
    return !!c && c.rank !== 'candidate';
  }

  // ------------------------------------------------------------ sayfa
  async page(accountId: string, workId: string): Promise<TranslationPage> {
    await this.lapseDue();
    const w = await this.db
      .selectFrom('works')
      .select(['id', 'title', 'author_account_id', 'original_work_id', 'language_code', 'status'])
      .where('id', '=', workId)
      .executeTakeFirst();
    if (!w || w.original_work_id) throw new NotFoundException();
    const owner = w.author_account_id === accountId ? await this.ownerView(w) : null;
    return {
      workId,
      owner,
      translator: owner ? null : await this.translatorView(accountId),
      lapseDays: await this.lapseDays(),
    };
  }

  private async ownerView(w: {
    id: string;
    title: string;
    language_code: string;
  }): Promise<OwnerView> {
    const [grant, langs, claims, publishedParts] = await Promise.all([
      this.db
        .selectFrom('translation_grants')
        .selectAll()
        .where('work_id', '=', w.id)
        .executeTakeFirst(),
      this.db
        .selectFrom('languages')
        .select(['code', 'name_native', 'content_enabled'])
        .where('code', '<>', w.language_code)
        .orderBy('name_native')
        .execute(),
      this.db
        .selectFrom('translation_claims as c')
        .innerJoin('profiles as p', 'p.account_id', 'c.translator_account_id')
        .select([
          'c.id',
          'c.language_code',
          'c.status',
          'c.machine',
          'c.translation_work_id',
          'c.ended_at',
          'c.claimed_at',
          'p.pen_name',
        ])
        .where('c.original_work_id', '=', w.id)
        .orderBy('c.claimed_at', 'desc')
        .execute(),
      this.publishedParts(w.id),
    ]);
    const names = new Map(langs.map((l) => [l.code, l.name_native]));
    const granted = !!grant && !grant.revoked_at;
    const target = new Set(granted ? grant.target_languages : []);
    const rows: TranslationRow[] = [];
    const seen = new Set<string>();
    for (const c of claims) {
      // Her dil için en yeni üstlenme; düşen ve geri alınanlar bilgi olarak görünür.
      if (seen.has(c.language_code)) continue;
      seen.add(c.language_code);
      rows.push({
        claimId: c.id,
        language: c.language_code,
        languageName: names.get(c.language_code) ?? c.language_code,
        translatorPenName: String(c.pen_name),
        status: c.status as TranslationRow['status'],
        machine: c.machine,
        publishedParts: await this.publishedParts(c.translation_work_id),
        originalParts: publishedParts,
        endedAt: iso(c.ended_at),
      });
    }
    for (const code of target)
      if (!seen.has(code))
        rows.push({
          claimId: null,
          language: code,
          languageName: names.get(code) ?? code,
          translatorPenName: null,
          status: 'open',
          machine: false,
          publishedParts: 0,
          originalParts: publishedParts,
          endedAt: null,
        });
    return {
      workTitle: w.title,
      granted,
      languages: [...target],
      allowMachine: granted ? grant.allow_machine : false,
      revokedAt: iso(grant?.revoked_at ?? null),
      options: langs
        .filter((l) => l.content_enabled)
        .map((l) => ({ code: l.code, name: l.name_native })),
      closed: langs
        .filter((l) => !l.content_enabled)
        .map((l) => ({ code: l.code, name: l.name_native })),
      rows,
      publishedParts,
    };
  }

  private async translatorView(accountId: string): Promise<TranslatorView> {
    const eligible = await this.isTranslator(accountId);
    const days = await this.lapseDays();
    const mine = await this.db
      .selectFrom('translation_claims as c')
      .innerJoin('works as o', 'o.id', 'c.original_work_id')
      .innerJoin('languages as l', 'l.code', 'c.language_code')
      .select([
        'c.id',
        'c.translation_work_id',
        'c.language_code',
        'c.status',
        'c.machine',
        'c.last_part_at',
        'c.claimed_at',
        'c.ended_at',
        'o.title',
        'l.name_native',
      ])
      .where('c.translator_account_id', '=', accountId)
      .orderBy('c.claimed_at', 'desc')
      .limit(50)
      .execute();
    const open: OpenTranslation[] = [];
    if (eligible) {
      const rows = await this.db
        .selectFrom('translation_grants as g')
        .innerJoin('works as w', 'w.id', 'g.work_id')
        .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
        .select([
          'w.id',
          'w.title',
          'w.language_code',
          'g.target_languages',
          'g.allow_machine',
          'p.pen_name',
        ])
        .where('g.revoked_at', 'is', null)
        .where('w.status', 'in', [...PUBLIC])
        .where('w.original_work_id', 'is', null)
        .where('w.section', '<>', 'little_pens')
        .where('w.author_account_id', '<>', accountId)
        .where((eb) =>
          eb.exists(
            eb
              .selectFrom('work_parts as wp')
              .select('wp.id')
              .whereRef('wp.work_id', '=', 'w.id')
              .where('wp.status', '=', 'published'),
          ),
        )
        .orderBy('w.title')
        .limit(200)
        .execute();
      const langs = await this.db
        .selectFrom('languages')
        .select(['code', 'name_native'])
        .where('content_enabled', '=', true)
        .execute();
      const name = new Map(langs.map((l) => [l.code, l.name_native]));
      const taken = await this.db
        .selectFrom('translation_claims')
        .select(['original_work_id', 'language_code'])
        .where('status', '=', 'active')
        .execute();
      const busy = new Set(taken.map((t) => `${t.original_work_id}:${t.language_code}`));
      for (const r of rows)
        for (const code of r.target_languages) {
          if (!name.has(code) || code === r.language_code || busy.has(`${r.id}:${code}`)) continue;
          open.push({
            workId: r.id,
            title: r.title,
            language: r.language_code,
            targetLanguage: code,
            targetName: name.get(code) ?? code,
            machineAllowed: r.allow_machine,
            penName: String(r.pen_name),
          });
        }
    }
    return {
      eligible,
      open,
      mine: await Promise.all(
        mine.map(async (c) => ({
          claimId: c.id,
          translationWorkId: c.translation_work_id,
          workTitle: c.title,
          language: c.language_code,
          languageName: c.name_native,
          status: c.status as TranslatorView['mine'][number]['status'],
          machine: c.machine,
          publishedParts: await this.publishedParts(c.translation_work_id),
          lapsesAt:
            c.status === 'active'
              ? new Date(
                  new Date(c.last_part_at ?? c.claimed_at).getTime() + days * DAY,
                ).toISOString()
              : null,
          endedAt: iso(c.ended_at),
        })),
      ),
    };
  }

  // ------------------------------------------------------------ yazar: izin
  private async ownOriginal(accountId: string, workId: string) {
    const w = await this.base.ownWork(accountId, workId);
    if (w.original_work_id) throw new NotFoundException();
    return w;
  }

  private async licenseDoc(db: Db) {
    const doc = await db
      .selectFrom('legal_documents')
      .select('id')
      .where('kind', '=', 'translation_license')
      .orderBy('effective_from', 'desc')
      .limit(1)
      .executeTakeFirst();
    if (!doc)
      throw apiError(
        409,
        'license_text_missing',
        'Çeviri izni metni henüz yayımlanmadı. Koordinatöre bildirin; metin yayımlanınca yeniden deneyin.',
      );
    return doc.id;
  }

  async grant(accountId: string, workId: string, b: TranslationGrantBody): Promise<Ok> {
    const w = await this.ownOriginal(accountId, workId);
    if ((await this.base.author(accountId)).age < 18 || w.section === 'little_pens')
      throw apiError(
        403,
        'adult_only',
        'Çeviri izni yalnızca 18 yaş ve üstü yazarlar tarafından verilebilir. Eseriniz yayında kalmaya devam eder.',
      );
    if (!['draft', 'active', 'completed', 'incomplete'].includes(w.status))
      throw apiError(
        409,
        'work_closed',
        'Bu eserde çeviri izni verilemiyor. Eserin durumunu eser yönetiminden görebilirsiniz.',
      );
    const langs = [...new Set(b.languages)];
    const open = await this.db
      .selectFrom('languages')
      .select('code')
      .where('code', 'in', langs)
      .where('content_enabled', '=', true)
      .execute();
    const ok = new Set(open.map((l) => l.code));
    const bad = langs.filter((l) => !ok.has(l) || l === w.language_code);
    if (bad.length)
      throw apiError(
        422,
        'language_closed',
        'Seçtiğiniz dillerden biri içerik gönderimine kapalı ya da eserin kendi dili. Listedeki açık dillerden seçin.',
        { languages: 'Bu dil seçilemez.' },
      );
    const now = this.base.now();
    await this.db.transaction().execute(async (trx) => {
      const docId = await this.licenseDoc(trx);
      const consent = await trx
        .insertInto('consents')
        .values({
          account_id: accountId,
          document_id: docId,
          subject_type: 'work',
          subject_id: workId,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      // Önceki izin kayıtları kapanır; yenisi yazılır.
      await trx
        .updateTable('content_licenses')
        .set({ revoked_at: now })
        .where('work_id', '=', workId)
        .where('kind', 'in', ['translation', 'machine_translation'])
        .where('revoked_at', 'is', null)
        .execute();
      const lic = await trx
        .insertInto('content_licenses')
        .values({ work_id: workId, kind: 'translation', consent_id: consent.id })
        .returning('id')
        .executeTakeFirstOrThrow();
      const mlic = b.allowMachine
        ? await trx
            .insertInto('content_licenses')
            .values({ work_id: workId, kind: 'machine_translation', consent_id: consent.id })
            .returning('id')
            .executeTakeFirstOrThrow()
        : null;
      await trx
        .insertInto('translation_grants')
        .values({
          work_id: workId,
          target_languages: langs,
          allow_machine: b.allowMachine,
          license_id: lic.id,
          machine_license_id: mlic?.id ?? null,
          granted_at: now,
        })
        .onConflict((oc) =>
          oc.column('work_id').doUpdateSet({
            target_languages: langs,
            allow_machine: b.allowMachine,
            license_id: lic.id,
            machine_license_id: mlic?.id ?? null,
            granted_at: now,
            revoked_at: null,
            on_revoke: null,
          }),
        )
        .execute();
      // Makine çevirisi izni kalkarsa süren makine çevirisi üstlenmeleri kapanır.
      if (!b.allowMachine) await this.endClaims(trx, workId, 'revoked', now, true);
    });
    return { ok: true };
  }

  /** Etkin üstlenmeleri kapatır (yalnızca makine çevirileri ya da hepsi); yayımlanmamış çeviri eseri geri çekilir. */
  private async endClaims(
    trx: Transaction<DB>,
    workId: string,
    status: 'revoked' | 'released',
    now: Date,
    machineOnly = false,
  ): Promise<{ id: string; translator: string; workId: string }[]> {
    let q = trx
      .updateTable('translation_claims')
      .set({ status, ended_at: now })
      .where('original_work_id', '=', workId)
      .where('status', '=', 'active');
    if (machineOnly) q = q.where('machine', '=', true);
    const ended = await q
      .returning(['id', 'translator_account_id', 'translation_work_id'])
      .execute();
    for (const c of ended) await this.closeEmptyWork(trx, c.translation_work_id, now);
    return ended.map((c) => ({
      id: c.id,
      translator: c.translator_account_id,
      workId: c.translation_work_id,
    }));
  }

  async revoke(accountId: string, workId: string, b: TranslationRevokeBody): Promise<Ok> {
    const w = await this.ownOriginal(accountId, workId);
    const now = this.base.now();
    const notices = await this.db.transaction().execute(async (trx) => {
      const g = await trx
        .selectFrom('translation_grants')
        .select('revoked_at')
        .where('work_id', '=', workId)
        .forUpdate()
        .executeTakeFirst();
      if (!g || g.revoked_at)
        throw apiError(
          409,
          'not_granted',
          'Bu eser için verilmiş bir çeviri izni yok. Önce izin verebilirsiniz.',
        );
      await trx
        .updateTable('translation_grants')
        .set({ revoked_at: now, on_revoke: b.onRevoke })
        .where('work_id', '=', workId)
        .execute();
      await trx
        .updateTable('content_licenses')
        .set({ revoked_at: now })
        .where('work_id', '=', workId)
        .where('kind', 'in', ['translation', 'machine_translation'])
        .where('revoked_at', 'is', null)
        .execute();
      const ended = await this.endClaims(trx, workId, 'revoked', now);
      if (b.onRevoke === 'remove')
        await trx
          .updateTable('works')
          .set({ status: 'removed' })
          .where('original_work_id', '=', workId)
          .where('status', 'not in', ['removed', 'withdrawn'])
          .execute();
      return ended;
    });
    for (const n of notices)
      await this.notify.notifyDecision(
        n.translator,
        'translation',
        {
          workId: n.workId,
          title: w.title,
          event: b.onRevoke === 'remove' ? 'revoked_removed' : 'revoked',
        },
        `tr-revoke-${n.id}`,
      );
    return { ok: true };
  }

  // ------------------------------------------------------------ çevirmen
  async claim(accountId: string, b: TranslationClaimBody): Promise<TranslationClaimResponse> {
    await this.lapseDue();
    const me = await this.base.author(accountId);
    const blocked = await this.base.block(accountId, me.status);
    if (blocked)
      throw apiError(
        403,
        blocked,
        'Hesabınız şu anda yeni iş üstlenemiyor. Ayrıntıyı bildirimlerinizde bulabilirsiniz.',
      );
    if (me.age < 18)
      throw apiError(
        403,
        'adult_only',
        'Çeviri üstlenmek 18 yaş ve üstü içindir. Okuyarak ve yazarak devam edebilirsiniz.',
      );
    if (!(await this.isTranslator(accountId)))
      throw apiError(
        403,
        'no_translator_rank',
        'Çevirmen dalında henüz basamağınız yok. Yazarlar Bölümü başvurusunu çevirmen dalı için yapabilirsiniz.',
      );
    const o = await this.db
      .selectFrom('works')
      .selectAll()
      .where('id', '=', b.workId)
      .where('original_work_id', 'is', null)
      .executeTakeFirst();
    if (!o || !(PUBLIC as readonly string[]).includes(o.status)) throw new NotFoundException();
    if (o.author_account_id === accountId)
      throw apiError(
        403,
        'own_work',
        'Kendi eserinizin çevirisini bu yoldan üstlenemezsiniz. Başka bir eser seçin.',
      );
    const g = await this.db
      .selectFrom('translation_grants')
      .selectAll()
      .where('work_id', '=', o.id)
      .executeTakeFirst();
    if (!g || g.revoked_at || !g.target_languages.includes(b.language))
      throw apiError(
        403,
        'translation_not_allowed',
        'Yazar bu eser için bu dilde çeviriye izin vermemiş. Başka bir eser ya da dil seçin.',
      );
    if (b.machine && !g.allow_machine)
      throw apiError(
        403,
        'machine_not_allowed',
        'Yazar makine çevirisine izin vermemiş. İnsan çevirisi olarak üstlenebilirsiniz.',
      );
    const lang = await this.db
      .selectFrom('languages')
      .select('code')
      .where('code', '=', b.language)
      .where('content_enabled', '=', true)
      .executeTakeFirst();
    if (!lang)
      throw apiError(
        409,
        'language_closed',
        'Hedef dil içerik gönderimine kapalı. Açık bir dil seçin.',
      );
    const now = this.base.now();
    const translationWorkId = await this.db
      .transaction()
      .execute(async (trx) => {
        const docs = await trx
          .selectFrom('legal_documents')
          .select(['id', 'kind'])
          .where('kind', 'in', ['translation_license', 'content_license'])
          .orderBy('effective_from', 'desc')
          .execute();
        const tl = docs.find((d) => d.kind === 'translation_license');
        const cl = docs.find((d) => d.kind === 'content_license');
        if (!tl || !cl)
          throw apiError(
            503,
            'documents_missing',
            'Çeviri izni ve yayın izni metinleri henüz hazır değil. Bir süre sonra yeniden deneyin.',
          );
        const w = await trx
          .insertInto('works')
          .values({
            author_account_id: accountId,
            translator_account_id: accountId,
            original_work_id: o.id,
            is_machine_translation: b.machine,
            genre_code: o.genre_code,
            level_code: o.level_code,
            section: o.section,
            language_code: b.language,
            is_serial: o.is_serial,
            estimated_parts: o.estimated_parts,
            title: b.title,
            is_noncompeting: true,
            listed: false,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        await trx
          .insertInto('translation_claims')
          .values({
            original_work_id: o.id,
            language_code: b.language,
            translator_account_id: accountId,
            translation_work_id: w.id,
            machine: b.machine,
            claimed_at: now,
          })
          .execute();
        await trx
          .insertInto('ai_declarations')
          .values({
            work_id: w.id,
            used_none: !b.machine,
            used_other: b.machine,
            detail: b.machine ? 'Makine çevirisi' : null,
          })
          .execute();
        const license = await trx
          .insertInto('consents')
          .values({
            account_id: accountId,
            document_id: cl.id,
            subject_type: 'work',
            subject_id: w.id,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        const claimConsent = await trx
          .insertInto('consents')
          .values({
            account_id: accountId,
            document_id: tl.id,
            subject_type: 'work',
            subject_id: w.id,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        await trx
          .insertInto('content_licenses')
          .values([
            { work_id: w.id, kind: 'platform', consent_id: license.id },
            { work_id: w.id, kind: 'translation', consent_id: claimConsent.id },
          ])
          .execute();
        await trx
          .insertInto('account_crafts')
          .values({ account_id: accountId, craft_code: 'translator', rank: 'candidate' })
          .onConflict((oc) => oc.doNothing())
          .execute();
        return w.id;
      })
      .catch((e) => {
        if ((e as { code?: string }).code === '23505')
          throw apiError(
            409,
            'already_claimed',
            'Bu eserin bu dilini başka bir çevirmen üstlenmiş. Başka bir eser ya da dil seçin.',
          );
        throw e;
      });
    await this.notify.notifyDecision(
      o.author_account_id,
      'translation',
      { workId: o.id, title: o.title, language: await this.langName(b.language), event: 'claimed' },
      `tr-claim-${translationWorkId}`,
    );
    return { translationWorkId };
  }

  async release(accountId: string, claimId: string): Promise<Ok> {
    const now = this.base.now();
    const r = await this.db.transaction().execute(async (trx) => {
      const c = await trx
        .updateTable('translation_claims')
        .set({ status: 'released', ended_at: now })
        .where('id', '=', claimId)
        .where('translator_account_id', '=', accountId)
        .where('status', '=', 'active')
        .returning(['translation_work_id', 'original_work_id'])
        .executeTakeFirst();
      if (!c) throw new NotFoundException();
      await this.closeEmptyWork(trx, c.translation_work_id, now);
      return c;
    });
    void r;
    return { ok: true };
  }
}
