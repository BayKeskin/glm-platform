<?php

namespace App\Modules\Review;

use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Y-04, Y-05 yayın kurulu (board.service.ts, C4). Üç üye (ilmî danışman, edebiyatçı, pedagog) metni ve raporu görür;
 * oy ve görüş yazar. Diğer üyelerin görüşü kendi oyunu kaydettikten sonra açılır. Çoğunluk oluşunca üye kararı
 * kesinleştirir ve sonuç uygulanır: yayın öncesi gönderimde bölüm yayımlanır / düzeltmeye ya da reddedilmeye gider,
 * itirazda `AppealReviewService::applyResult` çalışır, yayındaki içerikte kaldırma uygulanır. Üç farklı görüşte
 * belirleyici üye kuralı (Varsayım, C4): ilmî konuda ilmî danışman, pedagojik konuda pedagog; diğerlerinde ihtiyatlı seçenek.
 */
class BoardService
{
    public const OPTIONS = [
        'submission' => ['publish', 'request_changes', 'reject'],
        'appeal' => ['upheld', 'overturned'],
        'content' => ['keep', 'remove'],
    ];

    public const REASONS = ['religious_dispute', 'borderline', 'repeat_violation', 'appeal', 'second_review_mismatch', 'other'];

    private const URGENT_HOURS = 24;

    public function __construct(
        private readonly ReviewBase $base,
        private readonly ReviewService $review,
        private readonly AppealReviewService $appeals,
        private readonly ContentActions $actions,
        private readonly NotifyService $notify,
    ) {}

    // ------------------------------------------------------------ yardımcılar
    private static function kindOf(object $c): string
    {
        return match ($c->subject_type) {
            'appeal' => 'appeal', 'submission' => 'submission', default => 'content'
        };
    }

    /** Dosyanın yazarı (çıkar çatışması ve kendi eserinde oy kullanma yasağı için). */
    private function authorOf(object $c): ?string
    {
        return match ($c->subject_type) {
            'submission' => DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->where('s.id', $c->subject_id)->value('w.author_account_id'),
            'appeal' => DB::table('appeals')->where('id', $c->subject_id)->value('appellant_account_id'),
            'part' => DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->where('p.id', $c->subject_id)->value('w.author_account_id'),
            'comment' => DB::table('comments')->where('id', $c->subject_id)->value('author_account_id'),
            'work' => DB::table('works')->where('id', $c->subject_id)->value('author_account_id'),
            default => null,
        };
    }

    /** Üye bu dosyada oy kullanamaz: yazarın kendisi ya da çıkar çatışması beyan ettiği biri. */
    private function excluded(object $c, string $memberId): bool
    {
        // İtirazda ilk kararı (ya da yaptırımı) veren kişi kurul üyesi olsa da itirazı oylayamaz (C5).
        if ($c->subject_type === 'appeal' && DB::table('appeals')->where('id', $c->subject_id)->value('original_decider_id') === $memberId) {
            return true;
        }
        $author = $this->authorOf($c);
        if (! $author) {
            return false;
        }

        return $author === $memberId || DB::table('conflict_declarations')->where('declarer_account_id', $memberId)
            ->where('subject_account_id', $author)->where('reason', '!=', 'none')->exists();
    }

    private function members(): Collection
    {
        $now = Clock::db();

        return DB::table('staff_roles')->join('accounts', 'accounts.id', '=', 'staff_roles.account_id')
            ->where('staff_roles.role', 'board_member')->whereNull('staff_roles.revoked_at')->where('accounts.status', 'active')
            ->where(fn ($q) => $q->whereNull('staff_roles.valid_until')->orWhere('staff_roles.valid_until', '>', $now))
            ->get(['staff_roles.account_id', 'staff_roles.specialties'])
            ->unique('account_id')->values()
            ->map(function ($m) {
                $m->specialties = is_string($m->specialties) ? (json_decode($m->specialties, true) ?: []) : (array) ($m->specialties ?? []);

                return $m;
            });
    }

    private function load(string $caseId): object
    {
        $c = Secrets::isUuid($caseId) ? DB::table('board_cases')->where('id', $caseId)->first() : null;

        return $c ?? throw ApiError::notFound();
    }

    /** Oy durumu: çekilenler dışarıda, çoğunluk ve belirleyici üye kuralı. */
    private function tally(object $c): array
    {
        $votes = DB::table('board_votes')->where('case_id', $c->id)->orderBy('voted_at')
            ->get(['member_account_id', 'vote', 'note', 'guide_example', 'guide_text', 'sanction_proposal']);
        $members = $this->members();
        $recused = $votes->where('vote', 'recused')->pluck('member_account_id')->all();
        $eligible = $members->filter(fn ($m) => ! in_array($m->account_id, $recused, true) && ! $this->excluded($c, $m->account_id))->values();
        $ids = $eligible->pluck('account_id')->all();
        $cast = $votes->filter(fn ($v) => $v->vote !== 'recused' && in_array($v->member_account_id, $ids, true))->values();
        $kind = self::kindOf($c);
        $counts = [];
        foreach ($cast as $v) {
            $counts[$v->vote] = ($counts[$v->vote] ?? 0) + 1;
        }
        $needed = max(1, intdiv($eligible->count(), 2) + 1);
        $leading = null;
        $tiebreak = null;
        foreach ($counts as $k => $n) {
            if ($n >= $needed) {
                $leading = $k;
            }
        }
        if (! $leading && $eligible->isNotEmpty() && $cast->count() === $eligible->count()) {
            // Çoğunluk yok ve herkes oy verdi: belirleyici üye kuralı
            $spec = null;
            if ($c->reason === 'religious_dispute') {
                $spec = 'theology';
            } elseif ($c->submission_id || $c->subject_type === 'submission') {
                if (DB::table('submissions')->where('id', $c->submission_id ?? $c->subject_id)->value('required_specialty') === 'pedagogy') {
                    $spec = 'pedagogy';
                }
            }
            $decider = $spec ? $cast->first(fn ($v) => in_array($spec, $eligible->firstWhere('account_id', $v->member_account_id)?->specialties ?? [], true)) : null;
            if ($decider) {
                [$leading, $tiebreak] = [$decider->vote, $spec];
            } else {
                $leading = match ($kind) {
                    'submission' => 'request_changes', 'appeal' => 'upheld', default => 'keep'
                };
                $tiebreak = 'default';
            }
        }

        return compact('votes', 'recused', 'eligible', 'cast', 'needed', 'leading', 'tiebreak', 'counts', 'kind');
    }

    private function subjectTitle(object $c): string
    {
        switch ($c->subject_type) {
            case 'submission':
                $r = DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                    ->where('s.id', $c->subject_id)->first(['w.title', 'p.part_no']);

                return $r ? "{$r->title} · {$r->part_no}" : '';
            case 'appeal':
                $a = DB::table('appeals')->where('id', $c->subject_id)->first(['subject_type', 'subject_id']);
                if (! $a) {
                    return '';
                }
                if ($a->subject_type === 'sanction') {
                    return t('panel.board.appealSanction');
                }
                $r = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
                    ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                    ->where('d.id', $a->subject_id)->first(['w.title', 'p.part_no']);

                return $r ? t('panel.board.appealOf', ['title' => "{$r->title} · {$r->part_no}"]) : t('panel.board.appeal');
            case 'part':
                $r = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->where('p.id', $c->subject_id)->first(['w.title', 'p.part_no']);

                return $r ? "{$r->title} · {$r->part_no}" : '';
            case 'comment':
                $r = DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                    ->where('c.id', $c->subject_id)->first(['w.title', 'p.part_no']);

                return $r ? t('panel.board.commentOf', ['title' => "{$r->title} · {$r->part_no}"]) : t('panel.board.comment');
            default:
                return (string) DB::table('works')->where('id', $c->subject_id)->value('title');
        }
    }

    /** Görev: oy kullanan board_member; koordinatör ve Üstad yalnızca izler. */
    private function role(string $me): bool
    {
        return ($this->base->need($me, 'board_member', 'coordinator', 'ustad')['has'])('board_member');
    }

    private function hidden(object $c, array $t, string $me, bool $canVote): bool
    {
        // Çekilen üyeye (ve çıkar çatışmasındaki üyeye) dosya görünmez; izleyen görevliye de kendi dosyası görünmez
        return $canVote ? (in_array($me, $t['recused'], true) || $this->excluded($c, $me)) : $this->authorOf($c) === $me;
    }

    private static function dueAt(object $c): ?\DateTimeImmutable
    {
        return $c->is_urgent ? Clock::parse($c->opened_at)->modify('+'.self::URGENT_HOURS.' hours') : null;
    }

    // ------------------------------------------------------------ Y-04
    public function list(string $me, array $q = []): array
    {
        $canVote = $this->role($me);
        $reason = in_array($q['reason'] ?? null, self::REASONS, true) ? $q['reason'] : null;
        $status = in_array($q['status'] ?? null, ['open', 'decided'], true) ? $q['status'] : null;
        $rows = DB::table('board_cases')->when($reason, fn ($b) => $b->where('reason', $reason))
            ->when($status, fn ($b) => $b->where('status', $status))->orderByDesc('is_urgent')->orderBy('opened_at')->get();
        $open = [];
        $archive = [];
        foreach ($rows as $c) {
            $t = $this->tally($c);
            if ($this->hidden($c, $t, $me, $canVote)) {
                continue;
            }
            $item = ['caseId' => $c->id, 'kind' => $t['kind'], 'reason' => $c->reason, 'urgent' => (bool) $c->is_urgent,
                'subject' => $this->subjectTitle($c), 'openedAt' => Clock::parse($c->opened_at), 'dueAt' => self::dueAt($c),
                'status' => $c->status, 'outcome' => $c->outcome, 'decidedAt' => Clock::parse($c->decided_at),
                'votesCast' => $t['cast']->count(), 'votesNeeded' => $t['needed'],
                'mineVoted' => $t['votes']->contains('member_account_id', $me),
                // Oylar bir sonuca ulaştı mı: oyunu veren üye kararı kesinleştirebilir (Y-05 canFinalize).
                'decidable' => $t['leading'] !== null];
            if ($c->status === 'open') {
                $open[] = $item;
            } else {
                $archive[] = $item;
            }
        }
        usort($archive, fn ($a, $b) => $b['decidedAt'] <=> $a['decidedAt']);

        return ['canVote' => $canVote, 'open' => $open, 'archive' => array_slice($archive, 0, 50)];
    }

    // ------------------------------------------------------------ Y-05
    public function get(string $me, string $caseId): array
    {
        $canVote = $this->role($me);
        $c = $this->load($caseId);
        $t = $this->tally($c);
        if ($this->hidden($c, $t, $me, $canVote)) {
            throw ApiError::notFound();
        }
        $mineVote = $t['votes']->firstWhere('member_account_id', $me);
        $revealed = ! $canVote || $mineVote !== null || $c->status === 'decided';
        $names = DB::table('profiles')->whereIn('account_id', $t['votes']->pluck('member_account_id')->push($me)->all())->pluck('pen_name', 'account_id');
        $op = fn ($v) => ['member' => $v->member_account_id === $me ? t('panel.board.me') : ($names[$v->member_account_id] ?? t('panel.board.member')),
            'vote' => $v->vote === 'recused' ? null : $v->vote, 'recused' => $v->vote === 'recused', 'opinion' => $v->note,
            'guideExample' => (bool) $v->guide_example, 'guideText' => $v->guide_text, 'sanctionProposal' => $v->sanction_proposal,
            'mine' => $v->member_account_id === $me];
        $ctx = $this->context($c);
        $guide = DB::table('publishing_guide_entries')->where('language_code', 'tr')->where('effective_from', '<=', Clock::db())
            ->orderBy('code')->orderByDesc('version')->get(['code', 'title'])->unique('code')
            ->map(fn ($g) => ['code' => $g->code, 'title' => $g->title])->values()->all();
        $similar = DB::table('board_cases')->where('status', 'decided')->where('reason', $c->reason)->where('id', '!=', $c->id)
            ->whereNotNull('outcome')->orderByDesc('decided_at')->limit(5)->get(['id', 'subject_type', 'subject_id', 'outcome', 'decided_at'])
            ->map(fn ($s) => ['caseId' => $s->id, 'subject' => $this->subjectTitle($s), 'outcome' => $s->outcome,
                'decidedAt' => Clock::parse($s->decided_at)])->all();

        return [...$ctx, 'caseId' => $c->id, 'kind' => $t['kind'], 'reason' => $c->reason, 'urgent' => (bool) $c->is_urgent,
            'dueAt' => self::dueAt($c), 'status' => $c->status, 'outcome' => $c->outcome, 'decidedAt' => Clock::parse($c->decided_at),
            'openingNote' => $c->outcome_note, 'subject' => $this->subjectTitle($c), 'options' => self::OPTIONS[$t['kind']],
            'canVote' => $canVote && $c->status === 'open' && $mineVote === null,
            'opinions' => $revealed ? $t['votes']->map($op)->all() : null, 'mine' => $mineVote ? $op($mineVote) : null,
            'tally' => collect($t['counts'])->map(fn ($n, $k) => ['choice' => $k, 'count' => $n])->values()->all(),
            'eligible' => $t['eligible']->count(), 'needed' => $t['needed'],
            'canFinalize' => $canVote && $c->status === 'open' && $mineVote !== null && $mineVote->vote !== 'recused' && $t['leading'] !== null,
            'tiebreak' => $t['tiebreak'], 'leading' => $t['leading'], 'guide' => $guide, 'similar' => $similar];
    }

    /** Dosyanın içeriği: metin, rapor, editörün kararı, itiraz gerekçesi, şikâyetler. */
    private function context(object $c): array
    {
        $empty = ['penName' => null, 'level' => null, 'text' => null, 'report' => null, 'editor' => null, 'appeal' => null, 'reports' => []];
        $decisionCtx = function (string $submissionId) {
            $s = DB::table('submissions as s')->join('part_revisions as r', 'r.id', '=', 's.revision_id')
                ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->join('profiles as pr', 'pr.account_id', '=', 'w.author_account_id')->where('s.id', $submissionId)
                ->first(['s.revision_id', 'r.body_text', 'w.level_code', 'pr.pen_name']);
            if (! $s) {
                return [];
            }
            $d = DB::table('review_decisions')->where('submission_id', $submissionId)->orderByDesc('created_at')
                ->first(['outcome', 'reason_code', 'note_to_author', 'internal_note', 'created_at']);

            return ['penName' => $s->pen_name, 'level' => $s->level_code, 'text' => $s->body_text,
                'report' => $this->review->reportOf($submissionId, $s->revision_id),
                'editor' => $d ? ['outcome' => $d->outcome, 'reasonCode' => $d->reason_code, 'noteToAuthor' => $d->note_to_author,
                    'boardNote' => $d->internal_note, 'decidedAt' => Clock::parse($d->created_at)] : null];
        };
        if ($c->subject_type === 'submission') {
            return [...$empty, ...$decisionCtx($c->subject_id)];
        }
        if ($c->subject_type === 'appeal') {
            $a = DB::table('appeals')->where('id', $c->subject_id)->first();
            if (! $a) {
                return $empty;
            }
            $base = [...$empty, 'appeal' => ['grounds' => $a->grounds, 'extra' => $a->extra]];
            if ($a->subject_type !== 'review_decision') {
                return $base;
            }
            $sid = DB::table('review_decisions')->where('id', $a->subject_id)->value('submission_id');

            return [...$base, ...($sid ? $decisionCtx($sid) : [])];
        }
        // Yayındaki içerik: şikâyetler ve içeriğin metni
        $out = [...$empty, 'reports' => DB::table('reports')->where('subject_type', $c->subject_type)->where('subject_id', $c->subject_id)
            ->orderBy('created_at')->get(['reason', 'detail'])->map(fn ($r) => ['reason' => $r->reason, 'detail' => $r->detail])->all()];
        if ($c->subject_type === 'part') {
            $p = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->join('profiles as pr', 'pr.account_id', '=', 'w.author_account_id')
                ->join('part_revisions as r', 'r.id', '=', 'p.published_revision_id')->where('p.id', $c->subject_id)
                ->first(['r.body_text', 'w.level_code', 'pr.pen_name']);
            if ($p) {
                return [...$out, 'text' => $p->body_text, 'level' => $p->level_code, 'penName' => $p->pen_name];
            }
        }
        if ($c->subject_type === 'comment') {
            $m = DB::table('comments')->where('id', $c->subject_id)->first(['liked_aspect', 'improvable_aspect', 'reply_body']);
            if ($m) {
                return [...$out, 'text' => implode("\n\n", array_filter([$m->liked_aspect, $m->improvable_aspect, $m->reply_body]))];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ oy, çekilme, kesinleştirme
    private function member(string $me, string $caseId): object
    {
        $this->base->need($me, 'board_member');
        $c = $this->load($caseId);
        if ($c->status !== 'open') {
            throw ApiError::make(409, 'case_closed', t('api.board.caseClosed'));
        }
        if ($this->excluded($c, $me)) {
            throw ApiError::notFound();
        }

        return $c;
    }

    /** @param array{vote?:string, opinion?:string, guideExample?:bool, guideText?:?string, sanctionProposal?:?string} $b */
    public function vote(string $me, string $caseId, array $b): void
    {
        $c = $this->member($me, $caseId);
        $vote = (string) ($b['vote'] ?? '');
        $opinion = trim((string) ($b['opinion'] ?? ''));
        $guideExample = (bool) ($b['guideExample'] ?? false);
        $guideText = trim((string) ($b['guideText'] ?? ''));
        $sanction = trim((string) ($b['sanctionProposal'] ?? ''));
        $f = [];
        if (! in_array($vote, self::OPTIONS[self::kindOf($c)], true)) {
            throw ApiError::make(422, 'bad_vote', t('api.board.badVote'), ['vote' => t('api.board.badVoteField')]);
        }
        if (mb_strlen($opinion) < 3 || mb_strlen($opinion) > 2000) {
            $f['opinion'] = t('api.board.opinionField');
        }
        if (mb_strlen($guideText) > 4000) {
            $f['guideText'] = t('api.board.guideTextField');
        }
        if (mb_strlen($sanction) > 1000) {
            $f['sanctionProposal'] = t('api.board.sanctionField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.board.voteInvalid'), $f);
        }
        try {
            DB::table('board_votes')->insert(['case_id' => $c->id, 'member_account_id' => $me, 'vote' => $vote, 'note' => $opinion,
                'guide_example' => $guideExample, 'guide_text' => $guideExample && $guideText !== '' ? $guideText : null,
                'sanction_proposal' => $sanction === '' ? null : $sanction, 'voted_at' => Clock::db()]);
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'already_voted', t('api.board.alreadyVoted'));
        }
    }

    public function recuse(string $me, string $caseId, string $reason): void
    {
        $c = $this->member($me, $caseId);
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw ApiError::make(422, 'validation', t('api.board.recuseReason'), ['reason' => t('api.board.recuseReasonField')]);
        }
        try {
            DB::transaction(function () use ($c, $me, $reason) {
                DB::table('board_votes')->insert(['case_id' => $c->id, 'member_account_id' => $me, 'vote' => 'recused', 'note' => $reason,
                    'voted_at' => Clock::db()]);
                ContentActions::audit($me, 'board.recuse', 'board_case', $c->id, $reason, 'board_member');
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'already_voted', t('api.board.recuseAfterVote'));
        }
    }

    /** @return array{outcome:string} */
    public function finalize(string $me, string $caseId, ?string $noteToAuthor, ?string $reasonCode): array
    {
        $this->member($me, $caseId);
        $note = trim((string) $noteToAuthor);
        $reasonCode = trim((string) $reasonCode) ?: null;
        if (mb_strlen($note) > 2000 || ($reasonCode !== null && mb_strlen($reasonCode) > 60)) {
            throw ApiError::make(422, 'validation', t('api.board.noteTooLong'), ['noteToAuthor' => t('api.board.noteTooLong')]);
        }
        $done = DB::transaction(function () use ($me, $caseId, $note, $reasonCode) {
            $locked = DB::table('board_cases')->where('id', $caseId)->lockForUpdate()->value('status');
            if ($locked !== 'open') {
                throw ApiError::make(409, 'case_closed', t('api.board.closedByOther'));
            }
            $c = $this->load($caseId);
            $t = $this->tally($c);
            if (! $t['votes']->contains(fn ($v) => $v->member_account_id === $me && $v->vote !== 'recused')) {
                throw ApiError::make(409, 'vote_first', t('api.board.voteFirst'));
            }
            if (! $t['leading']) {
                throw ApiError::make(409, 'no_majority', t('api.board.noMajority'));
            }
            $outcome = $t['leading'];
            if (in_array($outcome, ['request_changes', 'reject', 'overturned', 'remove'], true) && mb_strlen($note) < 3) {
                throw ApiError::make(422, 'note_required', t('api.board.noteRequired'), ['noteToAuthor' => t('api.board.noteRequiredField')]);
            }
            $now = Clock::now();
            $after = $this->apply($c, $outcome, $note, $reasonCode, $me, $now);
            $guide = $t['votes']->first(fn ($v) => $v->guide_example && $v->guide_text);
            DB::table('board_cases')->where('id', $caseId)->update(['status' => 'decided', 'decided_at' => Clock::db($now), 'decided_by' => $me,
                'outcome' => $outcome, 'outcome_note' => $note === '' ? null : $note,
                'guide_update_needed' => $t['votes']->contains(fn ($v) => (bool) $v->guide_example), 'guide_text' => $guide?->guide_text]);
            ContentActions::audit($me, 'board.decide', 'board_case', $caseId, $note === '' ? null : $note, 'board_member',
                ['outcome' => $outcome, 'tiebreak' => $t['tiebreak']]);

            return ['outcome' => $outcome, 'after' => $after];
        });
        ($done['after'])();

        return ['outcome' => $done['outcome']];
    }

    /** Sonucu uygular; bildirimler işlem bittikten sonra çalışan geri çağrıdadır. */
    private function apply(object $c, string $outcome, string $note, ?string $reasonCode, string $me, \DateTimeImmutable $now): \Closure
    {
        if ($c->subject_type === 'submission') {
            $pre = DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->where('s.id', $c->subject_id)->lockForUpdate()
                ->first(['s.id', 's.kind', 's.status', 's.revision_id', 's.part_id', 'p.part_no', 'p.is_final', 'w.id as work_id', 'w.title',
                    'w.season_id', 'w.author_account_id']);
            if ($pre->status !== 'at_board') {
                throw ApiError::make(409, 'not_at_board', t('api.board.notAtBoard'));
            }
            if ($outcome === 'publish' && $pre->part_no > 1
                && DB::table('work_parts')->where('work_id', $pre->work_id)->where('part_no', $pre->part_no - 1)->value('status') !== 'published') {
                throw ApiError::make(409, 'previous_not_published', t('api.review.previousNotPublished'));
            }
            DB::table('review_decisions')->insert(['id' => Secrets::uuid(), 'submission_id' => $pre->id, 'decided_by' => $me, 'decider_kind' => 'board',
                'outcome' => $outcome, 'reason_code' => $reasonCode, 'note_to_author' => $outcome === 'publish' ? null : $note,
                'created_at' => Clock::db($now)]);
            DB::table('submissions')->where('id', $pre->id)->update(['status' => 'decided', 'decided_at' => Clock::db($now)]);
            $applied = $this->review->applyToPart($pre, (object) ['id' => $pre->part_id, 'is_final' => (bool) $pre->is_final], $outcome, null, $now);

            return function () use ($pre, $outcome, $applied) {
                $this->notify->notifyDecision($pre->author_account_id, $outcome === 'request_changes' ? 'changes_requested' : 'decision',
                    ['workId' => $pre->work_id, 'partNo' => (int) $pre->part_no, 'workTitle' => $pre->title, 'outcome' => $outcome],
                    "decision:{$pre->id}:board");
                if ($applied['publishedPartId']) {
                    $this->notify->notifyNewPart($applied['publishedPartId']);
                }
                if ($applied['completedWork']) {
                    $this->notify->closeFollows($applied['completedWork']['id'], $applied['completedWork']['title'], 'completed');
                }
            };
        }
        if ($c->subject_type === 'appeal') {
            $a = DB::table('appeals')->where('id', $c->subject_id)->lockForUpdate()->first();
            if (! in_array($a->status, AppealReviewService::OPEN, true)) {
                throw ApiError::make(409, 'case_closed', t('api.board.appealClosed'));
            }
            $result = $outcome === 'overturned' ? 'overturned' : 'upheld';
            $this->appeals->applyResult($a, $result, $note !== '' ? $note : t('api.board.upheldNote'), null);

            return fn () => $this->appeals->afterResult($a->id, $result);
        }
        // Yayındaki içerik
        $removal = null;
        if ($outcome === 'remove') {
            match ($c->subject_type) {
                'part' => $removal = $this->actions->unpublishPart($c->subject_id, $note, $me),
                'comment' => $this->actions->removeComment($c->subject_id, $note, $me),
                'work' => $this->actions->removeWork($c->subject_id, $note, $me),
                default => null,
            };
        }
        DB::table('reports')->where('subject_type', $c->subject_type)->where('subject_id', $c->subject_id)->whereIn('status', ['open', 'reviewing'])
            ->update(['status' => $outcome === 'remove' ? 'actioned' : 'dismissed', 'outcome' => $outcome === 'remove' ? 'removed' : 'dismissed',
                'handled_by' => $me, 'handled_at' => Clock::db($now), 'resolution_note' => $note !== '' ? $note : t('api.board.keptNote')]);

        return $removal ? fn () => $this->actions->notifyRemoval($removal, 'decision', "removal:{$c->id}") : fn () => null;
    }
}
