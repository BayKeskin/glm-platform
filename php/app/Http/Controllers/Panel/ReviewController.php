<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Modules\Review\AppealReviewService;
use App\Modules\Review\GuideService;
use App\Modules\Review\MetricsService;
use App\Modules\Review\ReviewService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Fmt;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * Yayın paneli: editör kuyruğu (Y-01), inceleme (Y-02), karar formu (Y-03), Yayın Rehberi (Y-10) ve kuyruk
 * göstergeleri (Y-12). Görev yoksa ekran "bulunamadı" olur; görev denetimi servislerde de yapılır (403).
 */
class ReviewController extends Controller
{
    public const QUEUE_FILTERS = ['language', 'level', 'genre', 'flag', 'specialty', 'kind'];

    public function __construct(private readonly ReviewService $review, private readonly GuideService $guide,
        private readonly MetricsService $metrics, private readonly AppealReviewService $appeals) {}

    private static function id(string $id): string
    {
        return Secrets::isUuid($id) ? $id : throw ApiError::notFound();
    }

    /** Görev ister: oturum yoksa Giriş'e, görev yoksa "bulunamadı". */
    private function staff(Request $r, string ...$roles): string
    {
        $s = $this->requireMember($r);
        $v = $this->viewer($r);
        if (! $v || ! $v->has(...$roles)) {
            throw ApiError::notFound();
        }

        return $s->accountId;
    }

    // ------------------------------------------------------------------ Y-01
    public function queue(Request $r)
    {
        $id = $this->staff($r, 'editor', 'board_member', 'comment_moderator', 'ustad');
        $viewer = $this->viewer($r);
        if (! $viewer->has('editor')) {
            // Editör olmayan görevli kendi kuyruğuna: kurul üyesi ve Üstad kurula, yorum moderatörü yorumlara.
            return redirect($viewer->has('board_member', 'ustad') ? href('Y-04') : href('Y-07'));
        }
        $q = [];
        foreach (self::QUEUE_FILTERS as $k) {
            $v = $r->query($k);
            $q[$k] = is_string($v) && $v !== '' ? mb_substr($v, 0, 40) : null;
        }

        return $this->page($r, 'panel.queue', ['page' => $this->review->queue($id, array_filter($q)), 'q' => $q,
            'canMetrics' => $viewer->has('coordinator', 'ustad'), 'isBoard' => $viewer->has('board_member'), 'canApplications' => $viewer->has('applications_board', 'ustad'),
            'appeals' => $this->appeals->list($id)['items'],
            'notice' => $r->query('karar') ? 'decided' : ($r->query('bos') ? 'emptyNext'
                : match ($r->query('itiraz')) {
                    'sonuc' => 'appealSaved', 'kurul' => 'appealEscalated', default => null
                })]);
    }

    public function next(Request $r)
    {
        $id = $this->staff($r, 'editor');
        try {
            $sub = $this->review->next($id);
        } catch (ApiError $e) {
            if ($e->errorCode === 'guide_unread') {
                return redirect(href('Y-10'));
            }
            throw $e;
        }

        return redirect($sub ? href('Y-02', ['submissionId' => $sub]) : href('Y-01', [], ['bos' => 1]));
    }

    public function take(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $sid = self::id($submissionId);
        try {
            $this->review->take($id, $sid);
        } catch (ApiError $e) {
            if ($e->errorCode === 'guide_unread') {
                return redirect(href('Y-10'));
            }
            throw $e;
        }

        return redirect(href('Y-02', ['submissionId' => $sid]));
    }

    // ------------------------------------------------------------------ Y-02
    public function inspect(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');

        return $this->page($r, 'panel.inspect', ['d' => $this->review->detail($id, self::id($submissionId))]);
    }

    /** Metnin sonuna gelindi: betik görünce kendisi, betiksizde metnin altındaki bağlantı gönderir. */
    public function readEnd(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $sid = self::id($submissionId);
        $this->review->readEnd($id, $sid);

        return $r->expectsJson() ? response()->json(['ok' => true]) : redirect(href('Y-02', ['submissionId' => $sid]).'#karar');
    }

    /** Ölçütlü editör puanı (yedi ölçüt, 1-5, kısa not). Aynı bölüme aynı editör yeniden yazarsa güncellenir. */
    public function score(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $sid = self::id($submissionId);
        $this->review->saveScore($id, $sid, $r->only([...array_keys(ReviewService::SCORE_CRITERIA), 'note']));

        return redirect(href('Y-02', ['submissionId' => $sid]).'#puan')->with('qlm_notice', t('review.inspect.scoreSaved'))->with('qlm_form', 'score');
    }

    /** Pasaj ekle ya da kaldır: servis listenin tamamını yazar. */
    public function passage(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $sid = self::id($submissionId);
        if ($r->expectsJson()) {
            // Not kâğıdı (notes.js): tek notu açar, günceller ya da siler; yanıtta notun kimliği ve kayıt saati.
            $pid = $r->input('id');
            $pid = is_string($pid) && preg_match('/^[0-9a-f-]{36}$/i', $pid) ? strtolower($pid) : null;
            $num = fn ($k) => is_numeric($r->input($k)) ? (int) $r->input($k) : null;
            $saved = $this->review->passageNote($id, $sid, $pid, $num('start'), $num('end'), (string) $r->input('note', ''), (bool) $r->input('remove'));

            return response()->json(['id' => $saved, 'savedLabel' => t('notes.savedAt', ['time' => Fmt::dateTime(Clock::now(), 'HH:mm')])]);
        }
        $d = $this->review->detail($id, $sid);
        $list = array_map(fn ($p) => ['start' => $p['start'], 'end' => $p['end'], 'note' => $p['note']], $d['passages']);
        $remove = $r->input('remove');
        if (is_string($remove) && $remove !== '') {
            $list = array_values(array_filter($list, fn ($p, $i) => $d['passages'][$i]['id'] !== $remove, ARRAY_FILTER_USE_BOTH));
        } else {
            $start = $r->input('start');
            $end = $r->input('end');
            if (! is_numeric($start) || ! is_numeric($end)) {
                throw ApiError::make(422, 'bad_range', t('api.review.badRange'));
            }
            $note = trim((string) $r->input('note', ''));
            $list[] = ['start' => (int) $start, 'end' => (int) $end, 'note' => $note === '' ? null : mb_substr($note, 0, 500)];
        }
        $this->review->passages($id, $sid, $list);

        return redirect(href('Y-02', ['submissionId' => $sid]))->with('qlm_notice', t('review.inspect.saved'))->with('qlm_form', 'page');
    }

    public function handoff(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $this->review->handoff($id, self::id($submissionId), (string) $r->input('reason', ''));

        return redirect(href('Y-01'));
    }

    public function safeguarding(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $sid = self::id($submissionId);
        $this->review->safeguarding($id, $sid, ['concern' => (string) $r->input('concern', ''),
            'severity' => (string) $r->input('severity', ''), 'note' => (string) $r->input('note', '')]);

        return redirect(href('Y-02', ['submissionId' => $sid]))->with('qlm_notice', t('review.inspect.sgSaved'))->with('qlm_form', 'safeguarding');
    }

    // ------------------------------------------------------------------ Y-03
    public function decideForm(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');

        return $this->page($r, 'panel.decide', ['c' => $this->review->decisionContext($id, self::id($submissionId))]);
    }

    public function decide(Request $r, string $submissionId)
    {
        $id = $this->staff($r, 'editor');
        $this->review->decide($id, self::id($submissionId), [
            'outcome' => (string) $r->input('outcome', ''),
            'reasonCode' => $r->input('reasonCode'), 'noteToAuthor' => $r->input('noteToAuthor'),
            'newLevel' => $r->input('newLevel'), 'levelReason' => $r->input('levelReason'),
            'escalateReason' => $r->input('escalateReason'), 'urgent' => $r->input('urgent') === 'on',
            'boardNote' => $r->input('boardNote'), 'internalNote' => $r->input('internalNote'),
        ]);

        return redirect(href('Y-01', [], ['karar' => 1]));
    }

    // ------------------------------------------------------------------ Y-10
    public function guidePage(Request $r)
    {
        $id = $this->staff($r, 'editor', 'board_member', 'ustad');
        $q = $r->query('q');

        return $this->page($r, 'panel.guide', ['g' => $this->guide->page($id, is_string($q) ? $q : null)]);
    }

    public function acknowledge(Request $r)
    {
        $id = $this->staff($r, 'editor');
        $this->guide->acknowledge($id);

        return redirect(href('Y-01'));
    }

    public function upsertGuide(Request $r)
    {
        $id = $this->staff($r, 'board_member', 'ustad');
        $this->guide->upsert($id, $r->only(['code', 'section', 'title', 'body', 'examples', 'explanatory']));

        return redirect(href('Y-10'))->with('qlm_notice', t('review.guide.savedNotice'))->with('qlm_form', 'guide');
    }

    // ------------------------------------------------------------------ Y-12
    private static function metricsQuery(Request $r): array
    {
        return array_map(fn ($v) => is_string($v) ? $v : null, $r->only(['from', 'to', 'language', 'level']));
    }

    public function metricsPage(Request $r)
    {
        $id = $this->staff($r, 'coordinator', 'ustad');

        return $this->page($r, 'panel.metrics', ['m' => $this->metrics->metrics($id, self::metricsQuery($r))]);
    }

    public function export(Request $r)
    {
        $id = $this->staff($r, 'coordinator', 'ustad');

        return response($this->metrics->csv($id, self::metricsQuery($r)), 200, [
            'content-type' => 'text/csv; charset=utf-8',
            'content-disposition' => 'attachment; filename="kuyruk-gostergeleri.csv"',
            'cache-control' => 'no-store',
        ]);
    }
}
