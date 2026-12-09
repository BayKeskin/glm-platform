<?php

namespace App\Modules\Review;

use Illuminate\Support\Facades\DB;

/**
 * Eserin düzeyini değiştirir ve kategorisini yeni düzeyin kategorisine taşır (level-move.ts, E1). Yeni düzeyin
 * kategorisi yoksa eser hiçbir listeye girmez. `from` verilirse yalnızca eser hâlâ o düzeydeyse değiştirir.
 */
final class LevelMove
{
    public static function move(string $workId, string $level, ?string $from = null): void
    {
        $w = DB::table('works')->where('id', $workId)->first(['level_code', 'category_id']);
        if (! $w || ($from !== null && $w->level_code !== $from)) {
            return;
        }
        $categoryId = $w->category_id;
        if ($categoryId) {
            $old = DB::table('categories')->where('id', $categoryId)->first(['season_id', 'genre_code', 'section', 'language_code']);
            $categoryId = DB::table('categories')->where('season_id', $old->season_id)->where('genre_code', $old->genre_code)
                ->where('section', $old->section)->where('language_code', $old->language_code)->where('level_code', $level)->value('id');
        }
        DB::table('works')->where('id', $workId)->update(['level_code' => $level, 'category_id' => $categoryId]);
    }
}
