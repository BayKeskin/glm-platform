<?php

namespace App\Http\Controllers\Reader;

use App\Http\Controllers\Controller;
use App\Modules\Reader\CommentService;
use App\Modules\Reader\DiscoveryService;
use App\Modules\Reader\Phase3ReaderService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Reader\VoteService;
use App\Modules\Reader\WorkService;
use App\Support\ApiError;
use App\Support\Secrets;
use App\Support\Taxonomy;
use Illuminate\Http\Request;

/** O-02 Tema, O-03 Kategori, O-04 Liste, O-05 Eser, O-06 Bölüm okuma. */
class ReaderController extends Controller
{
    public function __construct(private readonly DiscoveryService $discovery, private readonly WorkService $works,
        private readonly ReaderBase $base) {}

    public function theme(Request $r)
    {
        $theme = $this->discovery->theme($this->viewer($r)?->uiLanguage);

        return $this->page($r, 'reader.theme', ['theme' => $theme, 'themeTitle' => $theme['title'] ?: null]);
    }

    public function corner(Request $r, string $corner)
    {
        if (! in_array($corner, Taxonomy::corners(), true)) {
            throw ApiError::notFound();
        }
        $q = self::category($r->query()) + ['sort' => 'newest'];
        if (in_array($r->query('sort'), ['newest', 'today', 'completed'], true)) {
            $q['sort'] = $r->query('sort');
        }
        $page = $this->discovery->corner($corner, $q, $this->viewer($r)?->accountId);

        return $this->page($r, 'reader.corner', ['corner' => $corner, 'q' => $q, 'p' => $page,
            'selection' => ['corner' => $corner, 'level' => $q['level'], 'section' => $q['section']]]);
    }

    public function list(Request $r, string $date)
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw ApiError::notFound();
        }
        $q = self::category($r->query());
        $q['corner'] = in_array($r->query('corner'), Taxonomy::corners(), true) ? $r->query('corner') : 'tefrika';
        $q['kind'] = in_array($r->query('kind'), ['top10', 'new_works', 'readers_discovery'], true) ? $r->query('kind') : 'top10';
        $page = $this->discovery->list($date, $q, $this->viewer($r)?->accountId);

        return $this->page($r, 'reader.list', ['date' => $date, 'q' => $q, 'p' => $page,
            'selection' => ['corner' => $q['corner'], 'level' => $q['level'], 'section' => $q['section']]]);
    }

    public function work(Request $r, string $workId)
    {
        if (! Secrets::isUuid($workId)) {
            throw ApiError::notFound();
        }

        $viewerId = $this->viewer($r)?->accountId;
        $w = $this->works->work($workId, $viewerId);
        $p3 = app(Phase3ReaderService::class);

        return $this->page($r, 'reader.work', ['w' => $w, 'translations' => $p3->translations($workId, $viewerId),
            'critiques' => $p3->critiques($workId, $viewerId)]);
    }

    public function part(Request $r, string $workId, string $partNo)
    {
        if (! Secrets::isUuid($workId) || ! ctype_digit($partNo) || (int) $partNo < 1 || (int) $partNo > 10000) {
            throw ApiError::notFound();
        }
        $viewerId = $this->viewer($r)?->accountId;
        try {
            $part = $this->works->part($workId, (int) $partNo, $viewerId);
        } catch (ApiError $e) {
            // Çocuk hesabında günlük okuma süresi dolduysa metin yerine mola ekranı.
            if ($e->errorCode === 'daily_limit') {
                return $this->page($r, 'reader.break', ['br' => $this->base->readingBreak($viewerId)]);
            }
            throw $e;
        }

        return $this->page($r, 'reader.part', ['part' => $part, 'bare' => true,
            'vote' => app(VoteService::class)->view($part['partId'], $viewerId),
            'comments' => app(CommentService::class)->list($part['partId'], $viewerId),
            'media' => app(Phase3ReaderService::class)->partMedia($part['partId'])]);
    }

    /** CategoryQuery: düzey ve bölüm; geçersizse varsayılan. */
    private static function category(array $in): array
    {
        return [
            'level' => in_array($in['level'] ?? null, Taxonomy::LEVELS, true) ? $in['level'] : 'high',
            'section' => in_array($in['section'] ?? null, Taxonomy::SECTIONS, true) ? $in['section'] : 'everyone',
        ];
    }
}
