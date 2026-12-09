<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * K-11 ödüller (E6; awards.service.ts). Teslim sistem dışında yapılır; burada yalnızca durumu işlenir. Ödül geri alma
 * yalnızca sonuçlanmış bir kurul kararıyla olur (yaptırım kaydı da yazılır) ve sıradaki eser yükselir.
 * Antoloji bölümü Faz 2 (P7), ortak eser payları P8.
 */
class AwardsService
{
    /** Ödül geri almayı dayandırabilecek kurul sonuçları (K-14 ile aynı). */
    private const SANCTIONING = ['remove', 'reject', 'upheld'];

    private const GUARDIAN_DAYS = 14;

    public const DELIVERY = ['contacted', 'delivered', 'declined'];

    public function __construct(private readonly JudgingBase $base, private readonly ResultsService $results, private readonly AwardSync $sync) {}

    private function access(string $me): array
    {
        $r = $this->base->admin->need($me, 'coordinator', 'ustad');

        return ['role' => $r['role'], 'coordinator' => $r['has']('coordinator')];
    }

    private function coord(string $me): array
    {
        $a = $this->access($me);
        if (! $a['coordinator']) {
            throw ApiError::make(403, 'forbidden', t('api.awards.coordinatorOnly'));
        }

        return $a;
    }

    public function page(string $me, string $seasonId): array
    {
        $a = $this->access($me);
        $s = $this->base->admin->season($seasonId);
        $rows = DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->join('accounts as ac', 'ac.id', '=', 'w.author_account_id')->join('categories as c', 'c.id', '=', 'a.category_id')
            ->where('a.season_id', $s->id)
            // Sıra değişince yer bırakan ödül listede kalabalık yapmaz; kurulca geri alınan görünür
            ->where(fn ($q) => $q->whereNull('a.revoke_reason')->orWhere('a.revoke_reason', '!=', AwardSync::SUPERSEDED))
            ->orderBy('c.genre_code')->orderBy('c.level_code')->orderBy('a.kind')
            ->get(['a.id', 'a.kind', 'a.work_id', 'a.delivery_status', 'a.contacted_at', 'a.delivery_note', 'a.announced_at', 'a.revoked_at',
                'a.revoke_reason', 'a.promoted_from', 'a.public_name', 'w.title', 'p.pen_name', 'ac.status as account_status', 'ac.email', 'ac.phone',
                'c.id as category_id', 'c.genre_code', 'c.level_code', 'c.section']);
        $items = [];
        foreach ($rows as $r) {
            $child = Results::isChild($r->level_code);
            $nameStatus = $r->public_name ? 'real_name' : 'pen_name';
            if ($child) {
                $g = DB::table('guardian_requests')->where('kind', 'public_name')->where('subject_type', 'work')->where('subject_id', $r->work_id)
                    ->orderByDesc('created_at')->value('status');
                $nameStatus = match ($g) {
                    null => 'guardian_none', 'approved' => 'guardian_approved', 'pending' => 'guardian_pending', default => 'guardian_rejected',
                };
            }
            $cases = DB::table('board_cases')->where('subject_type', 'work')->where('subject_id', $r->work_id)->where('status', 'decided')
                ->whereIn('outcome', self::SANCTIONING)->orderByDesc('decided_at')->get(['id', 'outcome', 'outcome_note', 'decided_at']);
            $recs = DB::table('award_recipients as ar')->join('profiles as pr', 'pr.account_id', '=', 'ar.account_id')
                ->join('accounts as ac', 'ac.id', '=', 'ar.account_id')->where('ar.award_id', $r->id)->orderByDesc('ar.share_bp')
                ->get(['ar.account_id', 'ar.share_bp', 'ar.delivery_status', 'ar.delivery_note', 'ar.public_name', 'pr.pen_name',
                    'ac.status as account_status', 'ac.email', 'ac.phone']);
            $items[] = ['awardId' => $r->id, 'workId' => $r->work_id, 'categoryId' => $r->category_id, 'genre' => $r->genre_code, 'level' => $r->level_code,
                'section' => $r->section, 'kind' => $r->kind, 'workTitle' => $r->title, 'penName' => $r->pen_name, 'child' => $child,
                // Hesap silinmiş ya da iletişim bilgisi yoksa "ulaşılamadı" (E5); adresin kendisi ekrana gelmez
                'contactable' => $r->account_status !== 'closed' && ($r->email || $r->phone), 'nameStatus' => $nameStatus,
                'delivery' => $r->delivery_status, 'contactedAt' => Clock::parse($r->contacted_at), 'deliveryNote' => $r->delivery_note,
                'announcedAt' => Clock::parse($r->announced_at), 'revokedAt' => Clock::parse($r->revoked_at), 'revokeReason' => $r->revoke_reason,
                'promoted' => (bool) $r->promoted_from,
                'recipients' => $recs->map(fn ($x) => ['accountId' => $x->account_id, 'penName' => $x->pen_name, 'shareBp' => (int) $x->share_bp,
                    'delivery' => $x->delivery_status, 'deliveryNote' => $x->delivery_note, 'publicName' => $x->public_name,
                    'contactable' => $x->account_status !== 'closed' && ($x->email || $x->phone)])->all(),
                'boardCases' => $cases->map(fn ($c) => ['id' => $c->id, 'label' => $c->outcome_note ?? $c->outcome ?? '',
                    'decidedAt' => Clock::parse($c->decided_at)])->all()];
        }

        return ['seasonId' => $s->id, 'seasonYear' => (int) $s->season_year, 'isCoordinator' => $a['coordinator'], 'items' => $items];
    }

    /**
     * Kilitli ortak eser paylarının düzeltilmesi (yalnızca koordinatör, gerekçeyle). Tetikleyici kilidi
     * `@qlm_allow_contributor_change` oturum değişkeniyle bu işlem süresince açılır; ödül alıcılarının payları da güncellenir.
     *
     * @param  array<string,int>  $shares  hesap kimliği → baz puan
     */
    public function adjustShares(string $me, string $workId, array $shares, string $reason): void
    {
        $a = $this->coord($me);
        $w = DB::table('works')->where('id', AdminBase::uuid($workId))->value('id') ?? throw ApiError::notFound();
        DB::transaction(function () use ($a, $me, $w, $shares, $reason) {
            DB::table('works')->where('id', $w)->lockForUpdate()->value('id');
            $rows = DB::table('work_contributors')->where('work_id', $w)->where('status', 'accepted')->pluck('share_bp', 'account_id')->all();
            if (! $rows || count($shares) !== count($rows) || array_diff_key($rows, $shares) || array_sum($shares) !== 10000
                || array_filter($shares, fn ($v) => $v < 0 || $v > 10000)) {
                throw ApiError::make(422, 'shares', t('api.contrib.adjust'));
            }
            DB::statement("SET @qlm_allow_contributor_change = 'on'");
            try {
                foreach ($shares as $acc => $bp) {
                    DB::table('work_contributors')->where('work_id', $w)->where('account_id', $acc)->update(['share_bp' => $bp]);
                    DB::table('award_recipients')->where('account_id', $acc)
                        ->whereIn('award_id', fn ($q) => $q->from('awards')->select('id')->where('work_id', $w))->update(['share_bp' => $bp]);
                }
            } finally {
                DB::statement('SET @qlm_allow_contributor_change = NULL');
            }
            AdminBase::audit($me, $a['role'], 'work.contributor_shares', 'work', $w, ['old' => $rows, 'new' => $shares, 'reason' => $reason]);
        });
    }

    private function award(string $id): object
    {
        $a = DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->join('categories as c', 'c.id', '=', 'a.category_id')
            ->where('a.id', AdminBase::uuid($id))->first(['a.id', 'a.kind', 'a.work_id', 'a.category_id', 'a.revoked_at', 'a.announced_at',
                'w.author_account_id', 'w.title', 'c.level_code']);

        return $a?->category_id ? $a : throw ApiError::notFound();
    }

    /**
     * Teslim durumu: iletişime geçildi, teslim edildi ya da kazanan reddetti (sıralama değişmez). Ortak eserde teslimat
     * kişi başınadır; ödülün genel durumu alıcılardan türetilir.
     */
    public function delivery(string $me, string $id, array $b): void
    {
        $a = $this->coord($me);
        $status = Check::enum($b['status'] ?? null, 'status', self::DELIVERY);
        $note = Check::optText($b['note'] ?? null, 'note', 1000);
        $account = isset($b['accountId']) && $b['accountId'] !== '' ? Check::uuid($b['accountId'], 'accountId') : null;
        $aw = $this->award($id);
        if ($aw->revoked_at) {
            throw ApiError::make(409, 'revoked', t('api.awards.revokedDelivery'));
        }
        DB::transaction(function () use ($a, $me, $aw, $status, $note, $account) {
            $recs = DB::table('award_recipients')->where('award_id', $aw->id)->lockForUpdate()->pluck('delivery_status', 'account_id')->all();
            $target = $account ?? (count($recs) === 1 ? array_key_first($recs) : null);
            if (! $target || ! array_key_exists($target, $recs)) {
                throw ApiError::make(422, 'recipient', t('api.awards.pickRecipient'), ['accountId' => t('api.awards.pickRecipientField')]);
            }
            DB::table('award_recipients')->where('award_id', $aw->id)->where('account_id', $target)->update(['delivery_status' => $status, 'delivery_note' => $note]);
            $recs[$target] = $status;
            $all = array_values($recs);
            $overall = match (true) {
                count(array_filter($all, fn ($x) => $x === 'delivered')) === count($all) => 'delivered',
                count(array_filter($all, fn ($x) => $x === 'declined')) === count($all) => 'declined',
                (bool) array_filter($all, fn ($x) => in_array($x, ['contacted', 'delivered'], true)) => 'contacted',
                default => 'pending',
            };
            DB::table('awards')->where('id', $aw->id)->update(['delivery_status' => $overall, 'delivery_note' => $note,
                ...($status === 'contacted' ? ['contacted_at' => Clock::db()] : [])]);
            AdminBase::audit($me, $a['role'], 'award.delivery', 'award', $aw->id, ['new' => ['status' => $status, 'accountId' => $target], 'reason' => $note]);
        });
    }

    /** Çocuk kategorisinde gerçek ad için veliden ayrıca onay (V-03 talebi). Onay gelince ad ilana yazılır. */
    public function guardianName(string $me, string $id): void
    {
        $a = $this->coord($me);
        $aw = $this->award($id);
        if (! Results::isChild($aw->level_code)) {
            throw ApiError::make(409, 'not_child', t('api.awards.notChild'));
        }
        $link = DB::table('guardian_links')->where('child_account_id', $aw->author_account_id)->where('status', 'approved')
            ->orderByDesc('decided_at')->value('id') ?? throw ApiError::make(409, 'no_guardian', t('api.awards.noGuardian'));
        DB::transaction(function () use ($a, $me, $aw, $link) {
            DB::table('guardian_links')->where('id', $link)->lockForUpdate()->value('id');
            if (DB::table('guardian_requests')->where('link_id', $link)->where('kind', 'public_name')->where('subject_id', $aw->work_id)
                ->whereIn('status', ['pending', 'approved'])->exists()) {
                throw ApiError::make(409, 'already', t('api.awards.guardianAlready'));
            }
            DB::table('guardian_requests')->insert(['id' => Secrets::uuid(), 'link_id' => $link, 'kind' => 'public_name', 'subject_type' => 'work',
                'subject_id' => $aw->work_id, 'detail' => $aw->title, 'created_at' => Clock::db(),
                'due_at' => Clock::db(Clock::now()->modify('+'.self::GUARDIAN_DAYS.' days'))]);
            AdminBase::audit($me, $a['role'], 'award.guardian_name', 'award', $aw->id);
        });
    }

    /** Ödülü geri al: sonuçlanmış kurul kararı şart; yaptırım kaydı yazılır, sıradaki eser yükselir, ilan güncellenir. */
    public function revoke(string $me, string $id, array $b): void
    {
        $a = $this->coord($me);
        $boardCaseId = Check::uuid($b['boardCaseId'] ?? null, 'boardCaseId');
        $reason = Check::text($b['reason'] ?? null, 'reason', 10, 1000);
        $aw = $this->award($id);
        $bc = DB::table('board_cases')->where('id', $boardCaseId)->where('subject_type', 'work')->where('subject_id', $aw->work_id)
            ->where('status', 'decided')->first(['id', 'outcome']);
        if (! $bc || ! in_array($bc->outcome, self::SANCTIONING, true)) {
            throw ApiError::make(409, 'no_board_case', t('api.awards.noBoardCase'), ['boardCaseId' => t('api.awards.noBoardCaseField')]);
        }
        $now = Clock::now();
        $changed = DB::transaction(function () use ($a, $me, $aw, $bc, $reason, $now) {
            JudgingBase::lockCategory($aw->category_id);
            // Kilidi bekleyen ikinci istek ilkinin geri almasını görür; çift yaptırım yazılmaz
            $still = DB::table('awards')->where('work_id', $aw->work_id)->where('category_id', $aw->category_id)->whereNull('revoked_at');
            if (! (clone $still)->exists()) {
                throw ApiError::make(409, 'revoked', t('api.awards.alreadyRevoked'));
            }
            $still->update(['revoked_at' => Clock::db($now), 'revoke_reason' => $reason]);
            DB::table('sanctions')->insert(['id' => Secrets::uuid(), 'account_id' => $aw->author_account_id, 'kind' => 'award_revoked',
                'subject_type' => 'work', 'subject_id' => $aw->work_id, 'reason_code' => 'board_decision', 'note_to_account' => $reason,
                'imposed_by' => $me, 'board_case_id' => $bc->id, 'starts_at' => Clock::db($now)]);
            $changed = $this->sync->derive($aw->category_id, $now, $aw->announced_at ? $now : null);
            $this->results->fillNames($aw->category_id, Results::isChild($aw->level_code));
            DB::table('category_results')->where('category_id', $aw->category_id)->whereNotNull('announced_at')
                ->update(['update_note' => t('api.awards.revokeNote')]);
            AdminBase::audit($me, $a['role'], 'award.revoke', 'award', $aw->id, ['new' => ['boardCaseId' => $bc->id, 'promoted' => $changed], 'reason' => $reason]);

            return $changed;
        });
        // İlan henüz gelmediyse bildirim de ilan anını bekler
        $announceAt = Clock::parse(DB::table('category_results')->where('category_id', $aw->category_id)->value('announce_at'));
        $this->results->tellAuthors(array_values(array_unique([$aw->work_id, ...$changed])), 'result', $announceAt);
    }
}
