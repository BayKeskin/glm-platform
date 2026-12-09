<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/** O-05 Eser sayfası ve O-06 Bölüm okuma (work.service.ts). Yayımlanmamış hiçbir şey okur görünümü dışına çıkmaz. */
class WorkService
{
    public function __construct(private readonly ReaderBase $base) {}

    public function work(string $workId, ?string $viewerId): array
    {
        $parts = DB::table('reader_parts')->where('work_id', $workId)->orderBy('part_no')
            ->get(['part_id', 'part_no', 'part_title', 'published_at', 'work_title', 'synopsis', 'genre_code', 'level_code',
                'language_code', 'work_status', 'pen_name', 'author_account_id', 'is_noncompeting']);
        $w = $parts->first() ?? throw ApiError::notFound();
        $this->base->requireLevel($w->level_code, $viewerId);
        $tz = $this->base->season()?->timezone ?? 'Europe/Istanbul';
        $partIds = $parts->pluck('part_id')->all();
        $readIds = $viewerId ? DB::table('reading_progress')->where('account_id', $viewerId)->where('verified_read', true)
            ->whereIn('part_id', $partIds)->pluck('part_id')->flip()->all() : [];
        $readers = DB::table('reading_progress')->where('verified_read', true)->whereIn('part_id', $partIds)->distinct()->count('account_id');
        $votes = DB::table('votes')->where('work_id', $workId)->where('status', 'valid')->get(['kind', 'q_recommend']);
        $lists = DB::table('daily_list_entries as e')->join('daily_lists as l', 'l.id', '=', 'e.list_id')
            ->where('e.work_id', $workId)->where('l.kind', 'top10')->whereNotNull('l.published_at')
            ->orderByDesc('l.list_date')->pluck('l.list_date');
        $ai = DB::table('reader_ai_declarations')->where('work_id', $workId)->first();
        $coAuthors = DB::table('reader_work_contributors')->where('work_id', $workId)->orderByDesc('is_lead')->orderBy('pen_name')
            ->get(['account_id', 'pen_name', 'role_code', 'is_lead']);
        $lastRead = $parts->filter(fn ($p) => isset($readIds[$p->part_id]))->pluck('part_no')->map(fn ($n) => (int) $n)->all();
        $lastNo = (int) $parts->last()->part_no;
        $liked = $votes->filter(fn ($v) => $v->kind === 'like' || (int) ($v->q_recommend ?? 0) >= 4)->count();
        $following = $viewerId && DB::table('follows')->where('account_id', $viewerId)->where('work_id', $workId)->exists();
        $inList = $viewerId && DB::table('reading_list_items')->where('account_id', $viewerId)->where('work_id', $workId)->exists();

        return [
            'workId' => $workId, 'title' => $w->work_title, 'penName' => $w->pen_name, 'synopsis' => $w->synopsis,
            'corner' => ReaderBase::cornerOf($w->genre_code),
            'genreName' => ReaderBase::i18n(DB::table('genres')->where('code', $w->genre_code)->value('name_i18n')),
            'levelCode' => $w->level_code,
            'levelName' => ReaderBase::i18n(DB::table('levels')->where('code', $w->level_code)->value('name_i18n')),
            'languageCode' => $w->language_code, 'status' => ReaderBase::workStatus($w->work_status),
            'isNoncompeting' => (bool) $w->is_noncompeting,
            'parts' => $parts->map(fn ($p) => ['partNo' => (int) $p->part_no, 'title' => $p->part_title,
                'publishedAt' => ReaderBase::dayIn($tz, Clock::parse($p->published_at)), 'read' => isset($readIds[$p->part_id])])->all(),
            'continuePartNo' => $lastRead ? min(max($lastRead) + 1, $lastNo) : null,
            'stats' => ['readers' => $readers, 'likedPercent' => $votes->count() ? (int) round($liked / $votes->count() * 100) : null],
            'listDates' => $lists->map(fn ($d) => ReaderBase::toDate($d))->all(),
            'aiDeclaration' => $ai ? ['none' => (bool) $ai->used_none, 'spellcheck' => (bool) $ai->used_spellcheck,
                'ideation' => (bool) $ai->used_ideation, 'other' => (bool) $ai->used_other, 'detail' => $ai->detail] : null,
            'isAuthor' => $viewerId !== null && ($viewerId === $w->author_account_id || $coAuthors->contains('account_id', $viewerId)),
            'coAuthors' => $coAuthors->count() > 1 ? $coAuthors->map(fn ($c) => ['penName' => $c->pen_name, 'role' => $c->role_code,
                'isLead' => (bool) $c->is_lead])->all() : [],
            'readTogether' => $w->level_code === 'primary',
            'following' => $following,
            'inReadingList' => $inList,
        ];
    }

    public function part(string $workId, int $partNo, ?string $viewerId): array
    {
        $p = DB::table('reader_parts')->where('work_id', $workId)->where('part_no', $partNo)
            ->first(['part_id', 'part_no', 'part_title', 'is_final', 'published_at', 'body', 'word_count', 'work_title', 'genre_code',
                'level_code', 'language_code', 'work_status', 'pen_name', 'author_account_id']) ?? throw ApiError::notFound();
        $this->base->requireLevel($p->level_code, $viewerId);
        if ($this->base->readingBreak($viewerId)['limited']) {
            throw ApiError::make(403, 'daily_limit', t('api.reader.dailyLimit'));
        }
        $list = DB::table('reader_parts')->where('work_id', $workId)->orderBy('part_no')->pluck('part_no')->map(fn ($n) => (int) $n)->all();
        $i = array_search($partNo, $list, true);

        return [
            'partId' => $p->part_id, 'workId' => $workId, 'workTitle' => $p->work_title, 'penName' => $p->pen_name,
            'corner' => ReaderBase::cornerOf($p->genre_code), 'levelCode' => $p->level_code,
            'levelName' => ReaderBase::i18n(DB::table('levels')->where('code', $p->level_code)->value('name_i18n')),
            'languageCode' => $p->language_code, 'partNo' => (int) $p->part_no, 'partTitle' => $p->part_title,
            'publishedAt' => ReaderBase::dayIn($this->base->season()?->timezone ?? 'Europe/Istanbul', Clock::parse($p->published_at)),
            'readingMinutes' => ReaderBase::readingMinutes((int) $p->word_count),
            'body' => json_decode($p->body, true), 'isFinal' => (bool) $p->is_final,
            'workStatus' => ReaderBase::workStatus($p->work_status),
            'previousPartNo' => $list[$i - 1] ?? null, 'nextPartNo' => $list[$i + 1] ?? null,
            'isAuthor' => $viewerId !== null && ($viewerId === $p->author_account_id || $this->base->isContributor($workId, $viewerId)),
        ];
    }
}
