<?php

namespace App\Http\Controllers\Reader;

use App\Http\Controllers\Controller;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\AuthorService;
use App\Modules\Reader\CommentService;
use App\Modules\Reader\ProgressService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Reader\ShelfService;
use App\Modules\Reader\VoteService;
use App\Modules\Review\ReportService;
use App\Modules\Search\SearchService;
use App\Support\ApiError;
use App\Support\Secrets;
use App\Support\Taxonomy;
use Illuminate\Http\Request;

/**
 * Okur katılımı: oy (O-07), yorum (O-08), şikâyet (O-09), arama (O-10), kitaplık (O-11), yazar profili (O-12),
 * bildirimler (O-13), takip, okuma listesi, engelleme ve okuma ilerlemesi (D2). Eylemler yalnızca etkin ya da
 * askıdaki hesaba açıktır; askıdaki hesabın neyi yapamayacağına servis karar verir.
 */
class EngagementController extends Controller
{
    public function __construct(private readonly ReaderBase $base, private readonly VoteService $votes,
        private readonly CommentService $comments, private readonly ShelfService $shelf, private readonly ProgressService $progress,
        private readonly AuthorService $authors, private readonly ReportService $reports, private readonly SearchService $search,
        private readonly NotifyService $notify) {}

    private static function partId(string $id): string
    {
        return Secrets::isUuid($id) ? $id : throw ApiError::notFound();
    }

    /** Bölüm eyleminden sonra bölüm sayfasının ilgili kısmına dönülür. */
    private function toPart(string $partId, string $anchor)
    {
        $c = $this->base->partContext($partId);

        return redirect(href('O-06', ['workId' => $c->work_id, 'partNo' => $c->part_no]).'#'.$anchor);
    }

    /** Formdaki dönüş yolu yalnızca site içi bir yol olabilir (açık yönlendirme yok). */
    private static function back(Request $r, string $fallback): string
    {
        $b = (string) $r->input('back', '');

        return preg_match('#^/(?![/\\\\])[^\s]*$#', $b) ? $b : $fallback;
    }

    // ------------------------------------------------------------------ O-07 oy
    public function vote(Request $r, string $partId)
    {
        $s = $this->requireMember($r);
        $partId = self::partId($partId);
        $n = fn ($k) => $r->filled($k) && ctype_digit((string) $r->input($k)) ? (int) $r->input($k) : null;
        $this->votes->submit($partId, $s->accountId, ['like' => $r->input('like') === 'on',
            'score' => $n('score'), 'theme' => $n('theme'), 'thought' => $n('thought'), 'recommend' => $n('recommend')]);

        return $this->toPart($partId, 'oy')->with('qlm_notice', t('vote.saved'))->with('qlm_form', 'vote');
    }

    public function voteWithdraw(Request $r, string $partId)
    {
        $s = $this->requireMember($r);
        $this->votes->withdraw(self::partId($partId), $s->accountId);

        return redirect(self::back($r, href('O-11', [], ['sekme' => 'oylar'])));
    }

    // ------------------------------------------------------------------ O-08 yorum
    public function comment(Request $r, string $partId)
    {
        $s = $this->requireMember($r);
        $partId = self::partId($partId);
        $this->comments->write($partId, $s->accountId, mb_substr((string) $r->input('liked', ''), 0, 5000),
            mb_substr((string) $r->input('improvable', ''), 0, 5000));

        return $this->toPart($partId, 'yorumlar')->with('qlm_notice', t('comments.saved'))->with('qlm_form', 'comment');
    }

    public function commentDelete(Request $r, string $partId)
    {
        $s = $this->requireMember($r);
        $partId = self::partId($partId);
        $this->comments->remove($partId, $s->accountId);

        return $this->toPart($partId, 'yorumlar');
    }

    // ------------------------------------------------------------------ D2 okuma ilerlemesi (reading.js, JSON)
    public function progress(Request $r, string $partId)
    {
        $s = $this->session($r);
        if (! $s || ! $s->isMember()) {
            return response()->json(['verified' => false, 'counted' => false]);
        }
        $pct = (int) $r->input('scrollPct', 0);
        $sec = (int) $r->input('activeSeconds', 0);

        return response()->json($this->progress->record(self::partId($partId), $s->accountId, $pct, $sec));
    }

    // ------------------------------------------------------------------ takip, okuma listesi, engelleme
    public function follow(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $this->shelf->follow(self::partId($workId), $s->accountId, $r->input('on') === '1');

        return redirect(self::back($r, href('O-05', ['workId' => $workId])));
    }

    public function readingList(Request $r, string $workId)
    {
        $s = $this->requireMember($r);
        $this->shelf->readingList(self::partId($workId), $s->accountId, $r->input('on') === '1');

        return redirect(self::back($r, href('O-05', ['workId' => $workId])));
    }

    public function block(Request $r, string $penName)
    {
        $s = $this->requireMember($r);
        $this->shelf->block($penName, $s->accountId, $r->input('on') === '1');

        return redirect(self::back($r, href('O-12', ['penName' => $penName])));
    }

    // ------------------------------------------------------------------ O-09 şikâyet
    public function report(Request $r)
    {
        $s = $this->requireMember($r);
        $type = (string) $r->query('tur', '');
        $id = (string) $r->query('id', '');

        return $this->page($r, 'reader.report', ['type' => $type, 'id' => $id,
            'ctx' => $this->reports->context($type, $id, $s->accountId)]);
    }

    public function reportPost(Request $r)
    {
        $s = $this->requireMember($r);
        $type = (string) $r->input('subjectType', '');
        $id = (string) $r->input('subjectId', '');
        $source = trim((string) $r->input('source', ''));
        $detail = trim((string) $r->input('detail', ''));
        $reason = (string) $r->input('reason', '');
        // İntihalde asıl kaynak ayrı alanda sorulur; kayıtta açıklamanın başına yazılır (TS reportAction ile aynı).
        if ($reason === 'plagiarism') {
            if ($source === '') {
                throw ApiError::make(400, 'validation', t('api.report.sourceRequired'), ['source' => t('report.sourceRequired')]);
            }
            $detail = trim(t('report.sourcePrefix').' '.mb_substr($source, 0, 500)."\n".$detail);
        }
        $this->reports->create($type, $id, $reason, $detail, $s->accountId);
        $ctx = $this->reports->context($type, $id, $s->accountId);

        return redirect($ctx['returnHref'])->with('qlm_notice', t('report.sent'));
    }

    // ------------------------------------------------------------------ O-10 arama
    public function searchPage(Request $r)
    {
        $text = trim(mb_substr((string) $r->query('q', ''), 0, 200));
        $pick = fn (string $k, array $allowed) => in_array($r->query($k), $allowed, true) ? $r->query($k) : null;
        $season = $r->query('sezon');
        $q = [
            'q' => $text,
            'corner' => $pick('tur', Taxonomy::corners()),
            'level' => $pick('duzey', Taxonomy::LEVELS),
            'language' => $pick('dil', ['tr']),
            'section' => $pick('bolum', Taxonomy::SECTIONS),
            'status' => $pick('durum', ['ongoing', 'completed', 'incomplete']),
            'season' => is_string($season) && preg_match('/^\d{4}$/', $season) ? (int) $season : null,
        ];
        $ok = mb_strlen($text) >= 2 && mb_strlen($text) <= 100;
        $viewer = $this->viewer($r);

        return $this->page($r, 'reader.search', ['text' => $text, 'q' => $q, 'raw' => $r->query(),
            'result' => $ok ? $this->search->search($q, $viewer?->accountId) : null,
            'levels' => array_values(array_filter(Taxonomy::LEVELS, fn ($l) => ! ($viewer?->isMinor && in_array($l, ['university', 'adult'], true))))]);
    }

    // ------------------------------------------------------------------ O-11 kitaplık
    public function library(Request $r)
    {
        $s = $this->requireMember($r);
        $tabs = ['continue' => 'devam', 'following' => 'takip', 'list' => 'liste', 'downloads' => 'indirilenler', 'voted' => 'oylar'];
        $tab = array_search($r->query('sekme'), $tabs, true) ?: 'continue';

        return $this->page($r, 'reader.library', ['lib' => $this->shelf->library($s->accountId), 'tab' => $tab, 'tabs' => $tabs]);
    }

    // ------------------------------------------------------------------ O-12 yazar
    public function author(Request $r, string $penName)
    {
        return $this->page($r, 'reader.author', ['a' => $this->authors->author($penName, $this->viewer($r)?->accountId)]);
    }

    // ------------------------------------------------------------------ O-13 bildirimler
    public function notifications(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'reader.notifications', ['n' => $this->notify->list($s->accountId)]);
    }

    /** Bildirime dokunma: okundu sayılır ve ilgili ekrana gidilir; ekran bilinmiyorsa bildirim merkezine dönülür. */
    public function notificationOpen(Request $r, string $id)
    {
        $s = $this->requireMember($r);

        return redirect($this->notify->open($s->accountId, $id) ?? href('O-13'));
    }

    public function notificationsReadAll(Request $r)
    {
        $s = $this->requireMember($r);
        $this->notify->readAll($s->accountId);

        return redirect(href('O-13'));
    }
}
