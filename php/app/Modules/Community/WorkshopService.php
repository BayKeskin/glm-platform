<?php

namespace App\Modules\Community;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O-17 atölyeler (D8) ve K-18 atölye yönetimi (F9; workshop.service.ts). Yalnızca grup atölyesi; bire bir görüşme
 * yok. Yürütücü mentor görevi olan ya da bir dalda Usta olan hesaptır. Kontenjan dolunca bekleme listesi; kayıt
 * iptal edilince listedeki ilk kişi kayda geçer. Çocuk yalnızca yaşına uygun atölyeleri görür, kaydında veliye bilgi
 * gider. Çocukların katılabildiği atölye kayıt yüklenmeden "tamamlandı" olmaz (veritabanı kuralı).
 */
class WorkshopService
{
    private const PAST_DAYS = 365;

    public const STATUSES = ['scheduled', 'cancelled', 'completed'];

    public function __construct(private readonly AdminBase $base, private readonly NotifyService $notify) {}

    /** Yaş aralığı (uçlar dahil); sınır yoksa o yönde açık. */
    public static function fitsAge(int $age, ?int $min, ?int $max): bool
    {
        return ($min === null || $age >= $min) && ($max === null || $age <= $max);
    }

    /** Çocukların katılabildiği atölye: alt yaş sınırı yetişkin yaşının altında (ya da yok). */
    public static function childAllowed(?int $min, int $adultAge = 18): bool
    {
        return $min === null || $min < $adultAge;
    }

    private function viewer(?string $id): ?object
    {
        if (! $id) {
            return null;
        }
        $a = DB::table('accounts as a')->join('regions as g', 'g.code', '=', 'a.region_code')->where('a.id', $id)
            ->first(['a.id', 'a.status', 'a.birth_date', 'g.guardian_until_age']);
        if (! $a) {
            return null;
        }
        $a->age = ReaderBase::age($a->birth_date);
        $a->adultAge = (int) $a->guardian_until_age;

        return $a;
    }

    private function rows()
    {
        return DB::table('workshops as w')->join('profiles as h', 'h.account_id', '=', 'w.host_account_id')
            ->select(['w.id', 'w.title', 'w.description', 'w.starts_at', 'w.duration_minutes', 'w.genre_code', 'w.min_age', 'w.max_age',
                'w.capacity', 'w.status', 'w.join_url', 'w.recording_url', 'h.pen_name as host'])
            ->selectRaw("(SELECT COUNT(*) FROM workshop_registrations r WHERE r.workshop_id = w.id AND r.status = 'registered') AS registered");
    }

    private static function int(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    public function list(?string $viewerId): array
    {
        $v = $this->viewer($viewerId);
        $now = Clock::now();
        $rows = $this->rows()->where('w.starts_at', '>', Clock::db($now->modify('-'.self::PAST_DAYS.' days')))->orderBy('w.starts_at')->get();
        $mine = $v ? DB::table('workshop_registrations')->where('account_id', $v->id)->whereIn('status', ['registered', 'waitlisted'])
            ->pluck('status', 'workshop_id')->all() : [];
        $items = [];
        foreach ($rows as $r) {
            // Giriş yapan yalnızca yaşına uygun atölyeleri görür
            if ($v && ! self::fitsAge($v->age, self::int($r->min_age), self::int($r->max_age))) {
                continue;
            }
            $m = $mine[$r->id] ?? null;
            $start = Clock::parse($r->starts_at);
            $items[] = ['id' => $r->id, 'title' => $r->title, 'description' => $r->description, 'host' => $r->host, 'startsAt' => $start,
                'durationMinutes' => (int) $r->duration_minutes, 'genre' => $r->genre_code, 'minAge' => self::int($r->min_age),
                'maxAge' => self::int($r->max_age), 'capacity' => self::int($r->capacity), 'registered' => (int) $r->registered,
                'status' => $r->status, 'mine' => $m, 'joinUrl' => $m === 'registered' && $r->status === 'scheduled' ? $r->join_url : null,
                'recordingUrl' => $m === 'registered' ? $r->recording_url : null,
                'ended' => $start->modify('+'.(int) $r->duration_minutes.' minutes') <= $now];
        }

        return ['signedIn' => (bool) $v, 'child' => $v && $v->age < $v->adultAge,
            'upcoming' => array_values(array_filter($items, fn ($w) => $w['status'] !== 'completed' && ! $w['ended'])),
            'past' => array_reverse(array_values(array_filter($items, fn ($w) => $w['status'] === 'completed' || ($w['status'] === 'scheduled' && $w['ended']))))];
    }

    /** @return string registered | waitlisted */
    public function register(string $me, string $workshopId): string
    {
        $v = $this->viewer($me);
        if ($v?->status !== 'active') {
            throw ApiError::make(403, 'account_inactive', t('api.workshop.inactive'));
        }
        $id = AdminBase::uuid($workshopId);
        $res = DB::transaction(function () use ($v, $me, $id) {
            $w = DB::table('workshops')->where('id', $id)->lockForUpdate()->first();
            if (! $w || ! self::fitsAge($v->age, self::int($w->min_age), self::int($w->max_age))) {
                throw ApiError::notFound();
            }
            if ($w->status !== 'scheduled' || Clock::parse($w->starts_at) <= Clock::now()) {
                throw ApiError::make(409, 'workshop_closed', t('api.workshop.closed'));
            }
            $prev = DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('account_id', $me)->value('status');
            if ($prev && $prev !== 'cancelled') {
                return ['status' => $prev, 'title' => $w->title, 'fresh' => false];
            }
            $n = DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('status', 'registered')->count();
            $status = $w->capacity !== null && $n >= (int) $w->capacity ? 'waitlisted' : 'registered';
            DB::table('workshop_registrations')->upsert([['workshop_id' => $w->id, 'account_id' => $me, 'status' => $status,
                'registered_at' => Clock::db(), 'cancelled_at' => null]], ['workshop_id', 'account_id'], ['status', 'registered_at', 'cancelled_at']);

            return ['status' => $status, 'title' => $w->title, 'fresh' => true];
        });
        if ($res['fresh'] && $v->age < $v->adultAge) {
            $this->tellGuardians($me, $id, $res['title']);
        }

        return $res['status'];
    }

    /** Çocuğun kaydında velisine bilgi (onay değil, D8). */
    private function tellGuardians(string $childId, string $workshopId, string $title): void
    {
        $links = DB::table('guardian_links as l')->join('profiles as p', 'p.account_id', '=', 'l.child_account_id')
            ->where('l.child_account_id', $childId)->where('l.status', 'approved')->whereNotNull('l.guardian_account_id')
            ->get(['l.guardian_account_id', 'p.pen_name']);
        foreach ($links as $l) {
            $this->notify->notifyDecision($l->guardian_account_id, 'workshop', ['title' => $title, 'childPenName' => $l->pen_name],
                "workshop:{$workshopId}:{$childId}:guardian");
        }
    }

    public function unregister(string $me, string $workshopId): void
    {
        $id = AdminBase::uuid($workshopId);
        $promoted = DB::transaction(function () use ($me, $id) {
            $w = DB::table('workshops')->where('id', $id)->lockForUpdate()->first(['id', 'title', 'status', 'starts_at', 'capacity'])
                ?? throw ApiError::notFound();
            $n = DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('account_id', $me)
                ->whereIn('status', ['registered', 'waitlisted'])->update(['status' => 'cancelled', 'cancelled_at' => Clock::db()]);
            if (! $n || $w->status !== 'scheduled' || Clock::parse($w->starts_at) <= Clock::now()) {
                return null;
            }
            // Boşalan yer bekleme listesindeki ilk kişiye geçer
            $next = DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('status', 'waitlisted')
                ->orderBy('registered_at')->value('account_id');
            $count = DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('status', 'registered')->count();
            if (! $next || ($w->capacity !== null && $count >= (int) $w->capacity)) {
                return null;
            }
            DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('account_id', $next)->update(['status' => 'registered']);

            return ['accountId' => $next, 'title' => $w->title];
        });
        if ($promoted) {
            $this->notify->notifyDecision($promoted['accountId'], 'workshop', ['title' => $promoted['title'], 'change' => 'promoted'],
                "workshop:{$id}:{$promoted['accountId']}:promoted");
        }
    }

    // ---------------------------------------------------------------- K-18
    private function coord(string $me): string
    {
        return $this->base->need($me, 'coordinator')['role'];
    }

    /** Yürütücü olabilecekler: etkin mentor görevi ya da süresi dolmamış Usta basamağı. */
    public function hosts(): array
    {
        $now = Clock::db();

        return DB::table('profiles as p')->join('accounts as a', 'a.id', '=', 'p.account_id')->where('a.status', 'active')
            ->where(fn ($q) => $q->whereExists(fn ($e) => $e->from('staff_roles as r')->whereColumn('r.account_id', 'p.account_id')
                ->where('r.role', 'mentor')->whereNull('r.revoked_at')->where(fn ($x) => $x->whereNull('r.valid_until')->orWhere('r.valid_until', '>', $now)))
                ->orWhereExists(fn ($e) => $e->from('account_crafts as c')->whereColumn('c.account_id', 'p.account_id')->where('c.rank', 'master')
                    ->where(fn ($x) => $x->whereNull('c.valid_until')->orWhere('c.valid_until', '>', $now))))
            ->orderBy('p.pen_name')->get(['p.account_id', 'p.pen_name'])
            ->map(fn ($h) => ['accountId' => $h->account_id, 'penName' => $h->pen_name])->all();
    }

    public function admin(string $me): array
    {
        $this->coord($me);
        $rows = $this->rows()->selectRaw("(SELECT COUNT(*) FROM workshop_registrations r WHERE r.workshop_id = w.id AND r.status = 'waitlisted') AS waitlisted")
            ->orderByDesc('w.starts_at')->limit(200)->get();
        $regs = DB::table('workshop_registrations as r')->join('profiles as p', 'p.account_id', '=', 'r.account_id')
            ->whereIn('r.workshop_id', $rows->pluck('id')->all() ?: [''])->where('r.status', 'registered')->orderBy('p.pen_name')
            ->get(['r.workshop_id', 'r.account_id', 'r.attended', 'p.pen_name']);

        return ['items' => $rows->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'host' => $r->host, 'startsAt' => Clock::parse($r->starts_at),
            'status' => $r->status, 'registered' => (int) $r->registered, 'waitlisted' => (int) $r->waitlisted, 'capacity' => self::int($r->capacity),
            'childAllowed' => self::childAllowed(self::int($r->min_age)), 'recordingUrl' => $r->recording_url,
            'attendees' => $regs->where('workshop_id', $r->id)->map(fn ($x) => ['accountId' => $x->account_id, 'penName' => $x->pen_name,
                'attended' => $x->attended === null ? null : (bool) $x->attended])->values()->all()])->all(),
            'hosts' => $this->hosts(),
            'languages' => DB::table('languages')->orderBy('code')->get(['code', 'name_native'])->map(fn ($l) => ['code' => $l->code, 'name' => $l->name_native])->all()];
    }

    /** Gövde: title, description, language, genre, minAge, maxAge, hostId, startsAt (DateTimeImmutable), durationMinutes, capacity, joinUrl. */
    public function create(string $me, array $b): void
    {
        $role = $this->coord($me);
        $title = Check::text($b['title'] ?? null, 'title', 3, 140);
        $desc = Check::optText($b['description'] ?? null, 'description', 2000);
        $lang = Check::text($b['language'] ?? null, 'language', 2, 10);
        $genre = Check::optText($b['genre'] ?? null, 'genre', 40);
        $min = Check::int($b['minAge'] ?? null, 'minAge', 10, 99);
        $max = Check::optInt($b['maxAge'] ?? null, 'maxAge', 10, 99);
        $host = Check::uuid($b['hostId'] ?? null, 'hostId');
        $starts = $b['startsAt'] ?? null;
        if (! $starts instanceof DateTimeImmutable) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['startsAt' => t('api.admin.dateField')]);
        }
        $dur = Check::int($b['durationMinutes'] ?? null, 'durationMinutes', 15, 480);
        $cap = Check::optInt($b['capacity'] ?? null, 'capacity', 1, 10000);
        $url = Check::https($b['joinUrl'] ?? null, 'joinUrl');
        if (! in_array($host, array_column($this->hosts(), 'accountId'), true)) {
            throw ApiError::make(422, 'validation', t('api.workshop.hostInvalid'), ['hostId' => t('api.workshop.hostField')]);
        }
        if ($max !== null && $max < $min) {
            throw ApiError::make(422, 'validation', t('api.workshop.ageRange'), ['maxAge' => t('api.workshop.ageRangeField')]);
        }
        if ($starts <= Clock::now()) {
            throw ApiError::make(422, 'validation', t('api.workshop.pastDate'), ['startsAt' => t('api.workshop.pastDateField')]);
        }
        if (! DB::table('languages')->where('code', $lang)->exists()) {
            throw ApiError::make(422, 'validation', t('api.workshop.language'), ['language' => t('api.admin.fieldChoice')]);
        }
        if ($genre !== null && ! DB::table('genres')->where('code', $genre)->exists()) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['genre' => t('api.admin.fieldChoice')]);
        }
        $season = $this->base->currentSeason() ?? throw ApiError::make(409, 'no_season', t('api.workshop.noSeason'))->withGap('no_season');
        DB::transaction(function () use ($me, $role, $season, $title, $desc, $lang, $genre, $min, $max, $host, $starts, $dur, $cap, $url) {
            $id = Secrets::uuid();
            DB::table('workshops')->insert(['id' => $id, 'season_id' => $season->id, 'title' => $title, 'description' => $desc,
                'language_code' => $lang, 'genre_code' => $genre, 'min_age' => $min, 'max_age' => $max, 'host_account_id' => $host,
                'starts_at' => Clock::db($starts), 'duration_minutes' => $dur, 'capacity' => $cap, 'join_url' => $url, 'created_by' => $me]);
            AdminBase::audit($me, $role, 'workshop.create', 'workshop', $id, ['new' => ['title' => $title, 'startsAt' => Clock::db($starts), 'hostId' => $host]]);
        });
    }

    private function load(string $id): object
    {
        return DB::table('workshops')->where('id', AdminBase::uuid($id))->first() ?? throw ApiError::notFound();
    }

    public function cancel(string $me, string $id, mixed $reason): void
    {
        $role = $this->coord($me);
        $reason = Check::reason($reason);
        $w = $this->load($id);
        $regs = DB::transaction(function () use ($me, $role, $w, $reason) {
            $n = DB::table('workshops')->where('id', $w->id)->where('status', 'scheduled')
                ->update(['status' => 'cancelled', 'cancelled_at' => Clock::db(), 'cancel_reason' => $reason]);
            if (! $n) {
                throw ApiError::make(409, 'workshop_closed', t('api.workshop.alreadyClosed'));
            }
            AdminBase::audit($me, $role, 'workshop.cancel', 'workshop', $w->id, ['reason' => $reason]);

            return DB::table('workshop_registrations')->where('workshop_id', $w->id)->whereIn('status', ['registered', 'waitlisted'])->pluck('account_id')->all();
        });
        foreach ($regs as $a) {
            $this->notify->notifyDecision($a, 'workshop', ['title' => $w->title, 'change' => 'cancelled'], "workshop:{$w->id}:{$a}:cancelled");
        }
    }

    public function recording(string $me, string $id, mixed $url): void
    {
        $role = $this->coord($me);
        $url = Check::https($url, 'url');
        $w = $this->load($id);
        if ($w->status === 'cancelled') {
            throw ApiError::make(409, 'workshop_closed', t('api.workshop.cancelledRecording'));
        }
        DB::transaction(function () use ($me, $role, $w, $url) {
            DB::table('workshops')->where('id', $w->id)->update(['recording_url' => $url]);
            AdminBase::audit($me, $role, 'workshop.recording', 'workshop', $w->id, ['old' => ['url' => $w->recording_url], 'new' => ['url' => $url]]);
        });
    }

    public function attendance(string $me, string $id, mixed $accountId, bool $attended): void
    {
        $this->coord($me);
        $account = Check::uuid($accountId, 'accountId');
        $w = $this->load($id);
        if (Clock::parse($w->starts_at) > Clock::now()) {
            throw ApiError::make(409, 'not_started', t('api.workshop.notStartedAttendance'));
        }
        $q = DB::table('workshop_registrations')->where('workshop_id', $w->id)->where('account_id', $account)->where('status', 'registered');
        if (! $q->exists()) {
            throw ApiError::notFound();
        }
        $q->update(['attended' => $attended]);
    }

    public function complete(string $me, string $id): void
    {
        $role = $this->coord($me);
        $w = $this->load($id);
        if ($w->status !== 'scheduled') {
            throw ApiError::make(409, 'workshop_closed', t('api.workshop.alreadyClosed'));
        }
        if (Clock::parse($w->starts_at) > Clock::now()) {
            throw ApiError::make(409, 'not_started', t('api.workshop.notStarted'));
        }
        if (self::childAllowed(self::int($w->min_age)) && ! $w->recording_url && ! $w->recording_media_id) {
            throw ApiError::make(409, 'recording_required', t('api.workshop.recordingRequired'));
        }
        DB::transaction(function () use ($me, $role, $w) {
            DB::table('workshops')->where('id', $w->id)->update(['status' => 'completed', 'completed_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'workshop.complete', 'workshop', $w->id);
        });
    }
}
