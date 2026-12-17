<?php

namespace App\Modules\Reader;

use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\Taxonomy;
use Illuminate\Support\Facades\DB;

/** O-02 Tema, O-03 Kategori, O-04 Liste (discovery.service.ts). Yalnızca okur görünümleri kullanılır. */
class DiscoveryService
{
    public function __construct(private readonly ReaderBase $base) {}

    public function theme(?string $lang = null): array
    {
        $lang ??= DefaultLanguage::code();
        $season = $this->base->season();
        $empty = ['seasonYear' => $season ? (int) $season->season_year : 0, 'seasonName' => '', 'title' => '', 'body' => '',
            'language' => $lang, 'isFallbackLanguage' => false, 'resources' => [], 'calendar' => array_fill_keys(
                ['writingStartsAt', 'writingEndsAt', 'completionEndsAt', 'readingEndsAt', 'resultsAt'], null), 'openCategories' => []];
        if (! $season) {
            return $empty;
        }
        $themes = DB::table('themes')->where('season_id', $season->id)->whereIn('language_code', [$lang, $season->default_language])
            ->get(['id', 'language_code', 'title', 'body']);
        $t = $themes->firstWhere('language_code', $lang) ?? $themes->first();
        if (! $t) {
            return $empty;
        }
        $resources = DB::table('theme_resources')->where('theme_id', $t->id)->orderBy('sort_order')
            ->get(['id', 'kind', 'genre_code', 'level_code', 'title', 'body']);
        $cats = DB::table('categories')->where('season_id', $season->id)->where('is_open', true)->get(['genre_code', 'level_code', 'section']);
        $d = fn ($v) => $v ? ReaderBase::dayIn($season->timezone, Clock::parse($v)) : null;
        $open = [];
        foreach ($cats as $c) {
            $open["{$c->genre_code}/{$c->level_code}/{$c->section}"] = ['corner' => ReaderBase::cornerOf($c->genre_code),
                'level' => $c->level_code, 'section' => $c->section];
        }

        return [
            'seasonYear' => (int) $season->season_year,
            'seasonName' => ReaderBase::i18n($season->name_i18n, $lang),
            'title' => $t->title, 'body' => $t->body, 'language' => $t->language_code, 'isFallbackLanguage' => $t->language_code !== $lang,
            'resources' => $resources->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'genre' => $r->genre_code,
                'level' => $r->level_code, 'title' => $r->title, 'body' => $r->body])->all(),
            'calendar' => [
                'writingStartsAt' => $d($season->writing_starts_at), 'writingEndsAt' => $d($season->writing_ends_at),
                'completionEndsAt' => $d($season->completion_ends_at), 'readingEndsAt' => $d($season->reading_ends_at),
                'resultsAt' => $d($season->results_at),
            ],
            'openCategories' => array_values($open),
        ];
    }

    /** @param array{level:string, section:string, sort:string} $q */
    public function corner(string $corner, array $q, ?string $viewerId): array
    {
        $this->base->requireLevel($q['level'], $viewerId);
        ['season' => $season, 'categoryId' => $categoryId, 'info' => $info] = $this->base->category($corner, $q['level'], $q['section']);
        $sort = $info['childLayout'] ? 'newest' : $q['sort'];
        $empty = ['genre' => Taxonomy::CORNER_GENRE[$corner], 'writingEndsAt' => $season ? ReaderBase::toDate($season->writing_ends_at) : null];
        if (! $categoryId || ! $season) {
            return ['category' => $info, 'sort' => $sort, 'cards' => [], 'empty' => $empty];
        }
        $rows = DB::table('reader_parts')->where('category_id', $categoryId)->where('level_code', $q['level'])
            ->groupBy('work_id', 'work_title', 'pen_name', 'synopsis', 'work_status')
            ->selectRaw('work_id, work_title, pen_name, synopsis, work_status, COUNT(*) AS parts, MAX(published_at) AS last_at')->get();
        $topRank = array_flip($this->latestEntries($categoryId, 'top10'));
        $cards = $rows->map(fn ($r) => [
            'workId' => $r->work_id, 'title' => $r->work_title, 'penName' => $r->pen_name, 'synopsis' => $r->synopsis,
            'partCount' => (int) $r->parts, 'status' => ReaderBase::workStatus($r->work_status),
            'lastPartDate' => ReaderBase::dayIn($season->timezone, Clock::parse($r->last_at)), 'inTop10' => isset($topRank[$r->work_id]),
            '_last' => $r->last_at,
        ])->all();
        if ($sort === 'completed') {
            $cards = array_values(array_filter($cards, fn ($c) => $c['status'] === 'completed'));
        }
        usort($cards, $sort === 'today'
            // Bugünün listesindekiler liste sırasıyla, ardından kalanlar en yeniden eskiye.
            ? fn ($a, $b) => (($topRank[$a['workId']] ?? 1e6) <=> ($topRank[$b['workId']] ?? 1e6)) ?: strcmp($b['_last'], $a['_last'])
            : fn ($a, $b) => strcmp($b['_last'], $a['_last']));
        $cards = array_map(fn ($c) => array_diff_key($c, ['_last' => 1]), $cards);
        // Çocuk kategorilerinde tam liste ve sıra gösterilmez: yalnızca ilk 3.
        if ($info['childLayout']) {
            $cards = array_slice($cards, 0, 3);
        }

        return ['category' => $info, 'sort' => $sort, 'cards' => $cards, 'empty' => $cards ? null : $empty];
    }

    /** En son yayımlanmış listenin eser kimlikleri sırayla. */
    private function latestEntries(string $categoryId, string $kind): array
    {
        $id = DB::table('daily_lists')->where('category_id', $categoryId)->where('kind', $kind)->whereNotNull('published_at')
            ->orderByDesc('list_date')->value('id');

        return $id ? DB::table('daily_list_entries')->where('list_id', $id)->orderBy('rank')->pluck('work_id')->all() : [];
    }

    /** @param array{corner:string, level:string, section:string, kind:string} $q */
    public function list(string $date, array $q, ?string $viewerId): array
    {
        $this->base->requireLevel($q['level'], $viewerId);
        ['season' => $season, 'categoryId' => $categoryId, 'info' => $info] = $this->base->category($q['corner'], $q['level'], $q['section']);
        $base = ['kind' => $q['kind'], 'category' => $info, 'requestedDate' => $date, 'date' => null, 'previousDate' => null,
            'nextDate' => null, 'entries' => [], 'formula' => null];
        if (! $categoryId || ! $season) {
            return $base;
        }
        $lists = fn () => DB::table('daily_lists')->where('category_id', $categoryId)->where('kind', $q['kind'])->whereNotNull('published_at');
        // İstenen gün hazır değilse bir önceki yayımlanmış gün (D1).
        $shown = $lists()->where('list_date', '<=', $date)->orderByDesc('list_date')->first(['id', 'list_date', 'formula_id']);
        if (! $shown) {
            return [...$base, 'nextDate' => ReaderBase::toDate($lists()->min('list_date'))];
        }
        $shownDate = ReaderBase::toDate($shown->list_date);
        $entries = DB::select('SELECT e.`rank`, rp.work_id, rp.work_title, rp.pen_name, rp.part_no
            FROM daily_list_entries e
            JOIN (SELECT work_id, work_title, pen_name, part_no, ROW_NUMBER() OVER (PARTITION BY work_id ORDER BY part_no DESC) AS rn
                  FROM reader_parts WHERE level_code = ?) rp ON rp.work_id = e.work_id AND rp.rn = 1
            WHERE e.list_id = ? ORDER BY e.`rank`', [$q['level'], $shown->id]);

        return [
            ...$base,
            'date' => $shownDate,
            'previousDate' => ReaderBase::toDate($lists()->where('list_date', '<', $shownDate)->max('list_date')),
            'nextDate' => ReaderBase::toDate($lists()->where('list_date', '>', $shownDate)->min('list_date')),
            'entries' => array_map(fn ($r) => ['rank' => (int) $r->rank, 'workId' => $r->work_id, 'title' => $r->work_title,
                'penName' => $r->pen_name, 'partNo' => (int) $r->part_no], array_slice($entries, 0, $info['childLayout'] ? 3 : 10)),
            'formula' => $this->formula($shown->formula_id, $season->id),
        ];
    }

    /** Listenin hesabında kullanılan ağırlıklar (yüzde). Listede kayıtlı formül, yoksa sezonun son sürümü. */
    private function formula(?string $formulaId, string $seasonId): ?array
    {
        $q = DB::table('ranking_formulas');
        $f = ($formulaId ? $q->where('id', $formulaId) : $q->where('season_id', $seasonId)->orderByDesc('version'))
            ->first(['w_verified_reads', 'w_votes', 'w_continuation', 'w_consistency', 'w_editor', 'lookback_days']);
        if (! $f) {
            return null;
        }
        $pct = fn ($n) => (int) round((float) $n * 100);

        return ['verifiedReads' => $pct($f->w_verified_reads), 'votes' => $pct($f->w_votes), 'continuation' => $pct($f->w_continuation),
            'consistency' => $pct($f->w_consistency), 'editor' => $pct($f->w_editor), 'lookbackDays' => (int) $f->lookback_days];
    }
}
