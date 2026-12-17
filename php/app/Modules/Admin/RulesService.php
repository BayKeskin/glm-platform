<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** K-05: sezon kuralları ve günlük liste formülü (rules.service.ts). Kilitlenince veritabanı da değişikliği reddeder. */
class RulesService
{
    /** Alan sınırları (contracts RulesBody, FormulaBody). [min, max, tamsayı mı] */
    public const RULE_LIMITS = ['weeklyBreak' => [0, 100, true], 'maxMissedDays' => [1, 30, true], 'minPartWords' => [0, 5000, true],
        'childWeeklyParts' => [0, 100, true], 'childUntilAge' => [6, 18, true], 'typoFixHours' => [1, 720, true],
        'reviewTargetHours' => [1, 720, true], 'reviewDueHours' => [1, 720, true], 'participationSerial' => [0, 100, true],
        'participationSingle' => [0, 100, true], 'consistencyBonusPct' => [0, 50, false], 'judgeDivergence' => [0, 100, false]];

    public const FORMULA_LIMITS = ['wVerifiedReads' => [0, 1, false], 'wVotes' => [0, 1, false], 'wContinuation' => [0, 1, false],
        'wConsistency' => [0, 1, false], 'wEditor' => [0, 1, false], 'lookbackDays' => [1, 60, true], 'likeWeight' => [0, 1, false]];

    public function __construct(private readonly AdminBase $base) {}

    private function latest(string $seasonId): ?object
    {
        return DB::table('ranking_formulas')->where('season_id', $seasonId)->orderByDesc('version')->first();
    }

    public function page(string $me, string $seasonId): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $s = $this->base->season($seasonId);
        $prev = DB::table('seasons')->where('program_id', $s->program_id)->where('season_year', '<', $s->season_year)->orderByDesc('season_year')->first();

        return ['seasonId' => $s->id, 'seasonYear' => (int) $s->season_year, 'seasonStatus' => $s->status, 'locked' => (bool) $s->rules_locked_at,
            'lockedAt' => Clock::parse($s->rules_locked_at), 'rules' => AdminRules::rules($s->rules), 'formula' => AdminRules::formula($this->latest($s->id)),
            'previous' => $prev ? ['year' => (int) $prev->season_year, 'rules' => AdminRules::rules($prev->rules),
                'formula' => AdminRules::formula($this->latest($prev->id))] : null,
            'canEdit' => ($r['has'])('coordinator') && ! $s->rules_locked_at];
    }

    private static function read(array $src, array $limits, string $prefix): array
    {
        $out = [];
        foreach ($limits as $k => [$min, $max, $int]) {
            $out[$k] = $int ? Check::int($src[$k] ?? null, "{$prefix}.{$k}", $min, $max) : Check::num($src[$k] ?? null, "{$prefix}.{$k}", $min, $max);
        }

        return $out;
    }

    /** Gövde: rules[...] ve formula[...] alanları. */
    public function save(string $me, string $seasonId, array $b): void
    {
        $r = $this->base->need($me, 'coordinator');
        $s = $this->base->season($seasonId);
        if ($s->rules_locked_at) {
            throw ApiError::make(409, 'rules_locked', t('api.rules.locked'));
        }
        $rules = self::read((array) ($b['rules'] ?? []), self::RULE_LIMITS, 'rules');
        $fin = (array) ($b['formula'] ?? []);
        $fin['wEditor'] ??= 0; // eski istemciler editör puanı ağırlığı göndermez
        $f = self::read($fin, self::FORMULA_LIMITS, 'formula');
        if (round(($f['wVerifiedReads'] + $f['wVotes'] + $f['wContinuation'] + $f['wConsistency'] + $f['wEditor']) * 1000) / 1000 != 1) {
            throw ApiError::make(422, 'validation', t('api.rules.sum'), ['formula.wVerifiedReads' => t('api.rules.sumField')]);
        }
        $next = AdminBase::json($s->rules);
        foreach (AdminRules::KEYS as $k => [$col]) {
            $next[$col] = $rules[$k];
        }
        DB::transaction(function () use ($s, $next, $f, $rules, $me, $r) {
            DB::table('seasons')->where('id', $s->id)->update(['rules' => json_encode($next)]);
            $cur = $this->latest($s->id);
            $vals = ['w_verified_reads' => $f['wVerifiedReads'], 'w_votes' => $f['wVotes'], 'w_continuation' => $f['wContinuation'],
                'w_consistency' => $f['wConsistency'], 'w_editor' => $f['wEditor'], 'lookback_days' => $f['lookbackDays'],
                'params' => json_encode([...AdminBase::json($cur->params ?? null), 'like_weight' => $f['likeWeight']])];
            if ($cur) {
                DB::table('ranking_formulas')->where('id', $cur->id)->update($vals);
            } else {
                DB::table('ranking_formulas')->insert([...$vals, 'id' => Secrets::uuid(), 'season_id' => $s->id, 'version' => 1]);
            }
            AdminBase::audit($me, $r['role'], 'season.rules_update', 'season', $s->id, ['old' => AdminRules::rules($s->rules),
                'new' => ['rules' => $rules, 'formula' => $f]]);
        });
    }

    public function lock(string $me, string $seasonId): void
    {
        $r = $this->base->need($me, 'coordinator');
        $s = $this->base->season($seasonId);
        if ($s->rules_locked_at) {
            return;
        }
        if (! DB::table('ranking_formulas')->where('season_id', $s->id)->exists()) {
            throw ApiError::make(409, 'no_formula', t('api.rules.noFormula'));
        }
        DB::transaction(function () use ($s, $me, $r) {
            DB::table('ranking_formulas')->where('season_id', $s->id)->whereNull('locked_at')->update(['locked_at' => Clock::db()]);
            DB::table('seasons')->where('id', $s->id)->update(['rules_locked_at' => Clock::db()]);
            AdminBase::audit($me, $r['role'], 'season.lock_rules', 'season', $s->id, ['new' => AdminRules::rules($s->rules)]);
        });
    }

    /** Kamuya açık açıklama: okurun anlayacağı düz cümleler; sayılar kayıtlı kurallardan gelir. */
    public function preview(string $me, string $seasonId): array
    {
        $this->base->need($me, 'coordinator', 'ustad');
        $s = $this->base->season($seasonId);
        $r = AdminRules::rules($s->rules);
        $fm = AdminRules::formula($this->latest($s->id));
        $pct = fn ($n) => '%'.(int) round($n * 100);

        return array_map(fn ($k) => t("api.rules.preview.{$k}", [
            'reads' => $pct($fm['wVerifiedReads']), 'votes' => $pct($fm['wVotes']), 'cont' => $pct($fm['wContinuation']), 'cons' => $pct($fm['wConsistency']), 'editor' => $pct($fm['wEditor']),
            'days' => $fm['lookbackDays'], 'words' => $r['minPartWords'], 'missed' => $r['maxMissedDays'], 'break' => $r['weeklyBreak'],
            'bonus' => $r['consistencyBonusPct'], 'typo' => $r['typoFixHours'], 'target' => $r['reviewTargetHours'], 'due' => $r['reviewDueHours'],
        ]), ['formula', 'lookback', 'words', 'missed', 'bonus', 'typo', 'review', 'fixed']);
    }
}
