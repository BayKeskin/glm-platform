<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * O-16 arşiv ve O-18 Küçük Kalemler (archive.service.ts). Yalnızca okur görünümleri: reader_awards (ödül, yazar eseri
 * kaldırsa da ad ve ödülle kalır), reader_parts (metin açık mı), reader_anthologies ve reader_little_pens (çocuğun
 * yalnızca rumuzu ve yaşı; okul, şehir ve gönderen yok).
 */
class ArchiveService
{
    private const KIND_ORDER = ['first', 'second', 'third', 'discovery', 'readers_choice'];

    public function archive(?string $seasonId, ?string $categoryId): array
    {
        $seasons = DB::table('seasons as s')->join('programs as p', 'p.id', '=', 's.program_id')
            ->where('p.slug', config('qlm.default_program'))->where('s.status', 'archived')->orderByDesc('s.season_year')
            ->get(['s.id', 's.season_year', 's.name_i18n']);
        $list = $seasons->map(fn ($s) => ['id' => $s->id, 'year' => (int) $s->season_year, 'name' => ReaderBase::i18n($s->name_i18n)])->all();
        $s = $seasonId ? $seasons->firstWhere('id', $seasonId) : $seasons->first();
        if ($seasonId && ! $s) {
            throw ApiError::notFound();
        }
        if (! $s) {
            return ['seasons' => $list, 'selected' => null];
        }
        $theme = DB::table('themes')->where('season_id', $s->id)->where('language_code', DefaultLanguage::code())->first(['title', 'body']);
        $cats = DB::table('categories')->where('season_id', $s->id)->where('is_open', true)->orderBy('genre_code')->orderBy('level_code')
            ->get(['id', 'genre_code', 'level_code', 'section']);
        $awards = DB::table('reader_awards')->where('season_id', $s->id)
            ->when($categoryId && Secrets::isUuid($categoryId), fn ($q) => $q->where('category_id', $categoryId))
            ->get(['award_id', 'kind', 'category_id', 'work_id', 'work_title', 'pen_name', 'public_name']);
        $antho = DB::table('reader_anthologies')->where('season_id', $s->id)->orderBy('title')->orderBy('sort_order')->get();
        $ids = $awards->pluck('work_id')->unique()->values()->all();
        $open = $ids ? array_flip(DB::table('reader_parts')->whereIn('work_id', $ids)->distinct()->pluck('work_id')->all()) : [];
        $books = [];
        foreach ($antho as $r) {
            $books[$r->anthology_id] ??= ['title' => $r->title, 'printed' => $r->status === 'printed', 'printedAt' => Clock::parse($r->printed_at), 'entries' => []];
            $books[$r->anthology_id]['entries'][] = ['workTitle' => $r->work_title, 'name' => $r->display_name];
        }
        $summary = $theme ? mb_substr(explode("\n", (string) $theme->body)[0], 0, 400) : null;

        return ['seasons' => $list, 'selected' => ['id' => $s->id, 'year' => (int) $s->season_year, 'name' => ReaderBase::i18n($s->name_i18n),
            'theme' => $theme ? ['title' => $theme->title, 'summary' => $summary ?: null] : null,
            'categories' => $cats->map(fn ($c) => ['id' => $c->id, 'genre' => $c->genre_code, 'level' => $c->level_code, 'section' => $c->section])->all(),
            'awards' => $awards->sortBy(fn ($a) => array_search($a->kind, self::KIND_ORDER, true))->map(fn ($a) => ['awardId' => $a->award_id,
                'kind' => $a->kind, 'categoryId' => $a->category_id, 'workId' => $a->work_id, 'workTitle' => $a->work_title,
                'name' => $a->public_name ?? $a->pen_name, 'readable' => isset($open[$a->work_id])])->values()->all(),
            'anthologies' => array_values($books)]];
    }

    public function littlePens(?string $workId): array
    {
        $row = fn ($r) => ['workId' => $r->work_id, 'title' => $r->work_title, 'genre' => $r->genre_code, 'penName' => $r->child_pen_name,
            'age' => (int) $r->child_age, 'publishedAt' => Clock::parse($r->published_at)];
        $items = DB::table('reader_little_pens')->orderByDesc('published_at')->limit(200)
            ->get(['work_id', 'work_title', 'genre_code', 'child_pen_name', 'child_age', 'published_at'])->map($row)->all();
        $selected = null;
        if ($workId !== null) {
            $r = Secrets::isUuid($workId) ? DB::table('reader_little_pens')->where('work_id', $workId)->first() : null;
            if (! $r) {
                throw ApiError::notFound();
            }
            $selected = [...$row($r), 'body' => json_decode($r->body, true)];
        }

        return ['items' => $items, 'selected' => $selected];
    }
}
