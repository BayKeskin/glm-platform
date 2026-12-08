import { Injectable } from '@nestjs/common';
import type { StudioWorkStatus, WorkCalendar } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { addDays, dayIn, weekStart } from './rules';
import { cadenceOf, nextPart } from './studio.service';
import { WorksBase } from './works-base';

const REVIEW = ['submitted', 'screening', 'in_review', 'at_board', 'changes_requested', 'rejected'];
const MAX_DAYS = 200;

/** S-08: yazım dönemi takvimi, ara hakkı ve üç gün kuralı. */
@Injectable()
export class CalendarService {
  constructor(
    private readonly base: WorksBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async calendar(accountId: string, workId: string): Promise<WorkCalendar> {
    const w = await this.base.ownWork(accountId, workId);
    const tz = await this.base.timezone();
    const today = dayIn(tz, this.base.now());
    const season = await this.base.seasonOf(w.season_id);
    const parts = await this.db
      .selectFrom('work_parts')
      .select([
        'id',
        'work_id',
        'part_no',
        'title',
        'status',
        'first_submitted_at',
        'scheduled_for',
        'published_at',
        'is_final',
      ])
      .where('work_id', '=', workId)
      .orderBy('part_no')
      .execute();
    const excluded = await this.db
      .selectFrom('season_excluded_days')
      .select(['excluded_on', 'reason'])
      .where('season_id', '=', w.season_id ?? '00000000-0000-0000-0000-000000000000')
      .orderBy('excluded_on')
      .execute();
    const ex = excluded.map((e) => ({ date: dayIn('UTC', e.excluded_on), reason: e.reason }));
    const serialOpen = w.is_serial && ['draft', 'active'].includes(w.status);
    const cad = serialOpen ? await cadenceOf(this.base, w, parts, tz, season, today) : null;

    const startsOn = season?.season.writing_starts_at
      ? dayIn(tz, season.season.writing_starts_at)
      : null;
    const endsOn = season?.season.writing_ends_at ? dayIn(tz, season.season.writing_ends_at) : null;
    const byDay = new Map<string, { partNo: number; status: string }>();
    for (const p of parts) {
      const t = p.first_submitted_at ?? (p.status === 'scheduled' ? p.scheduled_for : null);
      if (t && !byDay.has(dayIn(tz, t)))
        byDay.set(dayIn(tz, t), { partNo: p.part_no, status: p.status });
    }
    const exSet = new Set(ex.map((e) => e.date));
    const firstDay = [...byDay.keys()].sort()[0] ?? null;
    const days: WorkCalendar['days'] = [];
    if (startsOn && endsOn)
      for (let d = startsOn, n = 0; d <= endsOn && n < MAX_DAYS; d = addDays(d, 1), n++) {
        const hit = byDay.get(d);
        const kind: WorkCalendar['days'][number]['kind'] = hit
          ? hit.status === 'published'
            ? 'published'
            : hit.status === 'scheduled'
              ? 'scheduled'
              : REVIEW.includes(hit.status)
                ? 'review'
                : 'published'
          : exSet.has(d)
            ? 'excluded'
            : d > today
              ? 'future'
              : !firstDay || d < firstDay
                ? 'before'
                : 'empty';
        days.push({
          date: d,
          kind,
          partNo: hit?.partNo ?? null,
          missed: cad?.missed.has(d) ?? false,
          today: d === today,
        });
      }

    const open = ['draft', 'active'].includes(w.status);
    const hasFinal = parts.some(
      (p) => p.is_final && !['draft', 'rejected', 'changes_requested'].includes(p.status),
    );
    return {
      workId,
      title: w.title,
      status: w.status as StudioWorkStatus,
      today,
      timezone: tz,
      season: season?.info ?? null,
      startsOn,
      endsOn,
      days,
      weekStart: weekStart(today),
      weekEnd: addDays(weekStart(today), 6),
      cadence: cad?.cadence ?? null,
      delistReason: w.listed ? null : cad?.cadence?.delisted ? 'three_day' : 'other',
      excluded: ex,
      scheduled: parts
        .filter((p) => p.status === 'scheduled' && p.scheduled_for)
        .map((p) => ({
          partNo: p.part_no,
          scheduledFor: new Date(p.scheduled_for as Date).toISOString(),
        })),
      nextPartNo: open && !hasFinal && (w.is_serial || parts.length === 0) ? nextPart(parts) : null,
    };
  }
}
