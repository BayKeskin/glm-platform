<?php

namespace App\Modules\Works;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Stüdyo servislerinin ortak sorguları (works-base.ts): hesap, sezon dönemi, eser sahipliği, yaptırım. */
class WorksBase
{
    /** @return array{id:string, status:string, age:int, timezone:string, isNoncompeting:bool, language:string} */
    public function author(string $accountId): array
    {
        $a = DB::table('accounts')->where('id', $accountId)->first(['id', 'status', 'birth_date', 'timezone', 'is_noncompeting', 'ui_language'])
            ?? throw ApiError::unauthorized();

        return ['id' => $a->id, 'status' => $a->status, 'age' => ReaderBase::age($a->birth_date), 'timezone' => $a->timezone,
            'isNoncompeting' => (bool) $a->is_noncompeting, 'language' => $a->ui_language];
    }

    /** Programın saat dilimi: gün ve hafta sınırları bununla çizilir. */
    public function timezone(): string
    {
        return DB::table('programs')->where('slug', config('qlm.default_program'))->value('timezone') ?? 'Europe/Istanbul';
    }

    public function phaseOf(object $s, ?DateTimeImmutable $now = null): string
    {
        $t = ($now ?? Clock::now())->getTimestamp();
        $at = fn ($d) => $d ? Clock::parse($d)->getTimestamp() : null;
        $ws = $at($s->writing_starts_at);
        $we = $at($s->writing_ends_at);
        $ce = $at($s->completion_ends_at) ?? $we;
        if (in_array($s->status, ['draft', 'announced'], true)) {
            return 'not_open';
        }
        if (in_array($s->status, ['writing', 'completion'], true)) {
            if ($ws !== null && $t < $ws) {
                return 'not_open';
            }
            if ($we !== null && $t <= $we && $s->status === 'writing') {
                return 'writing';
            }
            if ($ce !== null && $t <= $ce) {
                return 'completion';
            }

            return $we === null && $ce === null && $s->status === 'writing' ? 'writing' : 'closed';
        }

        return 'closed';
    }

    /** @return array{season:object, rules:array, phase:string, info:array} */
    public function ctx(object $s, ?DateTimeImmutable $now = null): array
    {
        $now ??= Clock::now();
        $phase = $this->phaseOf($s, $now);
        $end = match ($phase) {
            'writing' => $s->writing_ends_at,
            'completion' => $s->completion_ends_at ?? $s->writing_ends_at,
            default => null,
        };

        return [
            'season' => $s,
            'rules' => StudioRules::from($s->rules),
            'phase' => $phase,
            'info' => [
                'name' => ReaderBase::i18n($s->name_i18n),
                'phase' => $phase,
                'opensAt' => $phase === 'not_open' ? Clock::parse($s->writing_starts_at) : null,
                'writingEndsAt' => Clock::parse($s->writing_ends_at),
                'completionEndsAt' => Clock::parse($s->completion_ends_at),
                'daysLeft' => $end ? max(0, (int) ceil((Clock::parse($end)->getTimestamp() - $now->getTimestamp()) / 86400)) : null,
            ],
        ];
    }

    /** Programın bugün geçerli sezonu: hazırlıktaki hariç, arşivlenmemiş en yeni. */
    public function currentSeason(): ?array
    {
        $s = DB::table('seasons')->join('programs', 'programs.id', '=', 'seasons.program_id')
            ->where('programs.slug', config('qlm.default_program'))->whereNotIn('seasons.status', ['draft', 'archived'])
            ->orderByDesc('seasons.season_year')->select('seasons.*')->first();

        return $s ? $this->ctx($s) : null;
    }

    public function seasonOf(?string $id): ?array
    {
        $s = $id ? DB::table('seasons')->where('id', $id)->first() : null;

        return $s ? $this->ctx($s) : null;
    }

    /** Yazarın kendi eseri; başkasınınki ya da yoksa 404 (varlığı sızmaz). */
    public function ownWork(string $accountId, string $workId, bool $lock = false): object
    {
        $q = DB::table('works')->where('id', $workId)->where('author_account_id', $accountId);

        return ($lock ? $q->lockForUpdate() : $q)->first() ?? throw ApiError::notFound();
    }

    /** Hesap askıda ya da yaptırım altındaysa gönderim kapalıdır: 'suspended' | 'banned' | null. */
    public function block(string $accountId, string $status): ?string
    {
        if ($status === 'suspended') {
            return 'suspended';
        }
        $now = Clock::db();
        $kind = DB::table('sanctions')->where('account_id', $accountId)->whereIn('kind', ['suspension', 'next_season_ban'])
            ->whereNull('lifted_at')->where('starts_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))->value('kind');

        return $kind === null ? null : ($kind === 'suspension' ? 'suspended' : 'banned');
    }

    /** @return array<string,bool> */
    public function excludedDays(?string $seasonId): array
    {
        if (! $seasonId) {
            return [];
        }

        return DB::table('season_excluded_days')->where('season_id', $seasonId)->pluck('excluded_on')
            ->mapWithKeys(fn ($d) => [substr((string) $d, 0, 10) => true])->all();
    }

    public static function levelAllowed(int $age, int $readerMinAge): bool
    {
        return $readerMinAge <= $age;
    }

    /**
     * Çeviri eserine bölüm yazmak ve göndermek yalnızca etkin üstlenme varken olur (translation-guard.ts).
     * Çeviri olmayan eserde bir şey yapmaz.
     */
    public function assertTranslationOpen(object $w): void
    {
        if (! $w->original_work_id) {
            return;
        }
        if (! DB::table('translation_claims')->where('translation_work_id', $w->id)->where('status', 'active')->exists()) {
            throw ApiError::make(409, 'translation_closed', t('api.studio.translationClosed'));
        }
    }

    /**
     * Ortak eserde gönderimden önce: herkes kabul etmiş, paylar yüzde yüz; sonra paylar kilitlenir (contributors-guard.ts).
     * Ortak eser değilse bir şey yapmaz.
     */
    public function assertContributorsReady(string $workId, DateTimeImmutable $now): void
    {
        $rows = DB::table('work_contributors')->where('work_id', $workId)->whereIn('status', ['invited', 'accepted'])
            ->get(['is_lead', 'status', 'share_bp', 'shares_locked_at']);
        if (! $rows->contains(fn ($r) => ! $r->is_lead)) {
            return;
        }
        if ($rows->contains('status', 'invited')) {
            throw ApiError::make(409, 'contributors_pending', t('api.studio.contributorsPending'));
        }
        if ((int) $rows->sum('share_bp') !== 10000) {
            throw ApiError::make(422, 'shares', t('api.studio.shares'));
        }
        if ($rows->every(fn ($r) => $r->shares_locked_at)) {
            return;
        }
        try {
            DB::table('work_contributors')->where('work_id', $workId)->where('status', 'accepted')->whereNull('shares_locked_at')
                ->update(['shares_locked_at' => Clock::db($now)]);
        } catch (QueryException $e) {
            ContributorsService::mapDbError($e);
        }
    }

    /** Eser ve bölümlerden düzenlilik: gönderim günleri, kesinti ve tempo. */
    public function cadenceOf(object $w, iterable $parts, string $tz, ?array $season, string $today): array
    {
        $days = [];
        foreach ($parts as $p) {
            if ($p->first_submitted_at) {
                $days[] = StudioRules::dayIn($tz, $p->first_submitted_at);
            } elseif ($p->status === 'scheduled' && $p->scheduled_for) {
                $days[] = StudioRules::dayIn($tz, $p->scheduled_for);
            }
        }

        return StudioRules::cadence($today, $w->publish_pace, $days, $this->excludedDays($w->season_id),
            $season['rules'] ?? ['weeklyBreak' => 1, 'maxMissedDays' => 3]);
    }

    /** Bir sonraki yazılacak bölüm: açık taslak ya da düzeltme bekleyen varsa o, yoksa sonraki numara. */
    public static function nextPart(iterable $parts): int
    {
        $open = [];
        $max = 0;
        foreach ($parts as $p) {
            $max = max($max, (int) $p->part_no);
            if (in_array($p->status, ['draft', 'changes_requested'], true)) {
                $open[] = (int) $p->part_no;
            }
        }

        return $open ? min($open) : $max + 1;
    }
}
