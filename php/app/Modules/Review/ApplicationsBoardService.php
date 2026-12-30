<?php

namespace App\Modules\Review;

use App\Modules\Admin\AdminBase;
use App\Modules\Community\Phase2Rules;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Works\ApplicationsService;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Y-13 başvuru değerlendirme (B10, B11, applications-board.service.ts). Yazarlar Bölümü başvurularına başvuru kurulu
 * bakar; Usta terfisine kurul ya da o dalın Üstad'ı. Üye kendi başvurusunu göremez; başvuranla çıkar çatışması beyan
 * eden üye görmez. Diğer üyelerin görüşü, üye kendi görüşünü yazdıktan sonra açılır. Aynı yöndeki görüşler eşiğe
 * (`application_quorum`) ulaşınca karar kesinleşir: kabulde basamak verilir, retta gerekçe başvurana gider.
 * Süperadmin bütün başvuruları görür; kurul oyu kapsamında olmadığı için kurul başvurularını yalnızca izler.
 */
class ApplicationsBoardService
{
    public function __construct(private readonly ReviewBase $base, private readonly NotifyService $notify) {}

    /** Üyenin görüş yazabileceği dallar ve basamaklar. Kurulda da Üstad da değilse 403. */
    private function canVote(string $me): \Closure
    {
        $board = $this->base->roles($me)->contains('role', 'applications_board');
        $ustad = $this->base->roles($me)->contains('role', 'ustad')
            ? DB::table('staff_roles')->where('account_id', $me)->where('role', 'ustad')->whereNull('revoked_at')->pluck('craft_code')->all() : [];
        // Süperadmin Üstad yetkisini dal kapsamı olmadan taşır.
        if ($this->base->roles($me)->contains('role', 'superadmin')) {
            $ustad[] = null;
        }
        if (! $board && ! $ustad) {
            throw ApiError::make(403, 'forbidden', t('api.board.applicationsOnly'));
        }

        // Üstad yalnızca Usta terfisine, kendi dalında (dal kapsamı boşsa bütün dallarda) bakar.
        return fn (string $craft, string $target) => $board || ($target === 'master' && (in_array(null, $ustad, true) || in_array($craft, $ustad, true)));
    }

    /** Üyenin gördüğü açık başvurular; `votable` yanlışsa yalnızca izler (süperadmin). */
    private function open(string $me)
    {
        $vote = $this->canVote($me);
        $seesAll = $this->base->roles($me)->contains('role', 'superadmin');
        $conflicts = DB::table('conflict_declarations')->where('declarer_account_id', $me)->where('reason', '!=', 'none')
            ->whereNotNull('subject_account_id')->pluck('subject_account_id')->all();

        return DB::table('rank_applications as r')->join('crafts as c', 'c.code', '=', 'r.craft_code')->join('profiles as p', 'p.account_id', '=', 'r.account_id')
            ->whereIn('r.status', ApplicationsService::OPEN)
            // Kendi başvurusunu değerlendiremez (Üstad'ın terfisi de dahil): başka üyeye kalır.
            ->where('r.account_id', '!=', $me)->orderBy('r.created_at')
            ->get(['r.id', 'r.account_id', 'r.craft_code', 'r.target_rank', 'r.is_renewal', 'r.resume_text', 'r.publications', 'r.sample_text',
                'r.created_at', 'r.status', 'r.season_id', 'c.name_i18n', 'p.pen_name'])
            ->each(function ($r) use ($vote) {
                $r->votable = $vote($r->craft_code, $r->target_rank);
            })
            ->filter(fn ($r) => ($r->votable || $seesAll) && ! in_array($r->account_id, $conflicts, true))->values();
    }

    /** Geçerli başvuru kurulu görevi olan etkin hesap sayısı. */
    private function boardSize(): int
    {
        return DB::table('staff_roles as s')->join('accounts as a', 'a.id', '=', 's.account_id')
            ->where('s.role', 'applications_board')->where('a.status', 'active')->whereNull('s.revoked_at')
            ->where(fn ($q) => $q->whereNull('s.valid_until')->orWhere('s.valid_until', '>', Clock::db()))
            ->distinct()->count('s.account_id');
    }

    private function quorum(): int
    {
        $sid = $this->base->season()['id'];

        return (int) Phase2Rules::of($sid ? DB::table('seasons')->where('id', $sid)->value('rules') : null)['applicationQuorum'];
    }

    public function list(string $me): array
    {
        $rows = $this->open($me);
        $ops = $rows->isEmpty() ? collect() : DB::table('rank_application_reviews as v')->join('profiles as p', 'p.account_id', '=', 'v.reviewer_account_id')
            ->whereIn('v.application_id', $rows->pluck('id')->all())->orderBy('v.created_at')
            ->get(['v.application_id', 'v.reviewer_account_id', 'v.verdict', 'v.note', 'v.recused', 'p.pen_name']);
        $items = [];
        foreach ($rows as $r) {
            $mine = $ops->first(fn ($o) => $o->application_id === $r->id && $o->reviewer_account_id === $me);
            if ($mine?->recused) {
                continue;
            }
            $rec = ApplicationsService::craftRecord($r->account_id, $r->craft_code);
            $last = $r->is_renewal ? ApplicationsService::craftRecord($r->account_id, $r->craft_code, Clock::db(Clock::now()->modify('-365 days'))) : null;
            // İzleyen oy vermez: görüşlerin bağımsızlığı bozulmadığı için hepsini görür.
            $done = $mine !== null || ! $r->votable;
            $items[] = ['id' => $r->id, 'craftName' => ReaderBase::i18n($r->name_i18n), 'targetRank' => $r->target_rank, 'renewal' => (bool) $r->is_renewal,
                'penName' => $r->pen_name, 'createdAt' => Clock::parse($r->created_at),
                // Yıllık yenilemede yalnızca önceki yılın özeti gösterilir.
                'resume' => $r->is_renewal ? null : $r->resume_text,
                'publications' => $r->is_renewal ? [] : (json_decode((string) $r->publications, true) ?: []),
                'sample' => $r->is_renewal ? null : $r->sample_text,
                'history' => ['completedWorks' => $rec['completed'], 'awards' => $rec['awards'], 'sanctions' => $rec['sanctions'],
                    'lastYear' => $last ? ['works' => $last['works'], 'completed' => $last['completed'], 'sanctions' => $last['sanctions']] : null],
                'opinions' => $ops->filter(fn ($o) => $o->application_id === $r->id && ($done || $o->reviewer_account_id === $me))
                    ->map(fn ($o) => ['penName' => $o->pen_name, 'verdict' => $o->verdict, 'note' => $o->note, 'recused' => (bool) $o->recused,
                        'mine' => $o->reviewer_account_id === $me])->values()->all(),
                'mineDone' => $done, 'votable' => $r->votable];
        }
        $quorum = $this->quorum();

        // Kurul yeter sayının altındaysa izlenen başvuru hiç sonuçlanamaz: ekranda eksik olarak söylenir.
        return ['quorum' => $quorum, 'items' => $items,
            'boardShort' => collect($items)->contains('votable', false) && $this->boardSize() < $quorum];
    }

    private function target(string $me, string $id): object
    {
        $r = $this->open($me)->firstWhere('id', $id) ?? throw ApiError::notFound();
        if (! $r->votable) {
            throw ApiError::make(403, 'forbidden', t('api.board.applicationsOnly'));
        }

        return $r;
    }

    public function recuse(string $me, string $id): void
    {
        $r = $this->target($me, $id);
        $prev = DB::table('rank_application_reviews')->where('application_id', $r->id)->where('reviewer_account_id', $me)->value('verdict');
        if ($prev) {
            throw ApiError::make(409, 'already_voted', t('api.board.appAlreadyVotedRecuse'));
        }
        DB::table('rank_application_reviews')->insertOrIgnore(['application_id' => $r->id, 'reviewer_account_id' => $me, 'recused' => true, 'created_at' => Clock::db()]);
    }

    /** Gövde: verdict (approve|reject), note (retta en az 10 karakter; başvurana iletilir). */
    public function verdict(string $me, string $id, array $b): void
    {
        $verdict = (string) ($b['verdict'] ?? '');
        $note = trim((string) ($b['note'] ?? ''));
        if (! in_array($verdict, ['approve', 'reject'], true)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['verdict' => t('api.admin.fieldChoice')]);
        }
        if (mb_strlen($note) > 2000 || ($verdict === 'reject' && mb_strlen($note) < 10)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['note' => t('api.board.appNoteField')]);
        }
        $note = $note !== '' ? $note : null;
        $r = $this->target($me, $id);
        $quorum = $this->quorum();
        $decided = DB::transaction(function () use ($me, $r, $verdict, $note, $quorum) {
            $st = DB::table('rank_applications')->where('id', $r->id)->lockForUpdate()->value('status');
            if (! in_array($st, ApplicationsService::OPEN, true)) {
                throw ApiError::make(409, 'closed', t('api.board.appClosed'));
            }
            if (! DB::table('rank_application_reviews')->insertOrIgnore(['application_id' => $r->id, 'reviewer_account_id' => $me, 'verdict' => $verdict,
                'note' => $note, 'created_at' => Clock::db()])) {
                throw ApiError::make(409, 'already_voted', t('api.board.appAlreadyVoted'));
            }
            DB::table('rank_applications')->where('id', $r->id)->update(['status' => 'under_review']);
            $ops = DB::table('rank_application_reviews')->where('application_id', $r->id)->where('recused', false)->get(['verdict', 'note']);
            $yes = $ops->where('verdict', 'approve')->count();
            $no = $ops->where('verdict', 'reject');
            $outcome = $yes >= $quorum ? 'approved' : ($no->count() >= $quorum ? 'rejected' : null);
            if (! $outcome) {
                return null;
            }
            $now = Clock::now();
            $decisionNote = $outcome === 'rejected' ? implode(' ', $no->pluck('note')->filter()->all()) : null;
            DB::table('rank_applications')->where('id', $r->id)->update(['status' => $outcome, 'decided_by' => $me, 'decided_at' => Clock::db($now),
                'decision_note' => $decisionNote]);
            if ($outcome === 'approved') {
                // Yazarlar Bölümü statüsü sezon sonuna kadar geçerlidir; Usta basamağı süresizdir.
                $s = $r->season_id ? DB::table('seasons')->where('id', $r->season_id)->first(['season_year', 'results_at']) : null;
                $until = $r->target_rank === 'producer'
                    ? ($s?->results_at ?? (($s?->season_year ?? (int) $now->format('Y')).'-12-31 23:59:59.000000')) : null;
                DB::table('account_crafts')->upsert([['account_id' => $r->account_id, 'craft_code' => $r->craft_code, 'rank' => $r->target_rank,
                    'granted_by' => $me, 'granted_at' => Clock::db($now), 'valid_until' => $until]], ['account_id', 'craft_code'],
                    ['rank', 'granted_by', 'granted_at', 'valid_until']);
            }
            AdminBase::audit($me, 'applications_board', 'rank_application.'.$outcome, 'rank_application', $r->id,
                ['new' => ['craft' => $r->craft_code, 'target' => $r->target_rank, 'quorum' => $quorum], 'reason' => $decisionNote]);

            return $outcome;
        });
        if ($decided) {
            $this->notify->notifyDecision($r->account_id, 'application', ['outcome' => $decided, 'craft' => ReaderBase::i18n($r->name_i18n)],
                "application:{$r->id}:$decided");
        }
    }
}
