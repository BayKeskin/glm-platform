<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Works\AppealService;
use App\Modules\Works\AuthorCommentsService;
use App\Modules\Works\RetireService;
use App\Modules\Works\StatsService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Stüdyo, yayından sonra (P5): istatistikler (S-09), yorumlar ve yanıt (S-10), itiraz (S-11), eseri geri çekme
 * (S-15). Başkasının eseri, kararı ya da yorumu 404; sahiplik servislerde denetlenir.
 */
class AfterPublishController extends Controller
{
    public function __construct(
        private readonly StatsService $stats,
        private readonly AuthorCommentsService $comments,
        private readonly AppealService $appeals,
        private readonly RetireService $retire,
    ) {}

    private static function id(string $id): string
    {
        return Secrets::isUuid($id) ? $id : throw ApiError::notFound();
    }

    private static function str(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? $v : null;
    }

    // ------------------------------------------------------------------ S-09
    public function stats(Request $r, string $workId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.stats', ['w' => $this->stats->stats($s->accountId, self::id($workId),
            self::str($r->query('from')), self::str($r->query('to')))]);
    }

    // ------------------------------------------------------------------ S-10
    public function commentsPage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.comments', ['data' => $this->comments->list($s->accountId, self::str($r->query('workId')))]);
    }

    private function backToComments(Request $r)
    {
        $w = $r->input('workId');

        return redirect(href('S-10', [], ['workId' => is_string($w) && Secrets::isUuid($w) ? $w : null]));
    }

    public function reply(Request $r, string $commentId)
    {
        $s = $this->requireMember($r);
        $this->comments->reply($s->accountId, self::id($commentId), (string) $r->input('body', ''));

        return $this->backToComments($r);
    }

    public function hide(Request $r, string $commentId)
    {
        $s = $this->requireMember($r);
        $this->comments->hideCommenter($s->accountId, self::id($commentId));

        return $this->backToComments($r);
    }

    // ------------------------------------------------------------------ S-11
    public function appealForm(Request $r, string $decisionId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.appeal', ['a' => $this->appeals->form($s->accountId, self::id($decisionId))]);
    }

    public function appealFile(Request $r, string $decisionId)
    {
        $s = $this->requireMember($r);
        $id = self::id($decisionId);
        $this->appeals->file($s->accountId, $id, (string) $r->input('grounds', ''), self::str($r->input('extra')));

        return redirect(href('S-11', ['decisionId' => $id]));
    }

    public function appealWithdraw(Request $r, string $decisionId)
    {
        $s = $this->requireMember($r);
        $id = self::id($decisionId);
        $this->appeals->withdraw($s->accountId, $id);

        return redirect(href('S-11', ['decisionId' => $id]));
    }

    // ------------------------------------------------------------------ S-15
    public function retireForm(Request $r, string $workId)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'studio.retire', ['c' => $this->retire->context($s->accountId, self::id($workId))]);
    }

    public function retire(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $res = $this->retire->retire($s->accountId, self::id($workId), self::str($r->input('reason')),
            (string) $r->input('titleConfirm', ''), (string) $r->input('password', ''));

        return redirect(href('S-01', [], ['durum' => $res['mode'] === 'withdrawn' ? 'cekildi' : 'talep']));
    }
}
