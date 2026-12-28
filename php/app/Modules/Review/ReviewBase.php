<?php

namespace App\Modules\Review;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Taxonomy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Yayın denetimi servislerinin ortak sorguları (review-base.ts): görev kontrolü, kurallar, süresi dolan kilitler. */
class ReviewBase
{
    /** Programın bugünkü sezonu ve denetim kuralları (hazırlıktaki ve arşivlenen hariç). */
    public function season(): array
    {
        $s = DB::table('seasons')->join('programs', 'programs.id', '=', 'seasons.program_id')
            ->where('programs.slug', config('qlm.default_program'))->whereNotIn('seasons.status', ['draft', 'archived'])
            ->orderByDesc('seasons.season_year')->first(['seasons.id', 'seasons.rules', 'seasons.writing_ends_at', 'seasons.completion_ends_at']);

        return ['id' => $s->id ?? null, 'rules' => ReviewRules::from($s->rules ?? null),
            'endsAt' => $s ? Clock::parse($s->completion_ends_at ?? $s->writing_ends_at) : null];
    }

    /** Hesabın geçerli görevleri (süresi dolmamış, geri alınmamış); askıdaki hesapta görev sayılmaz. */
    public function roles(string $accountId): Collection
    {
        $now = Clock::db();

        return DB::table('staff_roles')->join('accounts', 'accounts.id', '=', 'staff_roles.account_id')
            ->where('staff_roles.account_id', $accountId)->where('accounts.status', 'active')->whereNull('staff_roles.revoked_at')
            ->where(fn ($q) => $q->whereNull('staff_roles.valid_until')->orWhere('staff_roles.valid_until', '>', $now))
            ->get(['staff_roles.role', 'staff_roles.language_code', 'staff_roles.specialties', 'staff_roles.season_id'])
            ->map(function ($r) {
                $r->specialties = is_string($r->specialties) ? (json_decode($r->specialties, true) ?: []) : (array) ($r->specialties ?? []);

                return $r;
            });
    }

    /**
     * Görev yoksa 403. Dönen satırlar editörün dil ve uzmanlık kapsamını verir. Askıdaki hesabın görev yetkisi kullanılamaz.
     *
     * @return array{rows: Collection, has: \Closure(string):bool}
     */
    public function need(string $accountId, string ...$allowed): array
    {
        if (DB::table('accounts')->where('id', $accountId)->value('status') !== 'active') {
            throw ApiError::forbidden();
        }
        $mine = $this->roles($accountId);
        // Süperadmin kapsadığı görevleri (koordinatör, Üstad…) dil ve sezon sınırı olmadan taşır; editörlük kapsamda değildir.
        if ($mine->contains('role', 'superadmin')) {
            foreach (array_diff(Taxonomy::SUPERADMIN_COVERS, $mine->pluck('role')->all()) as $r) {
                $mine->push((object) ['role' => $r, 'language_code' => null, 'specialties' => [], 'season_id' => null]);
            }
        }
        $hit = $mine->filter(fn ($r) => in_array($r->role, $allowed, true))->values();
        if ($hit->isEmpty()) {
            throw ApiError::forbidden();
        }

        return ['rows' => $hit, 'has' => fn (string $r) => $hit->contains('role', $r)];
    }

    /** C2: işlem olmayan kilit düşer, gönderim kuyruğa döner. Süre sezon kuralından gelir. */
    public function releaseStale(): int
    {
        $cutoff = Clock::db(Clock::now()->modify('-'.(int) $this->season()['rules']['lockMinutes'].' minutes'));

        return DB::table('submissions')->where('status', 'in_review')->where('last_activity_at', '<', $cutoff)
            ->update(['status' => 'queued_review', 'assigned_editor_id' => null, 'assigned_at' => null]);
    }
}
