<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use Illuminate\Support\Facades\DB;

/** O-12 Yazar profili (author.service.ts). 18 altında yalnızca rumuz ve eserler: özgeçmiş görünümde zaten boştur. */
class AuthorService
{
    public function __construct(private readonly ReaderBase $base) {}

    public function author(string $penName, ?string $viewerId): array
    {
        $p = DB::table('reader_profiles')->where('pen_name', $penName)->first(['account_id', 'pen_name', 'bio']) ?? throw ApiError::notFound();
        $titles = DB::table('reader_author_titles')->where('account_id', $p->account_id)->get(['craft_code', 'rank', 'rank_titles_i18n']);
        $parts = DB::table('reader_parts')->where('author_account_id', $p->account_id)->orderBy('work_id')->orderBy('part_no')
            ->get(['work_id', 'part_no', 'work_title', 'genre_code', 'level_code', 'work_status']);
        $levels = DB::table('levels')->pluck('name_i18n', 'code');
        $allowed = array_flip($this->base->allowedLevels($viewerId));
        $blocked = $viewerId && DB::table('account_blocks')->where('blocker_account_id', $viewerId)->where('blocked_account_id', $p->account_id)->exists();

        $byWork = $parts->filter(fn ($r) => isset($allowed[$r->level_code]))->groupBy('work_id');
        $tops = $byWork->isEmpty() ? collect() : DB::table('daily_list_entries as e')->join('daily_lists as l', 'l.id', '=', 'e.list_id')
            ->whereIn('e.work_id', $byWork->keys())->where('l.kind', 'top10')->whereNotNull('l.published_at')
            ->get(['e.work_id', 'l.list_date'])->groupBy('work_id');

        $works = $byWork->map(function ($rows, $id) use ($levels, $tops) {
            $w = $rows->first();

            return ['workId' => $id, 'title' => $w->work_title, 'corner' => ReaderBase::cornerOf($w->genre_code),
                'levelName' => ReaderBase::i18n($levels[$w->level_code] ?? null), 'status' => ReaderBase::workStatus($w->work_status),
                'parts' => $rows->count(),
                'top10Days' => ($tops[$id] ?? collect())->map(fn ($t) => ReaderBase::toDate($t->list_date))->unique()->count()];
        })->values()->all();

        $awards = DB::table('reader_awards')->where('pen_name', $p->pen_name)->orderByDesc('season_year')
            ->get(['season_year', 'kind', 'work_title'])
            ->map(fn ($r) => ['title' => t('author.awardLine', ['year' => $r->season_year, 'work' => $r->work_title,
                'kind' => t('author.award_'.$r->kind)])])->all();

        return [
            'accountId' => $p->account_id, 'penName' => $p->pen_name, 'bio' => $p->bio,
            'titles' => $titles->map(function ($t) {
                $m = json_decode($t->rank_titles_i18n ?? 'null', true);
                $title = $t->craft_code && $t->rank ? ($m['tr'][$t->rank] ?? null) : null;

                return $title ? ['craft' => $t->craft_code, 'rank' => $t->rank, 'title' => $title] : null;
            })->filter()->values()->all(),
            'items' => $works, 'awards' => $awards,
            'isSelf' => $viewerId === $p->account_id, 'hidden' => $blocked,
        ];
    }
}
