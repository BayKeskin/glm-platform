<?php

namespace App\Modules\Admin;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** K-06: roller ve görevler (F2, roles.service.ts). Her değişiklik denetim kaydına yazılır. */
class RolesService
{
    /** Yalnızca koordinatörün verebildiği ve kaldırabildiği roller. Rol listesi role_definitions'tadır (RoleCatalog). */
    public const COORDINATOR_ONLY = ['ustad', 'coordinator'];

    /** Bu rolü yalnızca süperadmin verir ve kaldırır; kimse kendi süperadmin rolünü kaldıramaz. */
    public const SUPERADMIN = 'superadmin';

    private const ADULT_AGE = 18;

    /** Bu görevi alan hesap yarışma dışı işaretlenir ve iki adımlı doğrulama beklenir (F2). */
    private const NONCOMPETING = ['superadmin', 'editor', 'judge', 'coordinator', 'ustad', 'board_member', 'data_officer'];

    private const CONTEST_STATUSES = ['draft', 'active', 'completed', 'incomplete'];

    public function __construct(private readonly AdminBase $base) {}

    public function page(string $me): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $rows = DB::table('staff_roles as sr')->join('profiles as p', 'p.account_id', '=', 'sr.account_id')->join('accounts as a', 'a.id', '=', 'sr.account_id')
            ->leftJoin('seasons as s', 's.id', '=', 'sr.season_id')->whereNull('sr.revoked_at')
            ->where(fn ($q) => $q->whereNull('sr.valid_until')->orWhere('sr.valid_until', '>', Clock::db()))
            ->orderBy('sr.role')->orderBy('p.pen_name')
            ->get(['sr.id', 'sr.account_id', 'p.pen_name', 'sr.role', 'sr.language_code', 'sr.craft_code', 'sr.specialties', 'sr.valid_from',
                'sr.valid_until', 'a.two_factor_enabled', 'a.is_noncompeting', 'a.email', 's.season_year']);
        $teachers = DB::table('institution_members as m')->join('institutions as i', 'i.id', '=', 'm.institution_id')
            ->join('profiles as p', 'p.account_id', '=', 'm.account_id')->where('m.member_role', 'teacher')->whereNull('m.approved_at')
            ->get(['m.institution_id', 'm.account_id', 'p.pen_name', 'i.name']);
        $insts = DB::table('institutions')->whereNull('verified_at')->get(['id', 'name']);

        return ['items' => $rows->map(fn ($x) => ['id' => $x->id, 'accountId' => $x->account_id, 'penName' => $x->pen_name, 'role' => $x->role,
            'languageCode' => $x->language_code, 'craftCode' => $x->craft_code, 'seasonYear' => $x->season_year === null ? null : (int) $x->season_year,
            'specialties' => AdminBase::json($x->specialties), 'validFrom' => Clock::parse($x->valid_from), 'validUntil' => Clock::parse($x->valid_until),
            'twoFactor' => (bool) $x->two_factor_enabled, 'noncompeting' => (bool) $x->is_noncompeting])->all(),
            'pending' => [...$teachers->map(fn ($t) => ['kind' => 'teacher', 'id' => "{$t->institution_id}:{$t->account_id}", 'name' => $t->pen_name, 'who' => $t->name])->all(),
                ...$insts->map(fn ($i) => ['kind' => 'institution', 'id' => $i->id, 'name' => $i->name, 'who' => null])->all()],
            'canGrantUstad' => ($r['has'])('coordinator'), 'canGrantSuper' => $r['role'] === self::SUPERADMIN, 'seasonId' => $this->base->currentSeason()?->id,
            'definitions' => $this->definitions($rows), 'staff' => self::staff($rows), 'tags' => RoleCatalog::tags(), 'actingRole' => $r['role']];
    }

    /**
     * Görevliler: her hesap bir kez, rumuz, e-posta ve etkin rolleriyle (Hocam, 2026-12-19). Görev 18 yaş altına verilmez;
     * e-posta yalnızca bu ekranda, Üstad ve koordinatöre döner.
     */
    private static function staff(Collection $rows): array
    {
        return $rows->groupBy('account_id')->map(fn ($g) => ['accountId' => $g->first()->account_id, 'penName' => $g->first()->pen_name,
            'email' => $g->first()->email, 'roles' => $g->pluck('role')->unique()->values()->all()])
            ->sortBy('penName', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** Tanımlı roller, her rolde etkin kaç kişi olduğu ve kimler olduğu (rumuz). */
    private function definitions(Collection $rows): array
    {
        $members = $rows->groupBy('role')->map(fn ($g) => $g->pluck('pen_name')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all());
        $counts = DB::table('staff_roles')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))
            ->groupBy('role')->selectRaw('role, COUNT(DISTINCT account_id) AS n')->pluck('n', 'role');

        return array_map(fn ($d) => ['code' => $d->code, 'name' => $d->name, 'system' => (bool) $d->is_system,
            'people' => (int) ($counts[$d->code] ?? 0), 'members' => $members[$d->code] ?? []], RoleCatalog::all());
    }

    /** Yeni rol tanımı (Üstad ya da koordinatör); denetim kaydına yazılır. */
    public function define(string $me, mixed $name): string
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');

        return RoleCatalog::define($me, $r['role'], $name);
    }

    private function account(mixed $penName): object
    {
        $pen = Check::text($penName, 'penName', 2, 60);
        $a = DB::table('profiles as p')->join('accounts as a', 'a.id', '=', 'p.account_id')->where('p.pen_name', $pen)
            ->first(['a.id', 'a.status', 'a.is_noncompeting', 'a.birth_date']);
        if (($a->status ?? null) !== 'active') {
            throw ApiError::make(404, 'not_found', t('api.roles.noAccount'), ['penName' => t('api.roles.noAccountField')]);
        }

        return $a;
    }

    private static function conflict(): ApiError
    {
        return ApiError::make(409, 'role_conflict', t('api.roles.editorJudge'));
    }

    /** Gövde: penName, role, languageCode?, craftCode?, specialties[], seasonScoped, validUntil (DateTimeImmutable|null), moveWorksOutOfContest. */
    public function grant(string $me, array $b): void
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $role = Check::enum($b['role'] ?? null, 'role', RoleCatalog::codes());
        $lang = Check::optText($b['languageCode'] ?? null, 'languageCode', 8, 2);
        // "Uzmanlık alanı" (craft) ayrı alan olarak kaldırıldı; eski çağrılar için kabul edilir.
        $craft = Check::optText($b['craftCode'] ?? null, 'craftCode', 40);
        $specInputs = RoleCatalog::parseTags($b['specialties'] ?? []);
        $until = $b['validUntil'] ?? null;
        $scoped = Check::bool($b['seasonScoped'] ?? false);
        $move = Check::bool($b['moveWorksOutOfContest'] ?? false);
        if ($role === 'ustad' && ! ($r['has'])('coordinator')) {
            throw ApiError::make(403, 'forbidden', t('api.roles.ustadOnlyCoordinator'));
        }
        // Koordinatör Üstad'ı atayan üst görevdir; Üstad kendine ya da başkasına koordinatörlük veremez.
        if ($role === 'coordinator' && ! ($r['has'])('coordinator')) {
            throw ApiError::make(403, 'forbidden', t('api.roles.coordinatorOnlyCoordinator'));
        }
        if ($role === self::SUPERADMIN) {
            if ($r['role'] !== self::SUPERADMIN) {
                throw ApiError::make(403, 'forbidden', t('api.roles.superadminOnly'));
            }
            // Süresi dolup yönetimi kilitlemesin: süperadmin rolü sezona ve bitiş tarihine bağlanmaz.
            $until = null;
            $scoped = false;
        }
        $target = $this->account($b['penName'] ?? null);
        // Karar (Hocam): görevli kendine görev veremez.
        if ($target->id === $me) {
            throw ApiError::make(403, 'self_grant', t('api.roles.selfGrant'));
        }
        // Karar (Hocam): 18 yaş altındaki hesaba görev verilmez.
        if (ReaderBase::age((string) $target->birth_date) < self::ADULT_AGE) {
            throw ApiError::make(409, 'minor_account', t('api.roles.minor'), ['penName' => t('api.roles.minorField')]);
        }
        $season = $this->base->currentSeason();
        $seasonId = $scoped && $season ? $season->id : null;
        // Aynı sezonda editör ve hakem birlikte olamaz (veritabanı da engeller).
        $other = ['editor' => 'judge', 'judge' => 'editor'][$role] ?? null;
        if ($other && DB::table('staff_roles')->where('account_id', $target->id)->where('role', $other)->whereNull('revoked_at')
            ->when($seasonId, fn ($q) => $q->where(fn ($q2) => $q2->whereNull('season_id')->orWhere('season_id', $seasonId)))->exists()) {
            throw self::conflict();
        }
        // Yarışan eseri olan kişi: eser yarışma dışına alınmadan görev verilmez.
        $noncomp = in_array($role, self::NONCOMPETING, true);
        $mine = $noncomp && $season ? DB::table('works')->where('author_account_id', $target->id)->where('is_noncompeting', false)
            ->whereIn('status', self::CONTEST_STATUSES)->where('season_id', $season->id)->pluck('id')->all() : [];
        if ($mine && ! $move) {
            throw ApiError::make(409, 'has_competing_work', t('api.roles.competingWork', ['n' => count($mine)]),
                ['moveWorksOutOfContest' => t('api.roles.confirmNeeded')]);
        }
        // İlk görevini alan hesabın açık oturumları ikinci adım olmadan açılmıştı (F2): kapatılır, yeniden girişte ikinci adım istenir.
        $wasStaff = $this->base->roles($target->id)->isNotEmpty();
        $program = $this->base->program();
        try {
            DB::transaction(function () use ($wasStaff, $target, $role, $program, $seasonId, $lang, $craft, $specInputs, $until, $me, $noncomp, $mine, $r) {
                // Yazılan her uzmanlık alanı etiket olur; görev etiket kodlarını tutar.
                $specs = RoleCatalog::resolveTags($specInputs, $me);
                if (! $wasStaff) {
                    DB::table('sessions')->where('account_id', $target->id)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
                }
                $id = Secrets::uuid();
                DB::table('staff_roles')->insert(['id' => $id, 'account_id' => $target->id, 'role' => $role, 'program_id' => $program->id,
                    'season_id' => $seasonId, 'language_code' => $lang, 'craft_code' => $craft, 'specialties' => json_encode($specs, JSON_UNESCAPED_UNICODE),
                    'valid_from' => Clock::db(), 'valid_until' => $until ? Clock::db($until) : null, 'granted_by' => $me]);
                if ($noncomp) {
                    DB::table('accounts')->where('id', $target->id)->update(['is_noncompeting' => true, 'noncompeting_reason' => "Görev: {$role}"]);
                    if ($mine) {
                        DB::table('works')->whereIn('id', $mine)->update(['is_noncompeting' => true]);
                    }
                }
                AdminBase::audit($me, $r['role'], 'role.grant', 'account', $target->id, ['new' => ['role' => $role, 'season' => $seasonId,
                    'language' => $lang, 'specialties' => $specs, 'roleId' => $id]]);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'editor_judge_overlap')) {
                throw self::conflict();
            }
            throw $e;
        }
    }

    /**
     * Verilmiş rolün uzmanlık alanlarını değiştirir (rol kaldırılmaz, bekleyen işler yerinde kalır). Yetki sınırları rol
     * vermeyle aynıdır; kimse kendi uzmanlığını değiştiremez (ilmî onay gibi yetkiler uzmanlığa bağlıdır).
     */
    public function setSpecialties(string $me, string $roleId, mixed $specialties, string $field = 'specialties'): void
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $inputs = RoleCatalog::parseTags($specialties, $field);
        DB::transaction(function () use ($me, $r, $roleId, $inputs) {
            $row = DB::table('staff_roles')->where('id', AdminBase::uuid($roleId))->whereNull('revoked_at')
                ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))
                ->lockForUpdate()->first(['id', 'account_id', 'role', 'specialties'])
                ?? throw ApiError::make(404, 'not_found', t('api.roles.roleNotFound'));
            if ($row->account_id === $me) {
                throw ApiError::make(403, 'self_grant', t('api.roles.selfGrant'));
            }
            if (in_array($row->role, self::COORDINATOR_ONLY, true) && ! ($r['has'])('coordinator')) {
                throw ApiError::make(403, 'forbidden', t($row->role === 'ustad' ? 'api.roles.ustadOnlyCoordinator' : 'api.roles.coordinatorOnlyCoordinator'));
            }
            if ($row->role === self::SUPERADMIN && $r['role'] !== self::SUPERADMIN) {
                throw ApiError::make(403, 'forbidden', t('api.roles.superadminOnly'));
            }
            $old = AdminBase::json($row->specialties);
            $new = RoleCatalog::resolveTags($inputs, $me);
            if (! array_diff($old, $new) && ! array_diff($new, $old)) {
                throw ApiError::make(409, 'no_change', t('api.roles.specialtiesSame'));
            }
            DB::table('staff_roles')->where('id', $row->id)->update(['specialties' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
            AdminBase::audit($me, $r['role'], 'role.specialties', 'account', $row->account_id, ['old' => ['specialties' => $old],
                'new' => ['role' => $row->role, 'roleId' => $row->id, 'specialties' => $new]]);
        });
    }

    public function revoke(string $me, string $roleId, mixed $reason): void
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $reason = Check::reason($reason);
        $row = DB::table('staff_roles')->where('id', AdminBase::uuid($roleId))->whereNull('revoked_at')->first(['id', 'account_id', 'role'])
            ?? throw ApiError::make(404, 'not_found', t('api.roles.roleNotFound'));
        if (in_array($row->role, self::COORDINATOR_ONLY, true) && ! ($r['has'])('coordinator')) {
            throw ApiError::make(403, 'forbidden', t($row->role === 'ustad' ? 'api.roles.ustadRevoke' : 'api.roles.coordinatorRevoke'));
        }
        if ($row->role === self::SUPERADMIN) {
            if ($r['role'] !== self::SUPERADMIN) {
                throw ApiError::make(403, 'forbidden', t('api.roles.superadminOnly'));
            }
            if ($row->account_id === $me) {
                throw ApiError::make(409, 'self_revoke', t('api.roles.superadminSelf'));
            }
        }
        DB::transaction(function () use ($row, $reason, $me, $r) {
            if ($row->role === self::SUPERADMIN) {
                // Eşzamanlı iki kaldırma sistemi süperadminsiz bırakamaz: satırlar kilitlenir ve işlemi yapanın rolü yeniden bakılır.
                $live = DB::table('staff_roles')->where('role', self::SUPERADMIN)->whereNull('revoked_at')->lockForUpdate()->pluck('account_id');
                if (! $live->contains($me)) {
                    throw ApiError::forbidden();
                }
            }
            if ($row->role === 'coordinator') {
                // Etkin koordinatör satırları kilitlenir: eşzamanlı iki kaldırma son koordinatörü de düşüremez.
                $live = DB::table('staff_roles')->where('role', 'coordinator')->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))->lockForUpdate()->pluck('id');
                if ($live->reject(fn ($id) => $id === $row->id)->isEmpty()) {
                    throw ApiError::make(409, 'last_coordinator', t('api.roles.lastCoordinator'));
                }
            }
            if (! DB::table('staff_roles')->where('id', $row->id)->whereNull('revoked_at')->update(['revoked_at' => Clock::db(), 'revoke_reason' => $reason])) {
                throw ApiError::make(404, 'not_found', t('api.roles.roleNotFound'));
            }
            // Görevden alınan editörün açık kuyruğu boşaltılır; gönderimler yeniden sıraya girer (F2).
            if ($row->role === 'editor') {
                DB::table('submissions')->where('assigned_editor_id', $row->account_id)->where('status', 'in_review')
                    ->update(['status' => 'queued_review', 'assigned_editor_id' => null, 'assigned_at' => null]);
            }
            AdminBase::audit($me, $r['role'], 'role.revoke', 'account', $row->account_id, ['old' => ['role' => $row->role, 'roleId' => $row->id], 'reason' => $reason]);
        });
    }

    public function verify(string $me, array $b): void
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $kind = Check::enum($b['kind'] ?? null, 'kind', ['teacher', 'institution']);
        $id = (string) ($b['id'] ?? '');
        DB::transaction(function () use ($kind, $id, $me, $r) {
            if ($kind === 'institution') {
                if (! DB::table('institutions')->where('id', AdminBase::uuid($id))->whereNull('verified_at')->update(['verified_at' => Clock::db(), 'verified_by' => $me])) {
                    throw ApiError::make(404, 'not_found', t('api.roles.institutionNotFound'));
                }
                AdminBase::audit($me, $r['role'], 'institution.verify', 'institution', $id);

                return;
            }
            [$inst, $acc] = array_pad(explode(':', $id, 2), 2, '');
            if (! DB::table('institution_members')->where('institution_id', AdminBase::uuid($inst))->where('account_id', AdminBase::uuid($acc))
                ->whereNull('approved_at')->update(['approved_at' => Clock::db()])) {
                throw ApiError::make(404, 'not_found', t('api.roles.teacherNotFound'));
            }
            AdminBase::audit($me, $r['role'], 'teacher.verify', 'account', $acc, ['new' => ['institution' => $inst]]);
        });
    }

    public function noncompeting(string $me, array $b): void
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $reason = Check::reason($b['reason'] ?? null);
        $target = $this->account($b['penName'] ?? null);
        DB::transaction(function () use ($target, $reason, $me, $r) {
            DB::table('accounts')->where('id', $target->id)->update(['is_noncompeting' => true, 'noncompeting_reason' => $reason]);
            AdminBase::audit($me, $r['role'], 'account.noncompeting', 'account', $target->id, ['reason' => $reason]);
        });
    }
}
