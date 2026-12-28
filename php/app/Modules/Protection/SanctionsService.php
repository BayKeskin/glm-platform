<?php

namespace App\Modules\Protection;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Review\ContentActions;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** K-14: yaptırımlar (C7, sanctions.service.ts). Kurul türleri yalnızca sonuçlanmış kurul dosyasıyla; veritabanı da denetler. */
class SanctionsService
{
    /** K-14'ten uygulanabilen türler. Bölüm engeli ve yorum silme ilgili kuyruklardan (Y-04, Y-07, Y-08) gelir. */
    public const KINDS = ['comment_ban', 'suspension', 'disqualification', 'next_season_ban', 'award_revoked', 'votes_invalidated'];

    /** Yalnızca sonuçlanmış kurul kararıyla uygulanan türler (C7). */
    public const BOARD_ONLY = ['disqualification', 'next_season_ban', 'award_revoked'];

    /** Eser seçilmesi gereken türler. */
    public const NEEDS_WORK = ['disqualification', 'award_revoked', 'votes_invalidated'];

    /** Kurul sonucu: yaptırımı dayandırabilecek kararlar. */
    private const SANCTIONING = ['remove', 'reject', 'upheld'];

    public function __construct(private readonly AdminBase $base, private readonly ContentActions $actions) {}

    /** @return array{role:string, broad:bool, apply:bool} */
    private function access(string $me): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad', 'data_officer', 'legal_officer');
        $broad = ($r['has'])('coordinator') || ($r['has'])('ustad');

        return ['role' => $r['role'], 'broad' => $broad, 'apply' => $broad || ($r['has'])('data_officer')];
    }

    private function items(?string $accountId = null, int $limit = 100): array
    {
        $now = Clock::now();
        $q = DB::table('sanctions as s')->join('profiles as p', 'p.account_id', '=', 's.account_id')->leftJoin('profiles as i', 'i.account_id', '=', 's.imposed_by')
            ->leftJoin('works as w', fn ($j) => $j->where('s.subject_type', '=', 'work')->on('w.id', '=', 's.subject_id'))
            ->orderByDesc('s.starts_at')->limit($limit)
            ->select(['s.id', 's.kind', 's.reason_code', 's.note_to_account', 's.starts_at', 's.ends_at', 's.lifted_at', 's.lift_reason', 's.board_case_id',
                's.subject_type', 'p.pen_name', 'i.pen_name as imposer', 'w.title as work_title'])
            ->selectRaw("(SELECT a.status FROM appeals a WHERE a.subject_type = 'sanction' AND a.subject_id = s.id LIMIT 1) AS appeal");
        if ($accountId) {
            $q->where('s.account_id', $accountId);
        }

        return $q->get()->map(fn ($r) => ['id' => $r->id, 'penName' => $r->pen_name, 'kind' => $r->kind, 'reasonCode' => $r->reason_code,
            'reason' => $r->note_to_account, 'startsAt' => Clock::parse($r->starts_at), 'endsAt' => Clock::parse($r->ends_at),
            'liftedAt' => Clock::parse($r->lifted_at), 'liftReason' => $r->lift_reason, 'imposedBy' => $r->imposer ?? t('api.protection.system'),
            'subjectLabel' => $r->work_title ?? ($r->subject_type === 'account' ? null : $r->subject_type), 'boardCaseId' => $r->board_case_id,
            'appeal' => $r->appeal, 'active' => $r->lifted_at === null && ($r->ends_at === null || Clock::parse($r->ends_at) > $now)])->all();
    }

    public function page(string $me, ?string $hesap = null): array
    {
        $a = $this->access($me);
        $all = $this->items();
        $account = null;
        $hesap = $hesap === null ? null : trim($hesap);
        if ($hesap !== null && $hesap !== '') {
            $p = DB::table('profiles')->where('pen_name', mb_substr($hesap, 0, 60))->first(['account_id', 'pen_name'])
                ?? throw ApiError::make(404, 'not_found', t('api.protection.noPenName'));
            $works = DB::table('works')->where('author_account_id', $p->account_id)->orderByDesc('created_at')->get(['id', 'title', 'status']);
            $cases = DB::table('board_cases as c')->where('c.status', 'decided')->whereIn('c.outcome', self::SANCTIONING)
                ->where(fn ($q) => $q->where(fn ($x) => $x->where('c.subject_type', 'account')->where('c.subject_id', $p->account_id))
                    ->when($works->isNotEmpty(), fn ($q) => $q->orWhere(fn ($x) => $x->where('c.subject_type', 'work')->whereIn('c.subject_id', $works->pluck('id')))))
                ->orderByDesc('c.decided_at')->get(['c.id', 'c.subject_type', 'c.subject_id', 'c.outcome', 'c.decided_at']);
            $account = ['penName' => $p->pen_name, 'works' => $works->map(fn ($w) => (array) $w)->all(),
                'boardCases' => $cases->map(fn ($c) => ['id' => $c->id,
                    'label' => $c->subject_type === 'work' ? ($works->firstWhere('id', $c->subject_id)->title ?? t('api.protection.work')) : t('api.protection.account'),
                    'outcome' => $c->outcome, 'decidedAt' => Clock::parse($c->decided_at)])->all(),
                'history' => $this->items($p->account_id, 200)];
            AdminBase::audit($me, $a['role'], 'sanction.view_account', 'account', $p->account_id);
        }

        return ['active' => array_values(array_filter($all, fn ($x) => $x['active'])),
            'recent' => array_slice(array_values(array_filter($all, fn ($x) => ! $x['active'])), 0, 20),
            'account' => $account, 'canApplyBoard' => $a['broad']];
    }

    /** Kurul dosyası yaptırımı dayandırıyor mu: sonuçlanmış, sonucu uygun, konusu bu hesap ya da eseri. */
    private function boardOk(string $caseId, string $accountId, ?string $workId): void
    {
        $c = DB::table('board_cases')->where('id', $caseId)->first(['id', 'status', 'outcome', 'subject_type', 'subject_id']);
        if (($c->status ?? null) !== 'decided' || ! in_array($c->outcome, self::SANCTIONING, true)) {
            throw ApiError::make(422, 'board_case_invalid', t('api.protection.boardInvalid'), ['boardCaseId' => t('api.protection.boardInvalidField')]);
        }
        $match = ($c->subject_type === 'account' && $c->subject_id === $accountId) || ($c->subject_type === 'work' && $workId && $c->subject_id === $workId);
        if (! $match) {
            throw ApiError::make(422, 'board_case_mismatch', t('api.protection.boardMismatch'), ['boardCaseId' => t('api.protection.boardMismatchField')]);
        }
    }

    /** Gövde: penName, kind, reasonCode, reason, workId?, boardCaseId?, days?. */
    public function apply(string $me, array $b): void
    {
        $a = $this->access($me);
        $pen = Check::text($b['penName'] ?? null, 'penName', 2, 60);
        $kind = Check::enum($b['kind'] ?? null, 'kind', self::KINDS);
        $code = Check::text($b['reasonCode'] ?? null, 'reasonCode', 2, 40);
        $reason = Check::reason($b['reason'] ?? null);
        $workId = ($b['workId'] ?? '') === '' ? null : Check::uuid($b['workId'], 'workId');
        $caseId = ($b['boardCaseId'] ?? '') === '' ? null : Check::uuid($b['boardCaseId'], 'boardCaseId');
        $days = ($b['days'] ?? '') === '' || ($b['days'] ?? null) === null ? null : Check::int($b['days'], 'days', 1, 3650);
        $boardKind = in_array($kind, self::BOARD_ONLY, true);
        if ($boardKind && ! $caseId) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['boardCaseId' => t('api.protection.pickBoardCase')]);
        }
        if (in_array($kind, self::NEEDS_WORK, true) && ! $workId) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['workId' => t('api.protection.pickWork')]);
        }
        if (! $a['apply'] || ($boardKind && ! $a['broad'])) {
            throw ApiError::forbidden(t('api.protection.cannotApply'));
        }
        $p = DB::table('profiles')->where('pen_name', $pen)->first(['account_id', 'pen_name'])
            ?? throw ApiError::make(404, 'not_found', t('api.protection.noPenNameApply'), ['penName' => t('api.protection.noAccountField')]);
        if ($p->account_id === $me) {
            throw ApiError::make(409, 'self', t('api.protection.selfSanction'));
        }
        if ($kind === 'suspension') {
            AdminBase::protectSuperadmin($p->account_id);
        }
        if ($workId && DB::table('works')->where('id', $workId)->value('author_account_id') !== $p->account_id) {
            throw ApiError::make(422, 'work_mismatch', t('api.protection.workMismatch'), ['workId' => t('api.protection.workMismatchField')]);
        }
        $now = Clock::now();
        $ends = $days ? $now->modify("+{$days} days") : null;
        DB::transaction(function () use ($me, $a, $p, $kind, $code, $reason, $workId, $caseId, $boardKind, $now, $ends) {
            DB::table('accounts')->where('id', $p->account_id)->lockForUpdate()->first();
            if ($boardKind) {
                $this->boardOk($caseId, $p->account_id, $workId);
            }
            $dupe = DB::table('sanctions')->where('account_id', $p->account_id)->where('kind', $kind)->whereNull('lifted_at')
                ->when($workId, fn ($q) => $q->where('subject_id', $workId), fn ($q) => $q->where('subject_type', 'account'))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', Clock::db($now)))->exists();
            if ($dupe) {
                throw ApiError::make(409, 'conflict', t('api.protection.duplicate'));
            }
            $id = Secrets::uuid();
            DB::table('sanctions')->insert(['id' => $id, 'account_id' => $p->account_id, 'kind' => $kind, 'reason_code' => $code,
                'subject_type' => $workId ? 'work' : 'account', 'subject_id' => $workId ?? $p->account_id, 'note_to_account' => $reason, 'imposed_by' => $me,
                'starts_at' => Clock::db($now), 'ends_at' => $ends ? Clock::db($ends) : null, 'board_case_id' => $boardKind ? $caseId : null]);
            $this->effect($kind, $reason, $p->account_id, $workId, $now);
            AdminBase::audit($me, $a['role'], "sanction.{$kind}", 'sanction', $id, ['new' => ['accountId' => $p->account_id, 'workId' => $workId,
                'boardCaseId' => $caseId, 'endsAt' => $ends?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')], 'reason' => $reason]);
        });
    }

    /** Türe bağlı etki. Yarışmadan çıkarılan eser okunmaya devam eder mi sorusu kurulundur (C7). */
    private function effect(string $kind, string $reason, string $accountId, ?string $workId, \DateTimeImmutable $now): void
    {
        if ($kind === 'suspension') {
            DB::table('accounts')->where('id', $accountId)->whereIn('status', ['active', 'pending_guardian'])->update(['status' => 'suspended']);
        }
        if ($kind === 'disqualification') {
            DB::table('works')->where('id', $workId)->whereIn('status', ['active', 'completed', 'incomplete', 'draft'])
                ->update(['status' => 'disqualified', 'listed' => false]);
            // Yarışmadan çıkarılan eserin ilan edilmiş ödülü düşer, sıradaki eser yükselir (E6)
            $cats = DB::table('awards')->where('work_id', $workId)->whereNull('revoked_at')->whereNotNull('category_id')
                ->distinct()->get(['category_id', 'announced_at']);
            $this->resync($cats, t('api.protection.noteDisqualified'));
        }
        if ($kind === 'award_revoked') {
            $q = DB::table('awards')->where('work_id', $workId)->whereNull('revoked_at');
            $cats = (clone $q)->whereNotNull('category_id')->get(['category_id', 'announced_at']);
            $q->update(['revoked_at' => Clock::db($now), 'revoke_reason' => $reason]);
            // Sıradaki eser yükselir (E6); ilan edilmiş kategoride yeni ödül hemen ilan edilir
            $this->resync($cats, t('api.protection.noteAwardRevoked'));
        }
        if ($kind === 'votes_invalidated') {
            DB::table('votes')->where('work_id', $workId)->where('status', '!=', 'invalid')->update(['status' => 'invalid']);
        }
    }

    private function resync($cats, string $note): void
    {
        foreach ($cats as $c) {
            $this->actions->resyncAwards([$c->category_id], $c->announced_at !== null);
            DB::table('category_results')->where('category_id', $c->category_id)->whereNotNull('announced_at')->update(['update_note' => $note]);
        }
    }

    /** Gövde: reason. */
    public function lift(string $me, string $id, array $b): void
    {
        $a = $this->access($me);
        $reason = Check::reason($b['reason'] ?? null);
        if (! $a['apply']) {
            throw ApiError::forbidden(t('api.protection.cannotLift'));
        }
        DB::transaction(function () use ($me, $a, $id, $reason) {
            $s = DB::table('sanctions')->where('id', AdminBase::uuid($id))->lockForUpdate()
                ->first(['id', 'kind', 'account_id', 'subject_type', 'subject_id', 'lifted_at', 'board_case_id'])
                ?? throw ApiError::make(404, 'not_found', t('api.protection.sanctionMissing'));
            if ($s->lifted_at) {
                throw ApiError::make(409, 'conflict', t('api.protection.alreadyLifted'));
            }
            // Kurul kararına dayanan yaptırımı yalnızca koordinatör ve Üstad kaldırır.
            if (! $a['broad'] && ($s->board_case_id || in_array($s->kind, self::BOARD_ONLY, true))) {
                throw ApiError::forbidden(t('api.protection.boardLiftOnly'));
            }
            DB::table('sanctions')->where('id', $s->id)->update(['lifted_at' => Clock::db(), 'lifted_by' => $me, 'lift_reason' => $reason]);
            $this->actions->restoreForSanction($s);
            AdminBase::audit($me, $a['role'], 'sanction.lift', 'sanction', $s->id, ['old' => ['kind' => $s->kind], 'reason' => $reason]);
        });
    }

    /** Süresi biten askıyı kaldırır: hesap başka geçerli askı yoksa yeniden etkinleşir (görev). */
    public function expireDue(): int
    {
        $now = Clock::db();

        return DB::table('accounts as a')->where('a.status', 'suspended')
            ->whereNotExists(fn ($q) => $q->from('sanctions as s')->whereColumn('s.account_id', 'a.id')->where('s.kind', 'suspension')->whereNull('s.lifted_at')
                ->where(fn ($x) => $x->whereNull('s.ends_at')->orWhere('s.ends_at', '>', $now)))
            ->whereExists(fn ($q) => $q->from('sanctions as s')->whereColumn('s.account_id', 'a.id')->where('s.kind', 'suspension'))
            // Velinin dondurduğu çocuk hesabı yaptırım bitince de askıda kalır (V-02).
            ->whereNotExists(fn ($q) => $q->from('guardian_links as g')->whereColumn('g.child_account_id', 'a.id')->where('g.status', 'approved')
                ->whereNotNull('g.frozen_at'))
            ->update(['a.status' => 'active']);
    }
}
