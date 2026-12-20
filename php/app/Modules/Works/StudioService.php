<?php

namespace App\Modules\Works;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\DocText;
use App\Support\Secrets;
use App\Support\Taxonomy;
use Illuminate\Support\Facades\DB;

/** S-01 ana sayfa, S-02 sihirbaz, S-03 eser yönetimi (studio.service.ts). */
class StudioService
{
    public const OPEN_STATUSES = ['draft', 'active'];

    public const IN_REVIEW = ['submitted', 'screening', 'in_review', 'at_board'];

    public const MIN_LANGUAGE_EDITORS = 2;

    public const TITLE_MAX = 80;

    public const SYNOPSIS_MAX_WORDS = 100;

    public function __construct(private readonly WorksBase $base, private readonly WorkStartWaitlist $waitlist) {}

    private function parts(array $workIds)
    {
        return $workIds ? DB::table('work_parts')->whereIn('work_id', $workIds)->orderBy('part_no')
            ->get(['id', 'work_id', 'part_no', 'title', 'status', 'first_submitted_at', 'scheduled_for', 'published_at', 'is_final', 'draft_body', 'published_revision_id'])
            : collect();
    }

    private function crafts(string $accountId)
    {
        return DB::table('account_crafts')->join('crafts', 'crafts.code', '=', 'account_crafts.craft_code')
            ->where('account_crafts.account_id', $accountId)->get(['crafts.code', 'crafts.rank_titles_i18n', 'account_crafts.rank']);
    }

    /** Ana sayfadaki "Devam eden eserlerin" bloğu: açık eserler ve yazılacak bölüm (yan etkisiz, hafif sorgu). */
    public function continuing(string $accountId): array
    {
        $works = DB::table('works')->where('author_account_id', $accountId)->whereIn('status', self::OPEN_STATUSES)
            ->orderByDesc('created_at')->limit(12)->get(['id', 'title']);
        $parts = $this->parts($works->pluck('id')->all())->groupBy('work_id');
        $out = [];
        foreach ($works as $w) {
            $ps = $parts[$w->id] ?? collect();
            $p = $ps->firstWhere('status', 'changes_requested') ?? $ps->firstWhere('status', 'draft')
                ?? $ps->firstWhere('status', 'scheduled') ?? $ps->first(fn ($x) => in_array($x->status, self::IN_REVIEW, true));
            $out[] = [
                'workId' => $w->id, 'title' => $w->title,
                'partNo' => $p ? (int) $p->part_no : WorksBase::nextPart($ps),
                'pending' => $p ? $p->status : null,
                'newPart' => ! $p,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------ S-01
    public function home(string $accountId): array
    {
        $me = $this->base->author($accountId);
        $tz = $this->base->timezone();
        $season = $this->base->currentSeason();
        $today = StudioRules::dayIn($tz, Clock::now());

        $crafts = $this->crafts($accountId);
        $firstVisit = false;
        if ($crafts->isEmpty()) {
            // B1/1: Stüdyo'ya ilk girişte yazar dalında Aday olunur. Yinelenen çağrı zarar vermez.
            DB::table('account_crafts')->insertOrIgnore(['account_id' => $accountId, 'craft_code' => 'writer', 'rank' => 'candidate']);
            $firstVisit = true;
            $crafts = $this->crafts($accountId);
        }
        $lang = DefaultLanguage::code();
        $ranks = $crafts->map(fn ($c) => ['craft' => $c->code,
            'title' => (json_decode($c->rank_titles_i18n, true)[$lang][$c->rank] ?? '')])->all();

        $works = DB::table('works')->where('author_account_id', $accountId)->where('status', '!=', 'removed')->orderByDesc('created_at')->get();
        $parts = $this->parts($works->pluck('id')->all())->groupBy('work_id');
        $block = $this->base->block($accountId, $me['status']);

        $out = [];
        $todos = [];
        foreach ($works as $w) {
            $ps = $parts[$w->id] ?? collect();
            $wSeason = $w->season_id === ($season['season']->id ?? null) ? $season : $this->base->seasonOf($w->season_id);
            $open = in_array($w->status, self::OPEN_STATUSES, true);
            $cad = $w->is_serial && $open ? $this->base->cadenceOf($w, $ps, $tz, $wSeason, $today) : null;
            $changes = $ps->firstWhere('status', 'changes_requested');
            $draft = $ps->firstWhere('status', 'draft');
            $sched = $ps->firstWhere('status', 'scheduled');
            $review = $ps->first(fn ($p) => in_array($p->status, self::IN_REVIEW, true));
            $pendingPart = $changes ?? $draft ?? $sched ?? $review;
            $out[] = [
                'workId' => $w->id, 'title' => $w->title, 'genre' => $w->genre_code, 'status' => $w->status,
                'partCount' => $ps->count(), 'lastPartNo' => $ps->isEmpty() ? null : (int) $ps->max('part_no'),
                'pending' => $changes ? 'changes_requested' : ($draft ? 'draft' : ($sched ? 'scheduled' : ($review ? 'in_review' : null))),
                'pendingPartNo' => $pendingPart ? (int) $pendingPart->part_no : null,
                'cadence' => $cad['cadence'] ?? null,
            ];
            if ($changes) {
                $todos[] = ['kind' => 'changes_requested', 'workId' => $w->id, 'workTitle' => $w->title, 'partNo' => (int) $changes->part_no];
            }
            $sentToday = $ps->contains(fn ($p) => ($p->first_submitted_at && StudioRules::dayIn($tz, $p->first_submitted_at) === $today)
                || ($p->status === 'scheduled' && $p->scheduled_for && StudioRules::dayIn($tz, $p->scheduled_for) === $today));
            if ($w->is_serial && $open && ($wSeason['phase'] ?? null) === 'writing' && ! $sentToday && ! $block) {
                $todos[] = ['kind' => 'write_today', 'workId' => $w->id, 'workTitle' => $w->title, 'partNo' => WorksBase::nextPart($ps)];
            }
        }

        $limit = $season ? $this->limitFull($accountId, $season['season']->id, $season['rules']) : ['serial' => false, 'single' => false];
        $yesterday = StudioRules::dayIn($tz, Clock::now()->modify('-1 day'));
        $entries = $works->isEmpty() ? collect() : DB::table('daily_list_entries as e')->join('daily_lists as l', 'l.id', '=', 'e.list_id')
            ->where('l.kind', 'top10')->whereNotNull('l.published_at')->where('l.list_date', $yesterday)
            ->whereIn('e.work_id', $works->pluck('id'))->pluck('e.rank', 'e.work_id');
        $theme = $season ? DB::table('themes')->where('season_id', $season['season']->id)->where('language_code', $me['language'])->value('title') : null;

        return [
            'season' => $season['info'] ?? null,
            'firstVisit' => $firstVisit,
            'ranks' => $ranks,
            'start' => ['allowed' => ! $block, 'blocked' => $block, 'limitFull' => $limit['serial'] && $limit['single']],
            'works' => $out,
            'todos' => $todos,
            'yesterday' => $works->filter(fn ($w) => $w->is_serial && in_array($w->status, ['active', 'completed'], true))
                ->map(fn ($w) => ['workId' => $w->id, 'title' => $w->title, 'rank' => isset($entries[$w->id]) ? (int) $entries[$w->id] : null,
                    'listed' => (bool) $w->listed])->values()->all(),
            'theme' => $theme ? ['title' => $theme] : null,
        ];
    }

    /** Sezonda yarışan eser sayısı hak sınırına ulaştı mı (bölümlü ve tek parça ayrı). */
    public function limitFull(string $accountId, string $seasonId, array $rules): array
    {
        $rows = DB::table('works')->where('author_account_id', $accountId)->where('season_id', $seasonId)
            ->where('is_noncompeting', false)->whereNull('original_work_id')
            ->whereIn('status', ['draft', 'active', 'completed', 'incomplete'])
            ->groupBy('is_serial')->selectRaw('is_serial, count(*) as n')->pluck('n', 'is_serial');
        $n = fn (bool $serial) => (int) ($rows[$serial ? 1 : 0] ?? 0);

        return ['serial' => $n(true) >= $rules['participationSerial'], 'single' => $n(false) >= $rules['participationSingle']];
    }

    // ------------------------------------------------------------ S-02
    public function options(string $accountId): array
    {
        $me = $this->base->author($accountId);
        $season = $this->base->currentSeason();
        $genres = DB::table('genres')->whereIn('code', Taxonomy::GENRES)->orderBy('code')->get();
        $levels = DB::table('levels')->orderBy('sort_order')->get();
        $langs = DB::table('languages')->where('content_enabled', true)->get(['code', 'name_native']);
        $cats = $season ? DB::table('categories')->where('season_id', $season['season']->id)->where('is_open', true)->get() : collect();
        $accepted = DB::table('account_crafts')->where('account_id', $accountId)->where('rank', '!=', 'candidate')->exists();
        $limits = $season ? $this->limitFull($accountId, $season['season']->id, $season['rules']) : ['serial' => false, 'single' => false];
        $openSections = $cats->pluck('section')->flip();
        $docs = $this->documents($accountId);

        return [
            'season' => $season['info'] ?? null,
            'age' => $me['age'],
            'accountNoncompeting' => $me['isNoncompeting'],
            'sections' => array_map(function ($code) use ($season, $openSections, $accepted) {
                $sectionOpen = ! $season || isset($openSections[$code]);
                $reason = $code === 'authors' && ! $accepted ? 'no_acceptance' : (! $sectionOpen ? 'closed' : null);

                return ['code' => $code, 'open' => $reason === null, 'reason' => $reason];
            }, ['authors', 'everyone']),
            'genres' => $genres->map(fn ($g) => ['code' => $g->code, 'craftCode' => $g->craft_code, 'serial' => $g->publish_mode === 'serial',
                'minWords' => $g->min_words, 'maxWords' => $g->max_words, 'maxLines' => $g->max_lines, 'maxPieces' => $g->max_pieces,
                'minPartWords' => $g->min_part_words, 'editorMode' => $g->editor_mode])->values()->all(),
            'levels' => $levels->map(fn ($l) => ['code' => $l->code, 'allowed' => WorksBase::levelAllowed($me['age'], (int) $l->reader_min_age),
                'contentRules' => $l->content_rules])->values()->all(),
            'languages' => $langs->map(fn ($l) => ['code' => $l->code, 'name' => $l->name_native])->all(),
            'openCategories' => $cats->map(fn ($c) => ['genre' => $c->genre_code, 'level' => $c->level_code, 'section' => $c->section,
                'language' => $c->language_code])->values()->all(),
            'limits' => ['serialFull' => $limits['serial'], 'singleFull' => $limits['single']],
            'paceChoice' => $me['age'] >= 14 && $me['age'] < 18,
            'weeklyLimit' => $me['age'] < ($season['rules']['childUntilAge'] ?? 14) ? ($season['rules']['childWeeklyParts'] ?? 2) : null,
            'documents' => ['license' => $docs['license']->id ?? null, 'rules' => $docs['rules']->id ?? null],
            'descriptionMaxWords' => self::SYNOPSIS_MAX_WORDS,
            'titleMaxLength' => self::TITLE_MAX,
        ];
    }

    /** Yayın izni ve yarışma şartnamesinin yürürlükteki sürümleri. */
    public function documents(string $accountId): array
    {
        $acc = DB::table('accounts')->where('id', $accountId)->first(['region_code', 'ui_language']);
        $rows = DB::table('legal_documents')->whereIn('kind', ['content_license', 'contest_rules'])
            ->whereIn('language_code', [$acc->ui_language, DefaultLanguage::code()])
            ->where(fn ($q) => $q->whereNull('region_code')->orWhere('region_code', $acc->region_code))
            ->where('effective_from', '<=', Clock::db())->orderByDesc('effective_from')
            ->get(['id', 'kind', 'language_code', 'region_code']);
        $pick = fn ($kind) => $rows->first(fn ($r) => $r->kind === $kind && $r->language_code === $acc->ui_language) ?? $rows->firstWhere('kind', $kind);

        return ['license' => $pick('content_license'), 'rules' => $pick('contest_rules')];
    }

    /** Dili kapsayan etkin editör sayısı (F4). Dil kapsamı boş olan editör görevi bütün dilleri kapsar. */
    public static function languageEditorCount(string $code): int
    {
        $now = Clock::db();

        return (int) DB::table('staff_roles as r')->join('accounts as a', 'a.id', '=', 'r.account_id')
            ->where('r.role', 'editor')->whereNull('r.revoked_at')->where('a.status', 'active')
            ->where(fn ($q) => $q->whereNull('r.valid_until')->orWhere('r.valid_until', '>', $now))
            ->where(fn ($q) => $q->whereNull('r.language_code')->orWhere('r.language_code', $code))
            ->distinct()->count('r.account_id');
    }

    /** Sihirbaz gövdesinin biçim denetimi (contracts CreateWorkBody). */
    private static function validateCreate(array $b): void
    {
        $f = [];
        if (! in_array($b['section'] ?? null, ['authors', 'everyone'], true)) {
            $f['section'] = t('api.studio.pickOne');
        }
        if (! in_array($b['genre'] ?? null, Taxonomy::GENRES, true)) {
            $f['genre'] = t('api.studio.pickOne');
        }
        if (! in_array($b['level'] ?? null, Taxonomy::LEVELS, true)) {
            $f['level'] = t('api.studio.pickOne');
        }
        $title = trim((string) ($b['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            $f['title'] = t($title === '' ? 'api.studio.titleRequired' : 'api.studio.titleTooLong', ['max' => self::TITLE_MAX]);
        }
        $syn = trim((string) ($b['synopsis'] ?? ''));
        if ($syn === '' || DocText::countWords($syn) > self::SYNOPSIS_MAX_WORDS) {
            $f['synopsis'] = t($syn === '' ? 'api.studio.synopsisRequired' : 'api.studio.synopsisTooLong', ['max' => self::SYNOPSIS_MAX_WORDS]);
        }
        $ep = $b['estimatedParts'] ?? null;
        if ($ep !== null && (! is_int($ep) || $ep < 1 || $ep > 60)) {
            $f['estimatedParts'] = t('api.studio.estimatedRange');
        }
        if (mb_strlen((string) ($b['aiDetail'] ?? '')) > 1000) {
            $f['aiDetail'] = t('api.studio.tooLong');
        }
        foreach (['originalConfirmed', 'licenseConsent', 'rulesConsent'] as $k) {
            if (($b[$k] ?? false) !== true) {
                $f[$k] = t('api.studio.'.$k);
            }
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), $f);
        }
    }

    public function create(string $accountId, array $b): string
    {
        self::validateCreate($b);
        $b['title'] = trim($b['title']);
        $b['synopsis'] = trim($b['synopsis']);
        $b['aiDetail'] = trim((string) ($b['aiDetail'] ?? '')) ?: null;
        foreach (['aiSpellcheck', 'aiIdeation', 'aiOther', 'aiGenerated', 'priorAward', 'questionReuse', 'noncompeting'] as $k) {
            $b[$k] = (bool) ($b[$k] ?? false);
        }
        $me = $this->base->author($accountId);
        if ($block = $this->base->block($accountId, $me['status'])) {
            throw ApiError::make(403, $block, t('api.studio.startBlocked'));
        }
        if ($b['aiGenerated']) {
            throw ApiError::make(422, 'ai_generated', t('api.studio.aiGenerated'), ['aiGenerated' => t('api.studio.aiGeneratedField')]);
        }
        if ($b['aiOther'] && ! $b['aiDetail']) {
            throw ApiError::make(422, 'validation', t('api.studio.aiDetail'), ['aiDetail' => t('api.studio.aiDetailField')]);
        }
        $genre = DB::table('genres')->where('code', $b['genre'])->first();
        $level = DB::table('levels')->where('code', $b['level'])->first();
        $lang = DB::table('languages')->where('code', $b['language'] ?? '')->where('content_enabled', true)->value('code');
        if (! $genre) {
            throw ApiError::make(422, 'validation', t('api.studio.genreInvalid'), ['genre' => t('api.studio.genreInvalidField')]);
        }
        if (! $level || ! WorksBase::levelAllowed($me['age'], (int) $level->reader_min_age)) {
            throw ApiError::make(422, 'validation', t('api.studio.levelInvalid'), ['level' => t('api.studio.levelInvalidField')]);
        }
        if (! $lang) {
            throw ApiError::make(422, 'validation', t('api.studio.languageInvalid'), ['language' => t('api.studio.languageInvalidField')]);
        }
        // Senaryo gibi bazı türler en düşük kademe ister (genres.min_rank): yazar adayı yazamaz.
        if ($genre->min_rank) {
            $held = DB::table('account_crafts')->where('account_id', $accountId)->where('craft_code', $genre->craft_code)->value('rank');
            if (! in_array($held, $genre->min_rank === 'master' ? ['master'] : ['producer', 'master'], true)) {
                throw ApiError::make(403, 'genre_rank', t('api.studio.genreRank'), ['genre' => t('api.studio.genreRankField')]);
            }
        }
        $serial = $genre->publish_mode === 'serial';
        if ($serial && empty($b['estimatedParts'])) {
            throw ApiError::make(422, 'validation', t('api.studio.estimatedRequired'), ['estimatedParts' => t('api.studio.estimatedField')]);
        }
        $accepted = DB::table('account_crafts')->where('account_id', $accountId)->where('craft_code', $genre->craft_code)
            ->where('rank', '!=', 'candidate')->exists();
        if ($b['section'] === 'authors' && ! $accepted) {
            throw ApiError::make(403, 'no_acceptance', t('api.studio.noAcceptance'), ['section' => t('api.studio.noAcceptanceField')]);
        }
        $docs = $this->documents($accountId);
        if (! $docs['license'] || ! $docs['rules']) {
            throw ApiError::make(503, 'documents_missing', t('api.studio.documentsMissing'))->withGap('legal_publish');
        }

        $season = $this->base->currentSeason();
        // Yalnızca tema ilan edilmiş ya da yazım dönemindeki sezona katılınır; aksi hâlde program dışı taslak.
        $inProgram = $season && in_array($season['season']->status, ['announced', 'writing'], true) && $season['phase'] !== 'closed';
        $limits = $inProgram ? $this->limitFull($accountId, $season['season']->id, $season['rules']) : ['serial' => false, 'single' => false];
        $full = $serial ? $limits['serial'] : $limits['single'];
        $noncompeting = $me['isNoncompeting'] || $b['priorAward'] || $b['noncompeting'] || ! $inProgram;
        $limitError = fn () => ApiError::make(409, 'limit_full', t('api.studio.limitFull'), ['noncompeting' => t('api.studio.limitFullField')]);
        if ($full && ! $noncompeting) {
            throw $limitError();
        }

        $categoryId = null;
        if (! $noncompeting && $season) {
            $c = DB::table('categories')->where('season_id', $season['season']->id)->where('genre_code', $b['genre'])
                ->where('level_code', $b['level'])->where('section', $b['section'])->where('language_code', $lang)->first(['id', 'is_open']);
            if (! $c || ! $c->is_open) {
                throw ApiError::make(422, 'category_closed', t('api.studio.categoryClosed'), ['genre' => t('api.studio.categoryClosedField')]);
            }
            $categoryId = $c->id;
        }
        $pace = $me['age'] >= 14 && $me['age'] < 18 && ($b['pace'] ?? '') === 'alternate' ? 'alternate' : 'daily';
        $requestId = is_string($b['requestId'] ?? null) && $b['requestId'] !== '' ? $b['requestId'] : null;
        // F4: açık dilde editör sayısı ikinin altına düşünce yeni eser başlatma durur; süren eserler devam eder.
        // Karar (Hocam, 2026-12-10): talep reddedilmez, bekleme listesine yazılır; editör sayısı yetince yazar davet edilir.
        // Denetim en sonda yapılır: listeye yalnızca diğer bütün koşulları sağlayan talep girer.
        if (self::languageEditorCount($lang) < self::MIN_LANGUAGE_EDITORS) {
            $rid = $this->waitlist->record($accountId, $lang, $b, $requestId);
            $name = (string) DB::table('languages')->where('code', $lang)->value('name_native');

            throw ApiError::make(409, 'language_waitlisted', t('api.studio.languageWaitlisted', ['language' => $name]), [], ['requestId' => $rid]);
        }

        return DB::transaction(function () use ($accountId, $b, $genre, $lang, $serial, $season, $inProgram, $noncompeting, $categoryId, $pace, $docs, $limitError, $requestId) {
            // Katılım hakkı hesap kilidi altında yeniden sayılır: eşzamanlı iki sihirbaz aynı hakkı iki kez kullanamaz.
            DB::table('accounts')->where('id', $accountId)->lockForUpdate()->value('id');
            if (! $noncompeting && $inProgram) {
                $again = $this->limitFull($accountId, $season['season']->id, $season['rules']);
                if ($serial ? $again['serial'] : $again['single']) {
                    throw $limitError();
                }
            }
            $id = Secrets::uuid();
            $now = Clock::db();
            DB::table('works')->insert([
                'id' => $id, 'author_account_id' => $accountId, 'season_id' => $inProgram ? $season['season']->id : null,
                'category_id' => $categoryId, 'genre_code' => $b['genre'], 'level_code' => $b['level'], 'section' => $b['section'],
                'path' => ($b['path'] ?? 'theme') === 'free' ? 'free' : 'theme',
                'language_code' => $lang, 'is_serial' => $serial, 'title' => $b['title'], 'synopsis' => $b['synopsis'],
                'estimated_parts' => $serial ? $b['estimatedParts'] : null, 'is_noncompeting' => $noncompeting, 'publish_pace' => $pace,
                'created_at' => $now,
            ]);
            DB::table('ai_declarations')->insert(['work_id' => $id, 'used_none' => ! ($b['aiSpellcheck'] || $b['aiIdeation'] || $b['aiOther']),
                'used_spellcheck' => $b['aiSpellcheck'], 'used_ideation' => $b['aiIdeation'], 'used_other' => $b['aiOther'],
                'detail' => $b['aiDetail'], 'declared_at' => $now, 'updated_at' => $now]);
            $licenseConsent = Secrets::uuid();
            DB::table('consents')->insert([
                ['id' => $licenseConsent, 'account_id' => $accountId, 'document_id' => $docs['license']->id, 'subject_type' => 'work', 'subject_id' => $id, 'granted_at' => $now],
                ['id' => Secrets::uuid(), 'account_id' => $accountId, 'document_id' => $docs['rules']->id, 'subject_type' => 'work', 'subject_id' => $id, 'granted_at' => $now],
            ]);
            DB::table('content_licenses')->insert(['id' => Secrets::uuid(), 'work_id' => $id, 'kind' => 'platform', 'consent_id' => $licenseConsent, 'granted_at' => $now]);
            if ($b['genre'] === 'question' && $b['questionReuse']) {
                DB::table('content_licenses')->insert(['id' => Secrets::uuid(), 'work_id' => $id, 'kind' => 'question_reuse', 'consent_id' => $licenseConsent, 'granted_at' => $now]);
            }
            DB::table('account_crafts')->insertOrIgnore(['account_id' => $accountId, 'craft_code' => $genre->craft_code, 'rank' => 'candidate']);
            $this->waitlist->markUsed($accountId, $requestId, $id);

            return $id;
        });
    }

    // ------------------------------------------------------------ S-03
    public function work(string $accountId, string $workId): array
    {
        $w = $this->base->ownWork($accountId, $workId);
        $tz = $this->base->timezone();
        $today = StudioRules::dayIn($tz, Clock::now());
        $season = $this->base->seasonOf($w->season_id);
        $parts = $this->parts([$workId]);
        $ids = $parts->pluck('id')->all();
        $words = $ids ? DB::table('part_revisions')->whereIn('part_id', $ids)->orderByDesc('revision_no')->get(['part_id', 'word_count'])
            ->unique('part_id')->pluck('word_count', 'part_id') : collect();
        $reads = $ids ? DB::table('reading_progress')->whereIn('part_id', $ids)->where('verified_read', true)
            ->groupBy('part_id')->selectRaw('part_id, count(*) as n')->pluck('n', 'part_id') : collect();
        $votes = $ids ? DB::table('votes')->whereIn('part_id', $ids)->where('status', 'valid')
            ->groupBy('part_id')->selectRaw('part_id, count(*) as n')->pluck('n', 'part_id') : collect();
        $ai = DB::table('ai_declarations')->where('work_id', $workId)->first();
        $licenses = DB::table('content_licenses')->where('work_id', $workId)->whereNull('revoked_at')->get(['kind', 'granted_at']);
        $change = $ids ? DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->whereIn('s.part_id', $ids)->where('d.outcome', 'change_level')->orderByDesc('d.created_at')
            ->first(['d.new_level_code', 'd.note_to_author']) : null;

        $open = in_array($w->status, self::OPEN_STATUSES, true);
        $cad = $w->is_serial && $open ? $this->base->cadenceOf($w, $parts, $tz, $season, $today) : null;
        $nextNo = WorksBase::nextPart($parts);
        $hasFinal = $parts->contains(fn ($p) => $p->is_final && ! in_array($p->status, ['rejected', 'draft'], true));
        $canAdd = $open && ! $hasFinal && ($w->is_serial || $parts->isEmpty());
        $reason = ! $w->is_noncompeting ? ($w->status === 'incomplete' ? 'incomplete' : null)
            : (! $w->season_id ? 'out_of_program' : ($this->base->author($accountId)['isNoncompeting'] ? 'account' : 'chosen'));

        return [
            'workId' => $w->id, 'title' => $w->title, 'synopsis' => $w->synopsis, 'pendingSynopsis' => $w->pending_synopsis,
            'genre' => $w->genre_code, 'level' => $w->level_code, 'section' => $w->section, 'language' => $w->language_code,
            'status' => $w->status, 'serial' => (bool) $w->is_serial, 'estimatedParts' => $w->estimated_parts === null ? null : (int) $w->estimated_parts,
            'pace' => $w->publish_pace, 'noncompeting' => (bool) $w->is_noncompeting, 'noncompetingReason' => $reason,
            'locked' => $parts->contains(fn ($p) => $p->first_submitted_at !== null), 'listed' => (bool) $w->listed,
            'cadence' => $cad['cadence'] ?? null, 'season' => $season['info'] ?? null,
            'ai' => ['none' => (bool) $ai->used_none, 'spellcheck' => (bool) $ai->used_spellcheck, 'ideation' => (bool) $ai->used_ideation,
                'other' => (bool) $ai->used_other, 'detail' => $ai->detail, 'declaredAt' => Clock::parse($ai->declared_at), 'updatedAt' => Clock::parse($ai->updated_at)],
            'licenses' => $licenses->map(fn ($l) => ['kind' => $l->kind, 'grantedAt' => Clock::parse($l->granted_at)])->all(),
            'levelChange' => $change && $change->new_level_code ? ['to' => $change->new_level_code, 'reason' => $change->note_to_author] : null,
            'canAddPart' => $canAdd,
            'nextPartNo' => $nextNo,
            'parts' => $parts->map(fn ($p) => [
                'partNo' => (int) $p->part_no, 'title' => $p->title, 'status' => $p->status,
                'submittedAt' => Clock::parse($p->first_submitted_at), 'publishedAt' => Clock::parse($p->published_at),
                'scheduledFor' => Clock::parse($p->scheduled_for),
                'words' => isset($words[$p->id]) ? (int) $words[$p->id] : ($p->draft_body ? DocText::words(json_decode($p->draft_body, true)) : 0),
                'reads' => (int) ($reads[$p->id] ?? 0), 'likes' => (int) ($votes[$p->id] ?? 0),
            ])->values()->all(),
        ];
    }

    /** B13: tanıtım, tahmini bölüm sayısı ve yapay zekâ beyanı sonradan güncellenir; beyan tarihiyle kaydedilir. */
    public function patch(string $accountId, string $workId, array $b): void
    {
        $w = $this->base->ownWork($accountId, $workId);
        if (in_array($w->status, ['withdrawn', 'removed', 'disqualified'], true)) {
            throw ApiError::make(409, 'work_closed', t('api.studio.workClosedEdit'));
        }
        if (! empty($b['aiGenerated'])) {
            throw ApiError::make(422, 'ai_generated', t('api.studio.aiGeneratedPatch'));
        }
        if (array_key_exists('synopsis', $b)) {
            $b['synopsis'] = trim((string) $b['synopsis']);
            if ($b['synopsis'] === '' || DocText::countWords($b['synopsis']) > self::SYNOPSIS_MAX_WORDS) {
                throw ApiError::make(422, 'validation', t('api.studio.formInvalid'),
                    ['synopsis' => t($b['synopsis'] === '' ? 'api.studio.synopsisRequired' : 'api.studio.synopsisTooLong', ['max' => self::SYNOPSIS_MAX_WORDS])]);
            }
        }
        if (array_key_exists('estimatedParts', $b) && (! is_int($b['estimatedParts']) || $b['estimatedParts'] < 1 || $b['estimatedParts'] > 60)) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), ['estimatedParts' => t('api.studio.estimatedRange')]);
        }
        DB::transaction(function () use ($accountId, $workId, $w, $b) {
            $set = [];
            // Yayımlanmış eserin tanıtımı doğrudan okura geçmez (değişmez kural 1): bir sonraki bölümle editöre
            // gösterilir, bölüm yayımlanınca geçer. Yayından önce tanıtım ilk bölümle denetlenir.
            if (array_key_exists('synopsis', $b)) {
                if (! $w->first_published_at) {
                    $set['synopsis'] = $b['synopsis'];
                } elseif ($b['synopsis'] === $w->synopsis) {
                    $set += ['pending_synopsis' => null, 'pending_synopsis_at' => null];
                } else {
                    $set += ['pending_synopsis' => $b['synopsis'], 'pending_synopsis_at' => Clock::db()];
                }
            }
            if (array_key_exists('estimatedParts', $b) && $w->is_serial) {
                $set['estimated_parts'] = $b['estimatedParts'];
            }
            if ($set) {
                DB::table('works')->where('id', $workId)->update($set);
            }
            $touched = collect(['aiSpellcheck', 'aiIdeation', 'aiOther', 'aiDetail'])->contains(fn ($k) => array_key_exists($k, $b));
            if (! $touched) {
                return;
            }
            $old = DB::table('ai_declarations')->where('work_id', $workId)->lockForUpdate()->first();
            $next = [
                'used_spellcheck' => array_key_exists('aiSpellcheck', $b) ? (bool) $b['aiSpellcheck'] : (bool) $old->used_spellcheck,
                'used_ideation' => array_key_exists('aiIdeation', $b) ? (bool) $b['aiIdeation'] : (bool) $old->used_ideation,
                'used_other' => array_key_exists('aiOther', $b) ? (bool) $b['aiOther'] : (bool) $old->used_other,
                'detail' => array_key_exists('aiDetail', $b) ? (trim((string) $b['aiDetail']) ?: null) : $old->detail,
            ];
            if ($next['used_other'] && ! $next['detail']) {
                throw ApiError::make(422, 'validation', t('api.studio.aiDetail'), ['aiDetail' => t('api.studio.aiDetailField')]);
            }
            if ($next['used_spellcheck'] === (bool) $old->used_spellcheck && $next['used_ideation'] === (bool) $old->used_ideation
                && $next['used_other'] === (bool) $old->used_other && $next['detail'] === $old->detail) {
                return; // beyan değişmedi: tarih ve denetim kaydı yazılmaz
            }
            DB::table('ai_declarations')->where('work_id', $workId)->update([...$next,
                'used_none' => ! ($next['used_spellcheck'] || $next['used_ideation'] || $next['used_other']), 'updated_at' => Clock::db()]);
            $view = fn ($d) => ['spellcheck' => (bool) $d['used_spellcheck'], 'ideation' => (bool) $d['used_ideation'],
                'other' => (bool) $d['used_other'], 'detail' => $d['detail']];
            DB::table('audit_log')->insert(['actor_account_id' => $accountId, 'actor_role' => 'author',
                'action' => 'work.ai_declaration_update', 'subject_type' => 'work', 'subject_id' => $workId,
                'old_data' => json_encode($view((array) $old), JSON_UNESCAPED_UNICODE), 'new_data' => json_encode($view($next), JSON_UNESCAPED_UNICODE),
                'created_at' => Clock::db()]);
        });
    }
}
