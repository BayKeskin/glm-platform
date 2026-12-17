<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Hakem paneli (J-02…J-05; judge.service.ts). Metin, kod ve puanlar yalnızca kimliksiz görünümden (judge_*) okunur:
 * yazar, rumuz, okur puanı, liste geçmişi ve yorum bu servise hiç gelmez (mimari sınaması). Beyan ve görev denetimi
 * metin içermez ve ortak tabandan yapılır.
 */
class JudgeService
{
    public const RECUSAL_REASONS = ['known_author', 'not_expertise', 'time', 'other'];

    public function __construct(private readonly JudgingBase $base, private readonly RoundsService $rounds) {}

    /** @return array{season:?object, signed:bool} */
    private function gate(string $me): array
    {
        $this->base->judge($me);
        $s = $this->base->judgingSeason();

        return ['season' => $s, 'signed' => $s ? $this->base->signedAt($me, $s->id) !== null : false];
    }

    private function closed(string $status, ?string $closesAt): bool
    {
        return $status === 'locked' || $status === 'closed' || ($closesAt && Clock::parse($closesAt) < Clock::now());
    }

    /** Oturum sahibinin bu koddaki etkin ataması; yoksa 404 (kodun varlığı sızmaz). */
    private function mine(string $me, string $code, ?string $stage = null): object
    {
        $q = DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->join('categories as c', 'c.id', '=', 'r.category_id')->leftJoin('judge_scores as s', 's.assignment_id', '=', 'a.id')
            ->where('a.judge_account_id', $me)->where('a.blind_code', $code)->whereIn('a.status', JudgingBase::ACTIVE)
            ->where('r.status', '!=', 'planned');
        if ($stage) {
            $q->where('r.stage', $stage);
        }
        $rows = $q->orderByDesc('r.stage')->get(['a.id', 'a.status', 'a.is_tiebreak', 'a.recusal_requested_at', 'a.committee_note',
            'a.submitted_at', 'a.round_id', 'r.stage', 'r.status as round_status', 'r.closes_at', 'r.divergence_threshold', 'r.season_id',
            'c.genre_code', 'c.level_code', 's.locked_at']);

        // Açık tur önce; ön eleme ile final aynı hakemdeyse ön eleme önce (final J-05'ten açılır)
        return $rows->first(fn ($r) => $r->round_status === 'open' && $r->stage === 'preliminary')
            ?? $rows->first(fn ($r) => $r->round_status === 'open') ?? $rows->first() ?? throw ApiError::notFound();
    }

    private function weights(string $seasonId): array
    {
        return Results::weights(DB::table('seasons')->where('id', $seasonId)->value('rules'));
    }

    // ---------------------------------------------------------------- J-02
    public function home(string $me): array
    {
        $g = $this->gate($me);
        if (! $g['signed'] || ! $g['season']) {
            return ['signed' => $g['signed'], 'rounds' => []];
        }
        $rows = DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->join('categories as c', 'c.id', '=', 'r.category_id')->leftJoin('judge_scores as s', 's.assignment_id', '=', 'a.id')
            ->where('a.judge_account_id', $me)->whereIn('a.status', JudgingBase::ACTIVE)->where('r.status', '!=', 'planned')
            ->where('r.season_id', $g['season']->id)->where('r.stage', 'preliminary')->orderBy('a.blind_code')
            ->get(['a.blind_code', 'a.status', 'a.recusal_requested_at', 'r.id as round_id', 'r.stage', 'r.status as round_status', 'r.closes_at',
                'c.genre_code', 'c.level_code', 's.locked_at']);
        $codes = $rows->pluck('blind_code')->unique()->values()->all();
        $size = $codes ? DB::table('judge_blind_parts')->whereIn('blind_code', $codes)->groupBy('blind_code')
            ->selectRaw('blind_code, COUNT(*) AS parts, COALESCE(SUM(word_count), 0) AS words')->get()->keyBy('blind_code') : collect();
        $by = [];
        foreach ($rows as $r) {
            $by[$r->round_id] ??= ['roundId' => $r->round_id, 'stage' => $r->stage, 'genre' => $r->genre_code, 'level' => $r->level_code,
                'closesAt' => Clock::parse($r->closes_at), 'readOnly' => $this->closed($r->round_status, $r->closes_at),
                'total' => 0, 'submitted' => 0, 'inProgress' => 0, 'items' => []];
            $st = RoundsService::state($r);
            $by[$r->round_id]['total']++;
            if (in_array($st, ['submitted', 'recusal_pending'], true)) {
                $by[$r->round_id]['submitted']++;
            }
            if ($st === 'in_progress') {
                $by[$r->round_id]['inProgress']++;
            }
            $sz = $size->get($r->blind_code);
            $by[$r->round_id]['items'][] = ['blindCode' => $r->blind_code, 'parts' => (int) ($sz->parts ?? 0), 'words' => (int) ($sz->words ?? 0), 'state' => $st];
        }

        return ['signed' => true, 'rounds' => array_values($by)];
    }

    // ---------------------------------------------------------------- J-03
    public function work(string $me, string $code, ?string $stage = null): array
    {
        $g = $this->gate($me);
        if (! $g['signed']) {
            throw ApiError::notFound();
        }
        $a = $this->mine($me, $code, $stage);
        $parts = DB::table('judge_blind_parts')->where('blind_code', $code)->orderBy('part_no')->get(['work_title', 'part_no', 'part_title', 'body']);
        $cites = DB::table('judge_blind_citations')->where('blind_code', $code)->pluck('match_status');
        $score = DB::table('judge_scores')->where('assignment_id', $a->id)->first();
        $draft = DB::table('judge_score_drafts')->where('assignment_id', $a->id)->value('data');
        $values = $score ? ['themeFit' => (float) $score->theme_fit / 20, 'accuracy' => (float) $score->accuracy / 20,
            'literaryValue' => (float) $score->literary_value / 20, 'originality' => (float) $score->originality / 20, 'readerImpact' => (float) $score->reader_impact / 20, 'depth' => (float) $score->depth / 20, 'plot' => (float) $score->plot / 20,
            'seriousAccuracyError' => (bool) $score->serious_accuracy_error, 'accuracyErrorNote' => $score->accuracy_error_note,
            'rationale' => $score->rationale, 'shareWithAuthor' => (bool) $score->share_with_author, 'committeeNote' => $a->committee_note]
            : ($draft ? AdminBase::json($draft) : null);
        $st = RoundsService::state($a);

        return ['blindCode' => $code, 'roundId' => $a->round_id, 'stage' => $a->stage, 'genre' => $a->genre_code, 'level' => $a->level_code,
            'title' => $parts->first()->work_title ?? '', 'closesAt' => Clock::parse($a->closes_at),
            'parts' => $parts->map(fn ($p) => ['partNo' => (int) $p->part_no, 'title' => $p->part_title, 'body' => AdminBase::json($p->body)])->all(),
            'citations' => ['total' => $cites->count(), 'matched' => $cites->filter(fn ($c) => $c === 'matched')->count()],
            'weights' => $this->weights($a->season_id), 'state' => $st,
            'readOnly' => in_array($st, ['submitted', 'recusal_pending'], true) || $this->closed($a->round_status, $a->closes_at),
            'values' => $values, 'submittedAt' => $a->submitted_at && $a->locked_at ? Clock::parse($a->submitted_at) : null,
            'notes' => DB::table('judge_passages')->where('assignment_id', $a->id)->orderBy('start_pos')->get(['id', 'start_pos', 'end_pos', 'excerpt', 'note'])
                ->map(fn ($n) => ['id' => $n->id, 'start' => (int) $n->start_pos, 'end' => (int) $n->end_pos, 'excerpt' => $n->excerpt, 'note' => $n->note])->all()];
    }

    /**
     * Hakem notu (J-03 not kâğıdı, otomatik kayıt): $noteId yoksa yeni not, varsa güncelleme; boş not ya da $remove siler.
     * Notlar yalnızca hakemin kendi atamasındadır; puan kilitlenince ya da tur kapanınca değişmez.
     */
    public function note(string $me, string $code, ?string $stage, ?string $noteId, ?int $start, ?int $end, string $excerpt, string $note, bool $remove = false): ?string
    {
        $a = $this->writable($me, $code, $stage);
        $note = trim($note);
        $own = fn () => DB::table('judge_passages')->where('assignment_id', $a->id)->where('id', $noteId);
        if ($noteId !== null && ! $own()->exists()) {
            throw ApiError::notFound();
        }
        if ($remove || $note === '') {
            if ($noteId !== null) {
                $own()->delete();
            }

            return null;
        }
        if (mb_strlen($note) > 1000) {
            throw ApiError::make(422, 'validation', t('api.judging.noteTooLong'), ['note' => t('api.judging.noteTooLong')]);
        }
        if ($noteId !== null) {
            $own()->update(['note' => $note, 'updated_at' => Clock::db()]);

            return $noteId;
        }
        $excerpt = trim(preg_replace('/\s+/u', ' ', $excerpt));
        if ($start === null || $end === null || $start < 0 || $end <= $start || $end - $start > 20000 || $excerpt === '') {
            throw ApiError::make(422, 'bad_range', t('api.judging.badRange'));
        }
        if (DB::table('judge_passages')->where('assignment_id', $a->id)->count() >= 100) {
            throw ApiError::make(422, 'too_many', t('api.judging.tooManyNotes'));
        }
        $id = Secrets::uuid();
        DB::table('judge_passages')->insert(['id' => $id, 'assignment_id' => $a->id, 'start_pos' => $start, 'end_pos' => $end,
            'excerpt' => mb_substr($excerpt, 0, 600), 'note' => $note, 'created_at' => Clock::db(), 'updated_at' => Clock::db()]);

        return $id;
    }

    private function writable(string $me, string $code, ?string $stage): object
    {
        $g = $this->gate($me);
        if (! $g['signed']) {
            throw ApiError::notFound();
        }
        $a = $this->mine($me, $code, $stage);
        if ($a->round_status !== 'open' || $this->closed($a->round_status, $a->closes_at)) {
            throw ApiError::make(409, 'round_closed', t('api.judging.roundClosed'));
        }
        if ($a->recusal_requested_at) {
            throw ApiError::make(409, 'recusal_pending', t('api.judging.recusalPending'));
        }
        if ($a->status === 'submitted' && $a->locked_at) {
            throw ApiError::make(409, 'locked', t('api.judging.scoreLocked'));
        }

        return $a;
    }

    private static function score(mixed $v, string $field, bool $required): ?float
    {
        if (! $required && ($v === null || $v === '')) {
            return null;
        }

        return Check::num($v, $field, 1, 5);
    }

    /** Taslak gövdesi: alanların hepsi isteğe bağlı. */
    public static function draftBody(array $b): array
    {
        $out = [];
        foreach (Results::COLS as $k => $_) {
            $out[$k] = self::score($b[$k] ?? null, $k, false);
        }

        return [...$out, 'seriousAccuracyError' => Check::bool($b['seriousAccuracyError'] ?? false),
            'accuracyErrorNote' => Check::optText($b['accuracyErrorNote'] ?? null, 'accuracyErrorNote', 2000),
            'rationale' => Check::optText($b['rationale'] ?? null, 'rationale', 2000), 'shareWithAuthor' => Check::bool($b['shareWithAuthor'] ?? false),
            'committeeNote' => Check::optText($b['committeeNote'] ?? null, 'committeeNote', 2000)];
    }

    public function draft(string $me, string $code, array $b, ?string $stage = null): void
    {
        $body = self::draftBody($b);
        $a = $this->writable($me, $code, $stage);
        DB::transaction(function () use ($a, $body) {
            $data = json_encode($body, JSON_UNESCAPED_UNICODE);
            DB::table('judge_score_drafts')->upsert([['assignment_id' => $a->id, 'data' => $data, 'saved_at' => Clock::db()]], ['assignment_id'], ['data', 'saved_at']);
            DB::table('judge_assignments')->where('id', $a->id)->where('status', 'assigned')->update(['status' => 'in_progress']);
        });
    }

    public function submit(string $me, string $code, array $b, ?string $stage = null): void
    {
        $s = [];
        foreach (Results::COLS as $k => $_) {
            $s[$k] = self::score($b[$k] ?? null, $k, true);
        }
        $err = Check::bool($b['seriousAccuracyError'] ?? false);
        $errNote = Check::optText($b['accuracyErrorNote'] ?? null, 'accuracyErrorNote', 2000);
        if ($err && mb_strlen((string) $errNote) < 10) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['accuracyErrorNote' => t('api.judging.accuracyNoteRequired')]);
        }
        $rationale = Check::text($b['rationale'] ?? null, 'rationale', Results::RATIONALE_MIN, 2000);
        $share = Check::bool($b['shareWithAuthor'] ?? false);
        $committee = Check::optText($b['committeeNote'] ?? null, 'committeeNote', 2000);
        $a = $this->writable($me, $code, $stage);
        // Hakem 1–5 ölçeğinde puanlar (Taslak 4); kayıt ve hesap 0–100 üzerinde kalır (×20).
        $s = array_map(fn ($x) => $x * 20, $s);
        $total = Results::weightedTotal($s, $this->weights($a->season_id));
        $now = Clock::db();
        $row = ['theme_fit' => $s['themeFit'], 'accuracy' => $s['accuracy'], 'literary_value' => $s['literaryValue'],
            'originality' => $s['originality'], 'reader_impact' => $s['readerImpact'], 'depth' => $s['depth'], 'plot' => $s['plot'], 'weighted_total' => $total,
            'serious_accuracy_error' => $err, 'accuracy_error_note' => $err ? $errNote : null, 'rationale' => $rationale,
            'share_with_author' => $share, 'locked_at' => $now, 'accuracy_verdict' => null, 'accuracy_verified_by' => null, 'accuracy_verified_at' => null];
        DB::transaction(function () use ($a, $row, $now, $committee) {
            $had = DB::table('judge_scores')->where('assignment_id', $a->id)->lockForUpdate()->first(['locked_at']);
            if ($had) {
                if ($had->locked_at) {
                    throw ApiError::make(409, 'locked', t('api.judging.scoreLocked'));
                }
                DB::table('judge_scores')->where('assignment_id', $a->id)->whereNull('locked_at')->update($row);
            } else {
                DB::table('judge_scores')->insert(['assignment_id' => $a->id, ...$row]);
            }
            DB::table('judge_assignments')->where('id', $a->id)
                ->update(['status' => 'submitted', 'submitted_at' => $now, 'committee_note' => $a->stage === 'final' ? $committee : null]);
            DB::table('judge_score_drafts')->where('assignment_id', $a->id)->delete();
        });
        if ($a->stage === 'preliminary' && ! $a->is_tiebreak) {
            $this->rounds->checkDivergence($a->round_id, $code, (float) $a->divergence_threshold);
        }
    }

    // ---------------------------------------------------------------- J-04
    /** @return bool çekilme koordinatör onayı bekliyor mu (puan gönderilmişse) */
    public function recuse(string $me, string $code, array $b): bool
    {
        $reason = Check::enum($b['reason'] ?? null, 'reason', self::RECUSAL_REASONS);
        $note = Check::optText($b['note'] ?? null, 'note', 1000);
        $g = $this->gate($me);
        if (! $g['signed']) {
            throw ApiError::notFound();
        }
        $a = $this->mine($me, $code);
        if ($a->round_status === 'locked') {
            throw ApiError::make(409, 'round_locked', t('api.judging.recuseLocked'));
        }
        if ($a->recusal_requested_at) {
            return true;
        }
        $submitted = $a->status === 'submitted' && $a->locked_at;
        DB::transaction(function () use ($me, $a, $submitted, $reason, $note) {
            DB::table('judge_assignments')->where('id', $a->id)->update($submitted
                ? ['recusal_reason' => $reason, 'recusal_note' => $note, 'recusal_requested_at' => Clock::db()]
                : ['status' => 'recused', 'recusal_reason' => $reason, 'recusal_note' => $note]);
            AdminBase::audit($me, 'judge', $submitted ? 'judging.recusal_request' : 'judging.recuse', 'judge_assignment', $a->id, ['new' => ['reason' => $reason]]);
            // Eser başka hakeme atanır ve koordinatörlere bildirilir
            if (! $submitted) {
                $this->rounds->replace($a->id, null);
            }
        });
        $this->base->tellCoordinators(['blindCode' => $code, 'event' => 'recusal'], "recusal:{$a->id}");

        return (bool) $submitted;
    }

    // ---------------------------------------------------------------- J-05
    public function final(string $me): array
    {
        $g = $this->gate($me);
        if (! $g['signed'] || ! $g['season']) {
            return [];
        }
        $mine = DB::table('judge_assignments as a')->join('judging_rounds as r', 'r.id', '=', 'a.round_id')
            ->join('categories as c', 'c.id', '=', 'r.category_id')->where('a.judge_account_id', $me)->whereIn('a.status', JudgingBase::ACTIVE)
            ->where('r.stage', 'final')->where('r.status', '!=', 'planned')->where('r.season_id', $g['season']->id)->distinct()
            ->get(['r.id', 'r.status', 'r.category_id', 'r.divergence_threshold', 'r.closes_at', 'c.genre_code', 'c.level_code']);
        $out = [];
        foreach ($mine as $r) {
            $all = DB::table('judge_assignments as a')->leftJoin('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('a.round_id', $r->id)
                ->whereIn('a.status', JudgingBase::ACTIVE)->orderBy('a.blind_code')
                ->get(['a.blind_code', 'a.judge_account_id', 'a.status', 's.weighted_total', 's.locked_at']);
            $prelim = DB::table('judge_assignments as a')->join('judging_rounds as pr', 'pr.id', '=', 'a.round_id')
                ->join('judge_scores as s', 's.assignment_id', '=', 'a.id')->where('pr.category_id', $r->category_id)->where('pr.stage', 'preliminary')
                ->where('a.status', 'submitted')->whereNotNull('s.locked_at')->get(['a.blind_code', 's.weighted_total']);
            $minutes = DB::table('final_minutes')->where('round_id', $r->id)->get(['account_id', 'no_award']);
            $members = $all->pluck('judge_account_id')->unique()->values()->all();
            $peds = $this->base->pedagogues($members);
            $waitingPed = Results::isChild($r->level_code)
                && $all->contains(fn ($x) => isset($peds[$x->judge_account_id]) && ! ($x->status === 'submitted' && $x->locked_at));
            $th = (float) $r->divergence_threshold;
            $items = [];
            foreach ($all->pluck('blind_code')->unique() as $code) {
                $done = $all->filter(fn ($x) => $x->blind_code === $code && $x->status === 'submitted' && $x->locked_at);
                $own = $done->firstWhere('judge_account_id', $me);
                $scores = $done->pluck('weighted_total')->map(fn ($v) => (float) $v)->all();
                $p = Results::combineJudges($prelim->where('blind_code', $code)->pluck('weighted_total')->map(fn ($v) => (float) $v)->values()->all());
                $items[] = ['blindCode' => $code, 'prelimAvg' => $p === null ? null : Results::r3($p),
                    'mine' => $own ? (float) $own->weighted_total : null,
                    // Diğer üyelerin puanı ancak kendi puanını gönderdikten sonra görünür
                    'others' => $own ? $done->filter(fn ($x) => $x->judge_account_id !== $me)->pluck('weighted_total')->map(fn ($v) => (float) $v)->values()->all() : null,
                    'bigGap' => $own && count($scores) > 1 && max($scores) - min($scores) > $th];
            }
            $out[] = ['roundId' => $r->id, 'genre' => $r->genre_code, 'level' => $r->level_code, 'status' => $r->status,
                'readOnly' => $this->closed($r->status, $r->closes_at), 'waitingPedagogue' => $waitingPed, 'divergence' => $th, 'items' => $items,
                'members' => count($members), 'approvals' => $minutes->count(), 'approvedByMe' => $minutes->contains('account_id', $me),
                'noAwardVotes' => $minutes->filter(fn ($m) => $m->no_award)->count()];
        }

        return $out;
    }

    public function minutes(string $me, string $roundId, bool $noAward): void
    {
        $roundId = AdminBase::uuid($roundId);
        $r = collect($this->final($me))->firstWhere('roundId', $roundId) ?? throw ApiError::notFound();
        if ($r['status'] !== 'open' || $r['readOnly']) {
            throw ApiError::make(409, 'round_closed', t('api.judging.minutesClosed'));
        }
        if (collect($r['items'])->contains(fn ($i) => $i['mine'] === null)) {
            throw ApiError::make(409, 'scores_missing', t('api.judging.minutesScoresMissing'));
        }
        DB::table('final_minutes')->upsert([['round_id' => $roundId, 'account_id' => $me, 'no_award' => $noAward, 'approved_at' => Clock::db()]],
            ['round_id', 'account_id'], ['no_award', 'approved_at']);
    }
}
