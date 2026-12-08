import { createHash } from 'node:crypto';
import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type Doc,
  DocSchema,
  docLineCount,
  docToText,
  docWordCount,
  type EditorState,
  type GenreCode,
  type Ok,
  type SaveDraftBody,
  type SaveDraftResponse,
  type ScriptureResults,
  textToDoc,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { assertTranslationOpen } from './translation-guard';
import { type WorkRow, WorksBase } from './works-base';

export const EDITABLE = ['draft', 'changes_requested'];
const OPEN = ['draft', 'active'];

export const hashDoc = (d: Doc) => createHash('sha256').update(JSON.stringify(d)).digest('hex');

/** S-04: bölüm taslağı, otomatik kayıt, sürüm geçmişi, kaynak arama. */
@Injectable()
export class DraftService {
  constructor(
    private readonly base: WorksBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async genre(code: string) {
    return this.db
      .selectFrom('genres')
      .selectAll()
      .where('code', '=', code)
      .executeTakeFirstOrThrow();
  }

  /** Kaydedilmemiş yeni bölümün numarası geçerli mi: bölümlü eserde sıradaki, tek parçada 1. */
  private async assertNewPartNo(w: WorkRow, partNo: number) {
    if (!Number.isInteger(partNo) || partNo < 1) throw new NotFoundException();
    if (!OPEN.includes(w.status))
      throw apiError(
        409,
        'work_closed',
        'Bu esere yeni bölüm eklenemez. Eserin durumunu eser yönetiminden görebilirsiniz.',
      );
    const max = await this.db
      .selectFrom('work_parts')
      .select((eb) => eb.fn.max('part_no').as('m'))
      .where('work_id', '=', w.id)
      .executeTakeFirst();
    const last = Number(max?.m ?? 0);
    if (!w.is_serial ? partNo !== 1 : partNo !== last + 1) throw new NotFoundException();
    if (w.is_serial) {
      const fin = await this.db
        .selectFrom('work_parts')
        .select('id')
        .where('work_id', '=', w.id)
        .where('is_final', '=', true)
        .where('status', 'not in', ['draft', 'rejected', 'changes_requested'])
        .executeTakeFirst();
      if (fin)
        throw apiError(409, 'work_closed', 'Son bölüm gönderildi; bu esere yeni bölüm eklenemez.');
    }
  }

  async state(accountId: string, workId: string, partNo: number): Promise<EditorState> {
    const w = await this.base.ownWork(accountId, workId);
    await assertTranslationOpen(this.db, w);
    const g = await this.genre(w.genre_code);
    const mode = g.editor_mode === 'poetry' ? 'poetry' : 'prose';
    const part = await this.db
      .selectFrom('work_parts')
      .selectAll()
      .where('work_id', '=', workId)
      .where('part_no', '=', partNo)
      .executeTakeFirst();
    if (!part) await this.assertNewPartNo(w, partNo);

    const revs = part
      ? await this.db
          .selectFrom('part_revisions')
          .select(['revision_no', 'kind', 'created_at', 'word_count', 'body'])
          .where('part_id', '=', part.id)
          .orderBy('revision_no', 'desc')
          .execute()
      : [];
    const body = (part?.draft_body ?? revs[0]?.body ?? null) as Doc | null;

    let editorNote: string | null = null;
    if (part?.status === 'changes_requested') {
      const d = await this.db
        .selectFrom('review_decisions as d')
        .innerJoin('submissions as s', 's.id', 'd.submission_id')
        .select('d.note_to_author')
        .where('s.part_id', '=', part.id)
        .where('d.outcome', '=', 'request_changes')
        .orderBy('d.created_at', 'desc')
        .executeTakeFirst();
      editorNote = d?.note_to_author ?? null;
    }

    const season = await this.base.seasonOf(w.season_id);
    const theme = season
      ? await this.db
          .selectFrom('themes')
          .select(['id', 'title', 'body'])
          .where('season_id', '=', season.season.id)
          .where('language_code', '=', w.language_code)
          .executeTakeFirst()
      : undefined;
    const guide = theme
      ? await this.db
          .selectFrom('theme_resources')
          .select(['title', 'body'])
          .where('theme_id', '=', theme.id)
          .where('kind', 'in', ['writing_guide', 'common_mistakes'])
          .where((eb) => eb.or([eb('genre_code', 'is', null), eb('genre_code', '=', w.genre_code)]))
          .orderBy('sort_order')
          .limit(5)
          .execute()
      : [];
    let previousEnd: string | null = null;
    if (partNo > 1) {
      const prev = await this.db
        .selectFrom('work_parts')
        .select(['id', 'draft_body'])
        .where('work_id', '=', workId)
        .where('part_no', '=', partNo - 1)
        .executeTakeFirst();
      if (prev) {
        const r = await this.db
          .selectFrom('part_revisions')
          .select('body_text')
          .where('part_id', '=', prev.id)
          .orderBy('revision_no', 'desc')
          .executeTakeFirst();
        const text =
          r?.body_text ?? (prev.draft_body ? docToText(prev.draft_body as unknown as Doc) : '');
        const paras = text.split(/\n{2,}/).filter((p) => p.trim());
        previousEnd = paras.slice(-2).join('\n\n').slice(-600) || null;
      }
    }

    const readOnly = part ? !EDITABLE.includes(part.status) : false;
    return {
      workId,
      workTitle: w.title,
      genre: w.genre_code as GenreCode,
      mode,
      partNo,
      title: part?.title ?? null,
      status: part?.status ?? null,
      readOnly: readOnly || !OPEN.includes(w.status),
      text: body ? docToText(body) : '',
      version: part?.draft_version ?? 0,
      savedAt: part?.draft_saved_at ? new Date(part.draft_saved_at).toISOString() : null,
      limits: {
        minWords: g.min_words,
        maxWords: g.max_words,
        maxLines: g.max_lines,
        listMinWords: g.publish_mode === 'serial' ? g.min_part_words : null,
      },
      titleMaxLength: 80,
      editorNote,
      side: {
        theme: theme ? { title: theme.title, body: theme.body } : null,
        guide,
        previousEnd,
      },
      revisions: revs.map((r) => ({
        revisionNo: r.revision_no,
        kind: r.kind,
        createdAt: new Date(r.created_at).toISOString(),
        wordCount: r.word_count,
      })),
      canDelete: !!part && part.status === 'draft' && revs.length === 0,
    };
  }

  /** Metni belgeye çevirir; kaynaktan seçilen alıntıların künye ve metni kaynak kaydından alınır. */
  async toDoc(text: string, mode: 'prose' | 'poetry', language: string): Promise<Doc> {
    const doc = textToDoc(text, mode);
    for (const b of doc.content) {
      if (b.type !== 'scripture' || !b.sourceId) continue;
      const ok = /^[0-9a-f-]{36}$/i.test(b.sourceId)
        ? await this.db
            .selectFrom('scripture_sources')
            .select(['id', 'ref_label', 'content_text'])
            .where('id', '=', b.sourceId)
            .where('language_code', '=', language)
            .where('verified_at', 'is not', null)
            .where('unusable_reason', 'is', null)
            .where('replaced_by', 'is', null)
            .executeTakeFirst()
        : undefined;
      if (ok) {
        b.ref = ok.ref_label;
        b.meaning = ok.content_text;
      } else b.sourceId = null;
    }
    return DocSchema.parse(doc) as Doc;
  }

  async save(
    accountId: string,
    workId: string,
    partNo: number,
    b: SaveDraftBody,
  ): Promise<SaveDraftResponse> {
    const w = await this.base.ownWork(accountId, workId);
    const g = await this.genre(w.genre_code);
    const mode = g.editor_mode === 'poetry' ? 'poetry' : 'prose';
    const doc = await this.toDoc(b.text, mode, w.language_code);
    const now = this.base.now();
    const conflict = () =>
      apiError(
        409,
        'draft_conflict',
        'Bu bölümün daha yeni bir taslağı başka bir cihazda kaydedilmiş. İki sürümü karşılaştırıp birini seçebilirsiniz.',
      );
    const res = await this.db
      .transaction()
      .execute(async (trx) => {
        const part = await trx
          .selectFrom('work_parts')
          .select(['id', 'status', 'draft_version'])
          .where('work_id', '=', workId)
          .where('part_no', '=', partNo)
          .forUpdate()
          .executeTakeFirst();
        if (!part) {
          await this.assertNewPartNo(w, partNo);
          if (b.baseVersion !== 0) throw conflict();
          await trx
            .insertInto('work_parts')
            .values({
              work_id: workId,
              part_no: partNo,
              title: b.title,
              is_final: !w.is_serial,
              draft_body: JSON.stringify(doc),
              draft_saved_at: now,
              draft_version: 1,
            })
            .execute();
          return 1;
        }
        if (!EDITABLE.includes(part.status))
          throw apiError(
            409,
            'not_editable',
            'Gönderilmiş bölüm değiştirilemez. Düzeltme istenirse yeniden açılır.',
          );
        if (!OPEN.includes(w.status))
          throw apiError(409, 'work_closed', 'Bu eserde değişiklik yapılamıyor.');
        if (part.draft_version !== b.baseVersion) throw conflict();
        const next = part.draft_version + 1;
        await trx
          .updateTable('work_parts')
          .set({
            title: b.title,
            draft_body: JSON.stringify(doc),
            draft_saved_at: now,
            draft_version: next,
          })
          .where('id', '=', part.id)
          .execute();
        return next;
      })
      .catch((e) => {
        // Aynı numaralı bölümü iki cihaz aynı anda açarsa ikincisi benzersizlik hatası alır.
        if ((e as { code?: string }).code === '23505') throw conflict();
        throw e;
      });
    return {
      version: res,
      savedAt: now.toISOString(),
      words: docWordCount(doc),
      lines: docLineCount(doc),
    };
  }

  async remove(accountId: string, workId: string, partNo: number): Promise<Ok> {
    await this.base.ownWork(accountId, workId);
    await this.db.transaction().execute(async (trx) => {
      const part = await trx
        .selectFrom('work_parts')
        .select(['id', 'status'])
        .where('work_id', '=', workId)
        .where('part_no', '=', partNo)
        .forUpdate()
        .executeTakeFirst();
      if (!part) throw new NotFoundException();
      const sent = await trx
        .selectFrom('part_revisions')
        .select('id')
        .where('part_id', '=', part.id)
        .executeTakeFirst();
      if (part.status !== 'draft' || sent)
        throw apiError(
          409,
          'not_deletable',
          'Yalnızca hiç gönderilmemiş taslak silinebilir. Gönderilen bölüm kayıtlarda kalır.',
        );
      await trx.deleteFrom('work_parts').where('id', '=', part.id).execute();
    });
    return { ok: true };
  }

  async scripture(q: { q: string; language: string }): Promise<ScriptureResults> {
    const like = `%${q.q.replace(/[%_\\]/g, (c) => `\\${c}`)}%`;
    const rows = await this.db
      .selectFrom('scripture_sources')
      .select(['id', 'kind', 'ref_label', 'content_text', 'translation_source'])
      .where('language_code', '=', q.language || config.defaultLanguage)
      // Doğrulanmamış, "kullanılmaz" işaretli ya da yeni sürümü olan kaynak yazara sunulmaz (F8).
      .where('verified_at', 'is not', null)
      .where('unusable_reason', 'is', null)
      .where('replaced_by', 'is', null)
      .where((eb) => eb.or([eb('ref_label', 'ilike', like), eb('content_text', 'ilike', like)]))
      .orderBy('ref_label')
      .limit(8)
      .execute();
    return {
      items: rows.map((r) => ({
        id: r.id,
        kind: r.kind as 'quran' | 'hadith',
        ref: r.ref_label,
        text: r.content_text,
        translation: r.translation_source,
      })),
    };
  }
}
