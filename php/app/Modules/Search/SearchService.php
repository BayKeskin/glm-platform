<?php

namespace App\Modules\Search;

use App\Modules\Reader\ReaderBase;
use App\Support\Fmt;
use App\Support\Taxonomy;
use Illuminate\Support\Facades\DB;

/**
 * O-10 Arama (search.service.ts). Yalnızca okur görünümleri: yayımlanmamış bölüm, eser ve taslak hiçbir yoldan
 * aranamaz. Çocuk hesabında yaşa kapalı düzeyler sonuçlara girmez.
 */
class SearchService
{
    private const STATUS_DB = ['ongoing' => 'active', 'completed' => 'completed', 'incomplete' => 'incomplete'];

    public function __construct(private readonly ReaderBase $base) {}

    private static function like(string $q): string
    {
        return '%'.addcslashes($q, '\\%_').'%';
    }

    /** @param array{q:string, corner?:?string, level?:?string, language?:?string, section?:?string, status?:?string, season?:?int} $q */
    public function search(array $q, ?string $viewerId): array
    {
        $like = self::like($q['q']);
        $allowed = array_values(array_filter($this->base->allowedLevels($viewerId), fn ($l) => empty($q['level']) || $l === $q['level']));
        $seasons = DB::table('seasons')->whereNotIn('status', ['draft', 'archived'])->orderByDesc('season_year')->get(['season_year', 'name_i18n'])
            ->map(fn ($s) => ['year' => (int) $s->season_year, 'name' => ReaderBase::i18n($s->name_i18n)])->all();
        $levels = DB::table('levels')->pluck('name_i18n', 'code');

        $works = [];
        if ($allowed) {
            $sel = DB::table('reader_parts')->whereIn('level_code', $allowed)
                ->where(fn ($w) => $w->where('work_title', 'like', $like)->orWhere('synopsis', 'like', $like)->orWhere('pen_name', 'like', $like));
            if (! empty($q['corner'])) {
                $sel->where('genre_code', Taxonomy::CORNER_GENRE[$q['corner']] ?? '');
            }
            if (! empty($q['language'])) {
                $sel->where('language_code', $q['language']);
            }
            if (! empty($q['section'])) {
                $sel->where('section', $q['section']);
            }
            if (! empty($q['status'])) {
                $sel->where('work_status', self::STATUS_DB[$q['status']]);
            }
            if (! empty($q['season'])) {
                $sel->whereIn('season_id', DB::table('seasons')->select('id')->where('season_year', $q['season']));
            }
            $rows = $sel->orderBy('work_id')->orderBy('part_no')->limit(300)
                ->get(['work_id', 'work_title', 'pen_name', 'synopsis', 'genre_code', 'level_code', 'work_status'])
                ->unique('work_id')->take(100);
            $needle = mb_strtolower($q['q']);
            $works = $rows->sort(function ($a, $b) use ($needle) {
                // Başlıkta geçen, tanıtımda geçenden önce gelir.
                $ra = str_contains(mb_strtolower($a->work_title), $needle) ? 0 : 1;
                $rb = str_contains(mb_strtolower($b->work_title), $needle) ? 0 : 1;

                return $ra <=> $rb ?: Fmt::compare($a->work_title, $b->work_title);
            })->take(30)->map(fn ($r) => ['workId' => $r->work_id, 'title' => $r->work_title, 'penName' => $r->pen_name,
                'synopsis' => $r->synopsis, 'corner' => ReaderBase::cornerOf($r->genre_code),
                'levelName' => ReaderBase::i18n($levels[$r->level_code] ?? null), 'status' => ReaderBase::workStatus($r->work_status)])
                ->values()->all();
        }

        // Yazarlar: yalnızca yayımlanmış eseri olanlar (okur hesapları listelenmez).
        $authors = $allowed ? DB::table('reader_profiles as p')->join('reader_parts as rp', 'rp.author_account_id', '=', 'p.account_id')
            ->where('p.pen_name', 'like', $like)->whereIn('rp.level_code', $allowed)
            ->groupBy('p.pen_name')->orderBy('p.pen_name')->limit(10)
            ->selectRaw('p.pen_name, count(distinct rp.work_id) as works')->get()
            ->map(fn ($a) => ['penName' => $a->pen_name, 'works' => (int) $a->works])->all() : [];

        $resources = DB::table('theme_resources as r')->join('themes as t', 't.id', '=', 'r.theme_id')->whereNotNull('t.approved_at')
            ->where(fn ($w) => $w->where('r.title', 'like', $like)->orWhere('r.body', 'like', $like))
            ->orderBy('r.sort_order')->limit(10)->get(['r.id', 'r.kind', 'r.title', 'r.body'])
            ->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'title' => $r->title,
                'excerpt' => mb_strlen($r->body) > 160 ? mb_substr($r->body, 0, 157).'…' : $r->body])->all();

        $suggestions = [];
        if (! $works && $allowed) {
            $suggestions = DB::table('reader_parts')->whereIn('level_code', $allowed)->orderBy('work_id')->limit(200)
                ->get(['work_id', 'work_title', 'pen_name'])->unique('work_id')->take(40)
                ->sort(fn ($a, $b) => Fmt::compare($a->work_title, $b->work_title))->take(5)
                ->map(fn ($r) => ['workId' => $r->work_id, 'title' => $r->work_title, 'penName' => $r->pen_name])->values()->all();
        }

        return ['works' => $works, 'authors' => $authors, 'resources' => $resources, 'suggestions' => $suggestions, 'seasons' => $seasons];
    }
}
