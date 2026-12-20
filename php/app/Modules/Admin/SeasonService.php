<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Gap;
use App\Support\Secrets;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * K-02: program, sezon ve dönem geçişleri (F1, season.service.ts). Geçişler denetim kaydına yazılır; başlamış sezonun
 * tarihleri doğrudan değişmez, iki kişili onaylı uzatma yoluyla kayar. Takvim görevi sınırı geçen sezonu ilerletir.
 */
class SeasonService
{
    /** API alanı → sütun (ilan tarihi ilk sırada; sıralama denetimi yazım başlangıcından başlar). */
    public const DATE_COLS = ['announceAt' => 'announce_at', 'writingStartsAt' => 'writing_starts_at', 'writingEndsAt' => 'writing_ends_at',
        'completionEndsAt' => 'completion_ends_at', 'readingEndsAt' => 'reading_ends_at', 'judgingEndsAt' => 'judging_ends_at', 'resultsAt' => 'results_at'];

    public const EXT_ORDER = ['writing_ends_at', 'completion_ends_at', 'reading_ends_at', 'judging_ends_at', 'results_at'];

    public function __construct(private readonly AdminBase $base) {}

    private function staff(string $me): array
    {
        $r = $this->base->need($me, 'coordinator', 'ustad');

        return ['role' => $r['role'], 'canEdit' => ($r['has'])('coordinator')];
    }

    private function editor(string $me): string
    {
        $s = $this->staff($me);

        return $s['canEdit'] ? $s['role'] : throw ApiError::forbidden();
    }

    /** Tarihler sıralı değilse hata alanlarıyla döner. @param array<string,?DateTimeImmutable> $d */
    public static function checkDates(array $d): array
    {
        $fields = [];
        $prev = null;
        foreach (array_slice(array_keys(self::DATE_COLS), 1) as $k) {
            $v = $d[$k] ?? null;
            if (! $v) {
                continue;
            }
            if ($prev && $v < $prev) {
                $fields["dates.{$k}"] = t('api.season.dateOrder');
            }
            if ($k === 'writingEndsAt' && ($d['writingStartsAt'] ?? null) && $v <= $d['writingStartsAt']) {
                $fields["dates.{$k}"] = t('api.season.writingOrder');
            }
            $prev = $v;
        }

        return $fields;
    }

    /** Bu geçişi engelleyen eksikler. */
    public function blockers(object $season): array
    {
        $out = [];
        $to = AdminBase::nextOf($season->status);
        if (! $to) {
            return $out;
        }
        $s = DB::table('seasons')->where('id', $season->id)->first();
        if ($to === 'announced') {
            $th = DB::table('themes')->where('season_id', $s->id)->pluck('approved_at');
            if ($th->isEmpty() || $th->contains(null)) {
                $out[] = 'theme_unapproved';
            }
            if (! $s->writing_starts_at || ! $s->writing_ends_at) {
                $out[] = 'dates_missing';
            }
        }
        if ($to === 'writing') {
            foreach (array_slice(self::DATE_COLS, 1) as $c) {
                if (! $s->{$c}) {
                    $out[] = 'dates_missing';
                    break;
                }
            }
            $cats = DB::table('categories')->where('season_id', $s->id)->where('is_open', true)->get(['id', 'level_code', 'language_code']);
            if ($cats->isEmpty()) {
                $out[] = 'no_open_category';
            }
            if (collect(Experts::of($s->id, $cats))->contains(fn ($e) => $e['missing'])) {
                $out[] = 'category_without_editor';
            }
            if (DB::table('staff_roles')->where('role', 'safeguarding_officer')->whereNull('revoked_at')->count() < 2) {
                $out[] = 'no_backup_safeguarding';
            }
            if (DB::table('seasons')->where('program_id', $s->program_id)->where('id', '!=', $s->id)
                ->whereIn('status', ['writing', 'completion', 'reading', 'judging', 'results'])->exists()) {
                $out[] = 'previous_season_active';
            }
            if (! DB::table('ranking_formulas')->where('season_id', $s->id)->exists()) {
                $out[] = 'no_formula';
            }
        }
        if ($to === 'results' && DB::table('judging_rounds')->where('season_id', $s->id)->whereIn('status', ['planned', 'open'])->exists()) {
            $out[] = 'judging_round_open';
        }

        return $out;
    }

    /**
     * Her eksiğin giderme yolu (Gap): eksik => nasıl + bağlantı ya da kim. Tema eksiği hangi adımda kaldığına göre
     * yazma, onaya gönderme ya da ilmî onay olarak ayrılır; ilmî onayı yalnızca ilahiyat uzmanı kurul üyesi verir.
     *
     * @return list<array{key:string, text:string, fix:array}>
     */
    public function blockerFixes(string $me, object $s, array $blockers): array
    {
        $season = ['sezon' => $s->id];

        return array_map(function (string $b) use ($me, $s, $season) {
            $text = t('admin.season.blocker_'.$b);
            if ($b === 'theme_unapproved') {
                $th = DB::table('themes')->where('season_id', $s->id)->whereNull('approved_at')->get(['title', 'review_requested_at']);
                $all = DB::table('themes')->where('season_id', $s->id)->count();
                if ($all === 0 || $th->contains(fn ($t) => trim((string) $t->title) === '')) {
                    return ['key' => $b, 'text' => $text, 'fix' => Gap::fix('theme_missing', [], $season, null, $me)];
                }
                if ($th->contains(fn ($t) => ! $t->review_requested_at)) {
                    return ['key' => $b, 'text' => $text, 'fix' => Gap::fix('theme_request', [], $season, null, $me)];
                }
                $theology = $this->base->roles($me)->contains(fn ($r) => $r->role === 'board_member' && in_array('theology', $r->specialties, true));

                return ['key' => $b, 'text' => $text, 'fix' => Gap::fix('theme_approve', [], $season, $theology, $me)];
            }
            if ($b === 'dates_missing') {
                // Hangi tarihin boş olduğu adıyla söylenir (ilan tarihi isteğe bağlıdır).
                $empty = array_keys(array_filter(self::DATE_COLS, fn ($c, $k) => $k !== 'announceAt' && ! $s->{$c}, ARRAY_FILTER_USE_BOTH));
                if ($empty) {
                    $text = t('admin.season.blocker_dates_missing_list', ['fields' => implode(', ', array_map(fn ($k) => t('admin.season.date_'.$k), $empty))]);
                }
            }
            if ($b === 'previous_season_active') {
                $prev = DB::table('seasons')->where('program_id', $s->program_id)->where('id', '!=', $s->id)
                    ->whereIn('status', ['writing', 'completion', 'reading', 'judging', 'results'])->orderBy('season_year')->value('id');

                return ['key' => $b, 'text' => $text, 'fix' => Gap::fix($b, [], ['sezon' => $prev], null, $me)];
            }

            return ['key' => $b, 'text' => $text, 'fix' => Gap::fix($b, [], $season, null, $me)];
        }, $blockers);
    }

    public function page(string $me, ?string $selected): array
    {
        $st = $this->staff($me);
        $p = $this->base->program();
        $seasons = DB::table('seasons')->where('program_id', $p->id)->orderByDesc('season_year')->get();
        $pick = ($selected && Secrets::isUuid($selected) ? $seasons->firstWhere('id', $selected) : null) ?? $this->base->currentSeason();
        $detail = null;
        if ($pick) {
            $s = $seasons->firstWhere('id', $pick->id) ?? $pick;
            $ext = DB::table('season_extensions as e')->join('profiles as p1', 'p1.account_id', '=', 'e.proposed_by')
                ->leftJoin('profiles as p2', 'p2.account_id', '=', 'e.approved_by')->where('e.season_id', $s->id)->orderByDesc('e.created_at')
                ->get(['e.id', 'e.field', 'e.old_value', 'e.new_value', 'e.reason', 'e.status', 'e.proposed_by', 'p1.pen_name as proposer', 'p2.pen_name as approver']);
            $detail = ['id' => $s->id, 'year' => (int) $s->season_year, 'name' => AdminBase::json($s->name_i18n), 'status' => $s->status,
                'appealDays' => (int) $s->appeal_days, 'rulesLocked' => (bool) $s->rules_locked_at,
                'dates' => array_map(fn ($c) => Clock::parse($s->{$c}), self::DATE_COLS), 'nextStatus' => AdminBase::nextOf($s->status),
                'blockers' => $blockers = $this->blockers($s),
                'blockerFixes' => $this->blockerFixes($me, $s, $blockers),
                'extensions' => $ext->map(fn ($e) => ['id' => $e->id, 'field' => $e->field, 'oldValue' => Clock::parse($e->old_value),
                    'newValue' => Clock::parse($e->new_value), 'reason' => $e->reason, 'proposedBy' => $e->proposer, 'approvedBy' => $e->approver,
                    'status' => $e->status, 'canApprove' => $e->status === 'pending' && $e->proposed_by !== $me])->all(),
                'canCancel' => in_array($s->status, ['draft', 'announced'], true)];
        }

        return ['program' => ['id' => $p->id, 'slug' => $p->slug, 'name' => AdminBase::json($p->name_i18n), 'organizer' => $p->organizer,
            'regionCode' => $p->region_code, 'defaultLanguage' => $p->default_language, 'timezone' => $p->timezone],
            'seasons' => $seasons->map(fn ($s) => ['id' => $s->id, 'year' => (int) $s->season_year, 'name' => AdminBase::tr($s->name_i18n),
                'status' => $s->status])->all(),
            'selected' => $detail, 'canEdit' => $st['canEdit'], 'minYear' => $this->minYear($p), 'maxYear' => self::MAX_YEAR];
    }

    public function saveProgram(string $me, array $b): void
    {
        $role = $this->editor($me);
        $name = Check::text($b['name']['tr'] ?? null, 'name_tr', 1, 120);
        $organizer = Check::text($b['organizer'] ?? null, 'organizer', 1, 120);
        $region = Check::optText($b['regionCode'] ?? null, 'regionCode', 2, 2);
        $lang = Check::text($b['defaultLanguage'] ?? null, 'defaultLanguage', 2, 8);
        $tz = Check::text($b['timezone'] ?? null, 'timezone', 3, 64);
        if (! in_array($tz, DateTimeZone::listIdentifiers(), true)) {
            throw ApiError::make(422, 'validation', t('api.season.badTimezone'), ['timezone' => t('api.season.badTimezoneField')]);
        }
        $p = $this->base->program();
        DB::transaction(function () use ($p, $name, $organizer, $region, $lang, $tz, $me, $role) {
            $names = [...AdminBase::json($p->name_i18n), 'tr' => $name];
            DB::table('programs')->where('id', $p->id)->update(['name_i18n' => json_encode($names, JSON_UNESCAPED_UNICODE), 'organizer' => $organizer,
                'region_code' => $region ? strtoupper($region) : null, 'default_language' => $lang, 'timezone' => $tz]);
            AdminBase::audit($me, $role, 'program.update', 'program', $p->id, ['old' => ['organizer' => $p->organizer, 'timezone' => $p->timezone],
                'new' => ['organizer' => $organizer, 'timezone' => $tz]]);
        });
    }

    /** Sezon yılının üst sınırı (dört hane, önceki denetimle aynı). */
    private const MAX_YEAR = 2100;

    /** Seçilebilecek en erken yıl: programın saat dilimine göre bu yıl. Geçmiş yıla sezon açılmaz. */
    private function minYear(object $p): int
    {
        return (int) Clock::now()->setTimezone(new DateTimeZone($p->timezone))->format('Y');
    }

    /** Yıl: dört haneli, bu yıldan geçmişe gitmez. $keep varsa (kayıtlı sezonun yılı) o yıl değişmeden kalabilir. */
    private function year(mixed $v, int $keep = 0): int
    {
        $min = $this->minYear($this->base->program());
        $max = self::MAX_YEAR;
        $s = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');
        if (! preg_match('/^\d{4}$/', $s)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['year' => t('api.season.yearFormat', ['min' => $min])]);
        }
        $n = (int) $s;
        if ($n !== $keep && ($n < $min || $n > $max)) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['year' => t('api.season.yearRange', ['min' => $min, 'max' => $max])]);
        }

        return $n;
    }

    /** Gövde: year, name[tr], appealDays, dates[alan] (DateTimeImmutable|null). */
    private function body(array $b, int $keepYear = 0): array
    {
        $out = ['year' => $this->year($b['year'] ?? null, $keepYear), 'name' => Check::text($b['name']['tr'] ?? null, 'name_tr', 1, 120),
            'appealDays' => Check::int($b['appealDays'] ?? null, 'appealDays', 1, 60), 'dates' => []];
        foreach (array_keys(self::DATE_COLS) as $k) {
            $out['dates'][$k] = $b['dates'][$k] ?? null;
        }
        $fields = self::checkDates($out['dates']);
        if ($fields) {
            throw ApiError::make(422, 'validation', t('api.season.datesUnordered'), $fields);
        }

        return $out;
    }

    private function values(array $v): array
    {
        $row = ['season_year' => $v['year'], 'appeal_days' => $v['appealDays']];
        foreach (self::DATE_COLS as $k => $c) {
            $row[$c] = $v['dates'][$k] ? Clock::db($v['dates'][$k]) : null;
        }

        return $row;
    }

    public function create(string $me, array $b): string
    {
        $role = $this->editor($me);
        $v = $this->body($b);
        $p = $this->base->program();
        $id = Secrets::uuid();
        try {
            DB::transaction(function () use ($id, $v, $p, $me, $role) {
                DB::table('seasons')->insert(['id' => $id, 'program_id' => $p->id, 'name_i18n' => json_encode(['tr' => $v['name']], JSON_UNESCAPED_UNICODE),
                    ...$this->values($v)]);
                AdminBase::audit($me, $role, 'season.create', 'season', $id, ['new' => ['year' => $v['year']]]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'conflict', t('api.season.yearTaken'), ['year' => t('api.season.yearTakenField')]);
        }

        return $id;
    }

    public function save(string $me, string $seasonId, array $b): void
    {
        $role = $this->editor($me);
        $s = $this->base->season($seasonId);
        $v = $this->body($b, (int) $s->season_year);
        $free = in_array($s->status, ['draft', 'announced'], true);
        if (! $free) {
            // Başlamış sezonda tarih ve yıl değişmez; uzatma ayrı onaylı yoldan yapılır (F1). Dakika duyarlılığında karşılaştırılır.
            $min = fn ($d) => $d ? $d->format('Y-m-d H:i') : null;
            $changed = (int) $s->season_year !== $v['year'];
            foreach (array_slice(self::DATE_COLS, 1) as $k => $c) {
                $changed = $changed || $min(Clock::parse($s->{$c})) !== $min($v['dates'][$k]);
            }
            if ($changed) {
                throw ApiError::make(409, 'use_extension', t('api.season.useExtension'));
            }
        }
        $names = json_encode([...AdminBase::json($s->name_i18n), 'tr' => $v['name']], JSON_UNESCAPED_UNICODE);
        DB::transaction(function () use ($s, $v, $free, $names, $me, $role) {
            DB::table('seasons')->where('id', $s->id)->update($free
                ? [...$this->values($v), 'name_i18n' => $names, 'announce_at' => $s->announce_at]
                : ['name_i18n' => $names, 'appeal_days' => $v['appealDays']]);
            AdminBase::audit($me, $role, 'season.update', 'season', $s->id, ['new' => ['year' => $v['year'], 'name' => $v['name'], 'appealDays' => $v['appealDays'],
                'dates' => array_map(fn ($d) => $d?->format(DATE_ATOM), $v['dates'])]]);
        });
    }

    private static function stale(): ApiError
    {
        return ApiError::make(409, 'stale_state', t('api.season.stale'));
    }

    public function announce(string $me, string $seasonId, mixed $from): void
    {
        $s = $this->base->season($seasonId);
        if ($s->status !== 'draft' || $from !== 'draft') {
            throw ApiError::make(409, 'wrong_state', t('api.season.announceDraftOnly'));
        }
        $this->move($me, $s, 'season.announce');
    }

    public function advance(string $me, string $seasonId, mixed $from): void
    {
        $s = $this->base->season($seasonId);
        if ($s->status !== $from) {
            throw self::stale();
        }
        if ($s->status === 'draft') {
            throw ApiError::make(409, 'wrong_state', t('api.season.announceFirst'));
        }
        $this->move($me, $s, 'season.advance');
    }

    private function move(string $me, object $s, string $action): void
    {
        $role = $this->editor($me);
        $to = AdminBase::nextOf($s->status) ?? throw ApiError::make(409, 'wrong_state', t('api.season.archived'));
        $blockers = $this->blockers($s);
        if ($blockers) {
            throw ApiError::make(409, 'blocked', t('api.season.blocked'), array_fill_keys($blockers, t('api.season.missing')));
        }
        DB::transaction(function () use ($s, $to, $me, $role, $action) {
            // Sezon satırı kilitlenir; bu arada başka bir istek ya da takvim geçirdiyse ikinci geçiş yapılmaz.
            if (DB::table('seasons')->where('id', $s->id)->lockForUpdate()->value('status') !== $s->status) {
                throw self::stale();
            }
            $this->apply($s->id, $to);
            AdminBase::audit($me, $role, $action, 'season', $s->id, ['old' => ['status' => $s->status], 'new' => ['status' => $to]]);
        });
        $this->afterMove($s->id, $to);
    }

    /** Uzatılmak istenen tarih, sezonun geride bıraktığı bir dönemin bitişi mi. */
    private static function passed(string $status, string $field): bool
    {
        $owner = array_search($field, AdminBase::BOUNDARY, true);

        return $owner === false || array_search($status, AdminBase::SEQUENCE, true) > array_search($owner, AdminBase::SEQUENCE, true);
    }

    /** Geçişin etkileri: yazıma geçerken kurallar ve formül kilitlenir. */
    public function apply(string $seasonId, string $to): void
    {
        $now = Clock::db();
        if ($to === 'announced') {
            DB::table('seasons')->where('id', $seasonId)->update(['status' => $to, 'announce_at' => $now]);
        } elseif ($to === 'writing') {
            DB::table('seasons')->where('id', $seasonId)->whereNull('rules_locked_at')->update(['rules_locked_at' => $now]);
            DB::table('seasons')->where('id', $seasonId)->update(['status' => $to]);
            DB::table('ranking_formulas')->where('season_id', $seasonId)->whereNull('locked_at')->update(['locked_at' => $now]);
        } else {
            DB::table('seasons')->where('id', $seasonId)->update(['status' => $to]);
        }
    }

    private function afterMove(string $seasonId, string $to): void
    {
        if ($to === 'reading') {
            $this->sweepIncomplete($seasonId);
        }
    }

    /**
     * B7: tamamlama dönemi bitti, son bölümü yayımlanmamış eser "tamamlanmadı" olur. Son bölümü dönem içinde gönderilip
     * denetimde bekleyen eser sonuçlanana dek korunur (gönderim saati esastır). Okur döneminde her turda yeniden taranır.
     */
    public function sweepIncomplete(string $seasonId): int
    {
        $s = $this->base->season($seasonId);
        $end = $s->completion_ends_at ?? $s->writing_ends_at;
        $works = DB::table('works as w')->where('w.season_id', $seasonId)->where('w.status', 'active')->where('w.is_serial', true)
            ->whereNotExists(fn ($q) => $q->from('work_parts as p')->whereColumn('p.work_id', 'w.id')->where('p.is_final', true)
                ->where(fn ($e) => $e->where('p.status', 'published')->orWhere(function ($e2) use ($end) {
                    $e2->whereIn('p.status', ['submitted', 'screening', 'in_review', 'at_board', 'changes_requested']);
                    if ($end) {
                        $e2->where('p.first_submitted_at', '<=', $end);
                    }
                })))->get(['w.id', 'w.title', 'w.author_account_id']);
        foreach ($works as $w) {
            DB::transaction(function () use ($w) {
                if (! DB::table('works')->where('id', $w->id)->where('status', 'active')->update(['status' => 'incomplete'])) {
                    return;
                }
                DB::table('notifications')->insertOrIgnore(['id' => Secrets::uuid(), 'account_id' => $w->author_account_id, 'kind' => 'work_ended',
                    'channel' => 'in_app', 'payload' => json_encode(['workId' => $w->id, 'workTitle' => $w->title, 'reason' => 'incomplete'], JSON_UNESCAPED_UNICODE),
                    'scheduled_for' => Clock::db(), 'sent_at' => Clock::db(), 'dedupe_key' => "incomplete:{$w->id}"]);
                AdminBase::audit(null, 'system', 'work.incomplete', 'work', $w->id, ['reason' => t('api.season.incompleteReason')]);
            });
        }

        return $works->count();
    }

    /** Takvim: sınırı geçen sezonu bir sonraki döneme geçirir (eksik varsa geçmez). Görev çağırır. */
    public function advanceDue(?DateTimeImmutable $now = null): int
    {
        $now ??= Clock::now();
        $rows = DB::table('seasons')->whereNotIn('status', ['draft', 'archived'])->get();
        $n = 0;
        foreach ($rows as $s) {
            $col = AdminBase::BOUNDARY[$s->status] ?? null;
            $at = $col ? Clock::parse($s->{$col}) : null;
            // Sonuç döneminden arşive: ilan tarihinden itiraz süresi sonra.
            if ($s->status === 'results' && $at) {
                $at = $at->modify('+'.(int) $s->appeal_days.' days');
            }
            $to = AdminBase::nextOf($s->status);
            if (! $at || ! $to || $at > $now || $this->blockers($s)) {
                continue;
            }
            $moved = DB::transaction(function () use ($s, $to) {
                if (DB::table('seasons')->where('id', $s->id)->lockForUpdate()->value('status') !== $s->status) {
                    return false;
                }
                $this->apply($s->id, $to);
                AdminBase::audit(null, 'system', 'season.advance_auto', 'season', $s->id, ['old' => ['status' => $s->status], 'new' => ['status' => $to]]);

                return true;
            });
            if ($moved) {
                $this->afterMove($s->id, $to);
                $n++;
            }
        }
        foreach ($rows->whereIn('status', ['reading', 'judging', 'results']) as $s) {
            $this->sweepIncomplete($s->id);
        }

        return $n;
    }

    // ------------------------------------------------------------ süre uzatma
    public function extend(string $me, string $seasonId, array $b): void
    {
        $role = $this->editor($me);
        $s = $this->base->season($seasonId);
        $field = Check::enum($b['field'] ?? null, 'field', self::EXT_ORDER);
        $new = $b['newValue'] ?? null;
        if (! $new instanceof DateTimeImmutable) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['newValue' => t('api.admin.fieldDateTime')]);
        }
        $reason = Check::reason($b['reason'] ?? null);
        $old = Clock::parse($s->{$field});
        if (! $old || in_array($s->status, ['draft', 'announced'], true)) {
            throw ApiError::make(409, 'wrong_state', t('api.season.extendStartedOnly'));
        }
        if (self::passed($s->status, $field)) {
            throw ApiError::make(409, 'wrong_state', t('api.season.extendPassed'));
        }
        if ($new <= $old) {
            throw ApiError::make(422, 'validation', t('api.season.extendLater'), ['newValue' => t('api.season.extendLaterField')]);
        }
        $pending = fn () => ApiError::make(409, 'conflict', t('api.season.extendPending'));
        if (DB::table('season_extensions')->where('season_id', $s->id)->where('status', 'pending')->exists()) {
            throw $pending();
        }
        // Eşzamanlı iki öneriyi veritabanı da engeller (sezon başına tek bekleyen uzatma).
        try {
            DB::transaction(function () use ($s, $field, $old, $new, $reason, $me, $role) {
                $id = Secrets::uuid();
                DB::table('season_extensions')->insert(['id' => $id, 'season_id' => $s->id, 'field' => $field, 'old_value' => Clock::db($old),
                    'new_value' => Clock::db($new), 'reason' => $reason, 'proposed_by' => $me, 'created_at' => Clock::db()]);
                AdminBase::audit($me, $role, 'season.extend_propose', 'season', $s->id,
                    ['new' => ['field' => $field, 'newValue' => $new->format(DATE_ATOM), 'extension' => $id], 'reason' => $reason]);
            });
        } catch (UniqueConstraintViolationException) {
            throw $pending();
        }
    }

    /** İkinci onay: öneren değil; Üstad ya da koordinatör. Sonraki alanlar uzatma kadar kayar. */
    public function approveExtension(string $me, string $extensionId): string
    {
        $role = $this->staff($me)['role'];
        $e = DB::table('season_extensions')->where('id', AdminBase::uuid($extensionId))->first();
        if (($e->status ?? null) !== 'pending') {
            throw ApiError::make(404, 'not_found', t('api.season.extNotFound'));
        }
        if ($e->proposed_by === $me) {
            throw ApiError::make(403, 'forbidden', t('api.season.extSelf'));
        }
        $this->base->season($e->season_id);
        $shift = Clock::parse($e->new_value)->getTimestamp() - Clock::parse($e->old_value)->getTimestamp();
        $from = array_search($e->field, self::EXT_ORDER, true);
        DB::transaction(function () use ($e, $shift, $from, $me, $role) {
            // İki onay aynı anda gelirse tarihler iki kez kaymasın: uzatma ve sezon satırı kilitlenir.
            if (! DB::table('season_extensions')->where('id', $e->id)->where('status', 'pending')
                ->update(['status' => 'approved', 'approved_by' => $me, 'approved_at' => Clock::db()])) {
                throw ApiError::make(404, 'not_found', t('api.season.extNotFound'));
            }
            $s = DB::table('seasons')->where('id', $e->season_id)->lockForUpdate()->first();
            if (self::passed($s->status, $e->field)) {
                throw ApiError::make(409, 'wrong_state', t('api.season.extendPassed'));
            }
            $set = [];
            foreach (self::EXT_ORDER as $i => $c) {
                if ($i < $from || ! $s->{$c}) {
                    continue;
                }
                $set[$c] = $i === $from ? $e->new_value : Clock::db(Clock::parse($s->{$c})->modify("+{$shift} seconds"));
            }
            DB::table('seasons')->where('id', $s->id)->update($set);
            AdminBase::audit($me, $role, 'season.extend_approve', 'season', $s->id, ['old' => ['field' => $e->field, 'value' => $e->old_value],
                'new' => ['value' => $e->new_value], 'reason' => $e->reason]);
            // Herkese duyuru: yazarların girişindeki duyuru bildirimi (O-01).
            $payload = json_encode(['reason' => 'season_extended', 'field' => $e->field]);
            $rows = DB::table('works')->where('season_id', $s->id)->whereIn('status', ['draft', 'active'])->distinct()->pluck('author_account_id')
                ->map(fn ($a) => ['id' => Secrets::uuid(), 'account_id' => $a, 'kind' => 'announcement', 'channel' => 'in_app', 'payload' => $payload,
                    'scheduled_for' => Clock::db(), 'sent_at' => Clock::db(), 'dedupe_key' => "extend:{$e->id}"])->all();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('notifications')->insertOrIgnore($chunk);
            }
        });

        return $e->season_id;
    }

    public function cancel(string $me, string $seasonId, mixed $reason): void
    {
        $role = $this->editor($me);
        $reason = Check::reason($reason);
        $s = $this->base->season($seasonId);
        if (! in_array($s->status, ['draft', 'announced'], true)) {
            throw ApiError::make(409, 'wrong_state', t('api.season.cancelStarted'));
        }
        DB::transaction(function () use ($s, $reason, $me, $role) {
            // Karar (Hocam): eseri olan sezon iptal edilemez; eserler önce kapatılır ya da başka sezona alınır.
            DB::table('seasons')->where('id', $s->id)->lockForUpdate()->value('id');
            $n = DB::table('works')->where('season_id', $s->id)->count();
            if ($n > 0) {
                throw ApiError::make(409, 'season_has_works', t('api.season.hasWorks', ['n' => $n]));
            }
            AdminBase::audit($me, $role, 'season.cancel', 'season', $s->id, ['old' => ['year' => (int) $s->season_year], 'reason' => $reason]);
            DB::table('seasons')->where('id', $s->id)->delete();
        });
    }
}
