<?php

namespace App\Modules\Admin;

use App\Support\Clock;
use App\Support\DocText;
use App\Support\Secrets;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * K-16 analiz paneli (F10, analytics.service.ts). Yalnızca toplu sayılar; kişi adı ya da kimliği dönmez. Küçük gruplar
 * (MIN_GROUP altı) gizlenir. Konular ve sorular yalnızca yayımlanmış eserlerden sayılır. Soru yazılarının Doğru Soru'ya
 * aktarımı yalnızca yazarın `question_reuse` izni olan eserlerdir ve her aktarım kaydedilir.
 */
class AnalyticsService
{
    /** Bir kırılımda bu sayının altında kişi varsa değerler gösterilmez (kişi düzeyinde veri yok). */
    public const MIN_GROUP = 5;

    /** Tarih aralığı verilmezse geriye doğru gün. */
    public const DEFAULT_DAYS = 90;

    public const BY = ['level' => 'w.level_code', 'genre' => 'w.genre_code', 'language' => 'w.language_code', 'region' => 'a.region_code'];

    public function __construct(private readonly AdminBase $base) {}

    private function coord(string $me): string
    {
        return $this->base->need($me, 'coordinator')['role'];
    }

    private static function hide(int $n): ?int
    {
        return $n < self::MIN_GROUP ? null : $n;
    }

    private static function pct(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 1000) / 10 : null;
    }

    /** Sorgu: sezon (uuid), from/to (YYYY-MM-DD), by (level|genre|region|language). */
    public function page(string $me, array $q): array
    {
        $this->coord($me);

        return $this->compute($q);
    }

    public function compute(array $q): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $utc = new DateTimeZone('UTC');
        $to = ($t = $date($q['to'] ?? null)) ? new DateTimeImmutable($t.' 23:59:59', $utc) : Clock::now();
        $from = ($f = $date($q['from'] ?? null)) ? new DateTimeImmutable($f.' 00:00:00', $utc) : $to->modify('-'.self::DEFAULT_DAYS.' days');
        $by = array_key_exists($q['by'] ?? '', self::BY) ? $q['by'] : 'level';
        $sid = isset($q['sezon']) && $q['sezon'] !== null ? AdminBase::uuid((string) $q['sezon']) : ($this->base->currentSeason()?->id);
        [$fromDb, $toDb] = [Clock::db($from), Clock::db($to)];
        // Sezon koşulu: bağlanan değerle; sezon yoksa her şey.
        $season = fn ($q) => $sid ? $q->where('w.season_id', $sid) : $q;
        $seasonSql = $sid ? 'w.season_id = ?' : '1 = 1';
        $seasonArg = $sid ? [$sid] : [];

        $accounts = DB::table('accounts')->whereIn('status', ['active', 'suspended'])->where('created_at', '<=', $toDb)->count();
        $writers = $season(DB::table('works as w')->join('work_parts as p', 'p.work_id', '=', 'w.id')->whereBetween('p.first_submitted_at', [$fromDb, $toDb]))
            ->distinct()->count('w.author_account_id');
        $readers = DB::table('reader_daily_activity')->whereBetween('activity_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->where('parts_read', '>', 0)->distinct()->count('account_id');

        $groups = DB::select("SELECT {$this->col($by)} AS k, COUNT(DISTINCT w.author_account_id) AS writers, COUNT(DISTINCT w.id) AS works,
              SUM(CASE WHEN p.status = 'published' THEN 1 ELSE 0 END) AS parts,
              COUNT(DISTINCT CASE WHEN w.status = 'completed' THEN w.id END) AS completed,
              COUNT(DISTINCT CASE WHEN w.status IN ('completed', 'incomplete', 'active') THEN w.id END) AS ended
            FROM works w JOIN accounts a ON a.id = w.author_account_id LEFT JOIN work_parts p ON p.work_id = w.id
            WHERE $seasonSql AND w.section <> 'little_pens' AND w.created_at <= ?
            GROUP BY k ORDER BY k", [...$seasonArg, $toDb]);

        $nowDb = Clock::db(min($to, Clock::now()));
        $follow = DB::selectOne("SELECT COUNT(*) AS n, AVG(TIMESTAMPDIFF(SECOND, f.created_at, ?)) / 86400 AS avg
            FROM follows f JOIN works w ON w.id = f.work_id WHERE $seasonSql AND f.created_at BETWEEN ? AND ?", [$nowDb, ...$seasonArg, $fromDb, $toDb]);

        $rev = DB::select("SELECT d.outcome, TIMESTAMPDIFF(SECOND, s.submitted_at, d.created_at) / 3600 AS hours
            FROM review_decisions d JOIN submissions s ON s.id = d.submission_id JOIN work_parts p ON p.id = s.part_id JOIN works w ON w.id = p.work_id
            WHERE d.decider_kind = 'editor' AND $seasonSql AND d.created_at BETWEEN ? AND ?", [...$seasonArg, $fromDb, $toDb]);
        $n = count($rev);
        $hours = array_map(fn ($r) => (float) $r->hours, $rev);
        sort($hours);
        $median = $n ? ($n % 2 ? $hours[intdiv($n, 2)] : ($hours[$n / 2 - 1] + $hours[$n / 2]) / 2) : null;
        $changes = count(array_filter($rev, fn ($r) => $r->outcome === 'request_changes'));
        $rejects = count(array_filter($rev, fn ($r) => $r->outcome === 'reject'));

        $fraud = DB::table('fraud_flags')->whereBetween('created_at', [$fromDb, $toDb])->count();
        $cost = DB::table('ai_calls')->where('purpose', 'screening')->whereBetween('created_at', [$fromDb, $toDb])->sum('cost_micros');
        $subs = DB::table('submissions')->whereBetween('submitted_at', [$fromDb, $toDb])->count();

        $topics = DB::select("SELECT CONCAT(c.genre_code, '/', c.level_code) AS label, COUNT(DISTINCT w.id) AS works
            FROM works w JOIN categories c ON c.id = w.category_id JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
            WHERE $seasonSql GROUP BY label HAVING COUNT(DISTINCT w.id) >= ? ORDER BY works DESC LIMIT 10", [...$seasonArg, self::MIN_GROUP]);

        $questions = DB::selectOne("SELECT COUNT(DISTINCT w.id) AS published, COUNT(DISTINCT CASE WHEN l.id IS NOT NULL THEN w.id END) AS licensed
            FROM works w JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
            LEFT JOIN content_licenses l ON l.work_id = w.id AND l.kind = 'question_reuse' AND l.revoked_at IS NULL
            WHERE w.genre_code = 'question' AND $seasonSql", $seasonArg);

        return [
            'seasonId' => $sid, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'by' => $by, 'minGroup' => self::MIN_GROUP,
            'participation' => ['accounts' => self::hide($accounts), 'writers' => self::hide($writers), 'readers' => self::hide($readers)],
            'breakdown' => array_map(function ($g) {
                $small = (int) $g->writers < self::MIN_GROUP;

                return ['key' => $g->k, 'writers' => $small ? null : (int) $g->writers, 'works' => $small ? null : (int) $g->works,
                    'parts' => $small ? null : (int) $g->parts, 'completionPct' => $small ? null : self::pct((int) $g->completed, (int) $g->ended)];
            }, $groups),
            'followDaysAvg' => (int) $follow->n >= self::MIN_GROUP && $follow->avg !== null ? round((float) $follow->avg * 10) / 10 : null,
            'review' => ['decisions' => self::hide($n), 'medianHours' => $n >= self::MIN_GROUP && $median !== null ? round($median * 10) / 10 : null,
                'changesPct' => $n >= self::MIN_GROUP ? self::pct($changes, $n) : null, 'rejectPct' => $n >= self::MIN_GROUP ? self::pct($rejects, $n) : null],
            'fraudAttempts' => $fraud,
            'aiCostPerPartMicros' => $subs > 0 && $cost !== null ? (int) round((float) $cost / $subs) : null,
            'topics' => array_map(fn ($t) => ['label' => $t->label, 'works' => (int) $t->works], $topics),
            'questions' => ['published' => self::hide((int) $questions->published), 'licensed' => (int) $questions->licensed],
        ];
    }

    /** Kırılım sütunu yalnızca sabit listeden gelir (SQL'e kullanıcı girdisi girmez). */
    private function col(string $by): string
    {
        return self::BY[$by];
    }

    /** @return array{filename:string, content:string} */
    public function export(string $me, array $q): array
    {
        $role = $this->coord($me);
        $a = $this->compute($q);
        $v = fn ($x) => $x === null ? 'gizli' : (string) $x;
        $csv = fn (string $s) => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $s) ? "'".$s : $s).'"';
        $lines = ['gosterge,kirilim,deger', 'hesap,,'.$v($a['participation']['accounts']), 'yazar,,'.$v($a['participation']['writers']),
            'okur,,'.$v($a['participation']['readers'])];
        foreach ($a['breakdown'] as $b) {
            array_push($lines, 'eser,'.$csv((string) $b['key']).','.$v($b['works']), 'bolum,'.$csv((string) $b['key']).','.$v($b['parts']),
                'tamamlanma_yuzde,'.$csv((string) $b['key']).','.$v($b['completionPct']));
        }
        array_push($lines, 'takip_gun_ort,,'.$v($a['followDaysAvg']), 'denetim_ortanca_saat,,'.$v($a['review']['medianHours']),
            'duzeltme_yuzde,,'.$v($a['review']['changesPct']), 'ret_yuzde,,'.$v($a['review']['rejectPct']), 'hile_isareti,,'.$a['fraudAttempts'],
            'yz_maliyet_bolum_mikro,,'.($a['aiCostPerPartMicros'] ?? ''));
        AdminBase::audit($me, $role, 'analytics.export', 'analytics', null, ['new' => ['from' => $a['from'], 'to' => $a['to'], 'by' => $a['by'], 'seasonId' => $a['seasonId']]]);

        return ['filename' => "qlm-analiz-{$a['from']}-{$a['to']}.csv", 'content' => implode("\n", $lines)."\n"];
    }

    /** İzinli soru yazılarını aktarım dosyasına yazar; her eser için aktarım kaydı tutulur. @return array{filename:string, content:string} */
    public function exportQuestions(string $me): array
    {
        $role = $this->coord($me);
        $rows = DB::table('works as w')
            ->join('work_parts as p', fn ($j) => $j->on('p.work_id', '=', 'w.id')->where('p.status', '=', 'published'))
            ->join('part_revisions as r', 'r.id', '=', 'p.published_revision_id')
            ->join('content_licenses as l', fn ($j) => $j->on('l.work_id', '=', 'w.id')->where('l.kind', '=', 'question_reuse')->whereNull('l.revoked_at'))
            ->where('w.genre_code', 'question')->whereIn('w.status', ['active', 'completed'])->orderBy('w.id')->orderBy('p.part_no')
            ->get(['w.id', 'w.title', 'w.language_code', 'l.id as license_id', 'r.body', 'p.part_no']);
        // Hücre tırnaklanır; =, +, -, @ ile başlayan metin tabloda formül olarak çalışmasın diye ' ile başlatılır.
        $csv = fn (string $s) => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $s) ? "'".$s : $s).'"';
        $lines = ['eser,dil,baslik,metin'];
        $seen = [];
        DB::transaction(function () use ($me, $role, $rows, $csv, &$lines, &$seen) {
            foreach ($rows as $r) {
                $lines[] = implode(',', [$r->id, $r->language_code, $csv($r->title), $csv(DocText::toText(json_decode((string) $r->body, true) ?: null))]);
                if (isset($seen[$r->id])) {
                    continue;
                }
                $seen[$r->id] = true;
                DB::table('question_exports')->insert(['id' => Secrets::uuid(), 'work_id' => $r->id, 'license_id' => $r->license_id,
                    'exported_by' => $me, 'exported_at' => Clock::db()]);
            }
            AdminBase::audit($me, $role, 'analytics.question_export', 'analytics', null, ['new' => ['works' => count($seen)]]);
        });

        return ['filename' => 'dogru-soru-aktarim-'.Clock::now()->format('Y-m-d').'.csv', 'content' => implode("\n", $lines)."\n"];
    }
}
