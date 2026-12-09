<?php

namespace App\Modules\Works;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/** S-08: yazım dönemi takvimi, ara hakkı ve üç gün kuralı (calendar.service.ts). */
class CalendarService
{
    private const REVIEW = ['submitted', 'screening', 'in_review', 'at_board', 'changes_requested', 'rejected'];

    private const MAX_DAYS = 200;

    public function __construct(private WorksBase $base) {}

    public function calendar(string $accountId, string $workId): array
    {
        $w = $this->base->ownWork($accountId, $workId);
        $tz = $this->base->timezone();
        $today = StudioRules::dayIn($tz, Clock::now());
        $season = $this->base->seasonOf($w->season_id);
        $parts = DB::table('work_parts')->where('work_id', $workId)->orderBy('part_no')
            ->get(['id', 'work_id', 'part_no', 'title', 'status', 'first_submitted_at', 'scheduled_for', 'published_at', 'is_final']);
        $ex = $w->season_id ? DB::table('season_excluded_days')->where('season_id', $w->season_id)->orderBy('excluded_on')
            ->get(['excluded_on', 'reason'])->map(fn ($e) => ['date' => substr((string) $e->excluded_on, 0, 10), 'reason' => $e->reason])->all() : [];
        $open = in_array($w->status, ['draft', 'active'], true);
        $cad = $w->is_serial && $open ? $this->base->cadenceOf($w, $parts, $tz, $season, $today) : null;

        $s = $season['season'] ?? null;
        $startsOn = $s?->writing_starts_at ? StudioRules::dayIn($tz, $s->writing_starts_at) : null;
        $endsOn = $s?->writing_ends_at ? StudioRules::dayIn($tz, $s->writing_ends_at) : null;
        $byDay = [];
        foreach ($parts as $p) {
            $t = $p->first_submitted_at ?? ($p->status === 'scheduled' ? $p->scheduled_for : null);
            if ($t && ! isset($byDay[$d = StudioRules::dayIn($tz, $t)])) {
                $byDay[$d] = ['partNo' => (int) $p->part_no, 'status' => $p->status];
            }
        }
        $exSet = array_flip(array_column($ex, 'date'));
        $keys = array_keys($byDay);
        sort($keys);
        $firstDay = $keys[0] ?? null;
        $days = [];
        if ($startsOn && $endsOn) {
            for ($d = $startsOn, $n = 0; $d <= $endsOn && $n < self::MAX_DAYS; $d = StudioRules::addDays($d, 1), $n++) {
                $hit = $byDay[$d] ?? null;
                $kind = $hit
                    ? ($hit['status'] === 'scheduled' ? 'scheduled' : (in_array($hit['status'], self::REVIEW, true) ? 'review' : 'published'))
                    : (isset($exSet[$d]) ? 'excluded' : ($d > $today ? 'future' : (! $firstDay || $d < $firstDay ? 'before' : 'empty')));
                $days[] = ['date' => $d, 'kind' => $kind, 'partNo' => $hit['partNo'] ?? null,
                    'missed' => isset($cad['missed'][$d]), 'today' => $d === $today];
            }
        }
        $hasFinal = $parts->contains(fn ($p) => $p->is_final && ! in_array($p->status, ['draft', 'rejected', 'changes_requested'], true));
        $ws = StudioRules::weekStart($today);

        return [
            'work' => $w,
            'workId' => $workId,
            'title' => $w->title,
            'status' => $w->status,
            'today' => $today,
            'timezone' => $tz,
            'season' => $season['info'] ?? null,
            'startsOn' => $startsOn,
            'endsOn' => $endsOn,
            'days' => $days,
            'weekStart' => $ws,
            'weekEnd' => StudioRules::addDays($ws, 6),
            'cadence' => $cad['cadence'] ?? null,
            'delistReason' => $w->listed ? null : (($cad['cadence']['delisted'] ?? false) ? 'three_day' : 'other'),
            'excluded' => $ex,
            'scheduled' => $parts->filter(fn ($p) => $p->status === 'scheduled' && $p->scheduled_for)
                ->map(fn ($p) => ['partNo' => (int) $p->part_no, 'scheduledFor' => Clock::parse($p->scheduled_for)])->values()->all(),
            'nextPartNo' => $open && ! $hasFinal && ($w->is_serial || $parts->isEmpty()) ? WorksBase::nextPart($parts) : null,
        ];
    }
}
