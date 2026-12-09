<?php

namespace App\Modules\Admin;

use App\Modules\Reader\ReaderBase;
use App\Modules\Works\StudioService;
use App\Support\ApiError;
use App\Support\Clock;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * K-07 dil ve bölge yönetimi (F4, languages.service.ts). Arayüz dili: çeviri dosyaları tamam ve kullanım şartları ile
 * aydınlatma metni o dilde yürürlükte. İçerik dili: arayüzde açık, en az iki editör, onaylı rehber, ön tarama
 * sınaması, hukuki metinler ve arama yapılandırması. Bölge: hukuk incelemesi tarihi girilmeden açılmaz; açık bölgenin
 * yaş eşikleri bu ekrandan değiştirilmez. Her yazma denetim kaydına düşer.
 */
class LanguagesService
{
    public const CHECKS = ['ui_translation', 'guide', 'screening_test'];

    public function __construct(private readonly AdminBase $base) {}

    private function coord(string $me): string
    {
        return $this->base->need($me, 'coordinator')['role'];
    }

    private function checks(object $l): array
    {
        $legal = DB::table('legal_documents')->where('language_code', $l->code)->whereIn('kind', ['terms', 'privacy_notice'])
            ->where('effective_from', '<=', Clock::db())->distinct()->count('kind');
        $editors = StudioService::languageEditorCount($l->code);
        $guide = DB::table('publishing_guide_entries')->where('language_code', $l->code)->count();
        $legalOk = $legal === 2;

        return [
            'ui' => [['key' => 'ui_translation', 'met' => $l->ui_translation_ready_at !== null, 'value' => null],
                ['key' => 'ui_legal', 'met' => $legalOk, 'value' => $legal]],
            'content' => [['key' => 'editors', 'met' => $editors >= StudioService::MIN_LANGUAGE_EDITORS, 'value' => $editors],
                ['key' => 'guide', 'met' => $l->guide_approved_at !== null && $guide > 0, 'value' => $guide],
                ['key' => 'screening_test', 'met' => $l->screening_test_at !== null, 'value' => null],
                ['key' => 'content_legal', 'met' => $legalOk, 'value' => $legal],
                ['key' => 'search', 'met' => (bool) $l->search_config, 'value' => null]],
            'editors' => $editors,
        ];
    }

    public function page(string $me): array
    {
        $this->coord($me);
        $languages = [];
        foreach (DB::table('languages')->orderBy('code')->get() as $l) {
            $c = $this->checks($l);
            $languages[] = ['code' => $l->code, 'name' => $l->name_native, 'direction' => $l->direction, 'uiEnabled' => (bool) $l->ui_enabled,
                'contentEnabled' => (bool) $l->content_enabled, 'searchConfig' => $l->search_config, 'wordCountMode' => $l->word_count_mode,
                'uiChecks' => $c['ui'], 'contentChecks' => $c['content'],
                'lowEditors' => $l->content_enabled && $c['editors'] < StudioService::MIN_LANGUAGE_EDITORS];
        }

        return ['languages' => $languages, 'regions' => DB::table('regions')->orderBy('code')->get()->map(fn ($r) => ['code' => $r->code,
            'name' => ReaderBase::i18n($r->name_i18n), 'timezone' => $r->default_timezone, 'defaultLanguage' => $r->default_language,
            'minAccountAge' => (int) $r->min_account_age, 'guardianUntilAge' => (int) $r->guardian_until_age,
            'penNameRequiredUntilAge' => (int) $r->pen_name_required_until_age, 'fullVoteMinAge' => (int) $r->full_vote_min_age,
            'channels' => json_decode((string) $r->verification_channels, true) ?: [], 'dataResidency' => $r->data_residency,
            'legalReviewedAt' => Clock::parse($r->legal_reviewed_at), 'isOpen' => (bool) $r->is_open])->all()];
    }

    /** Gövde: code, name, direction, searchConfig, wordCountMode. */
    public function saveLanguage(string $me, array $b): void
    {
        $role = $this->coord($me);
        $code = trim((string) ($b['code'] ?? ''));
        if (! preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $code)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['code' => t('api.languages.codeField')]);
        }
        $v = ['name_native' => Check::text($b['name'] ?? null, 'name', 2, 60), 'direction' => Check::enum($b['direction'] ?? null, 'direction', ['ltr', 'rtl']),
            'search_config' => Check::optText($b['searchConfig'] ?? null, 'searchConfig', 60),
            'word_count_mode' => Check::enum($b['wordCountMode'] ?? null, 'wordCountMode', ['space', 'segmenter'])];
        DB::transaction(function () use ($me, $role, $code, $v) {
            $old = DB::table('languages')->where('code', $code)->lockForUpdate()->first();
            if ($old?->content_enabled && $old->direction !== $v['direction']) {
                throw ApiError::make(409, 'language_open', t('api.languages.directionLocked'));
            }
            DB::table('languages')->upsert([['code' => $code, ...$v]], ['code'], array_keys($v));
            AdminBase::audit($me, $role, 'language.save', 'language', null, ['old' => $old ? (array) $old : null, 'new' => ['code' => $code, ...$v], 'reason' => $code]);
        });
    }

    private function language(string $code): object
    {
        return DB::table('languages')->where('code', $code)->first() ?? throw ApiError::notFound();
    }

    /** Gövde: check (ui_translation|guide|screening_test), note (en çok 500). */
    public function check(string $me, string $code, array $b): void
    {
        $role = $this->coord($me);
        $l = $this->language($code);
        $check = Check::enum($b['check'] ?? null, 'check', self::CHECKS);
        $note = Check::optText($b['note'] ?? null, 'note', 500);
        $set = match ($check) {
            'ui_translation' => ['ui_translation_ready_at' => Clock::db()],
            'guide' => ['guide_approved_at' => Clock::db()],
            default => ['screening_test_at' => Clock::db(), 'screening_test_note' => $note],
        };
        DB::transaction(function () use ($me, $role, $l, $check, $note, $set) {
            DB::table('languages')->where('code', $l->code)->update($set);
            AdminBase::audit($me, $role, 'language.check.'.$check, 'language', null, ['new' => ['code' => $l->code, 'note' => $note], 'reason' => $note ?? $l->code]);
        });
    }

    public function open(string $me, string $code, string $target): void
    {
        $role = $this->coord($me);
        $l = $this->language($code);
        if (! in_array($target, ['ui', 'content'], true)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'));
        }
        $c = $this->checks($l);
        if ($target === 'content' && ! $l->ui_enabled) {
            throw ApiError::make(409, 'ui_first', t('api.languages.uiFirst'));
        }
        $missing = array_filter($target === 'ui' ? $c['ui'] : $c['content'], fn ($x) => ! $x['met']);
        if ($missing) {
            throw ApiError::make(409, 'checks_missing', t('api.languages.checksMissing'),
                array_fill_keys(array_column($missing, 'key'), t('api.languages.missing')));
        }
        DB::transaction(function () use ($me, $role, $l, $target) {
            DB::table('languages')->where('code', $l->code)->update($target === 'ui' ? ['ui_enabled' => true] : ['content_enabled' => true]);
            AdminBase::audit($me, $role, 'language.open.'.$target, 'language', null, ['reason' => $l->code]);
        });
    }

    /**
     * Gövde: code, name, timezone, defaultLanguage, minAccountAge, guardianUntilAge, penNameRequiredUntilAge,
     * fullVoteMinAge, channels (email|phone dizisi), dataResidency, legalReviewedAt (YYYY-MM-DD ya da boş).
     */
    public function saveRegion(string $me, array $b): void
    {
        $role = $this->coord($me);
        $code = trim((string) ($b['code'] ?? ''));
        $f = [];
        if (! preg_match('/^[A-Z]{2}$/', $code)) {
            $f['code'] = t('api.languages.regionCodeField');
        }
        $age = fn ($k) => Check::int($b[$k] ?? null, $k, 6, 21);
        $v = ['default_timezone' => Check::text($b['timezone'] ?? null, 'timezone', 3, 60),
            'default_language' => Check::text($b['defaultLanguage'] ?? null, 'defaultLanguage', 2, 10),
            'min_account_age' => $age('minAccountAge'), 'guardian_until_age' => $age('guardianUntilAge'),
            'pen_name_required_until_age' => $age('penNameRequiredUntilAge'), 'full_vote_min_age' => $age('fullVoteMinAge'),
            'data_residency' => Check::text($b['dataResidency'] ?? null, 'dataResidency', 2, 40)];
        $name = Check::text($b['name'] ?? null, 'name', 2, 80);
        $channels = array_values(array_unique(array_filter((array) ($b['channels'] ?? []), fn ($c) => in_array($c, ['email', 'phone'], true))));
        if (! $channels) {
            $f['channels'] = t('api.languages.channelsField');
        }
        if ($v['min_account_age'] > $v['guardian_until_age']) {
            $f['guardianUntilAge'] = t('api.languages.guardianAgeField');
        }
        $reviewed = trim((string) ($b['legalReviewedAt'] ?? ''));
        if ($reviewed !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $reviewed) || ! strtotime($reviewed))) {
            $f['legalReviewedAt'] = t('api.admin.fieldDate');
        }
        if (! in_array($v['default_timezone'], DateTimeZone::listIdentifiers(), true)) {
            $f['timezone'] = t('api.languages.timezoneField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), $f);
        }
        if (! DB::table('languages')->where('code', $v['default_language'])->exists()) {
            throw ApiError::make(422, 'validation', t('api.languages.defaultLanguageMissing'), ['defaultLanguage' => t('api.languages.defaultLanguageField')]);
        }
        DB::transaction(function () use ($me, $role, $code, $v, $name, $channels, $reviewed) {
            $old = DB::table('regions')->where('code', $code)->lockForUpdate()->first();
            if ($old?->is_open) {
                throw ApiError::make(409, 'region_open', t('api.languages.regionOpen'));
            }
            $names = $old ? (json_decode((string) $old->name_i18n, true) ?: []) : [];
            $row = [...$v, 'name_i18n' => json_encode([...$names, 'tr' => $name], JSON_UNESCAPED_UNICODE),
                'verification_channels' => json_encode($channels), 'legal_reviewed_at' => $reviewed !== '' ? $reviewed.' 00:00:00.000000' : null];
            DB::table('regions')->upsert([['code' => $code, ...$row]], ['code'], array_keys($row));
            AdminBase::audit($me, $role, 'region.save', 'region', null, ['old' => $old ? (array) $old : null,
                'new' => ['code' => $code, 'name' => $name, ...$v, 'channels' => $channels, 'legalReviewedAt' => $reviewed ?: null], 'reason' => $code]);
        });
    }

    public function openRegion(string $me, string $code): void
    {
        $role = $this->coord($me);
        $r = DB::table('regions')->where('code', $code)->first() ?? throw ApiError::notFound();
        if ($r->is_open) {
            return;
        }
        if (! $r->legal_reviewed_at) {
            throw ApiError::make(409, 'legal_review_missing', t('api.languages.legalMissing'));
        }
        DB::transaction(function () use ($me, $role, $r) {
            DB::table('regions')->where('code', $r->code)->update(['is_open' => true]);
            AdminBase::audit($me, $role, 'region.open', 'region', null, ['reason' => $r->code]);
        });
    }
}
