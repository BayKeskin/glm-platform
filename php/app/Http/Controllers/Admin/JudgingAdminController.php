<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Judging\AnthologyAdminService;
use App\Modules\Judging\AwardsService;
use App\Modules\Judging\JudgingBase;
use App\Modules\Judging\ResultsService;
use App\Modules\Judging\RoundsService;
use App\Support\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Yönetim paneli, P6: hakem turu (K-09), sonuç hesaplama ve ilan (K-10), ödüller (K-11). Sezon ?sezon=… ya da
 * değerlendirme/sonuç dönemindeki en yeni sezon. Yetki ikinci kez serviste denetlenir.
 */
class JudgingAdminController extends AdminController
{
    private function rounds(): RoundsService
    {
        return app(RoundsService::class);
    }

    private function results(): ResultsService
    {
        return app(ResultsService::class);
    }

    private function awards(): AwardsService
    {
        return app(AwardsService::class);
    }

    /** @return array{0:list<array>, 1:?string} sezon listesi ve seçili sezon */
    private function seasonPick(Request $r): array
    {
        $p = app(AdminBase::class)->program();
        $all = DB::table('seasons')->where('program_id', $p->id)->orderByDesc('season_year')->get(['id', 'season_year', 'name_i18n', 'status']);
        $q = $r->query('sezon');
        $sel = is_string($q) && Secrets::isUuid($q) ? $all->firstWhere('id', $q) : null;
        $sel ??= app(JudgingBase::class)->judgingSeason();

        return [$all->map(fn ($s) => ['id' => $s->id, 'name' => AdminBase::tr($s->name_i18n) ?: (string) $s->season_year])->all(), $sel?->id];
    }

    private function back(string $code, Request $r)
    {
        $s = $r->input('sezon');

        return redirect(href($code, [], ['sezon' => is_string($s) && Secrets::isUuid($s) ? $s : null, 'kayit' => 1]));
    }

    // ------------------------------------------------------------------ K-09
    public function roundsPage(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'board_member');
        [$seasons, $id] = $this->seasonPick($r);

        return $this->page($r, 'admin.rounds', ['d' => $id ? $this->rounds()->page($me, $id) : null, 'seasons' => $seasons, 'sezon' => $id,
            'saved' => $r->query('kayit'), 'tz' => $this->programTz()]);
    }

    public function roundSave(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $tz = $this->programTz();
        $this->rounds()->save($me, ['categoryId' => $r->input('categoryId'), 'stage' => $r->input('stage'), 'judgesPerWork' => $r->input('judgesPerWork'),
            'threshold' => $r->input('threshold'), 'shortlistSize' => $r->input('shortlistSize'),
            'opensAt' => Check::optDateTime($r->input('opensAt') ?: null, 'opensAt', $tz), 'closesAt' => Check::optDateTime($r->input('closesAt') ?: null, 'closesAt', $tz)]);

        return $this->back('K-09', $r);
    }

    public function panel(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $this->rounds()->panel($me, self::id($r->input('categoryId')), explode(',', (string) $r->input('members', '')));

        return $this->back('K-09', $r);
    }

    public function codes(Request $r)
    {
        $this->rounds()->codes($this->staff($r, 'coordinator'), self::id($r->input('categoryId')));

        return $this->back('K-09', $r);
    }

    public function distribute(Request $r)
    {
        $this->rounds()->distribute($this->staff($r, 'coordinator'), self::id($r->input('roundId')));

        return $this->back('K-09', $r);
    }

    public function open(Request $r)
    {
        $this->rounds()->open($this->staff($r, 'coordinator'), self::id($r->input('roundId')));

        return $this->back('K-09', $r);
    }

    public function remind(Request $r)
    {
        $this->rounds()->remind($this->staff($r, 'coordinator'), self::id($r->input('roundId')));

        return $this->back('K-09', $r);
    }

    public function lock(Request $r)
    {
        $this->rounds()->lock($this->staff($r, 'coordinator'), self::id($r->input('roundId')), $r->input('reason'));

        return $this->back('K-09', $r);
    }

    public function reassign(Request $r)
    {
        $this->rounds()->reassign($this->staff($r, 'coordinator'), self::id($r->input('assignmentId')),
            ['toPenName' => $r->input('toPenName'), 'reason' => $r->input('reason')]);

        return $this->back('K-09', $r);
    }

    public function unlock(Request $r)
    {
        $this->rounds()->unlock($this->staff($r, 'coordinator'), self::id($r->input('assignmentId')), $r->input('reason'));

        return $this->back('K-09', $r);
    }

    public function recusal(Request $r)
    {
        $this->rounds()->recusal($this->staff($r, 'coordinator'), self::id($r->input('assignmentId')), $r->input('approve') === '1', $r->input('reason'));

        return $this->back('K-09', $r);
    }

    public function accuracy(Request $r)
    {
        $this->rounds()->accuracy($this->staff($r, 'board_member'), self::id($r->input('assignmentId')),
            ['verdict' => $r->input('verdict'), 'note' => $r->input('note')]);

        return $this->back('K-09', $r);
    }

    // ------------------------------------------------------------------ K-10
    public function resultsPage(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad', 'data_officer');
        [$seasons, $id] = $this->seasonPick($r);

        return $this->page($r, 'admin.results', ['d' => $id ? $this->results()->page($me, $id) : null, 'seasons' => $seasons, 'sezon' => $id,
            'saved' => $r->query('kayit')]);
    }

    public function compute(Request $r)
    {
        $this->results()->compute($this->staff($r, 'coordinator'), self::id($r->input('categoryId')), $r->input('note') ?: null);

        return $this->back('K-10', $r);
    }

    public function approve(Request $r)
    {
        $this->results()->approve($this->staff($r, 'coordinator', 'data_officer'), self::id($r->input('categoryId')), (string) $r->input('as'),
            $r->input('revision'));

        return $this->back('K-10', $r);
    }

    public function announce(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $at = Check::optDateTime($r->input('announceAt') ?: null, 'announceAt', $this->programTz());
        $this->results()->announce($me, self::id($r->input('categoryId')), $at);

        return $this->back('K-10', $r);
    }

    public function resultAppeal(Request $r)
    {
        $this->results()->appeal($this->staff($r, 'coordinator'), self::id($r->input('appealId')),
            ['result' => $r->input('result'), 'note' => $r->input('note')]);

        return $this->back('K-10', $r);
    }

    // ------------------------------------------------------------------ K-11
    public function awardsPage(Request $r)
    {
        $me = $this->staff($r, 'coordinator', 'ustad');
        [$seasons, $id] = $this->seasonPick($r);

        $coord = $this->viewer($r)->has('coordinator');

        return $this->page($r, 'admin.awards', ['d' => $id ? $this->awards()->page($me, $id) : null, 'seasons' => $seasons, 'sezon' => $id,
            'anthology' => $id && $coord ? app(AnthologyAdminService::class)->page($me, $id) : null, 'saved' => $r->query('kayit')]);
    }

    // ------------------------------------------------------------------ K-11 antoloji (E7)
    public function anthologyCreate(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $sezon = self::id($r->input('sezon'));
        app(AnthologyAdminService::class)->create($me, $sezon, ['title' => $r->input('title'), 'scope' => $r->input('scope'),
            'respondBy' => Check::optDateTime($r->input('respondBy'), 'respondBy', $this->programTz()), 'workIds' => (array) $r->input('workIds', [])]);

        return redirect(href('K-11', [], ['sezon' => $sezon, 'kayit' => 'antoloji']));
    }

    public function anthologyPrinted(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        app(AnthologyAdminService::class)->printed($me, (string) $r->input('id'));
        $sezon = $r->input('sezon');

        return redirect(href('K-11', [], ['sezon' => is_string($sezon) && Secrets::isUuid($sezon) ? $sezon : null, 'kayit' => 'basildi']));
    }

    public function anthologyExport(Request $r, string $anthologyId)
    {
        $me = $this->staff($r, 'coordinator');
        $f = app(AnthologyAdminService::class)->export($me, $anthologyId);

        return response($f['content'], 200, ['content-type' => 'text/markdown; charset=utf-8',
            'content-disposition' => 'attachment; filename="'.$f['filename'].'"', 'cache-control' => 'no-store']);
    }

    public function delivery(Request $r)
    {
        $this->awards()->delivery($this->staff($r, 'coordinator'), self::id($r->input('awardId')),
            ['status' => $r->input('status'), 'note' => $r->input('note'), 'accountId' => $r->input('accountId')]);

        return $this->back('K-11', $r);
    }

    /** Ortak eserin kilitli paylarını koordinatör gerekçeyle düzeltir (yüzde → baz puan). */
    public function adjustShares(Request $r)
    {
        $me = $this->staff($r, 'coordinator');
        $shares = [];
        foreach ($r->all() as $k => $v) {
            if (str_starts_with($k, 'share_') && Secrets::isUuid(substr($k, 6))) {
                $shares[substr($k, 6)] = (int) round(Check::num($v, $k, 0, 100) * 100);
            }
        }
        $this->awards()->adjustShares($me, self::id($r->input('workId')), $shares, Check::reason($r->input('reason')));

        return $this->back('K-11', $r);
    }

    public function guardianName(Request $r)
    {
        $this->awards()->guardianName($this->staff($r, 'coordinator'), self::id($r->input('awardId')));

        return $this->back('K-11', $r);
    }

    public function revoke(Request $r)
    {
        $this->awards()->revoke($this->staff($r, 'coordinator'), self::id($r->input('awardId')),
            ['boardCaseId' => $r->input('boardCaseId'), 'reason' => $r->input('reason')]);

        return $this->back('K-11', $r);
    }
}
