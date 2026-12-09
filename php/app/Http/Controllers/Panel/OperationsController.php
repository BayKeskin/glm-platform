<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Check;
use App\Modules\Review\ApplicationsBoardService;
use App\Modules\Review\CritiqueReviewService;
use App\Modules\Review\SecondReviewService;
use App\Modules\Review\ShiftsService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Yayın paneli Faz 2 (P7): ikinci inceleme (Y-09), vardiya çizelgesi (Y-11), başvuru değerlendirme (Y-13); Faz 3 (P8)
 * eleştiri denetimi (Y-14). Görev
 * yoksa ekran "bulunamadı"; görev servislerde de denetlenir.
 */
class OperationsController extends Controller
{
    public function __construct(private readonly SecondReviewService $second, private readonly ShiftsService $shifts,
        private readonly ApplicationsBoardService $board, private readonly CritiqueReviewService $critiques) {}

    // ------------------------------------------------------------------ Y-14 (Faz 3)
    public function critiquesPage(Request $r)
    {
        $me = $this->staff($r, 'editor', 'coordinator');

        return $this->page($r, 'panel.critiques', ['d' => $this->critiques->queue($me)]);
    }

    public function critiqueDecide(Request $r)
    {
        $me = $this->staff($r, 'editor', 'coordinator');
        $id = $r->input('id');
        $this->critiques->decide($me, is_string($id) && Secrets::isUuid($id) ? $id : throw ApiError::notFound(),
            Check::enum($r->input('decision'), 'decision', ['publish', 'reject']), Check::optText($r->input('note'), 'note', 2000));

        return redirect(href('Y-14'));
    }

    private function staff(Request $r, string ...$roles): string
    {
        $s = $this->requireMember($r);
        $v = $this->viewer($r);
        if (! $v || ! $v->has(...$roles)) {
            throw ApiError::notFound();
        }

        return $s->accountId;
    }

    private static function week(mixed $w): ?string
    {
        return is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $w) ? $w : null;
    }

    // ------------------------------------------------------------------ Y-09
    public function secondPage(Request $r)
    {
        $me = $this->staff($r, 'editor', 'coordinator');
        $id = $r->query('id');

        return $this->page($r, 'panel.second', ['d' => $this->second->page($me, is_string($id) ? $id : null), 'sampled' => $r->query('orneklem')])
            ->header('Cache-Control', 'no-store, private');
    }

    public function secondSave(Request $r)
    {
        $me = $this->staff($r, 'editor');
        $id = (string) $r->input('id', '');
        $this->second->save($me, $id, ['outcome' => $r->input('outcome'), 'note' => $r->input('note')]);

        return redirect(href('Y-09', [], ['id' => $id]));
    }

    public function secondSample(Request $r)
    {
        $me = $this->staff($r, 'coordinator');

        return redirect(href('Y-09', [], ['orneklem' => $this->second->sampleNow($me)]));
    }

    // ------------------------------------------------------------------ Y-11
    public function shiftsPage(Request $r)
    {
        $me = $this->staff($r, 'editor', 'coordinator');

        return $this->page($r, 'panel.shifts', ['d' => $this->shifts->page($me, self::week($r->query('hafta')))]);
    }

    private function backToWeek(Request $r)
    {
        return redirect(href('Y-11', [], ['hafta' => self::week($r->input('hafta'))]));
    }

    public function shiftAssign(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        [$date, $slot] = array_pad(explode('|', (string) $r->input('dateSlot', ''), 2), 2, '');
        $this->shifts->assign($me, ['date' => $date, 'slot' => $slot, 'accountId' => (string) $r->input('accountId', ''),
            'language' => (string) $r->input('language', 'tr')]);

        return $this->backToWeek($r);
    }

    public function shiftCancel(Request $r)
    {
        $this->shifts->cancel($this->staff($r, 'coordinator'), (string) $r->input('id', ''));

        return $this->backToWeek($r);
    }

    public function shiftBackup(Request $r)
    {
        $this->shifts->backup($this->staff($r, 'coordinator'), (string) $r->input('id', ''));

        return $this->backToWeek($r);
    }

    public function shiftHandover(Request $r)
    {
        $this->shifts->handover($this->staff($r, 'editor'), (string) $r->input('id', ''), (string) $r->input('reason', ''));

        return $this->backToWeek($r);
    }

    // ------------------------------------------------------------------ Y-13
    public function boardPage(Request $r)
    {
        $me = $this->staff($r, 'applications_board', 'ustad');

        return $this->page($r, 'panel.applications', ['d' => $this->board->list($me)])->header('Cache-Control', 'no-store, private');
    }

    public function boardVerdict(Request $r)
    {
        $me = $this->staff($r, 'applications_board', 'ustad');
        $this->board->verdict($me, (string) $r->input('id', ''), ['verdict' => $r->input('verdict'), 'note' => $r->input('note')]);

        return redirect(href('Y-13'));
    }

    public function boardRecuse(Request $r)
    {
        $me = $this->staff($r, 'applications_board', 'ustad');
        $this->board->recuse($me, (string) $r->input('id', ''));

        return redirect(href('Y-13'));
    }
}
