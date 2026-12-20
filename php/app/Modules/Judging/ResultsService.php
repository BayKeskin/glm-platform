<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\AdminRules;
use App\Modules\Admin\Check;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\AppealWindow;
use App\Support\Clock;
use App\Support\FieldCrypto;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * K-10 sonuç hesaplama ve ilan (E5), S-13 puan dökümü, sonuç itirazı (E6; results.service.ts). Puanlar elle
 * değiştirilemez: sonuç yalnızca kilitli hakem puanları ve okur kayıtlarından hesaplanır; düzeltme yeniden hesaptır.
 */
class ResultsService
{
    private const OPEN_APPEAL = ['submitted', 'under_review'];

    /** İlan zamanında saat farkı payı (saniye). */
    private const PAST_TOLERANCE = 300;

    private const ADULT_AGE = 18;

    public const HOLDS = ['fraud', 'appeal', 'copyright', 'board'];

    public function __construct(private readonly JudgingBase $base, private readonly AwardSync $sync) {}

    /** @return array{role:string, coordinator:bool, data:bool} */
    private function access(string $me): array
    {
        $r = $this->base->admin->need($me, 'coordinator', 'ustad', 'data_officer');

        return ['role' => $r['role'], 'coordinator' => $r['has']('coordinator'), 'data' => $r['has']('data_officer')];
    }

    private function category(string $id): object
    {
        return DB::table('categories as c')->join('seasons as s', 's.id', '=', 'c.season_id')->where('c.id', AdminBase::uuid($id))
            ->first(['c.id', 'c.season_id', 'c.genre_code', 'c.level_code', 'c.section', 'c.judge_weight', 'c.reader_weight', 'c.min_votes',
                'c.public_ranking', 's.status as season_status', 's.rules']) ?? throw ApiError::notFound();
    }

    /** Turlar: ön eleme kilitli olmalı; final açıldıysa o da kilitli. */
    private function rounds(string $categoryId): array
    {
        $rows = DB::table('judging_rounds')->where('category_id', $categoryId)->get(['id', 'stage', 'status', 'no_award']);
        $pre = $rows->firstWhere('stage', 'preliminary');
        $fin = $rows->first(fn ($r) => $r->stage === 'final' && $r->status !== 'planned');

        return ['pre' => $pre, 'fin' => $fin, 'ready' => $pre?->status === 'locked' && (! $fin || $fin->status === 'locked')];
    }

    /** İlanı bekleten açık dosyalar (E5): hile incelemesi, sonuç itirazı, telif şikâyeti, açık kurul dosyası. */
    public function holds(string $categoryId): array
    {
        $works = fn ($q) => $q->from('works')->select('id')->where('category_id', $categoryId);
        $counts = [
            'fraud' => DB::table('fraud_flags')->where('status', 'open')->whereIn('work_id', $works)->count(),
            'appeal' => DB::table('appeals')->where('subject_type', 'work_result')->whereIn('status', self::OPEN_APPEAL)->whereIn('subject_id', $works)->count(),
            'copyright' => DB::table('copyright_claims')->whereIn('status', ['open', 'reviewing'])->whereIn('work_id', $works)->count(),
            'board' => DB::table('board_cases')->where('status', 'open')->where('subject_type', 'work')->whereIn('subject_id', $works)->count(),
        ];
        $out = [];
        foreach ($counts as $kind => $n) {
            if ($n > 0) {
                $out[] = ['kind' => $kind, 'count' => $n];
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- K-10 sayfa
    public function page(string $me, string $seasonId): array
    {
        $a = $this->access($me);
        $s = $this->base->admin->season($seasonId);
        $cats = DB::table('categories')->where('season_id', $s->id)->where('is_open', true)->orderBy('genre_code')->orderBy('level_code')
            ->get(['id', 'genre_code', 'level_code', 'section']);
        $out = [];
        foreach ($cats as $c) {
            $rd = $this->rounds($c->id);
            $cr = DB::table('category_results as r')->leftJoin('profiles as pc', 'pc.account_id', '=', 'r.coordinator_approved_by')
                ->leftJoin('profiles as pd', 'pd.account_id', '=', 'r.data_approved_by')->where('r.category_id', $c->id)
                ->first(['r.*', 'pc.pen_name as c_by', 'pd.pen_name as d_by']);
            $rows = DB::table('work_results as r')->join('works as w', 'w.id', '=', 'r.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
                ->where('r.category_id', $c->id)->orderByRaw('r.`rank` IS NULL, r.`rank`')->orderBy('w.title')->get(['r.*', 'w.title', 'p.pen_name']);
            $appeals = DB::table('appeals as ap')->join('works as w', 'w.id', '=', 'ap.subject_id')->where('ap.subject_type', 'work_result')
                ->where('w.category_id', $c->id)->orderByDesc('ap.submitted_at')->get(['ap.id', 'ap.grounds', 'ap.status', 'ap.submitted_at', 'w.title']);
            $active = DB::table('awards')->where('category_id', $c->id)->whereNull('revoked_at')->get(['work_id', 'kind']);
            $out[] = ['categoryId' => $c->id, 'genre' => $c->genre_code, 'level' => $c->level_code, 'section' => $c->section,
                'childLevel' => Results::isChild($c->level_code), 'ready' => (bool) $rd['ready'], 'holds' => $this->holds($c->id),
                'computed' => $cr ? ['revision' => (int) $cr->revision, 'computedAt' => Clock::parse($cr->computed_at),
                    'coordinatorApproval' => $cr->coordinator_approved_at && $cr->c_by ? ['by' => $cr->c_by, 'at' => Clock::parse($cr->coordinator_approved_at)] : null,
                    'dataApproval' => $cr->data_approved_at && $cr->d_by ? ['by' => $cr->d_by, 'at' => Clock::parse($cr->data_approved_at)] : null,
                    'announceAt' => Clock::parse($cr->announce_at), 'announcedAt' => Clock::parse($cr->announced_at),
                    'noAward' => (bool) $cr->no_award, 'updateNote' => $cr->update_note] : null,
                'rows' => $rows->map(function ($r) use ($cr, $active) {
                    $b = AdminBase::json($r->breakdown);

                    return ['workId' => $r->work_id, 'title' => $r->title, 'penName' => $r->pen_name, 'readerScore' => self::n($r->reader_score),
                        'voteCount' => (int) ($r->reader_vote_count ?? 0), 'judgeScore' => self::n($r->judge_score), 'bonus' => (float) $r->regularity_bonus,
                        'combined' => self::n($r->combined_score), 'rank' => $r->rank === null ? null : (int) $r->rank, 'shortlisted' => (bool) $r->shortlisted,
                        'eligible' => (bool) $r->eligible, 'reason' => $r->ineligible_reason, 'tie' => (bool) ($b['tie'] ?? false),
                        'awards' => $cr?->announced_at ? $active->where('work_id', $r->work_id)->pluck('kind')->values()->all() : ($b['awards'] ?? [])];
                })->all(),
                'appeals' => $appeals->map(fn ($x) => ['appealId' => $x->id, 'workTitle' => $x->title, 'grounds' => $x->grounds, 'status' => $x->status,
                    'submittedAt' => Clock::parse($x->submitted_at)])->all()];
        }

        return ['seasonId' => $s->id, 'seasonYear' => (int) $s->season_year, 'isCoordinator' => $a['coordinator'], 'isDataOfficer' => $a['data'],
            'categories' => $out];
    }

    private static function n(mixed $v): ?float
    {
        return $v === null ? null : (float) $v;
    }

    // ---------------------------------------------------------------- hesap
    public function compute(string $me, string $categoryId, mixed $note): void
    {
        $a = $this->access($me);
        if (! $a['coordinator']) {
            throw ApiError::make(403, 'forbidden', t('api.results.computeCoordinator'));
        }
        $note = Check::optText($note, 'note', 1000, 5);
        $c = $this->category($categoryId);
        if (! in_array($c->season_status, ['judging', 'results'], true)) {
            throw ApiError::make(409, 'not_judging', t('api.results.notJudging'))->withGap('season_advance');
        }
        $rd = $this->rounds($c->id);
        if (! $rd['ready'] || ! $rd['pre']) {
            throw ApiError::make(409, 'rounds_open', t('api.results.roundsOpen'))->withGap('rounds_open');
        }
        $prev = DB::table('category_results')->where('category_id', $c->id)->first(['revision', 'announced_at']);
        if ($prev?->announced_at && ! $note) {
            throw ApiError::make(422, 'note_required', t('api.results.noteRequired'), ['note' => t('api.results.noteRequiredField')]);
        }
        $rules = AdminRules::rules($c->rules);
        $cw = Results::weights($c->rules);
        $weights = ['judge' => (float) $c->judge_weight, 'reader' => (float) $c->reader_weight];
        $works = DB::table('works as w')->leftJoin('blind_codes as b', 'b.work_id', '=', 'w.id')->where('w.category_id', $c->id)
            ->whereIn('w.status', ['active', 'completed', 'incomplete', 'disqualified'])
            ->get(['w.id', 'w.status', 'w.is_noncompeting', 'w.is_serial', 'w.completed_at', 'b.blind_code']);
        $pre = $rd['pre']->id;
        $fin = $rd['fin']?->id;
        $scores = DB::table('judge_assignments as a')->join('judge_scores as s', 's.assignment_id', '=', 'a.id')
            ->whereIn('a.round_id', array_filter([$pre, $fin]))->whereIn('a.status', JudgingBase::ACTIVE)->whereNotNull('s.locked_at')
            ->orderBy('a.submitted_at')->get(['a.round_id', 'a.blind_code', 's.theme_fit', 's.accuracy', 's.literary_value', 's.originality',
                's.reader_impact', 's.depth', 's.plot', 's.weighted_total', 's.serious_accuracy_error', 's.accuracy_verdict', 's.rationale', 's.share_with_author']);
        $finalCodes = $fin ? array_flip($scores->where('round_id', $fin)->pluck('blind_code')->all()) : [];
        $ids = $works->pluck('id')->all() ?: [$c->id];
        $daily = DB::table('work_daily_scores')->whereIn('work_id', $ids)->groupBy('work_id')
            ->selectRaw('work_id, AVG(total_score) AS avg, MIN(consistency_score) AS min_c, COUNT(*) AS days')->get()->keyBy('work_id');
        $votes = DB::table('votes as v')->join('works as w', 'w.id', '=', 'v.work_id')->where('w.category_id', $c->id)->where('v.status', 'valid')
            ->whereNotNull('w.completed_at')->whereColumn('v.created_at', '>=', 'w.completed_at')->groupBy('v.work_id')
            ->selectRaw("v.work_id, SUM(v.weight * CASE WHEN v.kind = 'like' THEN 1 ELSE ((v.q_theme + v.q_thought + v.q_recommend) / 3.0 - 1) / 4.0 END) AS wsum, SUM(v.weight) AS w, COUNT(*) AS n")
            ->get()->keyBy('work_id');
        $per = [];
        $inputs = [];
        $meta = AwardSync::meta($works->pluck('id')->all());
        foreach ($works as $w) {
            $code = $w->blind_code;
            $finalHere = $code !== null && isset($finalCodes[$code]);
            $own = $scores->filter(fn ($x) => $x->blind_code === $code && $x->round_id === ($finalHere ? $fin : $pre))->values();
            $totals = $own->pluck('weighted_total')->map(fn ($v) => (float) $v)->all();
            $judge = $finalHere ? ($totals ? Results::mean($totals) : null) : Results::combineJudges($totals);
            $crit = [];
            foreach (Results::COLS as $k => $col) {
                $xs = $own->pluck($col)->map(fn ($v) => (float) $v)->all();
                $crit[$k] = $xs ? Results::r3($finalHere ? Results::mean($xs) : Results::combineJudges($xs)) : 0;
            }
            $per[$w->id] = ['crit' => $crit, 'rationales' => $scores->filter(fn ($x) => $x->blind_code === $code && $x->share_with_author)
                ->pluck('rationale')->values()->all()];
            $d = $daily->get($w->id);
            $v = $votes->get($w->id);
            $acc = $own->pluck('accuracy')->map(fn ($x) => (float) $x)->all();
            $inputs[] = ['workId' => $w->id, 'status' => $w->status, 'noncompeting' => (bool) $w->is_noncompeting,
                'accuracyError' => $scores->contains(fn ($x) => $x->blind_code === $code && $x->serious_accuracy_error && $x->accuracy_verdict === 'confirmed'),
                'judgeScore' => $judge, 'accuracyAvg' => $acc ? Results::combineJudges($acc) : null,
                'dailyAvg' => $d ? (float) $d->avg : null, 'voteAvg' => $v && (float) $v->w > 0 ? (float) $v->wsum / (float) $v->w : null,
                'voteCount' => $v ? (int) $v->n : 0, 'serial' => (bool) $w->is_serial,
                'regular' => $d && (int) $d->days > 0 && (float) $d->min_c >= 1, 'shortlisted' => $finalHere,
                'path' => $meta[$w->id]['path'] ?? 'theme', 'group' => $meta[$w->id]['group'] ?? 'new'];
        }
        $finalHeld = $fin !== null;
        $computed = Results::compute($inputs, ['judgeWeight' => $weights['judge'], 'readerWeight' => $weights['reader'],
            'bonusPct' => $rules['consistencyBonusPct'], 'minVotes' => (int) $c->min_votes, 'finalHeld' => $finalHeld]);
        $noAward = (bool) ($rd['fin']?->no_award);
        $places = Results::placements($computed, $finalHeld, $noAward);
        $now = Clock::db();
        DB::transaction(function () use ($a, $me, $c, $computed, $per, $weights, $cw, $rules, $places, $now, $noAward, $note) {
            JudgingBase::lockCategory($c->id);
            $prev = DB::table('category_results')->where('category_id', $c->id)->lockForUpdate()->first(['revision', 'announced_at']);
            foreach ($computed as $r) {
                $p = $per[$r['workId']] ?? null;
                $bd = ['criteria' => $r['judgeScore'] === null ? null : $p['crit'], 'accuracyAvg' => $r['accuracyAvg'], 'weights' => $weights,
                    'group' => $meta[$r['workId']]['group'] ?? 'new', 'path' => $meta[$r['workId']]['path'] ?? 'theme',
                    'criteriaWeights' => $cw, 'bonusPct' => $rules['consistencyBonusPct'], 'rationales' => $p['rationales'] ?? [],
                    'awards' => $places[$r['workId']] ?? [], 'tie' => $r['tie']];
                $vals = ['season_id' => $c->season_id, 'category_id' => $c->id, 'reader_score' => $r['readerScore'], 'reader_vote_count' => $r['voteCount'],
                    'judge_score' => $r['judgeScore'], 'regularity_bonus' => $r['bonus'], 'combined_score' => $r['combined'], 'rank' => $r['rank'],
                    'shortlisted' => $r['shortlisted'], 'eligible' => $r['eligible'], 'ineligible_reason' => $r['reason'],
                    'breakdown' => json_encode($bd, JSON_UNESCAPED_UNICODE), 'computed_at' => $now];
                DB::table('work_results')->upsert([['work_id' => $r['workId'], ...$vals]], ['work_id'], array_keys($vals));
            }
            $cr = ['computed_at' => $now, 'computed_by' => $me, 'coordinator_approved_by' => null, 'coordinator_approved_at' => null,
                'data_approved_by' => null, 'data_approved_at' => null, 'announce_at' => null, 'no_award' => $noAward,
                'update_note' => $prev?->announced_at ? $note : null];
            if ($prev) {
                DB::table('category_results')->where('category_id', $c->id)->update([...$cr, 'revision' => DB::raw('revision + 1')]);
            } else {
                DB::table('category_results')->insert(['category_id' => $c->id, 'season_id' => $c->season_id, ...$cr]);
            }
            AdminBase::audit($me, $a['role'], 'results.compute', 'category', $c->id,
                ['new' => ['works' => count($computed), 'revision' => (int) ($prev->revision ?? 0) + 1], 'reason' => $note]);
        });
    }

    /** Onay, onaylayanın gördüğü hesap sürümüne bağlıdır; iki onay ayrı kişilerden gelir. */
    public function approve(string $me, string $categoryId, string $as, mixed $revision): void
    {
        $a = $this->access($me);
        $as = Check::enum($as, 'as', ['coordinator', 'data_officer']);
        if ($as === 'coordinator' ? ! $a['coordinator'] : ! $a['data']) {
            throw ApiError::make(403, 'forbidden', t('api.results.approveRole'));
        }
        $c = $this->category($categoryId);
        DB::transaction(function () use ($me, $c, $as, $revision) {
            $cr = DB::table('category_results')->where('category_id', $c->id)->lockForUpdate()->first()
                ?? throw ApiError::make(409, 'not_computed', t('api.results.notComputed'));
            if ($revision !== null && $revision !== '' && (int) $revision !== (int) $cr->revision) {
                throw ApiError::make(409, 'stale_revision', t('api.results.staleRevision'));
            }
            if ($cr->announce_at) {
                throw ApiError::make(409, 'already', t('api.results.alreadyApprove'));
            }
            if (($as === 'coordinator' ? $cr->data_approved_by : $cr->coordinator_approved_by) === $me) {
                throw ApiError::make(409, 'same_person', t('api.results.samePerson'));
            }
            DB::table('category_results')->where('category_id', $c->id)->update($as === 'coordinator'
                ? ['coordinator_approved_by' => $me, 'coordinator_approved_at' => Clock::db()]
                : ['data_approved_by' => $me, 'data_approved_at' => Clock::db()]);
            AdminBase::audit($me, $as, 'results.approve', 'category', $c->id, ['new' => ['as' => $as, 'revision' => (int) $cr->revision]]);
        });
    }

    public function announce(string $me, string $categoryId, mixed $at): void
    {
        $a = $this->access($me);
        if (! $a['coordinator']) {
            throw ApiError::make(403, 'forbidden', t('api.results.announceCoordinator'));
        }
        $at = $at instanceof DateTimeImmutable ? $at : Clock::now();
        $c = $this->category($categoryId);
        // Geriye tarihli ilan itiraz süresini (ilandan sayılır) kısaltır; birkaç dakikalık saat farkına izin verilir
        if ($at->getTimestamp() < Clock::now()->getTimestamp() - self::PAST_TOLERANCE) {
            throw ApiError::make(422, 'past_date', t('api.results.pastDate'), ['announceAt' => t('api.results.pastDateField')]);
        }
        $changed = DB::transaction(function () use ($a, $me, $c, $at) {
            JudgingBase::lockCategory($c->id);
            $cr = DB::table('category_results')->where('category_id', $c->id)->lockForUpdate()->first()
                ?? throw ApiError::make(409, 'not_computed', t('api.results.notComputed'));
            if (! $cr->coordinator_approved_by || ! $cr->data_approved_by) {
                throw ApiError::make(409, 'not_approved', t('api.results.notApproved'));
            }
            if ($cr->announce_at) {
                throw ApiError::make(409, 'already', t('api.results.already'));
            }
            if ($this->holds($c->id)) {
                throw ApiError::make(409, 'held', t('api.results.held'));
            }
            $first = ! $cr->announced_at;
            $changed = $this->sync->derive($c->id, Clock::now(), $at);
            DB::table('awards')->where('category_id', $c->id)->whereNull('revoked_at')->whereNull('announced_at')->update(['announced_at' => Clock::db($at)]);
            $this->fillNames($c->id, Results::isChild($c->level_code));
            DB::table('category_results')->where('category_id', $c->id)
                ->update(['announce_at' => Clock::db($at), 'announced_at' => $first ? Clock::db($at) : $cr->announced_at]);
            DB::table('work_results')->where('category_id', $c->id)->update(['published_at' => Clock::db($at)]);
            AdminBase::audit($me, $a['role'], 'results.announce', 'category', $c->id,
                ['new' => ['announceAt' => $at->format('Y-m-d\TH:i:s\Z'), 'revision' => (int) $cr->revision]]);

            return $first ? DB::table('work_results')->where('category_id', $c->id)->pluck('work_id')->all() : $changed;
        });
        // İleri tarihli ilanda yazar bildirimi de ilan anında görünür
        $this->tellAuthors($changed, 'result', $at);
    }

    /** İlan edilen ad: yetişkinde "gerçek adım görünsün" tercihiyle, çocukta yalnızca veli onaylı ad; yoksa rumuz. */
    public function fillNames(string $categoryId, bool $child): void
    {
        $rows = DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->join('accounts as ac', 'ac.id', '=', 'w.author_account_id')->where('a.category_id', $categoryId)->whereNull('a.revoked_at')
            ->whereNull('a.public_name')->whereRaw('(SELECT COUNT(*) FROM award_recipients x WHERE x.award_id = a.id) <= 1')
            ->get(['a.id', 'a.work_id', 'w.author_account_id', 'p.real_name', 'p.show_real_name', 'ac.birth_date']);
        foreach ($rows as $r) {
            $name = null;
            if ($child) {
                $name = DB::table('guardian_requests')->where('kind', 'public_name')->where('subject_type', 'work')->where('status', 'approved')
                    ->where('subject_id', $r->work_id)->value('announce_name');
            } elseif ($r->show_real_name && ! $this->minor($r->birth_date)) {
                // Değişmez kural 4: 18 altında gerçek ad yazılmaz (yetişkin kategoride de)
                $name = self::decrypt($r->real_name, $r->author_account_id);
            }
            if ($name) {
                DB::table('awards')->where('id', $r->id)->update(['public_name' => $name]);
            }
        }
        $this->fillGroupNames($categoryId);
    }

    private function minor(?string $birth): bool
    {
        return ! $birth || ReaderBase::age($birth) < self::ADULT_AGE;
    }

    private static function decrypt(?string $v, string $id): ?string
    {
        try {
            return FieldCrypto::decryptNullable($v, $id);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Ortak eserin ödül adı: her alıcı kendi tercihine göre (gerçek adı açık olan gerçek adıyla, diğeri rumuzla). */
    private function fillGroupNames(string $categoryId): void
    {
        $awards = DB::table('awards as a')->where('a.category_id', $categoryId)->whereNull('a.revoked_at')->whereNull('a.public_name')
            ->whereRaw('(SELECT COUNT(*) FROM award_recipients x WHERE x.award_id = a.id) > 1')->pluck('a.id');
        foreach ($awards as $id) {
            $recs = DB::table('award_recipients as ar')->join('profiles as p', 'p.account_id', '=', 'ar.account_id')
                ->join('accounts as ac', 'ac.id', '=', 'ar.account_id')->where('ar.award_id', $id)->orderByDesc('ar.share_bp')
                ->get(['ar.account_id', 'p.pen_name', 'p.real_name', 'p.show_real_name', 'ac.birth_date']);
            $names = [];
            $any = false;
            foreach ($recs as $r) {
                $real = $r->show_real_name && ! $this->minor($r->birth_date) ? self::decrypt($r->real_name, $r->account_id) : null;
                $any = $any || $real !== null;
                $names[] = $real ?? $r->pen_name;
                DB::table('award_recipients')->where('award_id', $id)->where('account_id', $r->account_id)->update(['public_name' => $real]);
            }
            if ($any) {
                $last = array_pop($names);
                DB::table('awards')->where('id', $id)->update(['public_name' => $names ? implode(', ', $names).' ve '.$last : $last]);
            }
        }
    }

    public function tellAuthors(array $workIds, string $kind, ?DateTimeImmutable $at = null): void
    {
        if (! $workIds) {
            return;
        }
        $stamp = Clock::now()->format('Y-m-d\TH:i:s.u\Z');
        foreach (DB::table('works')->whereIn('id', $workIds)->get(['id', 'author_account_id', 'title']) as $w) {
            $this->base->notify->notifyDecision($w->author_account_id, $kind, ['workId' => $w->id, 'workTitle' => $w->title], "{$kind}:{$w->id}:{$stamp}", $at);
        }
    }

    // ---------------------------------------------------------------- E6 sonuç itirazı
    public function appeal(string $me, string $appealId, array $b): void
    {
        $a = $this->access($me);
        if (! $a['coordinator']) {
            throw ApiError::make(403, 'forbidden', t('api.results.appealCoordinator'));
        }
        $result = Check::enum($b['result'] ?? null, 'result', ['upheld', 'overturned']);
        $note = Check::text($b['note'] ?? null, 'note', 10, 2000);
        $row = DB::table('appeals')->where('id', AdminBase::uuid($appealId))->where('subject_type', 'work_result')->first()
            ?? throw ApiError::notFound();
        if ($row->appellant_account_id === $me) {
            throw ApiError::forbidden();
        }
        DB::transaction(function () use ($a, $me, $row, $result, $note) {
            if (! in_array(DB::table('appeals')->where('id', $row->id)->lockForUpdate()->value('status'), self::OPEN_APPEAL, true)) {
                throw ApiError::make(409, 'closed', t('api.results.appealClosed'));
            }
            DB::table('appeals')->where('id', $row->id)
                ->update(['status' => $result, 'reviewer_account_id' => $me, 'decided_at' => Clock::db(), 'decision_note' => $note]);
            AdminBase::audit($me, $a['role'], 'results.appeal', 'appeal', $row->id, ['new' => ['result' => $result], 'reason' => $note]);
        });
        $this->tellAuthors([$row->subject_id], 'appeal_result');
    }

    /** O-15 "Benim eserlerim": yazarın o sezonda yayımlanmış sonucu olan eserleri (S-13 bağlantısı için). */
    public function mine(string $me, int $year): array
    {
        $now = Clock::db();

        // S-13 ile aynı kural: ilandan sonra yeniden hesaplanan sonuç yeni ilan gelene dek listelenmez
        return DB::table('works as w')->join('seasons as s', 's.id', '=', 'w.season_id')->join('work_results as r', 'r.work_id', '=', 'w.id')
            ->join('category_results as c', 'c.category_id', '=', 'r.category_id')
            ->where('w.author_account_id', $me)->where('s.season_year', $year)
            ->whereNotNull('r.published_at')->where('r.published_at', '<=', $now)->whereNotNull('c.announce_at')->where('c.announce_at', '<=', $now)
            ->orderBy('w.title')->get(['w.id', 'w.title'])
            ->map(fn ($x) => ['workId' => $x->id, 'title' => $x->title])->all();
    }

    // ---------------------------------------------------------------- S-13
    public function breakdown(string $me, string $workId): array
    {
        $w = DB::table('works as w')->leftJoin('categories as c', 'c.id', '=', 'w.category_id')->leftJoin('seasons as s', 's.id', '=', 'w.season_id')
            ->where('w.id', AdminBase::uuid($workId))->where('w.author_account_id', $me)
            ->first(['w.id', 'w.title', 'w.genre_code', 'w.level_code', 'w.section', 'w.season_id', 'c.judge_weight', 'c.reader_weight',
                'c.public_ranking', 's.season_year', 's.rules']) ?? throw ApiError::notFound();
        $r = DB::table('work_results')->where('work_id', $w->id)->first();
        $now = Clock::now();
        $announceAt = $r ? DB::table('category_results')->where('category_id', $r->category_id)->value('announce_at') : null;
        // İlandan sonra yeniden hesaplanan sonuç iki onay ve yeni ilan gelene dek yazara gösterilmez
        $published = $r && $r->published_at && Clock::parse($r->published_at) <= $now && $announceAt && Clock::parse($announceAt) <= $now;
        $weights = ['judge' => (float) ($w->judge_weight ?? 0), 'reader' => (float) ($w->reader_weight ?? 0)];
        $base = ['workId' => $w->id, 'title' => $w->title, 'genre' => $w->genre_code, 'level' => $w->level_code, 'section' => $w->section,
            'seasonYear' => $w->season_year === null ? null : (int) $w->season_year, 'criteriaWeights' => Results::weights($w->rules),
            'bonusPct' => AdminRules::rules($w->rules)['consistencyBonusPct'], 'weights' => $weights];
        if (! $published) {
            return [...$base, 'published' => false, 'awards' => [], 'readerScore' => null, 'voteCount' => 0, 'judgeScore' => null, 'criteria' => null,
                'bonus' => 0, 'combined' => null, 'rank' => null, 'total' => null, 'eligible' => true, 'reason' => null, 'rationales' => [],
                'appeal' => ['open' => false, 'deadlineAt' => null, 'filed' => false]];
        }
        $bd = AdminBase::json($r->breakdown);
        $awards = DB::table('awards')->where('work_id', $w->id)->whereNull('revoked_at')->whereNotNull('announced_at')
            ->where('announced_at', '<=', Clock::db($now))->pluck('kind')->all();
        $total = DB::table('work_results')->where('category_id', $r->category_id)->where('eligible', true)->count();
        $filed = DB::table('appeals')->where('subject_type', 'work_result')->where('subject_id', $w->id)->exists();
        $win = AppealWindow::of($r->season_id, Clock::parse($r->published_at));
        $rank = $r->rank === null ? null : (int) $r->rank;
        $showRank = $w->public_ranking === null || (bool) $w->public_ranking || ($rank !== null && $rank <= 3);

        return [...$base, 'weights' => $bd['weights'] ?? $weights, 'published' => true, 'awards' => $awards,
            'readerScore' => self::n($r->reader_score), 'voteCount' => (int) ($r->reader_vote_count ?? 0), 'judgeScore' => self::n($r->judge_score),
            'criteria' => $bd['criteria'] ?? null, 'bonus' => (float) $r->regularity_bonus, 'bonusPct' => $bd['bonusPct'] ?? $base['bonusPct'],
            'combined' => self::n($r->combined_score), 'rank' => $showRank ? $rank : null,
            'total' => $showRank && ($w->public_ranking === null || (bool) $w->public_ranking) ? $total : null,
            'eligible' => (bool) $r->eligible, 'reason' => $r->ineligible_reason,
            // Hakem kimliği gösterilmez: yalnızca izin verilen gerekçeler, harfle
            'rationales' => array_map(fn ($text, $i) => ['label' => chr(65 + $i), 'text' => $text], $bd['rationales'] ?? [], array_keys($bd['rationales'] ?? [])),
            'appeal' => ['open' => ! $filed && $win['until'] > $now, 'deadlineAt' => $win['until'], 'filed' => $filed]];
    }
}
