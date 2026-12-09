<?php

namespace App\Modules\Protection;

use App\Modules\Admin\AdminBase;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/** K-15: denetim kaydı (audit-log.service.ts). Salt okunur; silme ya da düzenleme yolu yoktur. Dışa aktarma da kayda yazılır. */
class AuditLogService
{
    private const COLS = ['a.id', 'a.created_at', 'p.pen_name', 'a.actor_role', 'a.action', 'a.subject_type', 'a.subject_id', 'a.old_data', 'a.new_data', 'a.reason'];

    public function __construct(private readonly AdminBase $base) {}

    private function access(string $me): string
    {
        return $this->base->need($me, 'coordinator', 'ustad', 'data_officer', 'legal_officer')['role'];
    }

    /** Süzgeçler: kisi, islem, konu, baslangic, bitis (YYYY-AA-GG, programın saat diliminde), sayfa. */
    public static function query(array $q): array
    {
        $s = fn ($k, $n) => is_string($q[$k] ?? null) && trim($q[$k]) !== '' ? mb_substr(trim($q[$k]), 0, $n) : null;
        $day = fn ($k) => ($v = $s($k, 10)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $page = filter_var($q['sayfa'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);

        return ['kisi' => $s('kisi', 60), 'islem' => $s('islem', 60), 'konu' => $s('konu', 40), 'baslangic' => $day('baslangic'),
            'bitis' => $day('bitis'), 'sayfa' => $page ?: 1];
    }

    private function filtered(array $q)
    {
        $tz = new \DateTimeZone($this->base->program()->timezone ?? 'Europe/Istanbul');
        $b = DB::table('audit_log as a')->leftJoin('profiles as p', 'p.account_id', '=', 'a.actor_account_id');
        if ($q['kisi']) {
            $b->where('p.pen_name', $q['kisi']);
        }
        if ($q['islem']) {
            $b->where('a.action', 'like', addcslashes($q['islem'], '%_\\').'%');
        }
        if ($q['konu']) {
            $b->where('a.subject_type', $q['konu']);
        }
        if ($q['baslangic']) {
            $b->where('a.created_at', '>=', Clock::db(new \DateTimeImmutable($q['baslangic'].' 00:00:00', $tz)));
        }
        if ($q['bitis']) {
            $b->where('a.created_at', '<', Clock::db((new \DateTimeImmutable($q['bitis'].' 00:00:00', $tz))->modify('+1 day')));
        }

        return $b;
    }

    private static function short(?string $v): ?string
    {
        return $v === null ? null : (mb_strlen($v) > 300 ? mb_substr($v, 0, 300).'…' : $v);
    }

    private static function map(object $r): array
    {
        // Koruma vakasının gerekçesi çocukla ilgili ayrıntı taşıyabilir; kayıt durur, yalnız bu ekranda ve dosyada gizlenir.
        if ($r->subject_type === 'safeguarding_case' && $r->reason !== null && ! str_starts_with((string) $r->action, 'safeguarding.view')) {
            $r->reason = t('api.protection.hiddenReason');
        }

        return ['id' => (string) $r->id, 'at' => Clock::parse($r->created_at), 'actor' => $r->pen_name ?? t('api.protection.system'), 'role' => $r->actor_role,
            'action' => $r->action, 'subjectType' => $r->subject_type, 'subjectId' => $r->subject_id, 'before' => self::short($r->old_data),
            'after' => self::short($r->new_data), 'reason' => $r->reason];
    }

    public function page(string $me, array $q): array
    {
        $this->access($me);
        $q = self::query($q);
        $size = Rules::AUDIT_PAGE_SIZE;
        $total = $this->filtered($q)->count();
        $rows = $this->filtered($q)->orderByDesc('a.id')->limit($size)->offset(($q['sayfa'] - 1) * $size)->get(self::COLS);

        return ['items' => $rows->map(fn ($r) => self::map($r))->all(), 'total' => $total, 'page' => $q['sayfa'], 'pageSize' => $size,
            'actions' => DB::table('audit_log')->selectRaw("DISTINCT SUBSTRING_INDEX(action, '.', 1) AS v")->orderBy('v')->pluck('v')->all(),
            'subjectTypes' => DB::table('audit_log')->selectRaw('DISTINCT subject_type AS v')->orderBy('v')->pluck('v')->all(),
            'filters' => $q];
    }

    private static function csvCell(?string $v): string
    {
        $s = $v ?? '';
        // Tablo hesaplayıcı komutu olarak çalışmasın (formül enjeksiyonu).
        $safe = preg_match('/^[=+\-@\t\r]/', $s) ? "'{$s}" : $s;

        return preg_match('/[",\n\r;]/', $safe) ? '"'.str_replace('"', '""', $safe).'"' : $safe;
    }

    /** @return array{filename:string, content:string, rows:int, truncated:bool} */
    public function export(string $me, array $q): array
    {
        $role = $this->access($me);
        $q = self::query($q);
        $max = Rules::AUDIT_EXPORT_MAX;
        $rows = $this->filtered($q)->orderByDesc('a.id')->limit($max + 1)->get(self::COLS);
        $truncated = $rows->count() > $max;
        $items = $rows->take($max)->map(fn ($r) => self::map($r));
        $lines = [implode(';', ['no', 'zaman', 'yapan', 'görev', 'işlem', 'konu türü', 'konu', 'önceki', 'sonraki', 'gerekçe']),
            ...$items->map(fn ($e) => implode(';', array_map(fn ($x) => self::csvCell($x === null ? null : (string) $x),
                [$e['id'], $e['at']->format('Y-m-d\TH:i:s\Z'), $e['actor'], $e['role'], $e['action'], $e['subjectType'], $e['subjectId'], $e['before'], $e['after'], $e['reason']])))->all()];
        unset($q['sayfa']);
        AdminBase::audit($me, $role, 'audit.export', 'audit_log', null, ['new' => ['rows' => $items->count(), 'filters' => array_filter($q)]]);

        return ['filename' => 'denetim-kaydi-'.Clock::now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d').'.csv',
            'content' => "\u{FEFF}".implode("\n", $lines)."\n", 'rows' => $items->count(), 'truncated' => $truncated];
    }
}
