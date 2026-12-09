<?php

namespace App\Modules\Works;

use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * S-19, S-20 ortak eser (contributors.service.ts). Sorumlu yazar davet eder ve payları önerir; her katkıcı kendi payını
 * görüp kabul eder. Paylar ilk gönderimde kilitlenir (tetikleyici). Yaş, tür, basamak, üç kişi ve katılım hakkı
 * kuralları veritabanındadır; burada akış, bildirim ve anlaşılır hata vardır. Eşzamanlı yazmalar eser satırı kilidiyle
 * sıraya girer (PostgreSQL'deki danışma kilidi yerine).
 */
class ContributorsService
{
    private const ACTIVE = ['invited', 'accepted'];

    /** En çok üç kişi (sorumlu yazar dahil). */
    public const MAX_PEOPLE = 3;

    public const ROLES = ['writer', 'poet', 'screenwriter', 'director', 'illustrator'];

    public function __construct(private readonly WorksBase $base, private readonly NotifyService $notify) {}

    /** Tetikleyicinin hata kodunu iki cümlelik ApiError'a çevirir (contributors-guard.ts). */
    public static function mapDbError(\Throwable $e): never
    {
        if ($e instanceof QueryException) {
            $m = $e->getMessage();
            foreach (['contributor_not_adult' => [422, 'not_adult'], 'contributor_work_kind' => [422, 'work_kind'],
                'contributor_no_craft' => [422, 'no_craft'], 'contributor_limit' => [409, 'limit'],
                'contributor_participation' => [409, 'participation'], 'contributor_shares' => [422, 'shares'],
                'contributors_locked' => [409, 'locked'], 'contributor_lead' => [422, 'lead']] as $k => [$status, $code]) {
                if (str_contains($m, $k)) {
                    throw ApiError::make($status, $code, t('api.contrib.'.$code));
                }
            }
        }
        throw $e;
    }

    private function rows(string $workId)
    {
        return DB::table('work_contributors as c')->join('profiles as p', 'p.account_id', '=', 'c.account_id')
            ->where('c.work_id', $workId)->whereIn('c.status', self::ACTIVE)
            ->orderByDesc('c.is_lead')->orderBy('c.invited_at')
            ->get(['c.account_id', 'c.role_code', 'c.is_lead', 'c.share_bp', 'c.status', 'c.invited_at', 'c.accepted_at', 'c.shares_locked_at', 'p.pen_name']);
    }

    private function myRow(string $workId, string $me, ?string $status = null): object
    {
        $q = DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $me);
        if ($status) {
            $q->where('status', $status);
        }

        return $q->lockForUpdate()->first() ?? throw ApiError::notFound();
    }

    private function work(string $workId, bool $lock = false): object
    {
        $q = DB::table('works')->where('id', $workId);

        return ($lock ? $q->lockForUpdate() : $q)->first(['id', 'title', 'author_account_id', 'status']) ?? throw ApiError::notFound();
    }

    /** İşlem içinde yazmalar; tetikleyici hatası anlaşılır hataya çevrilir. */
    private function tx(callable $fn): mixed
    {
        try {
            return DB::transaction($fn);
        } catch (QueryException $e) {
            self::mapDbError($e);
        }
    }

    // ------------------------------------------------------------ sayfa
    public function page(string $me, string $workId): array
    {
        $w = $this->work($workId);
        $rows = $this->rows($workId);
        $mine = $rows->firstWhere('account_id', $me);
        if ($w->author_account_id !== $me && ! $mine) {
            throw ApiError::notFound();
        }
        $locked = $rows->contains(fn ($r) => $r->shares_locked_at !== null);
        $others = $rows->filter(fn ($r) => ! $r->is_lead);

        return ['workId' => $workId, 'workTitle' => $w->title, 'isLead' => $w->author_account_id === $me, 'locked' => $locked,
            'ready' => $others->isNotEmpty() && $rows->every(fn ($r) => $r->status === 'accepted') && (int) $rows->sum('share_bp') === 10000,
            'canInvite' => ! $locked && $rows->count() < self::MAX_PEOPLE,
            'roles' => DB::table('account_crafts')->where('account_id', $me)->whereIn('craft_code', self::ROLES)->pluck('craft_code')->all(),
            'rows' => $rows->map(fn ($r) => ['accountId' => $r->account_id, 'penName' => $r->pen_name, 'role' => $r->role_code,
                'isLead' => (bool) $r->is_lead, 'shareBp' => (int) $r->share_bp, 'status' => $r->status, 'isMe' => $r->account_id === $me,
                'invitedAt' => $r->invited_at, 'acceptedAt' => $r->accepted_at])->values()->all()];
    }

    public function mine(string $me): array
    {
        $inv = DB::table('work_contributors as c')->join('works as w', 'w.id', '=', 'c.work_id')
            ->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->where('c.account_id', $me)->where('c.status', 'invited')->orderByDesc('c.invited_at')
            ->get(['c.work_id', 'c.role_code', 'c.share_bp', 'c.invited_at', 'w.title', 'p.pen_name']);
        $works = DB::table('work_contributors as c')->join('works as w', 'w.id', '=', 'c.work_id')
            ->where('c.account_id', $me)->where('c.status', 'accepted')->where('c.is_lead', false)->orderByDesc('w.created_at')
            ->get(['c.work_id', 'c.role_code', 'c.share_bp', 'c.shares_locked_at', 'w.title']);

        return ['invitations' => $inv->map(fn ($r) => ['workId' => $r->work_id, 'workTitle' => $r->title, 'leadPenName' => $r->pen_name,
            'role' => $r->role_code, 'shareBp' => (int) $r->share_bp, 'invitedAt' => $r->invited_at])->all(),
            'works' => $works->map(fn ($r) => ['workId' => $r->work_id, 'workTitle' => $r->title, 'role' => $r->role_code,
                'shareBp' => (int) $r->share_bp, 'locked' => $r->shares_locked_at !== null])->all()];
    }

    // ------------------------------------------------------------ sorumlu yazar
    /** Sorumlu yazarın payı kalandır; en az bir baz puan kalmalı. */
    private function setLeadShare(string $workId): void
    {
        $others = (int) DB::table('work_contributors')->where('work_id', $workId)->whereIn('status', self::ACTIVE)
            ->where('is_lead', false)->sum('share_bp');
        if ($others >= 10000) {
            throw ApiError::make(422, 'shares', t('api.contrib.sharesTooHigh'), ['shareBp' => t('api.contrib.tooHigh')]);
        }
        DB::table('work_contributors')->where('work_id', $workId)->where('is_lead', true)->update(['share_bp' => 10000 - $others]);
    }

    /** @param array{penName:string, role:string, shareBp:int, leadRole:?string} $b */
    public function invite(string $me, string $workId, array $b): void
    {
        $w = $this->base->ownWork($me, $workId);
        $target = DB::table('profiles')->where('pen_name', $b['penName'])->value('account_id');
        if (! $target) {
            throw ApiError::make(404, 'no_such_pen', t('api.contrib.noSuchPen'), ['penName' => t('api.contrib.notFound')]);
        }
        if ($target === $me) {
            throw ApiError::make(422, 'self', t('api.contrib.self'));
        }
        $now = Clock::db();
        $this->tx(function () use ($me, $workId, $b, $target, $now) {
            $this->work($workId, true);
            $rows = $this->rows($workId);
            if (! $rows->contains(fn ($r) => (bool) $r->is_lead)) {
                if (! $b['leadRole']) {
                    throw ApiError::make(422, 'lead_role', t('api.contrib.leadRole'), ['leadRole' => t('api.contrib.required')]);
                }
                DB::table('work_contributors')->insertOrIgnore(['work_id' => $workId, 'account_id' => $me, 'role_code' => $b['leadRole'],
                    'is_lead' => true, 'share_bp' => 10000, 'status' => 'accepted', 'accepted_at' => $now, 'invited_at' => $now]);
            }
            $exists = DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $target)->exists();
            $vals = ['role_code' => $b['role'], 'share_bp' => $b['shareBp'], 'status' => 'invited', 'accepted_at' => null, 'invited_at' => $now];
            if ($exists) {
                DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $target)->update($vals);
            } else {
                DB::table('work_contributors')->insert(['work_id' => $workId, 'account_id' => $target, ...$vals]);
            }
            $this->setLeadShare($workId);
        });
        $lead = DB::table('profiles')->where('account_id', $me)->value('pen_name');
        $this->notify->notifyDecision($target, 'co_work', ['workId' => $workId, 'title' => $w->title, 'event' => 'invited', 'penName' => $lead],
            "cw-inv-{$workId}-{$target}-".hrtime(true));
    }

    /**
     * Payları yeniden önerir. Payı değişen katkıcının kabulü düşer; yeniden onaylar.
     *
     * @param  array<string,int>  $shares  hesap kimliği → baz puan
     */
    public function shares(string $me, string $workId, array $shares): void
    {
        $this->base->ownWork($me, $workId);
        $changed = $this->tx(function () use ($workId, $shares) {
            $this->work($workId, true);
            $rows = $this->rows($workId);
            if (count($shares) !== $rows->count() || ! $rows->every(fn ($r) => array_key_exists($r->account_id, $shares))) {
                throw ApiError::make(422, 'shares', t('api.contrib.everyone'));
            }
            if (array_filter($shares, fn ($v) => ! is_int($v) || $v < 0 || $v > 10000)
                || ($shares[$rows->firstWhere('is_lead', true)?->account_id ?? ''] ?? 1) < 1) {
                throw ApiError::make(422, 'shares', t('api.contrib.sharesTooHigh'), ['shares' => t('api.contrib.tooHigh')]);
            }
            if (array_sum($shares) !== 10000) {
                throw ApiError::make(422, 'shares', t('api.contrib.sum'), ['shares' => t('api.contrib.sumField')]);
            }
            $changed = [];
            foreach ($rows as $r) {
                $v = $shares[$r->account_id];
                if ((int) $r->share_bp === $v) {
                    continue;
                }
                DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $r->account_id)
                    ->update(['share_bp' => $v, ...($r->is_lead ? [] : ['status' => 'invited', 'accepted_at' => null])]);
                if (! $r->is_lead) {
                    $changed[] = $r->account_id;
                }
            }

            return $changed;
        });
        $w = $this->work($workId);
        foreach ($changed as $id) {
            $this->notify->notifyDecision($id, 'co_work', ['workId' => $workId, 'title' => $w->title, 'event' => 'shares_changed'],
                "cw-sh-{$workId}-{$id}-".hrtime(true));
        }
    }

    /** Sorumlu yazar, gönderimden önce katkıcıyı çıkarır; payı sorumlu yazara döner. */
    public function remove(string $me, string $workId, string $accountId): void
    {
        $this->base->ownWork($me, $workId);
        if ($accountId === $me) {
            throw ApiError::make(422, 'self', t('api.contrib.removeSelf'));
        }
        $this->leave($workId, $accountId, 'left', 'removed');
    }

    // ------------------------------------------------------------ katkıcı
    public function accept(string $me, string $workId, int $shareBp): void
    {
        $this->tx(function () use ($me, $workId, $shareBp) {
            $this->work($workId, true);
            $r = $this->myRow($workId, $me, 'invited');
            if ((int) $r->share_bp !== $shareBp) {
                throw ApiError::make(409, 'share_changed', t('api.contrib.shareChanged'));
            }
            DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $me)
                ->update(['status' => 'accepted', 'accepted_at' => Clock::db()]);
        });
        $this->tellLead($workId, $me, 'accepted');
    }

    public function decline(string $me, string $workId): void
    {
        $this->leave($workId, $me, 'declined', 'declined', 'invited');
    }

    /** Kabul etmiş katkıcı gönderimden önce ayrılır; payı sorumlu yazara döner. */
    public function leaveSelf(string $me, string $workId): void
    {
        $r = DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $me)->first() ?? throw ApiError::notFound();
        if ($r->is_lead) {
            throw ApiError::make(422, 'lead', t('api.contrib.leadLeave'));
        }
        $this->leave($workId, $me, 'left', 'left');
    }

    private function leave(string $workId, string $accountId, string $status, string $event, ?string $only = null): void
    {
        $this->tx(function () use ($workId, $accountId, $status, $only) {
            $this->work($workId, true);
            $r = $this->myRow($workId, $accountId);
            if (! in_array($r->status, self::ACTIVE, true) || ($only && $r->status !== $only) || $r->is_lead) {
                throw ApiError::notFound();
            }
            if ($r->shares_locked_at) {
                throw ApiError::make(409, 'locked', t('api.contrib.lockedLeave'));
            }
            DB::table('work_contributors')->where('work_id', $workId)->where('account_id', $accountId)->update(['status' => $status]);
            $this->setLeadShare($workId);
        });
        if ($event === 'removed') {
            $w = $this->work($workId);
            $this->notify->notifyDecision($accountId, 'co_work', ['workId' => $workId, 'title' => $w->title, 'event' => 'removed'],
                "cw-rm-{$workId}-{$accountId}-".hrtime(true));
        } else {
            $this->tellLead($workId, $accountId, $event);
        }
    }

    private function tellLead(string $workId, string $who, string $event): void
    {
        $w = $this->work($workId);
        $pen = DB::table('profiles')->where('account_id', $who)->value('pen_name') ?? '';
        $this->notify->notifyDecision($w->author_account_id, 'co_work', ['workId' => $workId, 'title' => $w->title, 'event' => $event, 'penName' => $pen],
            "cw-{$event}-{$workId}-{$who}-".hrtime(true));
    }
}
