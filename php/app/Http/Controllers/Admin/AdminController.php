<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Admin\DashboardService;
use App\Modules\Admin\LegalService;
use App\Modules\Admin\RulesService;
use App\Modules\Admin\ScriptureService;
use App\Modules\Admin\SeasonService;
use App\Modules\Admin\ThemeService;
use App\Support\ApiError;
use App\Support\Secrets;
use App\Support\Taxonomy;
use Illuminate\Http\Request;

/**
 * Yönetim paneli, P5: ana sayfa (K-01), sezon (K-02), tema (K-03), kategoriler (K-04), kurallar (K-05), hukuki metinler (K-17)
 * ve ayet/hadis kaynakları (K-19). Görev yoksa ekran "bulunamadı" olur; yetki servislerde ayrıca denetlenir.
 */
class AdminController extends Controller
{
    public const STAFF = ['coordinator', 'ustad', 'data_officer', 'safeguarding_officer', 'legal_officer', 'board_member'];

    public function __construct(
        private readonly AdminBase $base,
        private readonly DashboardService $dash,
        private readonly SeasonService $seasons,
        private readonly ThemeService $themes,
        private readonly RulesService $rules,
        private readonly LegalService $legal,
        private readonly ScriptureService $scripture,
    ) {}

    /** Görevli hesap; görev yoksa 404 (yönetim ekranlarının varlığı da gizlenir). */
    protected function staff(Request $r, string ...$roles): string
    {
        $s = $this->requireMember($r);
        $v = $this->viewer($r);
        if (! $v || ! $v->has(...($roles ?: self::STAFF))) {
            throw ApiError::notFound();
        }

        return $s->accountId;
    }

    protected static function id(mixed $v): string
    {
        return is_string($v) && Secrets::isUuid($v) ? $v : throw ApiError::notFound();
    }

    protected function programTz(): string
    {
        return app(AdminBase::class)->program()->timezone ?? 'Europe/Istanbul';
    }

    /** Sezon seçimi: ?sezon=… ya da programın bugünkü sezonu. */
    private function pick(string $me, Request $r): array
    {
        $page = $this->seasons->page($me, $r->query('sezon'));

        return [$page, $page['selected']['id'] ?? null];
    }

    private function back(string $code, ?string $seasonId, array $q = [])
    {
        return redirect(href($code, [], ['sezon' => $seasonId, ...$q]));
    }

    // ------------------------------------------------------------------ K-01
    public function home(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer', 'safeguarding_officer', 'legal_officer');

        return $this->page($r, 'admin.home', ['d' => $this->dash->get($me), 'roles' => Taxonomy::effectiveRoles($this->viewer($r)->roles)]);
    }

    // ------------------------------------------------------------------ K-02
    public function season(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');

        return $this->page($r, 'admin.season', ['page' => $this->seasons->page($me, $r->query('sezon')), 'saved' => $r->query('kayit')]);
    }

    private function seasonBody(Request $r): array
    {
        $tz = $this->programTz();
        $dates = ['announceAt' => null];
        foreach (array_slice(array_keys(SeasonService::DATE_COLS), 1) as $k) {
            $dates[$k] = Check::optDateTime($r->input($k), $k, $tz);
        }

        return ['year' => $r->input('year'), 'name' => ['tr' => $r->input('name_tr')], 'appealDays' => $r->input('appealDays', 7), 'dates' => $dates];
    }

    public function seasonCreate(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $id = $this->seasons->create($me, $this->seasonBody($r));

        return $this->back('K-02', $id, ['kayit' => 'olustu']);
    }

    public function seasonSave(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $id = self::id($r->input('seasonId'));
        $this->seasons->save($me, $id, $this->seasonBody($r));

        return $this->back('K-02', $id, ['kayit' => 'tarih']);
    }

    public function programSave(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->seasons->saveProgram($me, ['name' => ['tr' => $r->input('name_tr')], 'organizer' => $r->input('organizer'),
            'regionCode' => $r->input('regionCode'), 'defaultLanguage' => $r->input('defaultLanguage'), 'timezone' => $r->input('timezone')]);

        return redirect(href('K-02', [], ['kayit' => 'program']));
    }

    public function announce(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $id = self::id($r->input('seasonId'));
        $this->seasons->announce($me, $id, 'draft');

        return $this->back('K-02', $id, ['kayit' => 'gecis']);
    }

    public function advance(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $id = self::id($r->input('seasonId'));
        $this->seasons->advance($me, $id, (string) $r->input('from'));

        return $this->back('K-02', $id, ['kayit' => 'gecis']);
    }

    public function extend(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $id = self::id($r->input('seasonId'));
        $this->seasons->extend($me, $id, ['field' => $r->input('field'), 'newValue' => Check::dateTime($r->input('newValue'), 'newValue', $this->programTz()),
            'reason' => $r->input('reason')]);

        return $this->back('K-02', $id, ['kayit' => 'uzatma']);
    }

    public function approveExtension(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $id = $this->seasons->approveExtension($me, self::id($r->input('extensionId')));

        return $this->back('K-02', $id, ['kayit' => 'uzatma']);
    }

    public function cancel(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        $this->seasons->cancel($me, self::id($r->input('seasonId')), $r->input('reason'));

        return redirect(href('K-02', [], ['kayit' => 'iptal']));
    }

    // ------------------------------------------------------------------ K-03
    public function theme(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'board_member');
        [$page, $id] = $this->pick($me, $r);

        return $this->page($r, 'admin.theme', ['page' => $page, 'id' => $id, 'data' => $id ? $this->themes->page($me, $id) : null,
            'saved' => $r->query('kayit')]);
    }

    public function themeSave(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = self::id($r->input('seasonId'));
        $this->themes->save($me, $id, $r->input('language'), ['title' => $r->input('title'), 'body' => $r->input('body')]);

        return $this->back('K-03', $id, ['kayit' => 'tema']);
    }

    public function themeReview(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = self::id($r->input('seasonId'));
        $this->themes->requestReview($me, $id, $r->input('language'));

        return $this->back('K-03', $id, ['kayit' => 'onaya']);
    }

    public function themeApprove(Request $r)
    {
        $me = $this->staff($r, 'board_member', 'superadmin');
        $id = self::id($r->input('seasonId'));
        $this->themes->approve($me, $id, $r->input('language'), $r->input('seen') ?: null);

        return $this->back('K-03', $id, ['kayit' => 'onay']);
    }

    private static function resource(Request $r): array
    {
        return ['language' => $r->input('language'), 'kind' => $r->input('kind'), 'title' => $r->input('title'), 'body' => $r->input('body'),
            'genreCode' => $r->input('genreCode') ?: null, 'levelCode' => $r->input('levelCode') ?: null, 'sortOrder' => $r->input('sortOrder', 0)];
    }

    public function resourceSave(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        if ($r->filled('resourceId')) {
            $id = $this->themes->saveResource($me, self::id($r->input('resourceId')), self::resource($r));
        } else {
            $id = self::id($r->input('seasonId'));
            $this->themes->createResource($me, $id, self::resource($r));
        }

        return $this->back('K-03', $id, ['kayit' => 'kaynak']);
    }

    public function resourceDelete(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = $this->themes->deleteResource($me, self::id($r->input('resourceId')));

        return $this->back('K-03', $id, ['kayit' => 'kaynak']);
    }

    // ------------------------------------------------------------------ K-04
    public function categories(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        [$page, $id] = $this->pick($me, $r);

        return $this->page($r, 'admin.categories', ['page' => $page, 'id' => $id, 'data' => $id ? $this->themes->categories($me, $id) : null,
            'saved' => $r->query('kayit')]);
    }

    public function categoryCreate(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = self::id($r->input('seasonId'));
        $this->themes->createCategory($me, $id, $r->only(['genreCode', 'levelCode', 'section', 'languageCode']));

        return $this->back('K-04', $id, ['kayit' => 'eklendi']);
    }

    public function categorySave(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = $this->themes->saveCategory($me, self::id($r->input('categoryId')), ['isOpen' => $r->input('isOpen') === 'on',
            'judgeWeight' => $r->input('judgeWeight'), 'readerWeight' => $r->input('readerWeight'), 'minVotes' => $r->input('minVotes'),
            'maxVotesPerReader' => $r->input('maxVotesPerReader'), 'publicRanking' => $r->input('publicRanking') === 'on']);

        return $this->back('K-04', $id, ['kayit' => 'kaydedildi']);
    }

    // ------------------------------------------------------------------ K-05
    public function rules(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        [$page, $id] = $this->pick($me, $r);
        $data = $id ? $this->rules->page($me, $id) : null;

        return $this->page($r, 'admin.rules', ['page' => $page, 'id' => $id, 'data' => $data,
            'preview' => $data && $r->query('onizle') ? $this->rules->preview($me, $id) : null, 'saved' => $r->query('kayit')]);
    }

    public function rulesSave(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = self::id($r->input('seasonId'));
        $this->rules->save($me, $id, ['rules' => (array) $r->input('rules', []), 'formula' => (array) $r->input('formula', [])]);

        return $this->back('K-05', $id, ['kayit' => 'kaydedildi']);
    }

    public function rulesLock(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $id = self::id($r->input('seasonId'));
        $this->rules->lock($me, $id);

        return $this->back('K-05', $id, ['kayit' => 'kilit']);
    }

    // ------------------------------------------------------------------ K-17
    public function legal(Request $r)
    {
        $me = $this->staff($r, 'legal_officer', 'coordinator', 'ustad');
        $d = $this->legal->page($me);

        return $this->page($r, 'admin.legal', ['d' => $d, 'edit' => collect($d['drafts'])->firstWhere('id', $r->query('taslak')),
            'tz' => $this->programTz(), 'saved' => $r->query('kayit')]);
    }

    public function legalSave(Request $r)
    {
        $me = $this->staff($r, 'legal_officer');
        $this->legal->saveDraft($me, ['id' => $r->filled('draftId') ? self::id($r->input('draftId')) : null, 'kind' => $r->input('kind'),
            'version' => $r->input('version'), 'languageCode' => $r->input('languageCode'), 'regionCode' => $r->input('regionCode'),
            'title' => $r->input('title'), 'body' => $r->input('body'), 'effectiveFrom' => Check::dateTime($r->input('effectiveFrom'), 'effectiveFrom', $this->programTz()),
            'changeSummary' => $r->input('changeSummary')]);

        return redirect(href('K-17', [], ['kayit' => 'taslak']));
    }

    public function legalDelete(Request $r)
    {
        $me = $this->staff($r, 'legal_officer');
        $this->legal->deleteDraft($me, self::id($r->input('draftId')));

        return redirect(href('K-17', [], ['kayit' => 'silindi']));
    }

    public function legalPublish(Request $r)
    {
        $me = $this->staff($r, 'legal_officer');
        $this->legal->publish($me, self::id($r->input('draftId')), $r->input('confirm') === 'on');

        return redirect(href('K-17', [], ['kayit' => 'yayimlandi']));
    }

    // ------------------------------------------------------------------ K-19
    public function scripture(Request $r)
    {
        $me = $this->staff($r, 'board_member', 'coordinator', 'ustad');

        return $this->page($r, 'admin.scripture', ['d' => $this->scripture->page($me, $r->query('tur'), $r->query('durum')), 'saved' => $r->query('kayit')]);
    }

    public function scriptureSave(Request $r)
    {
        $me = $this->staff($r, 'board_member');
        $b = ['kind' => $r->input('kind'), 'refLabel' => $r->input('refLabel'), 'languageCode' => $r->input('languageCode'), 'content' => $r->input('content'),
            'translationSource' => $r->input('translationSource'), 'authenticity' => $r->input('authenticity'),
            'unusableReason' => $r->input('unusable') === 'on' ? $r->input('unusableReason') : null];
        if ($r->input('unusable') === 'on' && ! trim((string) $r->input('unusableReason'))) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['unusableReason' => t('api.scripture.unusableReasonField')]);
        }
        $r->filled('sourceId') ? $this->scripture->edit($me, self::id($r->input('sourceId')), $b) : $this->scripture->add($me, $b);

        return redirect(href('K-19', [], ['kayit' => 'kaynak']));
    }

    public function scriptureVerify(Request $r)
    {
        $me = $this->staff($r, 'board_member');
        $this->scripture->verify($me, self::id($r->input('sourceId')));

        return redirect(href('K-19', [], ['kayit' => 'dogrulandi']));
    }

    public function suggestion(Request $r)
    {
        $me = $this->staff($r, 'board_member');
        $this->scripture->decide($me, self::id($r->input('suggestionId')), ['decision' => $r->input('decision'),
            'translationSource' => $r->input('translationSource')]);

        return redirect(href('K-19', [], ['kayit' => 'oneri']));
    }
}
