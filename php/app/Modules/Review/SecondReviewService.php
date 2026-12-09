<?php

namespace App\Modules\Review;

use App\Modules\Community\Phase2Rules;
use App\Modules\Works\StudioRules;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Y-09 ikinci inceleme (C8, second-review.service.ts). Her hafta editör kararlarının bir yüzdesi örneklenir; ikinci
 * editör ilk kararı görmeden kendi kararını verir, kayıttan sonra karşılaştırma açılır. Kararlar farklıysa kurul
 * dosyası açılır: yayımlanmış bölümde içerik dosyası, yayımlanmamışta gönderim kurula döner. Koordinatör editör
 * başına uyuşmazlığı görür.
 */
class SecondReviewService
{
    public const OUTCOMES = ['publish', 'request_changes', 'reject'];

    public function __construct(private readonly ReviewBase $base, private readonly ReviewService $review) {}

    /** İlk kararın ikinci incelemedeki karşılığı: düzey değişikliğiyle yayın da "yayınla"dır. */
    public static function asSecond(string $o): ?string
    {
        return match ($o) {
            'publish', 'change_level' => 'publish',
            'request_changes', 'reject' => $o,
            default => null,
        };
    }

    /**
     * Ağırlıklı örneklem (yerine koymadan): her kararın anahtarı u^(1/w); en büyük n anahtar seçilir.
     *
     * @param  list<array{item:mixed, weight:float|int}>  $items
     */
    public static function weightedSample(array $items, int $n, ?\Closure $rnd = null): array
    {
        $rnd ??= fn () => mt_rand() / mt_getrandmax();
        $keyed = array_map(fn ($x) => ['item' => $x['item'], 'key' => $rnd() ** (1 / max($x['weight'], 0.0001))], $items);
        usort($keyed, fn ($a, $b) => $b['key'] <=> $a['key']);

        return array_map(fn ($x) => $x['item'], array_slice($keyed, 0, $n));
    }

    private function week(DateTimeImmutable $now): string
    {
        $tz = DB::table('programs')->where('slug', config('qlm.default_program'))->value('timezone') ?? 'Europe/Istanbul';

        return StudioRules::weekStart(StudioRules::dayIn($tz, $now));
    }

    /** Zamanlanmış görev: bu haftanın örneklemi alınmadıysa alır. */
    public function sampleIfDue(?DateTimeImmutable $now = null): int
    {
        $now ??= Clock::now();
        if (DB::table('second_reviews')->where('origin', 'weekly')->where('sample_week', $this->week($now))->exists()) {
            return 0;
        }

        return $this->sampleWeek($now);
    }

    public function sampleNow(string $me): int
    {
        $this->base->need($me, 'coordinator');

        return $this->sampleWeek(Clock::now());
    }

    /** Son yedi günün editör kararlarından örneklem (daha önce örneklenmemiş olanlar). */
    public function sampleWeek(DateTimeImmutable $now, ?\Closure $rnd = null): int
    {
        $sid = $this->base->season()['id'];
        $rules = Phase2Rules::of($sid ? DB::table('seasons')->where('id', $sid)->value('rules') : null);
        $week = $this->week($now);
        $rows = DB::table('review_decisions as d')->leftJoin('second_reviews as r', 'r.decision_id', '=', 'd.id')
            ->where('d.decider_kind', 'editor')->whereIn('d.outcome', ['publish', 'change_level', 'request_changes', 'reject'])
            ->where('d.created_at', '>', Clock::db($now->modify('-7 days')))->whereNull('r.id')
            ->select(['d.id', 'd.read_seconds'])
            ->selectRaw("(SELECT MIN(valid_from) FROM staff_roles s WHERE s.account_id = d.decided_by AND s.role = 'editor') AS editor_since")
            ->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        $n = max(1, (int) ceil($rows->count() * $rules['secondReviewPct'] / 100));
        $newDays = (float) $rules['secondReviewNewEditorDays'];
        $pick = self::weightedSample($rows->map(fn ($r) => ['item' => $r->id, 'weight' => 1
            + ($r->read_seconds !== null && $r->read_seconds < $rules['secondReviewShortReadSeconds'] ? 2 : 0)
            + ($r->editor_since && ($now->getTimestamp() - Clock::parse($r->editor_since)->getTimestamp()) < $newDays * 86400 ? 2 : 0)])->all(), $n, $rnd);
        DB::table('second_reviews')->insertOrIgnore(array_map(fn ($id) => ['id' => Secrets::uuid(), 'decision_id' => $id, 'origin' => 'weekly',
            'sample_week' => $week, 'sampled_at' => Clock::db($now)], $pick));

        return count($pick);
    }

    private function rows()
    {
        return DB::table('second_reviews as r')->join('review_decisions as d', 'd.id', '=', 'r.decision_id')
            ->join('submissions as s', 's.id', '=', 'd.submission_id')->join('part_revisions as v', 'v.id', '=', 's.revision_id')
            ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->select(['r.id', 'r.origin', 'r.sampled_at', 'r.reviewer_account_id', 'r.second_outcome', 'r.note', 'r.agrees', 'r.reviewed_at',
                'r.board_case_id', 'd.id as decision_id', 'd.outcome as first_outcome', 'd.note_to_author as first_note', 'd.decided_by',
                's.id as submission_id', 's.revision_id', 's.part_id', 's.status as submission_status', 'v.body', 'p.part_no',
                'p.status as part_status', 'w.title', 'w.genre_code', 'w.level_code', 'w.author_account_id', 'w.section']);
    }

    /**
     * Çıkar çatışması (C8): ikinci inceleyen ilk kararı veren ya da yazar olamaz; yazarla çatışma beyan ettiyse de alamaz.
     * Küçük Kalemler ikinci incelemesi pedagoji uzmanı editöre kalır (B9).
     */
    private function limits(string $me): array
    {
        return [
            'pedagogue' => $this->base->roles($me)->contains(fn ($r) => $r->role === 'editor' && in_array('pedagogy', $r->specialties, true)),
            'conflicted' => DB::table('conflict_declarations')->where('declarer_account_id', $me)->where('reason', '!=', 'none')
                ->whereNotNull('subject_account_id')->pluck('subject_account_id')->all(),
        ];
    }

    public function page(string $me, ?string $id = null): array
    {
        $has = $this->base->need($me, 'editor', 'coordinator')['has'];
        $editor = $has('editor');
        $open = [];
        if ($editor) {
            $lim = $this->limits($me);
            $q = $this->rows()->whereNull('r.reviewed_at')->where('d.decided_by', '!=', $me)->where('w.author_account_id', '!=', $me)
                ->where(fn ($q) => $q->whereNull('r.reviewer_account_id')->orWhere('r.reviewer_account_id', $me))
                ->orderBy('r.sampled_at')->limit(100);
            if ($lim['conflicted']) {
                $q->whereNotIn('w.author_account_id', $lim['conflicted']);
            }
            if (! $lim['pedagogue']) {
                $q->where('w.section', '!=', 'little_pens');
            }
            $open = $q->get();
        }
        $current = null;
        if ($id !== null && $editor) {
            $r = $this->claim($me, $id);
            $mine = $r->reviewer_account_id === $me && $r->reviewed_at !== null;
            $current = ['id' => $r->id, 'workTitle' => $r->title, 'partNo' => (int) $r->part_no, 'genre' => $r->genre_code, 'level' => $r->level_code,
                'text' => json_decode($r->body, true) ?: [], 'report' => $this->review->reportOf($r->submission_id, $r->revision_id),
                // İlk karar yalnızca kendi kararı kaydedildikten sonra görünür.
                'result' => $mine ? ['mine' => $r->second_outcome, 'myNote' => $r->note, 'first' => self::asSecond($r->first_outcome) ?? $r->first_outcome,
                    'firstNote' => $r->first_note, 'agrees' => (bool) $r->agrees, 'boardCaseOpened' => $r->board_case_id !== null] : null];
        }
        $editors = null;
        if ($has('coordinator')) {
            $editors = DB::table('second_reviews as r')->join('review_decisions as d', 'd.id', '=', 'r.decision_id')
                ->join('profiles as p', 'p.account_id', '=', 'd.decided_by')->whereNotNull('r.reviewed_at')
                ->groupBy('p.pen_name')->orderBy('p.pen_name')
                ->selectRaw('p.pen_name, COUNT(*) AS n, SUM(CASE WHEN r.agrees = 0 THEN 1 ELSE 0 END) AS bad')->get()
                ->map(fn ($r) => ['penName' => $r->pen_name, 'reviewed' => (int) $r->n, 'disagreements' => (int) $r->bad])->all();
        }

        return ['items' => collect($open)->map(fn ($r) => ['id' => $r->id, 'workTitle' => $r->title, 'partNo' => (int) $r->part_no,
            'origin' => $r->origin, 'sampledAt' => Clock::parse($r->sampled_at), 'mine' => $r->reviewer_account_id === $me])->all(),
            'current' => $current, 'editors' => $editors];
    }

    /** İncelemeyi üstlenir; ilk karar veren ve yazar alamaz. Başkası üstlendiyse 404. */
    private function claim(string $me, string $id): object
    {
        if (! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }
        $r = $this->rows()->where('r.id', $id)->first();
        if (! $r || $r->decided_by === $me || $r->author_account_id === $me) {
            throw ApiError::notFound();
        }
        $lim = $this->limits($me);
        if (in_array($r->author_account_id, $lim['conflicted'], true)) {
            throw ApiError::make(403, 'conflict_of_interest', t('api.second.conflict'));
        }
        if ($r->section === 'little_pens' && ! $lim['pedagogue']) {
            throw ApiError::make(403, 'pedagogy_required', t('api.second.pedagogy'));
        }
        if ($r->reviewer_account_id && $r->reviewer_account_id !== $me) {
            throw ApiError::notFound();
        }
        if (! $r->reviewer_account_id) {
            if (! DB::table('second_reviews')->where('id', $r->id)->whereNull('reviewer_account_id')->update(['reviewer_account_id' => $me])) {
                throw ApiError::notFound();
            }
            $r->reviewer_account_id = $me;
        }

        return $r;
    }

    /** Gövde: outcome (publish|request_changes|reject), note (isteğe bağlı, en çok 2000). */
    public function save(string $me, string $id, array $b): void
    {
        $this->base->need($me, 'editor');
        $outcome = (string) ($b['outcome'] ?? '');
        $note = trim((string) ($b['note'] ?? ''));
        if (! in_array($outcome, self::OUTCOMES, true)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['outcome' => t('api.admin.fieldChoice')]);
        }
        if (mb_strlen($note) > 2000) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['note' => t('api.second.noteField')]);
        }
        $note = $note !== '' ? $note : null;
        $r = $this->claim($me, $id);
        if ($r->reviewed_at) {
            throw ApiError::make(409, 'already_reviewed', t('api.second.already'));
        }
        $first = self::asSecond($r->first_outcome);
        $agrees = $first === $outcome;
        DB::transaction(function () use ($me, $r, $outcome, $note, $first, $agrees) {
            $n = DB::table('second_reviews')->where('id', $r->id)->whereNull('reviewed_at')
                ->update(['second_outcome' => $outcome, 'note' => $note, 'agrees' => $agrees, 'reviewed_at' => Clock::db()]);
            if (! $n) {
                throw ApiError::make(409, 'already_reviewed', t('api.second.alreadyRefresh'));
            }
            if ($agrees) {
                return;
            }
            $caseNote = trim(t('api.second.caseNote', ['first' => $r->first_outcome, 'second' => $outcome]).' '.($note ?? ''));
            $caseId = null;
            $newCase = fn (string $type, string $subject) => tap(Secrets::uuid(), fn ($cid) => DB::table('board_cases')->insert(['id' => $cid,
                'submission_id' => $r->submission_id, 'subject_type' => $type, 'subject_id' => $subject, 'reason' => 'second_review_mismatch',
                'opened_by' => $me, 'outcome_note' => $caseNote, 'opened_at' => Clock::db()]));
            if ($first === 'publish' && $r->part_status === 'published') {
                // Yayındaki bölüm: kurul kaldırır ya da yerinde bırakır.
                $caseId = DB::table('board_cases')->where('subject_type', 'part')->where('subject_id', $r->part_id)->where('status', 'open')->value('id')
                    ?? $newCase('part', $r->part_id);
            } elseif ($first !== 'publish') {
                // Yayımlanmamış gönderim: bölüm o gönderimde duruyorsa kurula döner. Kurul yayımlarsa ilk gönderim saati geçerlidir.
                $sub = DB::table('submissions')->where('id', $r->submission_id)->lockForUpdate()->first(['status', 'submitted_at']);
                $part = DB::table('work_parts')->where('id', $r->part_id)->lockForUpdate()->value('status');
                $newer = DB::table('submissions')->where('part_id', $r->part_id)->where('submitted_at', '>', $sub->submitted_at)->exists();
                if (! $newer && $sub->status === 'decided' && in_array($part, ['changes_requested', 'rejected'], true)) {
                    DB::table('submissions')->where('id', $r->submission_id)->update(['status' => 'at_board']);
                    DB::table('work_parts')->where('id', $r->part_id)->update(['status' => 'at_board']);
                    $caseId = $newCase('submission', $r->submission_id);
                }
            }
            if ($caseId) {
                DB::table('second_reviews')->where('id', $r->id)->update(['board_case_id' => $caseId]);
            }
        });
    }
}
