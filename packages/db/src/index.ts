import { Kysely, PostgresDialect } from 'kysely';
import pg from 'pg';
import type { DB } from './generated/db.js';

export type { DB } from './generated/db.js';
export * as T from './generated/db.js';

/**
 * Okur tarafı modüllerinin görebildiği tablolar ve görünümler.
 * Kural: okur sorguları yayımlanmamış içeriğe hiçbir yoldan ulaşamaz. Bu yüzden
 * works, work_parts ve part_revisions burada YOKTUR; metin yalnızca reader_parts görünümünden gelir.
 */
export type ReaderView = Pick<
  DB,
  | 'reader_parts'
  | 'reader_ai_declarations'
  | 'daily_lists'
  | 'daily_list_entries'
  | 'ranking_formulas'
  | 'categories'
  | 'genres'
  | 'levels'
  | 'seasons'
  | 'programs'
  | 'themes'
  | 'theme_resources'
  | 'reading_progress'
  | 'follows'
  | 'reading_list_items'
  | 'votes'
  | 'comments'
  | 'reader_profiles'
  | 'reader_author_titles'
  | 'reader_daily_activity'
  | 'account_blocks'
  | 'account_badges'
  | 'badges'
  | 'sanctions'
  | 'reader_awards'
  | 'reader_category_results'
  | 'languages'
  | 'reader_translations'
  | 'reader_part_media'
  | 'reader_critiques'
  | 'reader_little_pens'
  | 'reader_anthologies'
  | 'reader_work_contributors'
>;

/** Hakem modülünün görebildiği tek metin kaynağı: kimliksiz görünüm. */
export type JudgeView = Pick<
  DB,
  | 'judge_blind_parts'
  | 'judge_blind_citations'
  | 'judge_assignments'
  | 'judge_scores'
  | 'judge_score_drafts'
  | 'judging_rounds'
  | 'final_minutes'
  | 'categories'
>;

export function createDb(connectionString: string): Kysely<DB> {
  return new Kysely<DB>({
    dialect: new PostgresDialect({ pool: new pg.Pool({ connectionString, max: 10 }) }),
  });
}

/** Tam veritabanı nesnesini dar bir görünüme indirger (yalnızca tip düzeyinde). */
export function asView<V>(db: Kysely<DB>): Kysely<V> {
  return db as unknown as Kysely<V>;
}
