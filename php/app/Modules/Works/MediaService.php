<?php

namespace App\Modules\Works;

use App\Modules\Admin\AdminBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * S-17 medya (G2; media.service.ts). Barındırmada zararlı yazılım taraması ve ffprobe olmadığı için dosya yükleme kapalıdır
 * (docs/php-gecis-plani.md §5); burada dış video bağlantısı, sıralama, bölüme ekleme ve kaldırma vardır. Daha önce
 * taranmış (`scanned_at` dolu) dosyalar sunulmaya devam eder. Erişilebilirlik açıklaması ve iki beyan her öğede zorunludur.
 */
class MediaService
{
    /** Bölüme dosya eklenebilen durumlar (gönderilmemiş). */
    private const EDITABLE = ['draft', 'changes_requested'];

    public function __construct(private readonly WorksBase $base) {}

    /** genres.media_rules: {"image": {...}, "video": {...}, "link": true}. Boş ya da bozuksa null. */
    public static function parseRules(mixed $raw): ?array
    {
        $r = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($r)) {
            return null;
        }
        $strs = fn ($v) => is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
        $n = fn ($v, $d) => (is_int($v) || is_float($v)) && $v > 0 ? $v : $d;
        $img = is_array($r['image'] ?? null) ? $r['image'] : null;
        $vid = is_array($r['video'] ?? null) ? $r['video'] : null;

        return ['image' => $img ? ['mime' => $strs($img['mime'] ?? []), 'maxBytes' => $n($img['maxBytes'] ?? null, 5_000_000)] : null,
            'video' => $vid ? ['mime' => $strs($vid['mime'] ?? []), 'maxBytes' => $n($vid['maxBytes'] ?? null, 200_000_000),
                'maxSeconds' => $n($vid['maxSeconds'] ?? null, 600), 'afterScript' => ($vid['afterScript'] ?? false) === true] : null,
            'link' => ($r['link'] ?? false) === true];
    }

    private function rulesFor(string $genre): ?array
    {
        return self::parseRules(DB::table('genres')->where('code', $genre)->value('media_rules'));
    }

    public function page(string $accountId): array
    {
        $rows = DB::table('media_assets')->where('owner_account_id', $accountId)->where('status', '<>', 'deleted')
            ->whereIn('kind', ['image', 'video', 'link'])->orderBy('sort_order')->orderBy('created_at')->get();
        $attach = DB::table('work_part_media as m')->join('work_parts as p', 'p.id', '=', 'm.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('w.author_account_id', $accountId)->get(['m.media_id', 'w.id as work_id', 'w.title', 'p.part_no']);
        $genres = DB::table('genres')->whereNotNull('media_rules')->orderBy('code')
            ->get(['code', 'name_i18n', 'media_rules', 'review_target_hours', 'review_limit_hours']);
        $rules = [];
        foreach ($genres as $g) {
            if ($r = self::parseRules($g->media_rules)) {
                $rules[] = ['genre' => $g->code, 'genreName' => AdminBase::tr($g->name_i18n), ...$r,
                    'reviewTargetHours' => $g->review_target_hours, 'reviewLimitHours' => $g->review_limit_hours];
            }
        }
        $allowed = array_column($rules, 'genre');
        $works = DB::table('works')->where('author_account_id', $accountId)->whereIn('status', ['draft', 'active'])
            ->whereNull('original_work_id')->whereIn('genre_code', $allowed ?: [''])->orderByDesc('created_at')->get(['id', 'title', 'genre_code']);
        $parts = $works->isEmpty() ? collect() : DB::table('work_parts')->whereIn('work_id', $works->pluck('id'))->orderBy('part_no')
            ->get(['work_id', 'part_no', 'title', 'status']);

        return ['items' => $rows->map(fn ($m) => ['id' => $m->id, 'kind' => $m->kind, 'fileName' => $m->file_name, 'mimeType' => $m->mime_type,
            'byteSize' => (int) $m->byte_size, 'status' => $m->status, 'failureReason' => $m->failure_reason, 'altText' => $m->alt_text,
            'externalUrl' => $m->external_url, 'sortOrder' => (int) $m->sort_order, 'createdAt' => $m->created_at,
            'attachedTo' => $attach->where('media_id', $m->id)->map(fn ($a) => ['workId' => $a->work_id, 'workTitle' => $a->title,
                'partNo' => (int) $a->part_no])->values()->all()])->all(),
            'rules' => $rules, 'uploadsOpen' => false,
            'works' => $works->map(fn ($w) => ['workId' => $w->id, 'title' => $w->title, 'genre' => $w->genre_code,
                'parts' => $parts->where('work_id', $w->id)->map(fn ($p) => ['partNo' => (int) $p->part_no, 'title' => $p->title,
                    'editable' => in_array($p->status, self::EDITABLE, true)])->values()->all()])->all()];
    }

    private function own(string $accountId, string $id): object
    {
        return DB::table('media_assets')->where('id', $id)->where('owner_account_id', $accountId)->where('status', '<>', 'deleted')->first()
            ?? throw ApiError::notFound();
    }

    private function nextOrder(string $accountId): int
    {
        return (int) (DB::table('media_assets')->where('owner_account_id', $accountId)->max('sort_order') ?? -1) + 1;
    }

    /** @param array{workId:string, url:string, altText:string, durationSeconds:?int, thirdParty:bool, persons:bool} $b */
    public function link(string $accountId, array $b): string
    {
        $w = $this->base->ownWork($accountId, $b['workId']);
        if ($w->original_work_id) {
            throw ApiError::notFound();
        }
        $r = $this->rulesFor($w->genre_code);
        if (! $r || ! $r['link']) {
            throw ApiError::make(422, 'media_not_allowed', t('api.media.linkNotAllowed'));
        }
        if ($r['video'] && $b['durationSeconds'] && $b['durationSeconds'] > $r['video']['maxSeconds']) {
            throw ApiError::make(422, 'video_too_long', t('api.media.tooLong', ['seconds' => $r['video']['maxSeconds']]),
                ['durationSeconds' => t('api.media.tooLongField')]);
        }
        if ($r['video']['afterScript'] ?? false) {
            if (! DB::table('work_parts')->where('work_id', $w->id)->where('status', 'published')->exists()) {
                throw ApiError::make(409, 'script_first', t('api.media.scriptFirst'));
            }
        }
        if (! $b['thirdParty'] || ! $b['persons']) {
            throw ApiError::make(422, 'declarations', t('api.media.declarations'), [($b['thirdParty'] ? 'persons' : 'thirdParty') => t('api.media.declarationField')]);
        }
        $id = Secrets::uuid();
        $now = Clock::db();
        DB::table('media_assets')->insert(['id' => $id, 'owner_account_id' => $accountId, 'kind' => 'link', 'storage_key' => "link:{$id}",
            'mime_type' => 'text/uri-list', 'byte_size' => 0, 'checksum' => hash('sha256', $b['url']), 'status' => 'ready',
            'external_url' => $b['url'], 'alt_text' => $b['altText'], 'third_party_declared' => true, 'persons_declared' => true,
            'sort_order' => $this->nextOrder($accountId), 'duration_ms' => $b['durationSeconds'] ? $b['durationSeconds'] * 1000 : null,
            'created_at' => $now, 'updated_at' => $now]);

        return $id;
    }

    /** Öğeyi bir basamak yukarı ya da aşağı alır (sıra yalnızca sahibin öğeleri arasında). */
    public function move(string $accountId, string $id, string $dir): void
    {
        $this->own($accountId, $id);
        DB::transaction(function () use ($accountId, $id, $dir) {
            $ids = DB::table('media_assets')->where('owner_account_id', $accountId)->where('status', '<>', 'deleted')
                ->whereIn('kind', ['image', 'video', 'link'])->orderBy('sort_order')->orderBy('created_at')->lockForUpdate()->pluck('id')->all();
            $i = array_search($id, $ids, true);
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if ($i === false || $j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $x) {
                DB::table('media_assets')->where('id', $x)->update(['sort_order' => $n]);
            }
        });
    }

    public function remove(string $accountId, string $id): void
    {
        $m = $this->own($accountId, $id);
        if (DB::table('part_media')->where('media_id', $id)->exists()) {
            throw ApiError::make(409, 'in_use', t('api.media.inUse'));
        }
        DB::transaction(function () use ($id) {
            DB::table('work_part_media')->where('media_id', $id)->delete();
            DB::table('media_assets')->where('id', $id)->update(['status' => 'deleted', 'updated_at' => Clock::db()]);
        });
        if ($m->kind !== 'link') {
            @unlink(self::path($m->storage_key));
        }
    }

    private function editablePart(string $accountId, string $workId, int $partNo): array
    {
        $w = $this->base->ownWork($accountId, $workId);
        $part = DB::table('work_parts')->where('work_id', $w->id)->where('part_no', $partNo)->first(['id', 'status']) ?? throw ApiError::notFound();
        if (! in_array($part->status, self::EDITABLE, true)) {
            throw ApiError::make(409, 'not_editable', t('api.media.notEditable'));
        }

        return [$w, $part];
    }

    public function attach(string $accountId, string $id, string $workId, int $partNo, ?string $caption): void
    {
        $m = $this->own($accountId, $id);
        if ($m->status !== 'ready') {
            throw ApiError::make(409, 'not_ready', t('api.media.notReady'));
        }
        [$w, $part] = $this->editablePart($accountId, $workId, $partNo);
        $r = $this->rulesFor($w->genre_code);
        if (! $r || ($m->kind === 'image' && ! $r['image']) || ($m->kind === 'video' && ! $r['video']) || ($m->kind === 'link' && ! $r['link'])) {
            throw ApiError::make(422, 'media_not_allowed', t('api.media.notAllowed'));
        }
        if (in_array($m->kind, ['video', 'link'], true) && $r['video'] && $m->duration_ms && $m->duration_ms > $r['video']['maxSeconds'] * 1000 + 500) {
            throw ApiError::make(422, 'video_too_long', t('api.media.tooLong', ['seconds' => $r['video']['maxSeconds']]));
        }
        DB::table('work_part_media')->upsert([['part_id' => $part->id, 'media_id' => $id, 'sort_order' => $m->sort_order, 'caption' => $caption]],
            ['part_id', 'media_id'], ['caption']);
    }

    public function detach(string $accountId, string $id, string $workId, int $partNo): void
    {
        $this->own($accountId, $id);
        [, $part] = $this->editablePart($accountId, $workId, $partNo);
        DB::table('work_part_media')->where('part_id', $part->id)->where('media_id', $id)->delete();
    }

    public static function path(string $key): string
    {
        return storage_path('app/media/'.preg_replace('/[^A-Za-z0-9._-]/', '_', $key));
    }

    /** Yayımlanmış bölümün taranmış dosyası herkese; diğerleri yalnızca sahibine. Bağlantılar dosya değildir. */
    public function file(?string $accountId, string $id): array
    {
        $pub = DB::table('reader_part_media')->where('media_id', $id)->exists();
        $m = DB::table('media_assets')->where('id', $id)->whereIn('kind', ['image', 'video'])->where('status', 'ready')
            ->whereNotNull('scanned_at')->first();
        if (! $m || (! $pub && $m->owner_account_id !== $accountId)) {
            throw ApiError::notFound();
        }
        $p = self::path($m->storage_key);
        if (! is_file($p)) {
            throw ApiError::notFound();
        }

        return ['path' => $p, 'mime' => $m->mime_type, 'name' => $m->file_name ?? 'dosya'];
    }
}
