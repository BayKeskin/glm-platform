<?php

namespace App\Modules\Ranking;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Works\StudioRules as R;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * K-08: günün listeleri, hile incelemesi (E2) ve düzeltilmiş liste (audit.service.ts). Listeye elle sıra ya da puan
 * girilmez: düzeltme yalnızca saklı girdilerle yeniden hesaplanıp gerekçeyle yayımlanır.
 */
class ListAuditService
{
    public function __construct(private readonly AdminBase $base, private readonly ListService $lists) {}

    private function officer(string $me): array
    {
        $r = $this->base->need($me, 'data_officer', 'coordinator', 'ustad');

        return ['role' => $r['role'], 'canEdit' => ($r['has'])('data_officer')];
    }

    private function writer(string $me): string
    {
        $o = $this->officer($me);
        if (! $o['canEdit']) {
            throw ApiError::make(403, 'forbidden', t('api.lists.officerOnly'));
        }

        return $o['role'];
    }

    private static function day(mixed $d): string
    {
        return substr((string) $d, 0, 10);
    }

    private static function num(mixed $v): ?float
    {
        return $v === null ? null : (float) $v;
    }

    public function page(string $me, ?string $date): array
    {
        $o = $this->officer($me);
        $season = $this->base->currentSeason();
        $today = R::dayIn('Europe/Istanbul', Clock::now());
        $empty = ['date' => $date ?? $today, 'run' => null, 'lists' => [], 'flags' => [], 'excludedDays' => [], 'formulaVersion' => null,
            'seasonId' => $season->id ?? null, 'canEdit' => $o['canEdit']];
        if (! $season) {
            return $empty;
        }
        $listDate = $date ?? (($d = DB::table('daily_lists as l')->join('categories as c', 'c.id', '=', 'l.category_id')
            ->where('c.season_id', $season->id)->max('l.list_date')) ? self::day($d) : $empty['date']);
        $statDate = R::addDays($listDate, -1);
        $rows = DB::table('daily_lists as l')->join('categories as c', 'c.id', '=', 'l.category_id')
            ->where('c.season_id', $season->id)->where('l.list_date', $listDate)
            ->orderBy('c.genre_code')->orderBy('c.level_code')->orderBy('l.kind')
            ->get(['l.id', 'l.category_id', 'l.kind', 'l.revision', 'l.correction_reason', 'l.published_at', 'c.genre_code', 'c.level_code']);
        $ids = $rows->pluck('id')->all();
        $entries = $ids ? DB::table('daily_list_entries as e')->join('works as w', 'w.id', '=', 'e.work_id')
            ->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->leftJoin('work_daily_scores as s', fn ($j) => $j->on('s.work_id', '=', 'e.work_id')->where('s.stat_date', '=', $statDate))
            ->whereIn('e.list_id', $ids)->orderBy('e.rank')
            ->get(['e.list_id', 'e.rank', 'e.work_id', 'e.score', 'w.title', 'p.pen_name', 's.read_score', 's.vote_score',
                's.continuation_score', 's.consistency_score', 's.inputs'])->groupBy('list_id') : collect();
        $recs = $ids ? DB::table('daily_list_recomputes')->whereIn('list_id', $ids)->whereNull('published_at')
            ->orderByDesc('created_at')->get() : collect();
        $recWorks = $recs->flatMap(fn ($r) => array_column(AdminBase::json($r->entries), 'workId'))->unique()->values()->all();
        $titles = $recWorks ? DB::table('works')->whereIn('id', $recWorks)->pluck('title', 'id') : collect();
        $lists = $rows->map(function ($l) use ($entries, $recs, $titles) {
            $rec = $recs->firstWhere('list_id', $l->id);

            return ['id' => $l->id, 'categoryId' => $l->category_id, 'genre' => $l->genre_code, 'level' => $l->level_code,
                'kind' => $l->kind, 'revision' => (int) $l->revision, 'correctionReason' => $l->correction_reason,
                'publishedAt' => Clock::parse($l->published_at),
                'entries' => ($entries[$l->id] ?? collect())->map(fn ($e) => ['rank' => (int) $e->rank, 'workId' => $e->work_id,
                    'title' => $e->title, 'penName' => $e->pen_name, 'score' => self::num($e->score), 'read' => self::num($e->read_score),
                    'vote' => self::num($e->vote_score), 'continuation' => self::num($e->continuation_score),
                    'consistency' => self::num($e->consistency_score), 'inputs' => AdminBase::json($e->inputs)])->values()->all(),
                'recompute' => $rec ? ['id' => $rec->id, 'differs' => (bool) $rec->differs,
                    'entries' => array_map(fn ($x) => ['rank' => $x['rank'], 'workId' => $x['workId'], 'title' => $titles[$x['workId']] ?? ''],
                        AdminBase::json($rec->entries))] : null];
        })->all();
        $flags = DB::table('fraud_flags as f')->leftJoin('works as w', 'w.id', '=', 'f.work_id')
            ->where(fn ($q) => $q->where('f.status', 'open')->orWhere('f.reviewed_at', '>', Clock::db(Clock::now()->modify('-14 days'))))
            ->orderBy('f.status')->orderByDesc('f.created_at')->limit(100)->get(['f.*', 'w.title as work_title'])
            ->map(fn ($x) => ['id' => $x->id, 'signal' => $x->signal, 'score' => self::num($x->score), 'workId' => $x->work_id,
                'workTitle' => $x->work_title, 'subjectType' => $x->subject_type, 'evidence' => AdminBase::json($x->evidence),
                'status' => $x->status, 'authorInvolved' => $x->author_involved === null ? null : (bool) $x->author_involved,
                'note' => $x->note, 'createdAt' => Clock::parse($x->created_at)])->all();
        $run = DB::table('list_runs')->where('season_id', $season->id)->where('stat_date', $statDate)->first(['status', 'attempts', 'error']);

        return [...$empty, 'date' => $listDate, 'statDate' => $statDate,
            'run' => $run ? ['status' => $run->status, 'attempts' => (int) $run->attempts, 'error' => $run->error] : null,
            'lists' => $lists, 'flags' => $flags,
            'excludedDays' => DB::table('season_excluded_days')->where('season_id', $season->id)->orderByDesc('excluded_on')->limit(30)
                ->get(['excluded_on', 'reason'])->map(fn ($e) => ['date' => self::day($e->excluded_on), 'reason' => $e->reason])->all(),
            'formulaVersion' => ($v = DB::table('ranking_formulas')->where('season_id', $season->id)->max('version')) ? (int) $v : null];
    }

    // ------------------------------------------------------------ hile işareti (E2)
    private function flag(string $id): object
    {
        return DB::table('fraud_flags')->where('id', AdminBase::uuid($id))->first() ?? throw ApiError::make(404, 'not_found', t('api.lists.flagNotFound'));
    }

    /** İşaretin oylarını geçersiz sayar: oy, hesabın oyları ya da eserin oyları. */
    private function invalidate(object $f): int
    {
        $col = ['vote' => 'id', 'account' => 'account_id', 'work' => 'work_id'][$f->subject_type] ?? null;

        return $col ? DB::table('votes')->where($col, $f->subject_id)->where('status', '!=', 'invalid')->update(['status' => 'invalid']) : 0;
    }

    private function openBoard(object $f, string $by): ?string
    {
        if (! $f->work_id) {
            return null;
        }
        $dup = DB::table('board_cases')->where('subject_type', 'work')->where('subject_id', $f->work_id)->where('status', 'open')
            ->where('reason', 'other')->value('id');
        if ($dup) {
            return $dup;
        }
        $id = Secrets::uuid();
        DB::table('board_cases')->insert(['id' => $id, 'subject_type' => 'work', 'subject_id' => $f->work_id, 'reason' => 'other',
            'opened_by' => $by, 'opened_at' => Clock::db()]);

        return $id;
    }

    public function result(string $me, string $flagId, array $b): void
    {
        $role = $this->writer($me);
        $result = Check::enum($b['result'] ?? null, 'result', ['cleared', 'confirmed']);
        $involved = Check::bool($b['authorInvolved'] ?? false);
        $note = Check::text($b['note'] ?? null, 'note', 5, 1000);
        $f = $this->flag($flagId);
        if ($f->status !== 'open') {
            throw ApiError::make(409, 'wrong_state', t('api.lists.flagDecided'));
        }
        DB::transaction(function () use ($me, $role, $f, $result, $involved, $note) {
            // Eşzamanlı ikinci karar ilkini ezmez.
            $done = DB::table('fraud_flags')->where('id', $f->id)->where('status', 'open')->update(['status' => $result,
                'author_involved' => $result === 'confirmed' ? $involved : null, 'reviewed_by' => $me, 'reviewed_at' => Clock::db(), 'note' => $note]);
            if (! $done) {
                throw ApiError::make(409, 'wrong_state', t('api.lists.flagDecided'));
            }
            $invalidated = $result === 'confirmed' && ! $involved ? $this->invalidate($f) : 0;
            $board = $result === 'confirmed' && $involved ? $this->openBoard($f, $me) : null;
            AdminBase::audit($me, $role, 'fraud.result', 'fraud_flag', $f->id,
                ['new' => ['result' => $result, 'authorInvolved' => $involved, 'invalidated' => $invalidated, 'board' => $board], 'reason' => $note]);
        });
    }

    public function invalidateVotes(string $me, string $flagId): void
    {
        $role = $this->writer($me);
        $f = $this->flag($flagId);
        if ($f->subject_type === 'reading') {
            throw ApiError::make(409, 'wrong_state', t('api.lists.readingFlag'));
        }
        // E2: temiz çıkan işaretin oyları geçerlidir; geçersiz sayılamaz.
        if (! in_array($f->status, ['open', 'confirmed'], true)) {
            throw ApiError::make(409, 'wrong_state', t('api.lists.flagCleared'));
        }
        DB::transaction(fn () => AdminBase::audit($me, $role, 'vote.invalidate', 'fraud_flag', $f->id, ['new' => ['invalidated' => $this->invalidate($f)]]));
    }

    public function toBoard(string $me, string $flagId): void
    {
        $role = $this->writer($me);
        $f = $this->flag($flagId);
        if (! $f->work_id) {
            throw ApiError::make(409, 'wrong_state', t('api.lists.flagNoWork'));
        }
        DB::transaction(fn () => AdminBase::audit($me, $role, 'fraud.to_board', 'fraud_flag', $f->id, ['new' => ['board' => $this->openBoard($f, $me)]]));
    }

    // ------------------------------------------------------------ düzeltilmiş liste (E1)
    /** Aynı girdilerle yeniden hesaplar; yayımlanmış listeye dokunmaz, fark varsa öneri olarak saklar. */
    public function recompute(string $me, string $listId): array
    {
        $role = $this->writer($me);
        $l = DB::table('daily_lists as l')->join('categories as c', 'c.id', '=', 'l.category_id')->where('l.id', AdminBase::uuid($listId))
            ->first(['l.id', 'l.kind', 'l.list_date', 'l.category_id', 'c.season_id', 'c.min_votes'])
            ?? throw ApiError::make(404, 'not_found', t('api.lists.listNotFound'));
        $ctx = $this->lists->context($l->season_id) ?? throw ApiError::make(409, 'no_formula', t('api.lists.noFormula'));
        $listDate = self::day($l->list_date);
        $rows = DB::table('work_daily_scores as s')->join('works as w', 'w.id', '=', 's.work_id')->where('w.category_id', $l->category_id)
            ->where('s.stat_date', R::addDays($listDate, -1))->pluck('s.inputs')->map(fn ($i) => AdminBase::json($i))->all();
        $scored = Ranking::scoreCategory($rows, [...$ctx['params'], 'minVotes' => (int) $l->min_votes]);
        $built = Ranking::buildLists($scored, (int) R::dayStart($listDate, $ctx['tz'])->format('Uv'))[$l->kind];
        $cur = DB::table('daily_list_entries')->where('list_id', $l->id)->orderBy('rank')->get(['rank', 'work_id', 'score'])->values();
        $next = array_map(fn ($s, $i) => ['rank' => $i + 1, 'workId' => $s['workId'], 'score' => $s['total']], $built, array_keys($built));
        $differs = count($cur) !== count($next) || $cur->contains(fn ($c, $i) => $c->work_id !== ($next[$i]['workId'] ?? null)
            || abs((float) ($c->score ?? 0) - ($next[$i]['score'] ?? 0)) > 1e-5);
        $id = Secrets::uuid();
        DB::transaction(function () use ($id, $l, $next, $differs, $me, $role) {
            DB::table('daily_list_recomputes')->insert(['id' => $id, 'list_id' => $l->id, 'entries' => json_encode($next), 'differs' => $differs,
                'created_by' => $me, 'created_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'list.recompute', 'daily_list', $l->id, ['new' => ['differs' => $differs]]);
        });

        return ['recomputeId' => $id, 'differs' => $differs];
    }

    public function publishRecompute(string $me, string $recomputeId, mixed $reason): void
    {
        $role = $this->writer($me);
        $reason = Check::reason($reason);
        $r = DB::table('daily_list_recomputes')->where('id', AdminBase::uuid($recomputeId))->first();
        if (! $r || $r->published_at) {
            throw ApiError::make(404, 'not_found', t('api.lists.recomputeNotFound'));
        }
        if (! $r->differs) {
            throw ApiError::make(409, 'no_difference', t('api.lists.noDifference'));
        }
        $entries = AdminBase::json($r->entries);
        DB::transaction(function () use ($r, $entries, $reason, $me, $role) {
            // Liste kilitlenir. Bu hesaptan sonra liste yeniden yayımlandıysa eski öneri yeni düzeltmeyi geri almaz.
            $list = DB::table('daily_lists')->where('id', $r->list_id)->lockForUpdate()->first(['published_at', 'revision']);
            if (! DB::table('daily_list_recomputes')->where('id', $r->id)->whereNull('published_at')->update(['published_at' => Clock::db()])) {
                throw ApiError::make(404, 'not_found', t('api.lists.recomputeNotFound'));
            }
            if ($list->revision > 1 && $list->published_at && Clock::parse($list->published_at) > Clock::parse($r->created_at)) {
                throw ApiError::make(409, 'stale_recompute', t('api.lists.staleRecompute'));
            }
            $old = DB::table('daily_list_entries')->where('list_id', $r->list_id)->orderBy('rank')->get(['rank', 'work_id'])
                ->map(fn ($o) => ['rank' => (int) $o->rank, 'workId' => $o->work_id])->all();
            DB::table('daily_list_entries')->where('list_id', $r->list_id)->delete();
            if ($entries) {
                DB::table('daily_list_entries')->insert(array_map(fn ($e) => ['list_id' => $r->list_id, 'rank' => $e['rank'],
                    'work_id' => $e['workId'], 'score' => $e['score']], $entries));
            }
            DB::table('daily_lists')->where('id', $r->list_id)->update(['revision' => DB::raw('revision + 1'), 'correction_reason' => $reason,
                'published_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'list.correct', 'daily_list', $r->list_id, ['old' => $old,
                'new' => array_map(fn ($e) => ['rank' => $e['rank'], 'workId' => $e['workId']], $entries), 'reason' => $reason]);
        });
    }

    public function excludeDay(string $me, array $b): void
    {
        $role = $this->writer($me);
        $date = Check::date($b['date'] ?? null);
        $reason = Check::reason($b['reason'] ?? null);
        $s = $this->base->currentSeason() ?? throw ApiError::make(409, 'no_season', t('api.admin.noSeason'))->withGap('no_season');
        DB::transaction(function () use ($s, $date, $reason, $me, $role) {
            DB::table('season_excluded_days')->insertOrIgnore(['season_id' => $s->id, 'excluded_on' => $date, 'reason' => $reason,
                'marked_by' => $me, 'marked_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'season.excluded_day', 'season', $s->id, ['new' => ['date' => $date], 'reason' => $reason]);
        });
    }

    /** Başarısız toplu işi yeniden çalıştırır (yeniden deneme sayacı sıfırlanır). */
    public function rerun(string $me, mixed $date): void
    {
        $role = $this->writer($me);
        $date = Check::date($date);
        $s = $this->base->currentSeason() ?? throw ApiError::make(409, 'no_season', t('api.admin.noSeason'))->withGap('no_season');
        DB::table('list_runs')->where('season_id', $s->id)->where('stat_date', $date)->where('status', 'failed')->update(['attempts' => 0]);
        $res = $this->lists->runLogged($s->id, $date);
        AdminBase::audit($me, $role, 'list.rerun', 'season', $s->id, ['new' => ['date' => $date, 'result' => $res]]);
        if ($res === 'failed') {
            throw ApiError::make(500, 'run_failed', t('api.lists.runFailed'));
        }
    }
}
