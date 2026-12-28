<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use App\Support\Taxonomy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Yönetim servislerinin ortak işleri (admin-base.ts): görev denetimi, denetim kaydı, program ve sezon.
 * Askıdaki hesap okur olarak oturum açabilir ama yönetim yetkisi kullanamaz: görevler yalnızca etkin hesapta sayılır.
 */
class AdminBase
{
    public const SEQUENCE = ['draft', 'announced', 'writing', 'completion', 'reading', 'judging', 'results', 'archived'];

    /** Geçişin tarih alanı: dönem bu alandaki ana ulaşınca takvim bir sonrakine geçirir. */
    public const BOUNDARY = ['draft' => 'announce_at', 'announced' => 'writing_starts_at', 'writing' => 'writing_ends_at',
        'completion' => 'completion_ends_at', 'reading' => 'reading_ends_at', 'judging' => 'judging_ends_at', 'results' => 'results_at'];

    public static function nextOf(string $s): ?string
    {
        $i = array_search($s, self::SEQUENCE, true);

        return $i === false ? null : (self::SEQUENCE[$i + 1] ?? null);
    }

    public static function uuid(string $v): string
    {
        return Secrets::isUuid($v) ? $v : throw ApiError::notFound();
    }

    /** Çok dilli alan: istenen dil, yoksa ilk değer. */
    public static function tr(mixed $i18n, string $lang = 'tr'): string
    {
        $o = is_string($i18n) ? (json_decode($i18n, true) ?: []) : (array) ($i18n ?? []);

        return (string) ($o[$lang] ?? (array_values($o)[0] ?? ''));
    }

    public static function json(mixed $v): array
    {
        return is_string($v) ? (json_decode($v, true) ?: []) : (array) ($v ?? []);
    }

    /** Geçerli görevler (etkin hesap, geri alınmamış, süresi dolmamış). */
    public function roles(string $accountId)
    {
        return DB::table('staff_roles')->join('accounts', 'accounts.id', '=', 'staff_roles.account_id')
            ->where('staff_roles.account_id', $accountId)->where('accounts.status', 'active')->whereNull('staff_roles.revoked_at')
            ->where(fn ($q) => $q->whereNull('staff_roles.valid_until')->orWhere('staff_roles.valid_until', '>', Clock::db()))
            ->get(['staff_roles.id', 'staff_roles.role', 'staff_roles.language_code', 'staff_roles.specialties', 'staff_roles.season_id'])
            ->map(function ($r) {
                $r->specialties = self::json($r->specialties);

                return $r;
            });
    }

    /**
     * Görev yoksa 403. `role` verilen görevlerden en yetkilisi (koordinatör ve Üstad önce).
     *
     * @return array{role:string, has:\Closure(string):bool, theology:bool}
     */
    public function need(string $accountId, string ...$allowed): array
    {
        $mine = $this->roles($accountId);
        $rows = $mine->filter(fn ($r) => in_array($r->role, $allowed, true))->values();
        // Süperadmin kapsadığı görevlerin yetkisini taşır; denetim kaydına kendi rolüyle geçer.
        if ($mine->contains('role', 'superadmin') && array_intersect($allowed, Taxonomy::SUPERADMIN_COVERS)) {
            return ['role' => 'superadmin', 'has' => fn (string $r) => in_array($r, Taxonomy::SUPERADMIN_COVERS, true) || $rows->contains('role', $r),
                'theology' => self::theology($rows)];
        }
        if ($rows->isEmpty()) {
            throw ApiError::forbidden();
        }
        $order = ['coordinator', 'ustad', ...$allowed];
        $role = $rows->sortBy(fn ($r) => array_search($r->role, $order, true))->first()->role;

        return ['role' => $role, 'has' => fn (string $r) => $rows->contains('role', $r),
            'theology' => self::theology($rows)];
    }

    private static function theology(Collection $rows): bool
    {
        return $rows->contains(fn ($x) => $x->role === 'board_member' && in_array('theology', $x->specialties, true));
    }

    /** Hesapta kaldırılmamış süperadmin rolü var mı (hesap askıda olsa da). */
    public static function isSuperadmin(string $accountId): bool
    {
        return DB::table('staff_roles')->where('account_id', $accountId)->where('role', 'superadmin')->whereNull('revoked_at')->exists();
    }

    /** Süperadmin hesabı askıya alınamaz ve silinemez: önce başka bir süperadmin rolü kaldırır (kilitlenme koruması). */
    public static function protectSuperadmin(string $accountId): void
    {
        if (self::isSuperadmin($accountId)) {
            throw ApiError::make(409, 'superadmin_protected', t('api.users.superProtected'));
        }
    }

    /** Denetim kaydı (geniş yetkili işlemler). Kayıt değiştirilemez; düzeltme yeni kayıttır. */
    public static function audit(?string $actor, string $role, string $action, string $type, ?string $id, array $o = []): void
    {
        $enc = fn ($v) => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE);
        DB::table('audit_log')->insert(['actor_account_id' => $actor, 'actor_role' => $role, 'action' => $action, 'subject_type' => $type,
            'subject_id' => $id, 'old_data' => array_key_exists('old', $o) ? $enc($o['old']) : null,
            'new_data' => array_key_exists('new', $o) ? $enc($o['new']) : null, 'reason' => $o['reason'] ?? null, 'created_at' => Clock::db()]);
    }

    public function program(): object
    {
        return DB::table('programs')->where('slug', config('qlm.default_program'))->first() ?? throw ApiError::notFound();
    }

    /** Sezon ve programın saat dilimi (tz). Başka programın sezonu 404. */
    public function season(string $id): object
    {
        $s = DB::table('seasons')->join('programs', 'programs.id', '=', 'seasons.program_id')
            ->where('seasons.id', self::uuid($id))->where('programs.slug', config('qlm.default_program'))
            ->first(['seasons.*', 'programs.timezone as tz']);

        return $s ?? throw ApiError::notFound();
    }

    /** Bugünkü sezon: sürmekte olan, yoksa ilan edilmiş, yoksa hazırlıktaki; hepsi arşivdeyse en yenisi. */
    public function currentSeason(): ?object
    {
        $rows = DB::table('seasons')->where('program_id', $this->program()->id)->orderByDesc('season_year')->get();
        foreach (['writing', 'completion', 'reading', 'judging', 'results', 'announced', 'draft'] as $st) {
            if ($hit = $rows->firstWhere('status', $st)) {
                return $hit;
            }
        }

        return $rows->first();
    }
}
