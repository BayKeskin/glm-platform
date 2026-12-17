<?php

namespace App\Modules\Reader;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\Secrets;
use App\Support\Taxonomy;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Okur modüllerinin ortak yardımcıları (reader-base.ts karşılığı). Okur tarafı works, work_parts ve
 * part_revisions tablolarını sorgulamaz (değişmez kural 2); reader_* görünümleri kullanılır. Yaş ve yetki
 * kararı için accounts, guardian_links, staff_roles yalnızca bu sınıfta okunur.
 */
class ReaderBase
{
    public const WORDS_PER_MINUTE = 200;

    public const CHILD_LEVELS = ['primary', 'middle'];

    /** @var array<string, int|null> */
    private array $ageCache = [];

    private ?object $seasonCache = null;

    private bool $seasonLoaded = false;

    public static function i18n(mixed $v, ?string $lang = null): string
    {
        $m = is_string($v) ? (json_decode($v, true) ?: []) : (array) ($v ?? []);
        $lang ??= DefaultLanguage::code();

        return (string) ($m[$lang] ?? $m[DefaultLanguage::code()] ?? (array_values($m)[0] ?? ''));
    }

    /** Programın saat dilimine göre gün (YYYY-MM-DD). */
    public static function dayIn(string $tz, ?\DateTimeImmutable $d = null): string
    {
        return ($d ?? Clock::now())->setTimezone(new DateTimeZone($tz))->format('Y-m-d');
    }

    public static function toDate(?string $d): ?string
    {
        return $d === null ? null : substr($d, 0, 10);
    }

    public static function cornerOf(string $genre): string
    {
        return Taxonomy::genreCorner($genre) ?? 'tefrika';
    }

    public static function workStatus(string $s): string
    {
        return $s === 'completed' ? 'completed' : ($s === 'incomplete' ? 'incomplete' : 'ongoing');
    }

    public static function isChildLevel(string $level): bool
    {
        return in_array($level, self::CHILD_LEVELS, true);
    }

    public static function readingMinutes(?int $words): int
    {
        return max(1, (int) round(($words ?? 0) / self::WORDS_PER_MINUTE));
    }

    /** Giriş yoksa null. */
    public function viewerAge(?string $viewerId): ?int
    {
        if (! $viewerId) {
            return null;
        }
        if (! array_key_exists($viewerId, $this->ageCache)) {
            $b = DB::table('accounts')->where('id', $viewerId)->value('birth_date');
            $this->ageCache[$viewerId] = $b ? self::age($b) : null;
        }

        return $this->ageCache[$viewerId];
    }

    public static function age(string $birthDate, ?\DateTimeImmutable $at = null): int
    {
        $b = new \DateTimeImmutable(substr($birthDate, 0, 10), new DateTimeZone('UTC'));
        $now = ($at ?? Clock::now())->setTimezone(new DateTimeZone('UTC'));

        return (int) $b->diff($now)->y;
    }

    /**
     * Çocuk hesabında günlük okuma sınırı (mola ekranı). Sınır, veli ayarı yoksa bölgenin varsayılanıdır;
     * yetişkinde ve sınırı olmayan bölgede limited her zaman false. Okunan süre programın gününe göre sayılır.
     *
     * @return array{limited:bool, limitMinutes:?int, usedMinutes:int}
     */
    public function readingBreak(?string $viewerId): array
    {
        $none = ['limited' => false, 'limitMinutes' => null, 'usedMinutes' => 0];
        if (! $viewerId) {
            return $none;
        }
        $a = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')
            ->leftJoin('notification_settings', 'notification_settings.account_id', '=', 'accounts.id')
            ->where('accounts.id', $viewerId)
            ->first(['accounts.birth_date', 'regions.guardian_until_age', 'regions.child_daily_read_minutes', 'notification_settings.daily_read_minutes']);
        if (! $a) {
            return $none;
        }
        $age = $this->viewerAge($viewerId) ?? 99;
        $limit = $a->daily_read_minutes ?? $a->child_daily_read_minutes;
        if ($age >= $a->guardian_until_age || ! $limit) {
            return $none;
        }
        // Gün, okuma süresini yazan ProgressService ile aynı saat diliminden (programın) hesaplanır.
        $tz = $this->season()?->timezone ?? 'Europe/Istanbul';
        $sec = (int) DB::table('reader_daily_activity')->where('account_id', $viewerId)
            ->where('activity_date', self::dayIn($tz))->value('active_seconds');
        $used = intdiv($sec, 60);

        return ['limited' => $used >= $limit, 'limitMinutes' => (int) $limit, 'usedMinutes' => $used];
    }

    /** Düzey okura açık mı? Misafir yetişkin düzeyini görmez; 18 yaş altı kendi yaşından yüksek düzeyleri göremez. */
    public function canSeeLevel(string $level, ?string $viewerId): bool
    {
        $min = DB::table('levels')->where('code', $level)->value('reader_min_age');
        if ($min === null) {
            return false;
        }
        $age = $this->viewerAge($viewerId);
        if ($age === null) {
            return ! in_array($level, ['university', 'adult'], true);
        }

        return $age >= 18 || (int) $min <= $age;
    }

    public function requireLevel(string $level, ?string $viewerId): void
    {
        if (! $this->canSeeLevel($level, $viewerId)) {
            throw ApiError::notFound();
        }
    }

    /** Programın görünen sezonu ve saat dilimi. */
    public function season(): ?object
    {
        if (! $this->seasonLoaded) {
            $this->seasonCache = DB::table('seasons')->join('programs', 'programs.id', '=', 'seasons.program_id')
                ->where('programs.slug', config('qlm.default_program'))
                ->whereNotIn('seasons.status', ['draft', 'archived'])
                ->orderByDesc('seasons.season_year')
                ->first(['seasons.id', 'seasons.season_year', 'seasons.name_i18n', 'seasons.writing_starts_at', 'seasons.writing_ends_at',
                    'seasons.completion_ends_at', 'seasons.reading_ends_at', 'seasons.rules', 'seasons.results_at',
                    'programs.name_i18n as program_name_i18n', 'programs.organizer', 'programs.default_language', 'programs.timezone']);
            $this->seasonLoaded = true;
        }

        return $this->seasonCache;
    }

    /** Şüpheli oy işareti (E2). fraud_flags yalnızca ekleme yapılır. */
    public function flagVote(string $voteId, string $workId, array $evidence): void
    {
        DB::table('fraud_flags')->insert(['id' => Secrets::uuid(), 'subject_type' => 'vote', 'subject_id' => $voteId,
            'work_id' => $workId, 'signal' => 'burst', 'evidence' => json_encode($evidence)]);
    }

    /** Hile nedeniyle süren yaptırım (D7): rozet ağırlığı sayılmaz. */
    public function fraudSanctioned(string $viewerId): bool
    {
        $now = Clock::db();

        return DB::table('sanctions')->where('account_id', $viewerId)->whereNull('lifted_at')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->where(fn ($q) => $q->where('kind', 'votes_invalidated')->orWhere('reason_code', 'fraud'))
            ->exists();
    }

    /** Görünen sezonun katılım kuralları. */
    public function rules(): array
    {
        return EngagementRules::from($this->season()?->rules);
    }

    /** Hesap düzeyindeki bilgiler (yaş, durum, veli/öğretmen, hakemlik); yalnızca yetki kararı için. */
    public function viewerFacts(string $viewerId, ?string $seasonId): ?array
    {
        $acc = DB::table('accounts')->where('id', $viewerId)->first(['status', 'birth_date']);
        if (! $acc) {
            return null;
        }
        $now = Clock::db();
        $guardian = DB::table('guardian_links')->where('guardian_account_id', $viewerId)->where('status', 'approved')->exists();
        $teacher = DB::table('institution_members')->where('account_id', $viewerId)->where('member_role', 'teacher')->whereNotNull('approved_at')->exists();
        $judge = DB::table('staff_roles')->where('account_id', $viewerId)->where('role', 'judge')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))
            ->when($seasonId, fn ($q) => $q->where(fn ($q) => $q->whereNull('season_id')->orWhere('season_id', $seasonId)))
            ->exists();
        $allowed = DB::table('notification_settings')->where('account_id', $viewerId)->value('comments_allowed');

        return [
            'suspended' => $acc->status === 'suspended',
            'age' => $this->viewerAge($viewerId) ?? 0,
            'guardianOrTeacher' => $guardian || $teacher,
            'isJudge' => $judge,
            'commentsAllowed' => $allowed === null ? true : (bool) $allowed,
        ];
    }

    /** Ortak eserin (paylar kilitli) katkıcısı mı: kendi eserine oy ve yorum puanı veremez. */
    public function isContributor(string $workId, string $accountId): bool
    {
        return DB::table('reader_work_contributors')->where('work_id', $workId)->where('account_id', $accountId)->exists();
    }

    /** Bölüm kimliğinden yayımlanmış bölümün özeti; yayımlanmamışsa 404. */
    public function partContext(string $partId): object
    {
        $row = DB::table('reader_parts')->where('part_id', $partId)->first(['part_id', 'work_id', 'part_no', 'part_title', 'work_title',
            'level_code', 'section', 'author_account_id', 'is_noncompeting', 'category_id', 'season_id', 'word_count', 'pen_name']);
        if (! $row) {
            throw ApiError::notFound();
        }

        return $row;
    }

    /** @return list<string> Okurun görebileceği düzey kodları. */
    public function allowedLevels(?string $viewerId): array
    {
        $age = $this->viewerAge($viewerId);

        return DB::table('levels')->get(['code', 'reader_min_age'])
            ->filter(fn ($l) => $age === null ? ! in_array($l->code, ['university', 'adult'], true) : ($age >= 18 || (int) $l->reader_min_age <= $age))
            ->pluck('code')->values()->all();
    }

    /** Köşe + düzey + bölüm üçlüsünün kategorisi ve başlık bilgileri. */
    public function category(string $corner, string $level, string $section): array
    {
        $genre = Taxonomy::CORNER_GENRE[$corner] ?? throw ApiError::notFound();
        $season = $this->season();
        $g = DB::table('genres')->where('code', $genre)->value('name_i18n');
        $l = DB::table('levels')->where('code', $level)->first(['name_i18n', 'reader_min_age', 'reader_max_age']);
        if (! $l) {
            throw ApiError::notFound();
        }
        $categoryId = $season ? DB::table('categories')->where('season_id', $season->id)->where('genre_code', $genre)
            ->where('level_code', $level)->where('section', $section)->where('language_code', $season->default_language)
            ->where('is_open', true)->value('id') : null;

        return [
            'season' => $season,
            'categoryId' => $categoryId,
            'info' => [
                'corner' => $corner, 'genre' => $genre, 'genreName' => self::i18n($g), 'levelCode' => $level,
                'levelName' => self::i18n($l->name_i18n), 'readerMinAge' => (int) $l->reader_min_age,
                'readerMaxAge' => $l->reader_max_age === null ? null : (int) $l->reader_max_age, 'section' => $section,
                'childLayout' => self::isChildLevel($level), 'readTogether' => $level === 'primary',
            ],
        ];
    }
}
