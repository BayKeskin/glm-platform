<?php

namespace App\Modules\Reader;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * D7 düzenli okur rozetleri (badge.service.ts). Bir gün, doğrulanmış okuma süresi (reader_daily_activity, yalnızca
 * ilerleme bildirimiyle artar) sezon kuralındaki eşiği geçince sayılır. Toplam gün sayılır, seri aranmaz. Rozetler
 * sezonluktur; basamaklar ve ağırlıklar badges tablosundadır. O-14 ekranı page().
 */
class BadgeService
{
    public function __construct(private readonly ReaderBase $base) {}

    /** @return array{season:?object, days:int, dayMinutes:int|float} */
    public function daysRead(string $viewerId): array
    {
        $season = $this->base->season();
        $rules = $this->base->rules();
        if (! $season) {
            return ['season' => null, 'days' => 0, 'dayMinutes' => $rules['badgeDayMinutes']];
        }
        $from = $season->writing_starts_at ? ReaderBase::dayIn($season->timezone, Clock::parse($season->writing_starts_at))
            : $season->season_year.'-01-01';
        $days = DB::table('reader_daily_activity')->where('account_id', $viewerId)->where('activity_date', '>=', $from)
            ->where('active_seconds', '>=', $rules['badgeDayMinutes'] * 60)->count();

        return ['season' => $season, 'days' => $days, 'dayMinutes' => $rules['badgeDayMinutes']];
    }

    /** Okuma bildiriminden sonra çağrılır: ulaşılan basamakların rozeti verilir (tekrar verilmez). */
    public function award(string $viewerId): void
    {
        ['season' => $season, 'days' => $days] = $this->daysRead($viewerId);
        if (! $season || $days === 0) {
            return;
        }
        $due = DB::table('badges')->where('required_days', '<=', $days)->pluck('code');
        if ($due->isNotEmpty()) {
            DB::table('account_badges')->insertOrIgnore($due->map(fn ($c) => ['account_id' => $viewerId, 'badge_code' => $c,
                'season_id' => $season->id, 'earned_at' => Clock::db()])->all());
        }
    }

    /** O-14: sezonun rozetleri, okunan gün ve oy ağırlığı. Çocuk ekranında kaçırma dili ve kalan gün gösterilmez. */
    public function page(string $viewerId): array
    {
        ['season' => $season, 'days' => $days, 'dayMinutes' => $dayMinutes] = $this->daysRead($viewerId);
        $age = $this->base->viewerAge($viewerId);
        $suspended = $this->base->fraudSanctioned($viewerId);
        $at = $season ? DB::table('account_badges')->where('account_id', $viewerId)->where('season_id', $season->id)
            ->pluck('earned_at', 'badge_code')->all() : [];
        $badges = DB::table('badges')->orderBy('tier')->get()->map(fn ($b) => ['code' => $b->code, 'name' => ReaderBase::i18n($b->name_i18n),
            'tier' => (int) $b->tier, 'requiredDays' => (int) $b->required_days, 'voteWeight' => (float) $b->vote_weight,
            'earnedAt' => isset($at[$b->code]) ? Clock::parse($at[$b->code]) : null])->all();
        $next = collect($badges)->first(fn ($b) => ! $b['earnedAt']);
        $best = max([1.0, ...array_map(fn ($b) => $b['voteWeight'], array_filter($badges, fn ($b) => $b['earnedAt']))]);
        $child = $age !== null && $age < 18;

        return ['seasonYear' => $season ? (int) $season->season_year : null, 'child' => $child, 'daysRead' => $days, 'dayMinutes' => $dayMinutes,
            'badges' => $badges, 'next' => $next && ! $child ? ['name' => $next['name'], 'daysLeft' => max(0, $next['requiredDays'] - $days)] : null,
            'voteWeight' => $suspended ? 1.0 : $best, 'weightSuspended' => $suspended && $best > 1];
    }
}
