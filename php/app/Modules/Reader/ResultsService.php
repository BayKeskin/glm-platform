<?php

namespace App\Modules\Reader;

use App\Modules\Admin\AdminRules;
use App\Support\Clock;
use App\Support\DefaultLanguage;
use Illuminate\Support\Facades\DB;

/**
 * O-15 sonuçlar ve ödüller (E5; reader/results.service.ts). Yalnızca ilan edilmiş, geri alınmamış ödüller
 * (`reader_awards`) ve ilan kaydı (`reader_category_results`) okunur; puanlar ve tam sıralama okura gösterilmez.
 * Çocuk kategorilerinde ad yalnızca velinin ayrıca onayladığı yazımla, değilse rumuz.
 */
class ResultsService
{
    private const KIND_ORDER = ['first', 'second', 'third', 'discovery', 'readers_choice'];

    private const CHILD_LEVELS = ['primary', 'middle'];

    public function page(?int $year, ?string $categoryId): array
    {
        $seasons = DB::table('seasons as s')->join('programs as p', 'p.id', '=', 's.program_id')
            ->leftJoin('themes as t', fn ($j) => $j->on('t.season_id', '=', 's.id')->where('t.language_code', DefaultLanguage::code()))
            ->where('p.slug', config('qlm.default_program'))->whereIn('s.status', ['judging', 'results', 'archived'])->orderByDesc('s.season_year')
            ->get(['s.id', 's.season_year', 's.status', 's.appeal_days', 's.rules', 't.title']);
        $list = $seasons->map(fn ($s) => ['year' => (int) $s->season_year, 'theme' => $s->title])->all();
        $announced = array_flip(DB::table('reader_category_results')->distinct()->pluck('season_id')->all());
        $s = ($year ? $seasons->first(fn ($x) => (int) $x->season_year === $year) : null)
            ?? $seasons->first(fn ($x) => isset($announced[$x->id])) ?? $seasons->first();
        if (! $s) {
            return ['seasons' => $list, 'season' => null, 'categories' => [], 'selected' => null];
        }
        $cats = DB::table('categories')->where('season_id', $s->id)->where('is_open', true)->orderBy('genre_code')->orderBy('level_code')
            ->get(['id', 'genre_code', 'level_code', 'section', 'judge_weight', 'reader_weight']);
        $results = DB::table('reader_category_results')->where('season_id', $s->id)->get()->keyBy('category_id');
        $awards = DB::table('reader_awards')->where('season_id', $s->id)
            ->get(['category_id', 'kind', 'work_id', 'work_title', 'pen_name', 'public_name', 'promoted_from']);
        // Bazı kategoriler ilan edilmişken bekleyen kategori listelenmez ("bekletiliyor" açık dosya olduğunu dolaylı söyler)
        $shown = $results->isNotEmpty() ? $cats->filter(fn ($c) => $results->has($c->id)) : $cats;
        $categories = $shown->map(function ($c) use ($results, $awards, $s) {
            $r = $results->get($c->id);
            $at = Clock::parse($r?->announced_at);

            return ['categoryId' => $c->id, 'genre' => $c->genre_code, 'level' => $c->level_code, 'section' => $c->section,
                'state' => $r ? 'announced' : 'pending', 'announcedAt' => $at,
                'appealUntil' => $at?->modify('+'.(int) $s->appeal_days.' days'), 'noAward' => (bool) ($r->no_award ?? false),
                'updateNote' => $r->update_note ?? null, 'childLevel' => in_array($c->level_code, self::CHILD_LEVELS, true),
                'weights' => ['judge' => (float) $c->judge_weight, 'reader' => (float) $c->reader_weight],
                'awards' => $r ? $awards->where('category_id', $c->id)->sortBy(fn ($a) => array_search($a->kind, self::KIND_ORDER, true))
                    ->map(fn ($a) => ['kind' => $a->kind, 'workId' => $a->work_id, 'title' => $a->work_title,
                        'name' => $a->public_name ?? $a->pen_name, 'promoted' => (bool) $a->promoted_from])->values()->all() : []];
        })->values();
        $selected = ($categoryId ? $categories->firstWhere('categoryId', $categoryId)['categoryId'] ?? null : null)
            ?? $categories->firstWhere('state', 'announced')['categoryId'] ?? $categories->first()['categoryId'] ?? null;

        return ['seasons' => $list, 'season' => ['year' => (int) $s->season_year, 'theme' => $s->title, 'appealDays' => (int) $s->appeal_days,
            'bonusPct' => AdminRules::rules($s->rules)['consistencyBonusPct']], 'categories' => $categories->all(), 'selected' => $selected];
    }
}
