<?php

namespace App\Modules\Identity\Oidc;

use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use Illuminate\Support\Facades\DB;

/**
 * Açık arayüzün veri uçları (open-api.service.ts). Katalog yalnızca okur görünümünden (yayımlanmış, kişisel veri yok);
 * kullanıcının yarışma kaydı yalnızca kendi jetonuyla ve yalnızca yetişkin hesapta döner, eser metni içermez.
 */
class OpenApiService
{
    public function catalog(int $limit, ?string $cursor): array
    {
        $q = DB::table('reader_parts')->where('section', '<>', 'little_pens')->groupBy('work_id')->orderBy('work_id')->limit($limit + 1)
            ->selectRaw('work_id, MIN(work_title) AS title, MIN(pen_name) AS pen_name, MIN(genre_code) AS genre, MIN(language_code) AS language,
                MIN(work_status) AS status, COUNT(*) AS parts');
        if ($cursor) {
            $q->where('work_id', '>', $cursor);
        }
        $rows = $q->get();
        $page = $rows->take($limit);

        return ['works' => $page->map(fn ($r) => ['workId' => $r->work_id, 'title' => $r->title, 'penName' => $r->pen_name,
            'genre' => $r->genre, 'language' => $r->language, 'status' => (string) $r->status, 'parts' => (int) $r->parts])->values()->all(),
            'nextCursor' => $rows->count() > $limit ? $page->last()->work_id : null];
    }

    public function competitionRecord(string $accountId): array
    {
        $birth = DB::table('accounts')->where('id', $accountId)->value('birth_date') ?? throw ApiError::notFound();
        if (ReaderBase::age($birth) < 18) {
            throw ApiError::make(403, 'minor', t('api.oidc.minorRecord'));
        }

        return ['works' => DB::table('works as w')->leftJoin('seasons as s', 's.id', '=', 'w.season_id')->where('w.author_account_id', $accountId)
            ->where('w.status', '<>', 'draft')->whereNull('w.original_work_id')->orderByDesc('w.created_at')
            ->get(['w.id', 'w.title', 'w.genre_code', 'w.status', 's.season_year'])
            ->map(fn ($r) => ['workId' => $r->id, 'title' => $r->title, 'genre' => $r->genre_code, 'status' => $r->status,
                'seasonYear' => $r->season_year === null ? null : (int) $r->season_year])->all()];
    }
}
