<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/** D5 engelleme, D6 takip ve okuma listesi, O-11 kitaplık (shelf.service.ts). */
class ShelfService
{
    public function __construct(private readonly ReaderBase $base) {}

    private function requireWork(string $workId, string $viewerId): void
    {
        $level = DB::table('reader_parts')->where('work_id', $workId)->value('level_code') ?? throw ApiError::notFound();
        $this->base->requireLevel($level, $viewerId);
    }

    public function follow(string $workId, string $viewerId, bool $on): void
    {
        $this->toggle('follows', 'created_at', $workId, $viewerId, $on);
    }

    public function readingList(string $workId, string $viewerId, bool $on): void
    {
        $this->toggle('reading_list_items', 'added_at', $workId, $viewerId, $on);
    }

    private function toggle(string $table, string $at, string $workId, string $viewerId, bool $on): void
    {
        if ($on) {
            $this->requireWork($workId, $viewerId);
            DB::table($table)->insertOrIgnore(['account_id' => $viewerId, 'work_id' => $workId, $at => Clock::db()]);
        } else {
            DB::table($table)->where('account_id', $viewerId)->where('work_id', $workId)->delete();
        }
    }

    /** Engelleme: yalnızca engelleyenin gördüğü yorumları süzer, karşı tarafa bildirilmez. */
    public function block(string $penName, string $viewerId, bool $on): void
    {
        $target = DB::table('reader_profiles')->where('pen_name', $penName)->value('account_id') ?? throw ApiError::notFound();
        if ($target === $viewerId) {
            throw ApiError::make(400, 'validation', t('api.shelf.selfBlock'));
        }
        if ($on) {
            DB::table('account_blocks')->insertOrIgnore(['blocker_account_id' => $viewerId, 'blocked_account_id' => $target]);
        } else {
            DB::table('account_blocks')->where('blocker_account_id', $viewerId)->where('blocked_account_id', $target)->delete();
        }
    }

    private static function empty(string $workId): array
    {
        return ['workId' => $workId, 'available' => false, 'title' => null, 'penName' => null, 'corner' => null,
            'levelName' => null, 'partNo' => null, 'vote' => null];
    }

    /** Eser kimliklerinden kart bilgisi; yayında olmayan ya da okura kapalı eser listede yok. */
    private function describe(array $workIds, string $viewerId): array
    {
        if (! $workIds) {
            return [];
        }
        $allowed = array_flip($this->base->allowedLevels($viewerId));
        $levels = DB::table('levels')->pluck('name_i18n', 'code');
        $out = [];
        $rows = DB::table('reader_parts')->whereIn('work_id', $workIds)->orderBy('work_id')->orderBy('part_no')
            ->get(['work_id', 'work_title', 'pen_name', 'genre_code', 'level_code']);
        foreach ($rows as $r) {
            if (isset($out[$r->work_id]) || ! isset($allowed[$r->level_code])) {
                continue;
            }
            $out[$r->work_id] = ['workId' => $r->work_id, 'available' => true, 'title' => $r->work_title, 'penName' => $r->pen_name,
                'corner' => ReaderBase::cornerOf($r->genre_code), 'levelName' => ReaderBase::i18n($levels[$r->level_code] ?? null),
                'partNo' => null, 'vote' => null];
        }

        return $out;
    }

    public function library(string $viewerId): array
    {
        $follows = DB::table('follows')->where('account_id', $viewerId)->orderByDesc('created_at')->limit(100)->pluck('work_id')->all();
        $list = DB::table('reading_list_items')->where('account_id', $viewerId)->orderByDesc('added_at')->limit(100)->pluck('work_id')->all();
        $votes = DB::table('votes')->leftJoin('reader_parts', 'reader_parts.part_id', '=', 'votes.part_id')
            ->where('votes.account_id', $viewerId)->orderByDesc('votes.created_at')->limit(100)
            ->get(['votes.part_id', 'votes.work_id', 'votes.kind', 'votes.q_theme', 'votes.q_thought', 'votes.q_recommend', 'votes.created_at', 'reader_parts.part_no']);
        $progress = DB::table('reading_progress as rp')->join('reader_parts as p', 'p.part_id', '=', 'rp.part_id')
            ->where('rp.account_id', $viewerId)->orderByDesc('rp.updated_at')->orderByDesc('p.part_no')->limit(200)
            ->get(['p.work_id', 'p.part_no', 'rp.verified_read']);

        // Okumaya devam: eser başına en son hareket; doğrulanmışsa sonraki bölüm, değilse aynı bölüm.
        $latest = [];
        foreach ($progress as $r) {
            $latest[$r->work_id] ??= ['partNo' => (int) $r->part_no, 'verified' => (bool) $r->verified_read];
        }
        $continueIds = array_slice(array_keys($latest), 0, 30);
        $partNos = $continueIds ? DB::table('reader_parts')->whereIn('work_id', $continueIds)->orderBy('part_no')
            ->get(['work_id', 'part_no'])->groupBy('work_id') : collect();

        $ids = array_values(array_unique([...$continueIds, ...$follows, ...$list, ...$votes->pluck('work_id')->all()]));
        $cards = $this->describe($ids, $viewerId);
        $card = fn (string $id) => $cards[$id] ?? self::empty($id);

        $cont = [];
        foreach ($continueIds as $id) {
            if (! isset($cards[$id])) {
                continue;
            }
            $l = $latest[$id];
            $nos = ($partNos[$id] ?? collect())->pluck('part_no')->map(fn ($n) => (int) $n)->all();
            $next = $l['verified'] ? (collect($nos)->first(fn ($n) => $n > $l['partNo'])) : $l['partNo'];
            if ($next === null) {
                continue; // sonuna kadar okunmuş
            }
            $cont[] = [...$cards[$id], 'partNo' => $next];
        }

        return [
            'continue' => array_slice($cont, 0, 12),
            'following' => array_map($card, $follows),
            'list' => array_map($card, $list),
            'voted' => $votes->map(fn ($v) => [...$card($v->work_id), 'partId' => $v->part_id,
                'partNo' => $v->part_no === null ? null : (int) $v->part_no,
                'vote' => ['like' => $v->kind === 'like', 'theme' => $v->q_theme, 'thought' => $v->q_thought, 'recommend' => $v->q_recommend]])->all(),
            'downloads' => [],
        ];
    }
}
