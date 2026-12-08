import { Injectable, NotFoundException } from '@nestjs/common';
import type { SeasonInfo, StudioPhase } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely, Selectable } from 'kysely';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { ageOn } from '../identity/identity.util';
import { addDays, dayIn, type StudioRules, studioRules } from './rules';

export type SeasonRow = Selectable<DB['seasons']>;
export type WorkRow = Selectable<DB['works']>;
export type PartRow = Selectable<DB['work_parts']>;

export type Author = {
  id: string;
  status: string;
  age: number;
  timezone: string;
  isNoncompeting: boolean;
  language: string;
};

export type SeasonCtx = {
  season: SeasonRow;
  rules: StudioRules;
  phase: StudioPhase;
  info: SeasonInfo;
};

const iso = (d: Date | null): string | null => (d ? new Date(d).toISOString() : null);

/** Stüdyo servislerinin ortak sorguları: hesap, sezon dönemi, eser sahipliği, yaptırım. */
@Injectable()
export class WorksBase {
  constructor(@InjectDb() readonly db: Kysely<DB>) {}

  private readonly started = Date.now();
  /** Stüdyonun saati. Geliştirmede DEV_NOW ile kaydırılır; sınamalar bunu değiştirir. */
  now: () => Date = () =>
    config.devNow === null ? new Date() : new Date(config.devNow + (Date.now() - this.started));

  async author(accountId: string): Promise<Author> {
    const a = await this.db
      .selectFrom('accounts')
      .select(['id', 'status', 'birth_date', 'timezone', 'is_noncompeting', 'ui_language'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    return {
      id: a.id,
      status: a.status,
      age: ageOn(new Date(a.birth_date)),
      timezone: a.timezone,
      isNoncompeting: a.is_noncompeting,
      language: a.ui_language,
    };
  }

  /** Programın saat dilimi: gün ve hafta sınırları bununla çizilir. */
  async timezone(): Promise<string> {
    const p = await this.db
      .selectFrom('programs')
      .select('timezone')
      .where('slug', '=', config.defaultProgram)
      .executeTakeFirst();
    return p?.timezone ?? 'Europe/Istanbul';
  }

  phaseOf(s: SeasonRow, now = this.now()): StudioPhase {
    const t = now.getTime();
    const at = (d: Date | null) => (d ? new Date(d).getTime() : null);
    const ws = at(s.writing_starts_at);
    const we = at(s.writing_ends_at);
    const ce = at(s.completion_ends_at) ?? we;
    if (s.status === 'draft' || s.status === 'announced') return 'not_open';
    if (s.status === 'writing' || s.status === 'completion') {
      if (ws !== null && t < ws) return 'not_open';
      if (we !== null && t <= we && s.status === 'writing') return 'writing';
      if (ce !== null && t <= ce) return 'completion';
      return we === null && ce === null && s.status === 'writing' ? 'writing' : 'closed';
    }
    return 'closed';
  }

  ctx(s: SeasonRow, now = this.now()): SeasonCtx {
    const phase = this.phaseOf(s, now);
    const end =
      phase === 'writing'
        ? s.writing_ends_at
        : phase === 'completion'
          ? (s.completion_ends_at ?? s.writing_ends_at)
          : null;
    const name = (s.name_i18n as Record<string, string>)[config.defaultLanguage] ?? '';
    return {
      season: s,
      rules: studioRules(s.rules),
      phase,
      info: {
        name,
        phase,
        opensAt: phase === 'not_open' ? iso(s.writing_starts_at) : null,
        writingEndsAt: iso(s.writing_ends_at),
        completionEndsAt: iso(s.completion_ends_at),
        daysLeft: end
          ? Math.max(0, Math.ceil((new Date(end).getTime() - now.getTime()) / 86_400_000))
          : null,
      },
    };
  }

  /** Programın bugün geçerli sezonu: hazırlıktaki hariç, arşivlenmemiş en yeni. */
  async currentSeason(): Promise<SeasonCtx | null> {
    const s = await this.db
      .selectFrom('seasons')
      .innerJoin('programs', 'programs.id', 'seasons.program_id')
      .selectAll('seasons')
      .where('programs.slug', '=', config.defaultProgram)
      .where('seasons.status', 'not in', ['draft', 'archived'])
      .orderBy('seasons.season_year', 'desc')
      .executeTakeFirst();
    return s ? this.ctx(s) : null;
  }

  async seasonOf(id: string | null): Promise<SeasonCtx | null> {
    if (!id) return null;
    const s = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('id', '=', id)
      .executeTakeFirst();
    return s ? this.ctx(s) : null;
  }

  /** Yazarın kendi eseri; başkasınınki ya da yoksa 404 (varlığı sızmaz). */
  async ownWork(accountId: string, workId: string): Promise<WorkRow> {
    const w = await this.db
      .selectFrom('works')
      .selectAll()
      .where('id', '=', workId)
      .where('author_account_id', '=', accountId)
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    return w;
  }

  /** Hesap askıda ya da yaptırım altındaysa gönderim kapalıdır. */
  async block(accountId: string, status: string): Promise<'suspended' | 'banned' | null> {
    if (status === 'suspended') return 'suspended';
    const now = this.now();
    const s = await this.db
      .selectFrom('sanctions')
      .select('kind')
      .where('account_id', '=', accountId)
      .where('kind', 'in', ['suspension', 'next_season_ban'])
      .where('lifted_at', 'is', null)
      .where('starts_at', '<=', now)
      .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
      .executeTakeFirst();
    if (!s) return null;
    return s.kind === 'suspension' ? 'suspended' : 'banned';
  }

  async excludedDays(seasonId: string | null): Promise<Set<string>> {
    if (!seasonId) return new Set();
    const r = await this.db
      .selectFrom('season_excluded_days')
      .select('excluded_on')
      .where('season_id', '=', seasonId)
      .execute();
    return new Set(r.map((x) => dayIn('UTC', x.excluded_on)));
  }

  /** Hesabın yetkisiyle yazılabilecek en yüksek düzey için okur yaşı. */
  static levelAllowed(age: number, readerMinAge: number): boolean {
    return readerMinAge <= age;
  }
}

export { addDays };
