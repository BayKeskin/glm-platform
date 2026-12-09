<?php

namespace App\Http\Controllers\Reader;

use App\Http\Controllers\Controller;
use App\Modules\Judging\ResultsService as JudgingResults;
use App\Modules\Reader\BadgeService;
use App\Modules\Reader\ResultsService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Sonuç ekranları (P6): O-15 sonuçlar ve ödüller (herkese açık, okur görünümleri), O-14 rozetlerim (giriş gerekir),
 * S-13 sonuç ve puan dökümü (yalnızca eserin yazarı; başkasının eseri 404).
 */
class ResultsController extends Controller
{
    public function __construct(private readonly ResultsService $results, private readonly JudgingResults $judging,
        private readonly BadgeService $badges) {}

    public function results(Request $r)
    {
        $year = ctype_digit((string) $r->query('sezon', '')) ? (int) $r->query('sezon') : null;
        $cat = (string) $r->query('kategori', '');
        $d = $this->results->page($year, Secrets::isUuid($cat) ? $cat : null);
        $s = $this->session($r);
        $mine = $s && $s->isMember() && $d['season'] ? $this->judging->mine($s->accountId, $d['season']['year']) : [];

        return $this->page($r, 'reader.results', ['d' => $d, 'mine' => $mine]);
    }

    public function badges(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'reader.badges', ['d' => $this->badges->page($s->accountId)]);
    }

    public function breakdown(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        Secrets::isUuid($workId) || throw ApiError::notFound();

        return $this->page($r, 'studio.result', ['r' => $this->judging->breakdown($s->accountId, $workId)]);
    }
}
