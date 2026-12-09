<?php

namespace App\Support;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * İtiraz süresi (C5, appeal-window.ts): kararın ya da yaptırımın sezonundaki `seasons.appeal_days`. Eser sezonu
 * bilinmiyorsa kararın verildiği tarihte yürürlükte olan sezon, o da yoksa en son sezon, o da yoksa 7 gün.
 * Süre bir kez burada hesaplanır; S-06, H-15 ve S-11 aynı yardımcıyı kullanır.
 */
final class AppealWindow
{
    /** @return array{days:int, until:DateTimeImmutable} */
    public static function of(?string $seasonId, DateTimeImmutable $decidedAt): array
    {
        $days = $seasonId ? DB::table('seasons')->where('id', $seasonId)->value('appeal_days') : null;
        $days ??= DB::table('seasons')->where(fn ($q) => $q->whereNull('writing_starts_at')
            ->orWhere('writing_starts_at', '<=', Clock::db($decidedAt)))->orderByDesc('season_year')->value('appeal_days');
        $days ??= DB::table('seasons')->orderByDesc('season_year')->value('appeal_days');
        $days = (int) ($days ?? 7);

        return ['days' => $days, 'until' => $decidedAt->modify("+{$days} days")];
    }

    /** Yaptırımın sezonu: konusu bir eserse eserin sezonu, değilse null (tarihe göre sezon seçilir). */
    public static function sanctionSeasonId(object $s): ?string
    {
        if (($s->subject_type ?? null) !== 'work' || ! ($s->subject_id ?? null)) {
            return null;
        }

        return DB::table('works')->where('id', $s->subject_id)->value('season_id');
    }
}
