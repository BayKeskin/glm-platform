<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * K-03 tema ve kaynaklar, K-04 kategoriler (theme.service.ts). Tema ve kaynaklar ilmî onaydan (en az üç
 * kurul üyesi) geçer; metin ya da kaynak değişince onay düşer. Yazım başlayınca tema, kaynak ve kategori kuralları sabittir.
 */
class ThemeService
{
    public const GENRES = ['story', 'essay', 'poem', 'letter', 'question', 'script'];

    public const LEVELS = ['primary', 'middle', 'high', 'university', 'adult'];

    public const SECTIONS = ['authors', 'everyone', 'little_pens'];

    public const KINDS = ['verse', 'hadith', 'writing_guide', 'sample_text', 'sample_question', 'common_mistakes'];

    private const OPEN = ['draft', 'announced'];

    public function __construct(private readonly AdminBase $base) {}

    private function coordinator(string $me): string
    {
        return $this->base->need($me, 'coordinator')['role'];
    }

    private static function lang(mixed $v): string
    {
        return is_string($v) && preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $v) ? $v : throw ApiError::notFound();
    }

    private static function unapprove(string $themeId): void
    {
        DB::table('themes')->where('id', $themeId)->update(['approved_by' => null, 'approved_at' => null, 'review_requested_at' => null]);
        DB::table('theme_approvals')->where('theme_id', $themeId)->delete();
    }

    // ------------------------------------------------------------ K-03
    public function page(string $me, string $seasonId): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad', 'board_member');
        $s = $this->base->season($seasonId);
        $p = $this->base->program();
        $themes = DB::table('themes')->leftJoin('profiles', 'profiles.account_id', '=', 'themes.approved_by')->where('themes.season_id', $s->id)
            ->get(['themes.id', 'themes.language_code', 'themes.title', 'themes.body', 'themes.approved_at', 'themes.review_requested_at', 'profiles.pen_name as approver']);
        $res = $themes->isEmpty() ? collect() : DB::table('theme_resources')->whereIn('theme_id', $themes->pluck('id')->all())
            ->orderBy('sort_order')->orderBy('title')->get()->groupBy('theme_id');
        $votes = $themes->isEmpty() ? collect() : DB::table('theme_approvals as a')->join('profiles as p', 'p.account_id', '=', 'a.account_id')
            ->whereIn('a.theme_id', $themes->pluck('id')->all())->orderBy('a.approved_at')->get(['a.theme_id', 'a.account_id', 'p.pen_name'])->groupBy('theme_id');
        $can = $this->canApprove($me);
        $codes = collect(DB::table('languages')->where('content_enabled', true)->pluck('code'))->merge($themes->pluck('language_code'))->unique()
            ->sort(fn ($a, $b) => $a === $p->default_language ? -1 : ($b === $p->default_language ? 1 : strcmp($a, $b)))->values();

        return ['seasonId' => $s->id, 'seasonStatus' => $s->status, 'defaultLanguage' => $p->default_language,
            'themes' => $codes->map(function ($code) use ($themes, $res, $votes, $can, $me) {
                $t = $themes->firstWhere('language_code', $code);
                $by = $t ? ($votes[$t->id] ?? collect()) : collect();
                $review = $t && $t->review_requested_at && ! $t->approved_at;

                return ['language' => $code, 'title' => $t->title ?? '', 'body' => $t->body ?? '',
                    'status' => $t?->approved_at ? 'approved' : ($t?->review_requested_at ? 'review' : 'draft'),
                    'approvedBy' => $by->pluck('pen_name')->all() ?: array_filter([$t->approver ?? null]),
                    'canApprove' => $review && $can && ! $by->contains('account_id', $me), 'requestedAt' => $t->review_requested_at ?? null, 'approvedAt' => Clock::parse($t->approved_at ?? null),
                    'resources' => ($t ? ($res[$t->id] ?? collect()) : collect())->map(fn ($x) => ['id' => $x->id, 'kind' => $x->kind, 'title' => $x->title,
                        'body' => $x->body, 'genreCode' => $x->genre_code, 'levelCode' => $x->level_code, 'sortOrder' => (int) $x->sort_order])->values()->all()];
            })->all(),
            'canEdit' => ($r['has'])('coordinator'), 'approvalsNeeded' => self::approvalsNeeded($s), 'locked' => ! in_array($s->status, self::OPEN, true)];
    }

    public function save(string $me, string $seasonId, mixed $language, array $b): void
    {
        $role = $this->coordinator($me);
        $language = self::lang($language);
        $title = Check::text($b['title'] ?? null, 'title', 1, 120);
        $body = Check::text($b['body'] ?? null, 'body', 10, 8000);
        $s = $this->base->season($seasonId);
        if (! in_array($s->status, self::OPEN, true)) {
            throw ApiError::make(409, 'locked', t('api.theme.locked'));
        }
        DB::transaction(function () use ($s, $language, $title, $body, $me, $role) {
            $cur = DB::table('themes')->where('season_id', $s->id)->where('language_code', $language)->lockForUpdate()->first(['id', 'title']);
            if ($cur) {
                DB::table('themes')->where('id', $cur->id)->update(['title' => $title, 'body' => $body]);
                self::unapprove($cur->id);
            } else {
                DB::table('themes')->insert(['id' => Secrets::uuid(), 'season_id' => $s->id, 'language_code' => $language, 'title' => $title, 'body' => $body]);
            }
            AdminBase::audit($me, $role, 'theme.save', 'season', $s->id, ['old' => $cur ? ['title' => $cur->title] : null,
                'new' => ['language' => $language, 'title' => $title]]);
        });
    }

    private function theme(string $seasonId, string $language): object
    {
        return DB::table('themes')->where('season_id', $seasonId)->where('language_code', $language)->first()
            ?? throw ApiError::make(404, 'not_found', t('api.theme.noTheme'));
    }

    public function requestReview(string $me, string $seasonId, mixed $language): void
    {
        $role = $this->coordinator($me);
        $language = self::lang($language);
        $s = $this->base->season($seasonId);
        $t = $this->theme($s->id, $language);
        DB::transaction(function () use ($t, $s, $language, $me, $role) {
            // Önceki hâle verilen onaylar yeni isteğe sayılmaz.
            self::unapprove($t->id);
            DB::table('themes')->where('id', $t->id)->update(['review_requested_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'theme.request_review', 'season', $s->id, ['new' => ['language' => $language]]);
        });
    }

    /**
     * Yalnızca onaya gönderilen hâl onaylanır: bu arada metin ya da kaynak değiştiyse onay kaydedilmez. Tema, gereken sayıda
     * kurul üyesi onaylayınca onaylı sayılır; süperadminin onayı tek başına yeter (Hocam, 2026-12-30).
     */
    public function approve(string $me, string $seasonId, mixed $language, ?string $seenRequestedAt = null): void
    {
        [$role, $alone] = $this->approver($me) ?? throw ApiError::forbidden();
        $language = self::lang($language);
        $s = $this->base->season($seasonId);
        $id = $this->theme($s->id, $language)->id;
        DB::transaction(function () use ($id, $s, $language, $seenRequestedAt, $me, $role, $alone) {
            $t = DB::table('themes')->where('id', $id)->lockForUpdate()->first(['approved_at', 'review_requested_at']);
            // Ekranın gösterdiği hâl (istek anı) verildiyse o hâlle karşılaştırılır.
            if ($seenRequestedAt !== null && $t?->review_requested_at !== $seenRequestedAt) {
                throw ApiError::make(409, 'wrong_state', t('api.theme.changed'));
            }
            if (! $t?->review_requested_at) {
                throw ApiError::make(409, 'wrong_state', t('api.theme.notRequested'));
            }
            if ($t->approved_at || DB::table('theme_approvals')->where('theme_id', $id)->where('account_id', $me)->exists()) {
                throw ApiError::make(409, 'wrong_state', t('api.theme.alreadyApproved'));
            }
            DB::table('theme_approvals')->insert(['theme_id' => $id, 'account_id' => $me, 'approved_at' => Clock::db()]);
            $n = DB::table('theme_approvals')->where('theme_id', $id)->count();
            $done = $alone || $n >= self::approvalsNeeded($s);
            if ($done) {
                DB::table('themes')->where('id', $id)->update(['approved_by' => $me, 'approved_at' => Clock::db()]);
            }
            AdminBase::audit($me, $role, 'theme.approve', 'season', $s->id, ['new' => ['language' => $language, 'approvals' => $n, 'approved' => $done]]);
        });
    }

    /** Temayı onaylayabilir mi: [rol, tek başına yeter mi]; yetkisi yoksa null. */
    private function approver(string $me): ?array
    {
        $roles = $this->base->roles($me)->pluck('role');

        return $roles->contains('superadmin') ? ['superadmin', true] : ($roles->contains('board_member') ? ['board_member', false] : null);
    }

    public function canApprove(string $me): bool
    {
        return $this->approver($me) !== null;
    }

    /** Gereken kurul üyesi onayı sayısı (seasons.rules theme_approvals). */
    public static function approvalsNeeded(object $season): int
    {
        return max(1, (int) (AdminBase::json($season->rules)['theme_approvals'] ?? 3));
    }

    private static function resourceBody(array $b): array
    {
        $genre = $b['genreCode'] ?? null;
        $level = $b['levelCode'] ?? null;

        return ['kind' => Check::enum($b['kind'] ?? null, 'kind', self::KINDS), 'title' => Check::text($b['title'] ?? null, 'title', 1, 120),
            'body' => Check::text($b['body'] ?? null, 'body', 1, 8000),
            'genre_code' => $genre === null || $genre === '' ? null : Check::enum($genre, 'genreCode', self::GENRES),
            'level_code' => $level === null || $level === '' ? null : Check::enum($level, 'levelCode', self::LEVELS),
            'sort_order' => Check::int($b['sortOrder'] ?? 0, 'sortOrder', 0, 999)];
    }

    public function createResource(string $me, string $seasonId, array $b): void
    {
        $role = $this->coordinator($me);
        $vals = self::resourceBody($b);
        $s = $this->base->season($seasonId);
        // Yazım başlayınca kaynak eklenmez (ilmî onayı atlatmasın).
        if (! in_array($s->status, self::OPEN, true)) {
            throw ApiError::make(409, 'locked', t('api.theme.resourcesLocked'));
        }
        $t = $this->theme($s->id, self::lang($b['language'] ?? null));
        DB::transaction(function () use ($t, $vals, $s, $me, $role) {
            $id = Secrets::uuid();
            DB::table('theme_resources')->insert(['id' => $id, 'theme_id' => $t->id, ...$vals]);
            // Yeni kaynak (ayet, hadis) de ilmî onaydan geçer: tema onayı düşer.
            self::unapprove($t->id);
            AdminBase::audit($me, $role, 'theme.resource_add', 'season', $s->id, ['new' => ['id' => $id, 'kind' => $vals['kind']]]);
        });
    }

    private function resource(string $id): object
    {
        $r = DB::table('theme_resources as r')->join('themes as t', 't.id', '=', 'r.theme_id')->join('seasons as s', 's.id', '=', 't.season_id')
            ->where('r.id', AdminBase::uuid($id))->first(['r.id', 'r.theme_id', 's.id as season_id', 's.status'])
            ?? throw ApiError::make(404, 'not_found', t('api.theme.resourceNotFound'));
        if (! in_array($r->status, self::OPEN, true)) {
            throw ApiError::make(409, 'locked', t('api.theme.resourcesLocked'));
        }

        return $r;
    }

    public function saveResource(string $me, string $id, array $b): string
    {
        $role = $this->coordinator($me);
        $vals = self::resourceBody($b);
        $r = $this->resource($id);
        DB::transaction(function () use ($r, $vals, $me, $role) {
            DB::table('theme_resources')->where('id', $r->id)->update($vals);
            self::unapprove($r->theme_id);
            AdminBase::audit($me, $role, 'theme.resource_edit', 'season', $r->season_id, ['new' => ['id' => $r->id]]);
        });

        return $r->season_id;
    }

    public function deleteResource(string $me, string $id): string
    {
        $role = $this->coordinator($me);
        $r = $this->resource($id);
        DB::transaction(function () use ($r, $me, $role) {
            DB::table('theme_resources')->where('id', $r->id)->delete();
            self::unapprove($r->theme_id);
            AdminBase::audit($me, $role, 'theme.resource_delete', 'season', $r->season_id, ['old' => ['id' => $r->id]]);
        });

        return $r->season_id;
    }

    // ------------------------------------------------------------ K-04
    public function categories(string $me, string $seasonId): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');
        $s = $this->base->season($seasonId);
        $cats = DB::table('categories as c')->where('c.season_id', $s->id)->orderBy('c.genre_code')->orderBy('c.level_code')
            ->select('c.*')->selectSub(fn ($q) => $q->from('works as w')->whereColumn('w.category_id', 'c.id')->selectRaw('COUNT(*)'), 'work_count')->get();
        $ex = Experts::of($s->id, $cats);
        $started = ! in_array($s->status, self::OPEN, true);

        return ['seasonId' => $s->id, 'seasonStatus' => $s->status, 'canEdit' => ($r['has'])('coordinator'), 'started' => $started,
            'items' => $cats->map(fn ($c) => ['id' => $c->id, 'genreCode' => $c->genre_code, 'levelCode' => $c->level_code, 'section' => $c->section,
                'languageCode' => $c->language_code, 'isOpen' => (bool) $c->is_open, 'judgeWeight' => (float) $c->judge_weight,
                'readerWeight' => (float) $c->reader_weight, 'minVotes' => (int) $c->min_votes,
                'maxVotesPerReader' => $c->max_votes_per_reader === null ? null : (int) $c->max_votes_per_reader,
                'publicRanking' => (bool) $c->public_ranking, 'workCount' => (int) $c->work_count,
                'editorCount' => $ex[$c->id]['editorCount'] ?? 0, 'missing' => $ex[$c->id]['missing'] ?? [], 'canClose' => ! $started])->all()];
    }

    public function createCategory(string $me, string $seasonId, array $b): void
    {
        $role = $this->coordinator($me);
        $genre = Check::enum($b['genreCode'] ?? null, 'genreCode', self::GENRES);
        $v = ['genre_code' => $genre, 'level_code' => Check::enum($b['levelCode'] ?? null, 'levelCode', self::LEVELS),
            'section' => Check::enum($b['section'] ?? null, 'section', self::SECTIONS), 'language_code' => self::lang($b['languageCode'] ?? null)];
        $s = $this->base->season($seasonId);
        if (! in_array($s->status, self::OPEN, true)) {
            throw ApiError::make(409, 'locked', t('api.theme.categoryLocked'));
        }
        try {
            DB::transaction(function () use ($s, $v, $genre, $me, $role) {
                $id = Secrets::uuid();
                DB::table('categories')->insert(['id' => $id, 'season_id' => $s->id, ...$v, 'is_open' => false,
                    'judge_weight' => $genre === 'story' ? 0.5 : 0.6, 'reader_weight' => $genre === 'story' ? 0.5 : 0.4]);
                AdminBase::audit($me, $role, 'category.create', 'category', $id, ['new' => $v]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'conflict', t('api.theme.categoryExists'));
        }
    }

    public function saveCategory(string $me, string $categoryId, array $b): string
    {
        $role = $this->coordinator($me);
        $c = DB::table('categories as c')->join('seasons as s', 's.id', '=', 'c.season_id')->where('c.id', AdminBase::uuid($categoryId))
            ->first(['c.id', 'c.season_id', 'c.level_code', 'c.language_code', 'c.is_open', 's.status', 'c.judge_weight', 'c.reader_weight'])
            ?? throw ApiError::make(404, 'not_found', t('api.theme.categoryNotFound'));
        $isOpen = Check::bool($b['isOpen'] ?? false);
        $judge = Check::num($b['judgeWeight'] ?? null, 'judgeWeight', 0, 1);
        $reader = Check::num($b['readerWeight'] ?? null, 'readerWeight', 0, 1);
        $minVotes = Check::int($b['minVotes'] ?? null, 'minVotes', 0, 1000);
        $maxPer = ($b['maxVotesPerReader'] ?? '') === '' || ($b['maxVotesPerReader'] ?? null) === null ? null
            : Check::int($b['maxVotesPerReader'], 'maxVotesPerReader', 1, 100);
        $public = Check::bool($b['publicRanking'] ?? false);
        if (round(($judge + $reader) * 1000) / 1000 != 1) {
            throw ApiError::make(422, 'validation', t('api.theme.weightSum'), ['judgeWeight' => t('api.rules.sumField'), 'readerWeight' => t('api.rules.sumField')]);
        }
        $started = ! in_array($c->status, self::OPEN, true);
        if ($c->is_open && ! $isOpen && $started) {
            throw ApiError::make(409, 'locked', t('api.theme.cannotClose'));
        }
        if ($started && ((float) $c->judge_weight != $judge || (float) $c->reader_weight != $reader)) {
            throw ApiError::make(409, 'locked', t('api.theme.weightsLocked'));
        }
        if (! $c->is_open && $isOpen && ($missing = Experts::of($c->season_id, [$c])[$c->id]['missing'])) {
            throw ApiError::make(409, 'missing_expert', t('api.theme.missingExpert'), array_fill_keys($missing, t('api.season.missing')))->withGap('editor_expert');
        }
        $new = ['is_open' => $isOpen, 'judge_weight' => $judge, 'reader_weight' => $reader, 'min_votes' => $minVotes,
            'max_votes_per_reader' => $maxPer, 'public_ranking' => $public];
        DB::transaction(function () use ($c, $new, $me, $role) {
            DB::table('categories')->where('id', $c->id)->update($new);
            AdminBase::audit($me, $role, 'category.update', 'category', $c->id, ['old' => ['isOpen' => (bool) $c->is_open,
                'judge' => (float) $c->judge_weight, 'reader' => (float) $c->reader_weight], 'new' => $new]);
        });

        return $c->season_id;
    }
}
