<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use Illuminate\Support\Facades\DB;

/**
 * Faz 3 okur tarafı (phase3.service.ts): çeviri dil seçenekleri (G1), bölüm medyası (G2), eleştiriler (G4).
 * Değişmez kural 2: yalnızca reader_* görünümleri.
 */
class Phase3ReaderService
{
    public function __construct(private readonly ReaderBase $base) {}

    /** Eserin okura açık bölümü yoksa ya da düzey yaşa kapalıysa 404; aksi hâlde eserin yazar kimliği. */
    private function visible(string $workId, ?string $viewerId): string
    {
        $w = DB::table('reader_parts')->where('work_id', $workId)->first(['level_code', 'author_account_id']) ?? throw ApiError::notFound();
        $this->base->requireLevel($w->level_code, $viewerId);

        return $w->author_account_id;
    }

    public function translations(string $workId, ?string $viewerId): array
    {
        $this->visible($workId, $viewerId);

        return DB::table('reader_translations as t')->join('languages as l', 'l.code', '=', 't.language_code')
            ->where('t.original_work_id', $workId)->orderBy('l.name_native')
            ->get(['t.translation_work_id', 't.language_code', 'l.name_native', 't.translation_title', 't.machine', 't.translator_pen_name', 't.published_parts'])
            ->map(fn ($r) => ['workId' => $r->translation_work_id, 'language' => $r->language_code, 'languageName' => $r->name_native,
                'title' => $r->translation_title, 'translatorPenName' => $r->translator_pen_name, 'machine' => (bool) $r->machine,
                'publishedParts' => (int) $r->published_parts])->all();
    }

    public function partMedia(string $partId): array
    {
        return DB::table('reader_part_media')->where('part_id', $partId)->orderBy('sort_order')->get()
            ->map(fn ($r) => ['id' => $r->media_id, 'kind' => $r->kind, 'mimeType' => $r->mime_type, 'altText' => $r->alt_text ?? '',
                'caption' => $r->caption, 'externalUrl' => $r->external_url, 'width' => $r->width, 'height' => $r->height])->all();
    }

    public function critiques(string $workId, ?string $viewerId): array
    {
        $authorId = $this->visible($workId, $viewerId);

        return DB::table('reader_critiques')->where('work_id', $workId)->orderByDesc('published_at')->get()
            ->map(fn ($r) => ['id' => $r->critique_id, 'title' => $r->title, 'body' => $r->body, 'criticPenName' => $r->critic_pen_name,
                'publishedAt' => $r->published_at, 'replyBody' => $r->reply_body, 'repliedAt' => $r->replied_at,
                'canReply' => $viewerId !== null && $viewerId === $authorId && $r->reply_body === null])->all();
    }
}
