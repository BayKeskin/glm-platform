import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type Corner,
  cornerGenre,
  corners,
  type GenreCode,
  type LevelCode,
  type ReadingBreak,
  type WorkStatus,
} from '@qlm/contracts';
import { asView, type DB, type ReaderView } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { type EngagementRules, engagementRules } from './engagement.rules';

/** Görünüm sütunları tipte null olabilir; görünüm tanımı gereği dolu olanları daraltır. */
export type NN<T> = { [K in keyof T]: NonNullable<T[K]> };
export const nn = <T>(row: T): NN<T> => row as NN<T>;

export const WORDS_PER_MINUTE = 200;
const CHILD_LEVELS = new Set<string>(['primary', 'middle']);

export const i18n = (v: unknown, lang: string = config.defaultLanguage): string => {
  const m = (v ?? {}) as Record<string, string>;
  return m[lang] ?? m[config.defaultLanguage] ?? Object.values(m)[0] ?? '';
};

/** Programın saat dilimine göre gün (YYYY-MM-DD). */
export const dayIn = (tz: string, d: Date | string): string =>
  new Intl.DateTimeFormat('en-CA', { timeZone: tz, dateStyle: 'short' }).format(new Date(d));

export const toDate = (d: Date | string): string =>
  typeof d === 'string' ? d.slice(0, 10) : d.toISOString().slice(0, 10);

export const cornerOf = (genre: string): Corner =>
  corners.find((c) => cornerGenre[c] === (genre as GenreCode)) ?? 'tefrika';

export const workStatus = (s: string): WorkStatus =>
  s === 'completed' ? 'completed' : s === 'incomplete' ? 'incomplete' : 'ongoing';

export const isChildLevel = (level: string) => CHILD_LEVELS.has(level);

/**
 * Okur modüllerinin ortak yardımcıları. Yalnızca ReaderView kullanılır; hesabın doğum tarihi
 * için tek istisna `viewerAge`'dir (accounts tablosu, yalnızca yaş hesabı için okunur).
 */
@Injectable()
export class ReaderBase {
  readonly db: Kysely<ReaderView>;
  constructor(@InjectDb() private readonly full: Kysely<DB>) {
    this.db = asView<ReaderView>(full);
  }

  /** Giriş yoksa null. */
  async viewerAge(viewerId: string | null): Promise<number | null> {
    if (!viewerId) return null;
    const a = await this.full
      .selectFrom('accounts')
      .select('birth_date')
      .where('id', '=', viewerId)
      .executeTakeFirst();
    if (!a) return null;
    const b = new Date(a.birth_date);
    const now = new Date();
    let age = now.getUTCFullYear() - b.getUTCFullYear();
    if (
      now.getUTCMonth() < b.getUTCMonth() ||
      (now.getUTCMonth() === b.getUTCMonth() && now.getUTCDate() < b.getUTCDate())
    )
      age--;
    return age;
  }

  /**
   * Çocuk hesabında günlük okuma sınırı (mola ekranı). Sınır, veli ayarı yoksa bölgenin varsayılanıdır;
   * yetişkinde ve sınırı olmayan bölgede `limited` her zaman false. Okunan süre programın gününe göre sayılır.
   */
  async readingBreak(viewerId: string | null): Promise<ReadingBreak> {
    const none = { limited: false, limitMinutes: null, usedMinutes: 0 };
    if (!viewerId) return none;
    const a = await this.full
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .leftJoin('notification_settings', 'notification_settings.account_id', 'accounts.id')
      .select([
        'accounts.birth_date',
        'regions.guardian_until_age',
        'regions.child_daily_read_minutes',
        'notification_settings.daily_read_minutes',
      ])
      .where('accounts.id', '=', viewerId)
      .executeTakeFirst();
    if (!a) return none;
    const age = (await this.viewerAge(viewerId)) ?? 99;
    const limit = a.daily_read_minutes ?? a.child_daily_read_minutes;
    if (age >= a.guardian_until_age || !limit) return none;
    // Gün, okuma süresini yazan ProgressService ile aynı saat diliminden (programın) hesaplanır. Hesabın
    // kendi saat dilimi kullanılırsa çocuk ayarından dilimi değiştirerek boş bir güne geçebiliyordu.
    const tz = (await this.season())?.timezone ?? 'Europe/Istanbul';
    const today = await this.full
      .selectFrom('reader_daily_activity')
      .select('active_seconds')
      .where('account_id', '=', viewerId)
      .where('activity_date', '=', sql<Date>`${dayIn(tz, new Date())}::date`)
      .executeTakeFirst();
    const used = Math.floor((today?.active_seconds ?? 0) / 60);
    return { limited: used >= limit, limitMinutes: limit, usedMinutes: used };
  }

  /**
   * Düzey okura açık mı? Misafir yetişkin düzeyini görmez (Varsayım, D1); 18 yaş altı kendi yaşından
   * yüksek düzeyleri göremez, doğrudan bağlantıyla da açamaz.
   */
  async canSeeLevel(level: LevelCode | string, viewerId: string | null): Promise<boolean> {
    const lv = await this.db
      .selectFrom('levels')
      .select(['reader_min_age'])
      .where('code', '=', level)
      .executeTakeFirst();
    if (!lv) return false;
    const age = await this.viewerAge(viewerId);
    if (age === null) return level !== 'adult';
    if (age >= 18) return true;
    return lv.reader_min_age <= age;
  }

  async requireLevel(level: string, viewerId: string | null): Promise<void> {
    if (!(await this.canSeeLevel(level, viewerId))) throw new NotFoundException();
  }

  /** Programın görünen sezonu ve saat dilimi. */
  async season() {
    return this.db
      .selectFrom('seasons')
      .innerJoin('programs', 'programs.id', 'seasons.program_id')
      .select([
        'seasons.id',
        'seasons.season_year',
        'seasons.name_i18n',
        'seasons.writing_starts_at',
        'seasons.writing_ends_at',
        'seasons.completion_ends_at',
        'seasons.reading_ends_at',
        'seasons.rules',
        'seasons.results_at',
        'programs.default_language',
        'programs.timezone',
      ])
      .where('programs.slug', '=', config.defaultProgram)
      .where('seasons.status', 'not in', ['draft', 'archived'])
      .orderBy('seasons.season_year', 'desc')
      .executeTakeFirst();
  }

  /** Şüpheli oy işareti (E2). fraud_flags okur görünümünde yoktur; yalnızca ekleme yapılır. */
  async flagVote(voteId: string, workId: string, evidence: Record<string, number>) {
    await this.full
      .insertInto('fraud_flags')
      .values({
        subject_type: 'vote',
        subject_id: voteId,
        work_id: workId,
        signal: 'burst',
        evidence: JSON.stringify(evidence),
      })
      .execute();
  }

  /**
   * Hile nedeniyle süren yaptırım (D7): rozet ağırlığı sayılmaz. sanctions okur görünümündedir; yalnızca
   * hesabın kendi kaydına bakılır.
   */
  async fraudSanctioned(viewerId: string): Promise<boolean> {
    const now = new Date();
    const r = await this.db
      .selectFrom('sanctions')
      .select('id')
      .where('account_id', '=', viewerId)
      .where('lifted_at', 'is', null)
      .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
      .where((eb) => eb.or([eb('kind', '=', 'votes_invalidated'), eb('reason_code', '=', 'fraud')]))
      .limit(1)
      .executeTakeFirst();
    return !!r;
  }

  /** Görünen sezonun katılım kuralları (seasons.rules; eksik anahtar varsayılanla tamamlanır). */
  async rules(): Promise<EngagementRules> {
    return engagementRules((await this.season())?.rules);
  }

  /**
   * Hesap düzeyindeki bilgiler (yaş, durum, veli/öğretmen, hakemlik). accounts, guardian_links ve
   * staff_roles okur görünümünde yoktur; yalnızca bu yöntem, yetki kararı için okur.
   */
  async viewerFacts(viewerId: string, seasonId: string | null) {
    const [acc, guardian, teacher, judge, settings] = await Promise.all([
      this.full
        .selectFrom('accounts')
        .select(['status', 'birth_date'])
        .where('id', '=', viewerId)
        .executeTakeFirst(),
      this.full
        .selectFrom('guardian_links')
        .select('id')
        .where('guardian_account_id', '=', viewerId)
        .where('status', '=', 'approved')
        .limit(1)
        .executeTakeFirst(),
      this.full
        .selectFrom('institution_members')
        .select('account_id')
        .where('account_id', '=', viewerId)
        .where('member_role', '=', 'teacher')
        .where('approved_at', 'is not', null)
        .limit(1)
        .executeTakeFirst(),
      this.full
        .selectFrom('staff_roles')
        .select('id')
        .where('account_id', '=', viewerId)
        .where('role', '=', 'judge')
        .where('revoked_at', 'is', null)
        .where((eb) => eb.or([eb('valid_until', 'is', null), eb('valid_until', '>', new Date())]))
        .where((eb) =>
          seasonId
            ? eb.or([eb('season_id', 'is', null), eb('season_id', '=', seasonId)])
            : eb.val(true),
        )
        .limit(1)
        .executeTakeFirst(),
      this.full
        .selectFrom('notification_settings')
        .select('comments_allowed')
        .where('account_id', '=', viewerId)
        .executeTakeFirst(),
    ]);
    if (!acc) return null;
    return {
      suspended: acc.status === 'suspended',
      age: (await this.viewerAge(viewerId)) ?? 0,
      guardianOrTeacher: !!guardian || !!teacher,
      isJudge: !!judge,
      /** Veli yorum yazmayı kapatmadıysa (V-02). */
      commentsAllowed: settings?.comments_allowed ?? true,
    };
  }

  /** Ortak eserin (gönderilmiş, paylar kilitli) katkıcısı mı: kendi eserine oy ve yorum puanı veremez. */
  async isContributor(workId: string, accountId: string): Promise<boolean> {
    const r = await this.db
      .selectFrom('reader_work_contributors')
      .select('account_id')
      .where('work_id', '=', workId)
      .where('account_id', '=', accountId)
      .executeTakeFirst();
    return !!r;
  }

  /** Bölüm kimliğinden yayımlanmış bölümün özeti; yayımlanmamışsa 404 (okur görünümünden). */
  async partContext(partId: string) {
    const row = await this.db
      .selectFrom('reader_parts')
      .select([
        'part_id',
        'work_id',
        'part_no',
        'part_title',
        'work_title',
        'level_code',
        'section',
        'author_account_id',
        'is_noncompeting',
        'category_id',
        'season_id',
        'word_count',
        'pen_name',
      ])
      .where('part_id', '=', partId)
      .executeTakeFirst();
    if (!row) throw new NotFoundException();
    return nn(row);
  }

  /** Okurun görebileceği düzey kodları (yaşa ve misafirlik durumuna göre). */
  async allowedLevels(viewerId: string | null): Promise<string[]> {
    const [levels, age] = await Promise.all([
      this.db.selectFrom('levels').select(['code', 'reader_min_age']).execute(),
      this.viewerAge(viewerId),
    ]);
    return levels
      .filter((l) =>
        age === null ? l.code !== 'adult' : age >= 18 ? true : l.reader_min_age <= age,
      )
      .map((l) => l.code);
  }

  /** Köşe + düzey + bölüm üçlüsünün kategorisi ve başlık bilgileri. */
  async category(corner: Corner, level: LevelCode, section: string) {
    const genre = cornerGenre[corner];
    const season = await this.season();
    const [g, l] = await Promise.all([
      this.db.selectFrom('genres').select('name_i18n').where('code', '=', genre).executeTakeFirst(),
      this.db
        .selectFrom('levels')
        .select(['name_i18n', 'reader_min_age', 'reader_max_age'])
        .where('code', '=', level)
        .executeTakeFirst(),
    ]);
    if (!l) throw new NotFoundException();
    const row = season
      ? await this.db
          .selectFrom('categories')
          .select('id')
          .where('season_id', '=', season.id)
          .where('genre_code', '=', genre)
          .where('level_code', '=', level)
          .where('section', '=', section as 'authors')
          .where('language_code', '=', season.default_language)
          .where('is_open', '=', true)
          .executeTakeFirst()
      : undefined;
    return {
      season,
      categoryId: row?.id ?? null,
      info: {
        corner,
        genreName: i18n(g?.name_i18n),
        levelCode: level,
        levelName: i18n(l.name_i18n),
        readerMinAge: l.reader_min_age,
        readerMaxAge: l.reader_max_age,
        section: section as 'authors' | 'everyone' | 'little_pens',
        childLayout: isChildLevel(level),
        readTogether: level === 'primary',
      },
    };
  }
}
