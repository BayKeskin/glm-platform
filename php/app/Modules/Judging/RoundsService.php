<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * K-09 hakem turu yönetimi (E3, E4; rounds.service.ts). Turlar kategori ve aşama başınadır. Kod-eser eşleşmesi yalnızca
 * koordinatöre gösterilir; Üstad turu izler. Her yazma işlemi denetim kaydına düşer.
 */
class RoundsService
{
    private const GENRE_LETTER = ['story' => 'T', 'essay' => 'D', 'poem' => 'S', 'letter' => 'M', 'question' => 'Q', 'script' => 'N'];

    private const LEVEL_LETTER = ['primary' => 'I', 'middle' => 'O', 'high' => 'L', 'university' => 'U', 'adult' => 'Y'];

    public const BLOCKERS = ['no_codes', 'not_distributed', 'no_pedagogue', 'panel_size', 'not_enough_judges', 'prelim_not_locked',
        'no_shortlist', 'unsigned_judges'];

    public function __construct(private readonly JudgingBase $base) {}

    /** @return array{role:string, coordinator:bool, broad:bool, theology:bool} */
    private function access(string $me, bool $write = true): array
    {
        $r = $this->base->admin->need($me, 'coordinator', 'ustad', 'board_member');
        $broad = $r['has']('coordinator') || $r['has']('ustad');
        if (! $broad && ! ($r['theology'] && ! $write)) {
            throw ApiError::forbidden();
        }
        if ($write && ! $r['has']('coordinator')) {
            throw ApiError::make(403, 'forbidden', t('api.judging.coordinatorOnly'));
        }

        return ['role' => $r['role'], 'coordinator' => $r['has']('coordinator'), 'broad' => $broad, 'theology' => $r['theology']];
    }

    private function category(mixed $id): object
    {
        return DB::table('categories as c')->join('seasons as s', 's.id', '=', 'c.season_id')
            ->where('c.id', Check::uuid($id, 'categoryId'))
            ->first(['c.id', 'c.season_id', 'c.genre_code', 'c.level_code', 'c.section', 'c.language_code', 's.status as season_status'])
            ?? throw ApiError::notFound();
    }

    private function round(string $id): object
    {
        return DB::table('judging_rounds as r')->join('categories as c', 'c.id', '=', 'r.category_id')->where('r.id', AdminBase::uuid($id))
            ->first(['r.*', 'c.genre_code', 'c.level_code', 'c.language_code']) ?? throw ApiError::notFound();
    }

    /** Uygun eser: kategoride, tamamlanmış, yarışmada (tamamlanmamış, yarışma dışı, çıkarılmış eser kod almaz). */
    private function eligibleWorks(string $categoryId)
    {
        return DB::table('works')->where('category_id', $categoryId)->where('status', 'completed')->where('is_noncompeting', false)
            ->get(['id', 'author_account_id', 'title']);
    }

    // ---------------------------------------------------------------- sayfa
    public function page(string $me, string $seasonId): array
    {
        $a = $this->access($me, false);
        $s = $this->base->admin->season($seasonId);
        $cats = DB::table('categories')->where('season_id', $s->id)->where('is_open', true)->orderBy('genre_code')->orderBy('level_code')
            ->get(['id', 'genre_code', 'level_code', 'section', 'language_code']);
        $signed = $this->base->signedSet($s->id);
        $loads = $this->base->loads($s->id);
        $out = [];
        foreach ($a['broad'] ? $cats : [] as $c) {
            $works = $this->eligibleWorks($c->id);
            $codes = DB::table('blind_codes as b')->join('works as w', 'w.id', '=', 'b.work_id')->where('w.category_id', $c->id)
                ->orderBy('b.blind_code')->get(['b.blind_code', 'w.title', 'b.identity_hits']);
            $panel = DB::table('final_panel_members as f')->join('profiles as p', 'p.account_id', '=', 'f.account_id')
                ->where('f.category_id', $c->id)->orderBy('p.pen_name')->get(['f.account_id', 'p.pen_name']);
            $rounds = DB::table('judging_rounds')->where('category_id', $c->id)->orderByDesc('stage')->get();
            $peds = $this->base->pedagogues($panel->pluck('account_id')->all());
            $child = Results::isChild($c->level_code);
            $ctx = ['child' => $child, 'panel' => $panel->pluck('account_id')->all(), 'peds' => $peds, 'signed' => $signed, 'codes' => $codes->count()];
            $out[] = ['categoryId' => $c->id, 'genre' => $c->genre_code, 'level' => $c->level_code, 'section' => $c->section,
                'childLevel' => $child, 'eligibleWorks' => $works->count(), 'codes' => $codes->count(),
                'panel' => $panel->map(fn ($p) => ['penName' => $p->pen_name, 'pedagogue' => isset($peds[$p->account_id])])->all(),
                'rounds' => $rounds->map(fn ($r) => $this->roundView($r, $ctx))->all(),
                'codeMap' => $a['coordinator'] ? $codes->map(fn ($x) => ['blindCode' => $x->blind_code, 'title' => $x->title,
                    'identityHits' => (int) $x->identity_hits])->all() : null];
        }
        $flags = DB::table('judge_scores as s')->join('judge_assignments as a', 'a.id', '=', 's.assignment_id')
            ->join('judging_rounds as r', 'r.id', '=', 'a.round_id')->where('r.season_id', $s->id)->where('s.serious_accuracy_error', true)
            ->where('a.status', 'submitted')->orderBy('a.blind_code')->get(['a.id', 'a.blind_code', 's.accuracy_error_note', 's.accuracy_verdict']);

        return ['seasonId' => $s->id, 'seasonYear' => (int) $s->season_year, 'isCoordinator' => $a['coordinator'], 'isTheology' => $a['theology'],
            'categories' => $out,
            'judges' => $a['broad'] ? array_map(fn ($j) => ['penName' => $j->pen_name, 'signed' => isset($signed[$j->account_id]),
                'load' => $loads[$j->account_id] ?? 0], $this->base->judgesOf($s->id)) : [],
            'accuracyFlags' => $flags->map(fn ($f) => ['assignmentId' => $f->id, 'blindCode' => $f->blind_code,
                'note' => (string) $f->accuracy_error_note, 'verdict' => $f->accuracy_verdict])->all()];
    }

    public static function state(object $x): string
    {
        return match (true) {
            (bool) $x->recusal_requested_at => 'recusal_pending',
            $x->status === 'submitted' && $x->locked_at => 'submitted',
            $x->status === 'assigned' => 'not_started',
            default => 'in_progress',
        };
    }

    private function roundView(object $r, array $ctx): array
    {
        $rows = DB::table('judge_assignments as a')->join('profiles as p', 'p.account_id', '=', 'a.judge_account_id')
            ->leftJoin('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('a.round_id', $r->id)->orderBy('a.blind_code')
            ->get(['a.id', 'a.blind_code', 'a.status', 'a.is_tiebreak', 'a.judge_account_id', 'a.recusal_reason', 'a.recusal_note',
                'a.recusal_requested_at', 'p.pen_name', 's.locked_at']);
        $active = $rows->filter(fn ($x) => in_array($x->status, JudgingBase::ACTIVE, true))->values();
        $judges = $active->pluck('judge_account_id')->unique();
        $submitted = $active->filter(fn ($x) => $x->status === 'submitted' && $x->locked_at)->count();

        return ['roundId' => $r->id, 'stage' => $r->stage, 'status' => $r->status, 'judgesPerWork' => (int) $r->judges_per_work,
            'threshold' => (float) $r->divergence_threshold, 'shortlistSize' => $r->shortlist_size === null ? null : (int) $r->shortlist_size,
            'opensAt' => Clock::parse($r->opens_at), 'closesAt' => Clock::parse($r->closes_at),
            'works' => $active->pluck('blind_code')->unique()->count(), 'judges' => $judges->count(),
            'signed' => $judges->filter(fn ($j) => isset($ctx['signed'][$j]))->count(), 'assignments' => $active->count(),
            'submitted' => $submitted, 'completionPct' => $active->count() ? (int) round($submitted * 100 / $active->count()) : 0,
            'tiebreaks' => $active->filter(fn ($x) => $x->is_tiebreak)->count(),
            'recusals' => $rows->filter(fn ($x) => $x->status === 'recused' || $x->recusal_requested_at)->count(),
            'blockers' => $this->blockers($r, $ctx, $active->count()),
            'assignmentList' => $active->map(fn ($x) => ['assignmentId' => $x->id, 'blindCode' => $x->blind_code, 'judge' => $x->pen_name,
                'state' => self::state($x), 'tiebreak' => (bool) $x->is_tiebreak, 'locked' => (bool) $x->locked_at,
                'recusalReason' => $x->recusal_requested_at ? $x->recusal_reason : null,
                'recusalNote' => $x->recusal_requested_at ? $x->recusal_note : null])->all()];
    }

    private function blockers(object $r, array $ctx, int $assignments): array
    {
        $out = [];
        if ($ctx['child'] && ! $ctx['peds']) {
            $out[] = 'no_pedagogue';
        }
        if ($r->stage === 'preliminary') {
            if ($ctx['codes'] === 0) {
                $out[] = 'no_codes';
            }
            if ($assignments === 0) {
                $out[] = 'not_distributed';
            }
        } else {
            if (count($ctx['panel']) < 3 || count($ctx['panel']) > 5) {
                $out[] = 'panel_size';
            }
            $pre = DB::table('judging_rounds')->where('category_id', $r->category_id)->where('stage', 'preliminary')->value('status');
            if ($pre !== 'locked') {
                $out[] = 'prelim_not_locked';
            } elseif ($assignments === 0) {
                $out[] = 'not_distributed';
            }
            foreach ($ctx['panel'] as $m) {
                if (! isset($ctx['signed'][$m])) {
                    $out[] = 'unsigned_judges';
                    break;
                }
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- ayarlar
    /** Gövde: categoryId, stage, judgesPerWork, threshold, shortlistSize, opensAt, closesAt (DateTimeImmutable). */
    public function save(string $me, array $b): void
    {
        $a = $this->access($me);
        $c = $this->category($b['categoryId'] ?? null);
        $stage = Check::enum($b['stage'] ?? null, 'stage', ['preliminary', 'final']);
        $opens = $b['opensAt'] ?? null;
        $closes = $b['closesAt'] ?? null;
        if (! $opens instanceof \DateTimeImmutable || ! $closes instanceof \DateTimeImmutable) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), [$opens ? 'closesAt' : 'opensAt' => t('api.admin.dateField')]);
        }
        if ($closes <= $opens) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['closesAt' => t('api.judging.closesBeforeOpens')]);
        }
        $vals = ['judges_per_work' => Check::int($b['judgesPerWork'] ?? null, 'judgesPerWork', 1, 5),
            'divergence_threshold' => Check::num($b['threshold'] ?? null, 'threshold', 1, 100),
            'shortlist_size' => Check::int($b['shortlistSize'] ?? null, 'shortlistSize', 1, 50),
            'opens_at' => Clock::db($opens), 'closes_at' => Clock::db($closes)];
        DB::transaction(function () use ($a, $me, $c, $stage, $vals) {
            $existing = DB::table('judging_rounds')->where('category_id', $c->id)->where('stage', $stage)->lockForUpdate()->first(['id', 'status']);
            if ($existing && ! in_array($existing->status, ['planned', 'open'], true)) {
                throw ApiError::make(409, 'round_locked', t('api.judging.roundLockedSettings'));
            }
            if ($existing?->status === 'open') {
                // Açık turda yalnızca kapanış uzatılabilir
                DB::table('judging_rounds')->where('id', $existing->id)->update(['closes_at' => $vals['closes_at']]);
            } elseif ($existing) {
                DB::table('judging_rounds')->where('id', $existing->id)->update($vals);
            } else {
                DB::table('judging_rounds')->insert([...$vals, 'id' => Secrets::uuid(), 'season_id' => $c->season_id, 'category_id' => $c->id, 'stage' => $stage]);
            }
            AdminBase::audit($me, $a['role'], 'judging.round_save', 'category', $c->id, ['new' => [...$vals, 'stage' => $stage]]);
        });
    }

    /** Final kurulu: 3-5 hakem rumuzu. */
    public function panel(string $me, string $categoryId, array $members): void
    {
        $a = $this->access($me);
        $c = $this->category($categoryId);
        $pens = array_values(array_unique(array_filter(array_map(fn ($m) => trim((string) $m), $members), fn ($m) => $m !== '')));
        if (count($pens) < 3 || count($pens) > 5) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['members' => t('api.judging.panelSize')]);
        }
        $rows = DB::table('profiles')->whereIn('pen_name', $pens)->pluck('account_id', 'pen_name')->all();
        $judges = array_flip(array_map(fn ($j) => $j->account_id, $this->base->judgesOf($c->season_id)));
        $bad = array_values(array_filter($pens, fn ($p) => ! isset($rows[$p]) || ! isset($judges[$rows[$p]])));
        if ($bad) {
            throw ApiError::make(422, 'not_judge', t('api.judging.notJudge', ['names' => implode(', ', $bad)]), ['members' => t('api.judging.notJudgeField')])->withGap('judge_role');
        }
        DB::transaction(function () use ($a, $me, $c, $rows, $pens) {
            $fin = DB::table('judging_rounds')->where('category_id', $c->id)->where('stage', 'final')->lockForUpdate()->first(['id', 'status']);
            if ($fin && $fin->status !== 'planned') {
                throw ApiError::make(409, 'final_started', t('api.judging.finalStarted'));
            }
            // Planlı finalde kuruldan çıkan üyenin önceki dağıtımdan kalan ataması da düşer
            if ($fin) {
                DB::table('judge_assignments')->where('round_id', $fin->id)->whereNotIn('judge_account_id', array_values($rows))->delete();
            }
            DB::table('final_panel_members')->where('category_id', $c->id)->delete();
            DB::table('final_panel_members')->insert(array_map(fn ($id) => ['category_id' => $c->id, 'account_id' => $id, 'added_by' => $me,
                'added_at' => Clock::db()], array_values($rows)));
            AdminBase::audit($me, $a['role'], 'judging.panel', 'category', $c->id, ['new' => $pens]);
        });
    }

    // ---------------------------------------------------------------- kodlar
    /** Uygun eserlere kör kod üretir; metinde rumuz ya da ad geçen yerleri sayar. Yeniden çağrı yalnızca eksiği tamamlar. */
    public function codes(string $me, string $categoryId): void
    {
        $a = $this->access($me);
        $c = $this->category($categoryId);
        $prefix = (self::GENRE_LETTER[$c->genre_code] ?? 'X').(self::LEVEL_LETTER[$c->level_code] ?? 'X');
        DB::transaction(function () use ($a, $me, $c, $prefix) {
            JudgingBase::lockCategory($c->id);
            $works = $this->eligibleWorks($c->id);
            $have = array_flip(DB::table('blind_codes')->whereIn('work_id', $works->pluck('id')->all() ?: [''])->pluck('work_id')->all());
            foreach ($works as $w) {
                if (isset($have[$w->id])) {
                    continue;
                }
                $p = DB::table('profiles')->where('account_id', $w->author_account_id)->first(['pen_name', 'real_name']);
                $names = array_values(array_filter([$p?->pen_name, self::safeName($p?->real_name, $w->author_account_id)],
                    fn ($x) => is_string($x) && mb_strlen($x) >= 3));
                $texts = DB::table('work_parts as wp')->join('part_revisions as r', 'r.id', '=', 'wp.published_revision_id')
                    ->where('wp.work_id', $w->id)->where('wp.status', 'published')->pluck('r.body_text');
                $hits = 0;
                foreach ($texts as $t) {
                    foreach ($names as $n) {
                        $hits += mb_substr_count(mb_strtolower((string) $t), mb_strtolower($n));
                    }
                }
                for ($i = 0; $i < 20; $i++) {
                    $code = $prefix.'-'.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                    if (DB::table('blind_codes')->insertOrIgnore(['work_id' => $w->id, 'blind_code' => $code, 'identity_hits' => $hits,
                        'created_at' => Clock::db()])) {
                        break;
                    }
                }
            }
            AdminBase::audit($me, $a['role'], 'judging.codes', 'category', $c->id, ['new' => ['works' => $works->count()]]);
        });
    }

    private static function safeName(?string $stored, string $accountId): ?string
    {
        try {
            return FieldCrypto::decryptNullable($stored, $accountId);
        } catch (\Throwable) {
            return null;
        }
    }

    // ---------------------------------------------------------------- dağıtım
    /** Ön elemede her kod en az N hakeme; finalde kısa listedeki her kod bütün kurul üyelerine. */
    public function distribute(string $me, string $roundId): array
    {
        $a = $this->access($me);
        $r = $this->round($roundId);
        [$assigned, $short] = DB::transaction(function () use ($a, $me, $r) {
            $status = DB::table('judging_rounds')->where('id', $r->id)->lockForUpdate()->value('status');
            if ($status === 'locked') {
                throw ApiError::make(409, 'round_locked', t('api.judging.lockedNoDistribute'));
            }
            $assigned = 0;
            $short = 0;
            if ($r->stage === 'preliminary') {
                $codes = DB::table('blind_codes as b')->join('works as w', 'w.id', '=', 'b.work_id')->where('w.category_id', $r->category_id)
                    ->where('w.status', 'completed')->where('w.is_noncompeting', false)->pluck('b.blind_code');
                if ($codes->isEmpty()) {
                    throw ApiError::make(409, 'no_codes', t('api.judging.blocker_no_codes'));
                }
                foreach ($codes as $code) {
                    $have = DB::table('judge_assignments')->where('round_id', $r->id)->where('blind_code', $code)->where('is_tiebreak', false)
                        ->whereIn('status', JudgingBase::ACTIVE)->count();
                    $need = (int) $r->judges_per_work - $have;
                    if ($need <= 0) {
                        continue;
                    }
                    foreach ($this->base->candidates($r->id, $r->season_id, $code, $r->language_code, $r->genre_code) as $j) {
                        if ($need <= 0) {
                            break;
                        }
                        DB::table('judge_assignments')->insert(['id' => Secrets::uuid(), 'round_id' => $r->id, 'judge_account_id' => $j->account_id,
                            'blind_code' => $code, 'assigned_at' => Clock::db()]);
                        $need--;
                        $assigned++;
                    }
                    $short += $need;
                }
            } else {
                $pre = DB::table('judging_rounds')->where('category_id', $r->category_id)->where('stage', 'preliminary')->first(['id', 'status']);
                if ($pre?->status !== 'locked') {
                    throw ApiError::make(409, 'prelim_not_locked', t('api.judging.prelimNotLockedDistribute'));
                }
                $list = $this->shortlist($pre->id, (int) ($r->shortlist_size ?? 10));
                if (! $list) {
                    throw ApiError::make(409, 'no_shortlist', t('api.judging.blocker_no_shortlist'));
                }
                $panel = DB::table('final_panel_members')->where('category_id', $r->category_id)->pluck('account_id')->all();
                if (count($panel) < 3 || count($panel) > 5) {
                    throw ApiError::make(409, 'panel_size', t('api.judging.blocker_panel_size'));
                }
                // Kurul üyesi kısa listedeki bir eserin yazarıysa ya da yazarla çatışma beyan ettiyse final dağıtılmaz
                $clash = $this->panelConflicts($r->season_id, $list, $panel);
                if ($clash) {
                    throw ApiError::make(409, 'panel_conflict', t('api.judging.panelConflict', ['count' => count($clash)]));
                }
                foreach ($list as $code) {
                    foreach ($panel as $m) {
                        $assigned += DB::table('judge_assignments')->insertOrIgnore(['id' => Secrets::uuid(), 'round_id' => $r->id,
                            'judge_account_id' => $m, 'blind_code' => $code, 'assigned_at' => Clock::db()]);
                    }
                }
            }
            AdminBase::audit($me, $a['role'], 'judging.distribute', 'judging_round', $r->id, ['new' => ['assigned' => $assigned, 'short' => $short]]);

            return [$assigned, $short];
        });
        if ($short > 0) {
            $this->base->tellCoordinators(['event' => 'short', 'count' => (string) $short], "short:{$r->id}:".Clock::now()->format('U.u'));
        }

        return ['assigned' => $assigned, 'short' => $short];
    }

    /** Kısa listedeki eserlerin yazarı (ortak yazarlar dahil) olan ya da yazarla çatışma beyan etmiş kurul üyeleri. */
    private function panelConflicts(string $seasonId, array $codes, array $members): array
    {
        if (! $codes || ! $members) {
            return [];
        }
        $authors = [];
        foreach (DB::table('blind_codes')->whereIn('blind_code', $codes)->pluck('work_id') as $w) {
            array_push($authors, ...$this->base->authorsOf($w));
        }
        $bad = array_flip(DB::table('conflict_declarations')->whereIn('declarer_account_id', $members)->whereIn('subject_account_id', $authors)
            ->where(fn ($q) => $q->whereNull('season_id')->orWhere('season_id', $seasonId))->pluck('declarer_account_id')->all());
        foreach ($members as $m) {
            if (in_array($m, $authors, true)) {
                $bad[$m] = true;
            }
        }

        return array_keys($bad);
    }

    /**
     * Kısa liste: kilitli ön eleme puanı en yüksek N kod (birleşik hakem puanı; doğrulanmış doğruluk hatası olan eser
     * dışarıda). Eşitlikte içerik doğruluğu ortalaması, sonra kod.
     */
    public function shortlist(string $prelimId, int $size): array
    {
        $by = [];
        foreach (DB::table('judge_assignments as a')->join('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('a.round_id', $prelimId)
            ->where('a.status', 'submitted')->whereNotNull('s.locked_at')
            ->get(['a.blind_code', 's.weighted_total', 's.accuracy', 's.serious_accuracy_error', 's.accuracy_verdict']) as $x) {
            $e = $by[$x->blind_code] ?? ['t' => [], 'acc' => [], 'bad' => false];
            $e['t'][] = (float) $x->weighted_total;
            $e['acc'][] = (float) $x->accuracy;
            if ($x->serious_accuracy_error && $x->accuracy_verdict === 'confirmed') {
                $e['bad'] = true;
            }
            $by[$x->blind_code] = $e;
        }
        $list = [];
        foreach ($by as $code => $e) {
            if (! $e['bad']) {
                $list[] = ['code' => (string) $code, 'score' => Results::combineJudges($e['t']) ?? 0, 'acc' => Results::combineJudges($e['acc']) ?? 0];
            }
        }
        usort($list, fn ($x, $y) => ($y['score'] <=> $x['score']) ?: (($y['acc'] <=> $x['acc']) ?: strcmp($x['code'], $y['code'])));

        return array_column(array_slice($list, 0, $size), 'code');
    }

    public function open(string $me, string $roundId): void
    {
        $a = $this->access($me);
        $r = $this->round($roundId);
        if ($r->status !== 'planned') {
            throw ApiError::make(409, 'not_planned', t('api.judging.notPlanned'));
        }
        if ($this->base->admin->season($r->season_id)->status !== 'judging') {
            throw ApiError::make(409, 'not_judging', t('api.judging.notJudging'))->withGap('season_advance');
        }
        $page = $this->page($me, $r->season_id);
        $cat = collect($page['categories'])->firstWhere('categoryId', $r->category_id);
        $view = $cat ? collect($cat['rounds'])->firstWhere('roundId', $r->id) : null;
        if ($b = ($view['blockers'] ?? [])[0] ?? null) {
            throw ApiError::make(409, $b, t('api.judging.blocker_'.$b))->withGap($b);
        }
        // Yeterli hakem: her kod istenen sayıda hakeme atanmış olmalı
        if ($r->stage === 'preliminary' && $view) {
            $under = DB::table('judge_assignments')->where('round_id', $r->id)->whereIn('status', JudgingBase::ACTIVE)->groupBy('blind_code')
                ->selectRaw('blind_code, COUNT(*) AS n')->pluck('n', 'blind_code');
            if ($under->count() < ($cat['codes'] ?? 0) || $under->contains(fn ($n) => (int) $n < (int) $r->judges_per_work)) {
                throw ApiError::make(409, 'not_enough_judges', t('api.judging.blocker_not_enough_judges'))->withGap('not_enough_judges');
            }
        }
        DB::transaction(function () use ($a, $me, $r) {
            if (DB::table('judging_rounds')->where('id', $r->id)->where('status', 'planned')->update(['status' => 'open']) === 0) {
                throw ApiError::make(409, 'not_planned', t('api.judging.notPlanned'));
            }
            AdminBase::audit($me, $a['role'], 'judging.open', 'judging_round', $r->id);
        });
        foreach (DB::table('judge_assignments')->where('round_id', $r->id)->distinct()->pluck('judge_account_id') as $j) {
            $this->base->notify->notifyDecision($j, 'judging', ['event' => 'opened'], "open:{$r->id}:{$j}");
        }
    }

    public function remind(string $me, string $roundId): void
    {
        $a = $this->access($me);
        $r = $this->round($roundId);
        if ($r->status !== 'open') {
            throw ApiError::make(409, 'not_open', t('api.judging.remindNotOpen'));
        }
        $rows = DB::table('judge_assignments')->where('round_id', $r->id)->whereIn('status', ['assigned', 'in_progress'])->get(['id', 'judge_account_id']);
        $now = Clock::now();
        foreach ($rows->pluck('judge_account_id')->unique() as $j) {
            $this->base->notify->notifyDecision($j, 'judging', ['event' => 'reminder'], "remind:{$r->id}:{$j}:".$now->format('Y-m-d'));
        }
        if ($rows->isNotEmpty()) {
            DB::table('judge_assignments')->whereIn('id', $rows->pluck('id')->all())->update(['reminded_at' => Clock::db($now)]);
        }
        AdminBase::audit($me, $a['role'], 'judging.remind', 'judging_round', $r->id, ['new' => ['assignments' => $rows->count()]]);
    }

    /** Turu kapat ve kilitle: bütün etkin atamalar gönderilmiş olmalı; finalde bütün üyeler tutanağı onaylamış olmalı. */
    public function lock(string $me, string $roundId, mixed $reason): void
    {
        $a = $this->access($me);
        $reason = Check::reason($reason);
        $r = $this->round($roundId);
        DB::transaction(function () use ($a, $me, $r, $reason) {
            if (DB::table('judging_rounds')->where('id', $r->id)->lockForUpdate()->value('status') !== 'open') {
                throw ApiError::make(409, 'not_open', t('api.judging.lockNotOpen'));
            }
            $open = DB::table('judge_assignments as a')->leftJoin('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('a.round_id', $r->id)
                ->whereIn('a.status', JudgingBase::ACTIVE)->get(['a.id', 'a.judge_account_id', 'a.status', 's.locked_at', 'a.recusal_requested_at']);
            $missing = $open->filter(fn ($x) => ! ($x->status === 'submitted' && $x->locked_at) || $x->recusal_requested_at)->count();
            if ($missing) {
                throw ApiError::make(409, 'scores_missing', t('api.judging.scoresMissing', ['count' => $missing]));
            }
            $pending = DB::table('judge_scores as s')->join('judge_assignments as a', 'a.id', '=', 's.assignment_id')->where('a.round_id', $r->id)
                ->where('a.status', 'submitted')->where('s.serious_accuracy_error', true)->whereNull('s.accuracy_verdict')->exists();
            if ($pending) {
                throw ApiError::make(409, 'accuracy_pending', t('api.judging.accuracyPending'));
            }
            $noAward = false;
            if ($r->stage === 'final') {
                $mins = DB::table('final_minutes')->where('round_id', $r->id)->pluck('no_award', 'account_id');
                foreach ($open->pluck('judge_account_id')->unique() as $m) {
                    if (! $mins->has($m)) {
                        throw ApiError::make(409, 'minutes_missing', t('api.judging.minutesMissing'));
                    }
                }
                $noAward = $mins->isNotEmpty() && $mins->every(fn ($v) => (bool) $v);
            }
            DB::table('judging_rounds')->where('id', $r->id)->update(['status' => 'locked', 'locked_at' => Clock::db(), 'locked_by' => $me, 'no_award' => $noAward]);
            AdminBase::audit($me, $a['role'], 'judging.lock', 'judging_round', $r->id, ['new' => ['noAward' => $noAward], 'reason' => $reason]);
        });
    }

    // ---------------------------------------------------------------- atama düzeltmeleri
    /**
     * Atamayı başka hakeme aktarır (çekilme, süre, elle düzeltme); işlem içinde çağrılır. Eski atama `reassigned`
     * olur; puanı varsa sayılmaz. `to` boşsa iş yükü en az uygun hakem. Aday yoksa null (koordinatöre bildirilir).
     */
    public function replace(string $assignmentId, ?string $toAccount): ?string
    {
        $a = DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->join('categories as c', 'c.id', '=', 'r.category_id')->where('a.id', $assignmentId)
            ->first(['a.id', 'a.round_id', 'a.blind_code', 'a.is_tiebreak', 'a.status', 'r.season_id', 'r.stage', 'r.category_id',
                'c.language_code', 'c.genre_code']) ?? throw ApiError::notFound();
        if ($a->status !== 'recused') {
            DB::table('judge_assignments')->where('id', $a->id)->update(['status' => 'reassigned']);
        }
        $cands = $this->base->candidates($a->round_id, $a->season_id, $a->blind_code, $a->language_code, $a->genre_code);
        // Finalde yerine yalnızca kurul üyesi geçer (kurul dışından hakem seçilmez)
        if ($a->stage === 'final') {
            $panel = array_flip(DB::table('final_panel_members')->where('category_id', $a->category_id)->pluck('account_id')->all());
            $cands = array_values(array_filter($cands, fn ($c) => isset($panel[$c->account_id])));
        }
        $pick = $toAccount ? collect($cands)->firstWhere('account_id', $toAccount) : ($cands[0] ?? null);
        if (! $pick) {
            $this->base->tellCoordinators(['event' => 'short', 'count' => '1'], "short:{$assignmentId}");

            return null;
        }
        $id = Secrets::uuid();
        DB::table('judge_assignments')->insert(['id' => $id, 'round_id' => $a->round_id, 'judge_account_id' => $pick->account_id,
            'blind_code' => $a->blind_code, 'is_tiebreak' => $a->is_tiebreak, 'replaces_assignment_id' => $a->id, 'assigned_at' => Clock::db()]);

        return $id;
    }

    public function reassign(string $me, string $assignmentId, array $b): void
    {
        $a = $this->access($me);
        $reason = Check::reason($b['reason'] ?? null);
        $toPen = Check::optText($b['toPenName'] ?? null, 'toPenName', 60);
        $row = $this->assignment($assignmentId);
        if ($row->round_status === 'locked') {
            throw ApiError::make(409, 'round_locked', t('api.judging.lockedNoChange'));
        }
        $to = null;
        if ($toPen) {
            $to = DB::table('profiles')->where('pen_name', $toPen)->value('account_id')
                ?? throw ApiError::make(422, 'unknown_pen_name', t('api.judging.unknownJudge'), ['toPenName' => t('api.judging.unknownJudgeField')]);
        }
        DB::transaction(function () use ($a, $me, $row, $to, $reason) {
            DB::table('judge_assignments')->where('id', $row->id)->lockForUpdate()->value('id');
            $id = $this->replace($row->id, $to);
            if (! $id) {
                throw ApiError::make(409, 'no_candidate', t($row->stage === 'final' ? 'api.judging.noCandidateFinal' : 'api.judging.noCandidate'));
            }
            AdminBase::audit($me, $a['role'], 'judging.reassign', 'judge_assignment', $row->id, ['new' => ['to' => $id], 'reason' => $reason]);
        });
    }

    private function assignment(string $id): object
    {
        return DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->leftJoin('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('a.id', AdminBase::uuid($id))
            ->first(['a.id', 'a.status', 'a.blind_code', 'a.judge_account_id', 'a.recusal_requested_at', 'a.round_id', 'r.status as round_status',
                'r.stage', 's.locked_at', 's.serious_accuracy_error']) ?? throw ApiError::notFound();
    }

    /** Puan kilidini aç: tur kapanmadan, gerekçeyle; hakem yeniden gönderir (E4). Finalde tutanak onayları düşer. */
    public function unlock(string $me, string $assignmentId, mixed $reason): void
    {
        $a = $this->access($me);
        $reason = Check::reason($reason);
        $row = $this->assignment($assignmentId);
        if ($row->round_status !== 'open') {
            throw ApiError::make(409, 'round_locked', t('api.judging.unlockClosed'));
        }
        if (! $row->locked_at) {
            throw ApiError::make(409, 'not_locked', t('api.judging.notLocked'));
        }
        DB::transaction(function () use ($a, $me, $row, $reason) {
            DB::table('judge_scores')->where('assignment_id', $row->id)->update(['locked_at' => null]);
            DB::table('judge_assignments')->where('id', $row->id)->update(['status' => 'in_progress']);
            if ($row->stage === 'final') {
                DB::table('final_minutes')->where('round_id', $row->round_id)->delete();
            }
            AdminBase::audit($me, $a['role'], 'judging.unlock', 'judge_assignment', $row->id, ['reason' => $reason]);
        });
        $this->base->notify->notifyDecision($row->judge_account_id, 'judging', ['event' => 'unlocked', 'blindCode' => $row->blind_code],
            "unlock:{$row->id}:".Clock::now()->format('U.u'));
    }

    /** Puan gönderildikten sonraki çekilme isteğini onayla (puan sayılmaz, eser yeniden atanır) ya da reddet. */
    public function recusal(string $me, string $assignmentId, bool $approve, mixed $reason): void
    {
        $a = $this->access($me);
        $reason = Check::reason($reason);
        $row = $this->assignment($assignmentId);
        if (! $row->recusal_requested_at) {
            throw ApiError::make(409, 'no_request', t('api.judging.noRecusalRequest'));
        }
        if ($row->round_status === 'locked') {
            throw ApiError::make(409, 'round_locked', t('api.judging.lockedNoChange'));
        }
        DB::transaction(function () use ($a, $me, $row, $approve, $reason) {
            if (DB::table('judge_assignments')->where('id', $row->id)->lockForUpdate()->value('recusal_requested_at') === null) {
                throw ApiError::make(409, 'no_request', t('api.judging.noRecusalRequest'));
            }
            if ($approve) {
                DB::table('judge_assignments')->where('id', $row->id)->update(['status' => 'recused', 'recusal_requested_at' => null, 'recusal_decided_by' => $me]);
                $this->replace($row->id, null);
            } else {
                DB::table('judge_assignments')->where('id', $row->id)->update(['recusal_requested_at' => null, 'recusal_decided_by' => $me]);
            }
            AdminBase::audit($me, $a['role'], $approve ? 'judging.recusal_approve' : 'judging.recusal_reject', 'judge_assignment', $row->id, ['reason' => $reason]);
        });
    }

    /** İlmî ekip (ilahiyat uzmanlığı olan kurul üyesi) doğruluk hatası işaretini doğrular. Kilitten sonra değişmez. */
    public function accuracy(string $me, string $assignmentId, array $b): void
    {
        $r = $this->base->admin->need($me, 'board_member');
        if (! $r['theology']) {
            throw ApiError::make(403, 'forbidden', t('api.judging.theologyOnly'));
        }
        $verdict = Check::enum($b['verdict'] ?? null, 'verdict', ['confirmed', 'dismissed']);
        $note = Check::reason($b['note'] ?? null, 'note');
        $row = $this->assignment($assignmentId);
        if (! $row->serious_accuracy_error || ! $row->locked_at) {
            throw ApiError::make(409, 'no_flag', t('api.judging.noFlag'));
        }
        if ($row->round_status === 'locked') {
            throw ApiError::make(409, 'round_locked', t('api.judging.accuracyLocked'));
        }
        if ($row->judge_account_id === $me) {
            throw ApiError::make(403, 'own_flag', t('api.judging.ownFlag'));
        }
        DB::transaction(function () use ($me, $row, $verdict, $note) {
            DB::table('judge_scores')->where('assignment_id', $row->id)
                ->update(['accuracy_verdict' => $verdict, 'accuracy_verified_by' => $me, 'accuracy_verified_at' => Clock::db()]);
            AdminBase::audit($me, 'board_member', 'judging.accuracy', 'judge_assignment', $row->id, ['new' => ['verdict' => $verdict], 'reason' => $note]);
        });
    }

    /**
     * İki ön eleme puanı eşikten fazla ayrışırsa eser üçüncü hakeme gider (E4). Uygun hakem yoksa koordinatöre
     * bildirilir. Aynı esere ikinci kez üçüncü hakem atanmaz (tur satırı kilidiyle sıraya girer).
     */
    public function checkDivergence(string $roundId, string $code, float $threshold): void
    {
        DB::transaction(function () use ($roundId, $code, $threshold) {
            DB::table('judging_rounds')->where('id', $roundId)->lockForUpdate()->value('id');
            $regular = DB::table('judge_assignments as a')->join('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('a.round_id', $roundId)
                ->where('a.blind_code', $code)->where('a.status', 'submitted')->whereNotNull('s.locked_at')->where('a.is_tiebreak', false)
                ->pluck('s.weighted_total')->map(fn ($v) => (float) $v)->all();
            if (count($regular) < 2 || max($regular) - min($regular) <= $threshold) {
                return;
            }
            if (DB::table('judge_assignments')->where('round_id', $roundId)->where('blind_code', $code)->where('is_tiebreak', true)->exists()) {
                return;
            }
            $r = DB::table('judging_rounds as r')->join('categories as c', 'c.id', '=', 'r.category_id')->where('r.id', $roundId)
                ->first(['r.season_id', 'c.language_code', 'c.genre_code']);
            $pick = $this->base->candidates($roundId, $r->season_id, $code, $r->language_code, $r->genre_code)[0] ?? null;
            if (! $pick) {
                $this->base->tellCoordinators(['event' => 'tiebreak_short', 'blindCode' => $code], "tb:{$roundId}:{$code}");

                return;
            }
            DB::table('judge_assignments')->insert(['id' => Secrets::uuid(), 'round_id' => $roundId, 'judge_account_id' => $pick->account_id,
                'blind_code' => $code, 'is_tiebreak' => true, 'assigned_at' => Clock::db()]);
            $this->base->notify->notifyDecision($pick->account_id, 'judging', ['event' => 'tiebreak'], "tb:{$roundId}:{$code}");
        });
    }
}
