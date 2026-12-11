<?php

namespace App\Modules\Reader;

use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\Taxonomy;
use App\View\Prose;
use Illuminate\Support\Facades\DB;

/**
 * O-01 "günün sayısı" (home.service.ts karşılığı). Yerleşim kuralı (Tasarım §5): kapak her zaman günün
 * listesinin birincisidir; hiçbir eser elle öne çıkarılamaz. Yalnızca okur görünümleri kullanılır.
 */
class HomeService
{
    public function __construct(private readonly ReaderBase $base) {}

    /**
     * @param  array{corner:string, level:string, section:string, date?:?string}  $q
     */
    public function issue(array $q, ?string $viewerId, ?string $lang = null): array
    {
        $lang ??= DefaultLanguage::code();
        // Yaşa göre kısıtlı düzey adresle de istenemez (O-03, O-04, O-05 ile aynı kural).
        $this->base->requireLevel($q['level'], $viewerId);
        $genre = Taxonomy::CORNER_GENRE[$q['corner']];
        $season = $this->base->season();
        $g = DB::table('genres')->where('code', $genre)->value('name_i18n');
        $l = DB::table('levels')->where('code', $q['level'])->value('name_i18n');
        $childLayout = ReaderBase::isChildLevel($q['level']);
        $categoryId = $season ? DB::table('categories')->where('season_id', $season->id)->where('genre_code', $genre)
            ->where('level_code', $q['level'])->where('section', $q['section'])
            ->where('language_code', $season->default_language)->where('is_open', true)->value('id') : null;

        // Gün: istenen sayı; yoksa kategorinin son yayımlanmış listesi; o da yoksa sezonun son liste günü.
        $date = ($q['date'] ?? null)
            ?? ($categoryId ? $this->latestListDate($categoryId) : null)
            ?? ($season ? $this->latestSeasonListDate($season->id) : null)
            ?? Clock::now()->format('Y-m-d');
        $theme = $season ? DB::table('themes')->where('season_id', $season->id)
            ->whereIn('language_code', [$lang, $season->default_language])
            ->orderByRaw('CASE WHEN language_code = ? THEN 0 ELSE 1 END', [$lang])->value('title') : null;

        $lists = $categoryId ? $this->lists($categoryId, $q['level'], $date) : ['top10' => [], 'new_works' => [], 'readers_discovery' => []];
        $top10 = $childLayout ? array_slice($lists['top10'], 0, 3) : $lists['top10'];
        $first = $top10[0] ?? null;
        $cover = $first && ! $childLayout ? $this->cover($first, $viewerId) : null;
        $exclude = array_column($top10, 'workId');
        $random = $categoryId ? $this->random($categoryId, $q['level'], $exclude, $date.':'.($viewerId ?? 'misafir')) : null;

        return [
            'masthead' => [
                'date' => $date,
                'writingDay' => $season ? $this->writingDay($date, $season->writing_starts_at, $season->writing_ends_at) : null,
                'themeTitle' => $theme,
                'programName' => $season ? ReaderBase::i18n($season->name_i18n, $lang) : '',
                'organizer' => $season->organizer ?? '',
            ],
            'category' => [
                'corner' => $q['corner'], 'genreName' => ReaderBase::i18n($g, $lang), 'levelName' => ReaderBase::i18n($l, $lang),
                'section' => $q['section'], 'childLayout' => $childLayout,
            ],
            'cover' => $cover,
            'top10' => array_map(fn ($w, $i) => ['rank' => $i + 1, 'workId' => $w['workId'], 'title' => $w['title'],
                'penName' => $w['penName'], 'partNo' => $w['partNo']], $top10, array_keys($top10)),
            'columns' => [
                ['kind' => 'new_works', 'work' => $lists['new_works'][0] ?? null],
                ['kind' => 'readers_discovery', 'work' => $lists['readers_discovery'][0] ?? null],
                ['kind' => 'random', 'work' => $random],
            ],
            'empty' => $top10 ? null : [
                'genre' => $genre,
                'writingEndsAt' => $season ? ReaderBase::toDate($season->writing_ends_at) : null,
            ],
        ];
    }

    private function latestListDate(string $categoryId): ?string
    {
        return ReaderBase::toDate(DB::table('daily_lists')->where('category_id', $categoryId)->whereNotNull('published_at')->max('list_date'));
    }

    private function latestSeasonListDate(string $seasonId): ?string
    {
        return ReaderBase::toDate(DB::table('daily_lists')->join('categories', 'categories.id', '=', 'daily_lists.category_id')
            ->where('categories.season_id', $seasonId)->whereNotNull('daily_lists.published_at')->max('daily_lists.list_date'));
    }

    /** Okur görünümünde her eserin en son yayımlanmış bölümü (düzeye göre). */
    public static function latestPartsSql(): string
    {
        return '(SELECT work_id, work_title, pen_name, part_no, synopsis, level_code, category_id,
                  ROW_NUMBER() OVER (PARTITION BY work_id ORDER BY part_no DESC) AS rn
                FROM reader_parts)';
    }

    /** Liste girdileri, okur görünümündeki en son yayımlanmış bölümle birlikte. Yayında olmayan eser düşer. */
    private function lists(string $categoryId, string $level, string $date): array
    {
        // Liste yayımlandıktan sonra düzeyi değişen eser bu düzeyin sayısında gösterilmez.
        $rows = DB::select('SELECT l.kind, e.`rank`, rp.work_id, rp.work_title, rp.pen_name, rp.part_no, rp.synopsis
            FROM daily_lists l
            JOIN daily_list_entries e ON e.list_id = l.id
            JOIN '.self::latestPartsSql().' rp ON rp.work_id = e.work_id AND rp.rn = 1 AND rp.level_code = ?
            WHERE l.category_id = ? AND l.list_date = ? AND l.published_at IS NOT NULL
            ORDER BY l.kind, e.`rank`', [$level, $categoryId, $date]);
        $out = ['top10' => [], 'new_works' => [], 'readers_discovery' => []];
        foreach ($rows as $r) {
            if (isset($out[$r->kind])) {
                $out[$r->kind][] = self::ref($r);
            }
        }

        return $out;
    }

    private static function ref(object $r): array
    {
        return ['workId' => $r->work_id, 'title' => $r->work_title, 'penName' => $r->pen_name,
            'partNo' => (int) $r->part_no, 'synopsis' => $r->synopsis];
    }

    private function cover(array $w, ?string $viewerId): array
    {
        $part = DB::table('reader_parts')->where('work_id', $w['workId'])->where('part_no', $w['partNo'])
            ->first(['part_no', 'part_title', 'body', 'word_count']);
        $continue = null;
        if ($viewerId) {
            $n = DB::table('reading_progress as p')->join('reader_parts as rp', 'rp.part_id', '=', 'p.part_id')
                ->where('p.account_id', $viewerId)->where('rp.work_id', $w['workId'])->max('rp.part_no');
            if ($n) {
                $continue = min((int) $n + 1, $w['partNo']);
            }
        }

        return [
            'workId' => $w['workId'], 'title' => $w['title'], 'synopsis' => $w['synopsis'], 'penName' => $w['penName'],
            'partNo' => (int) $part->part_no, 'partTitle' => $part->part_title,
            'readingMinutes' => ReaderBase::readingMinutes((int) $part->word_count),
            'opening' => Prose::firstParagraph($part->body), 'continuePartNo' => $continue,
        ];
    }

    /** Her okur için ayrı ama gün içinde sabit rastgele öneri (okur kimliği + tarih tohumu). */
    private function random(string $categoryId, string $level, array $exclude, string $seed): ?array
    {
        $rows = DB::select('SELECT work_id, work_title, pen_name, part_no, synopsis FROM '.self::latestPartsSql().' rp
            WHERE rn = 1 AND category_id = ? AND level_code = ? ORDER BY work_id', [$categoryId, $level]);
        $pool = array_values(array_filter($rows, fn ($r) => ! in_array($r->work_id, $exclude, true)));
        if (! $pool) {
            return null;
        }
        $h = unpack('N', substr(hash('sha256', $seed, true), 0, 4))[1];

        return self::ref($pool[$h % count($pool)]);
    }

    private function writingDay(string $date, ?string $start, ?string $end): ?int
    {
        if (! $start) {
            return null;
        }
        $d = (new \DateTimeImmutable($date.'T12:00:00Z'))->getTimestamp();
        $s = Clock::parse($start)->getTimestamp();
        if ($d < $s || ($end && $d > Clock::parse($end)->getTimestamp())) {
            return null;
        }

        return intdiv($d - $s, 86400) + 1;
    }
}
