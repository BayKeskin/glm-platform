<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Modules\Review\AppealReviewService;
use App\Modules\Review\BoardService;
use App\Modules\Review\CommentModerationService;
use App\Modules\Review\ReportQueueService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Yayın paneli, P5: kurul dosyaları (Y-04, Y-05), itiraz inceleme (Y-06), yorum denetimi (Y-07) ve şikâyet kuyruğu
 * (Y-08). Görev yoksa ekran "bulunamadı" olur; görev ve çıkar çatışması denetimi servislerde de yapılır.
 */
class BoardController extends Controller
{
    public function __construct(
        private readonly BoardService $board,
        private readonly AppealReviewService $appeals,
        private readonly CommentModerationService $comments,
        private readonly ReportQueueService $reports,
    ) {}

    private static function id(string $id): string
    {
        return Secrets::isUuid($id) ? $id : throw ApiError::notFound();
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

    // ------------------------------------------------------------------ Y-04
    public function list(Request $r)
    {
        $me = $this->staff($r, 'board_member', 'coordinator', 'ustad');
        $q = ['reason' => (string) $r->query('neden', ''), 'status' => (string) $r->query('durum', '')];

        return $this->page($r, 'panel.board', ['list' => $this->board->list($me, $q), 'q' => $q, 'decided' => (bool) $r->query('karar'),
            'isEditor' => $this->viewer($r)->has('editor')]);
    }

    // ------------------------------------------------------------------ Y-05
    public function show(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'board_member', 'coordinator', 'ustad');

        return $this->page($r, 'panel.case', ['c' => $this->board->get($me, self::id($caseId)), 'saved' => $r->query('kayit')]);
    }

    public function vote(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'board_member');
        $id = self::id($caseId);
        $this->board->vote($me, $id, ['vote' => (string) $r->input('vote', ''), 'opinion' => (string) $r->input('opinion', ''),
            'guideExample' => $r->input('guideExample') === 'on', 'guideText' => $r->input('guideText'),
            'sanctionProposal' => $r->input('sanctionProposal')]);

        return redirect(href('Y-05', ['caseId' => $id], ['kayit' => 'oy']));
    }

    public function recuse(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'board_member');
        $this->board->recuse($me, self::id($caseId), (string) $r->input('reason', ''));

        return redirect(href('Y-04'));
    }

    public function finalize(Request $r, string $caseId)
    {
        $me = $this->staff($r, 'board_member');
        $this->board->finalize($me, self::id($caseId), $r->input('noteToAuthor'), $r->input('reasonCode'));

        return redirect(href('Y-04', [], ['karar' => 1]));
    }

    // ------------------------------------------------------------------ Y-06
    public function appeal(Request $r, string $appealId)
    {
        $me = $this->staff($r, 'editor', 'coordinator');

        return $this->page($r, 'panel.appeal', ['a' => $this->appeals->get($me, self::id($appealId))]);
    }

    public function appealResult(Request $r, string $appealId)
    {
        $me = $this->staff($r, 'editor', 'coordinator');
        $this->appeals->result($me, self::id($appealId), (string) $r->input('result', ''), (string) $r->input('reason', ''));

        return redirect(href('Y-01', [], ['itiraz' => 'sonuc']));
    }

    public function appealEscalate(Request $r, string $appealId)
    {
        $me = $this->staff($r, 'editor', 'coordinator');
        $this->appeals->escalate($me, self::id($appealId), $r->input('note'));

        return redirect(href('Y-01', [], ['itiraz' => 'kurul']));
    }

    // ------------------------------------------------------------------ Y-07
    public function comments(Request $r)
    {
        $me = $this->staff($r, 'comment_moderator', 'editor');

        return $this->page($r, 'panel.comments', ['q' => $this->comments->queue($me), 'notice' => $r->query('kayit'),
            'isEditor' => $this->viewer($r)->has('editor')]);
    }

    public function commentDecide(Request $r, string $commentId)
    {
        $me = $this->staff($r, 'comment_moderator', 'editor');
        $reason = $r->input('reason');
        $this->comments->decide($me, self::id($commentId), $r->input('decision') === 'reject' ? 'reject' : 'publish',
            is_string($reason) ? $reason : null, (int) $r->input('version', 0));

        return redirect(href('Y-07'));
    }

    public function commentBan(Request $r, string $commentId)
    {
        $me = $this->staff($r, 'comment_moderator', 'editor');
        $days = trim((string) $r->input('days', ''));
        if ($days !== '' && ! ctype_digit($days)) {
            throw ApiError::make(422, 'validation', t('api.moderation.daysInvalid'), ['days' => t('api.moderation.daysField')]);
        }
        $this->comments->ban($me, self::id($commentId), $days === '' ? null : (int) $days);

        return redirect(href('Y-07', [], ['kayit' => 'banned']));
    }

    public function commentSafeguarding(Request $r, string $commentId)
    {
        $me = $this->staff($r, 'comment_moderator', 'editor');
        $this->comments->safeguarding($me, self::id($commentId), ['concern' => $r->input('concern'), 'severity' => $r->input('severity'),
            'note' => (string) $r->input('note', '')]);

        return redirect(href('Y-07', [], ['kayit' => 'safeguarded']));
    }

    // ------------------------------------------------------------------ Y-08
    public function reports(Request $r)
    {
        $me = $this->staff($r, 'editor', 'coordinator');

        return $this->page($r, 'panel.reports', ['q' => $this->reports->queue($me), 'saved' => (bool) $r->query('kayit')]);
    }

    public function reportResolve(Request $r)
    {
        $me = $this->staff($r, 'editor', 'coordinator');
        $this->reports->resolve($me, ['subjectType' => (string) $r->input('subjectType', ''), 'subjectId' => (string) $r->input('subjectId', ''),
            'outcome' => (string) $r->input('outcome', ''), 'reason' => (string) $r->input('reason', ''),
            'replyToReporter' => $r->input('replyToReporter')]);

        return redirect(href('Y-08', [], ['kayit' => 1]));
    }
}
