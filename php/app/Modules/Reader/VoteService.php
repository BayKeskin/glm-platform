<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * D3 oy verme ve O-07 oy formunun durumu (vote.service.ts). Formun açık olup olmadığına yalnızca sunucu karar verir.
 * Geri alınan oy aynı bölüme yeniden verilemez (Hocam'ın kararı, göç 0005 vote_withdrawals).
 */
class VoteService
{
    public function __construct(private readonly ReaderBase $base) {}

    private function existing(string $partId, string $viewerId): ?object
    {
        return DB::table('votes')->where('account_id', $viewerId)->where('part_id', $partId)
            ->first(['id', 'kind', 'q_theme', 'q_thought', 'q_recommend', 'created_at', 'status']);
    }

    /**
     * Formun durumu. $hasVote: okur bu bölüme zaten oy verdiyse kategori sınırı sayılmaz.
     *
     * @return array{gate:string, limit:?int, age:?int}
     */
    private function gate(object $ctx, ?string $viewerId, bool $hasVote): array
    {
        $limit = $ctx->category_id ? DB::table('categories')->where('id', $ctx->category_id)->value('max_votes_per_reader') : null;
        $limit = $limit === null ? null : (int) $limit;
        $done = fn (string $gate, ?int $age = null) => ['gate' => $gate, 'limit' => $limit, 'age' => $age];

        if ($ctx->section === 'little_pens') {
            return $done('not_available');
        }
        if (! $viewerId) {
            return $done('guest');
        }
        if ($ctx->author_account_id === $viewerId || $this->base->isContributor($ctx->work_id, $viewerId)) {
            return $done('own_work');
        }
        $facts = $this->base->viewerFacts($viewerId, $ctx->season_id);
        if (! $facts) {
            return $done('guest');
        }
        if ($facts['suspended']) {
            return $done('suspended', $facts['age']);
        }
        if ($facts['isJudge'] && ! $ctx->is_noncompeting) {
            return $done('judge', $facts['age']);
        }
        if ($ctx->level_code === 'primary' && ! $facts['guardianOrTeacher']) {
            return $done('adults_only', $facts['age']);
        }
        $season = $this->base->season();
        if ($season?->reading_ends_at && Clock::parse($season->reading_ends_at) < Clock::now()) {
            return $done('closed', $facts['age']);
        }
        if (! $hasVote && DB::table('vote_withdrawals')->where('account_id', $viewerId)->where('part_id', $ctx->part_id)->exists()) {
            return $done('withdrawn', $facts['age']);
        }
        $verified = DB::table('reading_progress')->where('account_id', $viewerId)->where('part_id', $ctx->part_id)
            ->where('verified_read', true)->exists();
        if (! $verified && ! $hasVote) {
            return $done('needs_read', $facts['age']);
        }
        if ($limit !== null && $ctx->category_id && ! $hasVote) {
            $n = DB::table('votes')->join('reader_parts', 'reader_parts.part_id', '=', 'votes.part_id')
                ->where('votes.account_id', $viewerId)->where('reader_parts.category_id', $ctx->category_id)
                ->where('votes.status', '!=', 'invalid')->count();
            if ($n >= $limit) {
                return $done('category_full', $facts['age']);
            }
        }

        return $done('open', $facts['age']);
    }

    public function view(string $partId, ?string $viewerId): array
    {
        $ctx = $this->base->partContext($partId);
        $this->base->requireLevel($ctx->level_code, $viewerId);
        $rules = $this->base->rules();
        $mine = $viewerId ? $this->existing($partId, $viewerId) : null;
        $g = $this->gate($ctx, $viewerId, (bool) $mine);
        $until = $mine ? Clock::parse($mine->created_at)->modify('+'.(int) round($rules['voteChangeHours'] * 3600).' seconds') : null;

        $previous = [];
        if ($g['gate'] === 'category_full' && $viewerId && $ctx->category_id) {
            $previous = DB::table('votes')->join('reader_parts', 'reader_parts.part_id', '=', 'votes.part_id')
                ->where('votes.account_id', $viewerId)->where('reader_parts.category_id', $ctx->category_id)
                ->orderByDesc('votes.created_at')
                ->get(['votes.part_id', 'reader_parts.work_id', 'reader_parts.work_title', 'reader_parts.part_no'])
                ->map(fn ($r) => ['partId' => $r->part_id, 'workId' => $r->work_id, 'workTitle' => $r->work_title,
                    'partNo' => (int) $r->part_no])->all();
        }

        return [
            'mode' => $g['age'] !== null && $g['age'] < 14 ? 'like' : 'three',
            'gate' => $g['gate'],
            'mine' => $mine ? [
                'theme' => $mine->q_theme === null ? null : (int) $mine->q_theme,
                'thought' => $mine->q_thought === null ? null : (int) $mine->q_thought,
                'recommend' => $mine->q_recommend === null ? null : (int) $mine->q_recommend,
                'score' => $mine->q_theme === null ? null : (int) round(((int) $mine->q_theme + (int) $mine->q_thought + (int) $mine->q_recommend) / 3),
                'like' => $mine->kind === 'like',
                'changeableUntil' => $until && $until > Clock::now() ? $until : null,
            ] : null,
            'previous' => $previous,
            'limit' => $g['limit'],
        ];
    }

    /** @param array{like?:bool, score?:?int, theme?:?int, thought?:?int, recommend?:?int} $body */
    public function submit(string $partId, string $viewerId, array $body): void
    {
        $ctx = $this->base->partContext($partId);
        $this->base->requireLevel($ctx->level_code, $viewerId);
        $rules = $this->base->rules();
        $prev = $this->existing($partId, $viewerId);
        $g = $this->gate($ctx, $viewerId, (bool) $prev);
        if ($g['gate'] !== 'open') {
            throw ApiError::make(403, 'vote_closed', t('api.vote.gate_'.$g['gate']));
        }

        $like = $g['age'] !== null && $g['age'] < 14;
        // Tefrika önerisi §10: okur yalnızca tek beğeni puanı (1-5) verir; puan üç sütuna da yazılır, böylece ortalamalar ve
        // liste hesapları değişmeden sürer. Eski üç alanlı gövde kabul edilmeye devam eder.
        $one = $body['score'] ?? null;
        $scores = is_int($one) ? [$one, $one, $one] : array_map(fn ($k) => $body[$k] ?? null, ['theme', 'thought', 'recommend']);
        $valid = $like ? ($body['like'] ?? false) === true
            : ! in_array(null, $scores, true) && min($scores) >= 1 && max($scores) <= 5;
        if (! $valid) {
            throw ApiError::make(400, 'validation', t($like ? 'api.vote.likeOnly' : 'api.vote.threeRequired'),
                ['theme' => t('api.vote.threeField')]);
        }

        if ($prev) {
            $until = Clock::parse($prev->created_at)->getTimestamp() + (int) round($rules['voteChangeHours'] * 3600);
            if (Clock::now()->getTimestamp() > $until) {
                throw ApiError::make(409, 'vote_locked', t('api.vote.locked'));
            }
        }

        $values = [
            'kind' => $like ? 'like' : 'three_question',
            'q_theme' => $like ? null : $scores[0],
            'q_thought' => $like ? null : $scores[1],
            'q_recommend' => $like ? null : $scores[2],
            'weight' => $like ? $rules['voteChildWeight'] : $this->badgeWeight($viewerId),
        ];
        if ($prev) {
            DB::table('votes')->where('id', $prev->id)->update($values);

            return;
        }

        $since = Clock::db(Clock::now()->modify('-'.(int) $rules['voteBurstMinutes'].' minutes'));
        $recent = DB::table('votes')->where('account_id', $viewerId)->where('created_at', '>', $since)->count();
        $suspicious = $recent + 1 >= $rules['voteBurstCount'];
        $id = Secrets::uuid();
        DB::table('votes')->insert(['id' => $id, 'account_id' => $viewerId, 'part_id' => $partId, 'work_id' => $ctx->work_id,
            'status' => $suspicious ? 'suspicious' : 'valid', 'created_at' => Clock::db(), ...$values]);
        // Şüpheli oy kabul edilir ve işaretlenir (E2); okura bir şey gösterilmez.
        if ($suspicious) {
            $this->base->flagVote($id, $ctx->work_id, ['votes' => $recent + 1, 'minutes' => $rules['voteBurstMinutes']]);
        }
    }

    /**
     * Oyu geri alma (kategori sınırı dolunca yer açmak için). Oy satırı çıkar, kaydı vote_withdrawals'ta kalır ve okur
     * aynı bölüme yeniden oy veremez: 24 saatlik süre geri alıp yeniden vererek sıfırlanamaz, şüpheli oyun kanıtı
     * kaybolmaz. Okur dönemi bittiyse oylar sabittir; geçersiz sayılmış oy geri alınamaz.
     */
    public function withdraw(string $partId, string $viewerId): void
    {
        $season = $this->base->season();
        if ($season?->reading_ends_at && Clock::parse($season->reading_ends_at) < Clock::now()) {
            throw ApiError::make(403, 'vote_closed', t('api.vote.gate_closed'));
        }
        $moved = DB::transaction(function () use ($partId, $viewerId) {
            $v = DB::table('votes')->where('account_id', $viewerId)->where('part_id', $partId)
                ->where('status', '!=', 'invalid')->lockForUpdate()->first();
            if (! $v || ! DB::table('votes')->where('id', $v->id)->delete()) {
                return false;
            }
            DB::table('vote_withdrawals')->insert([
                'account_id' => $v->account_id, 'part_id' => $v->part_id, 'work_id' => $v->work_id, 'vote_id' => $v->id,
                'vote_status' => $v->status, 'vote_kind' => $v->kind, 'q_theme' => $v->q_theme, 'q_thought' => $v->q_thought,
                'q_recommend' => $v->q_recommend, 'weight' => $v->weight, 'voted_at' => $v->created_at, 'withdrawn_at' => Clock::db(),
            ]);

            return true;
        });
        if (! $moved && $this->existing($partId, $viewerId)) {
            throw ApiError::make(409, 'vote_locked', t('api.vote.cannotWithdraw'));
        }
    }

    /** Rozetlerin en yükseği; yoksa 1. Ağırlık oy anında sabitlenir, sonradan değişmez. */
    private function badgeWeight(string $viewerId): float
    {
        $season = $this->base->season();
        if (! $season || $this->base->fraudSanctioned($viewerId)) {
            return 1.0;
        }
        $w = DB::table('account_badges')->join('badges', 'badges.code', '=', 'account_badges.badge_code')
            ->where('account_badges.account_id', $viewerId)->where('account_badges.season_id', $season->id)
            ->max('badges.vote_weight');

        return $w ? (float) $w : 1.0;
    }
}
