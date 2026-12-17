<?php

namespace App\Modules\Review;

use App\Support\ApiError;
use App\Support\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/** Y-12 kuyruk göstergeleri (metrics.service.ts). Yalnızca koordinatör ve Üstad görür; tek editörün baskı aracı olarak kullanılmaz. */
class MetricsService
{
    private const TZ = 'Europe/Istanbul';

    public const LEVELS = ['primary', 'middle', 'high', 'university', 'adult'];

    public function __construct(private ReviewBase $base) {}

    private static function day(DateTimeImmutable $d): string
    {
        return $d->setTimezone(new DateTimeZone(self::TZ))->format('Y-m-d');
    }

    private static function round(?float $n, int $p = 10): ?float
    {
        return $n === null ? null : round($n * $p) / $p;
    }

    /** MetricsQuery doğrulaması: tarih YYYY-AA-GG, düzey bilinen kodlardan. */
    public static function query(array $q): array
    {
        $date = fn ($k) => isset($q[$k]) && is_string($q[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $q[$k])
            && DateTimeImmutable::createFromFormat('!Y-m-d', $q[$k]) ? $q[$k] : null;
        foreach (['from', 'to'] as $k) {
            if (($q[$k] ?? '') !== '' && $date($k) === null) {
                throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), [$k => t('api.metrics.badDate')]);
            }
        }
        $level = $q['level'] ?? null;

        return ['from' => $date('from'), 'to' => $date('to'),
            'language' => is_string($q['language'] ?? null) && $q['language'] !== '' ? mb_substr($q['language'], 0, 10) : null,
            'level' => in_array($level, self::LEVELS, true) ? $level : null];
    }

    public function metrics(string $accountId, array $input): array
    {
        $this->base->need($accountId, 'coordinator', 'ustad');
        $q = self::query($input);
        $rules = $this->base->season()['rules'];
        $now = Clock::now();
        $to = $q['to'] ?? self::day($now);
        $from = $q['from'] ?? self::day($now->modify('-29 days'));
        $tz = new DateTimeZone(self::TZ);
        $start = new DateTimeImmutable($from.' 00:00:00', $tz);
        $end = (new DateTimeImmutable($to.' 00:00:00', $tz))->modify('+1 day');

        // Bekleyenler (anlık)
        $waiting = DB::table('editor_queue as e')->whereIn('e.status', ['queued_review', 'in_review'])
            ->when($q['language'], fn ($w) => $w->where('e.language_code', $q['language']))
            ->when($q['level'], fn ($w) => $w->where('e.level_code', $q['level']))
            ->get(['e.submitted_at', 'e.due_at']);
        $waits = $waiting->map(fn ($w) => ($now->getTimestamp() - Clock::parse($w->submitted_at)->getTimestamp()) / 60)->all();

        // Aralıktaki kararlar
        $decided = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('d.decider_kind', 'editor')->where('d.created_at', '>=', Clock::db($start))->where('d.created_at', '<', Clock::db($end))
            ->when($q['language'], fn ($w) => $w->where('s.language_code', $q['language']))
            ->when($q['level'], fn ($w) => $w->where('w.level_code', $q['level']))
            ->select(['d.decided_by', 'd.outcome', 'd.read_seconds', 'd.created_at', 's.target_at'])
            ->selectRaw('(SELECT sr.flag FROM screening_reports sr WHERE sr.submission_id = s.id ORDER BY sr.created_at DESC LIMIT 1) AS flag')
            ->get();

        $decisions = ['publish' => 0, 'request_changes' => 0, 'change_level' => 0, 'reject' => 0, 'escalate' => 0];
        $ed = [];
        $inTarget = 0;
        foreach ($decided as $d) {
            $decisions[$d->outcome] = ($decisions[$d->outcome] ?? 0) + 1;
            if (Clock::parse($d->created_at) <= Clock::parse($d->target_at)) {
                $inTarget++;
            }
            $e = $ed[$d->decided_by] ?? ['n' => 0, 'secs' => 0, 'withSecs' => 0];
            $e['n']++;
            if ($d->read_seconds !== null) {
                $e['secs'] += (int) $d->read_seconds;
                $e['withSecs']++;
            }
            $ed[$d->decided_by] = $e;
        }
        $targetRate = $decided->count() ? $inTarget / $decided->count() : null;
        $names = $ed ? DB::table('profiles')->whereIn('account_id', array_keys($ed))->pluck('pen_name', 'account_id') : collect();

        $judged = $decided->filter(fn ($d) => in_array($d->flag, ['green', 'red'], true));
        $agree = $judged->filter(fn ($d) => $d->flag === 'green'
            ? in_array($d->outcome, ['publish', 'change_level'], true)
            : in_array($d->outcome, ['reject', 'escalate'], true))->count();

        // Günlük gelen bölüm
        $perDay = [];
        $rows = DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('s.submitted_at', '>=', Clock::db($start))->where('s.submitted_at', '<', Clock::db($end))->where('s.kind', '!=', 'typo_fix')
            ->when($q['language'], fn ($w) => $w->where('s.language_code', $q['language']))
            ->when($q['level'], fn ($w) => $w->where('w.level_code', $q['level']))
            ->pluck('s.submitted_at');
        foreach ($rows as $r) {
            $k = self::day(Clock::parse($r));
            $perDay[$k] = ($perDay[$k] ?? 0) + 1;
        }
        ksort($perDay);

        $overDue = $waiting->filter(fn ($w) => Clock::parse($w->due_at) < $now)->count();
        $nearDue = $waiting->filter(fn ($w) => Clock::parse($w->due_at)->getTimestamp() - $now->getTimestamp() < $rules['nearDueHours'] * 3600)->count();

        return [
            'from' => $from, 'to' => $to, 'language' => $q['language'], 'level' => $q['level'],
            'waiting' => $waiting->count(),
            'avgWaitMinutes' => $waits ? self::round(array_sum($waits) / count($waits), 1) : null,
            'maxWaitMinutes' => $waits ? self::round(max($waits), 1) : null,
            'targetRate' => self::round($targetRate, 100),
            'overDue' => $overDue,
            'nearDue' => $nearDue,
            'perDay' => array_map(fn ($d, $c) => ['day' => $d, 'count' => $c], array_keys($perDay), $perDay),
            'decisions' => $decisions,
            'perEditor' => array_map(fn ($id, $v) => ['editor' => $names[$id] ?? '—', 'decisions' => $v['n'],
                'avgReadMinutes' => $v['withSecs'] ? self::round($v['secs'] / $v['withSecs'] / 60, 10) : null], array_keys($ed), $ed),
            'flagAgreement' => $judged->count() ? self::round($agree / $judged->count(), 100) : null,
            'commentQueue' => DB::table('comments')->where('status', 'pending')->count(),
            'secondReviewMismatch' => null,
            'thresholds' => [
                'waitingWarn' => $waiting->count() > $rules['metricsWaitingWarn'],
                'overDueWarn' => $overDue > 0,
                'targetWarn' => $targetRate !== null && $targetRate < $rules['metricsTargetRateWarn'],
            ],
        ];
    }

    /** CSV: göstergeler iki sütunlu (ad, değer) satırlar. */
    public function csv(string $accountId, array $q): string
    {
        $m = $this->metrics($accountId, $q);
        $esc = function ($v) {
            $s = $v === null ? '' : (string) $v;
            // Hesap tablosunda formül olarak çalışmasın (CSV enjeksiyonu): =,+,-,@ ile başlayan metin tırnaklanır.
            if (is_string($v) && preg_match('/^[=+\-@\t\r]/', $s)) {
                $s = "'".$s;
            }

            return preg_match('/[",\n]/', $s) ? '"'.str_replace('"', '""', $s).'"' : $s;
        };
        $rows = [['gosterge', 'deger'], ['baslangic', $m['from']], ['bitis', $m['to']], ['bekleyen', $m['waiting']],
            ['ortalama_bekleme_dk', $m['avgWaitMinutes']], ['en_uzun_bekleme_dk', $m['maxWaitMinutes']],
            ['hedef_orani', $m['targetRate']], ['sinir_asan', $m['overDue']], ['sinira_yaklasan', $m['nearDue']]];
        foreach ($m['decisions'] as $k => $v) {
            $rows[] = ["karar_{$k}", $v];
        }
        $rows[] = ['isaret_karar_uyumu', $m['flagAgreement']];
        $rows[] = ['yorum_kuyrugu', $m['commentQueue']];
        foreach ($m['perDay'] as $d) {
            $rows[] = ["gelen_{$d['day']}", $d['count']];
        }
        foreach ($m['perEditor'] as $e) {
            $rows[] = ["editor_{$e['editor']}_karar", $e['decisions']];
        }
        foreach ($m['perEditor'] as $e) {
            $rows[] = ["editor_{$e['editor']}_ort_okuma_dk", $e['avgReadMinutes']];
        }

        return implode("\n", array_map(fn ($r) => implode(',', array_map($esc, $r)), $rows))."\n";
    }
}
