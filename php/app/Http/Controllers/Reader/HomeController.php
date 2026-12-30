<?php

namespace App\Http\Controllers\Reader;

use App\Http\Controllers\Controller;
use App\Modules\Reader\HomeService;
use App\Modules\Waiting\WaitingService;
use App\Modules\Works\StudioService;
use App\Support\Taxonomy;
use App\View\Menu;
use Illuminate\Http\Request;

/** O-01 Ana sayfa: günün sayısı. Köşe, düzey ve bölüm adres parametrelerindedir (?corner=deneme). */
class HomeController extends Controller
{
    public function __construct(private readonly HomeService $home, private readonly StudioService $studio,
        private readonly WaitingService $waiting) {}

    public function show(Request $r)
    {
        $q = self::query($r->query());
        $viewer = $this->viewer($r);
        $issue = $this->home->issue($q, $viewer?->accountId, $viewer?->uiLanguage);
        $selection = ['corner' => $q['corner'], 'level' => $q['level'], 'section' => $q['section']];

        return $this->page($r, 'reader.home', [
            // Gün ana girişten başlar: kişiyi bekleyen işler günün sayısının üstünde durur.
            'waiting' => $viewer ? $this->waiting->of($viewer) : [],
            'continuing' => $viewer ? $this->studio->continuing($viewer->accountId) : [], 'issue' => $issue, 'selection' => $selection, 'themeTitle' => $issue['masthead']['themeTitle'], 'big' => true,
        ]);
    }

    /** HomeQuery: geçersiz bir değer gelirse (sözleşmedeki gibi) bütün seçim varsayılana döner. */
    public static function query(array $in): array
    {
        $q = Menu::DEFAULT_SELECTION + ['date' => null];
        $ok = (! isset($in['corner']) || in_array($in['corner'], Taxonomy::corners(), true))
            && (! isset($in['level']) || in_array($in['level'], Taxonomy::LEVELS, true))
            && (! isset($in['section']) || in_array($in['section'], Taxonomy::SECTIONS, true))
            && (! isset($in['date']) || (is_string($in['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['date']) && checkdate((int) substr($in['date'], 5, 2), (int) substr($in['date'], 8, 2), (int) substr($in['date'], 0, 4))));
        if (! $ok) {
            return $q;
        }
        foreach (['corner', 'level', 'section', 'date'] as $k) {
            if (isset($in[$k]) && is_string($in[$k])) {
                $q[$k] = $in[$k];
            }
        }

        return $q;
    }
}
