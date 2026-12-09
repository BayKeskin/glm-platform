<?php

namespace App\Modules\Admin;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Kategorinin uzman editör durumu (F1, experts.ts). Her kategoride dilinde editör ve ayet-hadis için ilahiyat editörü
 * gerekir; ilkokul ve ortaokulda ayrıca pedagoji editörü.
 */
final class Experts
{
    /** @return array<string, array{editorCount:int, missing:string[]}> kategori kimliğine göre */
    public static function of(string $seasonId, iterable $cats): array
    {
        $editors = DB::table('staff_roles')->where('role', 'editor')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))
            ->where(fn ($q) => $q->whereNull('season_id')->orWhere('season_id', $seasonId))
            ->get(['language_code', 'specialties'])->map(fn ($e) => ['lang' => $e->language_code, 'sp' => AdminBase::json($e->specialties)]);
        $out = [];
        foreach ($cats as $c) {
            $mine = $editors->filter(fn ($e) => ! $e['lang'] || $e['lang'] === $c->language_code);
            $has = fn ($s) => $mine->contains(fn ($e) => in_array($s, $e['sp'], true));
            $missing = [];
            if ($mine->isEmpty()) {
                $missing[] = 'editor';
            }
            if (in_array($c->level_code, ['primary', 'middle'], true) && ! $has('pedagogy')) {
                $missing[] = 'pedagogy';
            }
            if (! $has('theology')) {
                $missing[] = 'theology';
            }
            $out[$c->id] = ['editorCount' => $mine->count(), 'missing' => $missing];
        }

        return $out;
    }
}
